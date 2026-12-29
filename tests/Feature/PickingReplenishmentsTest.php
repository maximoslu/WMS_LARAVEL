<?php

namespace Tests\Feature;

use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\InventoryMovement;
use App\Models\LocationCapacitySetting;
use App\Models\MerchandiseRequest;
use App\Models\PickingReplenishment;
use App\Models\PickingReplenishmentRule;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\PickingWaveFixture;
use Tests\TestCase;

class PickingReplenishmentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_orders_share_a_replenishment_and_one_real_transfer_reconciles_it(): void
    {
        $this->withoutVite();
        config(['wms.picking_laboratory' => true, 'wms.picking_replenishment_laboratory' => true]);
        ['admin' => $admin, 'scope' => $scope, 'first' => $first, 'station' => $picking, 'stock' => $stock, 'orders' => $orders] = PickingWaveFixture::make();
        $body = $scope + ['item_id' => $stock[0]->item_id, 'reserve_location_id' => $first->id,
            'picking_location_id' => $picking->id, 'minimum_units' => 4, 'maximum_units' => 20];
        $held = StockReservation::query()->sum('remaining_units');
        $this->actingAs($admin)->post(route('picking.replenishment.store'), $body)->assertRedirect()->assertSessionHasNoErrors();
        $rule = PickingReplenishmentRule::query()->sole();
        $url = route('picking.replenishment.plan', $rule);
        $operation = ['operation_key' => (string) Str::uuid()];
        $this->post($url, $operation)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, $operation)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, ['operation_key' => (string) Str::uuid()])->assertRedirect()->assertSessionHasNoErrors();
        $job = PickingReplenishment::query()->sole();
        $this->assertSame(13, $job->quantity_units);
        $this->assertEqualsCanonicalizing(array_column($orders, 'id'), $job->assessment['order_ids']);
        $this->assertSame('urgent', $job->assessment['priority']);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->postJson(route('picking.replenishment.store'), ['maximum_units' => 30] + $body)->assertUnprocessable();
        $board = ['scope' => implode(':', $scope), 'stage' => 'replenishment', 'receipts_for' => $job->id];
        $this->get(route('picking.index', $board))->assertOk()->assertSee('Todavía no consta un comprobante');

        $relocation = ['client_id' => $scope['client_id'], 'item_id' => $body['item_id'], 'stock_pallet_id' => $stock[0]->id,
            'relocation_mode' => 'split'];
        $this->post(route('stock.relocations.store'), $relocation + [
            'allocations' => [['location_id' => $picking->id, 'units' => 1]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $unrelated = InventoryMovement::query()->sole();
        $close = route('picking.replenishment.close', $job);
        $this->postJson($close, ['action' => 'verify', 'movement_id' => $unrelated->id])->assertUnprocessable();

        $this->post(route('stock.relocations.store'), $relocation + [
            'allocations' => [['location_id' => $picking->id, 'units' => $job->quantity_units]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $move = InventoryMovement::query()->latest('id')->firstOrFail();
        $this->get(route('picking.index', $board))->assertOk()->assertSee('Movimiento '.$move->id.' ·')
            ->assertDontSee('Movimiento '.$unrelated->id.' ·');
        $this->post($close, ['action' => 'verify', 'movement_id' => $move->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($close, ['action' => 'verify', 'movement_id' => $move->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($move->id, $job->fresh()->inventory_movement_id);
        $this->assertSame(16, $stock[0]->fresh()->quantity_units);
        $this->assertSame(14, (int) StockPallet::query()->where('location_id', $picking->id)->sum('quantity_units'));
        $this->assertSame(60, (int) StockPallet::query()->sum('quantity_units'));
        $this->assertEquals($held, StockReservation::query()->sum('remaining_units'));
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->postJson($url, ['operation_key' => (string) Str::uuid()])->assertUnprocessable();
        $this->assertDatabaseCount('picking_replenishments', 1);

        $external = User::factory()->withRole($admin->role)->create();
        $this->actingAs($external)->postJson($url, ['operation_key' => (string) Str::uuid()])->assertNotFound();
        $this->postJson($close, ['action' => 'verify', 'movement_id' => $move->id])->assertNotFound();
    }

    public function test_a_partially_shipped_orders_reserve_counts_but_a_prepared_lot_cannot_supply_a_replenishment(): void
    {
        $this->withoutVite();
        config(['wms.picking_laboratory' => true, 'wms.picking_replenishment_laboratory' => true]);
        ['admin' => $admin, 'client' => $client, 'scope' => $scope, 'first' => $origin, 'station' => $picking,
            'stock' => $stock, 'orders' => $orders] = PickingWaveFixture::make();
        $orders[0]->update(['status' => MerchandiseRequest::STATUS_PARTIALLY_FULFILLED]);
        $dispatch = GoodsDispatch::factory()->for($client)->for($orders[0])->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->create([
            'item_id' => $stock[0]->item_id, 'stock_pallet_id' => $stock[0]->id,
            'confirmed_at' => now(), 'loaded_pallets' => 0, 'loaded_partial_units' => 1,
        ]);
        $alternative = StockPallet::factory()->for($stock[0]->item)->for($origin)->create([
            'lot' => 'L-ALTERNATIVO', 'quantity_units' => 3, 'units_per_pallet' => 0, 'full_pallets' => 0,
            'peaks_count' => 0, 'peak_1' => 0, 'warehouse_pallets' => null,
            'shelf_life' => ['expiry' => today()->addDays(10)->toDateString()],
        ]);
        $held = (int) StockReservation::query()->sum('remaining_units');

        $this->actingAs($admin)->post(route('picking.replenishment.store'), $scope + [
            'item_id' => $stock[0]->item_id, 'reserve_location_id' => $origin->id,
            'picking_location_id' => $picking->id, 'minimum_units' => 4, 'maximum_units' => 20,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $plan = route('picking.replenishment.plan', PickingReplenishmentRule::query()->sole());
        $this->post($plan, ['operation_key' => Str::uuid()->toString()])->assertRedirect()->assertSessionHasNoErrors();
        $job = PickingReplenishment::query()->sole();
        $this->assertSame($alternative->id, $job->stock_pallet_id);
        $this->assertSame(3, $job->quantity_units);
        $this->assertSame(13, $job->assessment['demand_units']);
        $this->assertSame(10, $job->assessment['uncovered_units']);
        $this->get(route('picking.index', ['scope' => implode(':', $scope), 'stage' => 'replenishment']))
            ->assertOk()->assertSee('Quedan 10 uds. por cubrir después de esta propuesta.');
        $this->assertSame($held, (int) StockReservation::query()->sum('remaining_units'));
        $this->assertSame(30, $stock[0]->fresh()->quantity_units);
        $this->assertSame(3, $alternative->fresh()->quantity_units);
        $this->assertDatabaseCount('inventory_movements', 0);

        $this->post(route('picking.replenishment.close', $job), ['action' => 'cancel', 'reason' => 'Ensayo ficticio'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $alternative->update(['quantity_units' => 0]);
        $this->postJson($plan, ['operation_key' => Str::uuid()->toString()])->assertUnprocessable()
            ->assertJsonValidationErrors('replenishment');
        $this->assertDatabaseCount('picking_replenishments', 1);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_planning_checks_accredited_height_and_capacity_without_creating_any_task(): void
    {
        $this->withoutVite();
        config(['wms.picking_laboratory' => true, 'wms.picking_replenishment_laboratory' => true]);
        ['admin' => $admin, 'scope' => $scope, 'first' => $origin, 'station' => $picking, 'stock' => $stock] = PickingWaveFixture::make();
        $stock[0]->item->update(['catalog' => ['length_mm' => 400, 'width_mm' => 250, 'height_mm' => 1100]]);
        $heightLimit = [
            'status' => 'accredited', 'value' => ['length_mm' => 800, 'width_mm' => 800, 'height_mm' => 1000, 'orientation' => 'upright'],
        ];
        $capacity = LocationCapacitySetting::query()->create(['location_id' => $picking->id, 'version' => 1, 'facts' => ['dimensions' => $heightLimit]]);
        $this->actingAs($admin)->post(route('picking.replenishment.store'), $scope + [
            'item_id' => $stock[0]->item_id, 'reserve_location_id' => $origin->id,
            'picking_location_id' => $picking->id, 'minimum_units' => 4, 'maximum_units' => 20,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $plan = route('picking.replenishment.plan', PickingReplenishmentRule::query()->sole());
        $this->postJson($plan, ['operation_key' => Str::uuid()->toString()])->assertUnprocessable()
            ->assertJsonValidationErrors(['replenishment' => 'La mercancía supera altura útil de la ubicación.']);

        $capacity->update(['facts' => ['product_units' => ['status' => 'accredited', 'value' => 12]]]);
        $this->postJson($plan, ['operation_key' => Str::uuid()->toString()])->assertUnprocessable()
            ->assertJsonValidationErrors(['replenishment' => 'No queda capacidad suficiente en unidades de producto.']);

        $this->assertDatabaseCount('picking_replenishments', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertSame(30, $stock[0]->fresh()->quantity_units);
    }
}
