<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Jobs\ProcessGoodsReceiptDocumentNotificationsJob;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\OperationalTaskScope;
use App\Models\ReceiptQuarantineCase;
use App\Models\ReturnCase;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use App\Services\Returns\ClientReturns;
use App\Services\Returns\ReturnWorkflow;
use App\Services\Stock\StockAvailability;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\ReturnFixture;
use Tests\TestCase;

final class MobileReturnHoldTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1';

    private const PDF = "%PDF-1.4\n% Evidencia privada de ensayo\n%%EOF";

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config(['mobile.variant' => 'grouped', 'mobile.return_hold' => true]);
        Storage::fake('local');
        Queue::fake();
    }

    public function test_keeps_two_units_in_quarantine_without_increasing_availability(): void
    {
        $fixture = ReturnFixture::make();
        $case = $this->inspect($fixture, evidence: true);
        $noEvidence = $this->inspect($fixture, evidence: false);
        $other = ReturnFixture::make();
        $foreign = $this->inspect($other, evidence: true);
        $location = $this->quarantineLocation($fixture, 'CUARENTENA-MOVIL-A');
        $otherLocation = $this->quarantineLocation($other, 'CUARENTENA-MOVIL-B');
        $line = $case->lines()->sole();
        $session = $this->headers($fixture['admin']);
        $outside = $this->headers($other['admin']);

        $peerActor = User::factory()->withRole($fixture['admin']->role)->create(['active' => true]);
        OperationalTaskScope::query()->create([
            'user_id' => $peerActor->id, 'client_id' => $fixture['client']->id, 'warehouse_id' => $fixture['warehouse']->id, 'enabled' => true,
        ]);
        $peer = $this->headers($peerActor);
        $queue = self::API.'/returns/hold-queue?'.$this->pair($fixture);
        $locations = self::API.'/returns/hold-locations?'.$this->pair($fixture);
        $scope = collect($this->getJson(self::API.'/me', $session)->assertOk()->json('capabilities'))->firstWhere('key', 'returns.hold');
        $this->assertSame([(string) $fixture['client']->id], array_column($scope['scopes'], 'clientId'));
        $this->assertSame([(string) $fixture['warehouse']->id], array_column($scope['scopes'], 'warehouseId'));
        $this->getJson($queue, $outside)->assertNotFound();
        $this->getJson($queue, $this->headers($fixture['operator']))->assertForbidden();
        $this->getJson($locations, $outside)->assertNotFound();
        $this->getJson($locations, $session)->assertOk()->assertExactJson([
            'clientId' => (string) $fixture['client']->id, 'warehouseId' => (string) $fixture['warehouse']->id,
            'items' => [['id' => (string) $location->id, 'code' => $location->code]], 'page' => 1, 'nextPage' => null,
        ]);
        $this->getJson($locations.'&query=MOVIL-B', $session)->assertOk()->assertJsonCount(0, 'items');

        $evidencePath = $line->evidence_path;
        $evidenceHash = $line->evidence_hash;
        Storage::disk('local')->delete($evidencePath);
        $this->getJson($queue, $session)->assertOk()->assertJsonCount(0, 'items');
        Storage::disk('local')->put($evidencePath, self::PDF);
        $candidate = $this->getJson($queue, $session)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $case->public_id)->assertJsonPath('items.0.receivedUnits', 2)
            ->assertJsonPath('items.0.expectedUnits', 3)->assertJsonPath('items.0.classification', 'damaged')
            ->assertJsonPath('items.0.evidenceRecorded', true)->assertJsonMissingPath('items.0.evidencePath')->json('items.0');

        $base = self::API.'/returns/'.$case->public_id.'/lines/'.$line->id;
        $key = (string) Str::uuid();
        $receiptPath = $base.'/hold-operations/'.$key;
        $body = ['precondition' => $candidate['precondition'], 'locationId' => (string) $location->id, 'reason' => 'Conservar las unidades dañadas'];
        $command = $session + ['Idempotency-Key' => $key];
        $inventoryBefore = InventoryMovement::query()->count();
        $availableBefore = $this->available($fixture);
        $stockBefore = StockPallet::query()->where('client_id', $fixture['client']->id)->sum('quantity_units');
        $evidenceBefore = Storage::disk('local')->allFiles();
        $this->getJson($receiptPath, $session)->assertNotFound();
        $this->postJson($base.'/hold', $body, $outside + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($base.'/hold', array_replace($body, ['locationId' => (string) $otherLocation->id]), $command)->assertUnprocessable();
        $this->postJson($base.'/hold', array_replace($body, ['locationId' => (string) $fixture['destination']->id]), $command)->assertUnprocessable();
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);

        $proof = $this->postJson($base.'/hold', $body, $command)->assertOk()
            ->assertJsonPath('state', 'held')->assertJsonPath('receivedUnits', 2)->assertJsonPath('locationId', (string) $location->id)
            ->assertJsonMissingPath('evidencePath')->assertJsonMissingPath('evidenceHash')->json();
        $hold = ReceiptQuarantineCase::query()->findOrFail((int) $proof['quarantineId']);
        $entry = GoodsReceipt::query()->findOrFail($hold->goods_receipt_id);
        $batch = StockPallet::query()->findOrFail($hold->stock_pallet_id);
        $movement = InventoryMovement::query()->findOrFail((int) $proof['movementId']);
        $this->assertSame('entrada-'.$entry->id, $proof['receiptId']);
        $this->assertSame(GoodsReceipt::STATUS_CONFIRMED, $entry->status);
        $this->assertSame(ReceiptQuarantineCase::HELD, $hold->status);
        $this->assertSame($evidencePath, $hold->evidence_path);
        $this->assertSame($evidenceHash, $hold->evidence_hash);
        $this->assertSame($key, $hold->operation_key);
        $this->assertSame(2, (int) $hold->quantity_units);
        $this->assertSame(StockPallet::STATUS_BLOCKED, $batch->status);
        $this->assertSame(0, app(StockAvailability::class)->eligibleUnits($batch));
        $this->assertSame(InventoryMovement::RECEIPT, $movement->movement_type);
        $this->assertSame(2, (int) $movement->units_delta);
        $this->assertSame(StockPallet::STATUS_BLOCKED, $movement->metadata['status_after']);
        $this->assertSame($hold->id, $movement->metadata['quarantine_case_id']);
        $this->assertSame($availableBefore, $this->available($fixture));
        $this->assertSame((int) $stockBefore + 2, (int) StockPallet::query()->where('client_id', $fixture['client']->id)->sum('quantity_units'));
        $this->assertSame($inventoryBefore + 1, InventoryMovement::query()->count());
        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('receipt_quarantine_cases', 1);
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertSame(1, $case->events()->where('action', 'decide')->count());
        $this->assertSame('inspection', $case->refresh()->state);
        $this->assertSame('inspected', $foreign->lines()->sole()->state);
        $this->assertSame('inspected', $noEvidence->lines()->sole()->state);
        $this->assertSame($evidenceBefore, Storage::disk('local')->allFiles());
        Queue::assertNotPushed(ProcessGoodsReceiptDocumentNotificationsJob::class);

        $workflow = app(ReturnWorkflow::class);
        $workflow->execute($fixture['admin'], $case, 'close', ReturnFixture::key() + ['reason' => 'Cierre con retención activa']);
        $this->deleteJson(self::API.'/auth/sessions/current', [], $session)->assertNoContent();
        $resumed = $this->headers($fixture['admin']);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($proof);
        $this->postJson($base.'/hold', $body, $resumed + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($proof);
        $this->postJson($base.'/hold', array_replace($body, ['reason' => 'Otro motivo']), $resumed + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($base.'/hold', $body, $resumed + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->getJson($receiptPath, $peer)->assertNotFound();
        $this->getJson($receiptPath, $outside)->assertNotFound();
        $this->getJson($queue, $resumed)->assertOk()->assertJsonCount(0, 'items');
        $this->assertSame(ReceiptQuarantineCase::HELD, $hold->refresh()->status);
        $this->assertSame($inventoryBefore + 1, InventoryMovement::query()->count());

        OperationalTaskScope::query()->where('user_id', $fixture['admin']->id)->update(['enabled' => false]);
        $this->getJson($receiptPath, $resumed)->assertForbidden();
    }

    public function test_rechecks_evidence_and_rolls_back_receipt_quarantine_stock_and_ledger_on_failure(): void
    {
        $fixture = ReturnFixture::make();
        $case = $this->inspect($fixture, evidence: true);
        $line = $case->lines()->sole();
        $location = $this->quarantineLocation($fixture, 'CUARENTENA-ROLLBACK');
        $session = $this->headers($fixture['admin']);
        $queue = self::API.'/returns/hold-queue?'.$this->pair($fixture);
        $candidate = $this->getJson($queue, $session)->assertOk()->json('items.0.precondition');
        $body = ['precondition' => $candidate, 'locationId' => (string) $location->id, 'reason' => 'Retención tras cotejo'];
        $base = self::API.'/returns/'.$case->public_id.'/lines/'.$line->id;
        $key = (string) Str::uuid();
        $command = $session + ['Idempotency-Key' => $key];
        $proof = $base.'/hold-operations/'.$key;
        $stockTables = ['inventory_movements', 'stock_pallets', 'goods_receipts', 'goods_receipt_lines',
            'receipt_quarantine_cases', 'logistic_units', 'return_lines'];
        $snapshot = fn (): array => array_map(fn (string $table): array => DB::table($table)->orderBy('id')->get()->all(), $stockTables);
        $before = $snapshot();
        Queue::fake();

        Storage::disk('local')->put($line->evidence_path, self::PDF."\n% fichero alterado");
        $this->postJson($base.'/hold', $body, $command)->assertConflict();
        $this->assertEquals($before, $snapshot());
        $this->assertDatabaseMissing('mobile_operation_receipts', ['operation_key' => $key]);
        Storage::disk('local')->put($line->evidence_path, self::PDF);

        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "return_events"')) {
                throw new RuntimeException('fixture: falló el evento de retención');
            }
        });
        $this->postJson($base.'/hold', $body, $command)->assertInternalServerError();
        $this->assertEquals($before, $snapshot());
        $this->assertDatabaseMissing('mobile_operation_receipts', ['operation_key' => $key]);
        $this->assertDatabaseMissing('return_events', ['operation_key' => $key]);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'receipt_quarantine_held']);
        $this->getJson($proof, $session)->assertNotFound();
        $this->assertSame(self::PDF, Storage::disk('local')->get($line->evidence_path));
        $this->assertSame([$line->evidence_path], Storage::disk('local')->allFiles());
        Queue::assertNothingPushed();
        $fail = false;

        $this->postJson($base.'/hold', $body, $command)->assertOk()->assertJsonPath('state', 'held');
        $this->getJson($proof, $session)->assertOk()->assertJsonPath('receivedUnits', 2);
        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('receipt_quarantine_cases', 1);
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
    }

    public function test_releases_reviewed_held_units_to_an_available_location_without_a_second_receipt(): void
    {
        config(['mobile.return_held_release' => true]);
        $fixture = ReturnFixture::make();
        $case = $this->inspect($fixture, evidence: true);
        $line = $case->lines()->sole();
        $location = $this->quarantineLocation($fixture, 'CUARENTENA-LIBERACION');
        $destination = $fixture['destination'];
        LocationCapacitySetting::query()->updateOrCreate(['location_id' => $destination->id], [
            'version' => 1, 'facts' => ['use' => ['status' => 'accredited', 'value' => 'available']],
        ]);
        $session = $this->headers($fixture['admin']);
        $pair = $this->pair($fixture);
        $base = self::API.'/returns/'.$case->public_id.'/lines/'.$line->id;
        $holdKey = (string) Str::uuid();
        $queue = self::API.'/returns/release-hold-queue?'.$pair;
        $before = $this->available($fixture);
        $held = $this->postJson($base.'/hold', [
            'precondition' => $this->getJson(self::API.'/returns/hold-queue?'.$pair, $session)->assertOk()->json('items.0.precondition'),
            'locationId' => (string) $location->id, 'reason' => 'Retención ficticia de control',
        ], $session + ['Idempotency-Key' => $holdKey])->assertOk()->json();
        $this->getJson($queue, $session)->assertOk()->assertJsonCount(0, 'items');
        $this->assertSame($before, $this->available($fixture));
        $workflow = app(ReturnWorkflow::class);
        $workflow->execute($fixture['admin'], $case, 'close', ReturnFixture::key() + ['reason' => 'Cierre con retención activa']);
        $workflow->execute($fixture['operator'], $case, 'inspect', ReturnFixture::key() + [
            'reason' => 'Revisión conforme de la línea retenida', 'line_id' => $line->id, 'classification' => 'conforming',
            'lot' => $fixture['original']->lot, 'units_per_pallet' => 10, 'pallet_count' => 0, 'peak_quantities' => '2',
        ]);
        $given = $this->getJson($queue, $session)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $case->public_id)->assertJsonPath('items.0.precondition', null);
        $this->assertNull($given->json('items.0.precondition'));
        app(ClientReturns::class)->respond($fixture['customer'], $case->public_id, 'approved', 'Conformidad sintética', (string) Str::uuid());
        $review = $this->getJson($queue, $session)->assertOk()->assertJsonPath('items.0.receivedUnits', 2)
            ->assertJsonPath('items.0.quarantineId', $held['quarantineId'])->json('items.0.precondition');
        $locations = $this->getJson(self::API.'/returns/release-hold-locations?'.$pair, $session)->assertOk()->json('items');
        $this->assertContains((string) $destination->id, array_column($locations, 'id'));
        $this->assertNotContains((string) $location->id, array_column($locations, 'id'));
        $key = (string) Str::uuid();
        $receiptPath = $base.'/release-hold-operations/'.$key;
        $reason = 'Libera tras inspección y conformidad';
        $body = ['precondition' => $review, 'locationId' => (string) $destination->id, 'reason' => $reason];
        $header = $session + ['Idempotency-Key' => $key];
        $movementsBefore = InventoryMovement::query()->count();

        $this->postJson($base.'/release-hold', ['locationId' => (string) $location->id] + $body, $header)->assertUnprocessable();
        $this->postJson($base.'/release-hold', ['precondition' => str_repeat('0', 64)] + $body, $header)->assertConflict();
        $this->getJson($receiptPath, $session)->assertNotFound();
        $this->assertSame($movementsBefore, InventoryMovement::query()->count());
        $proof = $this->postJson($base.'/release-hold', $body, $header)->assertOk()->assertJsonPath('state', 'accepted')
            ->assertJsonPath('releasedUnits', 2)->assertJsonPath('unitsDelta', 0)->assertJsonPath('receiptId', $held['receiptId'])
            ->assertJsonPath('locationId', (string) $destination->id)->json();

        $this->assertSame($before + 2, $this->available($fixture));
        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('inventory_movements', $movementsBefore + 2);
        $this->assertDatabaseHas('inventory_movements', [
            'id' => (int) $proof['unblockMovementId'], 'movement_type' => InventoryMovement::UNBLOCK, 'units_delta' => 0,
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'id' => (int) $proof['transferMovementId'], 'movement_type' => InventoryMovement::TRANSFER, 'units_delta' => 0,
        ]);
        $quarantine = ReceiptQuarantineCase::query()->findOrFail((int) $held['quarantineId']);
        $this->assertSame(ReceiptQuarantineCase::RELEASED, $quarantine->status);
        $this->assertSame(self::PDF, Storage::disk('local')->get($quarantine->evidence_path));
        $this->assertSame('closed', $case->refresh()->state);
        $this->assertSame('accepted', $line->refresh()->state);
        $this->deleteJson(self::API.'/auth/sessions/current', [], $session)->assertNoContent();

        $resumed = $this->headers($fixture['admin']);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($proof);
        $this->getJson($base.'/hold-operations/'.$holdKey, $resumed)->assertOk()->assertExactJson($held);
        $this->postJson($base.'/release-hold', $body, $resumed + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($proof);
        $this->postJson($base.'/release-hold', ['reason' => 'Otro motivo'] + $body, $resumed + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->getJson($queue, $resumed)->assertOk()->assertJsonCount(0, 'items');
        $this->assertDatabaseCount('inventory_movements', $movementsBefore + 2);
    }

    private function inspect(array $fixture, bool $evidence): ReturnCase
    {
        $requested = app(ClientReturns::class)->request($fixture['customer'], $fixture['dispatch']->id, [
            ['movement_id' => $fixture['original']->id, 'quantity' => 3],
        ], 'Devolución sintética de tres unidades', (string) Str::uuid(), null);
        $case = ReturnCase::query()->where('public_id', $requested['public_id'])->sole();
        $line = ReturnFixture::inspectTwoReturnedUnits($fixture, $case, requiresClientDecision: true);
        if ($evidence) {
            app(ReturnWorkflow::class)->execute($fixture['operator'], $case, 'inspect', ReturnFixture::key() + [
                'reason' => 'Daño documentado', 'line_id' => $line->id, 'classification' => 'damaged', 'lot' => $fixture['original']->lot,
                'units_per_pallet' => 10, 'pallet_count' => 0, 'peak_quantities' => '2',
            ], UploadedFile::fake()->createWithContent('inspeccion.pdf', self::PDF));
        }

        return $case;
    }

    private function quarantineLocation(array $fixture, string $code): Location
    {
        $location = Location::factory()->for($fixture['warehouse'])->create(['active' => true, 'code' => $code]);
        LocationCapacitySetting::query()->create([
            'location_id' => $location->id, 'version' => 1, 'facts' => ['use' => ['status' => 'accredited', 'value' => 'quarantine']],
        ]);

        return $location;
    }

    private function available(array $fixture): int
    {
        return StockPallet::query()->with('item')->where('client_id', $fixture['client']->id)->get()
            ->sum(app(StockAvailability::class)->eligibleUnits(...));
    }

    private function pair(array $fixture): string
    {
        return http_build_query(['clientId' => $fixture['client']->id, 'warehouseId' => $fixture['warehouse']->id]);
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password', ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
