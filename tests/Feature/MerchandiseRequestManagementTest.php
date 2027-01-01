<?php

namespace Tests\Feature;

use App\Jobs\ProcessMerchandiseRequestSubmittedNotificationsJob;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Support\Stock\LotNormalizer;
use Database\Seeders\ClientSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class MerchandiseRequestManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_cliente_can_view_request_merchandise_form(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA000X',
        ]);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->get(route('merchandise-requests.create'))
            ->assertOk()
            ->assertSee('NUEVO PEDIDO')
            ->assertSee('Referencia / SKU')
            ->assertSee('Pallets')
            ->assertSee('Picos')
            ->assertSee('Añadir línea')
            ->assertSee('ENVIAR PEDIDO')
            ->assertSee('Sin líneas.')
            ->assertSee('delivery-address-card', false)
            ->assertSee('delivery-address-toggle', false)
            ->assertSee('delivery-address-text-field', false)
            ->assertDontSee('Camión propio')
            ->assertDontSee('Selecciona una referencia para ver el detalle')
            ->assertDontSee('Solicitar mercancía con selección clara')
            ->assertDontSee('Pensado para usuarios')
            ->assertDontSee('CAJA000X');
    }

    public function test_cliente_sees_only_own_open_requests_below_new_order(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $otherClient = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $otherUser = $this->makeUserWithRole(Role::CLIENTE, $otherClient);
        $item = Item::factory()->create(['client_id' => $client->id]);

        $pending = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        $preparing = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $sent = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_SENT,
        ]);
        $completed = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_COMPLETED,
        ]);
        $cancelled = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_CANCELLED,
        ]);
        $foreign = MerchandiseRequest::factory()->create([
            'client_id' => $otherClient->id,
            'requested_by' => $otherUser->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);

        MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $pending->id,
            'item_id' => $item->id,
            'requested_pallets' => 2,
        ]);

        $response = $this->actingAs($cliente)
            ->get(route('merchandise-requests.create'))
            ->assertOk()
            ->assertSeeInOrder(['NUEVO PEDIDO', 'ENVIAR PEDIDO', 'PEDIDOS PENDIENTES'])
            ->assertSee($pending->referenceCode())
            ->assertSee($preparing->referenceCode())
            ->assertDontSee($sent->referenceCode())
            ->assertDontSee($completed->referenceCode())
            ->assertDontSee($cancelled->referenceCode())
            ->assertDontSee($foreign->referenceCode())
            ->assertSee('1 línea /')
            ->assertSee('2 pallets');

        $response->assertSee(route('merchandise-requests.show', $pending), false);
    }

    public function test_cliente_sees_empty_pending_orders_state(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        Item::factory()->create(['client_id' => $client->id]);

        $this->actingAs($cliente)
            ->get(route('merchandise-requests.create'))
            ->assertOk()
            ->assertSee('PEDIDOS PENDIENTES')
            ->assertSee('Sin pedidos pendientes.');
    }

    public function test_cliente_cannot_open_another_clients_request_from_pending_orders(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $otherClient = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $otherUser = $this->makeUserWithRole(Role::CLIENTE, $otherClient);
        $foreign = MerchandiseRequest::factory()->create([
            'client_id' => $otherClient->id,
            'requested_by' => $otherUser->id,
        ]);

        $this->actingAs($cliente)
            ->get(route('merchandise-requests.show', $foreign))
            ->assertForbidden();
    }

    public function test_ajax_search_limits_results_and_hides_other_clients_items(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $otherClient = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        foreach (range(1, 18) as $index) {
            $item = Item::factory()->create([
                'client_id' => $client->id,
                'sku' => sprintf('CAJA%04d', $index),
                'description' => 'Catalogo cliente '.$index,
                'lot_key' => sprintf('L%04d', $index),
                'active' => true,
            ]);
            $this->createAvailableStock($item);
        }

        Item::factory()->create([
            'client_id' => $otherClient->id,
            'sku' => 'CAJA9999',
            'description' => 'Otro cliente',
            'active' => true,
        ]);

        $response = $this->actingAs($cliente)
            ->getJson(route('merchandise-requests.items.search', [
                'search' => 'CAJA',
            ]))
            ->assertOk();

        $data = $response->json('data');

        $this->assertCount(15, $data);
        $this->assertTrue(collect($data)->every(fn (array $item): bool => str_starts_with($item['sku'], 'CAJA')));
        $this->assertFalse(collect($data)->contains(fn (array $item): bool => $item['sku'] === 'CAJA9999'));
    }

    public function test_internal_ajax_search_uses_selected_client(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $otherClient = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'SEARCH-FRIES-001',
            'active' => true,
        ]);
        $this->createAvailableStock($item);
        $item = Item::factory()->create([
            'client_id' => $otherClient->id,
            'sku' => 'SEARCH-EDEL-001',
            'active' => true,
        ]);
        $this->createAvailableStock($item);

        $response = $this->actingAs($almacen)
            ->getJson(route('merchandise-requests.items.search', [
                'client_id' => $otherClient->id,
                'search' => 'SEARCH',
            ]))
            ->assertOk();

        $skus = collect($response->json('data'))->pluck('sku')->all();

        $this->assertContains('SEARCH-EDEL-001', $skus);
        $this->assertNotContains('SEARCH-FRIES-001', $skus);
    }

    public function test_cliente_ajax_search_ignores_foreign_client_id(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $otherClient = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'SEARCH-FRIES-002',
            'active' => true,
        ]);
        $this->createAvailableStock($item);
        $item = Item::factory()->create([
            'client_id' => $otherClient->id,
            'sku' => 'SEARCH-EDEL-002',
            'active' => true,
        ]);
        $this->createAvailableStock($item);

        $response = $this->actingAs($cliente)
            ->getJson(route('merchandise-requests.items.search', [
                'client_id' => $otherClient->id,
                'search' => 'SEARCH',
            ]))
            ->assertOk();

        $skus = collect($response->json('data'))->pluck('sku')->all();

        $this->assertContains('SEARCH-FRIES-002', $skus);
        $this->assertNotContains('SEARCH-EDEL-002', $skus);
    }

    public function test_cliente_can_create_request_with_lines(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA000X',
            'description' => 'Caja de prueba',
            'units_per_pallet' => 700,
        ]);
        $this->createAvailableStock($item, 4);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'quantities' => [
                    $item->id => 4,
                ],
            ])
            ->assertRedirect();

        $request = MerchandiseRequest::query()->firstOrFail();

        $this->assertSame(MerchandiseRequest::STATUS_PENDING, $request->status);
        $this->assertSame(4, $request->requestedPalletsCount());
        $this->assertDatabaseHas('merchandise_request_lines', [
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
            'lot' => LotNormalizer::NO_LOT,
            'requested_pallets' => 4,
            'requested_units' => 2800,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'client_id' => $client->id,
            'user_id' => $cliente->id,
            'event' => 'merchandise_request_created',
            'auditable_id' => $request->id,
        ]);
        Bus::assertDispatched(
            ProcessMerchandiseRequestSubmittedNotificationsJob::class,
            fn (ProcessMerchandiseRequestSubmittedNotificationsJob $job): bool => $job->merchandiseRequestId === $request->id
        );
    }

    public function test_cliente_can_save_reopen_modify_and_submit_draft_without_operational_side_effects(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $otherClient = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $foreignCliente = $this->makeUserWithRole(Role::CLIENTE, $otherClient);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'BORRADOR-001',
            'description' => 'Referencia de borrador',
            'units_per_pallet' => 100,
        ]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'quantity_units' => 1000,
            'units_per_pallet' => 100,
            'full_pallets' => 10,
            'warehouse_pallets' => 10,
            'status' => StockPallet::STATUS_AVAILABLE,
            'stock_category' => StockPallet::CATEGORY_IN_USE,
            'peak_1' => 0,
            'peak_2' => 0,
            'peak_3' => 0,
            'peak_4' => 0,
            'peak_5' => 0,
            'peak_6' => 0,
            'peak_7' => 0,
            'peak_8' => 0,
            'peak_9' => 0,
            'peak_10' => 0,
            'active' => true,
        ]);

        $this->actingAs($cliente)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'submit_action' => 'draft',
                'notes' => 'Primer comentario del pedido',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $draft = MerchandiseRequest::query()->firstOrFail();

        $this->assertSame(MerchandiseRequest::STATUS_DRAFT, $draft->status);
        $this->assertSame('Primer comentario del pedido', $draft->notes);
        $this->assertSame(0, $draft->lines()->count());
        $this->assertSame(1000, $stock->fresh()->quantity_units);
        $this->assertSame(10, (int) $stock->fresh()->warehouse_pallets);
        $this->assertSame(0, GoodsDispatch::query()->count());
        Bus::assertNotDispatched(ProcessMerchandiseRequestSubmittedNotificationsJob::class);
        $this->assertDatabaseCount('notification_deliveries', 0);

        $this->actingAs($almacen)
            ->get(route('dispatches.requests.index'))
            ->assertOk()
            ->assertDontSee($draft->referenceCode());

        $this->actingAs($foreignCliente)
            ->get(route('merchandise-requests.draft.edit', $draft))
            ->assertForbidden();

        $this->actingAs($foreignCliente)
            ->patch(route('merchandise-requests.draft.update', $draft), [
                'service_level' => 'standard_24h',
                'submit_action' => 'draft',
                'notes' => 'Intento ajeno',
            ])
            ->assertForbidden();

        $this->actingAs($cliente)
            ->get(route('merchandise-requests.show', $draft))
            ->assertOk()
            ->assertSee('Modificar borrador');

        $this->actingAs($cliente)
            ->get(route('merchandise-requests.draft.edit', $draft))
            ->assertOk()
            ->assertSee('EDITAR BORRADOR')
            ->assertSee('Primer comentario del pedido');

        $this->actingAs($cliente)
            ->patch(route('merchandise-requests.draft.update', $draft), [
                'service_level' => 'standard_24h',
                'submit_action' => 'draft',
                'notes' => 'Comentario actualizado',
                'lines' => [
                    'line_1' => [
                        'item_id' => $item->id,
                        'line_type' => 'pallet',
                        'quantity' => 3,
                        'fill_truck' => '1',
                    ],
                ],
            ])
            ->assertRedirect(route('merchandise-requests.show', $draft));

        $draft->refresh();
        $this->assertSame(MerchandiseRequest::STATUS_DRAFT, $draft->status);
        $this->assertSame('Comentario actualizado', $draft->notes);
        $this->assertDatabaseHas('merchandise_request_lines', [
            'merchandise_request_id' => $draft->id,
            'item_id' => $item->id,
            'requested_pallets' => 3,
            'fill_truck' => true,
        ]);
        $this->assertSame(1000, $stock->fresh()->quantity_units);
        $this->assertSame(0, GoodsDispatch::query()->count());
        Bus::assertNotDispatched(ProcessMerchandiseRequestSubmittedNotificationsJob::class);
        $this->assertDatabaseCount('notification_deliveries', 0);

        $this->actingAs($cliente)
            ->patch(route('merchandise-requests.draft.update', $draft), [
                'service_level' => 'standard_24h',
                'submit_action' => 'submit',
                'notes' => 'Enviar al final del dia',
                'lines' => [
                    'line_1' => [
                        'item_id' => $item->id,
                        'line_type' => 'pallet',
                        'quantity' => 3,
                        'fill_truck' => '1',
                    ],
                ],
            ])
            ->assertRedirect(route('merchandise-requests.show', $draft));

        $draft->refresh();
        $this->assertSame(MerchandiseRequest::STATUS_PENDING, $draft->status);
        $this->assertSame('Enviar al final del dia', $draft->notes);
        $this->assertSame(1000, $stock->fresh()->quantity_units);
        $this->assertSame(0, GoodsDispatch::query()->count());
        Bus::assertDispatched(
            ProcessMerchandiseRequestSubmittedNotificationsJob::class,
            fn (ProcessMerchandiseRequestSubmittedNotificationsJob $job): bool => $job->merchandiseRequestId === $draft->id
        );
    }

    public function test_submitting_draft_executes_normal_line_validation(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $draft = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_DRAFT,
        ]);

        $this->actingAs($cliente)
            ->from(route('merchandise-requests.draft.edit', $draft))
            ->patch(route('merchandise-requests.draft.update', $draft), [
                'service_level' => 'standard_24h',
                'submit_action' => 'submit',
            ])
            ->assertRedirect(route('merchandise-requests.draft.edit', $draft))
            ->assertSessionHasErrors('lines');

        $this->assertSame(MerchandiseRequest::STATUS_DRAFT, $draft->fresh()->status);
        Bus::assertNotDispatched(ProcessMerchandiseRequestSubmittedNotificationsJob::class);
    }

    public function test_comments_and_fill_truck_instruction_flow_to_preparation_and_loading(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'RELLENO-001',
            'description' => 'Referencia para rellenar camion',
            'units_per_pallet' => 250,
        ]);
        StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'quantity_units' => 2500,
            'units_per_pallet' => 250,
            'full_pallets' => 10,
            'warehouse_pallets' => 10,
        ]);

        $this->actingAs($cliente)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'submit_action' => 'submit',
                'notes' => 'Cargar junto al pedido principal',
                'lines' => [
                    'line_1' => [
                        'item_id' => $item->id,
                        'line_type' => 'pallet',
                        'quantity' => 2,
                        'fill_truck' => '1',
                    ],
                ],
            ])
            ->assertRedirect();

        $request = MerchandiseRequest::query()->with('lines')->firstOrFail();
        $this->assertTrue((bool) $request->lines->first()->fill_truck);

        $this->actingAs($cliente)
            ->get(route('merchandise-requests.show', $request))
            ->assertOk()
            ->assertSee('Comentarios del pedido')
            ->assertSee('Cargar junto al pedido principal')
            ->assertSee('PARA RELLENAR CAMION');

        $this->actingAs($almacen)
            ->post(route('dispatches.requests.generate', $request))
            ->assertRedirect();

        $dispatch = GoodsDispatch::query()->with('lines')->firstOrFail();
        $this->assertSame('Cargar junto al pedido principal', $dispatch->notes);
        $this->assertTrue((bool) $dispatch->lines->first()->fill_truck);

        $this->actingAs($almacen)
            ->get(route('dispatches.requests.show', $request))
            ->assertOk()
            ->assertSee('Comentarios del pedido')
            ->assertSee('PARA RELLENAR CAMION');

        $this->actingAs($almacen)
            ->get(route('dispatches.show', $dispatch))
            ->assertOk()
            ->assertSee('Comentarios del pedido')
            ->assertSee('PARA RELLENAR CAMION');
    }

    public function test_cliente_can_add_optional_destination_location_per_request_line(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'DESTINO-001',
            'units_per_pallet' => 100,
        ]);
        $this->createAvailableStock($item, 2);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'lines' => [
                    'line_1' => [
                        'item_id' => $item->id,
                        'line_type' => 'pallet',
                        'quantity' => 2,
                        'destination_location' => 'Pasillo 4 - Hueco B',
                    ],
                ],
            ])
            ->assertRedirect();

        $request = MerchandiseRequest::query()->firstOrFail();

        $this->assertDatabaseHas('merchandise_request_lines', [
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
            'requested_pallets' => 2,
            'destination_location' => 'Pasillo 4 - Hueco B',
        ]);
    }

    public function test_client_with_required_units_enabled_can_create_request_with_need_per_line(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'NEED-001',
            'units_per_pallet' => 6000,
        ]);
        $this->createAvailableStock($item, 2);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'lines' => [
                    'line_1' => [
                        'item_id' => $item->id,
                        'line_type' => 'pallet',
                        'quantity' => 2,
                        'required_units' => 10000,
                    ],
                ],
            ])
            ->assertRedirect();

        $request = MerchandiseRequest::query()->firstOrFail();

        $this->assertDatabaseHas('merchandise_request_lines', [
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
            'requested_pallets' => 2,
            'requested_units' => 12000,
            'required_units' => 10000,
        ]);

        $this->actingAs($cliente)
            ->get(route('merchandise-requests.show', $request))
            ->assertOk()
            ->assertSeeText('Necesidad a cubrir: 10.000 uds.');
    }

    public function test_client_without_required_units_enabled_cannot_force_need_by_payload(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'NO-NEED-001',
            'units_per_pallet' => 1000,
        ]);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->from(route('merchandise-requests.create'))
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'lines' => [
                    'line_1' => [
                        'item_id' => $item->id,
                        'line_type' => 'pallet',
                        'quantity' => 1,
                        'required_units' => 10000,
                    ],
                ],
            ])
            ->assertRedirect(route('merchandise-requests.create'))
            ->assertSessionHasErrors('lines.line_1.required_units');

        $this->assertDatabaseMissing('merchandise_requests', [
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
        ]);
    }

    public function test_required_units_rejects_zero_negative_decimal_and_text_values(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'NEED-INVALID',
            'units_per_pallet' => 1000,
        ]);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        foreach ([0, -1, '10.5', 'texto'] as $requiredUnits) {
            $this->actingAs($cliente)
                ->from(route('merchandise-requests.create'))
                ->post(route('merchandise-requests.store'), [
                    'service_level' => 'standard_24h',
                    'lines' => [
                        'line_1' => [
                            'item_id' => $item->id,
                            'line_type' => 'pallet',
                            'quantity' => 1,
                            'required_units' => $requiredUnits,
                        ],
                    ],
                ])
                ->assertRedirect(route('merchandise-requests.create'))
                ->assertSessionHasErrors('lines.line_1.required_units');
        }

        $this->assertSame(0, MerchandiseRequest::query()->count());
    }

    public function test_cliente_crea_pedido_solo_para_si_mismo_aunque_envie_client_id(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $otherClient = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'OWN-ORDER-001',
            'units_per_pallet' => 100,
        ]);
        $this->createAvailableStock($item, 2);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'client_id' => $otherClient->id,
                'lines' => [
                    'line_1' => [
                        'item_id' => $item->id,
                        'line_type' => 'pallet',
                        'quantity' => 2,
                    ],
                ],
            ])
            ->assertRedirect();

        $request = MerchandiseRequest::query()->firstOrFail();

        $this->assertSame($client->id, $request->client_id);
        $this->assertSame($cliente->id, $request->requested_by);
        $this->assertDatabaseHas('merchandise_request_lines', [
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
            'requested_pallets' => 2,
        ]);
    }

    public function test_cliente_no_puede_crear_pedido_para_otro_cliente_manipulando_referencia(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $otherClient = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $otherItem = Item::factory()->create([
            'client_id' => $otherClient->id,
            'sku' => 'FOREIGN-ORDER-001',
        ]);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->from(route('merchandise-requests.create'))
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'client_id' => $otherClient->id,
                'lines' => [
                    'line_1' => [
                        'item_id' => $otherItem->id,
                        'line_type' => 'pallet',
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertRedirect(route('merchandise-requests.create'))
            ->assertSessionHasErrors('lines');

        $this->assertDatabaseCount('merchandise_requests', 0);
    }

    public function test_almacen_puede_crear_pedido_para_cualquier_cliente(): void
    {
        $this->assertInternalRoleCanCreateRequestForClient(Role::ALMACEN);
    }

    public function test_almacen_con_cliente_historico_puede_elegir_edelvives_y_crear_el_pedido(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $legacyClient = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $edelvives = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN, $legacyClient);
        $otherItem = Item::factory()->create(['client_id' => $legacyClient->id, 'sku' => 'INC-WMS-001']);
        $this->createAvailableStock($otherItem, 5);
        $item = Item::factory()->create(['client_id' => $edelvives->id, 'sku' => 'INC-WMS-002', 'units_per_pallet' => 100]);
        $stock = $this->createAvailableStock($item, 2);

        $this->actingAs($almacen)
            ->get(route('merchandise-requests.create'))
            ->assertOk()
            ->assertViewHas('canChooseClient', true)
            ->assertSee($edelvives->name);

        $this->get(route('merchandise-requests.create', ['client_id' => $edelvives->id]))
            ->assertOk()
            ->assertViewHas('selectedClientId', $edelvives->id)
            ->assertSee('Referencia / SKU');

        $this->getJson(route('merchandise-requests.items.search', ['client_id' => $edelvives->id, 'search' => 'INC-WMS']))
            ->assertOk()
            ->assertJsonFragment(['sku' => $item->sku, 'item_id' => $item->id, 'available_pallets' => 2])
            ->assertJsonMissing(['sku' => $otherItem->sku]);

        $response = $this->post(route('merchandise-requests.store'), [
            'client_id' => $edelvives->id,
            'service_level' => 'standard_24h',
            'lines' => [['item_id' => $item->id, 'stock_pallet_id' => $stock->id, 'line_type' => 'pallet', 'quantity' => 1]],
        ]);

        $order = MerchandiseRequest::query()->sole();
        $response->assertRedirect(route('merchandise-requests.show', $order))->assertSessionHasNoErrors();
        $this->assertSame($edelvives->id, $order->client_id);
        $this->assertSame($almacen->id, $order->requested_by);
        $this->assertDatabaseHas('merchandise_request_lines', [
            'merchandise_request_id' => $order->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'requested_pallets' => 1,
        ]);
        $this->assertSame(200, (int) $stock->fresh()->quantity_units);
    }

    public function test_administracion_puede_crear_pedido_para_cualquier_cliente(): void
    {
        $this->assertInternalRoleCanCreateRequestForClient(Role::ADMINISTRACION);
    }

    public function test_superadmin_puede_crear_pedido_para_cualquier_cliente(): void
    {
        $this->assertInternalRoleCanCreateRequestForClient(Role::SUPERADMIN);
    }

    public function test_usuario_no_autorizado_no_puede_crear_pedido_en_nombre_de_cliente(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $item = Item::factory()->create(['client_id' => $client->id]);
        $clienteSinClienteAsignado = $this->makeUserWithRole(Role::CLIENTE);

        $this->actingAs($clienteSinClienteAsignado)
            ->get(route('merchandise-requests.create', ['client_id' => $client->id]))
            ->assertForbidden();

        $this->actingAs($clienteSinClienteAsignado)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'client_id' => $client->id,
                'lines' => [
                    'line_1' => [
                        'item_id' => $item->id,
                        'line_type' => 'pallet',
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('merchandise_requests', 0);
    }

    public function test_pedido_cliente_dentro_de_horario_no_muestra_aviso_fuera_ventana(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'units_per_pallet' => 700,
        ]);
        $this->createAvailableStock($item, 2);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->travelTo(Carbon::parse('2026-01-05 08:00:00', config('app.timezone')));

        $this->actingAs($cliente)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'quantities' => [
                    $item->id => 2,
                ],
            ])
            ->assertRedirect()
            ->assertSessionMissing('warning');

        $this->travelBack();
    }

    public function test_pedido_cliente_antes_de_las_7_muestra_aviso_fuera_ventana(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'units_per_pallet' => 700,
        ]);
        $this->createAvailableStock($item, 2);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->travelTo(Carbon::parse('2026-01-05 05:59:59', config('app.timezone')));

        $this->actingAs($cliente)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'quantities' => [
                    $item->id => 2,
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('warning');

        $this->travelBack();
    }

    public function test_pedido_cliente_despues_de_las_15_muestra_aviso_fuera_ventana(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'units_per_pallet' => 700,
        ]);
        $this->createAvailableStock($item, 2);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->travelTo(Carbon::parse('2026-01-05 14:01:00', config('app.timezone')));

        $this->actingAs($cliente)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'quantities' => [
                    $item->id => 2,
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('warning');

        $this->travelBack();
    }

    public function test_pedido_cliente_fin_de_semana_muestra_aviso_fuera_ventana(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'units_per_pallet' => 700,
        ]);
        $this->createAvailableStock($item, 2);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->travelTo(Carbon::parse('2026-01-03 10:00:00', config('app.timezone')));

        $this->actingAs($cliente)
            ->get(route('merchandise-requests.create'))
            ->assertOk()
            ->assertSee('Estas realizando el pedido fuera de la ventana operativa contractual de planificacion.');

        $this->actingAs($cliente)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'quantities' => [
                    $item->id => 2,
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('warning');

        $this->travelBack();
    }

    public function test_show_muestra_aviso_estructurado_fuera_de_horario_y_lineas_en_tabla(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA0030',
            'units_per_pallet' => 700,
        ]);
        $this->createAvailableStock($item, 2);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->travelTo(Carbon::parse('2026-01-03 10:00:00', config('app.timezone')));

        $this->actingAs($cliente)
            ->followingRedirects()
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'quantities' => [
                    $item->id => 2,
                ],
            ])
            ->assertOk()
            ->assertSee('Solicitud registrada y notificada correctamente.')
            ->assertSee('Pedido fuera de horario operativo')
            ->assertSee('order-lines-title', false)
            ->assertSee('CAJA0030');

        $this->travelBack();
    }

    public function test_pedido_fuera_de_horario_se_registra_igualmente(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'units_per_pallet' => 700,
        ]);
        $this->createAvailableStock($item, 3);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->travelTo(Carbon::parse('2026-01-03 10:00:00', config('app.timezone')));

        $this->actingAs($cliente)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'quantities' => [
                    $item->id => 3,
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('warning');

        $request = MerchandiseRequest::query()->firstOrFail();

        $this->assertSame(MerchandiseRequest::STATUS_PENDING, $request->status);
        $this->assertSame(3, $request->requestedPalletsCount());

        $this->travelBack();
    }

    public function test_cliente_can_create_request_with_peak_line_from_stock_variant(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'PICO0001',
            'description' => 'Referencia con pico',
            'units_per_pallet' => 700,
        ]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'lot' => 'LOT-PICO',
            'units_per_pallet' => 700,
            'full_pallets' => 2,
            'peaks_count' => 1,
            'additional_peaks' => [256 => 120],
            'quantity_units' => 1520,
            'status' => StockPallet::STATUS_AVAILABLE,
            'active' => true,
        ]);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'lines' => [
                    'peak_variant' => [
                        'item_id' => $item->id,
                        'line_type' => 'peak',
                        'stock_pallet_id' => $stock->id,
                        'stock_peak_index' => 256,
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertRedirect();

        $request = MerchandiseRequest::query()->firstOrFail();

        $this->assertDatabaseHas('merchandise_request_lines', [
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'line_type' => 'peak',
            'stock_peak_index' => 256,
            'lot' => 'LOT-PICO',
            'requested_pallets' => 0,
            'requested_peaks' => 1,
            'requested_units' => 120,
        ]);
    }

    public function test_cliente_can_create_request_with_multiple_line_payload(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $firstItem = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'LINEA001',
            'units_per_pallet' => 100,
        ]);
        $secondItem = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'LINEA002',
            'units_per_pallet' => 80,
        ]);
        $this->createAvailableStock($firstItem, 2);
        $this->createAvailableStock($secondItem, 3);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'lines' => [
                    'line_1' => [
                        'item_id' => $firstItem->id,
                        'line_type' => 'pallet',
                        'quantity' => 2,
                    ],
                    'line_2' => [
                        'item_id' => $secondItem->id,
                        'line_type' => 'pallet',
                        'quantity' => 3,
                    ],
                ],
            ])
            ->assertRedirect();

        $request = MerchandiseRequest::query()->firstOrFail();

        $this->assertSame(2, $request->lines()->count());
        $this->assertSame(5, $request->requestedPalletsCount());
        $this->assertDatabaseHas('merchandise_request_lines', [
            'merchandise_request_id' => $request->id,
            'item_id' => $firstItem->id,
            'requested_pallets' => 2,
            'requested_units' => 200,
        ]);
        $this->assertDatabaseHas('merchandise_request_lines', [
            'merchandise_request_id' => $request->id,
            'item_id' => $secondItem->id,
            'requested_pallets' => 3,
            'requested_units' => 240,
        ]);
    }

    public function test_cliente_request_does_not_decrement_stock_until_dispatch(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'STOCK001',
            'units_per_pallet' => 50,
        ]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 50,
            'full_pallets' => 6,
            'peaks_count' => 1,
            'peak_1' => 25,
            'quantity_units' => 325,
            'status' => StockPallet::STATUS_AVAILABLE,
            'active' => true,
        ]);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'lines' => [
                    'pallet_variant' => [
                        'item_id' => $item->id,
                        'line_type' => 'pallet',
                        'stock_pallet_id' => $stock->id,
                        'quantity' => 2,
                    ],
                ],
            ])
            ->assertRedirect();

        $stock->refresh();

        $this->assertSame(6, $stock->full_pallets);
        $this->assertSame(1, $stock->peaks_count);
        $this->assertSame(25, $stock->peak_1);
        $this->assertSame(325, $stock->quantity_units);
    }

    public function test_cliente_can_create_a_second_request_after_submitting_the_first_one(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $firstItem = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA0001',
            'description' => 'Primera referencia',
            'units_per_pallet' => 700,
        ]);
        $this->createAvailableStock($firstItem, 2);
        $secondItem = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA0002',
            'description' => 'Segunda referencia',
            'units_per_pallet' => 560,
        ]);
        $this->createAvailableStock($secondItem, 3);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'quantities' => [
                    $firstItem->id => 2,
                ],
            ])
            ->assertRedirect();

        $this->actingAs($cliente)
            ->get(route('merchandise-requests.create'))
            ->assertOk()
            ->assertSee('Referencia / SKU')
            ->assertDontSee('data-request-hidden-quantity', false);

        $this->actingAs($cliente)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'quantities' => [
                    $secondItem->id => 3,
                ],
            ])
            ->assertRedirect();

        $this->assertSame(2, MerchandiseRequest::query()->count());
        $this->assertDatabaseHas('merchandise_request_lines', [
            'item_id' => $firstItem->id,
            'requested_pallets' => 2,
        ]);
        $this->assertDatabaseHas('merchandise_request_lines', [
            'item_id' => $secondItem->id,
            'requested_pallets' => 3,
        ]);
    }

    public function test_cliente_cannot_create_empty_request(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
        ]);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->from(route('merchandise-requests.create'))
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'quantities' => [
                    $item->id => 0,
                ],
            ])
            ->assertRedirect(route('merchandise-requests.create'))
            ->assertSessionHasErrors('quantities');
    }

    public function test_cliente_cannot_create_empty_request_with_line_payload(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
        ]);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->from(route('merchandise-requests.create'))
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'lines' => [
                    'line_1' => [
                        'item_id' => $item->id,
                        'line_type' => 'pallet',
                        'quantity' => 0,
                    ],
                ],
            ])
            ->assertRedirect(route('merchandise-requests.create'))
            ->assertSessionHasErrors('lines');
    }

    public function test_cliente_cannot_create_request_with_negative_or_decimal_pallets(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
        ]);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->from(route('merchandise-requests.create'))
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'quantities' => [
                    $item->id => -1,
                ],
            ])
            ->assertRedirect(route('merchandise-requests.create'))
            ->assertSessionHasErrors('quantities');

        $this->actingAs($cliente)
            ->from(route('merchandise-requests.create'))
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'quantities' => [
                    $item->id => '1.5',
                ],
            ])
            ->assertRedirect(route('merchandise-requests.create'))
            ->assertSessionHasErrors('quantities.'.$item->id);
    }

    public function test_cliente_only_sees_own_requests(): void
    {
        $this->seedBaseData();

        $firstClient = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $secondClient = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $firstClient);
        $otherUser = $this->makeUserWithRole(Role::CLIENTE, $secondClient);

        $ownRequest = MerchandiseRequest::factory()->create([
            'client_id' => $firstClient->id,
            'requested_by' => $cliente->id,
        ]);
        $foreignRequest = MerchandiseRequest::factory()->create([
            'client_id' => $secondClient->id,
            'requested_by' => $otherUser->id,
        ]);

        $this->actingAs($cliente)
            ->get(route('merchandise-requests.index'))
            ->assertOk()
            ->assertSee($ownRequest->referenceCode())
            ->assertDontSee($foreignRequest->referenceCode());
    }

    public function test_cliente_sees_request_status_in_spanish_and_cannot_change_it(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $merchandiseRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_SENT,
        ]);
        GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $merchandiseRequest->id,
            'status' => GoodsDispatch::STATUS_SENT,
            'sent_at' => now(),
            'stock_applied_at' => now(),
        ]);

        $this->actingAs($cliente)
            ->get(route('merchandise-requests.show', $merchandiseRequest))
            ->assertOk()
            ->assertSee('Enviado')
            ->assertDontSee('Marcar como completado');

        $this->actingAs($cliente)
            ->patch(route('merchandise-requests.update-status', $merchandiseRequest), [
                'status' => MerchandiseRequest::STATUS_COMPLETED,
            ])
            ->assertForbidden();
    }

    public function test_roles_internos_completan_un_pedido_enviado_y_sincronizan_su_salida(): void
    {
        Bus::fake();
        $this->seedBaseData();
        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $requester = $this->makeUserWithRole(Role::CLIENTE, $client);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 40]);

        foreach ([Role::SUPERADMIN, Role::ADMINISTRACION, Role::ALMACEN] as $roleSlug) {
            $internal = $this->makeUserWithRole($roleSlug);
            $request = MerchandiseRequest::factory()->create([
                'client_id' => $client->id,
                'requested_by' => $requester->id,
                'status' => MerchandiseRequest::STATUS_SENT,
                'shipped_at' => now(),
            ]);
            $dispatch = GoodsDispatch::factory()->create([
                'client_id' => $client->id,
                'merchandise_request_id' => $request->id,
                'status' => GoodsDispatch::STATUS_SENT,
                'sent_at' => now(),
                'stock_applied_at' => now(),
            ]);
            $dispatch->lines()->create([
                'item_id' => $item->id,
                'sku' => $item->sku,
                'description' => $item->description,
                'line_type' => 'pallet',
                'pallets' => 1,
                'units_per_pallet' => 40,
                'requested_pallets' => 1,
                'requested_units' => 40,
                'loaded_pallets' => 1,
                'confirmed_at' => now(),
                'confirmed_by' => $internal->id,
            ]);

            $this->actingAs($internal)
                ->get(route('merchandise-requests.show', $request))
                ->assertOk()
                ->assertSee('Marcar como completado');

            $this->actingAs($internal)
                ->get(route('dispatches.requests.show', $request))
                ->assertOk()
                ->assertSee('Marcar como completado');

            $this->actingAs($internal)
                ->patch(route('merchandise-requests.update-status', $request), [
                    'status' => MerchandiseRequest::STATUS_COMPLETED,
                ])
                ->assertRedirect(route('merchandise-requests.show', $request));

            $this->assertSame(MerchandiseRequest::STATUS_COMPLETED, $request->fresh()->status);
            $this->assertSame(GoodsDispatch::STATUS_COMPLETED, $dispatch->fresh()->status);
            $this->assertNotNull($request->fresh()->completed_at);
            $this->assertNotNull($dispatch->fresh()->completed_at);
        }
    }

    public function test_cliente_can_filter_requests_by_item_sku_without_optional_columns(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $otherClient = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $otherRequester = $this->makeUserWithRole(Role::CLIENTE, $otherClient);

        $matchingItem = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA0001',
            'description' => 'Mercancia cliente',
        ]);
        $otherItem = Item::factory()->create([
            'client_id' => $otherClient->id,
            'sku' => 'OTRA0001',
        ]);

        $matchingRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        $otherRequest = MerchandiseRequest::factory()->create([
            'client_id' => $otherClient->id,
            'requested_by' => $otherRequester->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);

        $matchingRequest->lines()->create([
            'item_id' => $matchingItem->id,
            'lot' => null,
            'units_per_pallet' => $matchingItem->units_per_pallet,
            'requested_pallets' => 2,
            'requested_units' => $matchingItem->units_per_pallet * 2,
        ]);
        $otherRequest->lines()->create([
            'item_id' => $otherItem->id,
            'lot' => null,
            'units_per_pallet' => $otherItem->units_per_pallet,
            'requested_pallets' => 1,
            'requested_units' => $otherItem->units_per_pallet,
        ]);

        $this->actingAs($cliente)
            ->get(route('merchandise-requests.index', [
                'status' => MerchandiseRequest::STATUS_PENDING,
                'search' => 'CAJA0001',
            ]))
            ->assertOk()
            ->assertSee($matchingRequest->referenceCode())
            ->assertDontSee($otherRequest->referenceCode());
    }

    public function test_ajax_search_excludes_blocked_and_obsolete_items(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $activeItem = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'ACTIVO001',
            'status' => Item::STATUS_ACTIVE,
            'active' => true,
        ]);
        $this->createAvailableStock($activeItem);
        Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'BLOQ001',
            'status' => Item::STATUS_BLOCKED,
            'active' => false,
        ]);
        Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'OBSO001',
            'status' => Item::STATUS_OBSOLETE,
            'active' => false,
        ]);

        $response = $this->actingAs($cliente)
            ->getJson(route('merchandise-requests.items.search', [
                'search' => '001',
            ]))
            ->assertOk();

        $skus = collect($response->json('data'))->pluck('sku')->all();

        $this->assertContains('ACTIVO001', $skus);
        $this->assertNotContains('BLOQ001', $skus);
        $this->assertNotContains('OBSO001', $skus);
    }

    public function test_internal_roles_can_view_received_requests(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $requester = $this->makeUserWithRole(Role::CLIENTE, $client);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $requester->id,
        ]);

        foreach ([Role::ALMACEN, Role::ADMINISTRACION, Role::SUPERADMIN] as $roleSlug) {
            $user = $this->makeUserWithRole($roleSlug);

            $this->actingAs($user)
                ->get(route('merchandise-requests.index'))
                ->assertOk()
                ->assertSee($request->referenceCode());
        }
    }

    public function test_internal_listing_shows_peaks_units_and_associated_dispatch(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $requester = $this->makeUserWithRole(Role::CLIENTE, $client);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 40]);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $requester->id,
        ]);
        MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'requested_pallets' => 3,
            'requested_peaks' => 0,
            'requested_units' => 120,
            'units_per_pallet' => 40,
        ]);
        MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
            'line_type' => 'peak',
            'requested_pallets' => 0,
            'requested_peaks' => 1,
            'requested_units' => 15,
            'units_per_pallet' => 40,
            'units_per_peak' => 15,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $request->id,
            'type' => GoodsDispatch::TYPE_REQUEST,
        ]);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);

        $this->actingAs($almacen)
            ->get(route('merchandise-requests.index'))
            ->assertOk()
            ->assertSee($request->referenceCode())
            ->assertSee('135')
            ->assertSee($dispatch->dispatchNumber());
    }

    public function test_internal_request_detail_prioritizes_loading_workflow(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $requester = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'OPERATIVO-001',
            'description' => 'Linea visible para preparar',
            'units_per_pallet' => 40,
        ]);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $requester->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'requested_pallets' => 2,
            'requested_units' => 80,
            'units_per_pallet' => 40,
        ]);

        $response = $this->actingAs($almacen)
            ->get(route('merchandise-requests.show', $request))
            ->assertOk()
            ->assertSee('Líneas del pedido')
            ->assertSee('Empezar carga')
            ->assertDontSee('Generar salida')
            ->assertSee('OPERATIVO-001')
            ->assertSee('Linea visible para preparar')
            ->assertSee('Sin registro')
            ->assertSee('Más acciones')
            ->assertSee('Imprimir preparación')
            ->assertSee('Cambiar estado');

        $html = $response->getContent();

        $this->assertLessThan(
            strpos($html, 'Más acciones'),
            strpos($html, 'data-order-preparation-section'),
            'La preparación y las líneas deben aparecer antes que las acciones secundarias.'
        );
    }

    public function test_start_loading_from_request_detail_creates_dispatch_and_opens_loading_screen(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $requester = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'START-LOAD-001',
            'units_per_pallet' => 50,
        ]);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $requester->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'requested_pallets' => 3,
            'requested_units' => 150,
            'units_per_pallet' => 50,
        ]);

        $this->actingAs($almacen)
            ->post(route('dispatches.requests.generate', $request), [
                'return_to_request' => '1',
            ])
            ->assertRedirect(route('dispatches.requests.show', $request));

        $dispatch = GoodsDispatch::query()->where('merchandise_request_id', $request->id)->firstOrFail();

        $this->assertSame(GoodsDispatch::STATUS_PREPARING, $dispatch->status);
        $this->assertDatabaseHas('goods_dispatch_lines', [
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'requested_pallets' => 3,
        ]);

        $this->actingAs($almacen)
            ->get(route('dispatches.requests.show', $request))
            ->assertOk()
            ->assertSee('START-LOAD-001')
            ->assertSee('LÍNEAS DEL PEDIDO Y CARGA REAL')
            ->assertSee('Partida / lote / ubicaci')
            ->assertSee('Confirmar envío')
            ->assertDontSee('Confirmar envío y abrir albarán');
    }

    public function test_existing_dispatch_shows_continue_loading_on_request_detail(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $requester = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id, 'sku' => 'CONTINUE-001']);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $requester->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $line = MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'requested_pallets' => 1,
            'requested_units' => $item->units_per_pallet,
            'units_per_pallet' => $item->units_per_pallet,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $request->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $dispatch->lines()->create([
            'item_id' => $item->id,
            'source_request_line_id' => $line->id,
            'sku' => $item->sku,
            'description' => $item->description,
            'line_type' => 'pallet',
            'units_per_pallet' => $item->units_per_pallet,
            'pallets' => 1,
            'requested_pallets' => 1,
            'requested_units' => $item->units_per_pallet,
        ]);

        $this->actingAs($almacen)
            ->get(route('merchandise-requests.show', $request))
            ->assertOk()
            ->assertSee('Continuar carga')
            ->assertDontSee('Empezar carga')
            ->assertDontSee('Generar salida')
            ->assertSee(route('dispatches.requests.show', $request), false);
    }

    public function test_cliente_does_not_see_internal_loading_actions_on_request_detail(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $item = Item::factory()->create(['client_id' => $client->id, 'sku' => 'CLIENT-VIEW-001']);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
        ]);

        $this->actingAs($cliente)
            ->get(route('merchandise-requests.show', $request))
            ->assertOk()
            ->assertSee('CLIENT-VIEW-001')
            ->assertDontSee('Empezar carga')
            ->assertDontSee('Continuar carga')
            ->assertDontSee('Más acciones')
            ->assertDontSee('Cambiar estado');

    }

    public function test_internal_roles_can_start_loading_from_request_detail(): void
    {
        $this->seedBaseData();

        foreach ([Role::ALMACEN, Role::ADMINISTRACION, Role::SUPERADMIN] as $roleSlug) {
            $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
            $requester = $this->makeUserWithRole(Role::CLIENTE, $client);
            $internal = $this->makeUserWithRole($roleSlug);
            $item = Item::factory()->create([
                'client_id' => $client->id,
                'sku' => strtoupper($roleSlug).'-LOAD-001',
                'units_per_pallet' => 20,
            ]);
            $request = MerchandiseRequest::factory()->create([
                'client_id' => $client->id,
                'requested_by' => $requester->id,
                'status' => MerchandiseRequest::STATUS_PENDING,
            ]);
            MerchandiseRequestLine::factory()->create([
                'merchandise_request_id' => $request->id,
                'item_id' => $item->id,
                'line_type' => 'pallet',
                'requested_pallets' => 1,
                'requested_units' => 20,
                'units_per_pallet' => 20,
            ]);

            $this->actingAs($internal)
                ->get(route('merchandise-requests.show', $request))
                ->assertOk()
                ->assertSee('Empezar carga');

            $this->actingAs($internal)
                ->post(route('dispatches.requests.generate', $request), [
                    'return_to_request' => '1',
                ])
                ->assertRedirect(route('dispatches.requests.show', $request));

            $this->assertDatabaseHas('goods_dispatches', [
                'merchandise_request_id' => $request->id,
                'created_by' => $internal->id,
                'status' => GoodsDispatch::STATUS_PREPARING,
            ]);
        }
    }

    public function test_superadmin_administracion_and_almacen_can_add_line_to_editable_request(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();

        foreach ([Role::SUPERADMIN, Role::ADMINISTRACION, Role::ALMACEN] as $roleSlug) {
            $requester = $this->makeUserWithRole(Role::CLIENTE, $client);
            $internal = $this->makeUserWithRole($roleSlug);
            $item = Item::factory()->create([
                'client_id' => $client->id,
                'sku' => strtoupper($roleSlug).'-ADD-LINE',
                'units_per_pallet' => 25,
            ]);
            $this->createAvailableStock($item, 3);
            $request = MerchandiseRequest::factory()->create([
                'client_id' => $client->id,
                'requested_by' => $requester->id,
                'status' => MerchandiseRequest::STATUS_PENDING,
            ]);

            $this->actingAs($internal)
                ->post(route('merchandise-requests.lines.store', $request), [
                    'lines' => [
                        'line_1' => [
                            'item_id' => $item->id,
                            'line_type' => 'pallet',
                            'quantity' => 3,
                            'destination_location' => 'Muelle interno',
                        ],
                    ],
                ])
                ->assertRedirect(route('merchandise-requests.show', $request))
                ->assertSessionHasNoErrors();

            $this->assertDatabaseHas('merchandise_request_lines', [
                'merchandise_request_id' => $request->id,
                'item_id' => $item->id,
                'requested_pallets' => 3,
                'requested_units' => 75,
                'destination_location' => 'Muelle interno',
            ]);

            $this->assertDatabaseHas('audit_logs', [
                'client_id' => $client->id,
                'user_id' => $internal->id,
                'event' => 'merchandise_request_line_added',
                'auditable_id' => $request->id,
            ]);
        }
    }

    public function test_internal_user_sees_pending_order_edit_action_without_dispatch(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $internal = $this->makeUserWithRole(Role::SUPERADMIN);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $request->id,
            'item_id' => Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 10])->id,
            'line_type' => 'pallet',
            'requested_pallets' => 1,
            'requested_units' => 10,
            'units_per_pallet' => 10,
        ]);

        $this->actingAs($internal)
            ->get(route('dispatches.requests.show', $request))
            ->assertOk()
            ->assertSee('Modificar pedido')
            ->assertSee('Empezar carga')
            ->assertSee('Sin salida generada');
    }

    public function test_superadmin_sees_delete_action_for_pending_order_without_dispatch(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $internal = $this->makeUserWithRole(Role::SUPERADMIN);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        MerchandiseRequestLine::factory()->create(['merchandise_request_id' => $request->id]);

        $this->actingAs($internal)
            ->get(route('dispatches.requests.show', $request))
            ->assertOk()
            ->assertSee('Modificar pedido')
            ->assertSee('>Eliminar<', false);
    }

    public function test_internal_user_cancels_pending_order_without_stock_or_dispatch(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $internal = $this->makeUserWithRole(Role::SUPERADMIN);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        MerchandiseRequestLine::factory()->create(['merchandise_request_id' => $request->id]);

        $this->actingAs($internal)
            ->patch(route('dispatches.requests.cancel', $request))
            ->assertRedirect(route('dispatches.requests.index'))
            ->assertSessionHas('status', 'Pedido anulado correctamente.');

        $this->assertDatabaseHas('merchandise_requests', [
            'id' => $request->id,
            'status' => MerchandiseRequest::STATUS_CANCELLED,
        ]);
        $this->assertDatabaseHas('merchandise_request_lines', ['merchandise_request_id' => $request->id]);
        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'merchandise_request_cancelled',
            'auditable_id' => $request->id,
        ]);
    }

    public function test_cliente_can_cancel_own_pending_order_before_loading(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        MerchandiseRequestLine::factory()->create(['merchandise_request_id' => $request->id]);

        $this->actingAs($cliente)
            ->get(route('merchandise-requests.show', $request))
            ->assertOk()
            ->assertSee('CANCELAR PEDIDO')
            ->assertSee('¿Seguro que quieres cancelar este pedido? Esta acción no se puede deshacer.')
            ->assertSee(route('merchandise-requests.cancel', $request), false);

        $this->actingAs($cliente)
            ->patch(route('merchandise-requests.cancel', $request))
            ->assertRedirect(route('merchandise-requests.show', $request))
            ->assertSessionHas('status', 'Pedido cancelado correctamente.');

        $this->assertDatabaseHas('merchandise_requests', [
            'id' => $request->id,
            'status' => MerchandiseRequest::STATUS_CANCELLED,
        ]);
        $this->assertNotNull($request->fresh()->cancelled_at);
        $this->assertDatabaseHas('merchandise_request_lines', ['merchandise_request_id' => $request->id]);
        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseHas('audit_logs', [
            'client_id' => $client->id,
            'user_id' => $cliente->id,
            'event' => 'merchandise_request_cancelled',
            'auditable_id' => $request->id,
        ]);

        $this->actingAs($cliente)
            ->get(route('merchandise-requests.show', $request))
            ->assertOk()
            ->assertSee('Cancelado')
            ->assertDontSee('CANCELAR PEDIDO');

        $this->actingAs($cliente)
            ->from(route('merchandise-requests.show', $request))
            ->patch(route('merchandise-requests.cancel', $request))
            ->assertRedirect(route('merchandise-requests.show', $request))
            ->assertSessionHasErrors(['request' => 'Este pedido ya no se puede cancelar en su estado actual.']);
    }

    public function test_cliente_can_cancel_own_open_dispatch_without_real_loading(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 20]);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $line = MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
            'requested_pallets' => 1,
            'requested_units' => 20,
            'units_per_pallet' => 20,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $request->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $dispatch->lines()->create([
            'item_id' => $item->id,
            'source_request_line_id' => $line->id,
            'line_type' => 'pallet',
            'pallets' => 1,
            'requested_pallets' => 1,
            'requested_units' => 20,
            'sku' => $item->sku,
            'description' => $item->description,
            'units_per_pallet' => 20,
        ]);

        $this->actingAs($cliente)
            ->patch(route('merchandise-requests.cancel', $request))
            ->assertRedirect(route('merchandise-requests.show', $request));

        $this->assertDatabaseHas('merchandise_requests', ['id' => $request->id, 'status' => MerchandiseRequest::STATUS_CANCELLED]);
        $this->assertDatabaseHas('goods_dispatches', ['id' => $dispatch->id, 'status' => GoodsDispatch::STATUS_CANCELLED]);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_cliente_cannot_cancel_other_clients_order(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $otherClient = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $otherRequest = MerchandiseRequest::factory()->create([
            'client_id' => $otherClient->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);

        $this->actingAs($cliente)
            ->patch(route('merchandise-requests.cancel', $otherRequest))
            ->assertForbidden();

        $this->assertDatabaseHas('merchandise_requests', [
            'id' => $otherRequest->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
    }

    public function test_cliente_cancellation_endpoint_rejects_real_loading_stock_and_closed_orders(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $loadedRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $loadedLine = MerchandiseRequestLine::factory()->create(['merchandise_request_id' => $loadedRequest->id]);
        $loadedDispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $loadedRequest->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $loadedDispatch->lines()->create([
            'item_id' => $loadedLine->item_id,
            'source_request_line_id' => $loadedLine->id,
            'line_type' => 'pallet',
            'pallets' => 1,
            'requested_pallets' => 1,
            'requested_units' => 10,
            'loaded_pallets' => 1,
            'sku' => $loadedLine->item->sku,
            'description' => $loadedLine->item->description,
            'units_per_pallet' => 10,
        ]);
        $stockAppliedRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $stockAppliedRequest->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
            'stock_applied_at' => now(),
        ]);
        $sentRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_SENT,
        ]);
        $completedRequest = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_COMPLETED,
        ]);

        $this->actingAs($cliente)
            ->get(route('merchandise-requests.show', $loadedRequest))
            ->assertOk()
            ->assertDontSee('CANCELAR PEDIDO');

        $this->actingAs($cliente)
            ->get(route('merchandise-requests.show', $stockAppliedRequest))
            ->assertOk()
            ->assertDontSee('CANCELAR PEDIDO');

        $this->actingAs($cliente)
            ->from(route('merchandise-requests.show', $loadedRequest))
            ->patch(route('merchandise-requests.cancel', $loadedRequest))
            ->assertRedirect(route('merchandise-requests.show', $loadedRequest))
            ->assertSessionHasErrors(['request' => 'No se puede cancelar este pedido porque ya tiene carga registrada.']);

        $this->actingAs($cliente)
            ->from(route('merchandise-requests.show', $stockAppliedRequest))
            ->patch(route('merchandise-requests.cancel', $stockAppliedRequest))
            ->assertRedirect(route('merchandise-requests.show', $stockAppliedRequest))
            ->assertSessionHasErrors(['request' => 'No se puede cancelar este pedido porque ya tiene movimientos de stock.']);

        $this->actingAs($cliente)
            ->get(route('merchandise-requests.show', $sentRequest))
            ->assertOk()
            ->assertDontSee('CANCELAR PEDIDO');

        $this->actingAs($cliente)
            ->from(route('merchandise-requests.show', $sentRequest))
            ->patch(route('merchandise-requests.cancel', $sentRequest))
            ->assertRedirect(route('merchandise-requests.show', $sentRequest))
            ->assertSessionHasErrors(['request' => 'No se puede cancelar este pedido porque ya está enviado o cerrado.']);

        $this->actingAs($cliente)
            ->patch(route('merchandise-requests.cancel', $completedRequest))
            ->assertRedirect(route('merchandise-requests.show', $completedRequest))
            ->assertSessionHasErrors(['request' => 'No se puede cancelar este pedido porque ya está enviado o cerrado.']);

        $this->assertDatabaseHas('merchandise_requests', ['id' => $loadedRequest->id, 'status' => MerchandiseRequest::STATUS_PREPARING]);
        $this->assertDatabaseHas('merchandise_requests', ['id' => $stockAppliedRequest->id, 'status' => MerchandiseRequest::STATUS_PREPARING]);
        $this->assertDatabaseHas('merchandise_requests', ['id' => $sentRequest->id, 'status' => MerchandiseRequest::STATUS_SENT]);
        $this->assertDatabaseHas('merchandise_requests', ['id' => $completedRequest->id, 'status' => MerchandiseRequest::STATUS_COMPLETED]);
    }

    public function test_internal_user_cancels_open_dispatch_without_real_load_with_request(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $internal = $this->makeUserWithRole(Role::ADMINISTRACION);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 20]);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $line = MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
            'requested_pallets' => 1,
            'requested_units' => 20,
            'units_per_pallet' => 20,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $request->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $dispatch->lines()->create([
            'item_id' => $item->id,
            'source_request_line_id' => $line->id,
            'line_type' => 'pallet',
            'pallets' => 1,
            'requested_pallets' => 1,
            'requested_units' => 20,
            'sku' => $item->sku,
            'description' => $item->description,
            'units_per_pallet' => 20,
        ]);

        $this->actingAs($internal)
            ->patch(route('dispatches.requests.cancel', $request))
            ->assertRedirect(route('dispatches.requests.index'));

        $this->assertDatabaseHas('merchandise_requests', ['id' => $request->id, 'status' => MerchandiseRequest::STATUS_CANCELLED]);
        $this->assertDatabaseHas('goods_dispatches', ['id' => $dispatch->id, 'status' => GoodsDispatch::STATUS_CANCELLED]);
        $this->assertDatabaseHas('goods_dispatch_lines', ['goods_dispatch_id' => $dispatch->id, 'source_request_line_id' => $line->id]);
    }

    public function test_cancelling_order_with_real_load_is_rejected(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $internal = $this->makeUserWithRole(Role::SUPERADMIN);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $line = MerchandiseRequestLine::factory()->create(['merchandise_request_id' => $request->id]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $request->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $dispatch->lines()->create([
            'item_id' => $line->item_id,
            'source_request_line_id' => $line->id,
            'line_type' => 'pallet',
            'pallets' => 1,
            'requested_pallets' => 1,
            'requested_units' => 10,
            'loaded_pallets' => 1,
            'sku' => $line->item->sku,
            'description' => $line->item->description,
            'units_per_pallet' => 10,
        ]);

        $this->actingAs($internal)
            ->from(route('dispatches.requests.show', $request))
            ->patch(route('dispatches.requests.cancel', $request))
            ->assertRedirect(route('dispatches.requests.show', $request))
            ->assertSessionHasErrors(['request' => 'No se puede cancelar este pedido porque ya tiene carga registrada.']);

        $this->assertDatabaseHas('merchandise_requests', ['id' => $request->id, 'status' => MerchandiseRequest::STATUS_PREPARING]);
        $this->assertDatabaseHas('goods_dispatches', ['id' => $dispatch->id, 'status' => GoodsDispatch::STATUS_PREPARING]);
    }

    public function test_cancelling_sent_order_is_rejected_and_client_cannot_force_endpoint(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $internal = $this->makeUserWithRole(Role::SUPERADMIN);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'status' => MerchandiseRequest::STATUS_SENT,
        ]);

        $this->actingAs($internal)
            ->from(route('dispatches.requests.show', $request))
            ->patch(route('dispatches.requests.cancel', $request))
            ->assertRedirect(route('dispatches.requests.show', $request))
            ->assertSessionHasErrors(['request' => 'No se puede cancelar este pedido porque ya está enviado o cerrado.']);

        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->patch(route('dispatches.requests.cancel', $request))
            ->assertForbidden();
    }

    public function test_internal_user_can_update_and_remove_pending_order_lines_without_stock_or_dispatch(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $internal = $this->makeUserWithRole(Role::SUPERADMIN);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 10]);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        $first = MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'requested_pallets' => 2,
            'requested_units' => 20,
            'units_per_pallet' => 10,
        ]);
        $second = MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'requested_pallets' => 1,
            'requested_units' => 10,
            'units_per_pallet' => 10,
        ]);

        $this->actingAs($internal)
            ->patch(route('merchandise-requests.lines.update', $request), [
                'lines' => [
                    $first->id => ['line_id' => $first->id, 'quantity' => 4],
                    $second->id => ['line_id' => $second->id, 'remove' => 1],
                ],
            ])
            ->assertRedirect(route('merchandise-requests.show', $request));

        $this->assertDatabaseHas('merchandise_request_lines', [
            'id' => $first->id,
            'requested_pallets' => 4,
            'requested_units' => 40,
        ]);
        $this->assertDatabaseMissing('merchandise_request_lines', ['id' => $second->id]);
        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'merchandise_request_lines_updated',
            'auditable_id' => $request->id,
        ]);
    }

    public function test_pending_order_line_update_rejects_loaded_dispatch_line(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $internal = $this->makeUserWithRole(Role::SUPERADMIN);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 10]);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $line = MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'requested_pallets' => 2,
            'requested_units' => 20,
            'units_per_pallet' => 10,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $request->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $dispatchLine = $dispatch->lines()->create([
            'item_id' => $item->id,
            'source_request_line_id' => $line->id,
            'line_type' => 'pallet',
            'pallets' => 2,
            'requested_pallets' => 2,
            'requested_units' => 20,
            'loaded_pallets' => 1,
            'sku' => $item->sku,
            'description' => $item->description,
            'units_per_pallet' => 10,
        ]);

        $this->actingAs($internal)
            ->patch(route('merchandise-requests.lines.update', $request), [
                'lines' => [$line->id => ['line_id' => $line->id, 'remove' => 1]],
            ])
            ->assertRedirect(route('merchandise-requests.show', $request))
            ->assertSessionHasErrors('lines.'.$line->id.'.quantity');

        $this->assertDatabaseHas('merchandise_request_lines', ['id' => $line->id, 'requested_pallets' => 2]);
        $this->assertDatabaseHas('goods_dispatch_lines', ['id' => $dispatchLine->id, 'loaded_pallets' => 1]);
    }

    public function test_cliente_cannot_add_line_to_existing_request(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $item = Item::factory()->create(['client_id' => $client->id]);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);

        $this->actingAs($cliente)
            ->post(route('merchandise-requests.lines.store', $request), [
                'lines' => [
                    'line_1' => [
                        'item_id' => $item->id,
                        'line_type' => 'pallet',
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('merchandise_request_lines', 0);
    }

    public function test_cannot_add_line_to_sent_completed_or_cancelled_request(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $internal = $this->makeUserWithRole(Role::ALMACEN);

        foreach ([MerchandiseRequest::STATUS_SENT, MerchandiseRequest::STATUS_COMPLETED, MerchandiseRequest::STATUS_CANCELLED] as $status) {
            $item = Item::factory()->create(['client_id' => $client->id]);
            $request = MerchandiseRequest::factory()->create([
                'client_id' => $client->id,
                'requested_by' => $internal->id,
                'status' => $status,
            ]);

            $this->actingAs($internal)
                ->from(route('merchandise-requests.show', $request))
                ->post(route('merchandise-requests.lines.store', $request), [
                    'lines' => [
                        'line_1' => [
                            'item_id' => $item->id,
                            'line_type' => 'pallet',
                            'quantity' => 1,
                        ],
                    ],
                ])
                ->assertRedirect(route('merchandise-requests.show', $request))
                ->assertSessionHasErrors('lines');

            $this->assertDatabaseMissing('merchandise_request_lines', [
                'merchandise_request_id' => $request->id,
                'item_id' => $item->id,
            ]);
        }
    }

    public function test_added_line_appears_on_request_detail_and_does_not_discount_stock(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $requester = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'PHONE-ADD-001',
            'description' => 'Referencia añadida por telefono',
            'units_per_pallet' => 50,
        ]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'units_per_pallet' => 50,
            'quantity_units' => 500,
            'full_pallets' => 10,
            'warehouse_pallets' => 10,
            'peak_1' => 0,
        ]);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $requester->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);

        $this->actingAs($almacen)
            ->post(route('merchandise-requests.lines.store', $request), [
                'lines' => [
                    'line_1' => [
                        'item_id' => $item->id,
                        'line_type' => 'pallet',
                        'stock_pallet_id' => $stock->id,
                        'quantity' => 2,
                    ],
                ],
            ])
            ->assertRedirect(route('merchandise-requests.show', $request));

        $this->actingAs($almacen)
            ->get(route('merchandise-requests.show', $request))
            ->assertOk()
            ->assertSee('PHONE-ADD-001')
            ->assertSee('Referencia añadida por telefono')
            ->assertSee('Añadir línea al pedido')
            ->assertSee('No descuenta stock hasta la confirmación de carga');

        $stock->refresh();
        $this->assertSame(500, (int) $stock->quantity_units);
        $this->assertSame(10, (int) $stock->full_pallets);
        $this->assertNull(GoodsDispatch::query()->first());
    }

    public function test_added_line_is_available_in_existing_preparation_dispatch(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $requester = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'PREP-ADD-001',
            'description' => 'Linea añadida durante carga',
            'units_per_pallet' => 40,
        ]);
        $this->createAvailableStock($item, 4);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $requester->id,
            'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'merchandise_request_id' => $request->id,
            'type' => GoodsDispatch::TYPE_REQUEST,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);

        $this->actingAs($almacen)
            ->post(route('merchandise-requests.lines.store', $request), [
                'lines' => [
                    'line_1' => [
                        'item_id' => $item->id,
                        'line_type' => 'pallet',
                        'quantity' => 4,
                    ],
                ],
            ])
            ->assertRedirect(route('merchandise-requests.show', $request));

        $requestLine = MerchandiseRequestLine::query()
            ->where('merchandise_request_id', $request->id)
            ->where('item_id', $item->id)
            ->firstOrFail();

        $this->assertDatabaseHas('goods_dispatch_lines', [
            'goods_dispatch_id' => $dispatch->id,
            'item_id' => $item->id,
            'source_request_line_id' => $requestLine->id,
            'requested_pallets' => 4,
            'requested_units' => 160,
            'loaded_pallets' => null,
            'confirmed_at' => null,
        ]);

        $this->actingAs($almacen)
            ->get(route('dispatches.requests.show', $request))
            ->assertOk()
            ->assertSee('PREP-ADD-001')
            ->assertSee('Linea añadida durante carga')
            ->assertSee('name="lines[line_'.GoodsDispatch::query()->find($dispatch->id)->lines()->where('item_id', $item->id)->firstOrFail()->id.'][line_id]"', false);
    }

    public function test_add_line_validation_fails_with_invalid_quantity(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $item = Item::factory()->create(['client_id' => $client->id]);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $almacen->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);

        $this->actingAs($almacen)
            ->from(route('merchandise-requests.show', $request))
            ->post(route('merchandise-requests.lines.store', $request), [
                'lines' => [
                    'line_1' => [
                        'item_id' => $item->id,
                        'line_type' => 'pallet',
                        'quantity' => 0,
                    ],
                ],
            ])
            ->assertRedirect(route('merchandise-requests.show', $request))
            ->assertSessionHasErrors('lines');

        $this->assertDatabaseCount('merchandise_request_lines', 0);
    }

    public function test_add_line_validation_fails_with_item_from_another_client(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $otherClient = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $foreignItem = Item::factory()->create(['client_id' => $otherClient->id]);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $almacen->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);

        $this->actingAs($almacen)
            ->from(route('merchandise-requests.show', $request))
            ->post(route('merchandise-requests.lines.store', $request), [
                'lines' => [
                    'line_1' => [
                        'item_id' => $foreignItem->id,
                        'line_type' => 'pallet',
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertRedirect(route('merchandise-requests.show', $request))
            ->assertSessionHasErrors('lines.line_1.item_id');

        $this->assertDatabaseCount('merchandise_request_lines', 0);
    }

    public function test_request_detail_shows_pallet_and_peak_type_badges(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $requester = $this->makeUserWithRole(Role::CLIENTE, $client);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 40]);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $requester->id,
        ]);
        MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
            'line_type' => 'pallet',
            'requested_pallets' => 2,
            'requested_peaks' => 0,
            'requested_units' => 80,
            'units_per_pallet' => 40,
        ]);
        MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
            'line_type' => 'peak',
            'requested_pallets' => 0,
            'requested_peaks' => 1,
            'requested_units' => 15,
            'units_per_pallet' => 40,
            'units_per_peak' => 15,
        ]);

        $this->actingAs($requester)
            ->get(route('merchandise-requests.show', $request))
            ->assertOk()
            ->assertSee('Pallet completo')
            ->assertSee('Pico');
    }

    public function test_create_and_show_pages_do_not_render_mojibake(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 40]);
        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $cliente->id,
        ]);
        MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
        ]);

        foreach ([
            route('merchandise-requests.create'),
            route('merchandise-requests.show', $request),
            route('merchandise-requests.index'),
        ] as $url) {
            $html = $this->actingAs($cliente)->get($url)->assertOk()->getContent();

            $this->assertStringNotContainsString('Ã', $html, "Mojibake found at {$url}");
            $this->assertStringNotContainsString('â€', $html, "Mojibake found at {$url}");
        }
    }

    public function test_edelvives_search_and_create_require_exact_available_stock(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $withoutStock = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => '140x120 90',
            'units_per_pallet' => 100,
        ]);
        $withStock = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => '120x140 90',
            'units_per_pallet' => 100,
        ]);
        $stock = $this->createAvailableStock($withStock, 2);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->getJson(route('merchandise-requests.items.search', ['search' => '140x120 90']))
            ->assertOk()
            ->assertJsonPath('data', []);

        $this->actingAs($cliente)
            ->getJson(route('merchandise-requests.items.search', ['search' => '120x140 90']))
            ->assertOk()
            ->assertJsonFragment(['sku' => $withStock->sku, 'item_id' => $withStock->id]);

        $this->actingAs($cliente)
            ->from(route('merchandise-requests.create'))
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'lines' => [
                    'line_1' => [
                        'item_id' => $withoutStock->id,
                        'line_type' => 'pallet',
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertRedirect(route('merchandise-requests.create'))
            ->assertSessionHasErrors('lines.line_1.stock_pallet_id');

        $this->assertDatabaseCount('merchandise_requests', 0);
        $this->assertSame(2, (int) $stock->fresh()->full_pallets);
    }

    public function test_available_stock_without_location_is_valid_for_exact_item(): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => '120x140 90',
            'units_per_pallet' => 100,
        ]);
        $stock = $this->createAvailableStock($item, 2);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'lines' => [
                    'line_1' => [
                        'item_id' => $item->id,
                        'line_type' => 'pallet',
                        'stock_pallet_id' => $stock->id,
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertRedirect();

        $request = MerchandiseRequest::query()->firstOrFail();
        $this->assertDatabaseHas('merchandise_request_lines', [
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'requested_pallets' => 1,
        ]);
        $this->assertNull($stock->fresh()->location_id);
        $this->assertSame(2, (int) $stock->fresh()->full_pallets);
    }

    public function test_order_rejects_quantity_greater_than_exact_stock(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $item = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 100]);
        $stock = $this->createAvailableStock($item, 1);
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->from(route('merchandise-requests.create'))
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'lines' => [
                    'line_1' => [
                        'item_id' => $item->id,
                        'line_type' => 'pallet',
                        'stock_pallet_id' => $stock->id,
                        'quantity' => 2,
                    ],
                ],
            ])
            ->assertRedirect(route('merchandise-requests.create'))
            ->assertSessionHasErrors('lines.line_1.quantity');

        $this->assertDatabaseCount('merchandise_requests', 0);
    }

    public function test_draft_modification_and_pending_add_line_reject_unavailable_exact_item(): void
    {
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $available = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 100]);
        $this->createAvailableStock($available, 2);
        $unavailable = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 100]);
        $requester = $this->makeUserWithRole(Role::CLIENTE, $client);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $this->actingAs($requester)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'submit_action' => 'draft',
                'lines' => [[
                    'item_id' => $available->id,
                    'line_type' => 'pallet',
                    'quantity' => 1,
                ]],
            ])
            ->assertRedirect();

        $draft = MerchandiseRequest::query()->firstOrFail();

        $this->actingAs($requester)
            ->from(route('merchandise-requests.draft.edit', $draft))
            ->patch(route('merchandise-requests.draft.update', $draft), [
                'service_level' => 'standard_24h',
                'submit_action' => 'draft',
                'lines' => [[
                    'item_id' => $unavailable->id,
                    'line_type' => 'pallet',
                    'quantity' => 1,
                ]],
            ])
            ->assertRedirect(route('merchandise-requests.draft.edit', $draft))
            ->assertSessionHasErrors('lines.0.stock_pallet_id');

        $request = MerchandiseRequest::factory()->create([
            'client_id' => $client->id,
            'requested_by' => $requester->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
        ]);

        $this->actingAs($almacen)
            ->from(route('merchandise-requests.show', $request))
            ->post(route('merchandise-requests.lines.store', $request), [
                'lines' => [[
                    'item_id' => $unavailable->id,
                    'line_type' => 'pallet',
                    'quantity' => 1,
                ]],
            ])
            ->assertRedirect(route('merchandise-requests.show', $request))
            ->assertSessionHasErrors('lines.0.stock_pallet_id');
    }

    private function seedBaseData(): void
    {
        $this->seed([
            RoleSeeder::class,
            ClientSeeder::class,
        ]);
    }

    private function makeUserWithRole(string $roleSlug, ?Client $client = null): User
    {
        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();

        return User::factory()->create([
            'role_id' => $role->id,
            'client_id' => $client?->id,
        ]);
    }

    private function createAvailableStock(Item $item, int $fullPallets = 20): StockPallet
    {
        $stock = StockPallet::factory()->create([
            'client_id' => $item->client_id,
            'item_id' => $item->id,
            'units_per_pallet' => $item->units_per_pallet,
            'quantity_units' => $fullPallets * $item->units_per_pallet,
            'lot' => null,
            'status' => StockPallet::STATUS_AVAILABLE,
            'stock_category' => StockPallet::CATEGORY_IN_USE,
            'peak_1' => 0,
            'peak_2' => 0,
            'peak_3' => 0,
            'peak_4' => 0,
            'peak_5' => 0,
            'peak_6' => 0,
            'peak_7' => 0,
            'peak_8' => 0,
            'peak_9' => 0,
            'peak_10' => 0,
            'active' => true,
            'location_id' => null,
            'location_text' => null,
        ]);

        return $stock;
    }

    private function assertInternalRoleCanCreateRequestForClient(string $roleSlug): void
    {
        Bus::fake();
        $this->seedBaseData();

        $client = Client::query()->where('code', 'EDELVIVES')->firstOrFail();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => strtoupper($roleSlug).'-ORDER-001',
            'units_per_pallet' => 125,
        ]);
        $this->createAvailableStock($item, 3);
        $internalUser = $this->makeUserWithRole($roleSlug);

        $this->actingAs($internalUser)
            ->get(route('merchandise-requests.create', ['client_id' => $client->id]))
            ->assertOk()
            ->assertSee('Cliente del pedido')
            ->assertSee($client->name);

        $this->actingAs($internalUser)
            ->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h',
                'client_id' => $client->id,
                'lines' => [
                    'line_1' => [
                        'item_id' => $item->id,
                        'line_type' => 'pallet',
                        'quantity' => 3,
                    ],
                ],
            ])
            ->assertRedirect();

        $request = MerchandiseRequest::query()->firstOrFail();

        $this->assertSame($client->id, $request->client_id);
        $this->assertSame($internalUser->id, $request->requested_by);
        $this->assertSame(3, $request->requestedPalletsCount());
        $this->assertDatabaseHas('merchandise_request_lines', [
            'merchandise_request_id' => $request->id,
            'item_id' => $item->id,
            'requested_pallets' => 3,
            'requested_units' => 375,
        ]);
    }
}
