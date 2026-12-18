<?php

namespace Tests\Feature;

use App\Models\GoodsDispatch;
use App\Models\OrderProcessVersion;
use App\Services\Stock\OrderProcesses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\PickingWaveFixture;
use Tests\TestCase;

final class OrderProcessVersionTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_keeps_its_version_and_requires_current_load_evidence_in_sequence(): void
    {
        $this->withoutVite();
        config(['wms.picking_laboratory' => true, 'wms.order_process_laboratory' => true]);
        ['admin' => $admin, 'scope' => $scope, 'orders' => $orders, 'stock' => $stock] = PickingWaveFixture::make();
        $order = $orders[0];
        $line = $order->lines()->sole();
        $processes = app(OrderProcesses::class);
        $board = route('picking.index', ['scope' => implode(':', $scope), 'stage' => 'processes']);
        $this->actingAs($admin)->get($board)->assertOk()->assertSee('Plantillas de proceso');
        $this->postJson(route('picking.processes.publish'), $scope + ['template' => 'standard', 'steps' => ['weighing', 'verification']])
            ->assertUnprocessable();
        $this->post(route('picking.processes.publish'), $scope + ['template' => 'standard', 'steps' => ['verification', 'weighing']])
            ->assertRedirect($board)->assertSessionHasNoErrors();
        $version = OrderProcessVersion::query()->sole();
        $this->post(route('picking.processes.assign'), ['order_id' => $order->id, 'version_id' => $version->id])->assertRedirect();
        $next = $processes->publish($admin, $scope['client_id'], $scope['warehouse_id'], 'standard', ['quality']);
        $this->assertSame(2, $next->version);
        $this->postJson(route('picking.processes.assign'), ['order_id' => $order->id, 'version_id' => $next->id])->assertConflict();
        $this->post(route('dispatches.requests.generate', $order))->assertRedirect();
        $dispatch = GoodsDispatch::query()->sole();
        $entry = $dispatch->lines()->sole();
        $entry->update(['loaded_partial_units' => 6, 'confirmed_at' => now(), 'stock_pallet_id' => $stock[0]->id]);
        $assignment = $processes->assignment($order->id);
        $this->assertSame(1, $assignment->version);
        $this->get(route('dispatches.show', $dispatch))->assertOk()->assertSee('Estándar v1');
        $url = route('dispatches.process.check', $dispatch);
        $make = fn ($step, $load) => ['step' => $step, 'load' => $load, 'evidence' => 'Lectura física de laboratorio'];
        $load = $processes->checklist($dispatch, $assignment)['load'];
        $this->postJson($url, $make('weighing', $load) + ['weight_g' => 1300])->assertConflict();
        $unconfirmed = $dispatch->lines()->create([
            'item_id' => $line->item_id, 'line_type' => 'unit', 'sku' => $entry->sku, 'description' => $entry->description,
            'requested_units' => 1, 'pallets' => 0,
        ]);
        $partialFingerprint = $processes->checklist($dispatch, $assignment)['load'];
        $this->postJson($url, $make('verification', $partialFingerprint))->assertUnprocessable();
        $unconfirmed->delete();
        $this->post($url, $make('verification', $load))->assertRedirect()->assertSessionHasNoErrors();
        $entry->update(['loaded_partial_units' => 7]);
        $this->postJson($url, $make('weighing', $load) + ['weight_g' => 1300])->assertConflict();
        $load = $processes->checklist($dispatch->fresh(), $assignment)['load'];
        $this->post($url, $make('verification', $load))->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, $make('weighing', $load) + ['weight_g' => 1300])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, $make('weighing', $load) + ['weight_g' => 1300])->assertRedirect()->assertSessionHasNoErrors();
        $processes->guardDeparture($dispatch->fresh());
        $this->assertDatabaseCount('order_process_checks', 3);
        $entry->update(['loaded_partial_units' => 8]);
        $this->expectException(ValidationException::class);
        $processes->guardDeparture($dispatch->fresh());
    }
}
