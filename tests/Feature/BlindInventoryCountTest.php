<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LogisticUnit;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockInventorySchedule;
use App\Models\StockInventorySession;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryMovementService;
use App\Services\Pda\PdaIdentity;
use App\Services\Stock\BlindStockCount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\Support\BlindInventoryFixture as Fixture;
use Tests\TestCase;

class BlindInventoryCountTest extends TestCase
{
    use RefreshDatabase;

    public function test_panel_blind_pda_second_count_and_admin_approval_preserve_the_old_inventory(): void
    {
        ['admin' => $admin, 'counter' => $counter, 'recounter' => $recounter, 'batch' => $batch, 'scope' => $scope] = Fixture::make();
        $this->actingAs($admin)->get(route('stock.counts.create'))->assertOk()->assertSee('Programación cíclica');
        $old = $this->actingAs($counter)->post(route('stock.inventory.start'), [
            'client_id' => $scope['client_id'], 'scope_keys' => ['location:'.$batch->location_id],
        ])->assertRedirect();
        $legacy = StockInventorySession::query()->where('mode', 'verification')->sole();
        $old->assertRedirect(route('stock.inventory.show', $legacy));

        $payload = $scope + ['origin' => 'manual', 'operation_key' => (string) Str::uuid()];
        $this->actingAs($admin)->post(route('stock.counts.store'), $payload)->assertRedirect();
        $session = StockInventorySession::query()->where('mode', 'blind')->sole();
        $line = $session->countLines()->sole();
        $this->post(route('stock.counts.store'), $payload)->assertRedirect(route('stock.counts.show', $session));
        $this->assertSame(2, StockInventorySession::count());
        $this->get(route('stock.inventory.show', $session))->assertNotFound();

        $this->get(route('stock.counts.index'))->assertOk()->assertSee('Recuento #'.$session->id);
        $pda = route('pda.inventory.show', $session->id);
        $read = route('pda.inventory.read', [$session->id, $line->id]);
        $decision = route('stock.counts.decide', [$session, $line]);
        $this->actingAs($counter)->get($pda)->assertOk()->assertSee('Cantidad física en unidades')->assertDontSee('>137<', false);
        $this->get(route('stock.counts.show', $session))->assertForbidden();
        $this->post($decision, Fixture::approval())->assertForbidden();
        $this->from($pda)->post($read, array_replace(Fixture::reading(1), ['label' => 'AJENA']))->assertSessionHasErrors('count');
        $this->post($read, Fixture::reading(1))->assertRedirect($pda);
        $this->post($read, Fixture::reading(1))->assertRedirect($pda);
        $this->assertSame('second', $line->fresh()->state);
        $this->assertSame(1, $line->readings()->count());
        $this->assertSame(137, $batch->fresh()->quantity_units);

        $this->post($read, Fixture::reading(2))->assertForbidden();
        $this->actingAs($recounter)->get($pda)->assertOk()->assertSee('Segundo recuento')
            ->assertDontSee('>137<', false)->assertDontSee('value="129"', false);
        $this->post($read, Fixture::reading(2))->assertRedirect($pda);
        $this->assertSame(137, $batch->fresh()->quantity_units);
        $this->assertSame(0, InventoryMovement::query()->count());

        $this->actingAs($admin)->get(route('stock.counts.show', $session))->assertOk()->assertSee('Aprobar y ajustar')->assertSee('-8');
        $this->post($decision, Fixture::approval())->assertSessionHas('status');
        $this->post($decision, Fixture::approval())->assertSessionHas('status');
        $this->assertSame(129, $batch->fresh()->quantity_units);
        $this->assertFalse($session->fresh()->isInProgress());
        $this->assertTrue($legacy->fresh()->isInProgress());
        $movement = InventoryMovement::query()->sole();
        $this->assertSame(-8, $movement->units_delta);
        $this->assertSame('approved_inventory_count', $movement->source);
        $this->assertSame($admin->id, $line->fresh()->decided_by);
    }

    public function test_a_movement_even_when_the_quantity_returns_to_its_old_value_requires_new_readings(): void
    {
        ['admin' => $admin, 'counter' => $counter, 'recounter' => $recounter, 'batch' => $batch, 'scope' => $scope] = Fixture::make();
        $counts = app(BlindStockCount::class);
        $session = $counts->start($admin, $scope);
        $line = $session->countLines()->sole();
        $counts->read($counter, $session, $line, Fixture::reading(1));
        $counts->read($recounter, $session, $line, Fixture::reading(2));

        $ledger = app(InventoryMovementService::class);
        foreach ([138, 137] as $units) {
            $before = $ledger->snapshot($batch);
            $batch->update(['quantity_units' => $units]);
            $ledger->record($before, $ledger->snapshot($batch), InventoryMovement::CORRECTION, 'test-'.$units, Str::uuid()->toString());
        }

        $this->assertSame('stale', $counts->decide($admin, $session, $line, Fixture::approval()));
        $this->assertSame('stale', $line->fresh()->state);
        $this->assertSame(137, $batch->fresh()->quantity_units);
        $this->assertSame(2, InventoryMovement::count());
        $counts->decide($admin, $session, $line, array_replace(Fixture::approval(), ['decision' => 'restart']));
        $this->assertSame(2, $line->fresh()->version);
        $this->assertSame(2, $line->readings()->count());
        $counts->read($counter, $session, $line, Fixture::reading(1, 137, 2));
        $this->assertSame('matched', $line->fresh()->state);
        $this->assertFalse($session->fresh()->isInProgress());
    }

    public function test_recounts_must_agree_and_an_identified_logistic_unit_needs_its_specific_workflow(): void
    {
        ['admin' => $admin, 'counter' => $counter, 'recounter' => $recounter, 'batch' => $batch, 'scope' => $scope] = Fixture::make();
        $unit = LogisticUnit::query()->create([
            'client_id' => $batch->client_id, 'stock_pallet_id' => $batch->id, 'code' => 'WMS-112233445566778899AA',
            'status' => LogisticUnit::ACTIVE, 'kind' => 'bundle', 'contents' => ['pieces' => [['slot' => 0, 'quantity' => 137, 'serials' => []]]],
            'operation_key' => Str::uuid()->toString(), 'operation_index' => 0, 'operation_fingerprint' => str_repeat('a', 64),
        ]);

        $counts = app(BlindStockCount::class);
        $session = $counts->start($admin, $scope);
        $line = $session->countLines()->sole();
        $this->assertSame($unit->code, $line->identity['label']);
        $read = fn ($actor, $round, $units, $version = 1) => $counts->read(
            $actor, $session, $line, array_replace(Fixture::reading($round, $units, $version), ['label' => $unit->code]),
        );
        $read($counter, 1, 129);
        $read($recounter, 2, 130);
        $route = route('stock.counts.decide', [$session, $line]);
        $this->actingAs($admin)->post($route, Fixture::approval())->assertSessionHasErrors('count');
        $this->post($route, array_replace(Fixture::approval(), ['decision' => 'restart']))->assertSessionHas('status');
        $read($counter, 1, 129, 2);
        $read($recounter, 2, 129, 2);
        $this->post($route, array_replace(Fixture::approval(), ['version' => 2]))->assertSessionHasErrors('count');
        $this->post($route, array_replace(Fixture::approval(), ['version' => 2, 'decision' => 'dismiss']))->assertSessionHas('status');
        $this->assertSame('dismissed', $line->fresh()->state);
        $this->assertSame(137, $batch->fresh()->quantity_units);
        $this->assertSame(137, $unit->fresh()->quantity());
        $this->assertSame(0, InventoryMovement::count());
    }

    public function test_cycle_and_reported_shortage_are_scoped_by_client_zone_and_article(): void
    {
        ['admin' => $admin, 'item' => $item, 'client' => $client, 'scope' => $scope, 'warehouse' => $warehouse, 'batch' => $batch] = Fixture::make();
        $outside = Location::factory()->for($warehouse)->create(['zone' => 'Otra zona', 'code' => 'Z-01']);
        StockPallet::factory()->create(['item_id' => $item->id, 'location_id' => $outside->id]);
        $unclassified = Item::factory()->for($client)->create(['sku' => 'OTRO-SKU']);
        StockPallet::factory()->create(['item_id' => $unclassified->id, 'location_id' => $batch->location_id]);
        $this->actingAs($admin)->post(route('stock.counts.classify'), ['client_id' => $client->id, 'sku' => $item->sku, 'abc' => 'A'])->assertSessionHas('status');
        $this->post(route('stock.counts.schedule'), $scope + ['abc' => 'A', 'interval_days' => 7, 'next_date' => today()->toDateString()])
            ->assertSessionHas('status');
        $this->artisan('wms:inventory-counts:generate')->expectsOutput('1 recuentos cíclicos creados.')->assertSuccessful();
        $this->artisan('wms:inventory-counts:generate')->expectsOutput('0 recuentos cíclicos creados.')->assertSuccessful();
        $this->assertSame(today()->addDays(7)->toDateString(), StockInventorySchedule::query()->sole()->next_date->toDateString());
        $cycle = StockInventorySession::query()->sole();
        $this->assertSame('cycle', $cycle->scope_filters['origin']);
        $this->assertSame($batch->id, $cycle->countLines()->sole()->stock_pallet_id);
        $this->travel(7)->days();
        $this->artisan('wms:inventory-counts:generate')->expectsOutput('0 recuentos cíclicos creados.')->assertSuccessful();

        $shortage = $scope + [
            'origin' => 'shortage', 'operation_key' => Str::uuid()->toString(), 'location_code' => 'A-01',
            'sku' => $item->sku, 'shortage_reference' => 'Parte ficticio PR-5',
        ];
        $this->post(route('stock.counts.store'), $shortage)->assertSessionHas('status');
        $session = StockInventorySession::latest('id')->firstOrFail();
        $this->assertSame('Parte ficticio PR-5', $session->scope_filters['shortage_reference']);
        $this->assertSame($batch->id, $session->countLines()->sole()->stock_pallet_id);
    }

    public function test_registered_pda_pin_only_displays_assigned_counts_for_the_device_warehouse(): void
    {
        ['admin' => $admin, 'counter' => $counter, 'scope' => $scope, 'warehouse' => $warehouse, 'client' => $client, 'batch' => $batch] = Fixture::make();
        foreach ([$admin, $counter] as $operator) {
            OperationalTaskScope::query()->create([
                'client_id' => $client->id, 'warehouse_id' => $warehouse->id,
                'user_id' => $operator->id, 'enabled' => true,
            ]);
        }
        $session = app(BlindStockCount::class)->start($admin, $scope);
        $otherWarehouse = Warehouse::factory()->for($client)->create(['active' => true, 'code' => 'OTRA-07']);
        $otherLocation = Location::factory()->for($otherWarehouse)->create(['zone' => $scope['zone'], 'code' => 'A-01']);
        StockPallet::factory()->create(['item_id' => $batch->item_id, 'location_id' => $otherLocation->id]);
        $other = app(BlindStockCount::class)->start($admin, array_replace($scope, ['warehouse_id' => $otherWarehouse->id]));
        $device = $this->actingAs($admin)->postJson(route('pda.devices.store'), [
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'label' => 'Terminal U07',
        ])->assertOk()->getCookie(PdaIdentity::DEVICE_COOKIE)->getValue();
        $this->postJson(route('pda.pins.store'), [
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'user_id' => $counter->id, 'pin' => '012739', 'pin_confirmation' => '012739',
        ])->assertOk();
        Auth::forgetGuards();
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40))->withCookie(PdaIdentity::DEVICE_COOKIE, $device);
        $token = $this->postJson(route('pda.login'), ['email' => $counter->email, 'pin' => '012739'])
            ->assertOk()->getCookie(PdaIdentity::SESSION_COOKIE)->getValue();
        $this->withCookie(PdaIdentity::SESSION_COOKIE, $token)->get(route('pda.inventory.index'))->assertOk()
            ->assertSee('Recuento #'.$session->id)->assertDontSee('Recuento #'.$other->id);
        $this->get(route('pda.inventory.show', $other->id))->assertNotFound();
        $this->get(route('pda.inventory.show', $session->id))->assertOk()->assertSee('LAB-MAT-001');
        $line = $session->countLines()->sole();
        $this->post(route('pda.inventory.read', [$session->id, $line->id]), Fixture::reading(1))->assertRedirect();
        $this->assertSame('second', $line->fresh()->state);
    }

    public function test_a_client_or_other_tenant_operator_cannot_access_blind_lines(): void
    {
        ['admin' => $admin, 'scope' => $scope] = Fixture::make();
        $session = app(BlindStockCount::class)->start($admin, $scope);
        $operator = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->firstOrFail())->create();
        $this->actingAs($operator)->get(route('pda.inventory.show', $session->id))->assertNotFound();
        $client = User::factory()->withRole(Role::query()->where('slug', Role::CLIENTE)->firstOrFail())
            ->create(['client_id' => $scope['client_id']]);
        $this->actingAs($client)->get(route('stock.counts.index'))->assertForbidden();
        $this->get(route('pda.inventory.show', $session->id))->assertForbidden();
    }
}
