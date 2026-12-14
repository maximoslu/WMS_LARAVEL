<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Traceability\LotTraceabilityService;
use App\Support\Stock\StockPhysicalComposition;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PartialDispatchClosureWithDecaTest extends TestCase
{
    use RefreshDatabase;

    private User $warehouseUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 10, 16)->setTime(10, 0));
        $this->seed(RoleSeeder::class);
        Bus::fake();
        Storage::fake('local');

        config([
            'deca.dispatch.enabled' => true,
            'deca.dispatch.shipper_tax_id' => 'B00000000',
            'deca.carriers.monge.tax_id' => '00000000T',
            'deca.carriers.monge.address' => 'Dirección Transportes Monge',
            'deca.public_base_url' => 'https://wms.example.test',
        ]);

        $this->warehouseUser = User::factory()->create([
            'role_id' => Role::query()->where('slug', Role::ALMACEN)->value('id'),
        ]);
    }

    public function test_partial_closure_choice_is_available_before_the_operator_reduces_the_prefilled_load(): void
    {
        [, $request] = $this->createEdelvivesRequest(13);
        $this->generateDispatch($request);

        $this->actingAs($this->warehouseUser)
            ->get(route('dispatches.requests.show', $request))
            ->assertOk()
            ->assertSee('data-completion-decision', false)
            ->assertSee('name="completion_mode"', false)
            ->assertSeeText('Cerrar esta carga parcial y dejar el resto para otro viaje')
            ->assertSeeText('Cerrar el pedido con lo cargado y cancelar el resto')
            ->assertSeeText('DECA de esta salida');
    }

    public function test_edelvives_can_send_eight_of_thirteen_pallets_with_deca_and_leave_five_for_the_next_trip(): void
    {
        [$stock, $request] = $this->createEdelvivesRequest(13);
        $dispatch = $this->generateDispatch($request);
        $line = $dispatch->lines()->firstOrFail();

        $this->actingAs($this->warehouseUser)
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'return_to_request' => '1',
                'finalize_dispatch' => '1',
                'completion_mode' => 'leave_pending',
                'transport_mode' => 'monge',
                'transport' => [
                    'carrier_key' => 'monge',
                    'weight_kg' => '8000',
                    'tractor_plate' => '1933MYN',
                    'transport_date' => today()->toDateString(),
                    'articulated' => '0',
                    'special_authorization' => '0',
                ],
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'item_id' => $line->item_id,
                        'line_type' => 'pallet',
                        'loaded_pallets' => 8,
                        'loaded_partial_units' => 0,
                        'allocations' => [[
                            'stock_pallet_id' => $stock->id,
                            'loaded_pallets' => 8,
                            'loaded_partial_units' => 0,
                        ]],
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.requests.show', $request))
            ->assertSessionHasNoErrors();

        $this->assertSame(GoodsDispatch::STATUS_SENT, $dispatch->fresh()->status);
        $this->assertNotNull($dispatch->fresh()->deca_document_id);
        $this->assertSame(MerchandiseRequest::STATUS_PARTIALLY_FULFILLED, $request->fresh()->status);
        $this->assertSame(1200, (int) $stock->fresh()->quantity_units);
        $sent = $dispatch->fresh();
        $movement = InventoryMovement::query()->where('stock_pallet_id', $stock->id)
            ->where('movement_type', InventoryMovement::DISPATCH)->sole();
        $ledger = $movement->getRawOriginal();
        $deca = $sent->decaDocument->getRawOriginal();
        $trace = app(LotTraceabilityService::class)->trace($stock->client_id, $stock->lot);
        $composition = $trace['stock_composition'][$stock->id];
        $this->assertSame(12, $composition->fullPallets);
        $this->assertSame(1200, array_sum(array_column(iterator_to_array($composition->positions()), 'units')));
        $this->assertSame(-800, (int) $movement->units_delta);
        $this->assertNotSame(StockPhysicalComposition::fromStockPallet($stock)->reference, $composition->reference);
        $this->assertSame($ledger, $movement->fresh()->getRawOriginal());
        $this->get(route('traceability.lots.index', ['client_id' => $stock->client_id, 'lot' => $stock->lot]))
            ->assertOk()->assertSeeText('12 palés completos')->assertSeeText('800 uds')->assertSee('Abrir salida');
        $this->assertSame($deca, $sent->decaDocument->fresh()->getRawOriginal());

        $stockBefore = $stock->fresh()->getRawOriginal();
        $sentBefore = $sent->getRawOriginal();
        $dispatchLineBefore = $line->fresh()->getRawOriginal();
        $orderLine = $request->lines()->firstOrFail();
        $orderLineBefore = $orderLine->getRawOriginal();
        $item = $stock->item;

        $this->put(route('items.update', $item), [
            'client_id' => $item->client_id,
            'sku' => $item->sku,
            'description' => $item->description,
            'status' => $item->status,
            'units_per_pallet' => $item->units_per_pallet,
            'catalog' => ['packages' => [['name' => 'Caja nueva', 'units_per_box' => 24, 'boxes_per_pallet' => 25]]],
        ])->assertRedirect(route('items.index'))->assertSessionHasNoErrors();

        $this->assertSame(600, $item->fresh()->catalog['packages'][0]['units_per_pallet']);
        $this->assertSame($stockBefore, $stock->fresh()->getRawOriginal());
        $this->assertSame($ledger, $movement->fresh()->getRawOriginal());
        $this->assertSame($sentBefore, $sent->fresh()->getRawOriginal());
        $this->assertSame($dispatchLineBefore, $line->fresh()->getRawOriginal());
        $this->assertSame($orderLineBefore, $orderLine->fresh()->getRawOriginal());
        $this->assertSame($deca, $sent->decaDocument->fresh()->getRawOriginal());
        $this->assertSame(800, $line->fresh()->loadedUnitsTotal());

        $this->actingAs($this->warehouseUser)
            ->post(route('dispatches.requests.generate', $request->fresh()), ['return_to_request' => '1'])
            ->assertRedirect(route('dispatches.requests.show', $request));

        $secondDispatch = GoodsDispatch::query()
            ->where('merchandise_request_id', $request->id)
            ->whereKeyNot($dispatch->id)
            ->firstOrFail();

        $this->assertSame(5, $secondDispatch->lines()->firstOrFail()->requestedPallets());
    }

    public function test_eight_pallet_partial_preparation_can_be_saved_without_deciding_the_final_closure_yet(): void
    {
        [$stock, $request] = $this->createEdelvivesRequest(13);
        $dispatch = $this->generateDispatch($request);
        $line = $dispatch->lines()->firstOrFail();

        $this->actingAs($this->warehouseUser)
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'return_to_request' => '1',
                'finalize_dispatch' => '0',
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'loaded_pallets' => 8,
                        'loaded_partial_units' => 0,
                        'allocations' => [[
                            'stock_pallet_id' => $stock->id,
                            'loaded_pallets' => 8,
                            'loaded_partial_units' => 0,
                        ]],
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.requests.show', $request))
            ->assertSessionHasNoErrors();

        $this->assertSame(GoodsDispatch::STATUS_PREPARING, $dispatch->fresh()->status);
        $this->assertSame(MerchandiseRequest::STATUS_PREPARING, $request->fresh()->status);
        $this->assertSame(8, $dispatch->fresh()->lines()->firstOrFail()->loadedPallets());
        $this->assertSame(2000, (int) $stock->fresh()->quantity_units);
    }

    public function test_sent_partial_dispatch_can_close_the_mistaken_remainder_with_a_reason_without_changing_stock_or_deca(): void
    {
        [$stock, $request] = $this->createEdelvivesRequest(2);
        $wrongItem = Item::factory()->create([
            'client_id' => $request->client_id,
            'sku' => 'REFERENCIA-PEDIDA-POR-ERROR',
            'units_per_pallet' => 100,
        ]);
        $wrongStock = StockPallet::factory()->create([
            'client_id' => $request->client_id,
            'item_id' => $wrongItem->id,
            'units_per_pallet' => 100,
            'quantity_units' => 100,
            'full_pallets' => 1,
            'warehouse_pallets' => 1,
            'peak_1' => 0,
        ]);
        $request->lines()->create([
            'item_id' => $wrongItem->id,
            'stock_pallet_id' => $wrongStock->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 100,
            'requested_pallets' => 1,
            'requested_units' => 100,
        ]);
        $dispatch = $this->generateDispatch($request);
        $line = $dispatch->lines()->where('item_id', $stock->item_id)->firstOrFail();
        $wrongLine = $dispatch->lines()->where('item_id', $wrongItem->id)->firstOrFail();

        $this->actingAs($this->warehouseUser)
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'finalize_dispatch' => '1',
                'completion_mode' => 'leave_pending',
                'transport_mode' => 'monge',
                'transport' => [
                    'carrier_key' => 'monge',
                    'weight_kg' => '1000',
                    'tractor_plate' => '1933MYN',
                    'transport_date' => today()->toDateString(),
                    'articulated' => '0',
                    'special_authorization' => '0',
                ],
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'item_id' => $line->item_id,
                        'line_type' => 'pallet',
                        'loaded_pallets' => 1,
                        'loaded_partial_units' => 0,
                        'allocations' => [[
                            'stock_pallet_id' => $stock->id,
                            'loaded_pallets' => 1,
                            'loaded_partial_units' => 0,
                        ]],
                    ],
                    'line_'.$wrongLine->id => [
                        'line_id' => $wrongLine->id,
                        'item_id' => $wrongItem->id,
                        'line_type' => 'pallet',
                        'loaded_pallets' => 0,
                        'loaded_partial_units' => 0,
                        'allocations' => [],
                    ],
                ],
            ])
            ->assertSessionHasNoErrors();

        $sent = $dispatch->fresh();
        $decaId = $sent->deca_document_id;
        $stockUnits = $stock->fresh()->quantity_units;
        $wrongStockUnits = $wrongStock->fresh()->quantity_units;
        $this->assertNotNull($decaId);
        $this->assertSame(MerchandiseRequest::STATUS_PARTIALLY_FULFILLED, $request->fresh()->status);

        $this->actingAs($this->warehouseUser)
            ->get(route('dispatches.show', $sent))
            ->assertOk()
            ->assertSeeText('Resolver resto del pedido')
            ->assertSeeText('Completar y cancelar el resto')
            ->assertSee('name="completion_mode" value="close_remainder"', false);

        $this->actingAs($this->warehouseUser)
            ->patch(route('dispatches.update-status', $sent), [
                'status' => GoodsDispatch::STATUS_COMPLETED,
                'completion_mode' => 'close_remainder',
            ])
            ->assertSessionHasErrors('remainder_close_reason');

        $this->assertSame(GoodsDispatch::STATUS_SENT, $dispatch->fresh()->status);
        $this->assertSame($stockUnits, $stock->fresh()->quantity_units);

        $this->actingAs($this->warehouseUser)
            ->patch(route('dispatches.update-status', $sent), [
                'status' => GoodsDispatch::STATUS_COMPLETED,
                'completion_mode' => 'close_remainder',
                'remainder_close_reason' => 'Referencia incluida por error en el pedido.',
            ])
            ->assertRedirect(route('dispatches.show', $dispatch))
            ->assertSessionHasNoErrors();

        $closed = $request->fresh('lines');
        $this->assertSame(GoodsDispatch::STATUS_COMPLETED, $dispatch->fresh()->status);
        $this->assertSame($decaId, $dispatch->fresh()->deca_document_id);
        $this->assertSame($stockUnits, $stock->fresh()->quantity_units);
        $this->assertSame($wrongStockUnits, $wrongStock->fresh()->quantity_units);
        $this->assertSame(MerchandiseRequest::STATUS_COMPLETED, $closed->status);
        $this->assertTrue($closed->completed_with_shortfall);
        $this->assertSame('Referencia incluida por error en el pedido.', $closed->remainder_close_reason);
        $this->assertSame(300, $closed->remainder_close_snapshot['target_units']);
        $this->assertSame(100, $closed->remainder_close_snapshot['served_units']);
        $this->assertSame(200, $closed->remainder_close_snapshot['unserved_units']);
        $this->assertSame(3, $closed->requestedPalletsCount());
    }

    public function test_completing_a_sent_dispatch_preserves_a_remainder_already_closed_when_it_was_sent(): void
    {
        [$stock, $request] = $this->createEdelvivesRequest(2);
        $dispatch = $this->generateDispatch($request);
        $line = $dispatch->lines()->firstOrFail();

        $this->actingAs($this->warehouseUser)
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'finalize_dispatch' => '1',
                'completion_mode' => 'close_remainder',
                'remainder_close_reason' => 'Una referencia fue pedida por error.',
                'transport_mode' => 'monge',
                'transport' => [
                    'carrier_key' => 'monge',
                    'weight_kg' => '1000',
                    'tractor_plate' => '1933MYN',
                    'transport_date' => today()->toDateString(),
                    'articulated' => '0',
                    'special_authorization' => '0',
                ],
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'item_id' => $line->item_id,
                        'line_type' => 'pallet',
                        'loaded_pallets' => 1,
                        'loaded_partial_units' => 0,
                        'allocations' => [[
                            'stock_pallet_id' => $stock->id,
                            'loaded_pallets' => 1,
                            'loaded_partial_units' => 0,
                        ]],
                    ],
                ],
            ])
            ->assertSessionHasNoErrors();

        $sent = $dispatch->fresh();
        $decaId = $sent->deca_document_id;
        $stockUnits = $stock->fresh()->quantity_units;
        $snapshot = $request->fresh()->remainder_close_snapshot;

        $this->actingAs($this->warehouseUser)
            ->get(route('dispatches.show', $sent))
            ->assertOk()
            ->assertSeeText('Pedido cerrado con mercancía sin cargar')
            ->assertSeeText('Una referencia fue pedida por error')
            ->assertSeeText('Marcar como completado');

        $this->actingAs($this->warehouseUser)
            ->patch(route('dispatches.update-status', $sent), ['status' => GoodsDispatch::STATUS_COMPLETED])
            ->assertRedirect(route('dispatches.show', $sent))
            ->assertSessionHasNoErrors();

        $this->assertSame(GoodsDispatch::STATUS_COMPLETED, $dispatch->fresh()->status);
        $this->assertSame(MerchandiseRequest::STATUS_COMPLETED, $request->fresh()->status);
        $this->assertSame('Una referencia fue pedida por error.', $request->fresh()->remainder_close_reason);
        $this->assertSame($snapshot, $request->fresh()->remainder_close_snapshot);
        $this->assertSame($decaId, $dispatch->fresh()->deca_document_id);
        $this->assertSame($stockUnits, $stock->fresh()->quantity_units);
    }

    /**
     * @return array{StockPallet, MerchandiseRequest}
     */
    private function createEdelvivesRequest(int $requestedPallets): array
    {
        $client = Client::factory()->create([
            'name' => 'EDELVIVES',
            'code' => 'EDELVIVES',
            'delivery_address' => 'Destino Edelvives',
            'delivery_postal_code' => '50012',
            'delivery_city' => 'Zaragoza',
            'delivery_province' => 'Zaragoza',
            'delivery_country' => 'ESPAÑA',
        ]);
        $customer = User::factory()->create([
            'client_id' => $client->id,
            'role_id' => Role::query()->where('slug', Role::CLIENTE)->value('id'),
        ]);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'EDELVIVES-PARCIAL-13',
            'units_per_pallet' => 100,
        ]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 100,
            'quantity_units' => 2000,
            'full_pallets' => 20,
            'warehouse_pallets' => 20,
            'peak_1' => 0,
        ]);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $customer->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        $request->lines()->create([
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 100,
            'requested_pallets' => $requestedPallets,
            'requested_units' => $requestedPallets * 100,
        ]);

        return [$stock, $request];
    }

    private function generateDispatch(MerchandiseRequest $request): GoodsDispatch
    {
        $this->actingAs($this->warehouseUser)
            ->post(route('dispatches.requests.generate', $request), ['return_to_request' => '1'])
            ->assertRedirect(route('dispatches.requests.show', $request));

        return GoodsDispatch::query()
            ->where('merchandise_request_id', $request->id)
            ->firstOrFail();
    }
}
