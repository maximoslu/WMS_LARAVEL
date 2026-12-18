<?php

namespace Tests\Feature;

use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\MerchandiseRequest;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\Logistics\PalletPreparationAuthorization;
use App\Services\MerchandiseRequests\MerchandiseRequestFulfillmentService;
use App\Services\Stock\LogisticUnits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\PickingWaveFixture;
use Tests\TestCase;

final class CommercialHandlingTest extends TestCase
{
    use RefreshDatabase;

    public function test_delivery_reserves_and_dispatches_real_full_pallets_without_changing_original_demand(): void
    {
        config(['deca.dispatch.enabled' => false]);
        ['admin' => $admin, 'client' => $client, 'warehouse' => $warehouse, 'first' => $first] = PickingWaveFixture::make();
        $item = $client->items()->create(['sku' => 'DEL-LAB', 'description' => 'Palé homogéneo ficticio', 'units_per_pallet' => 5000,
            'active' => true, 'merchandise_management_mode' => 'pallets']);
        $stock = StockPallet::factory()->for($item)->for($first)->create([
            'lot' => 'DEL-5000', 'units_per_pallet' => 5000, 'full_pallets' => 3, 'quantity_units' => 15000,
            'peaks_count' => 0, 'peak_1' => 0, 'warehouse_pallets' => 3,
        ]);
        $order = MerchandiseRequest::factory()->for($client)->create();
        $line = $order->lines()->create(['item_id' => $item->id, 'sku' => $item->sku, 'description' => $item->description,
            'line_type' => 'pallet', 'units_per_pallet' => 5000, 'requested_pallets' => 0, 'requested_peaks' => 0, 'requested_units' => 9000, 'required_units' => 9000]);
        $client->update(['logistics_preparation' => ['rule' => 'round_up', 'allow_fractioning' => false, 'max_difference_units' => 1000]]);
        $matriculas = app(LogisticUnits::class);
        $codes = collect(range(1, 2))->map(fn () => $matriculas->issue($stock, 0, [], (string) Str::uuid(), $admin)->code)->all();
        $workflow = app(PalletPreparationAuthorization::class);
        $key = (string) Str::uuid();
        $authorization = $workflow->authorize($admin, $order, $line->id, $warehouse->id, $codes, 'Acuerdo de palés completos', $key);
        $this->assertSame($authorization, $workflow->authorize($admin, $order, $line->id, $warehouse->id, $codes, 'Acuerdo de palés completos', $key));
        $this->assertSame(9000, $line->fresh()->requiredUnits());
        $this->assertSame(10000, $line->fresh()->fulfillmentTargetUnits());
        $this->assertSame(10000, (int) StockReservation::query()->where('merchandise_request_line_id', $line->id)->active()->sum('remaining_units'));
        $this->assertSame(15000, $stock->fresh()->quantity_units);

        $this->actingAs($admin)->post(route('dispatches.requests.generate', $order))->assertRedirect()->assertSessionHasNoErrors();
        $dispatch = GoodsDispatch::query()->where('merchandise_request_id', $order->id)->sole();
        $load = $dispatch->lines()->sole();
        $this->assertSame(2, $load->requestedPallets());
        $this->assertSame(10000, $load->requested_units);
        $dispatch->update(['camion_propio' => true, 'vehicle_type' => 'rigido', 'vehicle_plate' => '4321ABC']);
        $departure = app(GoodsDispatchWorkflowService::class);
        $departure->confirmLoading($dispatch, [
            ['line_id' => $load->id, 'line_type' => 'pallet', 'stock_pallet_id' => $stock->id, 'item_id' => $item->id,
                'units_per_pallet' => 5000, 'loaded_pallets' => 2, 'allocations' => [[
                    'stock_pallet_id' => $stock->id, 'units_per_pallet' => 5000, 'loaded_pallets' => 2, 'loaded_partial_units' => 0,
                    'logistic_unit_codes' => $codes,
                ]]],
        ], $admin);
        $departure->changeStatus($dispatch, GoodsDispatch::STATUS_SENT, $admin);
        $departure->changeStatus($dispatch->fresh(), GoodsDispatch::STATUS_SENT, $admin);
        $this->assertSame(5000, $stock->fresh()->quantity_units);
        $this->assertSame(-10000, (int) InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->sum('units_delta'));
        $this->assertSame(10000, app(MerchandiseRequestFulfillmentService::class)->summary($order->fresh())['served_units']);
        $this->assertSame(0, (int) StockReservation::query()->where('merchandise_request_line_id', $line->id)->sum('remaining_units'));
        $this->get(route('dispatches.requests.show', $order))->assertOk()->assertSee('9.000 solicitadas')
            ->assertSee('10.000 autorizadas')->assertSee('10.000 expedidas')->assertSee('Acuerdo de palés completos')
            ->assertDontSee('Exceso operativo');
    }

    public function test_rounding_uses_each_pallet_actual_quantity_and_refuses_unauthorized_preparation(): void
    {
        config(['deca.dispatch.enabled' => false]);
        ['admin' => $admin, 'client' => $client, 'warehouse' => $warehouse, 'first' => $location] = PickingWaveFixture::make();
        $client->update(['logistics_preparation' => ['rule' => 'round_up', 'allow_fractioning' => false, 'max_difference_units' => 1000]]);
        $item = $client->items()->create(['sku' => 'DEL-DIFF', 'description' => 'Palés de dos formatos', 'active' => true,
            'units_per_pallet' => 5000, 'merchandise_management_mode' => 'pallets']);
        $order = MerchandiseRequest::factory()->for($client)->create();
        $line = $order->lines()->create(['item_id' => $item->id, 'line_type' => 'pallet', 'requested_units' => 9000,
            'required_units' => 9000, 'requested_pallets' => 0, 'units_per_pallet' => 5000]);
        $this->actingAs($admin)->postJson(route('dispatches.requests.generate', $order))->assertUnprocessable();
        $this->assertDatabaseCount('goods_dispatches', 0);
        $matriculas = app(LogisticUnits::class);
        $pallets = collect([5000, 4700])->map(function (int $quantity) use ($matriculas, $admin, $item, $location): array {
            $batch = StockPallet::factory()->for($item)->for($location)->create([
                'units_per_pallet' => $quantity, 'full_pallets' => 1, 'quantity_units' => $quantity, 'warehouse_pallets' => 1,
                'peak_1' => 0, 'peak_2' => 0, 'peaks_count' => 0,
            ]);

            return [$batch, $matriculas->issue($batch, 0, [], (string) Str::uuid(), $admin)];
        });
        $authorization = app(PalletPreparationAuthorization::class)->authorize($admin, $order, $line->id, $warehouse->id,
            $pallets->map(fn (array $pair) => $pair[1]->code)->all(), 'Formatos físicos verificados', (string) Str::uuid());
        $this->assertSame(9700, $authorization['authorized_units']);
        $this->assertSame(9000, $line->fresh()->requiredUnits());
        $this->assertEqualsCanonicalizing([5000, 4700], array_column($authorization['pallets'], 'quantity_units'));
        $this->assertSame(9700, (int) StockReservation::query()->where('merchandise_request_line_id', $line->id)->active()->sum('remaining_units'));

        $redirect = $this->post(route('dispatches.requests.generate', $order), ['return_to_request' => true])->assertSessionHasNoErrors();
        $dispatch = $order->goodsDispatches()->sole();
        $redirect->assertRedirect(route('dispatches.show', $dispatch));
        $this->get(route('dispatches.show', $dispatch))->assertOk()->assertSee('5.000')->assertSee('4.700');
        $dispatch->update(['camion_propio' => true, 'vehicle_type' => 'rigido', 'vehicle_plate' => '4321ABC']);
        $byBatch = $pallets->keyBy(fn (array $pair) => $pair[0]->id);
        $payload = $dispatch->lines()->get()->map(function ($load) use ($byBatch): array {
            [$batch, $pallet] = $byBatch->get($load->stock_pallet_id);

            return ['line_id' => $load->id, 'line_type' => 'pallet', 'stock_pallet_id' => $batch->id, 'item_id' => $batch->item_id,
                'units_per_pallet' => $batch->units_per_pallet, 'loaded_pallets' => 1, 'allocations' => [[
                    'stock_pallet_id' => $batch->id, 'units_per_pallet' => $batch->units_per_pallet, 'loaded_pallets' => 1,
                    'loaded_partial_units' => 0, 'logistic_unit_codes' => [$pallet->code],
                ]]];
        })->all();
        $workflow = app(GoodsDispatchWorkflowService::class);
        $workflow->confirmLoading($dispatch, $payload, $admin);
        $workflow->changeStatus($dispatch, GoodsDispatch::STATUS_SENT, $admin);
        $this->assertSame(9700, $dispatch->fresh()->loadedUnitsCount());
        $this->assertSame(-9700, (int) InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->sum('units_delta'));
    }

    public function test_exact_and_mixed_profiles_keep_the_native_nine_thousand_unit_circuits(): void
    {
        config(['deca.dispatch.enabled' => false]);
        foreach (['units', 'mixed'] as $mode) {
            ['admin' => $admin, 'client' => $client, 'first' => $location] = PickingWaveFixture::make();
            $client->update(['logistics_preparation' => ['rule' => 'exact', 'allow_fractioning' => true, 'max_difference_units' => 0]]);
            $pallet = $mode === 'mixed';
            $item = $client->items()->create(['sku' => 'DEL-'.$mode, 'description' => 'Artículo ficticio', 'active' => true,
                'units_per_pallet' => 5000, 'merchandise_management_mode' => $pallet ? 'units_and_pallets' : $mode]);
            $stock = StockPallet::factory()->for($item)->for($location)->create([
                'units_per_pallet' => $pallet ? 5000 : 0, 'full_pallets' => $pallet ? 1 : 0, 'quantity_units' => 9000,
                'warehouse_pallets' => $pallet ? 2 : 0, 'peak_1' => $pallet ? 4000 : 0, 'peak_2' => 0, 'peaks_count' => $pallet ? 1 : 0,
            ]);
            $order = MerchandiseRequest::factory()->for($client)->create();
            $type = $pallet ? 'pallet' : 'unit';
            $line = $order->lines()->create(['item_id' => $item->id, 'sku' => $item->sku, 'line_type' => $type,
                'requested_units' => 9000, 'required_units' => 9000, 'units_per_pallet' => $pallet ? 5000 : 0, 'requested_pallets' => 0]);
            $this->actingAs($admin)->post(route('dispatches.requests.generate', $order))->assertRedirect()->assertSessionHasNoErrors();
            $dispatch = $order->goodsDispatches()->sole();
            $dispatch->update(['camion_propio' => true, 'vehicle_type' => 'rigido', 'vehicle_plate' => '4321ABC']);
            $loaded = ['stock_pallet_id' => $stock->id, 'units_per_pallet' => $pallet ? 5000 : 0, 'loaded_pallets' => $pallet ? 1 : 0,
                'loaded_partial_units' => $pallet ? 4000 : 9000, 'selected_peaks' => $pallet ? [['index' => 1, 'units' => 4000]] : []];
            $workflow = app(GoodsDispatchWorkflowService::class);
            $workflow->confirmLoading($dispatch, [[
                'line_id' => $dispatch->lines()->sole()->id, 'line_type' => $type, 'item_id' => $item->id,
                'allocations' => [$loaded],
            ] + $loaded], $admin);
            $workflow->changeStatus($dispatch, GoodsDispatch::STATUS_SENT, $admin);
            $this->assertSame(9000, $dispatch->fresh()->loadedUnitsCount());
            $this->assertSame(0, $stock->fresh()->quantity_units);
            $this->assertNull($line->fresh()->logistics_authorization);
        }
    }
}
