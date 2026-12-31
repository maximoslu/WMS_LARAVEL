<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\OperationalTaskScope;
use App\Models\ReturnCase;
use App\Models\ReturnLine;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use App\Services\Returns\ClientReturns;
use App\Services\Returns\ReturnWorkflow;
use App\Services\Stock\StockAvailability;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\ReturnFixture;
use Tests\TestCase;

final class MobileReturnReinspectionTest extends TestCase
{
    private const API = '/api/mobile/v1';

    private const PDF = "%PDF-1.4\n% Evidencia privada de laboratorio\n%%EOF";

    private const OBSERVATIONS = ['lot' => 'LOTE-DEV', 'units_per_pallet' => 10, 'pallet_count' => 0, 'peak_quantities' => '2'];

    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))
            || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config([
            'mobile.variant' => 'grouped', 'mobile.return_hold' => true, 'mobile.return_reinspection' => true,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false,
        ]);
        Storage::fake('local');
        Queue::fake();
    }

    public function test_reinspects_a_closed_held_return_without_changing_the_original_hold_and_recovers_the_receipt(): void
    {
        $fixture = ReturnFixture::make();
        [$case, $line, $quarantine, $holdReceipt] = $this->held($fixture, mobile: true);
        $queue = $this->queue($fixture);
        $operator = $this->headers($fixture['operator']);
        $admin = $this->headers($fixture['admin']);
        $customer = $this->headers($fixture['customer']);
        $outside = $this->headers(ReturnFixture::make()['operator']);
        $peerActor = User::factory()->withRole($fixture['operator']->role)->create(['active' => true]);
        OperationalTaskScope::query()->create([
            'user_id' => $peerActor->id, 'client_id' => $fixture['client']->id, 'warehouse_id' => $fixture['warehouse']->id, 'enabled' => true,
        ]);
        $peer = $this->headers($peerActor);
        $scope = collect($this->getJson(self::API.'/me', $operator)->assertOk()->json('capabilities'))->firstWhere('key', 'returns.reinspect');
        $this->assertSame([(string) $fixture['client']->id], array_column($scope['scopes'], 'clientId'));
        $this->assertSame([(string) $fixture['warehouse']->id], array_column($scope['scopes'], 'warehouseId'));
        $this->getJson(self::API.'/me', $admin)->assertOk()->assertJsonMissing(['key' => 'returns.reinspect']);
        $this->getJson($queue, $admin)->assertForbidden();
        $this->getJson($queue, $customer)->assertForbidden();
        $this->getJson($queue, $outside)->assertNotFound();

        $open = $this->getJson($queue, $operator)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseState', 'inspection')->json('items.0.precondition');
        $workflow = app(ReturnWorkflow::class);
        $workflow->execute($fixture['admin'], $case, 'close', ReturnFixture::key() + ['reason' => 'Cierre con retención activa']);
        $case->refresh();
        $item = $this->getJson($queue.'&limit=1', $operator)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseState', 'closed')->assertJsonPath('items.0.state', 'held')
            ->assertJsonPath('items.0.classification', 'damaged')->assertJsonPath('items.0.evidenceRecorded', true)
            ->assertJsonPath('items.0.receivedUnits', 2)->assertJsonPath('items.0.lot', 'LOTE-DEV')
            ->assertJsonMissingPath('items.0.observations')->assertJsonMissingPath('items.0.evidencePath')->json('items.0');
        $this->assertNotSame($open, $item['precondition']);

        $base = $this->linePath($case, $line);
        $key = (string) Str::uuid();
        $write = $operator + ['Idempotency-Key' => $key];
        $input = ['precondition' => $item['precondition'], 'reason' => 'Revisión conforme. Mercancía todavía retenida.'];
        $operation = $base.'/reinspection-operations/'.$key;
        $holdOperation = $base.'/hold-operations/'.$holdReceipt['operationKey'];
        $observations = $line->getRawOriginal('observations');
        $tables = $this->inventory();
        $evidencePath = $line->evidence_path;
        $evidenceHash = $line->evidence_hash;
        $events = $case->events()->count();
        Queue::fake();
        $this->getJson($operation, $operator)->assertNotFound();
        $this->postJson($base.'/reinspect-held', $input, $outside + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($base.'/reinspect-held', $input + ['lot' => 'ALTERADO'], $write)->assertUnprocessable();
        $this->postJson($base.'/reinspect-held', array_replace($input, ['reason' => " \t"]), $write)->assertUnprocessable();
        $this->postJson($base.'/reinspect-held', array_replace($input, ['precondition' => $open]), $write)->assertConflict();
        $this->assertDatabaseMissing('mobile_operation_receipts', ['operation_key' => $key]);

        $proof = $this->postJson($base.'/reinspect-held', $input, $write)->assertOk()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('caseId', $case->public_id)
            ->assertJsonPath('lineId', (string) $line->id)->assertJsonPath('quarantineId', (string) $quarantine->id)
            ->assertJsonPath('receivedUnits', 2)->assertJsonPath('state', 'held')->assertJsonPath('classification', 'conforming')
            ->assertJsonPath('evidenceRecorded', true)->assertJsonMissingPath('reason')
            ->assertJsonMissingPath('observations')->assertJsonMissingPath('evidencePath')->assertJsonMissingPath('evidenceHash')->json();
        $event = $case->events()->where('operation_key', $key)->sole();
        $this->assertSame('inspect', $event->action);
        $this->assertSame('internal', $event->visibility);
        $this->assertSame('held', $event->details['before']['state']);
        $this->assertSame('damaged', $event->details['before']['classification']);
        $this->assertSame('held', $event->details['after']['state']);
        $this->assertSame('conforming', $event->details['after']['classification']);
        $this->assertSame($events + 1, $case->events()->count());
        $line->refresh();
        $this->assertSame($observations, $line->getRawOriginal('observations'));
        $this->assertSame($evidencePath, $line->evidence_path);
        $this->assertSame($evidenceHash, $line->evidence_hash);
        $this->assertSame(self::PDF, Storage::disk('local')->get($evidencePath));
        $this->assertSame([$evidencePath], Storage::disk('local')->allFiles());
        $this->assertSame('closed', $case->refresh()->state);
        $this->assertSame('held', $line->state);
        $this->assertSame(0, app(StockAvailability::class)->eligibleUnits($quarantine->stockPallet));
        $this->assertEquals($tables, $this->inventory());
        $this->assertDatabaseCount('mobile_operation_receipts', 2);
        Queue::assertNothingPushed();
        $this->getJson($queue, $operator)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($holdOperation, $admin)->assertOk()->assertExactJson($holdReceipt);
        $this->getJson($operation, $peer)->assertNotFound();
        $this->deleteJson(self::API.'/auth/sessions/current', [], $operator)->assertNoContent();
        $this->getJson($operation, $operator)->assertUnauthorized();

        $resumed = $this->headers($fixture['operator']);
        $this->getJson($operation, $resumed)->assertOk()->assertExactJson($proof);
        $this->postJson($base.'/reinspect-held', $input, $resumed + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($proof);
        $this->postJson($base.'/reinspect-held', array_replace($input, ['reason' => 'Otro motivo']), $resumed + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($base.'/reinspect-held', $input, $resumed + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();

        $workflow->execute($fixture['admin'], $case, 'decide', ReturnFixture::key() + [
            'line_id' => $line->id, 'outcome' => 'accept', 'reason' => 'Liberación WMS posterior', 'location_id' => $fixture['destination']->id,
        ]);
        $this->assertSame('accepted', $line->refresh()->state);
        $this->getJson($operation, $resumed)->assertOk()->assertExactJson($proof);
        OperationalTaskScope::query()->where('user_id', $fixture['operator']->id)->update(['enabled' => false]);
        $this->getJson($operation, $resumed)->assertForbidden();
    }

    public function test_rejects_stale_web_inspection_bad_evidence_and_inactive_hold_and_rolls_back_a_failed_event(): void
    {
        $fixture = ReturnFixture::make();
        [$case, $line, $quarantine] = $this->held($fixture, mobile: false);
        $queue = $this->queue($fixture);
        $session = $this->headers($fixture['operator']);
        $base = $this->linePath($case, $line);
        $key = (string) Str::uuid();
        $write = $session + ['Idempotency-Key' => $key];
        $input = ['precondition' => $this->getJson($queue, $session)->assertOk()->json('items.0.precondition'), 'reason' => 'Revisión sintética'];
        $this->inspect($fixture['operator'], $case, $line);
        $this->postJson($base.'/reinspect-held', $input, $write)->assertConflict();

        $input['precondition'] = $this->getJson($queue, $session)->assertOk()->json('items.0.precondition');
        $line->refresh();
        Storage::disk('local')->put($line->evidence_path, self::PDF."\n% cambios fuera del expediente");
        $this->postJson($base.'/reinspect-held', $input, $write)->assertConflict();
        Storage::disk('local')->delete($line->evidence_path);
        $this->getJson($queue, $session)->assertOk()->assertJsonCount(0, 'items');
        $this->postJson($base.'/reinspect-held', $input, $write)->assertConflict();
        Storage::disk('local')->put($line->evidence_path, self::PDF);

        $batch = DB::table('stock_pallets')->where('id', $quarantine->stock_pallet_id);
        $batch->update(['active' => false]);
        $this->getJson($queue, $session)->assertOk()->assertJsonCount(0, 'items');
        $this->postJson($base.'/reinspect-held', $input, $write)->assertConflict();
        $batch->update(['active' => true]);

        $before = $line->fresh()->getAttributes();
        $tables = $this->inventory();
        Queue::fake();
        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "return_events"')) {
                throw new RuntimeException('fixture: falló el evento de reinspección');
            }
        });
        $this->postJson($base.'/reinspect-held', $input, $write)->assertInternalServerError();
        $this->assertDatabaseMissing('mobile_operation_receipts', ['operation_key' => $key]);
        $this->assertDatabaseMissing('return_events', ['operation_key' => $key]);
        $this->assertSame($before, $line->refresh()->getAttributes());
        $this->assertEquals($tables, $this->inventory());
        $this->assertSame(self::PDF, Storage::disk('local')->get($line->evidence_path));
        Queue::assertNothingPushed();
        $fail = false;

        $this->postJson($base.'/reinspect-held', $input, $write)->assertOk()->assertJsonPath('classification', 'conforming');
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertSame(1, $case->events()->where('operation_key', $key)->count());
        $this->assertEquals($tables, $this->inventory());
    }

    private function held(array $fixture, bool $mobile): array
    {
        $workflow = app(ReturnWorkflow::class);
        if ($mobile) {
            $requested = app(ClientReturns::class)->request($fixture['customer'], $fixture['dispatch']->id, [
                ['movement_id' => $fixture['original']->id, 'quantity' => 3],
            ], 'Devolución sintética de tres unidades', (string) Str::uuid(), null);
            $case = ReturnCase::query()->where('public_id', $requested['public_id'])->sole();
            $line = ReturnFixture::inspectTwoReturnedUnits($fixture, $case);
        } else {
            [$case, $line] = ReturnFixture::inspected($fixture, 2, 3);
        }

        $this->inspect($fixture['operator'], $case, $line, UploadedFile::fake()->createWithContent('evidencia.pdf', self::PDF));
        $location = Location::factory()->for($fixture['warehouse'])->create(['active' => true, 'code' => 'RET-REINSPECCION']);
        LocationCapacitySetting::query()->create([
            'location_id' => $location->id, 'version' => 1, 'facts' => ['use' => ['status' => 'accredited', 'value' => 'quarantine']],
        ]);
        $receipt = null;
        if ($mobile) {
            $session = $this->headers($fixture['admin']);
            $candidate = $this->getJson(self::API.'/returns/hold-queue?'.$this->pair($fixture), $session)
                ->assertOk()->assertJsonCount(1, 'items')->json('items.0.precondition');
            $receipt = $this->postJson($this->linePath($case, $line).'/hold', [
                'precondition' => $candidate, 'locationId' => (string) $location->id, 'reason' => 'Retención previa',
            ], $session + ['Idempotency-Key' => (string) Str::uuid()])->assertOk()->json();
        } else {
            $workflow->execute($fixture['admin'], $case, 'decide', ReturnFixture::key() + [
                'line_id' => $line->id, 'outcome' => 'hold', 'location_id' => $location->id, 'reason' => 'Retención Web previa',
            ]);
        }

        return [$case->refresh(), $line->refresh(), $line->receipt->quarantineCases()->sole(), $receipt];
    }

    private function inspect(User $actor, ReturnCase $case, ReturnLine $line, ?UploadedFile $file = null): void
    {
        app(ReturnWorkflow::class)->execute($actor, $case, 'inspect', ReturnFixture::key() + [
            'line_id' => $line->id, 'classification' => 'damaged', 'reason' => 'Daño documentado previamente',
        ] + self::OBSERVATIONS, $file);
    }

    private function inventory(): array
    {
        return array_map(fn (string $table): array => DB::table($table)->orderBy('id')->get()->all(), [
            'stock_pallets', 'inventory_movements', 'goods_receipts', 'goods_receipt_lines',
            'receipt_quarantine_cases', 'logistic_units', 'audit_logs',
        ]);
    }

    private function queue(array $fixture): string
    {
        return self::API.'/returns/held-inspection-queue?'.$this->pair($fixture);
    }

    private function pair(array $fixture): string
    {
        return http_build_query(['clientId' => $fixture['client']->id, 'warehouseId' => $fixture['warehouse']->id]);
    }

    private function linePath(ReturnCase $case, ReturnLine $line): string
    {
        return self::API.'/returns/'.$case->public_id.'/lines/'.$line->id;
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password', ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
