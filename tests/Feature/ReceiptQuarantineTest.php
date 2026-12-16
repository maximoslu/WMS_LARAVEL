<?php

namespace Tests\Feature;

use App\Enums\StockRotationPolicy;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InboundNotice;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\ReceiptQuarantineCase;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\GoodsReceipts\ReceiptQuarantine;
use App\Services\Locations\Eligibility\RecordedLocationStock;
use App\Services\Stock\StockAvailability;
use App\Services\Stock\StockReservations;
use App\Services\Stock\StockRotation;
use App\Services\Traceability\StockForecastService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class ReceiptQuarantineTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Warehouse $warehouse;

    private Location $location;

    private Item $item;

    private User $admin;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
        $this->client = Client::factory()->create(['stock_reservations_enabled_at' => now()]);
        $this->warehouse = Warehouse::factory()->for($this->client)->create(['code' => 'NAVE-CUARENTENA']);
        $this->location = Location::factory()->for($this->warehouse)->create();
        $this->item = Item::factory()->for($this->client)->create(['units_per_pallet' => 100]);
        $this->admin = $this->actor(Role::ADMINISTRACION, $this->client, $this->warehouse);
        $this->operator = $this->actor(Role::ALMACEN, $this->client, $this->warehouse);
    }

    public function test_physical_receipt_excess_hold_and_release_are_independent_and_only_one_stock_is_booked(): void
    {
        $this->actingAs($this->admin)->post(route('inbound-notices.store'), [
            'client_id' => $this->client->id, 'warehouse_id' => $this->warehouse->id,
            'external_source' => 'manual', 'external_id' => 'AVISO-CUARENTENA',
            'lines' => [['item_id' => $this->item->id, 'expected_units' => 100]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $notice = InboundNotice::query()->sole();
        [$first] = $this->receiptWithLines(60);
        [$second, , $damage] = $this->receiptWithLines(40, 5);
        $link = route('inbound-notices.link', $notice);
        $this->post($link, ['goods_receipt_id' => $first->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($link, ['goods_receipt_id' => $second->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->operator)->patch(route('goods-receipts.confirm', $first))->assertRedirect()->assertSessionHasNoErrors();

        $case = $this->record($second, $damage);
        $this->assertTotals($notice, [105, 5, 60, 0, 5]);
        $this->assertSame(ReceiptQuarantineCase::PENDING, $case->status);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->get(route('goods-receipts.show', $second))->assertOk()->assertSee('Caja rota');
        $confirm = route('goods-receipts.confirm', $second);
        $this->patch($confirm, ['excess_reason' => 'Intento por Almacén'])->assertSessionHasErrors('excess_reason');
        $this->actingAs($this->admin)->patch($confirm)->assertSessionHasErrors('excess_reason');
        $this->patch($confirm, ['excess_reason' => 'Cinco unidades verificadas'])->assertRedirect()->assertSessionHasNoErrors();
        $this->patch($confirm, ['excess_reason' => 'Cinco unidades verificadas'])->assertSessionHasErrors('goods_receipt');

        $case->refresh();
        $batch = StockPallet::query()->findOrFail($case->stock_pallet_id);
        $this->assertSame(ReceiptQuarantineCase::HELD, $case->status);
        $this->assertSame(StockPallet::STATUS_BLOCKED, $batch->status);
        $this->assertSame($case->batchMarker(), $batch->blocked_reason);
        $this->assertTotals($notice, [105, 5, 100, 5, 0]);
        $this->assertSame(105, (int) InventoryMovement::query()->sum('units_delta'));
        $this->assertDatabaseCount('inventory_movements', 3);
        $this->assertSame(100, app(StockAvailability::class)->forBatches(StockPallet::all())->sum('available'));
        $forecast = app(StockForecastService::class);
        $this->assertSame(100, $forecast->forecast($this->item, includeBlocked: true)['available_units']);
        $this->assertRotation($batch, false);

        $order = MerchandiseRequest::factory()->for($this->client)->create();
        $orderLine = $order->lines()->create([
            'item_id' => $this->item->id, 'lot' => $batch->lot, 'units_per_pallet' => 100, 'requested_pallets' => 0, 'requested_units' => 5,
        ]);
        try {
            app(StockReservations::class)->revise($order, $orderLine->id, $batch->id, 1, (string) Str::uuid(), $this->admin);
            $this->fail('Se admitió una reserva sobre mercancía retenida.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reservation', $exception->errors());
        }
        $this->assertDatabaseCount('stock_reservations', 0);

        $resolve = route('goods-receipts.quarantine.release', [$second, $case]);
        $decision = ['reason' => 'Inspección y conformidad', 'operation_key' => (string) Str::uuid()];
        $this->actingAs($this->operator)->patch($resolve, $decision)->assertForbidden();
        $this->actingAs($this->admin)->patch($resolve, $decision)->assertRedirect()->assertSessionHasNoErrors();
        $this->patch($resolve, $decision)->assertRedirect()->assertSessionHasNoErrors();
        $this->patch($resolve, array_replace($decision, ['reason' => 'Motivo diferente']))->assertConflict();
        $this->assertTotals($notice, [105, 5, 105, 0, 0]);
        $this->assertSame(105, $forecast->forecast($this->item)['available_units']);
        $this->assertRotation($batch, true);
        $this->assertDatabaseHas('receipt_quarantine_cases', [
            'id' => $case->id, 'status' => ReceiptQuarantineCase::RELEASED, 'released_by' => $this->admin->id,
            'release_reason' => $decision['reason'],
        ]);
        $this->assertDatabaseCount('inventory_movements', 4);
        $this->assertSame(105, (int) InventoryMovement::query()->sum('units_delta'));
        $unblock = InventoryMovement::query()->where('movement_type', InventoryMovement::UNBLOCK)->sole();
        $this->assertSame(0, (int) $unblock->units_delta);
        $this->assertSame('0.00', $unblock->warehouse_pallets_delta);
        $audit = AuditLog::query()->where('event', 'receipt_quarantine_released')->sole();
        $this->assertSame($unblock->correlation_id, $audit->correlation_id);
        $this->assertSame(5, (int) $batch->fresh()->quantity_units);
    }

    public function test_evidence_and_operations_are_private_scoped_and_idempotent(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        [$receipt, $line] = $this->receiptWithLines(5);
        [$differentReceipt, $differentLine] = $this->receiptWithLines(3);
        $url = route('goods-receipts.quarantine.store', [$receipt, $line]);
        $payload = $this->damagePayload(5);
        $this->actingAs($this->operator)->post($url, array_replace($payload, ['quantity' => 0]))->assertSessionHasErrors('quantity');
        $this->post($url, array_replace($payload, ['quantity' => 4]))->assertSessionHasErrors('quantity');
        $this->post($url, array_replace($payload, ['quantity' => 6]))->assertSessionHasErrors('quantity');
        $this->post($url, array_replace($payload, ['evidence' => UploadedFile::fake()->create('script.html', 1, 'text/html')]))->assertSessionHasErrors('evidence');
        $this->post(route('goods-receipts.quarantine.store', [$differentReceipt, $line]), $payload)->assertNotFound();
        $this->assertDatabaseCount('receipt_quarantine_cases', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->post($url, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, array_replace($payload, ['reason' => 'Cambió el motivo']))->assertConflict();
        $case = ReceiptQuarantineCase::query()->sole();
        Storage::disk('local')->assertExists($case->evidence_path);
        Storage::disk('public')->assertMissing($case->evidence_path);
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $evidence = route('goods-receipts.quarantine.evidence', [$receipt, $case]);
        $this->get($evidence)->assertOk()->assertDownload()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('goods-receipts.quarantine.evidence', [$differentReceipt, $case]))->assertNotFound();
        $this->get('/storage/'.$case->evidence_path)->assertForbidden();

        $otherWarehouse = Warehouse::factory()->for($this->client)->create(['code' => 'NAVE-SIN-ACCESO']);
        $otherClient = Client::factory()->create();
        $foreignWarehouse = Warehouse::factory()->for($otherClient)->create();
        foreach ([$this->actor(Role::ADMINISTRACION, $this->client, $otherWarehouse),
            $this->actor(Role::ADMINISTRACION, $otherClient, $foreignWarehouse)] as $outsider) {
            $this->actingAs($outsider)->get($evidence)->assertNotFound();
            $this->post($url, $payload)->assertNotFound();
            $this->patch(route('goods-receipts.quarantine.release', [$receipt, $case]), $payload)->assertNotFound();
        }
        $portal = User::factory()->for($this->client)->create(['role_id' => Role::query()->where('slug', Role::CLIENTE)->valueOrFail('id')]);
        $this->actingAs($portal)->get($evidence)->assertForbidden();
        $this->actingAs($this->admin)->get(route('goods-receipts.edit', $receipt))->assertConflict();

        $photo = UploadedFile::fake()->createWithContent('foto.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aL2sAAAAASUVORK5CYII=',
            strict: true,
        ));
        $this->actingAs($this->operator)->post(route('goods-receipts.quarantine.store', [$differentReceipt, $differentLine]),
            array_replace($this->damagePayload(3), ['evidence' => $photo]))->assertRedirect()->assertSessionHasNoErrors();
        $photoCase = $differentReceipt->quarantineCases()->sole();
        $photoUrl = route('goods-receipts.quarantine.evidence', [$differentReceipt, $photoCase]);
        $this->actingAs($portal)->get($photoUrl)->assertForbidden();
        $this->actingAs($this->admin)->patch(route('goods-receipts.cancel', $differentReceipt))->assertRedirect()->assertSessionHasNoErrors();
        $this->get($photoUrl)->assertOk()->assertDownload()->assertHeader('Content-Type', 'image/png');
        $this->assertSame(ReceiptQuarantineCase::CANCELLED, $photoCase->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['event' => 'receipt_quarantine_cancelled', 'auditable_id' => $photoCase->id]);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_accredited_quarantine_rejects_release_until_the_location_admits_commercial_stock(): void
    {
        $profile = LocationCapacitySetting::query()->create([
            'location_id' => $this->location->id,
            'version' => 1,
            'facts' => ['use' => ['status' => 'accredited', 'value' => 'quarantine']],
        ]);
        [$receipt, $line] = $this->receiptWithLines(5);
        $case = $this->record($receipt, $line);
        $this->actingAs($this->admin)->patch(route('goods-receipts.confirm', $receipt))->assertSessionHasNoErrors();
        $case->refresh();
        $batch = StockPallet::query()->findOrFail($case->stock_pallet_id);
        $detail = route('goods-receipts.show', $receipt);
        $url = route('goods-receipts.quarantine.release', [$receipt, $case]);
        $decision = ['reason' => 'Inspección conforme', 'operation_key' => (string) Str::uuid()];

        $this->actingAs($this->operator)->patch($url, $decision)->assertForbidden();
        $this->actingAs($this->admin)->from($detail)->patch($url, $decision)->assertRedirect($detail)->assertSessionHasErrors('reason');
        $this->get($detail)->assertOk()->assertSee('zona acreditada de cuarentena');
        $this->assertSame(ReceiptQuarantineCase::HELD, $case->fresh()->status);
        $this->assertNull($case->fresh()->release_operation_key);
        $this->assertSame($case->batchMarker(), $batch->fresh()->blocked_reason);
        $this->assertSame(0, app(StockAvailability::class)->eligibleUnits($batch->fresh()));
        $this->assertSame(5, app(RecordedLocationStock::class)->positiveProductUnits($this->location, false));
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'receipt_quarantine_released']);
        Storage::disk('local')->assertExists($case->evidence_path);
        $this->get(route('goods-receipts.quarantine.evidence', [$receipt, $case]))->assertDownload();

        $profile->update(['version' => 2, 'facts' => ['use' => ['status' => 'accredited', 'value' => 'available']]]);
        $this->patch($url, $decision)->assertSessionHasNoErrors();
        $this->patch($url, $decision)->assertSessionHasNoErrors();
        $this->assertSame(ReceiptQuarantineCase::RELEASED, $case->fresh()->status);
        $this->assertSame(5, app(StockAvailability::class)->eligibleUnits($batch->fresh()));
        $this->assertSame(5, app(RecordedLocationStock::class)->positiveProductUnits($this->location, false));
        $this->assertSame(5, (int) InventoryMovement::query()->sum('units_delta'));
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseHas('audit_logs', ['event' => 'receipt_quarantine_released', 'user_id' => $this->admin->id]);
    }

    public function test_manual_location_edits_cannot_bypass_an_accredited_quarantine(): void
    {
        LocationCapacitySetting::query()->create([
            'location_id' => $this->location->id,
            'version' => 1,
            'facts' => ['use' => ['status' => 'accredited', 'value' => 'quarantine']],
        ]);
        [$receipt, $line] = $this->receiptWithLines(5);
        $case = $this->record($receipt, $line);
        $this->actingAs($this->admin)->patch(route('goods-receipts.confirm', $receipt))->assertSessionHasNoErrors();
        $batch = StockPallet::query()->findOrFail($case->fresh()->stock_pallet_id);
        $release = route('goods-receipts.quarantine.release', [$receipt, $case]);
        $decision = ['reason' => 'Inspección conforme', 'operation_key' => (string) Str::uuid()];
        $destination = Location::factory()->for($this->warehouse)->create();

        $this->assertDatabaseCount('pilot_protected_locations', 0);
        $this->patch($release, $decision)->assertSessionHasErrors('reason');
        $this->actingAs($this->operator)->putJson(route('stock.batches.update', $batch), ['location_id' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('location_id');
        $this->postJson(route('stock.relocations.store'), [
            'client_id' => $this->client->id,
            'item_id' => $this->item->id,
            'stock_pallet_id' => $batch->id,
            'destination_location_id' => $destination->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('destination_location_id');
        $this->actingAs($this->admin)->patch($release, $decision)->assertSessionHasErrors('reason');

        $batch->refresh();
        $this->assertSame($this->location->id, $batch->location_id);
        $this->assertSame($case->batchMarker(), $batch->blocked_reason);
        $this->assertSame(0, app(StockAvailability::class)->eligibleUnits($batch));
        $this->assertSame(5, app(RecordedLocationStock::class)->positiveProductUnits($this->location, false));
        $this->assertSame(ReceiptQuarantineCase::HELD, $case->fresh()->status);
        $this->assertNull($case->fresh()->release_operation_key);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'stock_batch_location_updated']);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'stock_batch_relocated']);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'receipt_quarantine_released']);
    }

    public function test_quarantine_label_and_pending_use_preserve_historical_release(): void
    {
        $this->location->update(['name' => 'Cuarentena histórica']);
        LocationCapacitySetting::query()->create([
            'location_id' => $this->location->id,
            'version' => 1,
            'facts' => ['use' => ['status' => 'pending']],
        ]);
        [$receipt, $line] = $this->receiptWithLines(5);
        $case = $this->record($receipt, $line);
        $this->actingAs($this->admin)->patch(route('goods-receipts.confirm', $receipt))->assertSessionHasNoErrors();
        $this->patch(route('goods-receipts.quarantine.release', [$receipt, $case]), [
            'reason' => 'Inspección conforme', 'operation_key' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
        $this->assertSame(ReceiptQuarantineCase::RELEASED, $case->fresh()->status);
    }

    public function test_confirmation_and_release_roll_back_ledger_stock_and_decision_together(): void
    {
        [$receipt, $line] = $this->receiptWithLines(5);
        $case = $this->record($receipt, $line);
        $rejectHold = true;
        $rejectRelease = true;
        AuditLog::creating(function (AuditLog $log) use (&$rejectHold, &$rejectRelease): void {
            if (($rejectHold && $log->event === 'receipt_quarantine_held')
                || ($rejectRelease && $log->event === 'receipt_quarantine_released')) {
                throw ValidationException::withMessages(['audit' => 'Fallo sintético de auditoría.']);
            }
        });

        $confirm = route('goods-receipts.confirm', $receipt);
        $this->actingAs($this->admin)->patch($confirm)->assertSessionHasErrors('audit');
        $this->assertSame(ReceiptQuarantineCase::PENDING, $case->fresh()->status);
        $this->assertFalse($receipt->fresh()->hasStockApplied());
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        Storage::disk('local')->assertExists($case->evidence_path);

        $rejectHold = false;
        $this->patch($confirm)->assertRedirect()->assertSessionHasNoErrors();
        $case->refresh();
        $batch = StockPallet::query()->findOrFail($case->stock_pallet_id);
        $resolve = route('goods-receipts.quarantine.release', [$receipt, $case]);
        $decision = ['reason' => 'Controlado', 'operation_key' => (string) Str::uuid()];
        $this->patch($resolve, $decision)->assertSessionHasErrors('audit');
        $this->assertSame(ReceiptQuarantineCase::HELD, $case->fresh()->status);
        $this->assertSame(StockPallet::STATUS_BLOCKED, $batch->fresh()->status);
        $this->assertDatabaseCount('inventory_movements', 1);
        try {
            $batch->update(['status' => StockPallet::STATUS_AVAILABLE, 'blocked_reason' => null]);
            $this->fail('La edición normal liberó una cuarentena.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }
        $rejectRelease = false;
        $this->patch($resolve, $decision)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    private function actor(string $role, Client $client, Warehouse $warehouse): User
    {
        $actor = User::factory()->create(['role_id' => Role::query()->where('slug', $role)->valueOrFail('id')]);
        OperationalTaskScope::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'user_id' => $actor->id, 'enabled' => true,
        ]);

        return $actor;
    }

    private function receiptWithLines(int ...$quantities): array
    {
        $receipt = GoodsReceipt::factory()->for($this->client)->create();
        $lines = array_map(fn (int $quantity) => GoodsReceiptLine::factory()
            ->for($receipt)->for($this->item)->for($this->location)->create([
                'sku' => $this->item->sku, 'description' => $this->item->description, 'quantity_units' => $quantity,
                'units_per_pallet' => 100, 'pallet_count' => 0, 'pico_units' => $quantity, 'lot' => 'LOTE-LAB',
            ]), $quantities);

        return [$receipt, ...$lines];
    }

    private function damagePayload(int $quantity): array
    {
        return [
            'reason' => 'Caja rota', 'quantity' => $quantity, 'operation_key' => (string) Str::uuid(),
            'evidence' => UploadedFile::fake()->createWithContent('prueba.pdf', "%PDF-1.4\n% Evidencia ficticia\n"),
        ];
    }

    private function record(GoodsReceipt $receipt, GoodsReceiptLine $line): ReceiptQuarantineCase
    {
        $payload = $this->damagePayload((int) $line->quantity_units);

        return app(ReceiptQuarantine::class)->record(
            $this->operator, $receipt, $line, $payload['quantity'], $payload['reason'], $payload['evidence'], $payload['operation_key'],
        );
    }

    private function assertTotals(InboundNotice $notice, array $totals): void
    {
        $summary = app(InboundNotices::class)->summary($notice)->sole();
        $this->assertSame($totals, [
            $summary['received_units'], $summary['excess_units'], $summary['admitted_units'],
            $summary['retained_units'], $summary['pending_retention_units'],
        ]);
    }

    private function assertRotation(StockPallet $batch, bool $visible): void
    {
        $dispatch = GoodsDispatch::factory()->for($this->client)->create();
        $line = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->for($this->item)->create(['sku' => $this->item->sku, 'lot' => $batch->lot]);
        foreach ([StockRotationPolicy::Fifo, StockRotationPolicy::Fefo] as $policy) {
            $this->client->forceFill(['stock_rotation_policy' => $policy])->save();
            $options = app(StockRotation::class)->options($dispatch->fresh())[$line->id];
            $this->assertSame($visible, $options->contains(fn (array $candidate) => $candidate['batch']->id === $batch->id));
        }
    }
}
