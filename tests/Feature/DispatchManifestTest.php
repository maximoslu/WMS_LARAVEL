<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\DispatchManifest;
use App\Models\DispatchManifestUnit;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\ReceiptQuarantineCase;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Locations\Eligibility\RecordedLocationStock;
use App\Services\Pda\PdaIdentity;
use App\Services\Stock\LogisticUnits;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class DispatchManifestTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Warehouse $warehouse;

    private User $admin;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        Queue::fake();
        config(['deca.dispatch.enabled' => false]);
        $this->client = Client::factory()->create();
        $this->warehouse = Warehouse::factory()->for($this->client)->create(['code' => 'NAVE-U06']);
        $this->admin = $this->operatorWithRole(Role::ADMINISTRACION);
        $this->operator = $this->operatorWithRole(Role::ALMACEN);
    }

    public function test_global_read_view_is_independent_of_operating_scopes_and_does_not_grant_actions(): void
    {
        $manifest = $this->manifest('OM018-VISUAL');
        [$dispatch] = $this->prepared(1);
        $this->assign($manifest, $dispatch);
        OperationalTaskScope::query()->where('user_id', $this->admin->id)->update(['enabled' => false]);

        $url = route('dispatch-manifests.index', ['scope' => 'all', 'plate' => 'OM018', 'stage' => 'prepared']);
        $this->actingAs($this->admin)->get($url)->assertOk()
            ->assertSee($manifest->vehicle_plate)->assertSee($dispatch->dispatchNumber())->assertSee('Preparada');
        $this->get(route('dispatch-manifests.show', $manifest))->assertNotFound();
        $this->actingAs($this->operator)->get($url)->assertNotFound();
        $scopedAdmin = User::factory()->create(['role_id' => $this->admin->role_id, 'client_id' => $this->client->id]);
        $this->actingAs($scopedAdmin)->get($url)->assertNotFound();
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    #[DataProvider('stockPlacement')]
    public function test_complete_load_reuses_the_existing_dispatch_exactly_once_and_delivery_is_separate(bool $pendingPlacement): void
    {
        $this->travelTo(now()->setDate(2026, 12, 17));
        Storage::fake('local');
        config([
            'deca.dispatch.enabled' => true,
            'deca.dispatch.shipper_name' => 'Expedidor ficticio',
            'deca.dispatch.shipper_tax_id' => 'LAB-FISCAL',
            'deca.dispatch.shipper_address' => 'Dirección ficticia de expedidor',
            'deca.dispatch.origin' => 'Nave de prueba',
            'deca.public_base_url' => 'https://laboratorio.example.test',
        ]);
        [$record, $batch, $codes] = $this->prepared(1);
        if ($pendingPlacement) {
            $this->putInReception($batch);
        }
        $record->update(['delivery_address_override' => true, 'delivery_address_text' => 'Destino ficticio']);
        $manifest = $this->manifest('LAB-A1');
        $this->actingAs($this->admin)->get(route('dispatch-manifests.index'))->assertOk()
            ->assertSee($record->dispatchNumber())->assertSee('Pendiente de vehículo');
        $this->assign($manifest, $record);
        $this->assign($manifest, $record);
        $this->assertDatabaseCount('dispatch_manifest_shipments', 1);
        $this->assertDatabaseCount('dispatch_manifest_units', 1);
        $this->patchJson(route('dispatches.update-status', $record), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->postJson(route('dispatch-manifests.sign', $manifest), ['signed_name' => 'Firma ficticia', 'attestation' => '1'])
            ->assertUnprocessable()->assertJsonValidationErrors('signed_name');

        $this->loginPda();
        $scan = route('pda.dispatch-loading.scan', $manifest);
        $this->get(route('pda.dispatch-loading.index'))->assertOk()->assertSee('LAB-A1');
        $this->get(route('pda.dispatch-loading.show', $manifest))->assertOk()->assertSee('Verificar carga');
        $this->post($scan, ['code' => strtolower($codes[0])])->assertRedirect()->assertSessionHas('status', 'Lectura registrada.');
        $original = DispatchManifestUnit::query()->sole()->verified_at;
        $this->travel(2)->seconds();
        $this->post($scan, ['code' => $codes[0]])->assertRedirect()->assertSessionHas('status', 'Lectura ya registrada. El total no cambia.');
        $this->assertEquals($original, DispatchManifestUnit::query()->sole()->verified_at);
        $scanAudit = AuditLog::query()->where('event', 'dispatch_manifest_unit_scanned')->sole();
        $this->assertSame($this->operator->id, (int) $scanAudit->user_id);
        $this->assertSame($this->operator->name, $scanAudit->user_name);
        $this->assertSame($manifest->vehicle_plate, $scanAudit->metadata['vehicle_plate']);
        $sign = route('pda.dispatch-loading.sign', $manifest);
        $this->post($sign, ['signed_name' => 'Firma ficticia', 'attestation' => '1'])->assertRedirect();
        $this->post($sign, ['signed_name' => 'Firma ficticia', 'attestation' => '1'])->assertRedirect();
        $this->assertDatabaseHas('dispatch_manifests', ['id' => $manifest->id, 'signed_by' => $this->operator->id, 'signed_name' => 'Firma ficticia']);
        $this->assertSame(1, AuditLog::query()->where('event', 'dispatch_manifest_signed')->count());
        $this->assertSame(30, $batch->fresh()->quantity_units);
        $this->assertSame(0, InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->count());

        $this->actingAs($this->admin)->get(route('dispatch-manifests.show', $manifest))->assertOk()->assertSee('Cargado');
        $depart = route('dispatch-manifests.depart', [$manifest, $record]);
        $this->post($depart)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($depart)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(20, $batch->fresh()->quantity_units);
        $movement = InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->sole();
        $this->assertSame(-10, $movement->units_delta);
        $this->assertSame($codes, $movement->metadata['logistic_unit_codes']);
        $this->assertSame($this->warehouse->id, $movement->from_warehouse_id);
        $this->assertSame($batch->fresh()->location_id, $movement->from_location_id);
        $this->assertSame($pendingPlacement, $batch->fresh()->isPendingPlacement());
        $this->assertDatabaseMissing('inventory_movements', ['movement_type' => InventoryMovement::TRANSFER]);
        $this->assertDatabaseCount('deca_documents', 1);
        $deca = $record->fresh()->decaDocument;
        $this->assertSame('LAB-A1', $deca->snapshot['tractor_plate']);
        $this->assertSame('2026-12-28', $deca->snapshot['transport_date']);
        $this->get(route('dispatch-manifests.show', $manifest))->assertOk()->assertSee('Expedido')->assertSee('Albarán PDF')
            ->assertSee(route('dispatch-manifests.documents.deca', [$this->client->id, $this->warehouse->id, $record->id]));
        $this->get(route('dispatch-manifests.documents.deca', [$this->client->id, $this->warehouse->id, $record->id]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $deliver = route('dispatch-manifests.deliver', [$manifest, $record]);
        $this->post($deliver, ['delivered_to' => 'Almacén receptor'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($deliver, ['delivered_to' => 'Almacén receptor'])->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('dispatch-manifests.show', $manifest))->assertOk()->assertSee('Entregado')->assertSee('Almacén receptor');
        $this->assertSame(20, $batch->fresh()->quantity_units);
        $this->assertSame(1, InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->count());

        $unrelated = $deca->replicate()->fill([
            'number' => 'DECA-LAB-AJENO',
            'public_token' => Str::random(64),
            'submission_key' => (string) Str::uuid(),
            'snapshot' => [...$deca->snapshot, 'client_id' => Client::factory()->create()->id, 'dispatch_number' => 'LAB-AJENO'],
        ]);
        $unrelated->save();
        $record->update(['deca_document_id' => $unrelated->id]);
        $this->get(route('dispatch-manifests.index', ['referencia' => $record->dispatchNumber()]))
            ->assertOk()->assertSee('Vínculo DECA sin acreditar')->assertDontSee('DECA PDF')->assertDontSee('DECA-LAB-AJENO');
        $this->get(route('dispatch-manifests.documents.deca', [$this->client->id, $this->warehouse->id, $record->id]))
            ->assertNotFound();
        $rendered = false;
        view()->composer('dispatches.delivery-note-pdf', function ($view) use (&$rendered): void {
            $rendered = true;
            $this->assertNull($view->getData()['dispatch']->decaDocument);
        });
        $this->get(route('dispatch-manifests.documents.delivery-note', [$this->client->id, $this->warehouse->id, $record->id]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertTrue($rendered);
        $this->assertSame($unrelated->id, $record->fresh()->deca_document_id);
    }

    public function test_partial_load_keeps_the_remainder_and_rejects_another_vehicle_and_warehouse(): void
    {
        [$record, $batch, $codes] = $this->prepared(2);
        [$other, $otherBatch, $otherCodes] = $this->prepared(1);
        $manifest = $this->manifest('LAB-P1');
        $different = $this->manifest('LAB-P2');
        $this->assign($manifest, $record);
        $this->assign($different, $other);
        $otherWarehouse = Warehouse::factory()->for($this->client)->create(['code' => 'NAVE-U06-2']);
        $otherService = $manifest->transportService->replicate();
        $otherService->warehouse_id = $otherWarehouse->id;
        $otherService->save();
        $outside = $manifest->replicate();
        $outside->warehouse_id = $otherWarehouse->id;
        $outside->transport_service_id = $otherService->id;
        $outside->save();
        $this->get(route('dispatch-manifests.show', $outside))->assertNotFound();
        $this->postJson(route('dispatch-manifests.assign', $different), ['dispatch_id' => $record->id])
            ->assertUnprocessable()->assertJsonValidationErrors('dispatch');

        $this->loginPda();
        $read = route('pda.dispatch-loading.scan', $manifest);
        $this->get(route('pda.dispatch-loading.show', $outside))->assertNotFound();
        $this->postJson($read, ['code' => $otherCodes[0]])->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'El bulto corresponde a otro vehículo.');
        $this->post($read, ['code' => $codes[0]])->assertRedirect();
        $this->post($read, ['code' => $codes[0]])->assertRedirect();
        $this->postJson(route('pda.dispatch-loading.sign', $manifest), ['signed_name' => 'Firma ficticia', 'attestation' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('signed_name');

        $this->actingAs($this->admin)->get(route('dispatch-manifests.show', $manifest))->assertOk()->assertSee('Carga parcial');
        $this->deleteJson(route('dispatch-manifests.unassign', [$manifest, $record]))->assertUnprocessable();
        $this->postJson(route('dispatch-manifests.depart', [$manifest, $record]))->assertUnprocessable();
        $this->assertSame(1, $manifest->units()->whereNotNull('verified_at')->count());
        $this->assertSame(0, $different->units()->whereNotNull('verified_at')->count());
        $this->assertSame(30, $batch->fresh()->quantity_units);
        $this->assertSame(30, $otherBatch->fresh()->quantity_units);
        $this->assertSame(0, InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->count());
    }

    public function test_transport_configuration_captures_local_cutoff_and_refuses_holidays(): void
    {
        $scope = ['client_id' => $this->client->id, 'warehouse_id' => $this->warehouse->id];
        $this->actingAs($this->operator)->postJson(route('dispatch-manifests.services.store'), $scope)->assertForbidden();
        $this->actingAs($this->admin)->post(route('dispatch-manifests.services.store'), $scope + [
            'mode' => 'subcontracted', 'carrier_name' => 'Agencia ficticia', 'carrier_tax_id' => 'LAB-ID',
            'service' => 'Regional', 'zone' => 'Muelle Norte', 'timezone' => 'Europe/Madrid', 'cutoff_time' => '16:00',
            'working_days' => [1, 2, 3, 4, 5], 'holiday_dates' => '2026-12-25, 2027-01-01',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $service = DispatchTransportService::query()->sole();
        $this->assertSame(['2026-12-25', '2027-01-01'], $service->holidays);
        $details = ['transport_service_id' => $service->id, 'vehicle_type' => 'rigid', 'vehicle_plate' => 'lab-r1'];
        $this->postJson(route('dispatch-manifests.store'), $details + ['departure_date' => '2026-12-25'])->assertUnprocessable();
        $this->postJson(route('dispatch-manifests.store'), $details + ['departure_date' => '2026-12-26'])->assertUnprocessable();
        $this->post(route('dispatch-manifests.store'), $details + ['departure_date' => '2026-12-28'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $manifest = DispatchManifest::query()->sole();
        $this->assertSame('LAB-R1', $manifest->vehicle_plate);
        $this->assertSame('15:00', $manifest->cutoff_at->format('H:i'));
    }

    #[DataProvider('stockPlacement')]
    public function test_a_partially_prepared_order_can_ship_its_verified_load_and_keep_the_remaining_units(bool $pendingPlacement): void
    {
        [$dispatch, $batch, $codes] = $this->prepared(1);
        if ($pendingPlacement) {
            $this->putInReception($batch);
        }
        $order = $this->linkOrder($dispatch, 20);
        $manifest = $this->manifest('LAB-PR');
        $this->assign($manifest, $dispatch);
        $this->loginPda();
        $this->post(route('pda.dispatch-loading.scan', $manifest), ['code' => $codes[0]])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('pda.dispatch-loading.sign', $manifest), ['signed_name' => 'Recepción ficticia', 'attestation' => '1'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->post(route('dispatch-manifests.depart', [$manifest, $dispatch]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(MerchandiseRequest::STATUS_PARTIALLY_FULFILLED, $order->fresh()->status);
        $this->assertSame(20, $batch->fresh()->quantity_units);
        $this->assertSame(-10, InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->sole()->units_delta);
    }

    public function test_dispatch_combines_reception_and_a_physical_location_without_affecting_unrelated_capacity(): void
    {
        [$dispatch, $pending, $pendingCodes] = $this->prepared(1);
        [$other, $located, $locatedCodes] = $this->prepared(1);
        $other->lines()->update(['goods_dispatch_id' => $dispatch->id]);
        $this->putInReception($pending);
        $unrelatedLocation = Location::factory()->for($this->warehouse)->create();
        StockPallet::factory()->for($this->client)->for($pending->item)->for($unrelatedLocation, 'location')->create([
            'lot' => 'LAB-AJENO', 'quantity_units' => 30, 'units_per_pallet' => 10, 'peak_1' => 0,
        ]);
        $space = app(RecordedLocationStock::class);
        $this->assertSame(30, $space->positiveProductUnits($unrelatedLocation, false));
        $this->assertSame(30, $space->positiveProductUnits($located->location, false));
        $locationCount = Location::query()->count();

        $this->actingAs($this->admin)->get(route('dispatches.show', $dispatch))
            ->assertOk()->assertSee(StockPallet::PENDING_PLACEMENT_NOTICE);
        $manifest = $this->manifest('LAB-MIX');
        $this->assign($manifest, $dispatch);
        $this->loginPda();
        foreach ([...$pendingCodes, ...$locatedCodes] as $code) {
            $this->post(route('pda.dispatch-loading.scan', $manifest), ['code' => $code])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->post(route('pda.dispatch-loading.sign', $manifest), ['signed_name' => 'Carga ficticia', 'attestation' => '1'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('dispatch-manifests.depart', [$manifest, $dispatch]))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(20, $pending->refresh()->quantity_units);
        $this->assertSame(20, $located->refresh()->quantity_units);
        $this->assertSame(20, $space->positiveProductUnits($located->location, false));
        $this->assertSame(30, $space->positiveProductUnits($unrelatedLocation, false));
        $this->assertSame($locationCount, Location::query()->count());
        $movements = InventoryMovement::query()->orderBy('id')->get()->keyBy('stock_pallet_id');
        $this->assertCount(2, $movements);
        foreach ([$pending, $located] as $source) {
            $this->assertSame(InventoryMovement::DISPATCH, $movements[$source->id]->movement_type);
            $this->assertSame(-10, $movements[$source->id]->units_delta);
            $this->assertSame($this->warehouse->id, $movements[$source->id]->from_warehouse_id);
            $this->assertSame($source->location_id, $movements[$source->id]->from_location_id);
        }
    }

    public function test_reception_does_not_make_blocked_or_quarantined_stock_available_for_departure(): void
    {
        [$dispatch, $batch] = $this->prepared(1);
        $this->putInReception($batch);
        $route = route('dispatches.update-status', $dispatch);
        $batch->update(['status' => StockPallet::STATUS_BLOCKED]);
        $this->actingAs($this->admin)->patchJson($route, ['status' => GoodsDispatch::STATUS_SENT])->assertUnprocessable();

        DB::table('stock_pallets')->where('id', $batch->id)->update([
            'status' => StockPallet::STATUS_AVAILABLE,
            'blocked_reason' => ReceiptQuarantineCase::BATCH_MARKER.'1',
        ]);
        $this->patchJson($route, ['status' => GoodsDispatch::STATUS_SENT])->assertUnprocessable();
        $this->assertSame(30, $batch->refresh()->quantity_units);
        $this->assertSame(GoodsDispatch::STATUS_PREPARING, $dispatch->refresh()->status);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_reception_does_not_allow_dispatch_of_another_orders_reserved_stock_or_another_clients_stock(): void
    {
        [$dispatch, $batch, $codes] = $this->prepared(1);
        $this->putInReception($batch);
        $reservedOrder = MerchandiseRequest::factory()->for($this->client)->create();
        $orderLine = $reservedOrder->lines()->create([
            'item_id' => $batch->item_id, 'line_type' => 'pallet', 'units_per_pallet' => 10,
            'requested_pallets' => 3, 'requested_units' => 30, 'lot' => $batch->lot,
        ]);
        $reservation = StockReservation::query()->create([
            'client_id' => $this->client->id, 'merchandise_request_id' => $reservedOrder->id,
            'merchandise_request_line_id' => $orderLine->id, 'stock_pallet_id' => $batch->id,
            'logistic_unit_id' => $batch->logisticUnits()->where('code', $codes[0])->sole()->id, 'remaining_units' => 10,
        ]);
        $route = route('dispatches.update-status', $dispatch);
        $this->actingAs($this->admin)->patchJson($route, ['status' => GoodsDispatch::STATUS_SENT])
            ->assertUnprocessable();
        $this->assertSame(10, $reservation->refresh()->remaining_units);
        $this->assertSame(30, $batch->refresh()->quantity_units);

        $reservation->update(['logistic_unit_id' => null, 'remaining_units' => 30]);
        $dispatch->lines()->sole()->allocations()->update(['logistic_unit_codes' => null]);
        $this->patchJson($route, ['status' => GoodsDispatch::STATUS_SENT])->assertUnprocessable();
        $this->assertSame(30, $reservation->refresh()->remaining_units);
        $this->assertSame(30, $batch->refresh()->quantity_units);

        $foreign = Client::factory()->create();
        $foreignStock = StockPallet::factory()->for($foreign)->for(Item::factory()->for($foreign))->create([
            'location_id' => null, 'unlocated_warehouse_id' => $this->warehouse->id,
            'quantity_units' => 30, 'units_per_pallet' => 10, 'peak_1' => 0,
        ]);
        $dispatch->lines()->sole()->allocations()->update(['stock_pallet_id' => $foreignStock->id]);
        $this->patchJson($route, ['status' => GoodsDispatch::STATUS_SENT])->assertUnprocessable();
        $this->assertSame(30, $foreignStock->refresh()->quantity_units);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_reception_preserves_another_confirmed_preparation_even_if_reservations_are_disabled(): void
    {
        [$dispatch, $batch] = $this->prepared(1);
        $this->putInReception($batch);
        $other = GoodsDispatch::factory()->for($this->client)->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        GoodsDispatchLine::factory()->for($other, 'dispatch')->for($batch->item)->create([
            'stock_pallet_id' => $batch->id, 'lot' => $batch->lot, 'units_per_pallet' => 10,
            'requested_pallets' => 3, 'requested_units' => 30, 'loaded_pallets' => 3,
            'confirmed_at' => now(), 'confirmed_by' => $this->operator->id,
        ]);

        $this->assertNull($this->client->stock_reservations_enabled_at);
        $this->actingAs($this->admin)->patchJson(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertUnprocessable();
        $this->assertSame(30, $batch->refresh()->quantity_units);
        $this->assertSame(GoodsDispatch::STATUS_PREPARING, $dispatch->refresh()->status);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_reassignment_requires_reconciliation_and_a_carrier_can_report_and_sign_without_stock_effects(): void
    {
        [$record, $batch, $codes] = $this->prepared(2);
        $origin = $this->manifest('LAB-ANT');
        $target = $this->manifest('LAB-NUE');
        $this->assign($origin, $record);
        $this->loginPda();
        $this->post(route('pda.dispatch-loading.scan', $origin), ['code' => $codes[0]])->assertRedirect()->assertSessionHasNoErrors();
        $move = route('dispatch-manifests.reassign', [$origin, $record]);
        $request = ['destination_id' => $target->id, 'reason' => 'Vehículo de sustitución', 'attestation' => '1'];
        $this->actingAs($this->admin)->postJson($move, $request)->assertUnprocessable()->assertJsonValidationErrors('reconciled_codes');
        $this->post($move, $request + ['reconciled_codes' => $codes[0]])->assertRedirect(route('dispatch-manifests.show', $target));
        $this->assertSame(0, $origin->units()->count());
        $this->assertSame(0, $target->units()->whereNotNull('verified_at')->count());
        $this->assertSame($codes[0], AuditLog::query()->where('event', 'dispatch_manifest_reassigned')->sole()->metadata['verified_readings'][0]['code']);
        $this->assertSame(30, $batch->fresh()->quantity_units);
        $this->loginPda();
        foreach ($codes as $code) {
            $this->post(route('pda.dispatch-loading.scan', $target), ['code' => $code])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->post(route('pda.dispatch-loading.sign', $target), ['signed_name' => 'Conductor ficticio', 'attestation' => '1'])->assertRedirect();
        $this->actingAs($this->admin)->post(route('dispatch-manifests.carrier', [$target, $record]), ['carrier_user_id' => $this->operator->id])
            ->assertRedirect()->assertSessionHasNoErrors();
        $shipment = $target->shipments()->sole();
        $this->actingAs($this->operator)->get(route('carrier-deliveries.show', $shipment))->assertNotFound();
        $this->actingAs($this->admin)->post(route('dispatch-manifests.depart', [$target, $record]))->assertRedirect()->assertSessionHasNoErrors();
        $other = $this->operatorWithRole(Role::ALMACEN);
        $this->actingAs($other)->get(route('carrier-deliveries.show', $shipment))->assertNotFound();
        $this->actingAs($this->operator)->get(route('carrier-deliveries.index'))->assertOk()->assertSee($record->dispatchNumber());
        $incident = ['operation_key' => (string) Str::uuid(), 'category' => 'absent', 'details' => 'Segundo intento acordado.'];
        $this->post(route('carrier-deliveries.incident', $shipment), $incident)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('carrier-deliveries.incident', $shipment), $incident)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson(route('carrier-deliveries.incident', $shipment), array_replace($incident, ['details' => 'Otro detalle']))->assertConflict();
        $this->get(route('carrier-deliveries.show', $shipment))->assertOk()->assertSee('Destinatario ausente');
        $this->post(route('carrier-deliveries.deliver', $shipment), ['delivered_to' => 'Recepción ficticia', 'attestation' => '1'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('dispatch_delivery_incidents', 1);
        $this->assertSame('Recepción ficticia', $shipment->fresh()->delivered_to);
        $this->assertSame(10, $batch->fresh()->quantity_units);
        $this->assertSame(-20, InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->sole()->units_delta);
    }

    public function test_dashboard_filters_load_and_counts_delayed_risk_and_on_time_dispatches(): void
    {
        $late = $this->manifest('LAB-TAR');
        $risk = $this->manifest('LAB-RIE');
        $done = $this->manifest('LAB-HEC');
        $late->update(['cutoff_at' => now()->subMinute()]);
        $risk->update(['cutoff_at' => now()->addMinutes(30)]);
        $done->update(['cutoff_at' => now()->addMinutes(30), 'signed_at' => now()]);
        $this->assign($late, $this->prepared(1)[0]);
        $this->assign($risk, $this->prepared(1)[0]);
        $sent = $this->prepared(1)[0];
        $sent->update(['sent_at' => now()]);
        $done->shipments()->create(['goods_dispatch_id' => $sent->id, 'assigned_by' => $this->admin->id, 'previous_transport' => []]);
        $this->get(route('dispatch-manifests.index', ['carga' => 'complete']))->assertOk()
            ->assertViewHas('manifests', fn ($list) => $list->count() === 1 && $list->first()->id === $done->id)
            ->assertViewHas('cutoffs', fn ($stats) => $stats['on_time'] === 1 && $stats['total'] === 1
                && $stats['delayed_count'] === 1 && $stats['risk_count'] === 1);
    }

    public function test_lookup_finds_separate_loads_for_the_same_order_without_changing_stock(): void
    {
        [$first, $firstBatch, $codes] = $this->prepared(1);
        [$second, $secondBatch] = $this->prepared(1);
        $order = $this->linkOrder($first, 20);
        $this->linkOrder($second, 10, $order, 2);
        $manifest = $this->manifest('LAB-TANDAS');
        $this->assign($manifest, $first);
        $route = route('dispatch-manifests.index', ['referencia' => mb_strtolower($order->referenceCode())]);
        $this->get($route)->assertOk()
            ->assertViewHas('documents', fn ($list) => $list->pluck('id')->all() === [$first->id, $second->id])
            ->assertSee('Carga 1')->assertSee('Carga 2')->assertSee('Albarán disponible al expedir')
            ->assertSee(route('dispatches.requests.show', $order))->assertSee(route('dispatch-manifests.show', $manifest));
        $this->get(route('dispatch-manifests.documents.delivery-note', [$this->client->id, $this->warehouse->id, $first->id]))
            ->assertNotFound();

        $this->loginPda();
        $this->get(route('pda.dispatch-loading.show', $manifest))->assertOk()->assertSee($order->referenceCode())
            ->assertSee('0 uds. expedidas')->assertSee('10 uds. en esta tanda')
            ->assertSee('20 uds. pendientes tras esta tanda');
        $this->post(route('pda.dispatch-loading.scan', $manifest), ['code' => $codes[0]])->assertRedirect();
        $this->post(route('pda.dispatch-loading.sign', $manifest), ['signed_name' => 'Firma ficticia', 'attestation' => '1'])->assertRedirect();
        $this->actingAs($this->admin)->get($route)->assertOk()->assertSee('Cargado');
        $this->post(route('dispatch-manifests.depart', [$manifest, $first]))->assertRedirect()->assertSessionHasNoErrors();
        $this->get($route)->assertOk()->assertSee('Expedido')->assertSee('Preparado')
            ->assertViewHas('documents', fn ($list) => $list->pluck('id')->all() === [$first->id, $second->id]);
        $this->get(route('dispatch-manifests.documents.delivery-note', [$this->client->id, $this->warehouse->id, $first->id]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->post(route('dispatch-manifests.deliver', [$manifest, $first]), ['delivered_to' => 'Receptor de laboratorio'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get($route)->assertOk()->assertSee('Entregado')->assertSee('Preparado');
        $this->assertSame(20, $firstBatch->fresh()->quantity_units);
        $this->assertSame(30, $secondBatch->fresh()->quantity_units);
        $this->assertSame(1, InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->count());
    }

    public function test_lookup_recovers_a_classic_customer_pickup_only_in_its_documented_scope(): void
    {
        [$dispatch, $batch] = $this->prepared(1);
        $dispatch->update(['transport_mode' => 'client', 'vehicle_type' => 'rigid', 'camion_propio' => false, 'transport_data' => [
            'tractor_plate' => 'LAB-R1', 'carrier_name' => 'Recogida ficticia', 'carrier_tax_id' => 'LAB-FISCAL',
        ]]);
        $this->actingAs($this->operator)->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertRedirect()->assertSessionHasNoErrors();
        $foreignWarehouse = Warehouse::factory()->for($this->client)->create();
        OperationalTaskScope::query()->create([
            'user_id' => $this->operator->id, 'client_id' => $this->client->id, 'warehouse_id' => $foreignWarehouse->id, 'enabled' => true,
        ]);
        $scope = $this->client->id.'-'.$this->warehouse->id;
        $foreignScope = $this->client->id.'-'.$foreignWarehouse->id;
        $this->get(route('dispatch-manifests.index', ['scope' => $scope, 'referencia' => $dispatch->dispatchNumber()]))
            ->assertOk()->assertSee('Transporte del cliente')->assertSee('Expedido')->assertSee('Albarán PDF')
            ->assertDontSee('DECA PDF')->assertDontSee('Entregado')
            ->assertViewHas('documents', fn ($list) => $list->count() === 1 && $list->first()->id === $dispatch->id);
        $this->get(route('dispatch-manifests.index', ['scope' => $foreignScope, 'referencia' => $dispatch->dispatchNumber()]))
            ->assertOk()->assertViewHas('documents', fn ($list) => $list->isEmpty());
        $this->get(route('dispatch-manifests.documents.delivery-note', [$this->client->id, $foreignWarehouse->id, $dispatch->id]))
            ->assertNotFound();
        $this->get(route('dispatch-manifests.documents.delivery-note', [$this->client->id, $this->warehouse->id, $dispatch->id]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('dispatch-manifests.documents.deca', [$this->client->id, $this->warehouse->id, $dispatch->id]))
            ->assertForbidden();
        $this->actingAs($this->admin)->get(route('dispatch-manifests.documents.deca', [$this->client->id, $this->warehouse->id, $dispatch->id]))
            ->assertNotFound();

        $foreignClient = Client::factory()->create();
        $otherWarehouse = Warehouse::factory()->for($foreignClient)->create();
        $this->get(route('dispatch-manifests.index', ['scope' => $foreignClient->id.'-'.$otherWarehouse->id, 'referencia' => $dispatch->dispatchNumber()]))
            ->assertNotFound();
        $this->get(route('dispatch-manifests.documents.delivery-note', [$foreignClient->id, $otherWarehouse->id, $dispatch->id]))
            ->assertNotFound();
        $this->assertSame(20, $batch->fresh()->quantity_units);
        $this->assertSame(1, InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->count());
        $this->assertDatabaseCount('dispatch_manifest_shipments', 0);

        $movement = InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->sole();
        $otherOrigin = $movement->replicate()->fill([
            'uuid' => (string) Str::uuid(), 'idempotency_key' => 'lab-other-origin',
            'from_warehouse_id' => $foreignWarehouse->id,
        ]);
        $otherOrigin->save();
        $this->actingAs($this->operator);
        foreach ([$this->warehouse, $foreignWarehouse] as $warehouse) {
            $this->get(route('dispatch-manifests.index', [
                'scope' => $this->client->id.'-'.$warehouse->id, 'referencia' => $dispatch->dispatchNumber(),
            ]))->assertOk()->assertViewHas('documents', fn ($list) => $list->isEmpty());
            $this->get(route('dispatch-manifests.documents.delivery-note', [$this->client->id, $warehouse->id, $dispatch->id]))
                ->assertNotFound();
        }
        $otherOrigin->replicate()->fill([
            'uuid' => (string) Str::uuid(), 'idempotency_key' => 'lab-other-origin-reversal',
            'movement_type' => InventoryMovement::REVERSAL, 'units_delta' => 10, 'reversal_of_id' => $otherOrigin->id,
        ])->save();
        $this->get(route('dispatch-manifests.index', ['scope' => $scope, 'referencia' => $dispatch->dispatchNumber()]))
            ->assertOk()->assertViewHas('documents', fn ($list) => $list->count() === 1);
        $this->assertSame(20, $batch->fresh()->quantity_units);
    }

    private function linkOrder(GoodsDispatch $dispatch, int $requested, ?MerchandiseRequest $order = null, int $sequence = 1): MerchandiseRequest
    {
        $order ??= MerchandiseRequest::factory()->for($this->client)->create(['status' => MerchandiseRequest::STATUS_PREPARING]);
        $line = $dispatch->lines()->sole();
        $requestedPallets = intdiv($requested, 10);
        $orderLine = $order->lines()->create([
            'item_id' => $line->item_id, 'line_type' => 'pallet', 'units_per_pallet' => 10,
            'requested_pallets' => $requestedPallets, 'requested_units' => $requested, 'lot' => $line->lot,
        ]);
        $line->update(['source_request_line_id' => $orderLine->id, 'requested_units' => $requested, 'requested_pallets' => $requestedPallets]);
        $dispatch->update(['type' => GoodsDispatch::TYPE_REQUEST, 'merchandise_request_id' => $order->id, 'shipment_sequence' => $sequence]);

        return $order;
    }

    public static function stockPlacement(): array
    {
        return ['calle' => [false], 'sin ubicar' => [true]];
    }

    private function putInReception(StockPallet $batch): void
    {
        $batch->update(['location_id' => null, 'location_text' => null, 'unlocated_warehouse_id' => $this->warehouse->id]);
    }

    private function prepared(int $pallets): array
    {
        $dispatch = GoodsDispatch::factory()->for($this->client)->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        $item = Item::factory()->for($this->client)->create(['units_per_pallet' => 10]);
        $location = Location::factory()->for($this->warehouse)->create(['code' => 'LAB-SAL-'.$dispatch->id]);
        $batch = StockPallet::factory()->for($item)->for($this->client)->for($location)->create([
            'lot' => 'LAB-U06', 'units_per_pallet' => 10, 'quantity_units' => 30, 'peak_1' => 0,
        ]);
        $line = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->create([
            'item_id' => $item->id, 'stock_pallet_id' => $batch->id, 'sku' => $item->sku, 'lot' => $batch->lot,
            'pallets' => $pallets, 'requested_pallets' => $pallets, 'requested_units' => $pallets * 10,
            'units_per_pallet' => 10, 'loaded_pallets' => $pallets, 'confirmed_at' => now(), 'confirmed_by' => $this->operator->id,
        ]);
        $codes = [];
        for ($count = 0; $count < $pallets; $count++) {
            $codes[] = app(LogisticUnits::class)->issue($batch, 0, [], (string) Str::uuid(), $this->operator)->code;
        }
        $line->allocations()->create([
            'stock_pallet_id' => $batch->id, 'lot' => $batch->lot, 'units_per_pallet' => 10,
            'loaded_pallets' => $pallets, 'loaded_partial_units' => 0, 'logistic_unit_codes' => $codes,
        ]);

        return [$dispatch, $batch, $codes];
    }

    private function manifest(string $plate): DispatchManifest
    {
        $service = DispatchTransportService::query()->create([
            'client_id' => $this->client->id, 'warehouse_id' => $this->warehouse->id,
            'mode' => 'subcontracted', 'carrier_name' => 'Agencia ficticia', 'carrier_tax_id' => 'LAB-ID',
            'service' => 'Regional', 'zone' => 'Muelle Norte', 'timezone' => 'Europe/Madrid', 'cutoff_time' => '16:00',
            'working_days' => [1, 2, 3, 4, 5], 'holidays' => [],
        ]);

        return DispatchManifest::query()->create([
            'transport_service_id' => $service->id, 'client_id' => $this->client->id, 'warehouse_id' => $this->warehouse->id,
            'departure_date' => '2026-12-28', 'cutoff_at' => $service->cutoffFor('2026-12-28'),
            'vehicle_type' => 'rigid', 'vehicle_plate' => $plate, 'created_by' => $this->admin->id,
        ]);
    }

    private function operatorWithRole(string $role): User
    {
        $actor = User::factory()->withRole(Role::query()->where('slug', $role)->firstOrFail())->create();
        OperationalTaskScope::query()->create([
            'client_id' => $this->client->id, 'warehouse_id' => $this->warehouse->id, 'user_id' => $actor->id, 'enabled' => true,
        ]);

        return $actor;
    }

    private function assign(DispatchManifest $manifest, GoodsDispatch $dispatch): void
    {
        $this->actingAs($this->admin)->post(route('dispatch-manifests.assign', $manifest), ['dispatch_id' => $dispatch->id, 'weight_kg' => '80.250'])
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    private function loginPda(): void
    {
        $scope = ['client_id' => $this->client->id, 'warehouse_id' => $this->warehouse->id];
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $device = $this->actingAs($this->admin)->postJson(route('pda.devices.store'), $scope + ['label' => 'PDA U06'])
            ->assertOk()->getCookie(PdaIdentity::DEVICE_COOKIE)->getValue();
        $this->postJson(route('pda.pins.store'), $scope + ['user_id' => $this->operator->id, 'pin' => '654321', 'pin_confirmation' => '654321'])
            ->assertOk();
        $this->app['auth']->forgetGuards();
        $session = $this->withCookie(PdaIdentity::DEVICE_COOKIE, $device)
            ->postJson(route('pda.login'), ['email' => $this->operator->email, 'pin' => '654321'])
            ->assertOk()->getCookie(PdaIdentity::SESSION_COOKIE)->getValue();
        $this->withCookie(PdaIdentity::SESSION_COOKIE, $session);
    }
}
