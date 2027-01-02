<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskAccess;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class WarehouseOperatorScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_locations_and_autocomplete_use_explicit_warehouse_and_client_pairs(): void
    {
        [$operator, $tenant, $other, $warehouse, $outside] = $this->operator();
        $allowed = $this->stock($tenant, $warehouse, 'ALCANCE-VALIDO');
        $this->stock($other, $warehouse, 'ALCANCE-OTRO-CLIENTE');
        $this->stock($tenant, $outside, 'ALCANCE-OTRA-NAVE');
        $pending = $this->stock($tenant, $warehouse, 'ALCANCE-PENDIENTE');
        $pending->update(['location_id' => null, 'unlocated_warehouse_id' => $warehouse->id]);
        $this->signIn($operator);

        $this->get(route('stock.index', ['stock_state' => 'all']))->assertOk()
            ->assertSee('ALCANCE-VALIDO')->assertSee('ALCANCE-PENDIENTE')
            ->assertDontSee('ALCANCE-OTRO-CLIENTE')->assertDontSee('ALCANCE-OTRA-NAVE');
        $this->get(route('stock.index', ['location_state' => 'unlocated']))->assertOk()
            ->assertSee('ALCANCE-PENDIENTE')->assertDontSee('ALCANCE-VALIDO');
        $this->get(route('stock.index', ['warehouse_id' => $outside->id]))->assertNotFound();
        $this->get(route('stock.index', ['client_id' => $other->id]))->assertNotFound();
        $this->getJson(route('ajax.items', ['q' => 'ALCANCE']))->assertOk()
            ->assertJsonMissing(['sku' => 'ALCANCE-OTRO-CLIENTE'])->assertJsonFragment(['sku' => 'ALCANCE-VALIDO']);
        $this->getJson(route('ajax.lots', ['q' => 'ALCANCE']))->assertOk()->assertJsonCount(2, 'data');
        $this->get(route('locations.index'))->assertOk()
            ->assertSee($allowed->location->code)->assertDontSee($outside->name)
            ->assertDontSee('Abrir Diseñador de nave')->assertDontSee('Operaciones diarias');
        $this->get(route('locations.index', ['warehouse_id' => $outside->id]))->assertNotFound();
        $this->get(route('warehouse-designer.index'))->assertForbidden();
        $this->get(route('daily-operations.index'))->assertForbidden();
        $this->postJson(route('locations.selection.preview'), [])->assertForbidden();
        $this->get(route('stock.index', ['export' => 'csv']))->assertForbidden();
    }

    public function test_relocation_validates_origin_and_destination_and_records_the_authenticated_operator(): void
    {
        [$operator, $tenant, $other, $warehouse, $outside] = $this->operator();
        $allowed = $this->stock($tenant, $warehouse, 'REUBICABLE');
        $forbidden = $this->stock($other, $warehouse, 'INACCESIBLE');
        $target = Location::factory()->for($warehouse)->create(['code' => 'QA-DESTINO']);
        $foreign = Location::factory()->for($outside)->create(['code' => 'QA-FUERA']);
        $this->signIn($operator);

        $this->get(route('stock.relocations.create', ['client_id' => $tenant->id, 'item_id' => $allowed->item_id]))
            ->assertOk()->assertSee('QA-DESTINO')->assertDontSee('QA-FUERA');
        $store = fn (StockPallet $batch, Location $destination) => $this->postJson(route('stock.relocations.store'), [
            'client_id' => $batch->client_id, 'item_id' => $batch->item_id, 'stock_pallet_id' => $batch->id,
            'destination_location_id' => $destination->id,
        ]);
        $store($allowed, $foreign)->assertForbidden();
        $store($forbidden, $target)->assertForbidden();
        $store($allowed, $target)->assertRedirect();
        $this->assertSame($target->id, (int) $allowed->fresh()->location_id);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'stock_batch_relocated', 'user_id' => $operator->id, 'user_name' => $operator->name,
        ]);
    }

    public function test_unassigned_warehouse_never_grants_task_access_and_receipts_hide_other_operators_drafts(): void
    {
        [$operator, $tenant, $other, $warehouse, $outside] = $this->operator();
        OperationalTaskScope::query()->create([
            'user_id' => $operator->id, 'client_id' => $tenant->id, 'warehouse_id' => $outside->id, 'enabled' => true,
        ]);
        $access = app(TaskAccess::class);
        $this->assertTrue($access->allows($operator, $tenant->id, $warehouse->id));
        $this->assertFalse($access->allows($operator, $tenant->id, $outside->id));
        $this->assertFalse($access->allows($operator, $other->id, $warehouse->id));

        $own = GoodsReceipt::factory()->for($tenant)->create([
            'created_by' => $operator->id, 'status' => GoodsReceipt::STATUS_DRAFT, 'receipt_number' => 'QA-BORRADOR-PROPIO',
        ]);
        $foreign = GoodsReceipt::factory()->for($tenant)->create([
            'created_by' => User::factory(), 'status' => GoodsReceipt::STATUS_DRAFT, 'receipt_number' => 'QA-BORRADOR-AJENO',
        ]);
        $this->signIn($operator);
        $this->get(route('goods-receipts.index'))->assertOk()
            ->assertSee('QA-BORRADOR-PROPIO')->assertDontSee('QA-BORRADOR-AJENO');
        $this->get(route('goods-receipts.edit', $own))->assertOk();
        $this->get(route('goods-receipts.show', $foreign))->assertNotFound();
    }

    public function test_receipt_confirmation_uses_the_authenticated_operator_and_rejects_an_unassigned_destination(): void
    {
        [$operator, $tenant, , $warehouse, $outside] = $this->operator();
        $item = Item::factory()->for($tenant)->create(['units_per_pallet' => 80]);
        $this->signIn($operator);
        $data = [
            'receipt_flow' => 1, 'receipt_step' => 3, 'submission_token' => (string) Str::uuid(),
            'client_id' => $tenant->id, 'notify_on_confirmation' => 0,
            'receipt_number' => 'QA-ENTRADA-INC010',
        ];
        $line = [
            'item_id' => $item->id, 'lot' => 'QA-LOTE-INC010', 'quantity_units' => 80,
            'units_per_pallet' => 80, 'pallet_count' => 1,
        ];
        $this->postJson(route('goods-receipts.store'), $data + [
            'lines' => [$line + ['unlocated_warehouse_id' => $outside->id]],
        ])->assertForbidden();
        $this->post(route('goods-receipts.store'), $data + [
            'lines' => [$line + ['unlocated_warehouse_id' => $warehouse->id]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $receipt = GoodsReceipt::query()->where('receipt_number', 'QA-ENTRADA-INC010')->sole();
        $this->patch(route('goods-receipts.confirm', $receipt))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('goods_receipts', [
            'id' => $receipt->id, 'status' => GoodsReceipt::STATUS_CONFIRMED,
            'created_by' => $operator->id, 'confirmed_by' => $operator->id, 'stock_applied_by' => $operator->id,
        ]);
        $this->assertDatabaseHas('stock_pallets', [
            'item_id' => $item->id, 'quantity_units' => 80, 'unlocated_warehouse_id' => $warehouse->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'goods_receipt_confirmed', 'user_id' => $operator->id, 'user_name' => $operator->name,
        ]);
    }

    private function operator(): array
    {
        $this->seed(RoleSeeder::class);
        $this->withoutVite();
        $actor = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->sole())->create([
            'name' => 'Operaria de ensayo', 'username' => 'operaria.qa', 'email' => null,
            'active' => true, 'must_change_password' => false,
        ]);
        $tenant = Client::factory()->create(['active' => true]);
        $other = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->create(['client_id' => null, 'active' => true, 'name' => 'Nave QA asignada']);
        $outside = Warehouse::factory()->create(['client_id' => null, 'active' => true, 'name' => 'Nave QA fuera del ámbito']);
        $actor->operatorWarehouses()->attach($warehouse->id);
        OperationalTaskScope::query()->create([
            'user_id' => $actor->id, 'client_id' => $tenant->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);

        return [$actor, $tenant, $other, $warehouse, $outside];
    }

    private function stock(Client $client, Warehouse $warehouse, string $reference): StockPallet
    {
        $item = Item::factory()->for($client)->create(['sku' => $reference]);
        $location = Location::factory()->for($warehouse)->create(['code' => 'LOC-'.$reference, 'active' => true]);

        return StockPallet::factory()->for($item)->create([
            'location_id' => $location->id, 'lot' => $reference,
            'quantity_units' => 80, 'units_per_pallet' => 80, 'full_pallets' => 1, 'peaks_count' => 0, 'peak_1' => 0,
        ]);
    }

    private function signIn(User $actor): void
    {
        $actor->refresh();
        $this->actingAs($actor)->withSession(['operator_session_version' => (int) $actor->operator_session_version]);
    }
}
