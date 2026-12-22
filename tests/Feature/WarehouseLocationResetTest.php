<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehousePlanRevision;
use App\Services\WarehouseVisual\WarehouseLocationReset;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class WarehouseLocationResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_from_plan_retires_old_ids_and_preserves_every_other_inventory_field_and_warehouse(): void
    {
        [$manager, $site, $location, $batch, $item] = $this->nave();
        $other = Warehouse::factory()->create(['code' => 'N19', 'client_id' => $site->client_id]);
        $otherLocation = Location::factory()->for($other)->create(['code' => $location->code]);
        $otherBatch = StockPallet::factory()->for($item)->create(['location_id' => $otherLocation->id]);
        $otherBefore = $otherBatch->fresh()->getRawOriginal();
        $before = $batch->fresh()->getRawOriginal();

        $this->actingAs($manager)->get(route('warehouse-designer.show', $site->id))
            ->assertOk()->assertSee('Reiniciar ubicaciones');
        $draft = $this->savePlan($site);
        $preview = $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 1])
            ->assertOk()->assertJsonPath('stock', 1)->assertJsonPath('defaults', 1)
            ->assertJsonPath('retire.0', 'N23U1')->assertJsonPath('create.0', 'N23U1')->assertJsonCount(0, 'blockers')->json();
        $this->assertSame($location->id, $batch->fresh()->location_id);
        $this->assertSame(0, WarehousePlanRevision::query()->where('scenario', WarehouseLocationReset::BACKUP)->count());

        $response = $this->reset($site, $preview['token'])->assertOk()
            ->assertJsonPath('unlocated', 1)->assertJsonPath('retired', 1)->assertJsonPath('created', 1);
        $fresh = $batch->fresh();
        $columns = ['location_id', 'location_text', 'unlocated_warehouse_id'];
        $this->assertEquals(Arr::except($before, $columns), Arr::except($fresh->getRawOriginal(), $columns));
        $this->assertNull($fresh->location_id);
        $this->assertNull($fresh->location_text);
        $this->assertSame($site->id, $fresh->unlocatedWarehouse->id);
        $this->assertTrue(StockPallet::query()->inWarehouse($site->id)->whereKey($batch->id)->exists());
        $this->assertFalse(StockPallet::query()->inWarehouse($other->id)->whereKey($batch->id)->exists());
        $this->assertEquals($otherBefore, $otherBatch->fresh()->getRawOriginal());
        $this->assertFalse($location->fresh()->active);
        $this->assertSame('N23U1', $location->fresh()->code);
        $this->assertTrue($location->fresh()->retired());
        $new = $site->locations()->sole();
        $this->assertNotSame($location->id, $new->id);
        $this->assertSame($location->code, $new->code);
        $this->assertNull($item->fresh()->default_location_id);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->getJson($this->route('state', $site))->assertJsonPath('document.objects.0.x', $draft['objects'][0]['x'])
            ->assertJsonPath('document.links.0.location_id', $new->id);
        $this->getJson(route('warehouse-visual.map', $site->id).'?scenario=__reinicio_ubicaciones')->assertNotFound();
        $this->getJson(route('warehouse-visual.map', $site->id))->assertJsonCount(0, 'scenarios');
        $backup = WarehousePlanRevision::query()->findOrFail($response->json('backup'));
        $payload = json_decode(Crypt::decryptString($backup->geometry['payload']), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($location->id, $payload['stock'][0]['location_id']);
        $this->assertEquals(Arr::except($before, 'unlocated_warehouse_id'), Arr::except($payload['stock'][0], 'unlocated_warehouse_id'));
        $this->assertSame($manager->id, $backup->created_by);
        $this->reset($site, $preview['token'])->assertConflict();
        $this->patch(route('locations.toggle-active', $location), [])->assertStatus(409);
    }

    public function test_sealed_backup_recovers_original_links_and_stock_in_the_isolated_database(): void
    {
        [$manager, $site, $location, $batch, $item] = $this->nave();
        $this->actingAs($manager);
        $before = $batch->fresh()->getRawOriginal();
        $this->savePlan($site);
        $preview = $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 1])->assertOk()->json();
        $result = $this->reset($site, $preview['token'])->assertOk()->json();

        $this->artisan('wms:locations:recover', ['reference' => $result['backup']])->assertSuccessful();
        $this->assertNull($batch->fresh()->location_id);
        $this->artisan('wms:locations:recover', ['reference' => $result['backup'], '--apply' => true])->assertSuccessful();
        $this->assertSame($location->id, $site->locations()->sole()->id);
        $this->assertSame($location->id, $item->fresh()->default_location_id);
        $this->assertEquals($before, $batch->fresh()->getRawOriginal());
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->artisan('wms:locations:recover', ['reference' => $result['backup'], '--apply' => true])->assertFailed();
    }

    public function test_later_keeps_the_designed_geometry_and_publication_creates_new_locations(): void
    {
        [$manager, $site, $location, $batch] = $this->nave();
        $this->actingAs($manager);
        $this->savePlan($site);
        $preview = $this->postJson($this->route('reset-preview', $site), ['mode' => 'later', 'version' => 1])
            ->assertOk()->assertJsonCount(0, 'create')->json();
        $this->reset($site, $preview['token'], 'later')->assertOk()->assertJsonPath('created', 0);
        $this->assertFalse($site->locations()->exists());
        $state = $this->getJson($this->route('state', $site))->assertJsonCount(1, 'document.objects')
            ->assertJsonCount(0, 'document.links')->json();
        $review = $this->postJson($this->route('preview', $site), ['document' => $state['document']])
            ->assertOk()->assertJsonCount(0, 'conflicts')->assertJsonCount(1, 'new')->assertJsonPath('already_published', false)->json();
        $this->postJson($this->route('publish', $site), ['version' => $state['version'], 'token' => $review['token'], 'confirmed' => true])
            ->assertOk()->assertJsonPath('created', 1);
        $this->assertNull($batch->fresh()->location_id);
        $this->assertSame($site->id, $batch->fresh()->unlocated_warehouse_id);
        $this->assertTrue($location->fresh()->retired());
        $this->expectException(QueryException::class);
        DB::table('stock_pallets')->where('id', $batch->id)->update(['location_id' => $location->id]);
    }

    public function test_blocks_reservations_including_after_preview_and_forbids_non_superadministration(): void
    {
        [$manager, $site, $location, $batch] = $this->nave();
        $admin = User::factory()->create(['role_id' => Role::query()->where('slug', Role::ADMINISTRACION)->firstOrFail()->id, 'client_id' => null]);
        OperationalTaskScope::query()->create(['user_id' => $admin->id, 'warehouse_id' => $site->id, 'client_id' => $site->client_id, 'enabled' => true]);
        $this->actingAs($admin)->get(route('warehouse-designer.show', $site->id))
            ->assertOk()->assertDontSee('Reiniciar ubicaciones');
        $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 1])->assertForbidden();
        $this->reset($site, str_repeat('0', 64))->assertForbidden();

        $this->actingAs($manager);
        $this->savePlan($site);
        $preview = $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 1])->assertOk()->json();
        $order = MerchandiseRequest::factory()->create(['client_id' => $site->client_id]);
        $line = MerchandiseRequestLine::factory()->create(['merchandise_request_id' => $order->id, 'item_id' => $batch->item_id]);
        StockReservation::query()->create(['client_id' => $site->client_id, 'merchandise_request_id' => $order->id,
            'merchandise_request_line_id' => $line->id, 'stock_pallet_id' => $batch->id, 'remaining_units' => 1]);
        $this->reset($site, $preview['token'])->assertConflict();
        $blocked = $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 1])
            ->assertOk()->assertJsonPath('blockers.Reservas activas', 1)->json();
        $this->reset($site, $blocked['token'])->assertUnprocessable();
        $this->assertSame($location->id, $batch->fresh()->location_id);
        $this->assertDatabaseCount('warehouse_plan_revisions', 1);
    }

    public function test_blocks_open_receipts_linked_to_the_warehouse_and_checks_the_confirmation(): void
    {
        [$manager, $site, $location, $batch] = $this->nave();
        $this->actingAs($manager);
        $this->savePlan($site);
        $receipt = GoodsReceipt::factory()->create(['client_id' => $site->client_id, 'status' => GoodsReceipt::STATUS_DRAFT]);
        GoodsReceiptLine::factory()->create(['goods_receipt_id' => $receipt->id, 'location_id' => $location->id]);
        $preview = $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 1])
            ->assertOk()->assertJsonPath('blockers.Entradas pendientes', 1)->json();
        $this->reset($site, $preview['token'])->assertUnprocessable();
        $this->postJson($this->route('reset', $site), [
            'mode' => 'plan', 'version' => 1, 'token' => $preview['token'],
            'confirmation' => 'N19', 'exclusive_window' => true,
        ])->assertUnprocessable()->assertJsonPath('message', 'El código de confirmación no coincide con esta nave.');
        $this->assertSame($location->id, $batch->fresh()->location_id);
        $this->assertTrue($location->fresh()->active);
    }

    private function nave(): array
    {
        $this->seed(RoleSeeder::class);
        $manager = User::factory()->create(['role_id' => Role::query()->where('slug', Role::SUPERADMIN)->firstOrFail()->id, 'client_id' => null]);
        $site = Warehouse::factory()->create(['code' => 'N23', 'name' => 'Nave 23', 'client_id' => Client::factory()->create()->id]);
        $location = Location::factory()->for($site)->create(['code' => 'N23U1', 'active' => true]);
        $item = Item::factory()->create(['client_id' => $site->client_id, 'default_location_id' => $location->id]);
        $batch = StockPallet::factory()->for($item)->create([
            'location_id' => $location->id, 'quantity_units' => 80, 'pallet_code' => 'LAB-001',
            'lot' => 'LAB-2026', 'shelf_life' => ['expiry' => '2027-01-15'],
        ]);

        return [$manager, $site, $location, $batch, $item];
    }

    private function savePlan(Warehouse $site): array
    {
        $plan = ['width' => 10000, 'depth' => 15000, 'height' => 6000, 'orientation' => 'N',
            'pattern' => 'MAXIMO', 'background' => null, 'models' => [],
            'objects' => [['id' => 'u1', 'type' => 'floor', 'label' => 'Suelo', 'x' => 1000, 'y' => 1000,
                'z' => 0, 'width' => 1000, 'depth' => 1000, 'height' => 100, 'turn' => 0]],
            'links' => [['key' => 'antiguo', 'location_id' => $site->locations()->sole()->id]],
        ];
        $this->postJson($this->route('save', $site), ['document' => $plan, 'version' => 0])->assertCreated();

        return $plan;
    }

    private function route(string $action, Warehouse $warehouse): string
    {
        return route('warehouse-designer.'.$action, $warehouse->id);
    }

    private function reset(Warehouse $site, string $token, string $mode = 'plan')
    {
        return $this->postJson($this->route('reset', $site), [
            'mode' => $mode, 'version' => 1, 'token' => $token,
            'confirmation' => $site->code, 'exclusive_window' => true,
        ]);
    }
}
