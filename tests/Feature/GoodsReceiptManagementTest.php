<?php

namespace Tests\Feature;

use App\Jobs\ProcessGoodsDispatchStatusChangedJob;
use App\Jobs\ProcessGoodsReceiptDocumentNotificationsJob;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\ClientGoodsReceiptDocumentAvailableNotification;
use App\Services\GoodsReceipts\GoodsReceiptAiExtractionResult;
use App\Services\GoodsReceipts\GoodsReceiptAiExtractorInterface;
use App\Services\GoodsReceipts\GoodsReceiptDocumentNotificationService;
use App\Services\GoodsReceipts\GoodsReceiptItemResolver;
use App\Services\Stock\StockReservations;
use App\Support\Stock\StockOverviewBuilder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class GoodsReceiptManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_ordinary_receipt_defaults_to_agency_and_confirms_without_carrier_details(): void
    {
        $this->seed(RoleSeeder::class);
        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)->post(route('goods-receipts.store'), [
            'submission_token' => (string) Str::uuid(),
            'client_id' => $client->id,
            'supplier_id' => $supplier->id,
            'lines' => [[
                'sku' => 'OM018-AGENCY', 'description' => 'Recepción ordinaria',
                'lot' => 'OM018', 'quantity_units' => 15000, 'units_per_pallet' => 1000,
                'location_id' => $location->id,
            ]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $receipt = GoodsReceipt::query()->sole();
        $this->assertSame('agency', $receipt->transport_mode);
        $this->assertFalse($receipt->camion_propio);
        $this->assertNull($receipt->transport_data['tractor_plate'] ?? null);
        $this->assertDatabaseCount('inventory_movements', 0);

        $this->patch(route('goods-receipts.confirm', $receipt))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(GoodsReceipt::STATUS_CONFIRMED, $receipt->refresh()->status);
        $batch = StockPallet::query()->sole();
        $this->assertSame(15000, (int) $batch->quantity_units);
        $this->assertSame(15, (int) $batch->full_pallets);
        $this->assertDatabaseCount('inventory_movements', 1);

        Bus::fake();
        config(['deca.dispatch.enabled' => false]);
        $order = MerchandiseRequest::factory()->create([
            'client_id' => $client->id, 'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        $requestLine = $order->lines()->create([
            'item_id' => $batch->item_id, 'lot' => $batch->lot, 'units_per_pallet' => 1000,
            'requested_pallets' => 3, 'requested_units' => 3000,
        ]);
        $client->forceFill(['stock_reservations_enabled_at' => now()])->save();
        $reservation = app(StockReservations::class)->revise(
            $order, $requestLine->id, $batch->id, 3000, (string) Str::uuid(), $user,
        );
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id, 'merchandise_request_id' => $order->id,
            'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id, 'source_request_line_id' => $requestLine->id,
            'item_id' => $batch->item_id, 'stock_pallet_id' => $batch->id, 'lot' => $batch->lot,
            'units_per_pallet' => 1000, 'requested_pallets' => 3, 'requested_units' => 3000,
            'loaded_pallets' => 3, 'confirmed_at' => now(), 'confirmed_by' => $user->id,
        ]);
        $this->assertSame(15000, (int) $batch->refresh()->quantity_units);

        $this->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertRedirect();
        $this->assertSame(12000, (int) $batch->refresh()->quantity_units);
        $this->assertSame(12, (int) $batch->full_pallets);
        $this->assertSame(0, (int) $reservation->refresh()->remaining_units);
        $this->assertEquals([15000, -3000], InventoryMovement::orderBy('id')->pluck('units_delta')->all());
        Bus::assertDispatchedTimes(ProcessGoodsDispatchStatusChangedJob::class, 1);
    }

    public function test_confirmation_notifies_once_without_a_document_unless_opted_out(): void
    {
        $this->seed(RoleSeeder::class);
        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();
        $recipient = $this->makeUserWithRole(Role::CLIENTE);
        $recipient->forceFill(['client_id' => $client->id])->save();
        Bus::fake();
        Notification::fake();

        foreach ([true, false] as $enabled) {
            $this->actingAs($user)->post(route('goods-receipts.store'), [
                'submission_token' => (string) Str::uuid(), 'client_id' => $client->id, 'supplier_id' => $supplier->id,
                'notify_on_confirmation' => $enabled ? '1' : '0',
                'lines' => [[
                    'sku' => $enabled ? 'OM018-AVISO' : 'OM018-SIN-AVISO',
                    'description' => 'Recepción ordinaria', 'lot' => 'OM018',
                    'quantity_units' => 1000, 'units_per_pallet' => 1000, 'location_id' => $location->id,
                ]],
            ])->assertRedirect()->assertSessionHasNoErrors();

            $receipt = GoodsReceipt::latest('id')->firstOrFail();
            Bus::assertNotDispatched(
                ProcessGoodsReceiptDocumentNotificationsJob::class,
                fn ($job) => $job->goodsReceiptId === $receipt->id,
            );
            $this->patch(route('goods-receipts.confirm', $receipt))->assertRedirect()->assertSessionHasNoErrors();
            $this->patch(route('goods-receipts.confirm', $receipt))->assertRedirect()->assertSessionHasErrors('goods_receipt');

            $job = new ProcessGoodsReceiptDocumentNotificationsJob($receipt->id);
            $service = app(GoodsReceiptDocumentNotificationService::class);
            $job->handle($service);
            $job->handle($service);
        }

        Bus::assertDispatchedTimes(ProcessGoodsReceiptDocumentNotificationsJob::class, 1);
        Notification::assertSentToTimes($recipient, ClientGoodsReceiptDocumentAvailableNotification::class, 2);
        Notification::assertSentTo(
            $recipient, ClientGoodsReceiptDocumentAvailableNotification::class,
            function ($notification, $channels) use ($recipient): bool {
                $mail = $notification->toMail($recipient);

                return $channels === ['mail'] && str_contains($mail->subject, 'Entrada confirmada')
                    && $mail->rawAttachments === [] && $mail->actionUrl === route('dashboard');
            }
        );
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_superadmin_administracion_and_almacen_can_view_goods_receipts_index(): void
    {
        $this->seed(RoleSeeder::class);

        foreach ([Role::SUPERADMIN, Role::ADMINISTRACION, Role::ALMACEN] as $roleSlug) {
            $user = $this->makeUserWithRole($roleSlug);

            $this->actingAs($user)
                ->get(route('goods-receipts.index'))
                ->assertOk()
                ->assertSee('Entradas de mercancía');
        }
    }

    public function test_cliente_cannot_view_goods_receipts_index(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::CLIENTE);

        $this->actingAs($user)
            ->get(route('goods-receipts.index'))
            ->assertForbidden();
    }

    public function test_created_goods_receipt_appears_in_index_with_default_filters(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ADMINISTRACION);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-HIST-001',
                'external_document_number' => 'DOC-HIST-001',
                'received_at' => '2026-06-29',
                'camion_propio' => '1',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-HIST-001',
                        'description' => 'Historico visible',
                        'lot' => 'LOT-HIST',
                        'quantity_units' => 1000,
                        'units_per_pallet' => 1000,
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $this->assertTrue(GoodsReceipt::query()->firstOrFail()->camion_propio);

        $this->actingAs($user)
            ->get(route('goods-receipts.index'))
            ->assertOk()
            ->assertSee('ALB-HIST-001')
            ->assertSee('DOC-HIST-001')
            ->assertSee($supplier->name);
    }

    public function test_goods_receipts_index_supports_pagination_and_filters(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$clientA, $supplierA] = $this->makeReceiptContext();
        [$clientB, $supplierB] = $this->makeReceiptContext();

        foreach (range(1, 28) as $index) {
            GoodsReceipt::factory()->create([
                'client_id' => $index <= 14 ? $clientA->id : $clientB->id,
                'supplier_id' => $index <= 14 ? $supplierA->id : $supplierB->id,
                'receipt_number' => sprintf('ALB-PAG-%03d', $index),
                'external_document_number' => sprintf('DOC-PAG-%03d', $index),
                'status' => $index <= 14 ? GoodsReceipt::STATUS_DRAFT : GoodsReceipt::STATUS_CONFIRMED,
                'received_at' => $index <= 14 ? '2026-06-28' : '2026-06-29',
                'created_by' => $user->id,
            ]);
        }

        $this->actingAs($user)
            ->get(route('goods-receipts.index'))
            ->assertOk()
            ->assertSee('ALB-PAG-028')
            ->assertSee('ALB-PAG-004')
            ->assertDontSee('ALB-PAG-001');

        $this->actingAs($user)
            ->get(route('goods-receipts.index', ['client_id' => $clientA->id]))
            ->assertOk()
            ->assertSee('ALB-PAG-014')
            ->assertDontSee('ALB-PAG-028');

        $this->actingAs($user)
            ->get(route('goods-receipts.index', ['status' => GoodsReceipt::STATUS_CONFIRMED]))
            ->assertOk()
            ->assertSee('ALB-PAG-028')
            ->assertDontSee('ALB-PAG-014');

        $this->actingAs($user)
            ->get(route('goods-receipts.index', ['search' => 'DOC-PAG-003']))
            ->assertOk()
            ->assertSee('DOC-PAG-003')
            ->assertDontSee('DOC-PAG-028');

        $this->actingAs($user)
            ->get(route('goods-receipts.index', [
                'date_from' => '2026-06-29',
                'date_to' => '2026-06-29',
            ]))
            ->assertOk()
            ->assertSee('ALB-PAG-028')
            ->assertDontSee('ALB-PAG-014');
    }

    public function test_goods_receipt_detail_renders_refined_structure(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$receipt] = $this->createConfirmedReceipt($user, 'SKU-DETAIL-001');

        $this->actingAs($user)
            ->get(route('goods-receipts.show', $receipt))
            ->assertOk()
            ->assertSee('goods-receipt-toolbar', false)
            ->assertSee('goods-receipt-workbench--readonly', false)
            ->assertSee('Datos de entrada')
            ->assertSee('Lineas registradas')
            ->assertDontSee('Documento e IA futura');
    }

    public function test_goods_receipt_create_opens_documentation_without_goods_or_transport_fields(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);

        $this->actingAs($user)
            ->get(route('goods-receipts.create'))
            ->assertOk()
            ->assertSeeInOrder(['Cliente', 'Proveedor', 'Fecha de recepción', 'Número de albarán', 'Fecha del albarán', 'Crear borrador y continuar'])
            ->assertDontSee('data-receipt-lines', false)
            ->assertDontSee('name="transport_mode"', false)
            ->assertDontSee('Interpretar con IA');
    }

    public function test_goods_receipt_creation_replay_is_idempotent_for_header_lines_document_and_audit(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();
        $form = $this->actingAs($user)
            ->get(route('goods-receipts.create'))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/name="submission_token" value="[0-9a-f-]{36}"/',
            $form,
        );

        $submissionToken = (string) Str::uuid();
        $payload = [
            'submission_token' => $submissionToken,
            'client_id' => $client->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'ALB-IDEMPOTENTE-001',
            'received_at' => '2026-12-01',
            'document' => UploadedFile::fake()->create('primer-albaran.pdf', 12, 'application/pdf'),
            'lines' => [[
                'item_id' => '',
                'sku' => 'SKU-IDEMPOTENTE-001',
                'description' => 'Articulo idempotente',
                'lot' => 'LOTE-IDEMPOTENTE',
                'quantity_units' => 300,
                'units_per_pallet' => 100,
                'pallet_count' => 3,
                'location_id' => $location->id,
            ]],
        ];

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), $payload)
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->sole();
        $storedDocumentPath = $receipt->document_path;

        $replayPayload = $payload;
        $replayPayload['receipt_number'] = 'ALB-NO-DEBE-SUSTITUIR';
        $replayPayload['document'] = UploadedFile::fake()->create('segundo-albaran.pdf', 12, 'application/pdf');
        $replayPayload['lines'][0]['quantity_units'] = 400;
        $replayPayload['lines'][0]['pallet_count'] = 4;

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), $replayPayload)
            ->assertRedirect(route('goods-receipts.show', $receipt))
            ->assertSessionHas('status', 'La entrada ya se habia creado. Se ha recuperado la existente sin duplicarla.');

        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('goods_receipt_lines', 1);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'goods_receipt_created')->count());
        $this->assertSame(1, DB::table('items')->where('sku', 'SKU-IDEMPOTENTE-001')->count());
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertSame('ALB-IDEMPOTENTE-001', $receipt->fresh()->receipt_number);
        $this->assertSame(300, $receipt->fresh()->lines()->sole()->quantity_units);
        $this->assertSame($storedDocumentPath, $receipt->fresh()->document_path);
        $this->assertCount(1, Storage::disk('local')->allFiles('goods-receipts'));
        Storage::disk('local')->assertExists($storedDocumentPath);
    }

    public function test_goods_receipt_creation_allows_identical_business_data_with_different_submission_tokens(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();
        $payload = [
            'client_id' => $client->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'ALB-REAL-REPETIBLE',
            'received_at' => '2026-12-01',
            'lines' => [[
                'item_id' => '',
                'sku' => 'SKU-REAL-REPETIBLE',
                'description' => 'Articulo para dos entradas reales',
                'quantity_units' => 100,
                'units_per_pallet' => 100,
                'pallet_count' => 1,
                'location_id' => $location->id,
            ]],
        ];

        foreach ([(string) Str::uuid(), (string) Str::uuid()] as $submissionToken) {
            $this->actingAs($user)
                ->post(route('goods-receipts.store'), [
                    ...$payload,
                    'submission_token' => $submissionToken,
                ])
                ->assertRedirect();
        }

        $this->assertDatabaseCount('goods_receipts', 2);
        $this->assertDatabaseCount('goods_receipt_lines', 2);
        $this->assertSame(2, DB::table('audit_logs')->where('event', 'goods_receipt_created')->count());
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_goods_receipt_submission_token_is_scoped_to_creator(): void
    {
        $this->seed(RoleSeeder::class);

        $firstUser = $this->makeUserWithRole(Role::ALMACEN);
        $secondUser = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();
        $submissionToken = (string) Str::uuid();

        foreach ([$firstUser, $secondUser] as $index => $user) {
            $this->actingAs($user)
                ->post(route('goods-receipts.store'), [
                    'submission_token' => $submissionToken,
                    'client_id' => $client->id,
                    'supplier_id' => $supplier->id,
                    'receipt_number' => 'ALB-CREADOR-'.($index + 1),
                    'lines' => [[
                        'item_id' => '',
                        'sku' => 'SKU-CREADOR',
                        'description' => 'Articulo compartido',
                        'quantity_units' => 100,
                        'units_per_pallet' => 100,
                        'pallet_count' => 1,
                        'location_id' => $location->id,
                    ]],
                ])
                ->assertRedirect();
        }

        $this->assertDatabaseCount('goods_receipts', 2);
        $this->assertSame(2, GoodsReceipt::query()->where('submission_token', $submissionToken)->count());
    }

    public function test_warehouse_can_record_a_client_visible_incident_when_creating_a_goods_receipt(): void
    {
        $this->seed(RoleSeeder::class);

        $warehouseUser = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($warehouseUser)
            ->get(route('goods-receipts.create'))
            ->assertOk()
            ->assertDontSee('Observación de incidencia');

        $this->actingAs($warehouseUser)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-INC-001',
                'received_at' => '2026-10-08',
                'has_incident' => '1',
                'incident_notes' => 'Un pallet llegó con embalaje exterior dañado.',
                'lines' => [[
                    'item_id' => '',
                    'sku' => 'SKU-INC-001',
                    'description' => 'Artículo con incidencia',
                    'lot' => 'LOT-INC',
                    'quantity_units' => 100,
                    'units_per_pallet' => 100,
                    'pallet_count' => 1,
                    'pico_units' => '',
                    'location_id' => $location->id,
                ]],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-INC-001')->firstOrFail();

        $this->assertTrue($receipt->hasIncident());
        $this->assertSame('Un pallet llegó con embalaje exterior dañado.', $receipt->incident_notes);
        $this->assertFalse($receipt->hasStockApplied());

        $this->get(route('goods-receipts.edit', [$receipt, 'step' => 3]))
            ->assertOk()
            ->assertSee('Incidencia')
            ->assertSee('Observación de incidencia');

        $this->actingAs($warehouseUser)
            ->get(route('goods-receipts.show', $receipt))
            ->assertOk()
            ->assertSee('Incidencia registrada')
            ->assertSee('Un pallet llegó con embalaje exterior dañado.');
    }

    public function test_goods_receipt_incident_requires_an_observation(): void
    {
        $this->seed(RoleSeeder::class);

        $warehouseUser = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($warehouseUser)
            ->from(route('goods-receipts.create'))
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-INC-EMPTY',
                'has_incident' => '1',
                'incident_notes' => '   ',
                'lines' => [[
                    'item_id' => '',
                    'sku' => 'SKU-INC-EMPTY',
                    'description' => 'Artículo de validación',
                    'quantity_units' => 100,
                    'units_per_pallet' => 100,
                    'pallet_count' => 1,
                    'location_id' => $location->id,
                ]],
            ])
            ->assertRedirect(route('goods-receipts.create'))
            ->assertSessionHasErrors('incident_notes');

        $this->assertDatabaseMissing('goods_receipts', ['receipt_number' => 'ALB-INC-EMPTY']);
    }

    public function test_client_document_alert_and_portal_identify_receipt_incidents(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $warehouseUser = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->attachStoredDocument($this->createDraftReceipt($warehouseUser));
        $receipt->update([
            'has_incident' => true,
            'incident_notes' => 'Se ha recibido una unidad con film protector roto.',
        ]);
        $receipt->refresh()->load(['client', 'supplier']);

        $clientRoleId = Role::query()->where('slug', Role::CLIENTE)->value('id');
        $clientUser = User::factory()->create([
            'role_id' => $clientRoleId,
            'client_id' => $receipt->client_id,
        ]);

        $notification = new ClientGoodsReceiptDocumentAvailableNotification($receipt, ['database', 'mail']);
        $mail = $notification->toMail($clientUser);
        $payload = $notification->toArray($clientUser);

        $this->assertSame('Albarán disponible con incidencia - Entrada #'.$receipt->id, $mail->subject);
        $this->assertSame('error', $mail->level);
        $this->assertContains('Incidencia: Se ha recibido una unidad con film protector roto.', $mail->introLines);
        $this->assertSame('Albarán disponible con incidencia', $payload['title']);
        $this->assertTrue($payload['has_incident']);
        $this->assertSame('Se ha recibido una unidad con film protector roto.', $payload['incident_notes']);

        $this->actingAs($clientUser)
            ->get(route('client-goods-receipts.index'))
            ->assertOk()
            ->assertSee('Incidencia registrada')
            ->assertSee('Se ha recibido una unidad con film protector roto.');
    }

    public function test_goods_receipt_location_selector_is_canonical_and_naturally_sorted(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        $warehouse = Warehouse::factory()->create([
            'client_id' => null,
            'code' => '38',
            'name' => 'NAVE 38',
        ]);

        foreach (['1', '10', '2'] as $code) {
            Location::factory()->create([
                'warehouse_id' => $warehouse->id,
                'code' => $code,
                'name' => 'Calle '.$code,
            ]);
        }

        $duplicateId = DB::table('locations')->insertGetId([
            'warehouse_id' => $warehouse->id,
            'code' => '02',
            'name' => 'Duplicada',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($user)
            ->get(route('goods-receipts.create'))
            ->assertOk();

        $options = $response->viewData('locations')->where('warehouse_id', $warehouse->id);
        $this->assertNotContains($duplicateId, $options->pluck('id'));
        $this->assertSame(['1', '2', '10'], $options->pluck('code')->all());
    }

    public function test_goods_receipt_location_options_include_compatible_client_metadata(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        $client = Client::factory()->create();
        $otherClient = Client::factory()->create();
        $warehouse = Warehouse::factory()->create(['client_id' => $client->id]);
        $otherWarehouse = Warehouse::factory()->create(['client_id' => $otherClient->id]);
        $location = Location::factory()->create(['warehouse_id' => $warehouse->id, 'code' => 'A-1']);
        $otherLocation = Location::factory()->create(['warehouse_id' => $otherWarehouse->id, 'code' => 'B-1']);

        $response = $this->actingAs($user)
            ->get(route('goods-receipts.create'))
            ->assertOk();
        $metadata = $response->viewData('locationClientOptions');
        $this->assertSame([$client->id], $metadata[$location->id]);
        $this->assertSame([$otherClient->id], $metadata[$otherLocation->id]);
    }

    public function test_goods_receipt_create_form_builds_location_compatibility_in_bulk(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        $clients = collect(range(1, 6))
            ->map(fn (int $index): Client => Client::factory()->create([
                'code' => 'CLIENTE-'.$index,
                'name' => 'Cliente '.$index,
            ]));
        $firstLocation = null;
        $lastLocation = null;

        foreach ($clients as $index => $client) {
            $warehouse = Warehouse::factory()->create([
                'client_id' => $client->id,
                'code' => 'WH-'.$index,
                'name' => 'Almacen '.$index,
            ]);

            foreach (range(1, 12) as $code) {
                $location = Location::factory()->create([
                    'warehouse_id' => $warehouse->id,
                    'code' => (string) $code,
                ]);

                $firstLocation ??= $location;
                $lastLocation = $location;
            }
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($user)->get(route('goods-receipts.create'));
        $queryCount = count(DB::getQueryLog());

        DB::disableQueryLog();

        $response
            ->assertOk()
            ->assertSee('data-goods-receipt-form', false);

        $this->assertLessThan(300, $queryCount);
        $metadata = $response->viewData('locationClientOptions');
        $this->assertSame([$clients->first()->id], $metadata[$firstLocation->id]);
        $this->assertSame([$clients->last()->id], $metadata[$lastLocation->id]);
    }

    public function test_edelvives_location_options_are_nave_38_client_scoped_and_naturally_sorted(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        $edelvives = Client::factory()->create(['code' => 'EDELVIVES', 'name' => 'EDELVIVES']);
        $friesland = Client::factory()->create(['code' => 'FRIESLAND', 'name' => 'FRIESLAND']);
        $nave38 = Warehouse::factory()->create([
            'client_id' => $edelvives->id,
            'code' => '38',
            'name' => 'NAVE 38',
        ]);
        $frieslandWarehouse = Warehouse::factory()->create([
            'client_id' => $friesland->id,
            'code' => 'FR',
            'name' => 'FRIESLAND',
        ]);

        foreach (['1', '10', '2'] as $code) {
            Location::factory()->create([
                'warehouse_id' => $nave38->id,
                'code' => $code,
            ]);
        }

        $otherLocation = Location::factory()->create([
            'warehouse_id' => $frieslandWarehouse->id,
            'code' => 'A',
        ]);

        $response = $this->actingAs($user)
            ->get(route('goods-receipts.create'))
            ->assertOk();

        $options = $response->viewData('locations')->where('warehouse_id', $nave38->id);
        $metadata = $response->viewData('locationClientOptions');
        $this->assertSame(['1', '2', '10'], $options->pluck('code')->all());
        $this->assertSame([$edelvives->id], $metadata[$options->first()->id]);
        $this->assertSame([$friesland->id], $metadata[$otherLocation->id]);
    }

    public function test_existing_edelvives_receipt_location_selector_deduplicates_equivalent_nave_38_warehouses(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        $edelvives = Client::factory()->create(['code' => 'EDELVIVES', 'name' => 'EDELVIVES']);
        $supplier = Supplier::factory()->create(['client_id' => $edelvives->id]);
        $canonicalWarehouse = Warehouse::factory()->create([
            'client_id' => $edelvives->id,
            'code' => '38',
            'name' => 'NAVE 38',
        ]);
        $duplicateWarehouse = Warehouse::factory()->create([
            'client_id' => null,
            'code' => '38',
            'name' => 'NAVE 38',
        ]);
        $foreignWarehouse = Warehouse::factory()->create([
            'client_id' => Client::factory()->create()->id,
            'code' => '38',
            'name' => 'NAVE 38',
        ]);

        $location1 = Location::factory()->create(['warehouse_id' => $canonicalWarehouse->id, 'code' => '1']);
        $location2 = Location::factory()->create(['warehouse_id' => $canonicalWarehouse->id, 'code' => '2']);
        $location10 = Location::factory()->create(['warehouse_id' => $canonicalWarehouse->id, 'code' => '10']);
        $duplicateLocation = Location::factory()->create(['warehouse_id' => $duplicateWarehouse->id, 'code' => '10']);
        $foreignLocation = Location::factory()->create(['warehouse_id' => $foreignWarehouse->id, 'code' => '10']);
        $receipt = GoodsReceipt::factory()->create([
            'client_id' => $edelvives->id,
            'supplier_id' => $supplier->id,
        ]);

        $response = $this->actingAs($user)
            ->get(route('goods-receipts.edit', [$receipt, 'step' => 2]))
            ->assertOk()
            ->assertSee('value="'.$location10->id.'"', false);

        $ids = $response->viewData('locations')->pluck('id')->all();
        $this->assertSame([$location1->id, $location2->id, $location10->id], $ids);
        $this->assertNotContains($duplicateLocation->id, $ids);
        $this->assertNotContains($foreignLocation->id, $ids);
    }

    public function test_goods_receipt_rejects_location_from_another_client(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        $client = Client::factory()->create();
        $supplier = Supplier::factory()->create(['client_id' => $client->id]);
        $otherClient = Client::factory()->create();
        $otherWarehouse = Warehouse::factory()->create(['client_id' => $otherClient->id]);
        $otherLocation = Location::factory()->create(['warehouse_id' => $otherWarehouse->id]);

        $this->actingAs($user)
            ->from(route('goods-receipts.create'))
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-LOC-OTHER',
                'received_at' => '2026-07-21',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-LOC-OTHER',
                        'description' => 'Ubicacion de otro cliente',
                        'lot' => 'LOT-LOC',
                        'quantity_units' => 100,
                        'units_per_pallet' => 100,
                        'pallet_count' => 1,
                        'pico_units' => '',
                        'location_id' => $otherLocation->id,
                    ],
                ],
            ])
            ->assertRedirect(route('goods-receipts.create'))
            ->assertSessionHasErrors('lines.0.location_id');

        $this->assertDatabaseMissing('goods_receipts', [
            'receipt_number' => 'ALB-LOC-OTHER',
        ]);
    }

    public function test_goods_receipt_rejects_equivalent_duplicate_location_id_on_submit(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        $client = Client::factory()->create(['code' => 'EDELVIVES', 'name' => 'EDELVIVES']);
        $supplier = Supplier::factory()->create(['client_id' => $client->id]);
        $canonicalWarehouse = Warehouse::factory()->create([
            'client_id' => $client->id,
            'code' => '38',
            'name' => 'NAVE 38',
        ]);
        $duplicateWarehouse = Warehouse::factory()->create([
            'client_id' => null,
            'code' => '38',
            'name' => 'NAVE 38',
        ]);
        Location::factory()->create(['warehouse_id' => $canonicalWarehouse->id, 'code' => '11']);
        $duplicateLocation = Location::factory()->create(['warehouse_id' => $duplicateWarehouse->id, 'code' => '11']);

        $this->actingAs($user)
            ->from(route('goods-receipts.create'))
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-LOC-DUP-WH',
                'received_at' => '2026-07-21',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-LOC-DUP-WH',
                        'description' => 'Ubicacion duplicada equivalente',
                        'lot' => 'LOT-DUP-WH',
                        'quantity_units' => 100,
                        'units_per_pallet' => 100,
                        'pallet_count' => 1,
                        'pico_units' => '',
                        'location_id' => $duplicateLocation->id,
                    ],
                ],
            ])
            ->assertRedirect(route('goods-receipts.create'))
            ->assertSessionHasErrors('lines.0.location_id');

        $this->assertDatabaseMissing('goods_receipts', [
            'receipt_number' => 'ALB-LOC-DUP-WH',
        ]);
    }

    public function test_goods_receipt_line_stores_compatible_location(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        $client = Client::factory()->create(['code' => 'EDELVIVES', 'name' => 'EDELVIVES']);
        $supplier = Supplier::factory()->create(['client_id' => $client->id]);
        $warehouse = Warehouse::factory()->create([
            'client_id' => $client->id,
            'code' => '38',
            'name' => 'NAVE 38',
        ]);
        $location = Location::factory()->create([
            'warehouse_id' => $warehouse->id,
            'code' => '12',
        ]);

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-LOC-SAVE',
                'received_at' => '2026-07-21',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-LOC-SAVE',
                        'description' => 'Ubicación válida guardada',
                        'lot' => 'LOT-LOC-SAVE',
                        'quantity_units' => 100,
                        'units_per_pallet' => 100,
                        'pallet_count' => 1,
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-LOC-SAVE')->firstOrFail();

        $this->assertDatabaseHas('goods_receipt_lines', [
            'goods_receipt_id' => $receipt->id,
            'location_id' => $location->id,
        ]);
    }

    public function test_detalle_borrador_con_ia_desactivada_abre_el_editor_manual_compartido(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => false]);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->attachStoredDocument($this->createDraftReceipt($almacen));

        $this->actingAs($almacen)
            ->get(route('goods-receipts.show', $receipt))
            ->assertOk()
            ->assertSee('IA desactivada')
            ->assertSee('Continuar borrador')
            ->assertSee(route('goods-receipts.edit', $receipt))
            ->assertDontSee('data-goods-receipt-form', false);

        $this->get(route('goods-receipts.edit', [$receipt, 'step' => 2]))
            ->assertOk()
            ->assertSee('Introducir mercancía manualmente')
            ->assertSee('data-goods-receipt-form', false);
    }

    public function test_superadmin_ve_boton_borrar_entrada_en_listado_con_confirmacion_fuerte(): void
    {
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        $receipt = $this->createDraftReceipt($superadmin);

        $this->actingAs($superadmin)
            ->get(route('goods-receipts.index'))
            ->assertOk()
            ->assertSee('goods-receipt-delete-button', false)
            ->assertSee('Si tiene stock aplicado')
            ->assertSee('se revertirá el stock asociado')
            ->assertSee('Esta acción afecta a trazabilidad')
            ->assertSee('¿Confirmas?');
    }

    public function test_superadmin_ve_boton_borrar_en_entrada_confirmada_y_cancelada(): void
    {
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        [$confirmedReceipt] = $this->createConfirmedReceipt($superadmin, 'SKU-LIST-CONFIRMED');

        $draftForCancel = $this->createDraftReceipt($superadmin);
        $this->actingAs($superadmin)
            ->patch(route('goods-receipts.cancel', $draftForCancel))
            ->assertRedirect(route('goods-receipts.show', $draftForCancel));

        $response = $this->actingAs($superadmin)
            ->get(route('goods-receipts.index'))
            ->assertOk();

        $response->assertSee(
            'action="'.route('goods-receipts.destroy', $confirmedReceipt).'"',
            false
        );
        $response->assertSee(
            'action="'.route('goods-receipts.destroy', $draftForCancel->fresh()).'"',
            false
        );
    }

    public function test_almacen_no_ve_boton_borrar_entrada_en_listado(): void
    {
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        $this->createDraftReceipt($superadmin);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);

        $this->actingAs($almacen)
            ->get(route('goods-receipts.index'))
            ->assertOk()
            ->assertDontSee('goods-receipt-delete-button', false);
    }

    public function test_administracion_no_ve_boton_borrar_entrada_en_listado(): void
    {
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        $this->createDraftReceipt($superadmin);
        $administracion = $this->makeUserWithRole(Role::ADMINISTRACION);

        $this->actingAs($administracion)
            ->get(route('goods-receipts.index'))
            ->assertOk()
            ->assertDontSee('goods-receipt-delete-button', false);
    }

    public function test_superadmin_puede_borrar_entrada_cancelada(): void
    {
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        $receipt = $this->createDraftReceipt($superadmin);

        $this->actingAs($superadmin)
            ->patch(route('goods-receipts.cancel', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $this->actingAs($superadmin)
            ->delete(route('goods-receipts.destroy', $receipt))
            ->assertRedirect(route('goods-receipts.index'));

        $this->assertDatabaseMissing('goods_receipts', ['id' => $receipt->id]);
    }

    public function test_superadmin_puede_borrar_entrada_confirmada_sin_stock_aplicado(): void
    {
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $receipt = GoodsReceipt::query()->create([
            'client_id' => $client->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'ALB-CONFIRMED-NOSTOCK',
            'status' => GoodsReceipt::STATUS_CONFIRMED,
            'received_at' => '2026-06-26',
            'created_by' => $superadmin->id,
            'confirmed_by' => $superadmin->id,
            'confirmed_at' => now(),
        ]);

        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $receipt->id,
            'sku' => 'SKU-CONFIRMED-NOSTOCK',
            'description' => 'Linea confirmada sin aplicar stock',
            'lot' => 'LOT-NOSTOCK',
            'quantity_units' => 500,
            'units_per_pallet' => 500,
            'pallet_count' => 1,
            'pico_units' => 0,
            'location_id' => $location->id,
        ]);

        $this->assertNull($receipt->fresh()->stock_applied_at);

        $this->actingAs($superadmin)
            ->delete(route('goods-receipts.destroy', $receipt))
            ->assertRedirect(route('goods-receipts.index'));

        $this->assertDatabaseMissing('goods_receipts', ['id' => $receipt->id]);
        $this->assertDatabaseMissing('goods_receipt_lines', ['goods_receipt_id' => $receipt->id]);
    }

    public function test_saved_draft_offers_explicit_interpretation_with_document(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->createDraftReceipt($user);
        $receipt->update(['document_path' => 'receipt-documents/qa.pdf']);
        config(['services.openai.receipt_enabled' => true]);

        $this->actingAs($user)
            ->get(route('goods-receipts.edit', [$receipt, 'step' => 2]))
            ->assertOk()
            ->assertSee('Interpretar con IA')
            ->assertSee('name="interpret_after_save"', false)
            ->assertSee('Introducir mercancía manualmente')
            ->assertSee('Guardar borrador');
    }

    public function test_superadmin_can_create_supplier(): void
    {
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        $client = Client::factory()->create([
            'name' => 'CLIENTE DEMO',
            'code' => 'CLIENTE_DEMO',
        ]);

        $this->actingAs($superadmin)
            ->post(route('suppliers.store'), [
                'client_id' => $client->id,
                'name' => 'PROVEEDOR DEMO',
                'tax_id' => 'B12345678',
                'email' => 'proveedor@example.com',
                'phone' => '900100200',
                'contact_name' => 'Laura Demo',
                'notes' => 'Proveedor de prueba',
                'active' => '1',
            ])
            ->assertRedirect(route('suppliers.index'));

        $this->assertDatabaseHas('suppliers', [
            'client_id' => $client->id,
            'name' => 'PROVEEDOR DEMO',
            'tax_id' => 'B12345678',
            'active' => true,
        ]);
    }

    public function test_almacen_can_view_create_and_edit_suppliers(): void
    {
        $this->seed(RoleSeeder::class);

        $supplier = Supplier::factory()->create([
            'name' => 'PROVEEDOR LECTURA',
        ]);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);

        $this->actingAs($almacen)
            ->get(route('suppliers.index'))
            ->assertOk()
            ->assertSee('PROVEEDOR LECTURA');

        $this->actingAs($almacen)
            ->get(route('suppliers.create'))
            ->assertOk();

        $this->actingAs($almacen)
            ->get(route('suppliers.edit', $supplier))
            ->assertOk();
    }

    public function test_can_create_draft_goods_receipt_with_one_line(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ADMINISTRACION);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'action' => 'create_draft',
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-2026-001',
                'received_at' => '2026-06-26',
                'notes' => 'Entrada inicial',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-ENT-001',
                        'description' => 'Producto de entrada',
                        'lot' => 'LOT-001',
                        'quantity_units' => 2500,
                        'units_per_pallet' => 1000,
                        'pallet_count' => 0,
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-2026-001')->firstOrFail();

        $this->assertDatabaseHas('goods_receipts', [
            'id' => $receipt->id,
            'client_id' => $client->id,
            'supplier_id' => $supplier->id,
            'status' => GoodsReceipt::STATUS_DRAFT,
            'created_by' => $user->id,
        ]);

        $this->assertDatabaseHas('goods_receipt_lines', [
            'goods_receipt_id' => $receipt->id,
            'sku' => 'SKU-ENT-001',
            'quantity_units' => 2500,
            'units_per_pallet' => 1000,
            'pallet_count' => 2,
            'pico_units' => 500,
            'location_id' => $location->id,
        ]);
    }

    public function test_crear_borrador_manual_sigue_funcionando(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'action' => 'create_draft',
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-MANUAL-001',
                'received_at' => '2026-07-06',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-MANUAL-001',
                        'description' => 'Entrada manual intacta',
                        'lot' => 'LOT-MANUAL',
                        'quantity_units' => 1200,
                        'units_per_pallet' => 600,
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-MANUAL-001')->firstOrFail();

        $this->assertSame(GoodsReceipt::STATUS_DRAFT, $receipt->status);
        $this->assertSame(1, $receipt->lines()->count());
    }

    public function test_entrada_descarta_filas_plantilla_aunque_solo_informen_alias_sin_lote(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'SKU-NO-LOT-REQUEST',
            'description' => 'Articulo real sin lote',
            'units_per_pallet' => 500,
        ]);

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'action' => 'create_draft',
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-BLANK-NO-LOT',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => '',
                        'description' => '',
                        'lot' => '',
                        'quantity_units' => '',
                        'units_per_pallet' => '',
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => '',
                    ],
                    [
                        'item_id' => '',
                        'sku' => '',
                        'description' => '',
                        'lot' => 'NO LOTE',
                        'quantity_units' => '',
                        'units_per_pallet' => '',
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => '',
                    ],
                    [
                        'item_id' => '',
                        'sku' => '',
                        'description' => '',
                        'lot' => 'Sin Lote',
                        'quantity_units' => '',
                        'units_per_pallet' => '',
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => '',
                    ],
                    [
                        'item_id' => $item->id,
                        'sku' => '',
                        'description' => '',
                        'lot' => '',
                        'quantity_units' => 1000,
                        'units_per_pallet' => '',
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-BLANK-NO-LOT')->firstOrFail();

        $this->assertSame(1, $receipt->lines()->count());
        $this->assertDatabaseHas('goods_receipt_lines', [
            'goods_receipt_id' => $receipt->id,
            'item_id' => $item->id,
            'lot' => 'NO LOTE',
            'quantity_units' => 1000,
        ]);
    }

    public function test_entrada_con_fila_real_incompleta_no_se_descarta_por_tener_lote_vacio(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->from(route('goods-receipts.create'))
            ->post(route('goods-receipts.store'), [
                'action' => 'create_draft',
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-INCOMPLETE-NO-LOT',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-INCOMPLETE-NO-LOT',
                        'description' => '',
                        'lot' => '',
                        'quantity_units' => 0,
                        'units_per_pallet' => '',
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => '',
                    ],
                ],
            ])
            ->assertRedirect(route('goods-receipts.create'))
            ->assertSessionHasErrors([
                'lines.0.description',
                'lines.0.units_per_pallet',
            ]);
    }

    public function test_entrada_con_articulo_sin_cantidad_se_conserva_y_falla_validacion(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'SKU-ITEM-NO-QTY',
            'description' => 'Articulo sin cantidad',
            'units_per_pallet' => 500,
        ]);

        $this->actingAs($user)
            ->from(route('goods-receipts.create'))
            ->post(route('goods-receipts.store'), [
                'action' => 'create_draft',
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-ITEM-NO-QTY',
                'lines' => [
                    [
                        'item_id' => $item->id,
                        'sku' => '',
                        'description' => '',
                        'lot' => '',
                        'quantity_units' => '',
                        'units_per_pallet' => '',
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect(route('goods-receipts.create'))
            ->assertSessionHasErrors('lines.0.quantity_units');
    }

    public function test_anadir_linea_manual_desde_detalle_de_borrador_no_aplica_stock_y_confirmar_si(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $receipt = GoodsReceipt::query()->create([
            'client_id' => $client->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'ALB-MANUAL-DETAIL',
            'status' => GoodsReceipt::STATUS_DRAFT,
            'received_at' => '2026-07-07',
            'created_by' => $user->id,
        ]);

        $this->assertSame(0, $receipt->lines()->count());

        $this->actingAs($user)
            ->get(route('goods-receipts.edit', [$receipt, 'step' => 2]))
            ->assertOk()
            ->assertSee('Añadir línea');

        // Simulates pressing "Anadir linea manual" (JS adds a blank row) and
        // then "Guardar", which submits the full line set via update().
        $this->actingAs($user)
            ->put(route('goods-receipts.update', $receipt), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-MANUAL-DETAIL',
                'received_at' => '2026-07-07',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-MANUAL-DETAIL',
                        'description' => 'Linea manual anadida desde detalle',
                        'lot' => 'LOT-MANUAL-DETAIL',
                        'quantity_units' => 900,
                        'units_per_pallet' => 300,
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $receipt->refresh();
        $this->assertSame(1, $receipt->lines()->count());
        $this->assertSame(GoodsReceipt::STATUS_DRAFT, $receipt->status);
        $this->assertNull($receipt->stock_applied_at);
        $this->assertDatabaseMissing('stock_pallets', ['goods_receipt_id' => $receipt->id]);

        $this->actingAs($user)
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $receipt->refresh();
        $this->assertNotNull($receipt->stock_applied_at);
        $this->assertDatabaseHas('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
            'quantity_units' => 900,
            'full_pallets' => 3,
        ]);
    }

    public function test_creating_goods_receipt_with_item_id_completes_sku_description_and_units_per_pallet(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ADMINISTRACION);
        [$client, $supplier, $location] = $this->makeReceiptContext();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA0001',
            'description' => 'Caja de prueba',
            'lot' => 'NO LOTE',
            'lot_key' => 'LOT-CAJA',
            'units_per_pallet' => 700,
        ]);

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-ITEM-001',
                'lines' => [
                    [
                        'item_id' => $item->id,
                        'sku' => '',
                        'description' => '',
                        'lot' => '',
                        'quantity_units' => 15000,
                        'units_per_pallet' => '',
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-ITEM-001')->firstOrFail();

        $this->assertDatabaseHas('goods_receipt_lines', [
            'goods_receipt_id' => $receipt->id,
            'item_id' => $item->id,
            'sku' => 'CAJA0001',
            'description' => 'Caja de prueba',
            'lot' => 'NO LOTE',
            'units_per_pallet' => 700,
            'pallet_count' => 21,
            'pico_units' => 300,
        ]);
    }

    public function test_almacen_puede_crear_entrada_con_articulo_existente(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'SKU-EXIST-001',
            'description' => 'Articulo existente',
            'units_per_pallet' => 600,
        ]);

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-ALM-EXIST-001',
                'lines' => [
                    [
                        'item_id' => $item->id,
                        'sku' => '',
                        'description' => '',
                        'lot' => 'LOT-EXIST-001',
                        'quantity_units' => 1200,
                        'units_per_pallet' => '',
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-ALM-EXIST-001')->firstOrFail();

        $this->assertDatabaseHas('goods_receipt_lines', [
            'goods_receipt_id' => $receipt->id,
            'item_id' => $item->id,
            'sku' => 'SKU-EXIST-001',
            'description' => 'Articulo existente',
            'units_per_pallet' => 600,
        ]);
    }

    public function test_almacen_puede_crear_entrada_con_articulo_nuevo_desde_linea(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-ALM-NEW-001',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'NEW-SKU-001',
                        'description' => 'Articulo creado en entrada',
                        'lot' => 'LOT-NEW-001',
                        'quantity_units' => 900,
                        'units_per_pallet' => 450,
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('items', [
            'client_id' => $client->id,
            'sku' => 'NEW-SKU-001',
            'description' => 'Articulo creado en entrada',
            'units_per_pallet' => 450,
            'status' => Item::STATUS_ACTIVE,
            'active' => true,
        ]);
    }

    public function test_articulo_nuevo_desde_entrada_guarda_sku_descripcion_y_uds_pallet(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-NEW-MASTER-001',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'MASTER-001',
                        'description' => 'Master creado desde entrada',
                        'lot' => 'LOT-MASTER-001',
                        'quantity_units' => 700,
                        'units_per_pallet' => 700,
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $item = Item::query()
            ->where('client_id', $client->id)
            ->where('sku', 'MASTER-001')
            ->firstOrFail();

        $this->assertSame('Master creado desde entrada', $item->description);
        $this->assertSame(700, $item->units_per_pallet);
    }

    public function test_lote_no_se_guarda_en_articulo_maestro(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-LOT-NO-MASTER',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'LOT-FREE-001',
                        'description' => 'Articulo sin lote maestro',
                        'lot' => 'LOTE-OPERATIVO-001',
                        'quantity_units' => 800,
                        'units_per_pallet' => 400,
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $item = Item::query()
            ->where('client_id', $client->id)
            ->where('sku', 'LOT-FREE-001')
            ->firstOrFail();

        $this->assertNull($item->lot);
        $this->assertSame('', $item->lot_key);
    }

    public function test_no_duplica_articulo_si_sku_ya_existe(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'SKU-DUP-ENTRY',
            'description' => 'Articulo ya creado',
            'units_per_pallet' => 300,
        ]);

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-DUP-ENTRY',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'sku-dup-entry',
                        'description' => 'Texto alternativo ignorado',
                        'lot' => 'LOT-DUP',
                        'quantity_units' => 600,
                        'units_per_pallet' => 333,
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('items', 1);

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-DUP-ENTRY')->firstOrFail();

        $this->assertDatabaseHas('goods_receipt_lines', [
            'goods_receipt_id' => $receipt->id,
            'item_id' => $item->id,
            'sku' => 'SKU-DUP-ENTRY',
            'description' => 'Articulo ya creado',
            'units_per_pallet' => 333,
        ]);
    }

    public function test_superadmin_puede_crear_articulo_rapido_desde_linea_manual(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::SUPERADMIN);
        [$client] = $this->makeReceiptContext();

        $response = $this->actingAs($user)
            ->postJson(route('goods-receipts.items.quick-create'), [
                'client_id' => $client->id,
                'sku' => 'quick-sku-001',
                'description' => 'Articulo creado rapido desde linea',
                'units_per_pallet' => 250,
            ]);

        $response->assertCreated();
        $response->assertJson([
            'created' => true,
        ]);

        $itemId = $response->json('item.id');

        $this->assertDatabaseHas('items', [
            'id' => $itemId,
            'client_id' => $client->id,
            'sku' => 'QUICK-SKU-001',
            'description' => 'Articulo creado rapido desde linea',
            'units_per_pallet' => 250,
        ]);
    }

    public function test_almacen_puede_crear_articulo_rapido_desde_linea_manual(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client] = $this->makeReceiptContext();

        $response = $this->actingAs($user)
            ->postJson(route('goods-receipts.items.quick-create'), [
                'client_id' => $client->id,
                'sku' => 'QUICK-ALMACEN-001',
                'description' => 'Articulo creado por almacen',
                'units_per_pallet' => 100,
            ]);

        $response->assertCreated();
        $this->assertDatabaseHas('items', [
            'client_id' => $client->id,
            'sku' => 'QUICK-ALMACEN-001',
        ]);
    }

    public function test_crear_articulo_rapido_no_duplica_sku_existente(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client] = $this->makeReceiptContext();

        $existing = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'QUICK-DUP-001',
            'description' => 'Ya existente',
            'units_per_pallet' => 400,
        ]);

        $response = $this->actingAs($user)
            ->postJson(route('goods-receipts.items.quick-create'), [
                'client_id' => $client->id,
                'sku' => 'quick-dup-001',
                'description' => 'Descripcion distinta que no debe pisar la existente',
                'units_per_pallet' => 999,
            ]);

        $response->assertOk();
        $response->assertJson([
            'created' => false,
            'item' => ['id' => $existing->id],
        ]);

        $this->assertDatabaseCount('items', 1);
        $this->assertDatabaseHas('items', [
            'id' => $existing->id,
            'description' => 'Ya existente',
            'units_per_pallet' => 400,
        ]);
    }

    public function test_cliente_no_puede_crear_articulo_rapido(): void
    {
        $this->seed(RoleSeeder::class);

        [$client] = $this->makeReceiptContext();
        $user = $this->makeUserWithRole(Role::CLIENTE);

        $this->actingAs($user)
            ->postJson(route('goods-receipts.items.quick-create'), [
                'client_id' => $client->id,
                'sku' => 'QUICK-FORBIDDEN',
                'description' => 'No deberia crearse',
                'units_per_pallet' => 50,
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('items', ['sku' => 'QUICK-FORBIDDEN']);
    }

    public function test_crear_articulo_rapido_valida_datos_obligatorios(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->postJson(route('goods-receipts.items.quick-create'), [
                'client_id' => $client->id,
                'sku' => '',
                'description' => '',
                'units_per_pallet' => 0,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sku', 'description', 'units_per_pallet']);
    }

    public function test_superadmin_puede_crear_proveedor_rapido_desde_entrada(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::SUPERADMIN);
        [$client] = $this->makeReceiptContext();

        $response = $this->actingAs($user)
            ->postJson(route('goods-receipts.suppliers.quick-create'), [
                'client_id' => $client->id,
                'name' => 'Proveedor Rapido SA',
            ]);

        $response->assertCreated();
        $response->assertJson(['created' => true]);

        $supplierId = $response->json('supplier.id');

        $this->assertDatabaseHas('suppliers', [
            'id' => $supplierId,
            'client_id' => $client->id,
            'name' => 'Proveedor Rapido SA',
            'active' => true,
        ]);
    }

    public function test_almacen_y_administracion_pueden_crear_proveedor_rapido(): void
    {
        $this->seed(RoleSeeder::class);
        [$client] = $this->makeReceiptContext();

        foreach ([Role::ALMACEN, Role::ADMINISTRACION] as $roleSlug) {
            $user = $this->makeUserWithRole($roleSlug);

            $this->actingAs($user)
                ->postJson(route('goods-receipts.suppliers.quick-create'), [
                    'client_id' => $client->id,
                    'name' => 'Proveedor '.$roleSlug,
                ])
                ->assertCreated();
        }

        $this->assertDatabaseHas('suppliers', ['name' => 'Proveedor '.Role::ALMACEN]);
        $this->assertDatabaseHas('suppliers', ['name' => 'Proveedor '.Role::ADMINISTRACION]);
    }

    public function test_crear_proveedor_rapido_no_duplica_nombre_existente(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client] = $this->makeReceiptContext();

        $existing = Supplier::factory()->create([
            'client_id' => $client->id,
            'name' => 'Proveedor Duplicado',
        ]);

        $response = $this->actingAs($user)
            ->postJson(route('goods-receipts.suppliers.quick-create'), [
                'client_id' => $client->id,
                'name' => 'proveedor duplicado',
            ]);

        $response->assertOk();
        $response->assertJson([
            'created' => false,
            'supplier' => ['id' => $existing->id],
        ]);

        $this->assertSame(1, Supplier::query()->where('name', 'Proveedor Duplicado')->count());
    }

    public function test_cliente_no_puede_crear_proveedor_rapido(): void
    {
        $this->seed(RoleSeeder::class);

        [$client] = $this->makeReceiptContext();
        $user = $this->makeUserWithRole(Role::CLIENTE);

        $this->actingAs($user)
            ->postJson(route('goods-receipts.suppliers.quick-create'), [
                'client_id' => $client->id,
                'name' => 'Proveedor prohibido',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('suppliers', ['name' => 'Proveedor prohibido']);
    }

    public function test_crear_proveedor_rapido_valida_nombre_obligatorio(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->postJson(route('goods-receipts.suppliers.quick-create'), [
                'client_id' => $client->id,
                'name' => '',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_valida_descripcion_si_articulo_no_existe(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->from(route('goods-receipts.create'))
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-VALID-DESC',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-NO-DESC',
                        'description' => '',
                        'lot' => 'LOT-NO-DESC',
                        'quantity_units' => 500,
                        'units_per_pallet' => 250,
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect(route('goods-receipts.create'))
            ->assertSessionHasErrors('lines.0.description');
    }

    public function test_valida_uds_pallet_si_articulo_no_existe(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->from(route('goods-receipts.create'))
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-VALID-UPP',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-NO-UPP',
                        'description' => 'Articulo sin paletizado',
                        'lot' => 'LOT-NO-UPP',
                        'quantity_units' => 500,
                        'units_per_pallet' => '',
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect(route('goods-receipts.create'))
            ->assertSessionHasErrors('lines.0.units_per_pallet');
    }

    public function test_entrada_con_articulo_nuevo_sigue_generando_linea_correcta(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-LINE-NEW-001',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-LINE-NEW',
                        'description' => 'Linea correcta',
                        'lot' => 'LOT-LINE-NEW',
                        'quantity_units' => 1500,
                        'units_per_pallet' => 700,
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-LINE-NEW-001')->firstOrFail();
        $line = $receipt->lines()->firstOrFail();

        $this->assertSame('SKU-LINE-NEW', $line->sku);
        $this->assertSame('Linea correcta', $line->description);
        $this->assertSame(700, $line->units_per_pallet);
        $this->assertSame(2, $line->pallet_count);
        $this->assertSame(100, $line->pico_units);
        $this->assertNotNull($line->item_id);
    }

    public function test_store_calculates_pallet_count_and_pico_for_15000_units_and_700_units_per_pallet(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ADMINISTRACION);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-CALC-001',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'CAJA0001',
                        'description' => 'Caja calculada',
                        'lot' => 'LOT-CALC',
                        'quantity_units' => 15000,
                        'units_per_pallet' => 700,
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-CALC-001')->firstOrFail();

        $this->assertDatabaseHas('goods_receipt_lines', [
            'goods_receipt_id' => $receipt->id,
            'quantity_units' => 15000,
            'units_per_pallet' => 700,
            'pallet_count' => 21,
            'pico_units' => 300,
        ]);
    }

    public function test_manual_receipt_line_accepts_one_full_pallet_without_peaks(): void
    {
        $this->seed(RoleSeeder::class);
        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)->post(route('goods-receipts.store'), [
            'client_id' => $client->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'ALB-NO-PEAKS',
            'lines' => [[
                'sku' => 'SKU-NO-PEAKS',
                'description' => 'Pallet completo',
                'quantity_units' => 8000,
                'units_per_pallet' => 8000,
                'pallet_count' => 1,
                'peak_1' => '',
                'location_id' => $location->id,
            ]],
        ])->assertRedirect();

        $line = GoodsReceipt::query()->where('receipt_number', 'ALB-NO-PEAKS')->firstOrFail()->lines()->firstOrFail();
        $this->assertSame(8000, $line->quantity_units);
        $this->assertSame(1, $line->pallet_count);
        $this->assertNull($line->pico_units);
        $this->assertSame([], $line->peakUnits());
    }

    public function test_manual_receipt_line_accepts_one_peak_and_keeps_aggregate_total(): void
    {
        $this->seed(RoleSeeder::class);
        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)->post(route('goods-receipts.store'), [
            'client_id' => $client->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'ALB-ONE-PEAK',
            'lines' => [[
                'sku' => 'SKU-ONE-PEAK',
                'description' => 'Pallet y pico',
                'quantity_units' => 9000,
                'units_per_pallet' => 8000,
                'pallet_count' => 1,
                'peak_1' => 1000,
                'location_id' => $location->id,
            ]],
        ])->assertRedirect();

        $line = GoodsReceipt::query()->where('receipt_number', 'ALB-ONE-PEAK')->firstOrFail()->lines()->firstOrFail();
        $this->assertSame(1000, $line->pico_units);
        $this->assertSame([1000], $line->peakUnits());
    }

    public function test_two_manual_peaks_are_saved_separately_and_reach_stock_separately(): void
    {
        $this->seed(RoleSeeder::class);
        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)->post(route('goods-receipts.store'), [
            'client_id' => $client->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'ALB-TWO-PEAKS',
            'lines' => [[
                'sku' => 'SKU-TWO-PEAKS',
                'description' => 'Pallet y dos picos',
                'lot' => 'LOT-TWO-PEAKS',
                'quantity_units' => 10000,
                'units_per_pallet' => 8000,
                'pallet_count' => 1,
                'peak_1' => 1000,
                'peak_2' => 1000,
                'location_id' => $location->id,
            ]],
        ])->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-TWO-PEAKS')->firstOrFail();
        $line = $receipt->lines()->firstOrFail();
        $this->assertSame(10000, $line->quantity_units);
        $this->assertSame(2000, $line->pico_units);
        $this->assertSame([1000, 1000], $line->peakUnits());

        $this->actingAs($user)
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $this->assertDatabaseHas('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
            'quantity_units' => 10000,
            'full_pallets' => 1,
            'peaks_count' => 2,
            'peak_1' => 1000,
            'peak_2' => 1000,
        ]);
    }

    public function test_receipt_posts_variable_peak_counts_and_appends_without_splitting_the_batch(): void
    {
        $this->seed(RoleSeeder::class);
        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        foreach ([0, 1, 10, 11, 25, 1] as $entry => $count) {
            $lot = $entry === 5 ? 'LOT-PICOS-25' : 'LOT-PICOS-'.$count;
            $peaks = [];
            for ($position = 1; $position <= $count; $position++) {
                $peaks['peak_'.$position] = $position;
            }
            $number = 'ALB-PICOS-'.$entry;
            $total = 100 + array_sum($peaks);

            $this->actingAs($user)->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => $number,
                'lines' => [[
                    'sku' => 'SKU-PICOS-DINAMICOS',
                    'description' => 'Picos de ensayo',
                    'lot' => $lot,
                    'quantity_units' => $total,
                    'units_per_pallet' => 100,
                    'pallet_count' => 1,
                    'observed_pallet_count' => 2,
                    'location_id' => $location->id,
                    ...$peaks,
                ]],
            ])->assertRedirect()->assertSessionHasNoErrors();

            $receipt = GoodsReceipt::query()->where('receipt_number', $number)->sole();
            $this->assertSame(array_values($peaks), $receipt->lines()->sole()->peakUnits());
            $this->patch(route('goods-receipts.confirm', $receipt))
                ->assertRedirect(route('goods-receipts.show', $receipt))->assertSessionHasNoErrors();

            $batch = StockPallet::query()->where('client_id', $client->id)->where('lot', $lot)->withPhysicalStock()->sole();
            $this->assertSame($entry === 5 ? 26 : $count, $batch->peaks_count);
            $this->assertSame($entry === 5 ? 526 : $total, $batch->quantity_units);
            $this->assertNull($batch->evidencedPallets());
        }

        $batch = StockPallet::query()->where('lot', 'LOT-PICOS-25')->withPhysicalStock()->sole();
        $this->assertSame(25, $batch->peakQuantity(25));
        $this->assertSame(1, $batch->peakQuantity(26));
    }

    public function test_manual_peaks_reject_negative_and_non_numeric_values(): void
    {
        $this->seed(RoleSeeder::class);
        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->from(route('goods-receipts.create'))
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-BAD-PEAKS',
                'lines' => [[
                    'sku' => 'SKU-BAD-PEAKS',
                    'description' => 'Picos invalidos',
                    'quantity_units' => 8000,
                    'units_per_pallet' => 8000,
                    'pallet_count' => 1,
                    'peak_1' => -10,
                    'peak_2' => 'abc',
                    'location_id' => $location->id,
                ]],
            ])
            ->assertRedirect(route('goods-receipts.create'))
            ->assertSessionHasErrors(['lines.0.peak_1', 'lines.0.peak_2']);
    }

    public function test_goods_receipt_line_ui_inserts_new_rows_first_and_supports_dynamic_peaks(): void
    {
        $script = file_get_contents(resource_path('js/app.js'));

        $this->assertIsString($script);
        $this->assertStringContainsString("container.insertAdjacentHTML('afterbegin', markup)", $script);
        $this->assertStringContainsString("querySelector('[data-autocomplete-input]')?.focus", $script);
        $this->assertStringContainsString("event.target.closest('[data-add-peak]')", $script);
    }

    public function test_store_respects_units_per_pallet_override_for_selected_item(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ADMINISTRACION);
        [$client, $supplier, $location] = $this->makeReceiptContext();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA0002',
            'description' => 'Caja con override',
            'lot' => null,
            'lot_key' => '',
            'units_per_pallet' => 700,
        ]);

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-OVERRIDE-001',
                'lines' => [
                    [
                        'item_id' => $item->id,
                        'sku' => '',
                        'description' => '',
                        'lot' => '',
                        'quantity_units' => 15000,
                        'units_per_pallet' => 750,
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-OVERRIDE-001')->firstOrFail();

        $this->assertDatabaseHas('goods_receipt_lines', [
            'goods_receipt_id' => $receipt->id,
            'item_id' => $item->id,
            'units_per_pallet' => 750,
            'pallet_count' => 20,
            'pico_units' => null,
        ]);
    }

    public function test_received_at_defaults_to_today_when_creating_goods_receipt(): void
    {
        Carbon::setTestNow('2026-06-26 10:15:00');
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ADMINISTRACION);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-TODAY-001',
                'received_at' => '',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-TODAY-001',
                        'description' => 'Entrada con fecha por defecto',
                        'lot' => '',
                        'quantity_units' => 700,
                        'units_per_pallet' => 700,
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-TODAY-001')->firstOrFail();

        $this->assertSame('2026-06-26', $receipt->received_at?->format('Y-m-d'));

        Carbon::setTestNow();
    }

    public function test_can_attach_valid_document_to_goods_receipt(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->createDraftReceipt($user);

        $this->actingAs($user)
            ->post(route('goods-receipts.attach-document', $receipt), [
                'document' => UploadedFile::fake()->create('albaran.pdf', 120, 'application/pdf'),
            ])
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $receipt->refresh();

        $this->assertNotNull($receipt->document_path);
        $this->assertSame('albaran.pdf', $receipt->document_original_name);
        Storage::disk('local')->assertExists($receipt->document_path);
    }

    public function test_can_create_goods_receipt_with_valid_jpg_document(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-JPG-001',
                'received_at' => '2026-07-21',
                'document' => UploadedFile::fake()->create('albaran.jpg', 51200, 'image/jpeg'),
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-JPG-001',
                        'description' => 'Entrada con JPG',
                        'lot' => 'LOT-JPG',
                        'quantity_units' => 100,
                        'units_per_pallet' => 100,
                        'pallet_count' => 1,
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-JPG-001')->firstOrFail();

        $this->assertSame('albaran.jpg', $receipt->document_original_name);
        Storage::disk('local')->assertExists($receipt->document_path);
    }

    public function test_goods_receipt_rejects_document_larger_than_50_mb_without_partial_entry(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->from(route('goods-receipts.create'))
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-BIG-001',
                'received_at' => '2026-07-21',
                'document' => UploadedFile::fake()->create('albaran.pdf', 51201, 'application/pdf'),
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-BIG-001',
                        'description' => 'Entrada con documento grande',
                        'lot' => 'LOT-BIG',
                        'quantity_units' => 100,
                        'units_per_pallet' => 100,
                        'pallet_count' => 1,
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect(route('goods-receipts.create'))
            ->assertSessionHasErrors([
                'document' => 'El documento no puede superar los 50 MB.',
            ]);

        $this->assertDatabaseMissing('goods_receipts', ['receipt_number' => 'ALB-BIG-001']);
        $this->assertSame([], Storage::disk('local')->allFiles('goods-receipts'));
    }

    public function test_goods_receipt_rejects_unsupported_document_type(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->from(route('goods-receipts.create'))
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-WEBP-001',
                'received_at' => '2026-07-21',
                'document' => UploadedFile::fake()->create('albaran.webp', 50, 'image/webp'),
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-WEBP-001',
                        'description' => 'Entrada con WEBP',
                        'lot' => 'LOT-WEBP',
                        'quantity_units' => 100,
                        'units_per_pallet' => 100,
                        'pallet_count' => 1,
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect(route('goods-receipts.create'))
            ->assertSessionHasErrors('document');

        $this->assertDatabaseMissing('goods_receipts', ['receipt_number' => 'ALB-WEBP-001']);
        $this->assertSame([], Storage::disk('local')->allFiles('goods-receipts'));
    }

    public function test_new_document_is_removed_if_receipt_transaction_fails(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        $this->withoutExceptionHandling();

        $this->mock(GoodsReceiptItemResolver::class, function ($mock): void {
            $mock->shouldReceive('resolveForPayload')->andThrow(new RuntimeException('Fallo simulado al sincronizar lineas.'));
        });

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        try {
            $this->actingAs($user)
                ->post(route('goods-receipts.store'), [
                    'client_id' => $client->id,
                    'supplier_id' => $supplier->id,
                    'receipt_number' => 'ALB-TX-FAIL',
                    'received_at' => '2026-07-21',
                    'document' => UploadedFile::fake()->create('albaran.pdf', 50, 'application/pdf'),
                    'lines' => [
                        [
                            'item_id' => '',
                            'sku' => 'SKU-TX-FAIL',
                            'description' => 'Entrada con fallo transaccional',
                            'lot' => 'LOT-TX',
                            'quantity_units' => 100,
                            'units_per_pallet' => 100,
                            'pallet_count' => 1,
                            'pico_units' => '',
                            'location_id' => $location->id,
                        ],
                    ],
                ]);
        } catch (RuntimeException $exception) {
            $this->assertSame('Fallo simulado al sincronizar lineas.', $exception->getMessage());
        }

        $this->assertDatabaseMissing('goods_receipts', ['receipt_number' => 'ALB-TX-FAIL']);
        $this->assertSame([], Storage::disk('local')->allFiles('goods-receipts'));
    }

    public function test_attached_document_can_be_downloaded_only_by_internal_user(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->createDraftReceipt($almacen);

        $this->actingAs($almacen)
            ->post(route('goods-receipts.attach-document', $receipt), [
                'document' => UploadedFile::fake()->create('albaran.pdf', 120, 'application/pdf'),
            ])
            ->assertRedirect();

        $receipt->refresh();

        $this->actingAs($almacen)
            ->get(route('goods-receipts.document', $receipt))
            ->assertOk()
            ->assertDownload('albaran.pdf');

        $cliente = $this->makeUserWithRole(Role::CLIENTE);

        $this->actingAs($cliente)
            ->get(route('goods-receipts.document', $receipt))
            ->assertForbidden();
    }

    public function test_almacen_ve_boton_interpretar_ia_si_entrada_tiene_documento(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->attachStoredDocument($this->createDraftReceipt($almacen));

        $this->actingAs($almacen)
            ->get(route('goods-receipts.show', $receipt))
            ->assertOk()
            ->assertSee('Interpretar IA')
            ->assertSee('Documento guardado');
    }

    public function test_crear_borrador_e_interpretar_ia_guarda_entrada_y_documento(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => false]);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'action' => 'create_and_extract_ai',
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-AI-STORE-001',
                'received_at' => '2026-07-06',
                'lines' => [],
                'document' => UploadedFile::fake()->create('albaran-ai.pdf', 120, 'application/pdf'),
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-AI-STORE-001')->firstOrFail();

        $this->assertSame(GoodsReceipt::STATUS_DRAFT, $receipt->status);
        $this->assertNotNull($receipt->document_path);
        Storage::disk('local')->assertExists($receipt->document_path);
    }

    public function test_crear_borrador_e_interpretar_ia_guarda_resultado_si_ia_ok(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);
        $this->bindFakeAiExtractor($this->sampleAiProposal());

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'action' => 'create_and_extract_ai',
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-AI-STORE-OK',
                'received_at' => '2026-07-06',
                'lines' => [],
                'document' => UploadedFile::fake()->create('albaran-ai.pdf', 120, 'application/pdf'),
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-AI-STORE-OK')->firstOrFail();

        $this->assertSame(GoodsReceipt::AI_STATUS_COMPLETED, $receipt->ai_status);
        $this->assertSame('IA-SKU-001', data_get($receipt->ai_extracted_data, 'lines.0.sku'));
    }

    public function test_crear_borrador_e_interpretar_ia_no_confirma_stock(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);
        $this->bindFakeAiExtractor($this->sampleAiProposal());

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'action' => 'create_and_extract_ai',
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-AI-NO-STOCK',
                'lines' => [],
                'document' => UploadedFile::fake()->create('albaran-ai.pdf', 120, 'application/pdf'),
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-AI-NO-STOCK')->firstOrFail();

        $this->assertSame(GoodsReceipt::STATUS_DRAFT, $receipt->status);
        $this->assertNull($receipt->stock_applied_at);
        $this->assertDatabaseMissing('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
        ]);
    }

    public function test_crear_borrador_e_interpretar_ia_con_ia_desactivada_crea_borrador_y_avisa(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => false]);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier] = $this->makeReceiptContext();

        $response = $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'action' => 'create_and_extract_ai',
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-AI-DISABLED',
                'lines' => [],
                'document' => UploadedFile::fake()->create('albaran-ai.pdf', 120, 'application/pdf'),
            ]);

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-AI-DISABLED')->firstOrFail();

        $response
            ->assertRedirect(route('goods-receipts.show', $receipt))
            ->assertSessionHas('status', 'Entrada creada. La IA esta desactivada ahora mismo; puedes completar la entrada manualmente.');

        $this->assertSame(GoodsReceipt::AI_STATUS_PENDING, $receipt->ai_status);
    }

    public function test_crear_borrador_e_interpretar_ia_sin_documento_muestra_error_claro(): void
    {
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier] = $this->makeReceiptContext();

        $response = $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'action' => 'create_and_extract_ai',
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-AI-NO-DOC',
                'lines' => [],
            ]);

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-AI-NO-DOC')->firstOrFail();

        $response
            ->assertRedirect(route('goods-receipts.show', $receipt))
            ->assertSessionHasErrors('goods_receipt')
            ->assertSessionHas('status', 'Entrada creada correctamente como borrador.');

        $this->assertNull($receipt->document_path);
        $this->assertSame(0, $receipt->lines()->count());
    }

    public function test_fallo_ia_no_borra_entrada_ni_documento(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);
        $this->bindFakeAiExtractor([], 'Fallo IA en alta.');

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier] = $this->makeReceiptContext();

        $response = $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'action' => 'create_and_extract_ai',
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-AI-FAIL-STORE',
                'lines' => [],
                'document' => UploadedFile::fake()->create('albaran-ai.pdf', 120, 'application/pdf'),
            ]);

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-AI-FAIL-STORE')->firstOrFail();

        $response
            ->assertRedirect(route('goods-receipts.show', $receipt))
            ->assertSessionHasErrors('goods_receipt')
            ->assertSessionHas('status', 'Entrada creada, pero no se pudo interpretar el documento con IA. Puedes rellenar las lineas manualmente o reintentar.');

        $this->assertSame(GoodsReceipt::AI_STATUS_FAILED, $receipt->ai_status);
        $this->assertNotNull($receipt->document_path);
        Storage::disk('local')->assertExists($receipt->document_path);
    }

    public function test_almacen_no_puede_interpretar_ia_sin_documento(): void
    {
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->createDraftReceipt($almacen);

        $this->actingAs($almacen)
            ->post(route('goods-receipts.ai-extract', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt))
            ->assertSessionHasErrors('goods_receipt');
    }

    public function test_cliente_no_puede_lanzar_interpretacion_ia(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->attachStoredDocument($this->createDraftReceipt($almacen));
        $cliente = $this->makeUserWithRole(Role::CLIENTE);

        $this->actingAs($cliente)
            ->post(route('goods-receipts.ai-extract', $receipt))
            ->assertForbidden();
    }

    public function test_interpretar_ia_guarda_resultado_estructurado(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->attachStoredDocument($this->createDraftReceipt($almacen));
        $this->bindFakeAiExtractor($this->sampleAiProposal());

        $this->actingAs($almacen)
            ->post(route('goods-receipts.ai-extract', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $receipt->refresh();

        $this->assertSame(GoodsReceipt::AI_STATUS_COMPLETED, $receipt->ai_status);
        $this->assertSame('PROVEEDOR IA DEMO', data_get($receipt->ai_extracted_data, 'supplier_name'));
        $this->assertSame('ALB-IA-001', data_get($receipt->ai_extracted_data, 'delivery_note_number'));
        $this->assertSame('IA-SKU-001', data_get($receipt->ai_extracted_data, 'lines.0.sku'));
        $this->assertNotNull($receipt->document_processed_at);
    }

    public function test_interpretar_ia_muestra_propuesta_en_detalle(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->attachStoredDocument($this->createDraftReceipt($almacen));
        $this->bindFakeAiExtractor($this->sampleAiProposal());

        $this->actingAs($almacen)
            ->post(route('goods-receipts.ai-extract', $receipt))
            ->assertRedirect();

        $this->actingAs($almacen)
            ->get(route('goods-receipts.show', $receipt->fresh()))
            ->assertOk()
            ->assertSee('Propuesta IA del albaran')
            ->assertSee('Aplicar lineas')
            ->assertSee('PROVEEDOR IA DEMO')
            ->assertSee('IA-SKU-001');
    }

    public function test_aplicar_propuesta_ia_crea_lineas_de_entrada(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->attachStoredDocument($this->createDraftReceipt($almacen));
        $proposal = $this->sampleAiProposal();
        $this->bindFakeAiExtractor($proposal);

        $this->actingAs($almacen)
            ->post(route('goods-receipts.ai-extract', $receipt))
            ->assertRedirect();

        $this->actingAs($almacen)
            ->post(route('goods-receipts.ai-apply', $receipt->fresh()), $this->proposalApplyPayload($receipt->fresh(), $proposal))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $receipt->refresh();
        $line = $receipt->lines()->firstOrFail();

        $this->assertSame(GoodsReceipt::AI_STATUS_REVIEWED, $receipt->ai_status);
        $this->assertSame('ALB-IA-001', $receipt->receipt_number);
        $this->assertSame('IA-SKU-001', $line->sku);
        $this->assertSame(25000, $line->quantity_units);
        $this->assertSame(5000, $line->units_per_pallet);
        $this->assertSame(5, $line->pallet_count);
        $this->assertSame($receipt->supplier_id, $receipt->supplier?->id);
    }

    public function test_aplicar_propuesta_ia_crea_articulo_si_sku_no_existe(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->attachStoredDocument($this->createDraftReceipt($almacen));
        $proposal = $this->sampleAiProposal();
        $this->bindFakeAiExtractor($proposal);

        $this->actingAs($almacen)->post(route('goods-receipts.ai-extract', $receipt));
        $this->actingAs($almacen)->post(route('goods-receipts.ai-apply', $receipt->fresh()), $this->proposalApplyPayload($receipt->fresh(), $proposal));

        $this->assertDatabaseHas('items', [
            'client_id' => $receipt->client_id,
            'sku' => 'IA-SKU-001',
            'description' => 'Papel IA detectado',
            'units_per_pallet' => 5000,
        ]);
    }

    public function test_lote_detectado_por_ia_no_se_guarda_en_articulo(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->attachStoredDocument($this->createDraftReceipt($almacen));
        $proposal = $this->sampleAiProposal();
        $this->bindFakeAiExtractor($proposal);

        $this->actingAs($almacen)->post(route('goods-receipts.ai-extract', $receipt));
        $this->actingAs($almacen)->post(route('goods-receipts.ai-apply', $receipt->fresh()), $this->proposalApplyPayload($receipt->fresh(), $proposal));

        $item = Item::query()
            ->where('client_id', $receipt->client_id)
            ->where('sku', 'IA-SKU-001')
            ->firstOrFail();

        $this->assertNull($item->lot);
        $this->assertSame('', $item->lot_key);
    }

    public function test_uds_pallet_detectado_por_ia_se_guarda_en_articulo_nuevo(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->attachStoredDocument($this->createDraftReceipt($almacen));
        $proposal = $this->sampleAiProposal();
        $this->bindFakeAiExtractor($proposal);

        $this->actingAs($almacen)->post(route('goods-receipts.ai-extract', $receipt));
        $this->actingAs($almacen)->post(route('goods-receipts.ai-apply', $receipt->fresh()), $this->proposalApplyPayload($receipt->fresh(), $proposal));

        $item = Item::query()
            ->where('client_id', $receipt->client_id)
            ->where('sku', 'IA-SKU-001')
            ->firstOrFail();

        $this->assertSame(5000, $item->units_per_pallet);
    }

    public function test_aplicar_propuesta_ia_no_confirma_stock_automaticamente(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->attachStoredDocument($this->createDraftReceipt($almacen));
        $proposal = $this->sampleAiProposal();
        $this->bindFakeAiExtractor($proposal);

        $this->actingAs($almacen)->post(route('goods-receipts.ai-extract', $receipt));
        $this->actingAs($almacen)->post(route('goods-receipts.ai-apply', $receipt->fresh()), $this->proposalApplyPayload($receipt->fresh(), $proposal));

        $receipt->refresh();

        $this->assertSame(GoodsReceipt::STATUS_DRAFT, $receipt->status);
        $this->assertNull($receipt->stock_applied_at);
        $this->assertDatabaseMissing('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
        ]);
    }

    public function test_propuesta_ia_fake_mondi_detecta_proveedor_y_lineas(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->attachStoredDocument($this->createDraftReceipt($almacen), 'EDV_10_MONDI.pdf');

        // Existing supplier so the tolerant name matching (MONDI -> Mondi Paper
        // Sales GmbH) can be proven, mirroring the real EDELVIVES scenario.
        $mondiSupplier = Supplier::factory()->create([
            'client_id' => $receipt->client_id,
            'name' => 'Mondi Paper Sales GmbH',
            'active' => true,
        ]);

        $proposal = [
            'supplier_name' => 'MONDI',
            'delivery_note_number' => '800916937',
            'received_date' => '2026-06-10',
            'confidence' => 0.88,
            'warnings' => [],
            'lines' => [
                [
                    'sku' => '180148050',
                    'description' => 'DNS HIGH-SPEED INKJET NF, 80 gsm, WHITE, 480 mm width, 76.0 mm core',
                    'lot' => 'LOTE-MONDI-1',
                    'units_per_pallet' => 2,
                    'total_units' => 62,
                    'full_pallets' => 31,
                    'peak_units' => 0,
                    'confidence' => 0.9,
                    'warnings' => [],
                ],
            ],
        ];
        $this->bindFakeAiExtractor($proposal);

        $this->actingAs($almacen)
            ->post(route('goods-receipts.ai-extract', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $receipt->refresh();

        $this->assertSame(GoodsReceipt::AI_STATUS_COMPLETED, $receipt->ai_status);
        $this->assertSame('MONDI', data_get($receipt->ai_extracted_data, 'supplier_name'));
        $this->assertSame($mondiSupplier->id, data_get($receipt->ai_extracted_data, 'matched_supplier_id'));
        $this->assertSame('800916937', data_get($receipt->ai_extracted_data, 'delivery_note_number'));
        $this->assertSame('180148050', data_get($receipt->ai_extracted_data, 'lines.0.sku'));
        $this->assertSame(62, data_get($receipt->ai_extracted_data, 'lines.0.total_units'));
        $this->assertSame(31, data_get($receipt->ai_extracted_data, 'lines.0.full_pallets'));

        $this->actingAs($almacen)
            ->get(route('goods-receipts.show', $receipt))
            ->assertOk()
            ->assertSee('MONDI')
            ->assertSee('180148050');

        // Aplicar la propuesta no debe aplicar stock todavia.
        $applyPayload = $this->proposalApplyPayload($receipt, $proposal);
        $applyPayload['supplier_id'] = $mondiSupplier->id;

        $this->actingAs($almacen)
            ->post(route('goods-receipts.ai-apply', $receipt->fresh()), $applyPayload)
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $receipt->refresh();
        $this->assertNull($receipt->stock_applied_at);
        $this->assertSame($mondiSupplier->id, $receipt->supplier_id);
        $this->assertSame('800916937', $receipt->receipt_number);

        $line = $receipt->lines()->firstOrFail();
        $this->assertSame(62, $line->quantity_units);
        $this->assertSame(2, $line->units_per_pallet);
        $this->assertSame(31, $line->pallet_count);

        // Confirmar la entrada aplica stock una sola vez.
        $this->actingAs($almacen)
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $receipt->refresh();
        $this->assertNotNull($receipt->stock_applied_at);
        $this->assertDatabaseHas('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
            'item_id' => $line->item_id,
            'quantity_units' => 62,
        ]);
    }

    public function test_propuesta_ia_fake_lecta_sin_proveedor_existente_propone_crear(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->attachStoredDocument($this->createDraftReceipt($almacen), 'EDV_17_LECTA.pdf');

        $proposal = [
            'supplier_name' => 'LECTA / CARTIERE DEL GARDA SPA',
            'delivery_note_number' => '480695482',
            'received_date' => '2026-06-10',
            'confidence' => 0.79,
            'warnings' => [],
            'lines' => [
                [
                    'sku' => '70000742',
                    'description' => 'CreatorMatt 150,00 g/m2, 93,0 x 116,0, PB PALLET BLOCK',
                    'lot' => 'LOTE-LECTA-480695482',
                    'units_per_pallet' => 1,
                    'total_units' => 12,
                    'full_pallets' => 12,
                    'peak_units' => 0,
                    'confidence' => 0.8,
                    'warnings' => [],
                ],
                [
                    'sku' => '70000742',
                    'description' => 'CreatorMatt 150,00 g/m2, 156,0 x 105,0, PB PALLET BLOCK',
                    'lot' => 'LOTE-LECTA-480695484',
                    'units_per_pallet' => 1,
                    'total_units' => 7,
                    'full_pallets' => 7,
                    'peak_units' => 0,
                    'confidence' => 0.8,
                    'warnings' => [],
                ],
            ],
        ];
        $this->bindFakeAiExtractor($proposal);

        $this->actingAs($almacen)
            ->post(route('goods-receipts.ai-extract', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $receipt->refresh();

        $this->assertSame(GoodsReceipt::AI_STATUS_COMPLETED, $receipt->ai_status);
        $this->assertSame('LECTA / CARTIERE DEL GARDA SPA', data_get($receipt->ai_extracted_data, 'supplier_name'));
        $this->assertNull(data_get($receipt->ai_extracted_data, 'matched_supplier_id'));
        $this->assertSame('70000742', data_get($receipt->ai_extracted_data, 'lines.0.sku'));
        $this->assertSame('70000742', data_get($receipt->ai_extracted_data, 'lines.1.sku'));
        $this->assertSame(12, data_get($receipt->ai_extracted_data, 'lines.0.full_pallets'));
        $this->assertSame(7, data_get($receipt->ai_extracted_data, 'lines.1.full_pallets'));
        $this->assertContains(
            'El proveedor detectado no coincide automaticamente con un proveedor activo del cliente. Revisa la cabecera antes de aplicar.',
            data_get($receipt->ai_extracted_data, 'warnings')
        );

        $this->actingAs($almacen)
            ->get(route('goods-receipts.show', $receipt))
            ->assertOk()
            ->assertSee('LECTA / CARTIERE DEL GARDA SPA')
            ->assertSee('70000742')
            ->assertSee('Crear proveedor');
    }

    public function test_error_ia_se_guarda_y_muestra_sin_romper_entrada(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->attachStoredDocument($this->createDraftReceipt($almacen));
        $this->bindFakeAiExtractor([], 'Fallo de interpretacion IA de prueba.');

        $this->actingAs($almacen)
            ->post(route('goods-receipts.ai-extract', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt))
            ->assertSessionHasErrors('goods_receipt');

        $receipt->refresh();

        $this->assertSame(GoodsReceipt::AI_STATUS_FAILED, $receipt->ai_status);
        $this->assertStringContainsString('Fallo de interpretacion IA', (string) $receipt->ai_error);

        $this->actingAs($almacen)
            ->get(route('goods-receipts.show', $receipt))
            ->assertOk()
            ->assertSee('Error IA')
            ->assertSee('Revisa el albarán y vuelve a intentarlo.')
            ->assertDontSee('Fallo de interpretacion IA de prueba.');
    }

    public function test_detalle_entrada_con_documento_pendiente_muestra_boton_interpretar(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->attachStoredDocument($this->createDraftReceipt($almacen));

        $this->actingAs($almacen)
            ->get(route('goods-receipts.show', $receipt))
            ->assertOk()
            ->assertSee('Documento guardado')
            ->assertSee('Interpretar IA')
            ->assertSee('IA sin ejecutar');
    }

    public function test_detalle_entrada_con_error_ia_muestra_reintentar(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->attachStoredDocument($this->createDraftReceipt($almacen));
        $receipt->update([
            'ai_status' => GoodsReceipt::AI_STATUS_FAILED,
            'ai_error' => 'Fallo en detalle.',
        ]);

        $this->actingAs($almacen)
            ->get(route('goods-receipts.show', $receipt))
            ->assertOk()
            ->assertSee('No se pudo interpretar el documento')
            ->assertSee('Reintentar IA');
    }

    public function test_almacen_puede_actualizar_entrada_desde_el_detalle_operativo(): void
    {
        $this->seed(RoleSeeder::class);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $receipt = GoodsReceipt::query()->create([
            'client_id' => $client->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'ALB-DET-EDIT',
            'status' => GoodsReceipt::STATUS_DRAFT,
            'received_at' => '2026-07-06',
            'created_by' => $almacen->id,
        ]);

        $this->actingAs($almacen)
            ->put(route('goods-receipts.update', $receipt), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-DET-EDIT',
                'received_at' => '2026-07-07',
                'notes' => 'Carga manual desde detalle',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-DET-001',
                        'description' => 'Articulo creado desde detalle',
                        'lot' => 'LOT-DET-01',
                        'quantity_units' => 1200,
                        'units_per_pallet' => 500,
                        'pallet_count' => 2,
                        'pico_units' => 200,
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $receipt->refresh();
        $line = $receipt->lines()->firstOrFail();

        $this->assertSame('Carga manual desde detalle', $receipt->notes);
        $this->assertSame(GoodsReceipt::STATUS_DRAFT, $receipt->status);
        $this->assertNull($receipt->stock_applied_at);
        $this->assertSame('SKU-DET-001', $line->sku);
        $this->assertSame(1200, $line->quantity_units);
        $this->assertSame(500, $line->units_per_pallet);
        $this->assertSame(2, $line->pallet_count);
        $this->assertSame(200, $line->pico_units);
    }

    public function test_superadmin_puede_editar_entrada_confirmada_y_revertir_reaplica_stock(): void
    {
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        [$receipt, $line, $location] = $this->createConfirmedReceipt($superadmin, 'SKU-EDIT-CONFIRM');

        $this->assertNotNull($receipt->stock_applied_at);
        $this->assertDatabaseHas('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
            'quantity_units' => 1500,
        ]);

        $this->actingAs($superadmin)
            ->put(route('goods-receipts.update', $receipt), [
                'client_id' => $receipt->client_id,
                'supplier_id' => $receipt->supplier_id,
                'receipt_number' => $receipt->receipt_number,
                'received_at' => $receipt->received_at->format('Y-m-d'),
                'lines' => [
                    [
                        'item_id' => $line->item_id,
                        'sku' => $line->sku,
                        'description' => $line->description,
                        'lot' => $line->lot,
                        'quantity_units' => 2000,
                        'units_per_pallet' => 1000,
                        'pallet_count' => 2,
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $receipt->refresh();
        $this->assertSame(GoodsReceipt::STATUS_CONFIRMED, $receipt->status);
        $this->assertNotNull($receipt->stock_applied_at);

        $this->assertDatabaseHas('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
            'item_id' => $line->item_id,
            'quantity_units' => 2000,
        ]);

        // Proves revert-then-reapply, not double-add: a single batch with the new quantity.
        $this->assertSame(1, StockPallet::where('goods_receipt_id', $receipt->id)->count());
    }

    public function test_almacen_y_administracion_no_pueden_editar_entrada_confirmada(): void
    {
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        [$receipt, $line, $location] = $this->createConfirmedReceipt($superadmin, 'SKU-EDIT-BLOQ');

        foreach ([Role::ALMACEN, Role::ADMINISTRACION] as $roleSlug) {
            $user = $this->makeUserWithRole($roleSlug);

            $this->actingAs($user)
                ->get(route('goods-receipts.edit', $receipt))
                ->assertForbidden();

            $this->actingAs($user)
                ->put(route('goods-receipts.update', $receipt), [
                    'client_id' => $receipt->client_id,
                    'supplier_id' => $receipt->supplier_id,
                    'receipt_number' => $receipt->receipt_number,
                    'received_at' => $receipt->received_at->format('Y-m-d'),
                    'lines' => [
                        [
                            'item_id' => $line->item_id,
                            'quantity_units' => 9999,
                            'units_per_pallet' => 1000,
                            'pallet_count' => 9,
                            'pico_units' => 999,
                            'location_id' => $location->id,
                        ],
                    ],
                ])
                ->assertForbidden();
        }

        $this->assertDatabaseHas('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
            'quantity_units' => 1500,
        ]);
    }

    public function test_ni_superadmin_puede_editar_entrada_cancelada(): void
    {
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        $receipt = $this->createDraftReceipt($superadmin);

        $this->actingAs($superadmin)
            ->patch(route('goods-receipts.cancel', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $this->actingAs($superadmin)
            ->get(route('goods-receipts.edit', $receipt))
            ->assertForbidden();
    }

    public function test_editar_entrada_confirmada_bloquea_si_reversion_dejaria_stock_negativo(): void
    {
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        [$receipt, $line, $location] = $this->createConfirmedReceipt($superadmin, 'SKU-EDIT-NEG');

        // Simulates part of the stock already being moved/consumed elsewhere.
        StockPallet::where('goods_receipt_id', $receipt->id)->update(['quantity_units' => 100]);

        $response = $this->actingAs($superadmin)
            ->put(route('goods-receipts.update', $receipt), [
                'client_id' => $receipt->client_id,
                'supplier_id' => $receipt->supplier_id,
                'receipt_number' => $receipt->receipt_number,
                'received_at' => $receipt->received_at->format('Y-m-d'),
                'lines' => [
                    [
                        'item_id' => $line->item_id,
                        'quantity_units' => 2000,
                        'units_per_pallet' => 1000,
                        'pallet_count' => 2,
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ]);

        $response->assertRedirect(route('goods-receipts.show', $receipt));
        $response->assertSessionHasErrors('goods_receipt');

        $this->assertDatabaseHas('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
            'quantity_units' => 100,
        ]);
        $this->assertSame(1500, $receipt->fresh()->lines()->first()->quantity_units);
    }

    public function test_superadmin_ve_editar_en_confirmada_otros_roles_no(): void
    {
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        [$receipt] = $this->createConfirmedReceipt($superadmin, 'SKU-EDIT-VIEW');

        $editUrl = route('goods-receipts.edit', $receipt);

        $this->actingAs($superadmin)
            ->get(route('goods-receipts.index'))
            ->assertOk()
            ->assertSee('href="'.$editUrl.'"', false);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $this->actingAs($almacen)
            ->get(route('goods-receipts.index'))
            ->assertOk()
            ->assertDontSee('href="'.$editUrl.'"', false);
    }

    public function test_superadmin_puede_borrar_borrador_sin_stock(): void
    {
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $receipt = GoodsReceipt::query()->create([
            'client_id' => $client->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'ALB-DELETE-DRAFT',
            'status' => GoodsReceipt::STATUS_DRAFT,
            'received_at' => '2026-07-07',
            'created_by' => $superadmin->id,
        ]);

        $line = GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $receipt->id,
            'item_id' => null,
            'sku' => 'SKU-DELETE-DRAFT',
            'description' => 'Linea borrable',
            'lot' => 'LOT-DEL-1',
            'quantity_units' => 1000,
            'units_per_pallet' => 1000,
            'pallet_count' => 1,
            'pico_units' => null,
            'location_id' => $location->id,
        ]);

        $this->actingAs($superadmin)
            ->delete(route('goods-receipts.destroy', $receipt))
            ->assertRedirect(route('goods-receipts.index'))
            ->assertSessionHas('status', 'Entrada borrada correctamente.');

        $this->assertDatabaseMissing('goods_receipts', ['id' => $receipt->id]);
        $this->assertDatabaseMissing('goods_receipt_lines', ['id' => $line->id]);
        $this->assertDatabaseCount('stock_pallets', 0);
    }

    public function test_borrar_entrada_elimina_su_documento_privado_despues_del_commit(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        $receipt = $this->createDraftReceipt($superadmin);
        $documentPath = 'goods-receipts/documento-a-borrar.pdf';
        Storage::disk('local')->put($documentPath, 'documento');
        $receipt->update(['document_path' => $documentPath]);

        $this->actingAs($superadmin)
            ->delete(route('goods-receipts.destroy', $receipt))
            ->assertRedirect(route('goods-receipts.index'));

        Storage::disk('local')->assertMissing($documentPath);
        $this->assertDatabaseMissing('goods_receipts', ['id' => $receipt->id]);
    }

    public function test_superadmin_puede_borrar_confirmada_y_revertir_stock_una_sola_vez(): void
    {
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        [$receipt, $line] = $this->createConfirmedReceipt($superadmin, 'SKU-DELETE-CONF');

        $stockBatch = StockPallet::query()->where('goods_receipt_id', $receipt->id)->firstOrFail();

        $this->actingAs($superadmin)
            ->delete(route('goods-receipts.destroy', $receipt))
            ->assertRedirect(route('goods-receipts.index'))
            ->assertSessionHas('status', 'Entrada borrada correctamente.');

        $this->assertDatabaseMissing('goods_receipts', ['id' => $receipt->id]);
        $this->assertDatabaseMissing('goods_receipt_lines', ['id' => $line->id]);
        $this->assertDatabaseMissing('stock_pallets', ['id' => $stockBatch->id]);
    }

    public function test_no_se_puede_borrar_entrada_si_la_reversion_dejaria_inconsistencia(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        [$receipt] = $this->createConfirmedReceipt($superadmin, 'SKU-DELETE-BLOCK');

        $stockBatch = StockPallet::query()->where('goods_receipt_id', $receipt->id)->firstOrFail();
        $stockBatch->update([
            'quantity_units' => 200,
        ]);
        $documentPath = 'goods-receipts/documento-con-rollback.pdf';
        Storage::disk('local')->put($documentPath, 'documento');
        $receipt->update(['document_path' => $documentPath]);

        $this->actingAs($superadmin)
            ->delete(route('goods-receipts.destroy', $receipt))
            ->assertRedirect(route('goods-receipts.index'))
            ->assertSessionHasErrors('goods_receipt');

        $this->assertDatabaseHas('goods_receipts', ['id' => $receipt->id]);
        $this->assertDatabaseHas('stock_pallets', ['id' => $stockBatch->id]);
        Storage::disk('local')->assertExists($documentPath);
    }

    public function test_superadmin_puede_borrar_confirmada_sin_ubicacion_asignada(): void
    {
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        $client = Client::factory()->create();
        $supplier = Supplier::factory()->create(['client_id' => $client->id]);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'SKU-NO-LOCATION',
            'units_per_pallet' => 1000,
        ]);

        $receipt = GoodsReceipt::query()->create([
            'client_id' => $client->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'ALB-NO-LOCATION',
            'status' => GoodsReceipt::STATUS_DRAFT,
            'received_at' => '2026-07-07',
            'created_by' => $superadmin->id,
        ]);

        $line = GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $receipt->id,
            'item_id' => $item->id,
            'sku' => $item->sku,
            'description' => $item->description,
            'lot' => null,
            'quantity_units' => 1500,
            'units_per_pallet' => 1000,
            'pallet_count' => 1,
            'pico_units' => 500,
            'location_id' => null,
        ]);

        $this->actingAs($superadmin)
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $stockBatch = StockPallet::query()->where('goods_receipt_id', $receipt->id)->firstOrFail();
        $this->assertNull($stockBatch->location_id);

        $this->actingAs($superadmin)
            ->delete(route('goods-receipts.destroy', $receipt))
            ->assertRedirect(route('goods-receipts.index'))
            ->assertSessionHas('status', 'Entrada borrada correctamente.');

        $this->assertDatabaseMissing('goods_receipts', ['id' => $receipt->id]);
        $this->assertDatabaseMissing('goods_receipt_lines', ['id' => $line->id]);
        $this->assertDatabaseMissing('stock_pallets', ['id' => $stockBatch->id]);
    }

    public function test_superadmin_puede_borrar_confirmada_tras_editar_partida_manualmente(): void
    {
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        [$receipt, $line] = $this->createConfirmedReceipt($superadmin, 'SKU-DELETE-EDITED');

        $stockBatch = StockPallet::query()->where('goods_receipt_id', $receipt->id)->firstOrFail();

        // Simulates a superadmin manually re-locating/re-lotting the batch after
        // confirmation (via the batch edit screen), which must not block deletion.
        $otherLocation = Location::factory()->create([
            'warehouse_id' => $stockBatch->location?->warehouse_id ?? Warehouse::factory()->create()->id,
        ]);
        $stockBatch->update([
            'location_id' => $otherLocation->id,
            'lot' => 'LOT-CHANGED-AFTER-CONFIRM',
        ]);

        $this->actingAs($superadmin)
            ->delete(route('goods-receipts.destroy', $receipt))
            ->assertRedirect(route('goods-receipts.index'))
            ->assertSessionHas('status', 'Entrada borrada correctamente.');

        $this->assertDatabaseMissing('goods_receipts', ['id' => $receipt->id]);
        $this->assertDatabaseMissing('goods_receipt_lines', ['id' => $line->id]);
        $this->assertDatabaseMissing('stock_pallets', ['id' => $stockBatch->id]);
    }

    public function test_almacen_no_puede_borrar_entradas(): void
    {
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        $receipt = $this->createDraftReceipt($superadmin);
        $almacen = $this->makeUserWithRole(Role::ALMACEN);

        $this->actingAs($almacen)
            ->delete(route('goods-receipts.destroy', $receipt))
            ->assertForbidden();
    }

    public function test_administracion_no_puede_borrar_entradas(): void
    {
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        $receipt = $this->createDraftReceipt($superadmin);
        $administracion = $this->makeUserWithRole(Role::ADMINISTRACION);

        $this->actingAs($administracion)
            ->delete(route('goods-receipts.destroy', $receipt))
            ->assertForbidden();
    }

    public function test_cliente_no_puede_borrar_entradas(): void
    {
        $this->seed(RoleSeeder::class);

        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        $receipt = $this->createDraftReceipt($superadmin);
        $cliente = $this->makeUserWithRole(Role::CLIENTE);

        $this->actingAs($cliente)
            ->delete(route('goods-receipts.destroy', $receipt))
            ->assertForbidden();
    }

    public function test_entrada_con_ia_permite_lineas_vacias_en_borrador(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => false]);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'action' => 'create_and_extract_ai',
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-AI-EMPTY-LINES',
                'lines' => [],
                'document' => UploadedFile::fake()->create('albaran-ai.pdf', 120, 'application/pdf'),
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-AI-EMPTY-LINES')->firstOrFail();

        $this->assertSame(0, $receipt->lines()->count());
        $this->assertSame(GoodsReceipt::STATUS_DRAFT, $receipt->status);
    }

    public function test_documento_de_cliente_no_es_accesible_por_otro_cliente(): void
    {
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $almacen = $this->makeUserWithRole(Role::ALMACEN);
        $receipt = $this->attachStoredDocument($this->createDraftReceipt($almacen));
        $otroCliente = $this->makeUserWithRole(Role::CLIENTE);

        $this->actingAs($otroCliente)
            ->get(route('goods-receipts.document', $receipt))
            ->assertForbidden();
    }

    public function test_confirmar_entrada_sigue_requiriendo_lineas_validas_si_corresponde(): void
    {
        $this->seed(RoleSeeder::class);
        config(['services.openai.receipt_enabled' => true]);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'action' => 'create_and_extract_ai',
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-AI-NO-LINES-CONFIRM',
                'lines' => [],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-AI-NO-LINES-CONFIRM')->firstOrFail();

        $this->actingAs($user)
            ->from(route('goods-receipts.show', $receipt))
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt))
            ->assertSessionHasErrors('goods_receipt');

        $this->assertDatabaseMissing('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
        ]);
    }

    public function test_confirming_goods_receipt_generates_one_aggregated_stock_batch_and_prevents_duplicates(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-2026-002',
                'received_at' => '2026-06-26',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-CONF-001',
                        'description' => 'Producto confirmado',
                        'lot' => 'LOT-CF1',
                        'quantity_units' => 2500,
                        'units_per_pallet' => 1000,
                        'pallet_count' => 0,
                        'pico_units' => '',
                        'location_id' => $location->id,
                        'notes' => 'Linea con stock',
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-2026-002')->firstOrFail();

        $this->actingAs($user)
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $receipt->refresh();

        $this->assertSame(GoodsReceipt::STATUS_CONFIRMED, $receipt->status);
        $this->assertNotNull($receipt->confirmed_at);
        $this->assertSame($user->id, $receipt->confirmed_by);
        $this->assertDatabaseCount('stock_pallets', 1);
        $this->assertDatabaseHas('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
            'quantity_units' => 2500,
            'units_per_pallet' => 1000,
            'full_pallets' => 2,
            'peaks_count' => 1,
            'peak_1' => 500,
            'location_id' => $location->id,
            'lot' => 'LOT-CF1',
            'status' => 'available',
            'active' => true,
            'pallet_code' => null,
        ]);
        $this->assertDatabaseHas('items', [
            'client_id' => $client->id,
            'sku' => 'SKU-CONF-001',
            'lot_key' => '',
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'client_id' => $client->id,
            'movement_type' => InventoryMovement::RECEIPT,
            'source_id' => $receipt->id,
            'units_delta' => 2500,
        ]);

        $this->actingAs($user)
            ->from(route('goods-receipts.show', $receipt))
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt))
            ->assertSessionHasErrors('goods_receipt');

        $this->assertDatabaseCount('stock_pallets', 1);
        $this->assertSame(1, InventoryMovement::query()->where('source_id', $receipt->id)->where('movement_type', InventoryMovement::RECEIPT)->count());
    }

    public function test_confirmed_goods_receipt_status_is_visible_and_stock_page_reflects_it(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$receipt] = $this->createConfirmedReceipt($user, 'SKU-STOCK-001');

        $this->actingAs($user)
            ->get(route('goods-receipts.show', $receipt))
            ->assertOk()
            ->assertSee('Confirmada')
            ->assertSee('SKU-STOCK-001');

        $this->actingAs($user)
            ->get(route('stock.index'))
            ->assertOk()
            ->assertSee('SKU-STOCK-001')
            ->assertSee('LOT-STK')
            ->assertSee('26/06/2026');
    }

    public function test_confirming_70000_units_with_1080_units_per_pallet_generates_one_batch_with_64_full_pallets_and_one_peak_of_880(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA0001',
            'description' => 'Caja confirmada',
            'lot' => 'LOT-C700',
            'lot_key' => 'LOT-C700',
            'units_per_pallet' => 1080,
        ]);

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-CONF-1080',
                'received_at' => '2026-06-26',
                'lines' => [
                    [
                        'item_id' => $item->id,
                        'sku' => '',
                        'description' => '',
                        'lot' => 'LOTE 1',
                        'quantity_units' => 70000,
                        'units_per_pallet' => '',
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-CONF-1080')->firstOrFail();

        $this->actingAs($user)
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $this->assertDatabaseCount('stock_pallets', 1);
        $this->assertSame(1, $receipt->fresh()->stockPallets()->count());
        $this->assertSame(64, $receipt->lines()->firstOrFail()->fresh()->pallet_count);
        $this->assertSame(880, $receipt->lines()->firstOrFail()->fresh()->pico_units);
        $this->assertDatabaseHas('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
            'quantity_units' => 70000,
            'units_per_pallet' => 1080,
            'full_pallets' => 64,
            'peaks_count' => 1,
            'peak_1' => 880,
            'location_id' => $location->id,
            'lot' => 'LOTE 1',
            'active' => true,
            'pallet_code' => null,
        ]);
    }

    public function test_entrada_borrador_no_suma_stock(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-DRAFT-NO-STOCK',
                'received_at' => '2026-07-04',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-DRAFT-001',
                        'description' => 'Borrador sin stock',
                        'lot' => 'LOT-DRAFT',
                        'quantity_units' => 1200,
                        'units_per_pallet' => 600,
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-DRAFT-NO-STOCK')->firstOrFail();

        $this->assertSame(GoodsReceipt::STATUS_DRAFT, $receipt->status);
        $this->assertNull($receipt->stock_applied_at);
        $this->assertDatabaseMissing('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
        ]);
    }

    public function test_confirmar_entrada_suma_stock_y_marca_stock_aplicado(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-STOCK-APPLY-001',
                'received_at' => '2026-07-04',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-STOCK-APPLY',
                        'description' => 'Entrada con stock aplicado',
                        'lot' => 'LOT-APPLY',
                        'quantity_units' => 1800,
                        'units_per_pallet' => 600,
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-STOCK-APPLY-001')->firstOrFail();

        $this->actingAs($user)
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt))
            ->assertSessionHas('status', 'Entrada confirmada y stock actualizado correctamente.');

        $receipt->refresh();

        $this->assertSame(GoodsReceipt::STATUS_CONFIRMED, $receipt->status);
        $this->assertNotNull($receipt->stock_applied_at);
        $this->assertSame($user->id, $receipt->stock_applied_by);
        $this->assertDatabaseHas('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
            'client_id' => $client->id,
            'lot' => 'LOT-APPLY',
            'quantity_units' => 1800,
            'full_pallets' => 3,
            'location_id' => $location->id,
        ]);
    }

    public function test_confirmar_entrada_no_suma_dos_veces(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-IDEMP-001',
                'received_at' => '2026-07-04',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-IDEMP-001',
                        'description' => 'Entrada idempotente',
                        'lot' => 'LOT-IDEMP',
                        'quantity_units' => 2500,
                        'units_per_pallet' => 1000,
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-IDEMP-001')->firstOrFail();

        $this->actingAs($user)
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $firstAppliedAt = $receipt->fresh()->stock_applied_at;

        $this->actingAs($user)
            ->from(route('goods-receipts.show', $receipt))
            ->patch(route('goods-receipts.confirm', $receipt->fresh()))
            ->assertRedirect(route('goods-receipts.show', $receipt))
            ->assertSessionHasErrors('goods_receipt');

        $this->assertDatabaseCount('stock_pallets', 1);
        $this->assertEquals($firstAppliedAt, $receipt->fresh()->stock_applied_at);
        $this->assertDatabaseHas('stock_pallets', [
            'quantity_units' => 2500,
            'full_pallets' => 2,
            'peak_1' => 500,
        ]);
        $this->assertSame(1, InventoryMovement::query()->where('source_id', $receipt->id)->where('movement_type', InventoryMovement::RECEIPT)->count());
    }

    public function test_entrada_suma_stock_en_cliente_correcto(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$clientA, $supplierA, $location] = $this->makeReceiptContext();
        [$clientB] = $this->makeReceiptContext();

        Item::factory()->create([
            'client_id' => $clientA->id,
            'sku' => 'SKU-CLIENTE',
            'description' => 'Cliente A',
            'units_per_pallet' => 500,
        ]);
        Item::factory()->create([
            'client_id' => $clientB->id,
            'sku' => 'SKU-CLIENTE',
            'description' => 'Cliente B',
            'units_per_pallet' => 500,
        ]);

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $clientA->id,
                'supplier_id' => $supplierA->id,
                'receipt_number' => 'ALB-CLIENT-A',
                'received_at' => '2026-07-04',
                'lines' => [
                    [
                        'item_id' => '',
                        'sku' => 'SKU-CLIENTE',
                        'description' => 'Cliente A',
                        'lot' => 'LOT-CLIENT-A',
                        'quantity_units' => 1000,
                        'units_per_pallet' => 500,
                        'pallet_count' => '',
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-CLIENT-A')->firstOrFail();

        $this->actingAs($user)
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $this->assertDatabaseHas('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
            'client_id' => $clientA->id,
            'lot' => 'LOT-CLIENT-A',
            'quantity_units' => 1000,
        ]);

        $this->assertDatabaseMissing('stock_pallets', [
            'client_id' => $clientB->id,
            'goods_receipt_id' => $receipt->id,
        ]);
    }

    public function test_entrada_crea_partida_si_no_existe(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'SKU-CREATE-BATCH',
            'description' => 'Nueva partida',
            'units_per_pallet' => 1000,
        ]);

        $receipt = GoodsReceipt::factory()->create([
            'client_id' => $client->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'ALB-CREATE-BATCH',
            'created_by' => $user->id,
            'received_at' => '2026-07-04',
        ]);
        GoodsReceiptLine::factory()->create([
            'goods_receipt_id' => $receipt->id,
            'item_id' => $item->id,
            'sku' => $item->sku,
            'description' => $item->description,
            'lot' => 'LOT-CREATE',
            'quantity_units' => 1000,
            'units_per_pallet' => 1000,
            'pallet_count' => 1,
            'pico_units' => null,
            'location_id' => $location->id,
        ]);

        $this->actingAs($user)
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $this->assertDatabaseHas('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
            'item_id' => $item->id,
            'lot' => 'LOT-CREATE',
            'location_id' => $location->id,
            'quantity_units' => 1000,
        ]);
    }

    public function test_entrada_actualiza_partida_existente_si_coincide_item_lote_ubicacion(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'SKU-MERGE-001',
            'description' => 'Partida acumulable',
            'units_per_pallet' => 1000,
        ]);

        $existingBatch = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'goods_receipt_id' => null,
            'location_id' => $location->id,
            'location_text' => $location->code,
            'lot' => 'LOT-MERGE',
            'quantity_units' => 1500,
            'units_per_pallet' => 1000,
            'full_pallets' => 1,
            'peaks_count' => 1,
            'peak_1' => 500,
            'peak_2' => 0,
            'peak_3' => 0,
            'peak_4' => 0,
            'peak_5' => 0,
            'peak_6' => 0,
            'peak_7' => 0,
            'peak_8' => 0,
            'peak_9' => 0,
            'peak_10' => 0,
            'status' => StockPallet::STATUS_AVAILABLE,
            'active' => true,
        ]);

        $receipt = GoodsReceipt::factory()->create([
            'client_id' => $client->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'ALB-MERGE-001',
            'created_by' => $user->id,
            'received_at' => '2026-07-04',
        ]);
        GoodsReceiptLine::factory()->create([
            'goods_receipt_id' => $receipt->id,
            'item_id' => $item->id,
            'sku' => $item->sku,
            'description' => $item->description,
            'lot' => 'LOT-MERGE',
            'quantity_units' => 1000,
            'units_per_pallet' => 1000,
            'pallet_count' => 1,
            'pico_units' => null,
            'location_id' => $location->id,
        ]);

        $this->actingAs($user)
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $existingBatch->refresh();

        $this->assertSame(2500, $existingBatch->quantity_units);
        $this->assertSame(2, $existingBatch->full_pallets);
        $this->assertSame(1, $existingBatch->peaks_count);
        $this->assertSame(500, $existingBatch->peak_1);
        $this->assertSame($receipt->id, $existingBatch->goods_receipt_id);
        $this->assertDatabaseCount('stock_pallets', 1);
    }

    public function test_entrada_sin_lote_reutiliza_partida_no_lote_existente(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'SKU-NO-LOTE-MERGE',
            'description' => 'Partida sin lote acumulable',
            'units_per_pallet' => 1000,
        ]);

        $existingBatch = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'goods_receipt_id' => null,
            'location_id' => $location->id,
            'location_text' => $location->code,
            'lot' => 'NO LOTE',
            'quantity_units' => 1500,
            'units_per_pallet' => 1000,
            'peak_1' => 500,
            'status' => StockPallet::STATUS_AVAILABLE,
            'stock_category' => StockPallet::CATEGORY_IN_USE,
            'active' => true,
        ]);

        $receipt = GoodsReceipt::factory()->create([
            'client_id' => $client->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'ALB-NO-LOTE-MERGE',
            'created_by' => $user->id,
            'received_at' => '2026-07-04',
        ]);
        GoodsReceiptLine::factory()->create([
            'goods_receipt_id' => $receipt->id,
            'item_id' => $item->id,
            'sku' => $item->sku,
            'description' => $item->description,
            'lot' => 'Sin Lote',
            'quantity_units' => 1000,
            'units_per_pallet' => 1000,
            'pallet_count' => 1,
            'pico_units' => null,
            'location_id' => $location->id,
        ]);

        $this->actingAs($user)
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $existingBatch->refresh();

        $this->assertSame('NO LOTE', $existingBatch->lot);
        $this->assertSame(2500, $existingBatch->quantity_units);
        $this->assertSame(2, $existingBatch->full_pallets);
        $this->assertSame(1, $existingBatch->peaks_count);
        $this->assertSame(500, $existingBatch->peak_1);
        $this->assertDatabaseCount('stock_pallets', 1);
    }

    public function test_entrada_sin_lote_no_mezcla_ubicaciones_distintas(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();
        $otherLocation = Location::factory()->create([
            'warehouse_id' => $location->warehouse_id,
            'code' => 'C9',
        ]);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'SKU-NO-LOTE-LOC',
            'description' => 'Partida sin lote por ubicacion',
            'units_per_pallet' => 1000,
        ]);

        StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'goods_receipt_id' => null,
            'location_id' => $location->id,
            'location_text' => $location->code,
            'lot' => 'NO LOTE',
            'quantity_units' => 1000,
            'units_per_pallet' => 1000,
            'status' => StockPallet::STATUS_AVAILABLE,
            'stock_category' => StockPallet::CATEGORY_IN_USE,
            'active' => true,
        ]);

        $receipt = GoodsReceipt::factory()->create([
            'client_id' => $client->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'ALB-NO-LOTE-LOC',
            'created_by' => $user->id,
            'received_at' => '2026-07-04',
        ]);
        GoodsReceiptLine::factory()->create([
            'goods_receipt_id' => $receipt->id,
            'item_id' => $item->id,
            'sku' => $item->sku,
            'description' => $item->description,
            'lot' => '',
            'quantity_units' => 1000,
            'units_per_pallet' => 1000,
            'pallet_count' => 1,
            'pico_units' => null,
            'location_id' => $otherLocation->id,
        ]);

        $this->actingAs($user)
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $this->assertDatabaseCount('stock_pallets', 2);
        $this->assertDatabaseHas('stock_pallets', [
            'item_id' => $item->id,
            'location_id' => $location->id,
            'lot' => 'NO LOTE',
            'quantity_units' => 1000,
        ]);
        $this->assertDatabaseHas('stock_pallets', [
            'item_id' => $item->id,
            'location_id' => $otherLocation->id,
            'lot' => 'NO LOTE',
            'quantity_units' => 1000,
        ]);
    }

    public function test_entrada_bobinas_100_con_dos_lineas_y_ubicaciones_genera_dos_partidas(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();
        $otherLocation = Location::factory()->create([
            'warehouse_id' => $location->warehouse_id,
            'code' => 'ENT-B-02',
        ]);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'BOBINAS-100',
            'description' => 'Bobinas 100',
            'units_per_pallet' => 100,
        ]);

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-BOBINAS-100',
                'received_at' => '2026-07-29',
                'lines' => [
                    [
                        'item_id' => $item->id,
                        'sku' => '',
                        'description' => '',
                        'lot' => 'BOB-100',
                        'quantity_units' => '',
                        'units_per_pallet' => 100,
                        'pallet_count' => 11,
                        'pico_units' => '',
                        'location_id' => $location->id,
                    ],
                    [
                        'item_id' => $item->id,
                        'sku' => '',
                        'description' => '',
                        'lot' => 'BOB-100',
                        'quantity_units' => '',
                        'units_per_pallet' => 100,
                        'pallet_count' => 10,
                        'pico_units' => '',
                        'location_id' => $otherLocation->id,
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()
            ->where('receipt_number', 'ALB-BOBINAS-100')
            ->firstOrFail();

        $this->assertSame(2, $receipt->lines()->count());

        $this->actingAs($user)
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $batches = StockPallet::query()
            ->where('goods_receipt_id', $receipt->id)
            ->where('item_id', $item->id)
            ->get()
            ->keyBy('location_id');

        $this->assertSame(2, $batches->count());
        $this->assertSame(1100, $batches[$location->id]->quantity_units);
        $this->assertSame(11, $batches[$location->id]->full_pallets);
        $this->assertSame('11.00', (string) $batches[$location->id]->warehouse_pallets);
        $this->assertSame(1000, $batches[$otherLocation->id]->quantity_units);
        $this->assertSame(10, $batches[$otherLocation->id]->full_pallets);
        $this->assertSame('10.00', (string) $batches[$otherLocation->id]->warehouse_pallets);

        $movementDeltas = InventoryMovement::query()
            ->where('source_type', $receipt->getMorphClass())
            ->where('source_id', $receipt->id)
            ->where('movement_type', InventoryMovement::RECEIPT)
            ->pluck('warehouse_pallets_delta')
            ->map(fn ($delta): string => (string) $delta)
            ->all();

        $this->assertEqualsCanonicalizing(['11.00', '10.00'], $movementDeltas);
    }

    public function test_friesland_receipt_with_two_items_and_no_location_reaches_stock_after_confirmed_edit(): void
    {
        $this->seed(RoleSeeder::class);

        $warehouseUser = $this->makeUserWithRole(Role::ALMACEN);
        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        [$client, $supplier, $location] = $this->makeReceiptContext();
        $client->update(['code' => 'FRIESLAND', 'name' => 'FRIESLAND']);
        $supplier->update(['name' => 'SMURFIT']);

        $firstItem = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA32',
            'description' => 'CAJA32',
            'units_per_pallet' => 700,
        ]);
        $secondItem = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA0075',
            'description' => 'CAJA EXPOSITORA RALLADO 400GR 10U',
            'units_per_pallet' => 700,
        ]);

        $this->actingAs($warehouseUser)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => '763863',
                'received_at' => '2026-07-31',
                'lines' => [
                    [
                        'item_id' => $firstItem->id,
                        'lot' => 'NO LOTE',
                        'quantity_units' => 3500,
                        'units_per_pallet' => 700,
                        'pallet_count' => 5,
                        'location_id' => null,
                    ],
                    [
                        'item_id' => $secondItem->id,
                        'lot' => 'NO LOTE',
                        'quantity_units' => 30100,
                        'units_per_pallet' => 700,
                        'pallet_count' => 43,
                        'location_id' => null,
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', '763863')->firstOrFail();

        $this->actingAs($warehouseUser)
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $receipt->refresh();
        $this->assertSame(GoodsReceipt::STATUS_CONFIRMED, $receipt->status);
        $this->assertSame(2, $receipt->lines()->count());
        $this->assertSame(2, $receipt->stockPallets()->count());
        $this->assertEqualsCanonicalizing([5, 43], $receipt->stockPallets()->pluck('full_pallets')->all());
        $this->assertSame(2, InventoryMovement::query()
            ->where('source_id', $receipt->id)
            ->where('movement_type', InventoryMovement::RECEIPT)
            ->count());

        $this->actingAs($superadmin)
            ->put(route('goods-receipts.update', $receipt), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => '763863',
                'received_at' => '2026-07-31',
                'lines' => $receipt->lines->map(fn (GoodsReceiptLine $line): array => [
                    'item_id' => $line->item_id,
                    'sku' => $line->sku,
                    'description' => $line->description,
                    'lot' => $line->lot,
                    'quantity_units' => $line->quantity_units,
                    'units_per_pallet' => $line->units_per_pallet,
                    'pallet_count' => $line->pallet_count,
                    'pico_units' => '',
                    'location_id' => $line->location_id,
                ])->all(),
            ])
            ->assertRedirect(route('goods-receipts.show', $receipt))
            ->assertSessionHas('status', 'Entrada confirmada actualizada. El stock se ha revertido y vuelto a aplicar con los datos nuevos.');

        $receipt->refresh();
        $this->assertSame(2, $receipt->stockPallets()->count());
        $this->assertDatabaseHas('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
            'item_id' => $secondItem->id,
            'quantity_units' => 30100,
            'full_pallets' => 43,
            'warehouse_pallets' => 43,
            'location_id' => null,
        ]);

        $this->actingAs($superadmin)
            ->get(route('stock.index', ['client_id' => $client->id]))
            ->assertOk()
            ->assertSee('CAJA32')
            ->assertSee('CAJA0075')
            ->assertSee('30.100')
            ->assertSee('43');

        $overview = app(StockOverviewBuilder::class)->build($superadmin, ['client_id' => $client->id]);
        $this->assertSame(33600, $overview['summary']['total_units']);
        $this->assertSame(48.0, $overview['summary']['total_warehouse_pallets']);
    }

    public function test_confirmed_receipt_without_stock_tracking_applies_stock_when_edited(): void
    {
        $this->seed(RoleSeeder::class);

        $warehouseUser = $this->makeUserWithRole(Role::ALMACEN);
        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        [$client, $supplier, $location] = $this->makeReceiptContext();
        $firstItem = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA0031-LEGACY',
            'description' => 'CAJA0031',
            'units_per_pallet' => 700,
        ]);
        $secondItem = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA0075-LEGACY',
            'description' => 'CAJA0075',
            'units_per_pallet' => 700,
        ]);

        $this->actingAs($warehouseUser)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-CONFIRMED-LEGACY',
                'received_at' => '2026-07-31',
                'lines' => [
                    [
                        'item_id' => $firstItem->id,
                        'lot' => 'NO LOTE',
                        'quantity_units' => 3500,
                        'units_per_pallet' => 700,
                        'pallet_count' => 5,
                        'location_id' => $location->id,
                    ],
                    [
                        'item_id' => $secondItem->id,
                        'lot' => 'NO LOTE',
                        'quantity_units' => 30100,
                        'units_per_pallet' => 700,
                        'pallet_count' => 43,
                        'location_id' => null,
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-CONFIRMED-LEGACY')->firstOrFail();
        DB::table('goods_receipts')->where('id', $receipt->id)->update([
            'status' => GoodsReceipt::STATUS_CONFIRMED,
            'confirmed_by' => $warehouseUser->id,
            'confirmed_at' => now(),
            'stock_applied_at' => null,
            'stock_applied_by' => null,
        ]);
        $receipt->refresh();

        $this->assertSame(GoodsReceipt::STATUS_CONFIRMED, $receipt->status);
        $this->assertNull($receipt->stock_applied_at);
        $this->assertDatabaseCount('stock_pallets', 0);

        $this->actingAs($superadmin)
            ->put(route('goods-receipts.update', $receipt), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-CONFIRMED-LEGACY',
                'received_at' => '2026-07-31',
                'lines' => $receipt->lines->map(fn (GoodsReceiptLine $line): array => [
                    'item_id' => $line->item_id,
                    'sku' => $line->sku,
                    'description' => $line->description,
                    'lot' => $line->lot,
                    'quantity_units' => $line->quantity_units,
                    'units_per_pallet' => $line->units_per_pallet,
                    'pallet_count' => $line->pallet_count,
                    'pico_units' => '',
                    'location_id' => $line->location_id,
                ])->all(),
            ])
            ->assertRedirect(route('goods-receipts.show', $receipt))
            ->assertSessionHas('status', 'Entrada confirmada actualizada. El stock se ha aplicado correctamente.');

        $receipt->refresh();
        $this->assertNotNull($receipt->stock_applied_at);
        $this->assertSame(2, $receipt->stockPallets()->count());
        $this->assertDatabaseHas('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
            'item_id' => $secondItem->id,
            'quantity_units' => 30100,
            'full_pallets' => 43,
            'warehouse_pallets' => 43,
            'location_id' => null,
        ]);
    }

    public function test_new_receipt_adds_pallets_when_merging_existing_friesland_stock(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier] = $this->makeReceiptContext();
        $client->update(['code' => 'FRIESLAND', 'name' => 'FRIESLAND']);

        $firstItem = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA0075-MERGE',
            'description' => 'CAJA0075',
            'units_per_pallet' => 700,
        ]);
        $secondItem = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA32-MERGE',
            'description' => 'CAJA32',
            'units_per_pallet' => 700,
        ]);

        foreach ([$firstItem, $secondItem] as $item) {
            StockPallet::factory()->create([
                'client_id' => $client->id,
                'item_id' => $item->id,
                'goods_receipt_id' => null,
                'location_id' => null,
                'location_text' => null,
                'lot' => 'NO LOTE',
                'quantity_units' => 700,
                'units_per_pallet' => 700,
                'full_pallets' => 1,
                'peaks_count' => 0,
                'warehouse_pallets' => 1,
                'stock_category' => StockPallet::CATEGORY_IN_USE,
                'active' => true,
            ]);
        }

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-FRIESLAND-MERGE',
                'received_at' => '2026-07-31',
                'lines' => [
                    [
                        'item_id' => $firstItem->id,
                        'lot' => 'NO LOTE',
                        'quantity_units' => 30100,
                        'units_per_pallet' => 700,
                        'pallet_count' => 43,
                        'location_id' => null,
                    ],
                    [
                        'item_id' => $secondItem->id,
                        'lot' => 'NO LOTE',
                        'quantity_units' => 3500,
                        'units_per_pallet' => 700,
                        'pallet_count' => 5,
                        'location_id' => null,
                    ],
                ],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-FRIESLAND-MERGE')->firstOrFail();

        $this->actingAs($user)
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $overview = app(StockOverviewBuilder::class)->build($user, ['client_id' => $client->id]);
        $this->assertSame(33600 + 1400, $overview['summary']['total_units']);
        $this->assertSame(50.0, $overview['summary']['total_warehouse_pallets']);
        $this->assertDatabaseHas('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
            'item_id' => $firstItem->id,
            'quantity_units' => 30800,
            'warehouse_pallets' => 44,
        ]);
        $this->assertDatabaseHas('stock_pallets', [
            'goods_receipt_id' => $receipt->id,
            'item_id' => $secondItem->id,
            'quantity_units' => 4200,
            'warehouse_pallets' => 6,
        ]);
    }

    public function test_new_receipt_consolidates_compatible_historical_batches_before_applying(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier] = $this->makeReceiptContext();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'SKU-HISTORICAL-DUPLICATES',
            'units_per_pallet' => 1000,
        ]);
        $oldReceiptA = GoodsReceipt::factory()->create(['client_id' => $client->id, 'supplier_id' => $supplier->id]);
        $oldReceiptB = GoodsReceipt::factory()->create(['client_id' => $client->id, 'supplier_id' => $supplier->id]);

        $firstDuplicate = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'goods_receipt_id' => $oldReceiptA->id,
            'lot' => 'NO LOTE',
            'location_id' => null,
            'location_text' => null,
            'quantity_units' => 1000,
            'units_per_pallet' => 1000,
            'full_pallets' => 1,
            'peaks_count' => 0,
            'peak_1' => 0,
            'warehouse_pallets' => 1,
            'pallet_code' => 'HIST-1',
            'stock_category' => StockPallet::CATEGORY_IN_USE,
            'status' => StockPallet::STATUS_AVAILABLE,
        ]);
        $secondDuplicate = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'goods_receipt_id' => $oldReceiptB->id,
            'lot' => 'Sin Lote',
            'location_id' => null,
            'location_text' => null,
            'quantity_units' => 500,
            'units_per_pallet' => 1000,
            'full_pallets' => 0,
            'peaks_count' => 1,
            'peak_1' => 500,
            'warehouse_pallets' => 1,
            'pallet_code' => 'HIST-2',
            'stock_category' => StockPallet::CATEGORY_IN_USE,
            'status' => StockPallet::STATUS_AVAILABLE,
        ]);

        $this->actingAs($user)
            ->post(route('goods-receipts.store'), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => 'ALB-HISTORICAL-DUPLICATES',
                'received_at' => '2026-07-31',
                'lines' => [[
                    'item_id' => $item->id,
                    'lot' => 'NO LOTE',
                    'quantity_units' => 1000,
                    'units_per_pallet' => 1000,
                    'pallet_count' => 1,
                    'location_id' => null,
                ]],
            ])
            ->assertRedirect();

        $receipt = GoodsReceipt::query()->where('receipt_number', 'ALB-HISTORICAL-DUPLICATES')->firstOrFail();

        $this->actingAs($user)
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        $this->assertSame(1, StockPallet::query()
            ->where('item_id', $item->id)
            ->where('active', true)
            ->count());
        $active = StockPallet::query()->where('item_id', $item->id)->where('active', true)->firstOrFail();
        $this->assertSame($firstDuplicate->id, $active->id);
        $this->assertSame(2500, (int) $active->quantity_units);
        $this->assertSame(3.0, (float) $active->warehouse_pallets);
        $this->assertSame(1, (int) $active->peaks_count);
        $this->assertSame(500, (int) $active->peak_1);
        $this->assertFalse((bool) $secondDuplicate->fresh()->active);
        $this->assertDatabaseHas('inventory_movements', [
            'source_id' => $receipt->id,
            'stock_pallet_id' => $active->id,
            'movement_type' => InventoryMovement::RECEIPT,
            'units_delta' => 1000,
        ]);
    }

    public function test_repeated_http_receipts_consolidate_same_friesland_stock_and_keep_traceability(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        $superadmin = $this->makeUserWithRole(Role::SUPERADMIN);
        [$client, $supplier] = $this->makeReceiptContext();
        $client->update(['code' => 'FRIESLAND', 'name' => 'FRIESLAND']);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'CAJA0031',
            'description' => 'CAJA 0031',
            'units_per_pallet' => 700,
        ]);

        $confirmReceipt = function (string $receiptNumber, array $line) use ($user, $client, $supplier): GoodsReceipt {
            $this->actingAs($user)
                ->post(route('goods-receipts.store'), [
                    'client_id' => $client->id,
                    'supplier_id' => $supplier->id,
                    'receipt_number' => $receiptNumber,
                    'received_at' => '2026-07-31',
                    'lines' => [$line],
                ])
                ->assertRedirect();

            $receipt = GoodsReceipt::query()->where('receipt_number', $receiptNumber)->firstOrFail();

            $this->actingAs($user)
                ->patch(route('goods-receipts.confirm', $receipt))
                ->assertRedirect(route('goods-receipts.show', $receipt));

            return $receipt->fresh(['lines']);
        };

        $firstReceipt = $confirmReceipt('ALB-CAJA0031-1', [
            'item_id' => $item->id,
            'lot' => 'NO LOTE',
            'quantity_units' => 44800,
            'units_per_pallet' => 700,
            'pallet_count' => 64,
            'pico_units' => '',
            'location_id' => null,
        ]);
        $secondReceipt = $confirmReceipt('ALB-CAJA0031-2', [
            'item_id' => $item->id,
            'lot' => 'NO LOTE',
            'quantity_units' => 291000,
            'units_per_pallet' => 700,
            'pallet_count' => 415,
            'pico_units' => 500,
            'location_id' => null,
        ]);
        $thirdReceipt = $confirmReceipt('ALB-CAJA0031-3', [
            'item_id' => $item->id,
            'lot' => 'Sin Lote',
            'quantity_units' => 46200,
            'units_per_pallet' => 700,
            'pallet_count' => 66,
            'pico_units' => '',
            'location_id' => null,
        ]);

        $stockRows = StockPallet::query()
            ->where('client_id', $client->id)
            ->where('item_id', $item->id)
            ->where('active', true)
            ->get();

        $this->assertCount(1, $stockRows);
        $this->assertSame(382000, (int) $stockRows->first()->quantity_units);
        $this->assertSame(546.0, (float) $stockRows->first()->warehouse_pallets);
        $this->assertSame(1, (int) $stockRows->first()->peaks_count);
        $this->assertSame(500, (int) $stockRows->first()->peak_1);
        $this->assertSame(3, InventoryMovement::query()
            ->where('movement_type', InventoryMovement::RECEIPT)
            ->whereIn('source_id', [$firstReceipt->id, $secondReceipt->id, $thirdReceipt->id])
            ->count());

        $overview = app(StockOverviewBuilder::class)->build($superadmin, [
            'client_id' => $client->id,
            'item_id' => $item->id,
        ]);
        $this->assertCount(1, $overview['rows']);
        $this->assertSame(382000, $overview['summary']['total_units']);
        $this->assertSame(546.0, $overview['summary']['total_warehouse_pallets']);

        $secondLine = $secondReceipt->lines->first();

        $this->actingAs($superadmin)
            ->put(route('goods-receipts.update', $secondReceipt), [
                'client_id' => $client->id,
                'supplier_id' => $supplier->id,
                'receipt_number' => $secondReceipt->receipt_number,
                'received_at' => '2026-07-31',
                'lines' => [[
                    'item_id' => $item->id,
                    'sku' => $item->sku,
                    'description' => $item->description,
                    'lot' => 'NO LOTE',
                    'quantity_units' => 292000,
                    'units_per_pallet' => 700,
                    'pallet_count' => 417,
                    'pico_units' => 100,
                    'location_id' => null,
                ]],
            ])
            ->assertRedirect(route('goods-receipts.show', $secondReceipt));

        $stock = $stockRows->first()->fresh();
        $this->assertSame(383000, (int) $stock->quantity_units);
        $this->assertSame(548.0, (float) $stock->warehouse_pallets);
        $this->assertSame(1, (int) $stock->peaks_count);
        $this->assertSame(100, (int) $stock->peak_1);
        $this->assertSame(1, StockPallet::query()
            ->where('client_id', $client->id)
            ->where('item_id', $item->id)
            ->where('active', true)
            ->count());
        $this->assertNotNull($secondLine);
    }

    public function test_receipt_consolidation_keeps_lot_location_status_and_category_separate(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);
        [$client, $supplier, $location] = $this->makeReceiptContext();
        $otherLocation = Location::factory()->create([
            'warehouse_id' => $location->warehouse_id,
            'code' => 'B2-02',
        ]);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'SKU-CANONICAL-IDENTITY',
            'units_per_pallet' => 700,
        ]);

        StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'lot' => 'LOT-A',
            'location_id' => $location->id,
            'quantity_units' => 700,
            'units_per_pallet' => 700,
            'stock_category' => StockPallet::CATEGORY_MISC,
            'status' => StockPallet::STATUS_AVAILABLE,
        ]);
        StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'lot' => 'LOT-A',
            'location_id' => $location->id,
            'quantity_units' => 700,
            'units_per_pallet' => 700,
            'stock_category' => StockPallet::CATEGORY_IN_USE,
            'status' => StockPallet::STATUS_BLOCKED,
        ]);

        foreach ([
            ['number' => 'ALB-IDENTITY-A', 'lot' => 'LOT-A', 'location_id' => $location->id],
            ['number' => 'ALB-IDENTITY-B', 'lot' => 'LOT-B', 'location_id' => $location->id],
            ['number' => 'ALB-IDENTITY-C', 'lot' => 'LOT-A', 'location_id' => $otherLocation->id],
        ] as $entry) {
            $this->actingAs($user)
                ->post(route('goods-receipts.store'), [
                    'client_id' => $client->id,
                    'supplier_id' => $supplier->id,
                    'receipt_number' => $entry['number'],
                    'received_at' => '2026-07-31',
                    'lines' => [[
                        'item_id' => $item->id,
                        'lot' => $entry['lot'],
                        'quantity_units' => 700,
                        'units_per_pallet' => 700,
                        'pallet_count' => 1,
                        'location_id' => $entry['location_id'],
                    ]],
                ])
                ->assertRedirect();

            $receipt = GoodsReceipt::query()->where('receipt_number', $entry['number'])->firstOrFail();

            $this->actingAs($user)
                ->patch(route('goods-receipts.confirm', $receipt))
                ->assertRedirect(route('goods-receipts.show', $receipt));
        }

        $this->assertSame(3, StockPallet::query()
            ->where('item_id', $item->id)
            ->where('lot', 'LOT-A')
            ->where('location_id', $location->id)
            ->where('active', true)
            ->count());
        $this->assertSame(1, StockPallet::query()
            ->where('item_id', $item->id)
            ->where('lot', 'LOT-B')
            ->where('location_id', $location->id)
            ->where('active', true)
            ->count());
        $this->assertSame(1, StockPallet::query()
            ->where('item_id', $item->id)
            ->where('lot', 'LOT-A')
            ->where('location_id', $otherLocation->id)
            ->where('active', true)
            ->count());
    }

    public function test_autocomplete_entrada_renderiza_sin_mojibake_y_con_contenedor_visible(): void
    {
        $this->seed(RoleSeeder::class);

        $user = $this->makeUserWithRole(Role::ALMACEN);

        $this->actingAs($user)
            ->get(route('goods-receipts.create'))
            ->assertOk()
            ->assertSee('Nueva entrada de mercancía')
            ->assertSee('data-receipt-supplier-picker', false)
            ->assertSee('data-autocomplete-floating="fixed"', false)
            ->assertSee('goods-receipt-line-picker', false)
            ->assertDontSee('AÃ±adir')
            ->assertDontSee('mercancÃ­a');
    }

    public function test_flujo_entrada_sigue_funcionando_para_superadmin_almacen_administracion(): void
    {
        $this->seed(RoleSeeder::class);

        foreach ([Role::SUPERADMIN, Role::ADMINISTRACION, Role::ALMACEN] as $roleSlug) {
            $user = $this->makeUserWithRole($roleSlug);

            $this->actingAs($user)
                ->get(route('goods-receipts.create'))
                ->assertOk()
                ->assertSee('Nueva entrada de mercancía')
                ->assertSee('Crear borrador y continuar');
        }
    }

    private function createDraftReceipt(User $user): GoodsReceipt
    {
        [$client, $supplier] = $this->makeReceiptContext();

        return GoodsReceipt::query()->create([
            'client_id' => $client->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'ALB-DOC-001',
            'external_document_number' => 'DOC-001',
            'status' => GoodsReceipt::STATUS_DRAFT,
            'received_at' => '2026-06-26',
            'notes' => 'Pendiente de documento',
            'created_by' => $user->id,
        ]);
    }

    private function attachStoredDocument(GoodsReceipt $receipt, string $filename = 'albaran.pdf'): GoodsReceipt
    {
        $path = 'goods-receipts/'.$receipt->id.'-'.$filename;

        Storage::disk('local')->put($path, 'contenido de prueba');

        $receipt->update([
            'document_path' => $path,
            'document_original_name' => $filename,
            'document_mime' => 'application/pdf',
            'ai_status' => GoodsReceipt::AI_STATUS_PENDING,
            'ai_extracted_data' => null,
            'ai_error' => null,
        ]);

        return $receipt->fresh();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function sampleAiProposal(array $overrides = []): array
    {
        return array_replace_recursive([
            'supplier_name' => 'PROVEEDOR IA DEMO',
            'delivery_note_number' => 'ALB-IA-001',
            'received_date' => '2026-07-06',
            'confidence' => 0.86,
            'warnings' => [
                'Ubicacion no detectada. Revisar manualmente.',
            ],
            'lines' => [
                [
                    'sku' => 'IA-SKU-001',
                    'description' => 'Papel IA detectado',
                    'lot' => 'L202607',
                    'units_per_pallet' => 5000,
                    'total_units' => 25000,
                    'full_pallets' => 5,
                    'peak_units' => 0,
                    'confidence' => 0.91,
                    'warnings' => [],
                ],
            ],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $proposal
     * @return array<string, mixed>
     */
    private function proposalApplyPayload(GoodsReceipt $receipt, array $proposal): array
    {
        return [
            'supplier_id' => $receipt->supplier_id,
            'receipt_number' => $proposal['delivery_note_number'] ?? $receipt->receipt_number,
            'received_at' => $proposal['received_date'] ?? $receipt->received_at?->format('Y-m-d'),
            'lines' => collect($proposal['lines'] ?? [])
                ->map(fn (array $line): array => [
                    'item_id' => '',
                    'sku' => $line['sku'] ?? '',
                    'description' => $line['description'] ?? '',
                    'lot' => $line['lot'] ?? '',
                    'quantity_units' => $line['total_units'] ?? 0,
                    'units_per_pallet' => $line['units_per_pallet'] ?? '',
                    'pallet_count' => $line['full_pallets'] ?? 0,
                    'pico_units' => (($line['peak_units'] ?? 0) > 0) ? $line['peak_units'] : '',
                    'location_id' => '',
                ])
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function bindFakeAiExtractor(array $payload, ?string $failureMessage = null): void
    {
        app()->bind(GoodsReceiptAiExtractorInterface::class, function () use ($payload, $failureMessage) {
            return new class($payload, $failureMessage) implements GoodsReceiptAiExtractorInterface
            {
                /**
                 * @param  array<string, mixed>  $payload
                 */
                public function __construct(
                    private readonly array $payload,
                    private readonly ?string $failureMessage,
                ) {}

                public function extractFromDocument(GoodsReceipt $receipt): GoodsReceiptAiExtractionResult
                {
                    if ($this->failureMessage !== null) {
                        throw new RuntimeException($this->failureMessage);
                    }

                    return GoodsReceiptAiExtractionResult::fromArray($this->payload);
                }
            };
        });
    }

    /**
     * @return array{0: GoodsReceipt, 1: GoodsReceiptLine, 2: Location}
     */
    private function createConfirmedReceipt(User $user, string $sku): array
    {
        [$client, $supplier, $location] = $this->makeReceiptContext();

        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => $sku,
            'description' => 'Articulo ya catalogado',
            'lot' => 'LOT-STK',
            'lot_key' => 'LOT-STK',
            'units_per_pallet' => 1000,
        ]);

        $receipt = GoodsReceipt::query()->create([
            'client_id' => $client->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'ALB-STOCK-001',
            'status' => GoodsReceipt::STATUS_DRAFT,
            'received_at' => '2026-06-26',
            'created_by' => $user->id,
        ]);

        $line = GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $receipt->id,
            'item_id' => $item->id,
            'sku' => $sku,
            'description' => $item->description,
            'lot' => 'LOT-STK',
            'quantity_units' => 1500,
            'units_per_pallet' => 1000,
            'pallet_count' => 1,
            'pico_units' => 500,
            'location_id' => $location->id,
        ]);

        $this->actingAs($user)
            ->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect(route('goods-receipts.show', $receipt));

        return [$receipt->fresh(), $line->fresh(), $location];
    }

    /**
     * @return array{0: Client, 1: Supplier, 2: Location}
     */
    private function makeReceiptContext(): array
    {
        $client = Client::factory()->create();
        $supplier = Supplier::factory()->create([
            'client_id' => $client->id,
        ]);
        $warehouse = Warehouse::factory()->create([
            'client_id' => null,
            'code' => 'WH-ENT',
        ]);
        $location = Location::factory()->create([
            'warehouse_id' => $warehouse->id,
            'code' => 'ENT-A-01',
        ]);

        return [$client, $supplier, $location];
    }

    private function makeUserWithRole(string $roleSlug): User
    {
        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();

        return User::factory()->create([
            'role_id' => $role->id,
        ]);
    }
}
