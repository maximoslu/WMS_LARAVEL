<?php

namespace Tests\Feature;

use App\Jobs\ProcessGoodsDispatchStatusChangedJob;
use App\Models\Client;
use App\Models\ClientDispatchEmailRecipient;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\CustomerDispatchDeliveryNoteNotification;
use App\Services\MerchandiseRequests\MerchandiseRequestNotificationService;
use App\Services\Stock\StockExportService;
use App\Support\Stock\StockOverviewBuilder;
use Database\Seeders\ClientSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class GoodsDispatchManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_cliente_cannot_access_goods_dispatch_module(): void
    {
        $this->seedBaseData();
        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->get(route('dispatches.index'))
            ->assertForbidden();
    }

    public function test_internal_roles_can_access_goods_dispatch_module(): void
    {
        $this->seedBaseData();

        foreach ([Role::ALMACEN, Role::ADMINISTRACION, Role::SUPERADMIN] as $roleSlug) {
            $user = $this->makeUserWithRole($roleSlug);

            $this->actingAs($user)
                ->get(route('dispatches.index'))
                ->assertOk()
                ->assertSee('Salida de mercancía');
        }
    }

    public function test_dispatch_index_uses_refined_cards_and_compact_header_actions(): void
    {
        $this->seedBaseData();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);

        $this->actingAs($almacen)
            ->get(route('dispatches.index'))
            ->assertOk()
            ->assertSee('dispatch-entry-grid--refined', false)
            ->assertSee('dispatch-section-card', false)
            ->assertSee('dispatch-section-action', false)
            ->assertSee('dispatch-table-wrap', false);
    }

    public function test_dispatch_index_shows_ver_todos_as_compact_button_not_full_width_bar(): void
    {
        $this->seedBaseData();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);

        $this->actingAs($almacen)
            ->get(route('dispatches.index'))
            ->assertOk()
            ->assertSee('dispatch-section-action', false)
            ->assertSee('Ver todos');
    }

    public function test_internal_view_shows_statuses_in_spanish(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);

        $this->actingAs($almacen)
            ->get(route('dispatches.show', $dispatch))
            ->assertOk()
            ->assertSee('En preparación')
            ->assertDontSee('Preparing');
    }

    public function test_manual_dispatch_requires_client_and_lines(): void
    {
        $this->seedBaseData();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);

        $this->actingAs($almacen)
            ->from(route('dispatches.create'))
            ->post(route('dispatches.store'), [
                'client_id' => null,
                'quantities' => [],
            ])
            ->assertRedirect(route('dispatches.create'))
            ->assertSessionHasErrors(['client_id', 'quantities']);
    }

    public function test_valid_manual_dispatch_is_saved_with_lines(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA000X',
            'units_per_pallet' => 700,
        ]);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);

        $this->actingAs($almacen)
            ->post(route('dispatches.store'), [
                'client_id' => $client->id,
                'notes' => 'Salida urgente',
                'quantities' => [
                    $item->id => 4,
                ],
            ])
            ->assertRedirect();

        $dispatch = GoodsDispatch::query()->firstOrFail();

        $this->assertSame(GoodsDispatch::STATUS_DRAFT, $dispatch->status);
        $this->assertSame(GoodsDispatch::TYPE_MANUAL, $dispatch->type);
        $this->assertTrue($dispatch->camion_propio);
        $this->assertDatabaseHas('goods_dispatch_lines', [
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'sku' => 'CAJA000X',
            'pallets' => 4,
            'requested_units' => 2800,
        ]);
    }

    public function test_internal_user_can_change_transport_to_external_and_back_to_own_truck(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_SENT,
            'camion_propio' => false,
            'created_by' => $almacen->id,
        ]);

        $this->actingAs($almacen)
            ->put(route('dispatches.own-truck.update', $dispatch), [
                'camion_propio' => '1',
            ])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $this->assertTrue($dispatch->fresh()->camion_propio);

        $this->actingAs($almacen)
            ->put(route('dispatches.own-truck.update', $dispatch), [
                'camion_propio' => '0',
            ])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $this->assertFalse($dispatch->fresh()->camion_propio);

        $this->actingAs($almacen)
            ->put(route('dispatches.own-truck.update', $dispatch), [
                'camion_propio' => '1',
            ]);

        $this->actingAs($almacen)
            ->get(route('dispatches.show', $dispatch))
            ->assertOk()
            ->assertSee('Camión propio MAXIMO')
            ->assertSee('Camión externo')
            ->assertSee('Actualizar transporte')
            ->assertDontSee('Guardar camión');
    }

    public function test_dispatch_from_request_copies_lines_and_prevents_duplicates(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'units_per_pallet' => 500,
        ]);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
            'camion_propio' => false,
            'delivery_address_override' => true,
            'delivery_address_text' => 'Destino alternativo solicitado',
        ]);
        $merchandiseRequest->lines()->create([
            'item_id' => $item->id,
            'lot' => $item->lot,
            'units_per_pallet' => 500,
            'requested_pallets' => 3,
            'requested_units' => 1500,
        ]);

        $this->actingAs($almacen)
            ->post(route('dispatches.requests.generate', $merchandiseRequest))
            ->assertRedirect();

        $dispatch = GoodsDispatch::query()->firstOrFail();

        $this->assertSame($merchandiseRequest->id, $dispatch->merchandise_request_id);
        $this->assertTrue($dispatch->camion_propio);
        $this->assertTrue($dispatch->delivery_address_override);
        $this->assertSame('Destino alternativo solicitado', $dispatch->delivery_address_text);
        $this->assertDatabaseHas('goods_dispatch_lines', [
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'pallets' => 3,
        ]);
        $this->assertDatabaseHas('merchandise_requests', [
            'id' => $merchandiseRequest->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);

        $this->actingAs($almacen)
            ->post(route('dispatches.requests.generate', $merchandiseRequest))
            ->assertRedirect(route('dispatches.show', $dispatch));

        $this->assertSame(1, GoodsDispatch::query()->count());
    }

    public function test_internal_request_page_prioritizes_actions_and_lines_over_reference_and_tracking(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'LINEA-PRIORITARIA',
            'description' => 'Mercancía para preparar',
            'units_per_pallet' => 100,
        ]);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        $merchandiseRequest->lines()->create([
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 100,
            'requested_pallets' => 3,
            'requested_peaks' => 0,
            'requested_units' => 300,
        ]);

        $response = $this->actingAs($almacen)
            ->get(route('dispatches.requests.show', $merchandiseRequest))
            ->assertOk()
            ->assertSee($client->name)
            ->assertSee('Pendiente')
            ->assertSee('Pallets')
            ->assertSee('Picos')
            ->assertSee('Empezar carga')
            ->assertDontSee('GENERAR SALIDA')
            ->assertSee('Imprimir preparación')
            ->assertSee('LÍNEAS DEL PEDIDO Y CARGA REAL')
            ->assertSee('LINEA-PRIORITARIA')
            ->assertDontSee('Cambiar estado')
            ->assertDontSee('Nuevo estado')
            ->assertDontSee('El almacén ve enseguida')
            ->assertDontSee('Zona de decisión rápida')
            ->assertDontSee('Cada línea refleja claramente');

        $html = $response->getContent();

        $this->assertStringNotContainsString('<h2 class="ops-page-title page-title-compact">'.$merchandiseRequest->referenceCode(), $html);
        $this->assertLessThan(
            strpos($html, 'Seguimiento del pedido'),
            strpos($html, 'data-request-lines-section'),
            'Las líneas deben aparecer antes que el seguimiento.'
        );
    }

    public function test_internal_request_page_shows_view_dispatch_and_compact_loading_editor_when_dispatch_exists(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id, 'sku' => 'CARGA-001']);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $requestLine = $merchandiseRequest->lines()->create([
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 100,
            'requested_pallets' => 2,
            'requested_units' => 200,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $merchandiseRequest->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $dispatchLine = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'source_request_line_id' => $requestLine->id,
            'sku' => $item->sku,
            'requested_pallets' => 2,
            'loaded_pallets' => 2,
        ]);

        $this->actingAs($almacen)
            ->get(route('dispatches.requests.show', $merchandiseRequest))
            ->assertOk()
            ->assertSee('Añadir línea')
            ->assertSee('#anadir-linea-pedido', false)
            ->assertDontSee('Ver salida t')
            ->assertDontSee('GENERAR SALIDA')
            ->assertSee('Partida / lote / ubicaci')
            ->assertSee('data-add-assignment', false)
            ->assertSee('Cerrar pedido')
            ->assertSee('Camión externo')
            ->assertSee('Camión propio MAXIMO')
            ->assertSee('Guardar preparación')
            ->assertSee('Confirmar envío')
            ->assertDontSee('Confirmar envío y abrir albarán')
            ->assertSee('name="lines[line_'.$dispatchLine->id.'][loaded_quantity]"', false)
            ->assertSee('name="lines[line_'.$dispatchLine->id.'][loaded_pallets]"', false)
            ->assertSee('name="lines[line_'.$dispatchLine->id.'][loaded_partial_units]"', false)
            ->assertSee('name="lines[line_'.$dispatchLine->id.'][loading_notes]"', false)
            ->assertDontSee('@hidden', false)
            ->assertDontSee('id)&gt;', false);
    }

    public function test_loading_can_be_saved_from_internal_request_page_without_dispatching_stock(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id]);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $merchandiseRequest->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $line = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'requested_pallets' => 3,
            'loaded_pallets' => null,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'return_to_request' => '1',
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'loaded_quantity' => 2,
                        'loading_notes' => 'Falta un pallet.',
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.requests.show', $merchandiseRequest));

        $line->refresh();
        $dispatch->refresh();

        $this->assertSame(2, $line->loadedPallets());
        $this->assertSame('Falta un pallet.', $line->loading_notes);
        $this->assertSame(GoodsDispatch::STATUS_PREPARING, $dispatch->status);
        $this->assertNull($dispatch->stock_applied_at);
    }

    public function test_internal_request_page_confirms_dispatch_and_keeps_preparation_open(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'units_per_pallet' => 100,
        ]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 100,
            'quantity_units' => 500,
            'full_pallets' => 5,
            'warehouse_pallets' => 5,
            'peak_1' => 0,
        ]);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $requestLine = $merchandiseRequest->lines()->create([
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 100,
            'requested_pallets' => 2,
            'requested_units' => 200,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $merchandiseRequest->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
            'camion_propio' => true,
        ]);
        $line = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'source_request_line_id' => $requestLine->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 100,
            'requested_pallets' => 2,
            'requested_units' => 200,
            'loaded_pallets' => null,
            'loaded_partial_units' => null,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'return_to_request' => '1',
                'finalize_dispatch' => '1',
                'camion_propio' => '0',
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'stock_pallet_id' => $stock->id,
                        'loaded_pallets' => 2,
                        'loaded_partial_units' => 0,
                        'allocations' => [
                            [
                                'stock_pallet_id' => $stock->id,
                                'loaded_pallets' => 2,
                                'loaded_partial_units' => 0,
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.requests.show', $merchandiseRequest));

        $dispatch->refresh();
        $merchandiseRequest->refresh();
        $stock->refresh();

        $this->assertSame(GoodsDispatch::STATUS_SENT, $dispatch->status);
        $this->assertSame(MerchandiseRequest::STATUS_SENT, $merchandiseRequest->status);
        $this->assertFalse($dispatch->camion_propio);
        $this->assertNotNull($dispatch->stock_applied_at);
        $this->assertSame(300, (int) $stock->quantity_units);
        $this->assertSame(3.0, (float) $stock->warehouse_pallets);
    }

    public function test_superadmin_can_correct_sent_dispatch_and_reapply_only_new_loaded_quantity(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'units_per_pallet' => 100,
        ]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 100,
            'quantity_units' => 500,
            'full_pallets' => 5,
            'warehouse_pallets' => 5,
            'peak_1' => 0,
        ]);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $requestLine = $request->lines()->create([
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 100,
            'requested_pallets' => 2,
            'requested_units' => 200,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $request->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $line = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'source_request_line_id' => $requestLine->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 100,
            'requested_pallets' => 2,
            'requested_units' => 200,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'finalize_dispatch' => '1',
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'stock_pallet_id' => $stock->id,
                        'loaded_pallets' => 2,
                        'loaded_partial_units' => 0,
                        'allocations' => [[
                            'stock_pallet_id' => $stock->id,
                            'loaded_pallets' => 2,
                            'loaded_partial_units' => 0,
                        ]],
                    ],
                ],
            ])
            ->assertRedirect();

        $this->assertSame(300, (int) $stock->fresh()->quantity_units);
        $this->assertSame(3.0, (float) $stock->fresh()->warehouse_pallets);

        $this->actingAs($almacen)
            ->get(route('dispatches.show', $dispatch))
            ->assertOk()
            ->assertSee('Esta salida ya esta enviada')
            ->assertDontSee('Correccion de albaran');

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $dispatch->fresh()), [
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'stock_pallet_id' => $stock->id,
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
            ->assertForbidden();

        $this->actingAs($superadmin)
            ->get(route('dispatches.show', $dispatch))
            ->assertOk()
            ->assertSee('Correccion de albaran');

        $this->actingAs($superadmin)
            ->patch(route('dispatches.confirm-loading', $dispatch->fresh()), [
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'stock_pallet_id' => $stock->id,
                        'loaded_pallets' => 1,
                        'loaded_partial_units' => 0,
                        'loading_notes' => 'Correccion del albaran 0063.',
                        'allocations' => [[
                            'stock_pallet_id' => $stock->id,
                            'loaded_pallets' => 1,
                            'loaded_partial_units' => 0,
                        ]],
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $this->assertSame(400, (int) $stock->fresh()->quantity_units);
        $this->assertSame(4.0, (float) $stock->fresh()->warehouse_pallets);
        $this->assertSame(1, $line->fresh()->loadedPallets());
        $this->assertSame(2, (int) $requestLine->fresh()->requested_pallets);
        $this->assertDatabaseHas('inventory_movements', [
            'source_type' => $dispatch->getMorphClass(),
            'source_id' => $dispatch->id,
            'movement_type' => InventoryMovement::REVERSAL,
        ]);
    }

    public function test_internal_request_page_saves_full_pallets_and_partial_peak_units_for_selected_batch(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'MIXTO-LOAD',
            'units_per_pallet' => 1000,
        ]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'lot' => 'LOTE-MIXTO',
            'location_text' => 'A-01',
            'units_per_pallet' => 1000,
            'quantity_units' => 5000,
            'peak_1' => 0,
        ]);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $requestLine = $merchandiseRequest->lines()->create([
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 1000,
            'requested_pallets' => 2,
            'requested_peaks' => 0,
            'requested_units' => 2000,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $merchandiseRequest->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $line = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'source_request_line_id' => $requestLine->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 1000,
            'requested_pallets' => 2,
            'requested_units' => 2000,
            'loaded_pallets' => null,
            'loaded_partial_units' => null,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'return_to_request' => '1',
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'stock_pallet_id' => $stock->id,
                        'loaded_pallets' => 1,
                        'loaded_partial_units' => 300,
                        'loading_notes' => 'Un pallet completo y pico real.',
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.requests.show', $merchandiseRequest));

        $line->refresh();

        $this->assertSame($stock->id, $line->stock_pallet_id);
        $this->assertSame(1, $line->loadedPallets());
        $this->assertSame(300, $line->loadedPartialUnits());
        $this->assertSame(1300, $line->loadedUnitsTotal());
        $this->assertSame('Un pallet completo y pico real.', $line->loading_notes);
        $this->assertSame(GoodsDispatch::STATUS_PREPARING, $dispatch->fresh()->status);
        $this->assertNull($dispatch->fresh()->stock_applied_at);
    }

    public function test_internal_request_page_saves_multiple_real_allocations_for_same_line(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA0031',
            'units_per_pallet' => 700,
        ]);
        $stockA = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'lot' => 'LOTE-A',
            'location_text' => 'A-01',
            'units_per_pallet' => 700,
            'quantity_units' => 7500,
            'peak_1' => 500,
        ]);
        $stockB = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'lot' => 'LOTE-B',
            'location_text' => 'B-01',
            'units_per_pallet' => 700,
            'quantity_units' => 7390,
            'peak_1' => 390,
        ]);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $requestLine = $merchandiseRequest->lines()->create([
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 700,
            'requested_pallets' => 3,
            'requested_peaks' => 0,
            'requested_units' => 2100,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $merchandiseRequest->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $line = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'source_request_line_id' => $requestLine->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 700,
            'requested_pallets' => 3,
            'requested_units' => 2100,
            'loaded_pallets' => null,
            'loaded_partial_units' => null,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'return_to_request' => '1',
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'allocations' => [
                            [
                                'stock_pallet_id' => $stockA->id,
                                'loaded_pallets' => 1,
                                'selected_peak_indices' => [1],
                            ],
                            [
                                'stock_pallet_id' => $stockB->id,
                                'loaded_pallets' => 0,
                                'selected_peak_indices' => [1],
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.requests.show', $merchandiseRequest));

        $line->refresh()->load('allocations');

        $this->assertSame($stockA->id, $line->stock_pallet_id);
        $this->assertSame(1, $line->loadedPallets());
        $this->assertSame(890, $line->loadedPartialUnits());
        $this->assertSame(1590, $line->loadedUnitsTotal());
        $this->assertTrue($line->hasLoadingDifference());
        $this->assertCount(2, $line->allocations);
        $this->assertSame([['index' => 1, 'units' => 500]], $line->allocations[0]->selected_peaks);
        $this->assertSame([['index' => 1, 'units' => 390]], $line->allocations[1]->selected_peaks);
    }

    public function test_caja0031_three_pallets_can_be_prepared_as_one_pallet_plus_two_existing_peaks(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA0031',
            'units_per_pallet' => 700,
        ]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'lot' => 'CAJA0031-LOTE',
            'location_text' => 'C-01',
            'units_per_pallet' => 700,
            'quantity_units' => 308890,
            'peak_1' => 500,
            'peak_2' => 390,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $line = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 700,
            'requested_pallets' => 3,
            'requested_units' => 2100,
            'loaded_pallets' => null,
            'loaded_partial_units' => null,
        ]);

        $this->assertSame(440, $stock->full_pallets);

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'allocations' => [
                            [
                                'stock_pallet_id' => $stock->id,
                                'loaded_pallets' => 1,
                                'selected_peak_indices' => [1, 2],
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $line->refresh()->load('allocations');

        $this->assertSame(1, $line->loadedPallets());
        $this->assertSame(890, $line->loadedPartialUnits());
        $this->assertSame(1590, $line->loadedUnitsTotal());
        $this->assertTrue($line->hasLoadingDifference());
        $this->assertSame([['index' => 1, 'units' => 500], ['index' => 2, 'units' => 390]], $line->allocations->first()->selected_peaks);
    }

    public function test_internal_loading_rejects_reusing_same_peak_twice(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 700]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 700,
            'quantity_units' => 1200,
            'peak_1' => 500,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $line = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 700,
            'requested_pallets' => 2,
            'requested_units' => 1400,
            'loaded_pallets' => null,
        ]);

        $this->actingAs($almacen)
            ->from(route('dispatches.show', $dispatch))
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'allocations' => [
                            [
                                'stock_pallet_id' => $stock->id,
                                'selected_peak_indices' => [1],
                            ],
                            [
                                'stock_pallet_id' => $stock->id,
                                'selected_peak_indices' => [1],
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.show', $dispatch))
            ->assertSessionHasErrors('lines.line_'.$line->id.'.allocations.1.selected_peak_indices');

        $this->assertNull($line->fresh()->confirmed_at);
    }

    public function test_internal_loading_allows_real_quantity_above_requested_when_stock_is_sufficient(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 1000]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 1000,
            'quantity_units' => 5000,
            'peak_1' => 0,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $line = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 1000,
            'requested_pallets' => 1,
            'requested_units' => 1000,
            'loaded_pallets' => null,
        ]);

        $this->actingAs($almacen)
            ->from(route('dispatches.show', $dispatch))
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'stock_pallet_id' => $stock->id,
                        'loaded_pallets' => 1,
                        'loaded_partial_units' => 1,
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.show', $dispatch))
            ->assertSessionDoesntHaveErrors();

        $line->refresh();

        $this->assertSame(1001, $line->loadedUnitsTotal());
        $this->assertSame('superior', $line->loadingStatus());
        $this->assertSame('Carga superior a lo solicitado', $line->loadingStatusLabel());
        $this->assertNotNull($line->confirmed_at);
        $this->assertSame(5000, $stock->fresh()->quantity_units, 'Saving preparation must not apply stock yet.');
    }

    public function test_loading_status_distinguishes_unprepared_partial_complete_and_superior(): void
    {
        $line = new GoodsDispatchLine([
            'line_type' => 'pallet',
            'units_per_pallet' => 100,
            'requested_pallets' => 3,
            'requested_units' => 300,
            'loaded_partial_units' => 0,
        ]);

        $line->loaded_pallets = 0;
        $this->assertSame('pending', $line->loadingStatus());

        $line->loaded_pallets = 1;
        $this->assertSame('partial', $line->loadingStatus());

        $line->loaded_pallets = 3;
        $this->assertSame('complete', $line->loadingStatus());

        $line->loaded_pallets = 4;
        $this->assertSame('superior', $line->loadingStatus());
        $this->assertSame('Carga superior a lo solicitado', $line->loadingStatusLabel());
    }

    public function test_internal_loading_rejects_negative_real_quantities(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 100]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 100,
            'quantity_units' => 500,
            'peak_1' => 0,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $line = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 100,
            'requested_pallets' => 1,
            'requested_units' => 100,
            'loaded_pallets' => null,
        ]);

        $this->actingAs($almacen)
            ->from(route('dispatches.show', $dispatch))
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'allocations' => [[
                            'stock_pallet_id' => $stock->id,
                            'loaded_pallets' => -1,
                            'loaded_partial_units' => -10,
                        ]],
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.show', $dispatch))
            ->assertSessionHasErrors([
                'lines.line_'.$line->id.'.allocations.0.loaded_pallets',
                'lines.line_'.$line->id.'.allocations.0.loaded_partial_units',
            ])
            ->assertSessionDoesntHaveErrors('lines');

        $this->assertNull($line->fresh()->confirmed_at);
        $this->assertSame(500, $stock->fresh()->quantity_units);
    }

    public function test_internal_loading_rejects_partial_units_above_selected_batch_stock(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 1000]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 1000,
            'quantity_units' => 100,
            'peak_1' => 100,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $line = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 1000,
            'requested_pallets' => 1,
            'requested_units' => 1000,
            'loaded_pallets' => null,
        ]);

        $this->actingAs($almacen)
            ->from(route('dispatches.show', $dispatch))
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'stock_pallet_id' => $stock->id,
                        'loaded_pallets' => 0,
                        'loaded_partial_units' => 101,
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.show', $dispatch))
            ->assertSessionHasErrors('lines.line_'.$line->id.'.allocations.0.stock_pallet_id')
            ->assertSessionDoesntHaveErrors('lines');

        $this->assertSame(100, $stock->fresh()->quantity_units);
    }

    public function test_dispatch_from_request_preserves_peak_lines(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'PICO-DISPATCH',
            'units_per_pallet' => 600,
        ]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'lot' => 'LOT-DISPATCH',
            'units_per_pallet' => 600,
            'full_pallets' => 1,
            'peaks_count' => 1,
            'peak_1' => 95,
            'peak_2' => 0,
            'peak_3' => 0,
            'peak_4' => 0,
            'peak_5' => 0,
            'peak_6' => 0,
            'peak_7' => 0,
            'peak_8' => 0,
            'peak_9' => 0,
            'peak_10' => 0,
            'quantity_units' => 695,
            'status' => StockPallet::STATUS_AVAILABLE,
            'active' => true,
        ]);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        $merchandiseRequest->lines()->create([
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'line_type' => 'peak',
            'stock_peak_index' => 1,
            'lot' => 'LOT-DISPATCH',
            'units_per_pallet' => 600,
            'units_per_peak' => 95,
            'requested_pallets' => 0,
            'requested_peaks' => 1,
            'requested_units' => 95,
        ]);

        $this->actingAs($almacen)
            ->post(route('dispatches.requests.generate', $merchandiseRequest))
            ->assertRedirect();

        $dispatch = GoodsDispatch::query()->firstOrFail();

        $this->assertDatabaseHas('goods_dispatch_lines', [
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'line_type' => 'peak',
            'stock_peak_index' => 1,
            'requested_pallets' => 0,
            'requested_peaks' => 1,
            'requested_units' => 95,
        ]);
    }

    public function test_request_and_dispatch_pages_do_not_render_mojibake(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 40]);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        $merchandiseRequest->lines()->create([
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 40,
            'requested_pallets' => 2,
            'requested_peaks' => 0,
            'requested_units' => 80,
        ]);

        $this->actingAs($almacen)
            ->post(route('dispatches.requests.generate', $merchandiseRequest))
            ->assertRedirect();

        $dispatch = GoodsDispatch::query()->firstOrFail();

        foreach ([
            route('dispatches.requests.show', $merchandiseRequest),
            route('dispatches.show', $dispatch),
            route('dispatches.index'),
        ] as $url) {
            $html = $this->actingAs($almacen)->get($url)->assertOk()->getContent();

            $this->assertStringNotContainsString('Ã', $html, "Mojibake found at {$url}");
            $this->assertStringNotContainsString('â€', $html, "Mojibake found at {$url}");
        }
    }

    public function test_changing_dispatch_status_to_sent_sets_sent_at(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 40]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 40,
            'quantity_units' => 400,
            'peak_1' => 0,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
            'sent_at' => null,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'units_per_pallet' => 40,
            'requested_pallets' => 2,
            'loaded_pallets' => 2,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.update-status', $dispatch), [
                'status' => GoodsDispatch::STATUS_SENT,
            ])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $this->assertNotNull($dispatch->fresh()->sent_at);
    }

    public function test_delivery_note_pdf_responds_correctly_when_dispatch_is_sent(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $client->update([
            'delivery_address' => 'Calle Mayor 1',
            'delivery_postal_code' => '28001',
            'delivery_city' => 'Madrid',
            'delivery_province' => 'Madrid',
            'delivery_country' => 'Espana',
        ]);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_SENT,
            'sent_at' => now(),
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'requested_pallets' => 3,
            'loaded_pallets' => 4,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);

        $this->actingAs($almacen)
            ->get(route('dispatches.delivery-note', $dispatch))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_dispatch_pdf_links_open_in_new_tab(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_SENT,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $merchandiseRequest->id,
            'status' => GoodsDispatch::STATUS_SENT,
            'sent_at' => now(),
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'requested_pallets' => 2,
            'loaded_pallets' => 2,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);

        $this->actingAs($almacen)
            ->get(route('dispatches.show', $dispatch))
            ->assertOk()
            ->assertSee('target="_blank"', false)
            ->assertSee('rel="noopener noreferrer"', false);

        $this->actingAs($almacen)
            ->get(route('dispatches.requests.show', $merchandiseRequest))
            ->assertOk()
            ->assertSee('target="_blank"', false)
            ->assertSee('rel="noopener noreferrer"', false);
    }

    public function test_preparation_pdf_responds_correctly(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
        ]);

        $this->actingAs($almacen)
            ->get(route('merchandise-requests.preparation-pdf', $merchandiseRequest))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_internal_preparation_shows_destination_and_all_real_picking_locations(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'BOBINA-80',
            'description' => 'Bobina blanca 80 gramos',
            'units_per_pallet' => 100,
        ]);
        $warehouse = Warehouse::factory()->create([
            'client_id' => $client->id,
            'code' => '38',
            'name' => 'NAVE 38',
        ]);
        $location15 = Location::factory()->create(['warehouse_id' => $warehouse->id, 'code' => '15', 'name' => 'Calle 15']);
        $location18 = Location::factory()->create(['warehouse_id' => $warehouse->id, 'code' => '18', 'name' => 'Calle 18']);
        $stock15 = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'location_id' => $location15->id,
            'lot' => 'LOTE-15',
            'units_per_pallet' => 100,
            'quantity_units' => 3100,
        ]);
        $stock18 = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'location_id' => $location18->id,
            'lot' => 'LOTE-18',
            'units_per_pallet' => 100,
            'quantity_units' => 3100,
        ]);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $requestLine = $merchandiseRequest->lines()->create([
            'item_id' => $item->id,
            'stock_pallet_id' => $stock15->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 100,
            'requested_pallets' => 6,
            'requested_units' => 600,
            'destination_location' => 'DIGITAL',
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $merchandiseRequest->id,
            'type' => GoodsDispatch::TYPE_REQUEST,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $dispatchLine = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock15->id,
            'source_request_line_id' => $requestLine->id,
            'sku' => $item->sku,
            'description' => $item->description,
            'line_type' => 'pallet',
            'units_per_pallet' => 100,
            'requested_pallets' => 6,
            'requested_units' => 600,
            'destination_location' => 'DIGITAL',
        ]);
        $dispatchLine->allocations()->create([
            'stock_pallet_id' => $stock15->id,
            'lot' => 'LOTE-15',
            'location_text' => '15',
            'loaded_pallets' => 3,
            'loaded_partial_units' => 0,
        ]);
        $dispatchLine->allocations()->create([
            'stock_pallet_id' => $stock18->id,
            'lot' => 'LOTE-18',
            'location_text' => '18',
            'loaded_pallets' => 3,
            'loaded_partial_units' => 0,
        ]);

        foreach ([Role::ALMACEN, Role::ADMINISTRACION, Role::SUPERADMIN] as $roleSlug) {
            $this->actingAs($this->makeUserWithRole($roleSlug))
                ->get(route('dispatches.requests.show', $merchandiseRequest))
                ->assertOk()
                ->assertSeeText('Ubicación destino: DIGITAL')
                ->assertSeeText('Ubicación de recogida')
                ->assertSeeText('NAVE 38 - Calle 15')
                ->assertSeeText('NAVE 38 - Calle 18')
                ->assertSeeText('3 pallets')
                ->assertSeeText('Lote: LOTE-15 · Ubicación: NAVE 38 - Calle 15');
        }

        $merchandiseRequest->load([
            'client',
            'requestedBy',
            'lines.item',
            'lines.stockPallet.location.warehouse',
            'dispatch.lines.stockPallet.location.warehouse',
            'dispatch.lines.allocations.stockPallet.location.warehouse',
            'dispatch.lines.sourceRequestLine',
        ]);
        $preparationHtml = view('merchandise-requests.preparation-pdf', compact('merchandiseRequest'))->render();

        $this->assertStringContainsString('Ubicación de recogida', $preparationHtml);
        $this->assertStringContainsString('NAVE 38 - Calle 15', $preparationHtml);
        $this->assertStringContainsString('NAVE 38 - Calle 18', $preparationHtml);
        $this->assertStringContainsString('DIGITAL', $preparationHtml);
    }

    public function test_internal_preparation_handles_pending_and_missing_picking_locations(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $pendingItem = Item::factory()->create(['client_id' => $client->id, 'sku' => 'PENDING-LOCATION']);
        $missingItem = Item::factory()->create(['client_id' => $client->id, 'sku' => 'MISSING-LOCATION']);
        $stockWithoutLocation = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $missingItem->id,
            'location_id' => null,
            'location_text' => null,
            'quantity_units' => 100,
        ]);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $pendingRequestLine = $merchandiseRequest->lines()->create([
            'item_id' => $pendingItem->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 100,
            'requested_pallets' => 1,
            'requested_units' => 100,
        ]);
        $missingRequestLine = $merchandiseRequest->lines()->create([
            'item_id' => $missingItem->id,
            'stock_pallet_id' => $stockWithoutLocation->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 100,
            'requested_pallets' => 1,
            'requested_units' => 100,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $merchandiseRequest->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $pendingItem->id,
            'source_request_line_id' => $pendingRequestLine->id,
            'stock_pallet_id' => null,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $missingItem->id,
            'source_request_line_id' => $missingRequestLine->id,
            'stock_pallet_id' => $stockWithoutLocation->id,
        ]);

        $this->actingAs($almacen)
            ->get(route('dispatches.requests.show', $merchandiseRequest))
            ->assertOk()
            ->assertSeeText('Pendiente de asignar ubicación')
            ->assertSeeText('Sin ubicación registrada');
    }

    public function test_client_request_detail_does_not_expose_internal_picking_location(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $item = Item::factory()->create(['client_id' => $client->id]);
        $warehouse = Warehouse::factory()->create(['client_id' => $client->id, 'code' => '38', 'name' => 'NAVE 38']);
        $location = Location::factory()->create(['warehouse_id' => $warehouse->id, 'code' => '15']);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'location_id' => $location->id,
        ]);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $requestLine = $merchandiseRequest->lines()->create([
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'line_type' => 'pallet',
            'requested_pallets' => 1,
            'requested_units' => 100,
            'units_per_pallet' => 100,
            'destination_location' => 'DIGITAL',
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $merchandiseRequest->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $dispatchLine = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'source_request_line_id' => $requestLine->id,
        ]);
        $dispatchLine->allocations()->create([
            'stock_pallet_id' => $stock->id,
            'location_text' => '15',
            'loaded_pallets' => 1,
        ]);

        $this->actingAs($cliente)
            ->get(route('merchandise-requests.show', $merchandiseRequest))
            ->assertOk()
            ->assertSeeText('DIGITAL')
            ->assertDontSeeText('Ubicación de recogida')
            ->assertDontSeeText('NAVE 38 - Calle 15');
    }

    public function test_cannot_complete_dispatch_without_confirming_loaded_lines(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_SENT,
            'sent_at' => now(),
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'requested_pallets' => 2,
            'loaded_pallets' => null,
            'confirmed_at' => null,
            'confirmed_by' => null,
        ]);

        $this->actingAs($almacen)
            ->from(route('dispatches.show', $dispatch))
            ->patch(route('dispatches.update-status', $dispatch), [
                'status' => GoodsDispatch::STATUS_COMPLETED,
            ])
            ->assertRedirect(route('dispatches.show', $dispatch))
            ->assertSessionHasErrors('status');

        $this->assertNull($dispatch->fresh()->completed_at);
    }

    public function test_loaded_pallets_can_be_confirmed_line_by_line_and_store_confirmation_data(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $this->makeUserWithRole(Role::SUPERADMIN);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $line = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'requested_pallets' => 3,
            'loaded_pallets' => null,
            'confirmed_at' => null,
            'confirmed_by' => null,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'lines' => [
                    $line->id => [
                        'loaded_pallets' => 3,
                        'loading_notes' => 'Se confirma la carga completa.',
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $line->refresh();

        $this->assertSame(3, $line->loadedPallets());
        $this->assertSame($almacen->id, $line->confirmed_by);
        $this->assertNotNull($line->confirmed_at);
        $this->assertSame('Se confirma la carga completa.', $line->loading_notes);
        Bus::assertNotDispatched(ProcessGoodsDispatchStatusChangedJob::class);
    }

    public function test_confirmar_carga_real_no_envia_notificaciones_ni_email(): void
    {
        Notification::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $cliente->update(['email' => 'cliente@friesland.test']);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $this->makeUserWithRole(Role::ADMINISTRACION);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'requested_pallets' => 1,
            'loaded_pallets' => 1,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);

        app(MerchandiseRequestNotificationService::class)->deliverLoadingConfirmedNotifications($dispatch, $almacen);

        Notification::assertNothingSent();
    }

    public function test_confirming_loading_can_add_extra_reference_lines(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $requestedItem = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'BASE0001',
        ]);
        $extraItem = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'EXTRA0001',
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $line = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $requestedItem->id,
            'sku' => $requestedItem->sku,
            'description' => $requestedItem->description,
            'lot' => $requestedItem->lot,
            'requested_pallets' => 3,
            'loaded_pallets' => null,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'item_id' => $requestedItem->id,
                        'loaded_pallets' => 0,
                        'loading_notes' => 'La referencia original no sale.',
                    ],
                    'new_extra' => [
                        'item_id' => $extraItem->id,
                        'loaded_pallets' => 2,
                        'loading_notes' => 'Sustitucion operativa.',
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $this->assertDatabaseHas('goods_dispatch_lines', [
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $extraItem->id,
            'is_extra_line' => true,
            'requested_pallets' => 0,
            'loaded_pallets' => 2,
        ]);
    }

    public function test_confirming_loading_removes_existing_unloaded_line_and_keeps_request_intact(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $requestLine = $request->lines()->create([
            'item_id' => Item::factory()->create(['client_id' => $client->id])->id,
            'requested_pallets' => 2,
            'requested_units' => 2,
            'units_per_pallet' => 1,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $request->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $lineToRemove = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $requestLine->item_id,
            'source_request_line_id' => $requestLine->id,
            'requested_pallets' => 2,
            'loaded_pallets' => null,
            'confirmed_at' => null,
        ]);
        $lineToKeep = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'requested_pallets' => 1,
            'loaded_pallets' => null,
            'confirmed_at' => null,
            'is_extra_line' => true,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'lines' => [
                    'line_'.$lineToRemove->id => [
                        'line_id' => $lineToRemove->id,
                        'remove' => 1,
                        'loaded_pallets' => 0,
                    ],
                    'line_'.$lineToKeep->id => [
                        'line_id' => $lineToKeep->id,
                        'loaded_pallets' => 1,
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $this->assertDatabaseMissing('goods_dispatch_lines', ['id' => $lineToRemove->id]);
        $this->assertDatabaseHas('goods_dispatch_lines', ['id' => $lineToKeep->id]);
        $this->assertDatabaseHas('merchandise_request_lines', ['id' => $requestLine->id]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'goods_dispatch_line_removed',
            'auditable_id' => $dispatch->id,
        ]);
        $this->assertSame(1, GoodsDispatchLine::query()->where('goods_dispatch_id', $dispatch->id)->count());
        $this->assertSame(1, MerchandiseRequest::query()->whereKey($request->id)->count());
    }

    public function test_confirming_loading_rejects_removing_line_with_real_load(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $loadedLine = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'requested_pallets' => 1,
            'loaded_pallets' => 1,
            'confirmed_at' => now(),
        ]);
        $otherLine = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'requested_pallets' => 1,
            'loaded_pallets' => null,
            'confirmed_at' => null,
        ]);

        $this->actingAs($almacen)
            ->from(route('dispatches.show', $dispatch))
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'lines' => [
                    'line_'.$loadedLine->id => [
                        'line_id' => $loadedLine->id,
                        'remove' => 1,
                        'loaded_pallets' => 1,
                    ],
                    'line_'.$otherLine->id => [
                        'line_id' => $otherLine->id,
                        'loaded_pallets' => 1,
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.show', $dispatch))
            ->assertSessionHasErrors('lines.0.remove');

        $this->assertDatabaseHas('goods_dispatch_lines', [
            'id' => $loadedLine->id,
            'loaded_pallets' => 1,
        ]);
        $this->assertDatabaseHas('goods_dispatch_lines', [
            'id' => $otherLine->id,
            'loaded_pallets' => null,
        ]);
    }

    public function test_confirming_loading_adds_new_reference_to_existing_request_dispatch(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $baseItem = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 20]);
        $extraItem = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 20, 'sku' => 'NUEVA-REF-CARGA']);
        $extraStock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $extraItem->id,
            'units_per_pallet' => 20,
            'quantity_units' => 100,
            'peak_1' => 0,
        ]);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $requestLine = $request->lines()->create([
            'item_id' => $baseItem->id,
            'requested_pallets' => 1,
            'requested_units' => 20,
            'units_per_pallet' => 20,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $request->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $baseLine = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $baseItem->id,
            'source_request_line_id' => $requestLine->id,
            'requested_pallets' => 1,
            'loaded_pallets' => null,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'lines' => [
                    'line_'.$baseLine->id => [
                        'line_id' => $baseLine->id,
                        'loaded_pallets' => 0,
                    ],
                    'new_extra' => [
                        'item_id' => $extraItem->id,
                        'stock_pallet_id' => $extraStock->id,
                        'loaded_pallets' => 2,
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $this->assertSame(1, MerchandiseRequest::query()->count());
        $this->assertSame($request->id, $dispatch->fresh()->merchandise_request_id);
        $this->assertDatabaseHas('goods_dispatch_lines', [
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $extraItem->id,
            'is_extra_line' => true,
            'loaded_pallets' => 2,
        ]);
        $this->assertSame(2, GoodsDispatchLine::query()->where('goods_dispatch_id', $dispatch->id)->count());
    }

    public function test_completing_dispatch_sends_customer_email_with_delivery_note_attachment(): void
    {
        Notification::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $cliente->update(['email' => 'cliente@friesland.test']);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_SENT,
            'shipped_at' => now(),
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $merchandiseRequest->id,
            'status' => GoodsDispatch::STATUS_SENT,
            'sent_at' => now(),
        ]);
        $line = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'requested_pallets' => 3,
            'loaded_pallets' => 4,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);
        $merchandiseRequest->lines()->create([
            'item_id' => $line->item_id,
            'lot' => $line->lot,
            'units_per_pallet' => $line->units_per_pallet ?? 1,
            'requested_pallets' => 3,
            'requested_units' => ($line->units_per_pallet ?? 1) * 3,
        ]);

        (new ProcessGoodsDispatchStatusChangedJob(
            $dispatch->id,
            $merchandiseRequest->id,
            MerchandiseRequest::STATUS_SENT,
            GoodsDispatch::STATUS_COMPLETED
        ))->handle(app(MerchandiseRequestNotificationService::class));

        Notification::assertSentTo(
            $cliente,
            CustomerDispatchDeliveryNoteNotification::class,
            function ($notification, array $channels) use ($cliente): bool {
                $mail = $notification->toMail($cliente);

                return in_array('mail', $channels, true)
                    && $mail instanceof MailMessage
                    && count($mail->rawAttachments) > 0;
            }
        );
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_delivery_note_is_sent_to_additional_dispatch_email_recipients(bool $brevoEnabled): void
    {
        Notification::fake();
        if ($brevoEnabled) {
            $this->fakeBrevoNotifications();
        }

        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        ClientDispatchEmailRecipient::factory()->create([
            'client_id' => $client->id,
            'email' => 'carretillero@edelvives.test',
        ]);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $cliente->update(['email' => 'usuario@edelvives.test']);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_SENT,
            'shipped_at' => now(),
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $merchandiseRequest->id,
            'status' => GoodsDispatch::STATUS_SENT,
            'sent_at' => now(),
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'requested_pallets' => 1,
            'loaded_pallets' => 1,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);

        (new ProcessGoodsDispatchStatusChangedJob(
            $dispatch->id,
            $merchandiseRequest->id,
            MerchandiseRequest::STATUS_SENT,
            GoodsDispatch::STATUS_COMPLETED
        ))->handle(app(MerchandiseRequestNotificationService::class));

        Notification::assertSentTo($cliente, CustomerDispatchDeliveryNoteNotification::class);
        if ($brevoEnabled) {
            Http::assertSent(fn (Request $request): bool => $request->data()['to'] === [['email' => 'carretillero@edelvives.test']]
                && ($request->data()['attachment'][0]['name'] ?? null) === $dispatch->dispatchNumber().'.pdf'
                && str_starts_with(base64_decode($request->data()['attachment'][0]['content'] ?? '', true) ?: '', '%PDF-'));

            return;
        }

        Notification::assertSentOnDemand(
            CustomerDispatchDeliveryNoteNotification::class,
            function ($notification, array $channels, object $notifiable): bool {
                return in_array('mail', $channels, true)
                    && $notifiable->routeNotificationFor('mail') === 'carretillero@edelvives.test';
            }
        );
    }

    public function test_sent_dispatch_does_not_queue_delivery_note_communication(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $cliente->update(['email' => 'cliente@friesland.test']);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $merchandiseRequest->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 40]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 40,
            'quantity_units' => 400,
            'peak_1' => 0,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'units_per_pallet' => 40,
            'requested_pallets' => 2,
            'loaded_pallets' => 3,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.update-status', $dispatch), [
                'status' => GoodsDispatch::STATUS_SENT,
            ])
            ->assertRedirect(route('dispatches.show', $dispatch));

        Bus::assertDispatchedTimes(ProcessGoodsDispatchStatusChangedJob::class, 1);
        $this->assertNull($dispatch->fresh()->delivery_note_sent_at);
    }

    public function test_completed_status_does_not_duplicate_delivery_note_when_final_hito_was_already_sent(): void
    {
        Notification::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $cliente->update(['email' => 'cliente@friesland.test']);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_SENT,
            'shipped_at' => now(),
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $merchandiseRequest->id,
            'status' => GoodsDispatch::STATUS_SENT,
            'sent_at' => now(),
            'delivery_note_sent_at' => now(),
        ]);
        $merchandiseRequest->update([
            'status' => MerchandiseRequest::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'requested_pallets' => 2,
            'loaded_pallets' => 2,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);

        (new ProcessGoodsDispatchStatusChangedJob(
            $dispatch->id,
            $merchandiseRequest->id,
            MerchandiseRequest::STATUS_SENT,
            GoodsDispatch::STATUS_COMPLETED
        ))->handle(app(MerchandiseRequestNotificationService::class));

        Notification::assertNotSentTo($cliente, CustomerDispatchDeliveryNoteNotification::class);
        Notification::assertNothingSent();
    }

    public function test_albaran_view_shows_loaded_quantities_and_delivery_address(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $client->update([
            'delivery_address' => 'Calle Mayor 1',
            'delivery_postal_code' => '28001',
            'delivery_city' => 'Madrid',
            'delivery_province' => 'Madrid',
            'delivery_country' => 'Espana',
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_SENT,
            'sent_at' => now(),
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'requested_pallets' => 2,
            'loaded_pallets' => 5,
            'destination_location' => 'Muelle cliente 2',
            'loading_notes' => 'Se cargan pallets extra.',
            'confirmed_at' => now(),
        ]);

        $html = view('dispatches.delivery-note-pdf', [
            'dispatch' => $dispatch->load('client', 'lines'),
        ])->render();

        $this->assertStringContainsString('Pallets entregados', $html);
        $this->assertStringContainsString('Ubicación destino', $html);
        $this->assertStringContainsString('Muelle cliente 2', $html);
        $this->assertStringContainsString('Calle Mayor 1', $html);
        $this->assertStringContainsString('5', $html);
    }

    public function test_open_dispatch_can_store_and_audit_an_alternative_delivery_address(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $client->update(['delivery_address' => 'Dirección habitual Edelvives']);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
            'camion_propio' => true,
        ]);

        $this->actingAs($almacen)
            ->put(route('dispatches.own-truck.update', $dispatch), [
                'camion_propio' => '0',
                'delivery_address_override' => '1',
                'delivery_address_text' => "Destinatario alternativo\nCalle Entrega 27\n28080 Madrid",
            ])
            ->assertRedirect(route('dispatches.show', $dispatch))
            ->assertSessionHasNoErrors();

        $dispatch->refresh();
        $this->assertTrue($dispatch->delivery_address_override);
        $this->assertSame("Destinatario alternativo\nCalle Entrega 27\n28080 Madrid", $dispatch->delivery_address_text);
        $this->assertSame("Destinatario alternativo\nCalle Entrega 27\n28080 Madrid", $dispatch->effectiveDeliveryAddress());
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'dispatch_delivery_address_updated',
            'auditable_id' => $dispatch->id,
        ]);

        $this->actingAs($almacen)
            ->get(route('dispatches.show', $dispatch))
            ->assertOk()
            ->assertSee('Dirección alternativa')
            ->assertSee('Calle Entrega 27');
    }

    public function test_pending_request_without_dispatch_can_store_an_alternative_delivery_address_before_loading(): void
    {
        $this->seedBaseData();

        $client = Client::factory()->create([
            'code' => 'INSOCA-ADDRESS',
            'delivery_address' => 'Dirección habitual Insoca',
        ]);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id]);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        $merchandiseRequest->lines()->create([
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 100,
            'requested_pallets' => 1,
            'requested_units' => 100,
        ]);

        $this->actingAs($almacen)
            ->get(route('dispatches.requests.show', $merchandiseRequest))
            ->assertOk()
            ->assertSee('Dirección de entrega')
            ->assertSee('Usar dirección de entrega alternativa')
            ->assertSee('Si no se indica una dirección alternativa, se usará la dirección habitual del cliente.')
            ->assertSee(route('dispatches.requests.delivery-address.update', $merchandiseRequest), false);

        $this->actingAs($almacen)
            ->put(route('dispatches.requests.delivery-address.update', $merchandiseRequest), [
                'delivery_address_override' => '1',
                'delivery_address_text' => "INSOCA Logística\nCalle de entrega 79\n50000 Zaragoza",
            ])
            ->assertRedirect(route('dispatches.requests.show', $merchandiseRequest))
            ->assertSessionHasNoErrors();

        $merchandiseRequest->refresh();
        $this->assertTrue($merchandiseRequest->delivery_address_override);
        $this->assertSame("INSOCA Logística\nCalle de entrega 79\n50000 Zaragoza", $merchandiseRequest->delivery_address_text);
        $this->assertSame(0, GoodsDispatch::query()->where('merchandise_request_id', $merchandiseRequest->id)->count());
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'merchandise_request_delivery_address_updated',
            'auditable_id' => $merchandiseRequest->id,
        ]);

        $this->actingAs($almacen)
            ->post(route('dispatches.requests.generate', $merchandiseRequest))
            ->assertRedirect();

        $dispatch = GoodsDispatch::query()->where('merchandise_request_id', $merchandiseRequest->id)->firstOrFail();
        $this->assertTrue($dispatch->delivery_address_override);
        $this->assertSame($merchandiseRequest->delivery_address_text, $dispatch->delivery_address_text);

        $preparationHtml = view('merchandise-requests.preparation-pdf', [
            'merchandiseRequest' => $merchandiseRequest->fresh()->load('client', 'lines.item', 'lines.stockPallet.location.warehouse', 'dispatch.lines.allocations.stockPallet.location.warehouse'),
        ])->render();
        $deliveryNoteHtml = view('dispatches.delivery-note-pdf', [
            'dispatch' => $dispatch->fresh()->load('client', 'lines.allocations'),
        ])->render();

        $this->assertStringContainsString('INSOCA Logística', $preparationHtml);
        $this->assertStringContainsString('Calle de entrega 79', $deliveryNoteHtml);
    }

    public function test_pending_request_without_override_uses_the_clients_delivery_address_and_closed_request_is_blocked(): void
    {
        $this->seedBaseData();

        $client = Client::factory()->create([
            'code' => 'ADDRESS-FALLBACK',
            'delivery_address' => 'Dirección habitual de cliente',
        ]);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id]);
        $pendingRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        $pendingRequest->lines()->create([
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 100,
            'requested_pallets' => 1,
            'requested_units' => 100,
        ]);

        $this->actingAs($almacen)
            ->post(route('dispatches.requests.generate', $pendingRequest))
            ->assertRedirect();

        $dispatch = GoodsDispatch::query()->where('merchandise_request_id', $pendingRequest->id)->firstOrFail();
        $this->assertFalse($dispatch->delivery_address_override);
        $this->assertNull($dispatch->delivery_address_text);
        $this->assertSame('Dirección habitual de cliente', $dispatch->load('client')->effectiveDeliveryAddress());

        $closedRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'status' => MerchandiseRequest::STATUS_COMPLETED,
        ]);

        $this->actingAs($almacen)
            ->from(route('dispatches.requests.show', $closedRequest))
            ->put(route('dispatches.requests.delivery-address.update', $closedRequest), [
                'delivery_address_override' => '1',
                'delivery_address_text' => 'Cambio bloqueado',
            ])
            ->assertRedirect(route('dispatches.requests.show', $closedRequest))
            ->assertSessionHasErrors('delivery_address_text');

        $this->assertFalse($closedRequest->fresh()->delivery_address_override);
    }

    public function test_delivery_note_uses_alternative_address_and_sent_dispatch_cannot_change_it(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $client->update(['delivery_address' => 'Dirección habitual Friesland']);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_SENT,
            'sent_at' => now(),
            'delivery_address_override' => true,
            'delivery_address_text' => 'Plataforma alternativa Friesland',
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'loaded_pallets' => 1,
            'confirmed_at' => now(),
        ]);

        $html = view('dispatches.delivery-note-pdf', [
            'dispatch' => $dispatch->load('client', 'lines.allocations'),
        ])->render();

        $this->assertStringContainsString('Dirección de entrega alternativa', $html);
        $this->assertStringContainsString('Plataforma alternativa Friesland', $html);
        $this->assertStringNotContainsString('Dirección habitual Friesland', $html);

        $this->actingAs($almacen)
            ->from(route('dispatches.show', $dispatch))
            ->put(route('dispatches.own-truck.update', $dispatch), [
                'camion_propio' => '1',
                'delivery_address_override' => '1',
                'delivery_address_text' => 'Cambio bloqueado',
            ])
            ->assertRedirect(route('dispatches.show', $dispatch))
            ->assertSessionHasErrors('delivery_address_text');

        $this->assertSame('Plataforma alternativa Friesland', $dispatch->fresh()->delivery_address_text);
    }

    public function test_delivery_note_uses_compact_columns_and_separates_long_description_from_sku(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_SENT,
            'sent_at' => now(),
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'sku' => 'PDF-SKU-001',
            'description' => 'PDF-SKU-001 - Descripción extensa del artículo para impresión compacta '.str_repeat('con información técnica ', 7).'FINAL-NO-VISIBLE',
            'lot' => 'LOTE-PDF',
            'destination_location' => 'DIGITAL',
            'units_per_pallet' => 100,
            'requested_pallets' => 2,
            'loaded_pallets' => 2,
            'loaded_partial_units' => 25,
            'confirmed_at' => now(),
        ]);

        $html = view('dispatches.delivery-note-pdf', [
            'dispatch' => $dispatch->load('client', 'lines.allocations'),
        ])->render();

        foreach (['SKU', 'Descripción', 'Lote', 'Pallets entregados', 'Cantidad', 'Ubicación destino'] as $header) {
            $this->assertStringContainsString('>'.$header.'</th>', $html);
        }

        foreach (['Origen', 'Tipo', 'Solicitado', 'Detalle', 'Observaciones'] as $removedHeader) {
            $this->assertStringNotContainsString('<th>'.$removedHeader.'</th>', $html);
        }

        $this->assertSame(1, substr_count($html, 'PDF-SKU-001'));
        $this->assertStringContainsString('Descripción extensa del artículo', $html);
        $this->assertStringNotContainsString('FINAL-NO-VISIBLE', $html);
        $this->assertStringContainsString('2 pallets + Pico: 25 uds', $html);
        $this->assertStringContainsString('225 uds', $html);
        $this->assertStringContainsString('DIGITAL', $html);
        $this->assertStringContainsString('Total unidades entregadas', $html);
        $this->assertStringContainsString('Total picos entregados</td><td class="value">1', $html);
    }

    public function test_dispatch_from_request_copies_destination_location_to_delivery_note(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'UBIC-DEST-001',
            'units_per_pallet' => 50,
        ]);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        $merchandiseRequest->lines()->create([
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 50,
            'requested_pallets' => 1,
            'requested_units' => 50,
            'destination_location' => 'Zona devoluciones EDE',
        ]);

        $this->actingAs($almacen)
            ->post(route('dispatches.requests.generate', $merchandiseRequest), [
                'return_to_request' => '1',
            ])
            ->assertRedirect(route('dispatches.requests.show', $merchandiseRequest));

        $dispatch = GoodsDispatch::query()->where('merchandise_request_id', $merchandiseRequest->id)->firstOrFail();
        $line = $dispatch->lines()->firstOrFail();

        $this->assertSame('Zona devoluciones EDE', $line->destination_location);

        $line->update([
            'loaded_pallets' => 1,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);
        $dispatch->update([
            'status' => GoodsDispatch::STATUS_SENT,
            'sent_at' => now(),
        ]);

        $html = view('dispatches.delivery-note-pdf', [
            'dispatch' => $dispatch->load('client', 'lines'),
        ])->render();

        $this->assertStringContainsString('Zona devoluciones EDE', $html);
    }

    public function test_dispatch_uses_superior_real_loading_and_deducts_it_once(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'SUPERIOR-LOAD',
            'units_per_pallet' => 100,
        ]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 100,
            'quantity_units' => 500,
            'peak_1' => 0,
        ]);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $requestLine = $merchandiseRequest->lines()->create([
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 100,
            'requested_pallets' => 3,
            'requested_peaks' => 0,
            'requested_units' => 300,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $merchandiseRequest->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $line = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'source_request_line_id' => $requestLine->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 100,
            'requested_pallets' => 3,
            'requested_units' => 300,
            'loaded_pallets' => null,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'return_to_request' => '1',
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'allocations' => [[
                            'stock_pallet_id' => $stock->id,
                            'loaded_pallets' => 4,
                        ]],
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.requests.show', $merchandiseRequest))
            ->assertSessionDoesntHaveErrors();

        $this->actingAs($almacen)
            ->get(route('dispatches.requests.show', $merchandiseRequest))
            ->assertOk()
            ->assertSee('Carga superior a lo solicitado')
            ->assertSee('Exceso operativo');

        $this->assertSame(500, $stock->fresh()->quantity_units, 'Preparation must not deduct stock.');

        $this->actingAs($almacen)
            ->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $this->assertSame(100, $stock->fresh()->quantity_units, 'Dispatch must deduct the four actually loaded pallets, not the three requested.');
        $this->assertSame(1, $stock->fresh()->full_pallets);
        $this->assertSame(1.0, (float) $stock->fresh()->warehouse_pallets);

        $this->actingAs($almacen)
            ->patch(route('dispatches.update-status', $dispatch->fresh()), ['status' => GoodsDispatch::STATUS_COMPLETED])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $this->assertSame(100, $stock->fresh()->quantity_units, 'Completing the dispatch must not deduct the superior load twice.');
    }

    public function test_enviar_salida_descuenta_pallets_completos(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 40]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 40,
            'quantity_units' => 400,
            'peak_1' => 0,
        ]);
        $this->assertSame(10, $stock->fresh()->full_pallets);

        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'units_per_pallet' => 40,
            'requested_pallets' => 3,
            'loaded_pallets' => 3,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.update-status', $dispatch), [
                'status' => GoodsDispatch::STATUS_SENT,
            ])
            ->assertRedirect(route('dispatches.show', $dispatch))
            ->assertSessionHas('status', 'Salida enviada y stock actualizado correctamente.');

        $freshStock = $stock->fresh();
        $this->assertSame(7, $freshStock->full_pallets);
        $this->assertSame(280, $freshStock->quantity_units);
        $this->assertSame(7.0, (float) $freshStock->warehouse_pallets);
        $this->assertNotNull($dispatch->fresh()->stock_applied_at);
        $this->assertNotNull($dispatch->fresh()->warehouse_stock_applied_at);
    }

    public function test_enviar_salida_descuenta_picos(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 600]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 600,
            'quantity_units' => 695,
            'peak_1' => 95,
        ]);
        $this->assertSame(1, $stock->fresh()->full_pallets);
        $this->assertSame(95, $stock->fresh()->peak_1);

        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'line_type' => 'peak',
            'stock_peak_index' => 1,
            'units_per_pallet' => 600,
            'units_per_peak' => 95,
            'requested_pallets' => 0,
            'requested_peaks' => 1,
            'loaded_pallets' => 0,
            'loaded_peaks' => 1,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.update-status', $dispatch), [
                'status' => GoodsDispatch::STATUS_SENT,
            ])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $freshStock = $stock->fresh();
        $this->assertSame(0, $freshStock->peak_1);
        $this->assertSame(600, $freshStock->quantity_units);
        $this->assertSame(1, $freshStock->full_pallets, 'Full pallets must stay untouched when only a peak is shipped.');
        $this->assertSame(1.0, (float) $freshStock->warehouse_pallets);
    }

    public function test_enviar_parte_de_un_pico_conserva_la_unidad_logistica_hasta_vaciarla(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 600]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 600,
            'quantity_units' => 650,
            'warehouse_pallets' => 2,
            'peak_1' => 50,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'line_type' => 'peak',
            'stock_peak_index' => 1,
            'units_per_pallet' => 600,
            'units_per_peak' => 50,
            'requested_peaks' => 1,
            'loaded_pallets' => 0,
            'loaded_peaks' => 0,
            'loaded_partial_units' => 20,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $freshStock = $stock->fresh();
        $this->assertSame(630, $freshStock->quantity_units);
        $this->assertSame(30, $freshStock->peak_1);
        $this->assertSame(1, $freshStock->full_pallets);
        $this->assertSame(2.0, (float) $freshStock->warehouse_pallets);
    }

    public function test_partial_dispatch_preserves_other_peaks_after_the_tenth_position(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 600]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 600,
            'quantity_units' => 710,
            'warehouse_pallets' => 4,
            'peak_1' => 10,
            'additional_peaks' => [11 => 50, 25 => 50],
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'line_type' => 'peak',
            'stock_peak_index' => 11,
            'units_per_pallet' => 600,
            'units_per_peak' => 50,
            'requested_peaks' => 1,
            'loaded_pallets' => 0,
            'loaded_peaks' => 0,
            'loaded_partial_units' => 20,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $freshStock = $stock->fresh();
        $this->assertSame(690, $freshStock->quantity_units);
        $this->assertSame([1 => 10, 11 => 30, 25 => 50], $freshStock->peakPositions());
        $this->assertSame(1, $freshStock->full_pallets);
        $this->assertSame(4.0, (float) $freshStock->warehouse_pallets);
    }

    public function test_enviar_salida_descuenta_pallets_y_pico_parcial_de_la_partida_elegida(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 1000]);
        $selectedStock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'lot' => 'LOTE-ELEGIDO',
            'units_per_pallet' => 1000,
            'quantity_units' => 5000,
            'peak_1' => 0,
        ]);
        $untouchedStock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'lot' => 'LOTE-NO-ELEGIDO',
            'units_per_pallet' => 1000,
            'quantity_units' => 5000,
            'peak_1' => 0,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $selectedStock->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 1000,
            'requested_pallets' => 2,
            'requested_units' => 2000,
            'loaded_pallets' => 1,
            'loaded_partial_units' => 300,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.update-status', $dispatch), [
                'status' => GoodsDispatch::STATUS_SENT,
            ])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $freshSelectedStock = $selectedStock->fresh();
        $this->assertSame(3700, $freshSelectedStock->quantity_units);
        $this->assertSame(3, $freshSelectedStock->full_pallets);
        $this->assertSame(700, $freshSelectedStock->peak_1);
        $this->assertSame(4.0, (float) $freshSelectedStock->warehouse_pallets);
        $this->assertSame(5000, $untouchedStock->fresh()->quantity_units);
    }

    public function test_enviar_salida_descuenta_asignaciones_reales_multiples(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA0031',
            'units_per_pallet' => 700,
        ]);
        $stockA = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'lot' => 'LOTE-A',
            'units_per_pallet' => 700,
            'quantity_units' => 4200,
            'peak_1' => 0,
        ]);
        $stockB = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'lot' => 'LOTE-B',
            'units_per_pallet' => 700,
            'quantity_units' => 890,
            'peak_1' => 500,
            'peak_2' => 390,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $line = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stockA->id,
            'line_type' => 'pallet',
            'units_per_pallet' => 700,
            'requested_pallets' => 3,
            'requested_units' => 2100,
            'loaded_pallets' => 1,
            'loaded_partial_units' => 890,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);
        $line->allocations()->create([
            'stock_pallet_id' => $stockA->id,
            'lot' => $stockA->lot,
            'location_text' => $stockA->location_text,
            'loaded_pallets' => 1,
            'loaded_partial_units' => 0,
            'selected_peaks' => [],
        ]);
        $line->allocations()->create([
            'stock_pallet_id' => $stockB->id,
            'lot' => $stockB->lot,
            'location_text' => $stockB->location_text,
            'loaded_pallets' => 0,
            'loaded_partial_units' => 890,
            'selected_peaks' => [['index' => 1, 'units' => 500], ['index' => 2, 'units' => 390]],
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.update-status', $dispatch), [
                'status' => GoodsDispatch::STATUS_SENT,
            ])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $this->assertSame(3500, $stockA->fresh()->quantity_units);
        $this->assertSame(5, $stockA->fresh()->full_pallets);
        $freshStockB = $stockB->fresh();
        $this->assertSame(0, $freshStockB->quantity_units);
        $this->assertSame(0, $freshStockB->peak_1);
        $this->assertSame(0, $freshStockB->peak_2);
        $this->assertSame(0.0, (float) $freshStockB->warehouse_pallets);
    }

    public function test_salida_enviada_no_descuenta_dos_veces(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 40]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 40,
            'quantity_units' => 400,
            'peak_1' => 0,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'units_per_pallet' => 40,
            'requested_pallets' => 2,
            'loaded_pallets' => 2,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $this->assertSame(320, $stock->fresh()->quantity_units);
        $this->assertSame(8.0, (float) $stock->fresh()->warehouse_pallets);

        // Simulates a duplicate form submit for the same target status.
        $this->actingAs($almacen)
            ->from(route('dispatches.show', $dispatch))
            ->patch(route('dispatches.update-status', $dispatch->fresh()), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertRedirect(route('dispatches.show', $dispatch))
            ->assertSessionHas('status', 'La salida ya estaba en ese estado.');

        $this->assertSame(320, $stock->fresh()->quantity_units);
        $this->assertSame(8.0, (float) $stock->fresh()->warehouse_pallets);
    }

    public function test_completar_salida_no_descuenta_dos_veces(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 40]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 40,
            'quantity_units' => 400,
            'peak_1' => 0,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'units_per_pallet' => 40,
            'requested_pallets' => 2,
            'loaded_pallets' => 2,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $afterSent = $stock->fresh()->quantity_units;
        $this->assertSame(320, $afterSent);

        $this->actingAs($almacen)
            ->patch(route('dispatches.update-status', $dispatch->fresh()), ['status' => GoodsDispatch::STATUS_COMPLETED])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $this->assertSame($afterSent, $stock->fresh()->quantity_units);
        $this->assertNotNull($dispatch->fresh()->completed_at);
    }

    public function test_roles_internos_ven_y_pueden_usar_la_accion_directa_de_completar_una_salida_enviada(): void
    {
        Bus::fake();
        $this->seedBaseData();
        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 40]);

        foreach ([Role::SUPERADMIN, Role::ADMINISTRACION, Role::ALMACEN] as $roleSlug) {
            $user = $this->makeUserWithRole($roleSlug);
            $dispatch = GoodsDispatch::factory()->create([
                'client_id' => $client->id,
                'status' => GoodsDispatch::STATUS_SENT,
                'sent_at' => now(),
                'stock_applied_at' => now(),
            ]);
            GoodsDispatchLine::factory()->create([
                'goods_dispatch_id' => $dispatch->id,
                'item_id' => $item->id,
                'units_per_pallet' => 40,
                'requested_pallets' => 1,
                'loaded_pallets' => 1,
                'confirmed_at' => now(),
                'confirmed_by' => $user->id,
            ]);

            $this->actingAs($user)
                ->get(route('dispatches.show', $dispatch))
                ->assertOk()
                ->assertSee('Marcar como completado')
                ->assertSee('name="status" value="'.GoodsDispatch::STATUS_COMPLETED.'"', false);

            $this->actingAs($user)
                ->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_COMPLETED])
                ->assertRedirect(route('dispatches.show', $dispatch));

            $this->assertSame(GoodsDispatch::STATUS_COMPLETED, $dispatch->fresh()->status);
            $this->assertNotNull($dispatch->fresh()->completed_at);
        }
    }

    public function test_linea_cargada_a_cero_no_descuenta(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $itemA = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 40]);
        $stockA = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $itemA->id,
            'units_per_pallet' => 40,
            'quantity_units' => 400,
            'peak_1' => 0,
        ]);
        $itemB = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 20]);
        $stockB = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $itemB->id,
            'units_per_pallet' => 20,
            'quantity_units' => 200,
            'peak_1' => 0,
        ]);

        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $itemA->id,
            'stock_pallet_id' => $stockA->id,
            'units_per_pallet' => 40,
            'requested_pallets' => 2,
            'loaded_pallets' => 2,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $itemB->id,
            'stock_pallet_id' => $stockB->id,
            'units_per_pallet' => 20,
            'requested_pallets' => 3,
            'loaded_pallets' => 0,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $this->assertSame(320, $stockA->fresh()->quantity_units, 'Line with loaded quantity must still deduct.');
        $this->assertSame(200, $stockB->fresh()->quantity_units, 'Line loaded to zero must not deduct.');
        $this->assertSame(10, $stockB->fresh()->full_pallets);
    }

    public function test_linea_extra_descuenta_stock(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $itemA = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 40]);
        $stockA = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $itemA->id,
            'units_per_pallet' => 40,
            'quantity_units' => 400,
            'peak_1' => 0,
        ]);
        $itemExtra = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 25]);
        $stockExtra = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $itemExtra->id,
            'units_per_pallet' => 25,
            'quantity_units' => 250,
            'peak_1' => 0,
        ]);

        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $itemA->id,
            'stock_pallet_id' => $stockA->id,
            'units_per_pallet' => 40,
            'requested_pallets' => 1,
            'loaded_pallets' => 1,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $itemExtra->id,
            'stock_pallet_id' => $stockExtra->id,
            'units_per_pallet' => 25,
            'requested_pallets' => 0,
            'loaded_pallets' => 2,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
            'is_extra_line' => true,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $this->assertSame(200, $stockExtra->fresh()->quantity_units, 'Extra line must also deduct stock.');
        $this->assertSame(8, $stockExtra->fresh()->full_pallets);
    }

    public function test_permite_enviar_con_deficit_de_stock_trazado(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id, 'sku' => 'SKU-CORTO', 'units_per_pallet' => 40]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 40,
            'quantity_units' => 40,
            'peak_1' => 0,
        ]);
        $this->assertSame(1, $stock->fresh()->full_pallets);

        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'sku' => 'SKU-CORTO',
            'units_per_pallet' => 40,
            'requested_pallets' => 5,
            'loaded_pallets' => 5,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);

        $this->actingAs($almacen)
            ->from(route('dispatches.show', $dispatch))
            ->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertRedirect(route('dispatches.show', $dispatch))
            ->assertSessionDoesntHaveErrors();

        $freshDispatch = $dispatch->fresh();
        $this->assertSame(GoodsDispatch::STATUS_SENT, $freshDispatch->status);
        $this->assertNotNull($freshDispatch->sent_at);
        $this->assertNotNull($freshDispatch->stock_applied_at);
        $this->assertSame(0, $stock->fresh()->quantity_units);
        $this->assertSame(-160, StockPallet::query()->where('item_id', $item->id)
            ->where('quantity_units', '<', 0)->sole()->quantity_units);
    }

    public function test_no_descuenta_stock_de_otro_cliente(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $otherClient = Client::factory()->create();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);

        $otherItem = Item::factory()->create(['client_id' => $otherClient->id, 'units_per_pallet' => 40]);
        $otherStock = StockPallet::factory()->create([
            'client_id' => $otherClient->id,
            'item_id' => $otherItem->id,
            'units_per_pallet' => 40,
            'quantity_units' => 400,
            'peak_1' => 0,
        ]);

        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        // Forces a cross-client reference that normal request/dispatch flows never
        // produce, to prove the allocation service refuses to touch it.
        $line = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $otherItem->id,
            'stock_pallet_id' => $otherStock->id,
            'units_per_pallet' => 40,
            'requested_pallets' => 2,
            'loaded_pallets' => 2,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);

        $this->actingAs($almacen)
            ->from(route('dispatches.show', $dispatch))
            ->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertSessionHasErrors('status');

        $this->assertSame(400, $otherStock->fresh()->quantity_units, 'Stock of another client must never be touched.');
        $this->assertSame(GoodsDispatch::STATUS_PREPARING, $dispatch->fresh()->status);
    }

    public function test_stock_overview_refleja_descuento_despues_de_enviar(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 40]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 40,
            'quantity_units' => 400,
            'peak_1' => 0,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'units_per_pallet' => 40,
            'requested_pallets' => 4,
            'loaded_pallets' => 4,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);

        $builder = app(StockOverviewBuilder::class);
        $before = $builder->build($almacen, ['search' => $item->sku]);
        $rowBefore = collect($before['rows'])->firstWhere('id', $stock->id);
        $this->assertNotNull($rowBefore);
        $this->assertSame(10, $rowBefore['full_pallets']);

        $this->actingAs($almacen)
            ->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $after = $builder->build($almacen, ['search' => $item->sku]);
        $rowAfter = collect($after['rows'])->firstWhere('id', $stock->id);
        $this->assertNotNull($rowAfter);
        $this->assertSame(6, $rowAfter['full_pallets']);
        $this->assertSame(6.0, $rowAfter['warehouse_pallets']);
        $this->assertSame(6.0, $after['summary']['total_warehouse_pallets']);
    }

    public function test_edelvives_1026_menos_10_deja_1016_en_db_overview_pantalla_y_export(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'EDEL-REGRESION-1026',
            'description' => 'Caso regresion stock pallets almacen',
            'units_per_pallet' => 100,
        ]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'lot' => 'LOTE-1026',
            'units_per_pallet' => 100,
            'quantity_units' => 102600,
            'full_pallets' => 1026,
            'warehouse_pallets' => 1026,
            'peak_1' => 0,
        ]);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $request->id,
            'type' => GoodsDispatch::TYPE_REQUEST,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'units_per_pallet' => 100,
            'requested_pallets' => 8,
            'requested_units' => 800,
            'loaded_pallets' => 10,
            'confirmed_at' => now(),
            'confirmed_by' => $almacen->id,
        ]);

        $this->actingAs($almacen)
            ->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $freshStock = $stock->fresh();
        $freshDispatch = $dispatch->fresh();
        $this->assertSame(101600, $freshStock->quantity_units);
        $this->assertSame(1016, $freshStock->full_pallets);
        $this->assertSame(1016.0, (float) $freshStock->warehouse_pallets);
        $this->assertNotNull($freshDispatch->stock_applied_at);
        $this->assertNotNull($freshDispatch->warehouse_stock_applied_at);
        $this->assertDatabaseHas('inventory_movements', [
            'client_id' => $client->id,
            'item_id' => $item->id,
            'movement_type' => InventoryMovement::DISPATCH,
            'source_id' => $dispatch->id,
            'units_delta' => -1000,
        ]);

        $overview = app(StockOverviewBuilder::class)->build($almacen, [
            'client_id' => $client->id,
            'search' => $item->sku,
        ]);
        $row = collect($overview['rows'])->firstWhere('id', $stock->id);
        $this->assertSame(1016.0, $overview['summary']['total_warehouse_pallets']);
        $this->assertSame(1016.0, $row['warehouse_pallets']);

        $this->actingAs($almacen)
            ->get(route('stock.index', ['client_id' => $client->id, 'search' => $item->sku]))
            ->assertOk()
            ->assertSeeText('1.016,00')
            ->assertDontSeeText('1.026,00');

        $exportRow = app(StockExportService::class)->rows($client->id)->firstWhere('sku', $item->sku);
        $this->assertSame(101600, $exportRow['quantity']);

        $this->actingAs($almacen)
            ->patch(route('dispatches.update-status', $freshDispatch), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertRedirect();

        $this->assertSame(101600, $stock->fresh()->quantity_units);
        $this->assertSame(1016.0, (float) $stock->fresh()->warehouse_pallets);
        $this->assertSame(1, InventoryMovement::query()->where('source_id', $dispatch->id)->where('movement_type', InventoryMovement::DISPATCH)->count());
    }

    #[DataProvider('pendingPlacementOptions')]
    public function test_flujo_pedidos_pallet_y_pico_sigue_funcionando(bool $pendingPlacement): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);

        $palletItem = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 40]);
        $palletStock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $palletItem->id,
            'units_per_pallet' => 40,
            'quantity_units' => 400,
            'peak_1' => 0,
        ]);
        $peakItem = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 600]);
        $peakStock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $peakItem->id,
            'units_per_pallet' => 600,
            'quantity_units' => 695,
            'peak_1' => 95,
        ]);
        if ($pendingPlacement) {
            $warehouse = Warehouse::factory()->for($client)->create();
            foreach ([$palletStock, $peakStock] as $batch) {
                $batch->update(['location_id' => null, 'location_text' => null, 'unlocated_warehouse_id' => $warehouse->id]);
            }
        }

        $this->actingAs($cliente)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'lines' => [
                    'pallet_line' => [
                        'item_id' => $palletItem->id,
                        'line_type' => 'pallet',
                        'stock_pallet_id' => $palletStock->id,
                        'quantity' => 2,
                    ],
                    'peak_line' => [
                        'item_id' => $peakItem->id,
                        'line_type' => 'peak',
                        'stock_pallet_id' => $peakStock->id,
                        'stock_peak_index' => 1,
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertRedirect();

        $merchandiseRequest = MerchandiseRequest::query()->firstOrFail();

        $this->actingAs($almacen)
            ->post(route('dispatches.requests.generate', $merchandiseRequest))
            ->assertRedirect();

        $dispatch = GoodsDispatch::query()->firstOrFail();
        $lines = $dispatch->lines()->get()->keyBy('line_type');

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'lines' => [
                    $lines['pallet']->id => ['line_id' => $lines['pallet']->id, 'loaded_quantity' => 2],
                    $lines['peak']->id => ['line_id' => $lines['peak']->id, 'loaded_quantity' => 1],
                ],
            ])
            ->assertRedirect();

        $this->actingAs($almacen)
            ->patch(route('dispatches.update-status', $dispatch->fresh()), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertRedirect(route('dispatches.show', $dispatch));

        $this->assertSame(320, $palletStock->fresh()->quantity_units);
        $this->assertSame(8, $palletStock->fresh()->full_pallets);
        $this->assertSame(8.0, (float) $palletStock->fresh()->warehouse_pallets);
        $this->assertSame(0, $peakStock->fresh()->peak_1);
        $this->assertSame(600, $peakStock->fresh()->quantity_units);
        $this->assertSame(1.0, (float) $peakStock->fresh()->warehouse_pallets);
        $this->assertSame(GoodsDispatch::STATUS_SENT, $dispatch->fresh()->status);
        $this->assertSame(MerchandiseRequest::STATUS_SENT, $merchandiseRequest->fresh()->status);
        if ($pendingPlacement) {
            foreach ([[$palletStock, -80], [$peakStock, -95]] as [$batch, $units]) {
                $this->assertTrue($batch->fresh()->isPendingPlacement());
                $this->assertDatabaseHas('inventory_movements', [
                    'movement_type' => InventoryMovement::DISPATCH, 'stock_pallet_id' => $batch->id, 'units_delta' => $units,
                    'from_warehouse_id' => $warehouse->id, 'from_location_id' => null,
                ]);
            }
            $this->assertDatabaseMissing('inventory_movements', ['movement_type' => InventoryMovement::TRANSFER]);
        }
    }

    public static function pendingPlacementOptions(): array
    {
        return ['ubicación original' => [false], 'sin ubicar' => [true]];
    }

    public function test_required_units_blocks_finalizing_when_loaded_units_do_not_cover_need(): void
    {
        Bus::fake();
        $this->seedBaseData();

        [$client, $almacen, $merchandiseRequest, $dispatch, $line, $stock] = $this->createDispatchWithRequiredUnits();

        $this->actingAs($almacen)
            ->from(route('dispatches.requests.show', $merchandiseRequest))
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'return_to_request' => '1',
                'finalize_dispatch' => '1',
                'camion_propio' => '0',
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'stock_pallet_id' => $stock->id,
                        'loaded_pallets' => 1,
                        'loaded_partial_units' => 3000,
                        'allocations' => [
                            [
                                'stock_pallet_id' => $stock->id,
                                'loaded_pallets' => 1,
                                'loaded_partial_units' => 3000,
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.requests.show', $merchandiseRequest))
            ->assertSessionHasErrors('completion_mode');

        $this->assertSame($client->id, $dispatch->fresh()->client_id);
        $this->assertSame(GoodsDispatch::STATUS_PREPARING, $dispatch->fresh()->status);
        $this->assertSame(18000, $stock->fresh()->quantity_units);
    }

    public function test_required_units_allows_exact_or_operational_overage_when_need_is_covered(): void
    {
        Bus::fake();
        $this->seedBaseData();

        [, $almacen, $merchandiseRequest, $dispatch, $line, $stock] = $this->createDispatchWithRequiredUnits();

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'return_to_request' => '1',
                'finalize_dispatch' => '1',
                'camion_propio' => '0',
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'stock_pallet_id' => $stock->id,
                        'loaded_pallets' => 2,
                        'loaded_partial_units' => 0,
                        'allocations' => [
                            [
                                'stock_pallet_id' => $stock->id,
                                'loaded_pallets' => 2,
                                'loaded_partial_units' => 0,
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.requests.show', $merchandiseRequest));

        $this->assertSame(GoodsDispatch::STATUS_SENT, $dispatch->fresh()->status);
        $this->assertSame(MerchandiseRequest::STATUS_SENT, $merchandiseRequest->fresh()->status);
        $this->assertSame(6000, $stock->fresh()->quantity_units);
    }

    public function test_required_units_are_visible_in_preparation_and_delivery_documents(): void
    {
        Bus::fake();
        $this->seedBaseData();

        [, $almacen, $merchandiseRequest, $dispatch, $line, $stock] = $this->createDispatchWithRequiredUnits();

        $this->actingAs($almacen)
            ->get(route('dispatches.requests.show', $merchandiseRequest))
            ->assertOk()
            ->assertSeeText('Necesidad a cubrir')
            ->assertSeeText('10.000 uds');

        $preparationHtml = view('merchandise-requests.preparation-pdf', [
            'merchandiseRequest' => $merchandiseRequest->fresh([
                'client',
                'requestedBy',
                'lines.item',
                'lines.stockPallet.location.warehouse',
                'dispatch.lines.sourceRequestLine',
                'dispatch.lines.allocations',
            ]),
        ])->render();

        $this->assertStringContainsString('10.000 uds.', $preparationHtml);

        $line->update([
            'loaded_pallets' => 2,
            'confirmed_at' => now(),
        ]);
        $dispatch->update([
            'status' => GoodsDispatch::STATUS_SENT,
            'sent_at' => now(),
        ]);

        $deliveryHtml = view('dispatches.delivery-note-pdf', [
            'dispatch' => $dispatch->fresh(['client', 'lines.sourceRequestLine', 'lines.allocations']),
        ])->render();

        $this->assertStringContainsString('Necesidad a cubrir: 10.000 uds.', $deliveryHtml);
        $this->assertSame(18000, $stock->fresh()->quantity_units, 'Rendering documents must not change stock.');
    }

    public function test_request_can_be_served_across_multiple_independent_dispatches(): void
    {
        Bus::fake();
        $this->seedBaseData();

        [$client, $almacen, $merchandiseRequest, $item, $stock] = $this->createPendingPalletRequest(requestedPallets: 3);

        $this->actingAs($almacen)
            ->post(route('dispatches.requests.generate', $merchandiseRequest))
            ->assertRedirect();

        $firstDispatch = GoodsDispatch::query()->where('merchandise_request_id', $merchandiseRequest->id)->firstOrFail();
        $this->assertSame(1, (int) $firstDispatch->shipment_sequence);
        $this->assertSame(3, $firstDispatch->lines()->firstOrFail()->requestedPallets());

        $this->actingAs($almacen)
            ->post(route('dispatches.requests.generate', $merchandiseRequest->fresh()))
            ->assertRedirect(route('dispatches.show', $firstDispatch));
        $this->assertSame(1, GoodsDispatch::query()->where('merchandise_request_id', $merchandiseRequest->id)->count());

        $firstLine = $firstDispatch->lines()->firstOrFail();
        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $firstDispatch), [
                'return_to_request' => '1',
                'finalize_dispatch' => '1',
                'completion_mode' => 'leave_pending',
                'lines' => [
                    'line_'.$firstLine->id => [
                        'line_id' => $firstLine->id,
                        'stock_pallet_id' => $stock->id,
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
            ->assertRedirect(route('dispatches.requests.show', $merchandiseRequest));

        $this->assertSame(GoodsDispatch::STATUS_SENT, $firstDispatch->fresh()->status);
        $this->assertSame(MerchandiseRequest::STATUS_PARTIALLY_FULFILLED, $merchandiseRequest->fresh()->status);
        $this->assertSame(3, $merchandiseRequest->fresh('lines')->requestedPalletsCount());
        $this->assertSame(400, (int) $stock->fresh()->quantity_units);

        $this->actingAs($almacen)
            ->get(route('dispatches.requests.show', $merchandiseRequest))
            ->assertOk()
            ->assertDontSee('data-warehouse-request-allocations', false)
            ->assertSee('data-loaded-units>100</span> cargadas', false)
            ->assertSee('data-pending-units>200</span> por cargar', false)
            ->assertSeeText('Preparar siguiente viaje');

        $this->actingAs($almacen)
            ->post(route('dispatches.requests.generate', $merchandiseRequest->fresh()))
            ->assertRedirect();

        $secondDispatch = GoodsDispatch::query()
            ->where('merchandise_request_id', $merchandiseRequest->id)
            ->where('id', '!=', $firstDispatch->id)
            ->firstOrFail();
        $this->assertSame(2, (int) $secondDispatch->shipment_sequence);
        $this->assertSame(2, $secondDispatch->lines()->firstOrFail()->requestedPallets());

        $secondLine = $secondDispatch->lines()->firstOrFail();
        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $secondDispatch), [
                'return_to_request' => '1',
                'finalize_dispatch' => '1',
                'lines' => [
                    'line_'.$secondLine->id => [
                        'line_id' => $secondLine->id,
                        'stock_pallet_id' => $stock->id,
                        'loaded_pallets' => 2,
                        'loaded_partial_units' => 0,
                        'allocations' => [[
                            'stock_pallet_id' => $stock->id,
                            'loaded_pallets' => 2,
                            'loaded_partial_units' => 0,
                        ]],
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.requests.show', $merchandiseRequest));

        $this->assertSame(GoodsDispatch::STATUS_SENT, $secondDispatch->fresh()->status);
        $this->assertSame(MerchandiseRequest::STATUS_SENT, $merchandiseRequest->fresh()->status);
        $this->assertSame(200, (int) $stock->fresh()->quantity_units);
        $this->assertSame(2, $merchandiseRequest->goodsDispatches()->count());

        foreach ([$firstDispatch, $secondDispatch] as $dispatch) {
            $this->actingAs($almacen)
                ->get(route('dispatches.delivery-note', $dispatch->fresh()))
                ->assertOk();
        }
    }

    public function test_partial_dispatch_line_progress_uses_cumulative_loading_without_reopening_completed_lines(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $itemA = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'PARTIAL-A-FULLY-SERVED',
            'units_per_pallet' => 5000,
        ]);
        $itemB = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'PARTIAL-B-CURRENT',
            'units_per_pallet' => 1000,
        ]);
        $stockA = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $itemA->id,
            'units_per_pallet' => 5000,
            'quantity_units' => 30000,
            'full_pallets' => 6,
            'warehouse_pallets' => 6,
            'peak_1' => 0,
        ]);
        $stockB = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $itemB->id,
            'units_per_pallet' => 1000,
            'quantity_units' => 20000,
            'full_pallets' => 20,
            'warehouse_pallets' => 20,
            'peak_1' => 0,
        ]);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        $lineA = $merchandiseRequest->lines()->create([
            'item_id' => $itemA->id,
            'stock_pallet_id' => $stockA->id,
            'line_type' => 'pallet',
            'lot' => $stockA->lot,
            'units_per_pallet' => 5000,
            'requested_pallets' => 4,
            'requested_units' => 20000,
        ]);
        $lineB = $merchandiseRequest->lines()->create([
            'item_id' => $itemB->id,
            'stock_pallet_id' => $stockB->id,
            'line_type' => 'pallet',
            'lot' => $stockB->lot,
            'units_per_pallet' => 1000,
            'requested_pallets' => 16,
            'requested_units' => 16000,
        ]);

        $this->actingAs($almacen)
            ->post(route('dispatches.requests.generate', $merchandiseRequest))
            ->assertRedirect();

        $firstDispatch = GoodsDispatch::query()->where('merchandise_request_id', $merchandiseRequest->id)->firstOrFail();
        $firstLineA = $firstDispatch->lines()->where('source_request_line_id', $lineA->id)->firstOrFail();
        $firstLineB = $firstDispatch->lines()->where('source_request_line_id', $lineB->id)->firstOrFail();

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $firstDispatch), [
                'return_to_request' => '1',
                'finalize_dispatch' => '1',
                'completion_mode' => 'leave_pending',
                'lines' => [
                    'line_'.$firstLineA->id => [
                        'line_id' => $firstLineA->id,
                        'stock_pallet_id' => $stockA->id,
                        'loaded_pallets' => 4,
                        'loaded_partial_units' => 0,
                        'allocations' => [[
                            'stock_pallet_id' => $stockA->id,
                            'loaded_pallets' => 4,
                            'loaded_partial_units' => 0,
                        ]],
                    ],
                    'line_'.$firstLineB->id => [
                        'line_id' => $firstLineB->id,
                        'stock_pallet_id' => $stockB->id,
                        'loaded_pallets' => 0,
                        'loaded_partial_units' => 0,
                        'allocations' => [[
                            'stock_pallet_id' => $stockB->id,
                            'loaded_pallets' => 0,
                            'loaded_partial_units' => 0,
                        ]],
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.requests.show', $merchandiseRequest));

        $this->assertSame(MerchandiseRequest::STATUS_PARTIALLY_FULFILLED, $merchandiseRequest->fresh()->status);
        $this->assertSame(10000, (int) $stockA->fresh()->quantity_units);

        $this->actingAs($almacen)
            ->post(route('dispatches.requests.generate', $merchandiseRequest->fresh()))
            ->assertRedirect();

        $secondDispatch = GoodsDispatch::query()
            ->where('merchandise_request_id', $merchandiseRequest->id)
            ->where('id', '!=', $firstDispatch->id)
            ->firstOrFail();
        $this->assertNull($secondDispatch->lines()->where('source_request_line_id', $lineA->id)->first());
        $secondLineB = $secondDispatch->lines()->where('source_request_line_id', $lineB->id)->firstOrFail();
        $this->assertSame(16000, (int) $secondLineB->requested_units);

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $secondDispatch), [
                'return_to_request' => '1',
                'finalize_dispatch' => '1',
                'completion_mode' => 'leave_pending',
                'lines' => [
                    'line_'.$secondLineB->id => [
                        'line_id' => $secondLineB->id,
                        'stock_pallet_id' => $stockB->id,
                        'loaded_pallets' => 10,
                        'loaded_partial_units' => 0,
                        'allocations' => [[
                            'stock_pallet_id' => $stockB->id,
                            'loaded_pallets' => 10,
                            'loaded_partial_units' => 0,
                        ]],
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.requests.show', $merchandiseRequest));

        $response = $this->actingAs($almacen)
            ->get(route('dispatches.requests.show', $merchandiseRequest->fresh()))
            ->assertOk()
            ->assertSeeText('PARTIAL-A-FULLY-SERVED')
            ->assertSeeText('PARTIAL-B-CURRENT');

        $html = $response->getContent();
        $lineABlock = $this->extractArticleContaining($html, 'PARTIAL-A-FULLY-SERVED');
        $lineBBlock = $this->extractArticleContaining($html, 'PARTIAL-B-CURRENT');

        $this->assertStringContainsString('Completo', $lineABlock);
        $this->assertStringContainsString('data-served-units="20000"', $lineABlock);
        $this->assertStringContainsString('20.000', $lineABlock);
        $this->assertStringContainsString('Ya cargado', $lineABlock);
        $this->assertStringContainsString('Falta por cargar', $lineABlock);
        $this->assertStringContainsString('4 pallets · 0 picos', $lineABlock);
        $this->assertStringContainsString('0 pallets · 0 picos', $lineABlock);
        $this->assertStringNotContainsString('Sin preparar', $lineABlock);
        $this->assertStringNotContainsString('Pendiente de asignar', $lineABlock);
        $this->assertStringNotContainsString('name="lines[', $lineABlock);

        $this->assertStringContainsString('Parcial', $lineBBlock);
        $this->assertStringContainsString('10.000', $lineBBlock);
        $this->assertStringContainsString('6.000', $lineBBlock);

        $this->assertSame(10000, (int) $stockA->fresh()->quantity_units, 'The first line stock must only be deducted by the first dispatch.');
        $this->assertSame(10000, (int) $stockB->fresh()->quantity_units, 'The second line stock must only be deducted by the current dispatch.');

        $deliveryHtml = view('dispatches.delivery-note-pdf', [
            'dispatch' => $secondDispatch->fresh(['client', 'lines.sourceRequestLine', 'lines.allocations']),
        ])->render();

        $this->assertStringNotContainsString('PARTIAL-A-FULLY-SERVED', $deliveryHtml);
        $this->assertStringContainsString('PARTIAL-B-CURRENT', $deliveryHtml);
    }

    public function test_loading_progress_prioritizes_requested_loaded_and_pending_pallets(): void
    {
        Bus::fake();
        $this->seedBaseData();

        [, $almacen, $merchandiseRequest, , $stock] = $this->createPendingPalletRequest(requestedPallets: 8);

        $this->actingAs($almacen)
            ->post(route('dispatches.requests.generate', $merchandiseRequest))
            ->assertRedirect();

        $dispatch = GoodsDispatch::query()
            ->where('merchandise_request_id', $merchandiseRequest->id)
            ->firstOrFail();
        $line = $dispatch->lines()->firstOrFail();

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'return_to_request' => '1',
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'stock_pallet_id' => $stock->id,
                        'loaded_pallets' => 4,
                        'loaded_partial_units' => 0,
                        'allocations' => [[
                            'stock_pallet_id' => $stock->id,
                            'loaded_pallets' => 4,
                            'loaded_partial_units' => 0,
                        ]],
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.requests.show', $merchandiseRequest));

        $response = $this->actingAs($almacen)
            ->get(route('dispatches.requests.show', $merchandiseRequest))
            ->assertOk();
        $lineBlock = $this->extractArticleContaining($response->getContent(), 'MULTI-DISPATCH-001');

        $this->assertStringContainsString('Solicitado', $lineBlock);
        $this->assertStringContainsString('8 pallets · 0 picos', $lineBlock);
        $this->assertStringContainsString('Ya cargado', $lineBlock);
        $this->assertStringContainsString('4 pallets · 0 picos', $lineBlock);
        $this->assertStringContainsString('Falta por cargar', $lineBlock);
        $this->assertStringContainsString('4 pallets · 0 picos', $lineBlock);
        $this->assertStringContainsString('Detalle en unidades', $lineBlock);
    }

    public function test_partial_remainder_can_be_explicitly_closed_without_changing_original_request(): void
    {
        Bus::fake();
        $this->seedBaseData();

        [, $almacen, $merchandiseRequest, , $stock] = $this->createPendingPalletRequest(requestedPallets: 3);

        $this->actingAs($almacen)
            ->post(route('dispatches.requests.generate', $merchandiseRequest))
            ->assertRedirect();

        $dispatch = GoodsDispatch::query()->where('merchandise_request_id', $merchandiseRequest->id)->firstOrFail();
        $line = $dispatch->lines()->firstOrFail();

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $dispatch), [
                'return_to_request' => '1',
                'finalize_dispatch' => '1',
                'completion_mode' => 'close_remainder',
                'remainder_close_reason' => 'Cliente cancela el resto de la salida.',
                'lines' => [
                    'line_'.$line->id => [
                        'line_id' => $line->id,
                        'stock_pallet_id' => $stock->id,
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
            ->assertRedirect(route('dispatches.requests.show', $merchandiseRequest));

        $freshRequest = $merchandiseRequest->fresh('lines');
        $this->assertSame(MerchandiseRequest::STATUS_COMPLETED, $freshRequest->status);
        $this->assertTrue($freshRequest->completed_with_shortfall);
        $this->assertSame(3, $freshRequest->requestedPalletsCount());
        $this->assertSame(300, $freshRequest->remainder_close_snapshot['target_units']);
        $this->assertSame(100, $freshRequest->remainder_close_snapshot['served_units']);
        $this->assertSame(200, $freshRequest->remainder_close_snapshot['unserved_units']);
    }

    public function test_required_units_can_be_covered_cumulatively_across_dispatches(): void
    {
        Bus::fake();
        $this->seedBaseData();

        [, $almacen, $merchandiseRequest, $firstDispatch, $firstLine, $stock] = $this->createDispatchWithRequiredUnits();

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $firstDispatch), [
                'return_to_request' => '1',
                'finalize_dispatch' => '1',
                'completion_mode' => 'leave_pending',
                'lines' => [
                    'line_'.$firstLine->id => [
                        'line_id' => $firstLine->id,
                        'stock_pallet_id' => $stock->id,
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
            ->assertRedirect(route('dispatches.requests.show', $merchandiseRequest));

        $this->assertSame(MerchandiseRequest::STATUS_PARTIALLY_FULFILLED, $merchandiseRequest->fresh()->status);

        $this->actingAs($almacen)
            ->post(route('dispatches.requests.generate', $merchandiseRequest->fresh()))
            ->assertRedirect();

        $secondDispatch = GoodsDispatch::query()
            ->where('merchandise_request_id', $merchandiseRequest->id)
            ->where('id', '!=', $firstDispatch->id)
            ->firstOrFail();
        $secondLine = $secondDispatch->lines()->firstOrFail();
        $this->assertSame(4000, (int) $secondLine->requested_units);
        $this->assertSame(0, $secondLine->requestedPallets());

        $this->actingAs($almacen)
            ->patch(route('dispatches.confirm-loading', $secondDispatch), [
                'return_to_request' => '1',
                'finalize_dispatch' => '1',
                'lines' => [
                    'line_'.$secondLine->id => [
                        'line_id' => $secondLine->id,
                        'stock_pallet_id' => $stock->id,
                        'loaded_pallets' => 0,
                        'loaded_partial_units' => 4000,
                        'allocations' => [[
                            'stock_pallet_id' => $stock->id,
                            'loaded_pallets' => 0,
                            'loaded_partial_units' => 4000,
                        ]],
                    ],
                ],
            ])
            ->assertRedirect(route('dispatches.requests.show', $merchandiseRequest));

        $this->assertSame(MerchandiseRequest::STATUS_SENT, $merchandiseRequest->fresh()->status);
        $this->assertSame(8000, (int) $stock->fresh()->quantity_units);
        $this->assertSame(2, $merchandiseRequest->goodsDispatches()->count());
    }

    private function seedBaseData(): void
    {
        $this->seed([
            RoleSeeder::class,
            ClientSeeder::class,
        ]);
    }

    private function createDispatchWithRequiredUnits(): array
    {
        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'REQ-UNITS-001',
            'units_per_pallet' => 6000,
        ]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'lot' => 'LOTE-REQ',
            'units_per_pallet' => 6000,
            'quantity_units' => 18000,
            'full_pallets' => 3,
            'warehouse_pallets' => 3,
            'peak_1' => 0,
        ]);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $requestLine = $merchandiseRequest->lines()->create([
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'line_type' => 'pallet',
            'lot' => $stock->lot,
            'units_per_pallet' => 6000,
            'requested_pallets' => 2,
            'requested_units' => 12000,
            'required_units' => 10000,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $merchandiseRequest->id,
            'type' => GoodsDispatch::TYPE_REQUEST,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $line = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'source_request_line_id' => $requestLine->id,
            'line_type' => 'pallet',
            'sku' => $item->sku,
            'description' => $item->description,
            'lot' => $stock->lot,
            'units_per_pallet' => 6000,
            'requested_pallets' => 2,
            'requested_units' => 12000,
            'loaded_pallets' => null,
            'loaded_partial_units' => null,
        ]);

        return [$client, $almacen, $merchandiseRequest, $dispatch, $line, $stock];
    }

    private function createPendingPalletRequest(int $requestedPallets): array
    {
        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'MULTI-DISPATCH-001',
            'units_per_pallet' => 100,
        ]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 100,
            'quantity_units' => max(500, $requestedPallets * 100),
            'full_pallets' => max(5, $requestedPallets),
            'warehouse_pallets' => max(5, $requestedPallets),
            'peak_1' => 0,
        ]);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        $merchandiseRequest->lines()->create([
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'line_type' => 'pallet',
            'lot' => $stock->lot,
            'units_per_pallet' => 100,
            'requested_pallets' => $requestedPallets,
            'requested_units' => $requestedPallets * 100,
        ]);

        return [$client, $almacen, $merchandiseRequest, $item, $stock];
    }

    private function makeUserWithRole(string $roleSlug, ?Client $client = null): User
    {
        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();

        return User::factory()->create([
            'role_id' => $role->id,
            'client_id' => $client?->id,
        ]);
    }

    private function fakeBrevoNotifications(): void
    {
        config([
            'services.brevo.notification_mail_enabled' => true,
            'services.brevo.key' => 'test-brevo-key',
            'services.brevo.base_url' => 'https://brevo.example.test/v3',
            'mail.from.address' => 'system@example.test',
            'mail.from.name' => 'MAXIMO WMS',
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://brevo.example.test/v3/smtp/email' => Http::response(['messageId' => 'notification-test'], 201)]);
    }

    private function extractArticleContaining(string $html, string $needle): string
    {
        $needlePosition = strpos($html, $needle);
        $this->assertNotFalse($needlePosition, "Expected [{$needle}] to be present in the response HTML.");

        $articleStart = strrpos(substr($html, 0, $needlePosition), '<article');
        $this->assertNotFalse($articleStart, "Expected [{$needle}] to be inside an article.");

        $articleEnd = strpos($html, '</article>', $needlePosition);
        $this->assertNotFalse($articleEnd, "Expected [{$needle}] article to close.");

        return substr($html, $articleStart, $articleEnd - $articleStart);
    }
}
