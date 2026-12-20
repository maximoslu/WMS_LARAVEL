<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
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
}
