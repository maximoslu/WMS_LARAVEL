<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\OperationalTaskScope;
use App\Models\ReturnCase;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use App\Services\Returns\ClientReturns;
use App\Services\Returns\ReturnWorkflow;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\ReturnFixture;
use Tests\TestCase;

final class MobileReturnEvidenceInspectionTest extends TestCase
{
    private const API = '/api/mobile/v1';

    private const PDF = "%PDF-1.4\n% Evidencia de inspección sintética\n%%EOF";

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
            'mobile.variant' => 'grouped', 'mobile.return_inspection' => false, 'mobile.return_inspection_evidence' => true,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false,
        ]);
        Storage::fake('local');
        Queue::fake();
    }

    public function test_private_evidence_is_bound_to_the_bytes_actor_and_canonical_inspection(): void
    {
        [$fixture, $case] = $this->pendingReturn();
        $line = $case->lines()->sole();
        $operator = $fixture['operator'];
        $session = $this->headers($operator);
        $peerActor = User::factory()->withRole($operator->role)->create(['active' => true]);
        OperationalTaskScope::query()->create([
            'user_id' => $peerActor->id, 'client_id' => $fixture['client']->id, 'warehouse_id' => $fixture['warehouse']->id, 'enabled' => true,
        ]);
        $peer = $this->headers($peerActor);
        [$other] = $this->pendingReturn();
        Queue::fake();
        $outside = $this->headers($other['operator']);
        $admin = $this->headers($fixture['admin']);
        $queue = $this->queue($fixture);
        $base = self::API.'/returns/'.$case->public_id.'/lines/'.$line->id;
        $uri = $base.'/inspect-with-evidence';
        $key = (string) Str::uuid();
        $receiptPath = $base.'/evidence-inspection-operations/'.$key;
        $meta = $this->metadata($queue, $session);

        $this->getJson(self::API.'/me', $session)->assertOk()
            ->assertJsonFragment(['key' => 'returns.inspect.evidence'])->assertJsonMissing(['key' => 'returns.inspect']);
        $this->getJson($queue, $peer)->assertOk()->assertJsonCount(1, 'items');
        $this->getJson($queue, $outside)->assertNotFound();
        $this->getJson($queue, $admin)->assertForbidden();
        $this->getJson($receiptPath, $session)->assertNotFound();
        $this->postJson($base.'/inspect', ['precondition' => $meta['precondition'], 'reason' => 'Sin adjunto'],
            $session + ['Idempotency-Key' => $key])->assertNotFound();

        $this->postJson($uri, $meta, $session + ['Idempotency-Key' => $key])->assertStatus(415);
        $this->postUpload($uri, $key, '[1,2]', self::pdf(), $session)->assertUnprocessable();
        $this->postUpload($uri, $key, $meta + ['storagePath' => 'inventado'], self::pdf(), $session)->assertUnprocessable();
        $this->postUpload($uri, $key, array_replace($meta, ['classification' => 'conforming']), self::pdf(), $session)->assertUnprocessable();
        $this->postUpload($uri, $key, $meta, null, $session)->assertUnprocessable();
        $this->postUpload($uri, $key, $meta, self::pdf()->size(10241), $session)->assertUnprocessable();
        $this->postUpload($uri, $key, str_repeat('a', 32769), self::pdf(), $session)->assertStatus(413);
        $spoof = UploadedFile::fake()->createWithContent('falso.pdf', '<html>Archivo de texto</html>');
        $forgedMime = new UploadedFile($spoof->getPathname(), 'falso.pdf', 'application/pdf', test: true);
        $this->postUpload($uri, $key, $meta, $forgedMime, $session)->assertUnprocessable();
        $this->postUpload($uri, $key, $meta, self::pdf(), $outside)->assertNotFound();
        $this->assertSame([], Storage::disk('local')->files('return-inspections'));

        $inventory = DB::table('inventory_movements')->orderBy('id')->get()->all();
        $stock = DB::table('stock_pallets')->orderBy('id')->get()->all();
        $response = $this->postUpload($uri, $key, $meta, self::pdf(), $session)->assertOk()
            ->assertJsonPath('caseId', $case->public_id)->assertJsonPath('lineId', (string) $line->id)
            ->assertJsonPath('classification', 'damaged')->assertJsonPath('state', 'inspected')
            ->assertJsonPath('evidenceRecorded', true)->assertJsonPath('receivedUnits', 2)
            ->assertJsonMissingPath('evidencePath')->assertJsonMissingPath('evidenceHash')->assertJsonMissingPath('reason');
        $line->refresh();
        $record = $case->events()->where('action', 'inspect')->sole();
        $this->assertSame('internal', $record->visibility);
        $this->assertSame(true, $record->details['evidence_recorded']);
        $this->assertSame($operator->id, $record->user_id);
        $this->assertSame('application/pdf', $line->evidence_mime);
        $this->assertSame(hash('sha256', self::PDF), $line->evidence_hash);
        $this->assertStringStartsWith('return-inspections/', $line->evidence_path);
        $this->assertStringNotContainsString('comprobante.pdf', $line->evidence_path);
        $this->assertSame(self::PDF, Storage::disk('local')->get($line->evidence_path));

        $this->postUpload($uri, $key, $meta, self::pdf(self::PDF."\n% otros bytes"), $session)->assertConflict()
            ->assertJsonPath('code', 'idempotency_conflict');
        $this->postUpload($uri, $key, array_replace($meta, ['reason' => 'Otro motivo']), self::pdf(), $session)->assertConflict()
            ->assertJsonPath('code', 'idempotency_conflict');
        $this->postUpload($uri, $key, $meta, self::pdf(), $peer)->assertNotFound();
        $this->postUpload($uri, (string) Str::uuid(), $meta, self::pdf(), $session)->assertConflict();
        $this->deleteJson(self::API.'/auth/sessions/current', [], $session)->assertNoContent();

        $resumed = $this->headers($operator);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($response->json());
        $this->postUpload($uri, $key, array_reverse($meta, preserve_keys: true), self::pdf(), $resumed)
            ->assertOk()->assertExactJson($response->json());
        $this->getJson($receiptPath, $peer)->assertNotFound();
        $this->getJson($receiptPath, $outside)->assertNotFound();
        $privateDownload = route('returns.evidence', [$case, $line]);
        $this->actingAs($other['operator'])->get($privateDownload)->assertNotFound();
        $this->actingAs($fixture['admin'])->get($privateDownload)->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertStreamedContent(self::PDF);
        app(ReturnWorkflow::class)->execute($operator, $case, 'inspect', ReturnFixture::key() + [
            'reason' => 'Revisión posterior en WMS', 'line_id' => $line->id, 'classification' => 'conforming', 'lot' => 'LOTE-DEV',
        ]);
        $this->assertSame('conforming', $line->refresh()->classification);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($response->json());
        $this->getJson(self::API.'/portal/returns/'.$case->public_id, $this->headers($fixture['customer']))
            ->assertOk()->assertJsonMissing(['message' => $meta['reason']]);
        OperationalTaskScope::query()->where('user_id', $operator->id)->update(['enabled' => false]);
        $this->getJson($receiptPath, $resumed)->assertForbidden();

        $this->assertSame([$line->evidence_path], Storage::disk('local')->files('return-inspections'));
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertSame(1, $case->events()->where('action', 'inspect')->where('operation_key', $key)->count());
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertEquals($inventory, DB::table('inventory_movements')->orderBy('id')->get()->all());
        $this->assertEquals($stock, DB::table('stock_pallets')->orderBy('id')->get()->all());
        Queue::assertNothingPushed();
    }

    public function test_inner_and_outer_rollback_remove_only_the_attempted_private_file(): void
    {
        [$fixture, $case] = $this->pendingReturn();
        $line = $case->lines()->sole();
        $session = $this->headers($fixture['operator']);
        $base = self::API.'/returns/'.$case->public_id.'/lines/'.$line->id;
        $meta = $this->metadata($this->queue($fixture), $session);
        $key = (string) Str::uuid();
        $otherEvidence = 'return-inspections/otra-evidencia.pdf';
        Storage::disk('local')->put($otherEvidence, self::PDF);
        $fault = null;
        $during = [];
        DB::listen(static function (QueryExecuted $query) use (&$fault, &$during): void {
            if ($fault !== null && str_starts_with($query->sql, $fault)) {
                $during = Storage::disk('local')->files('return-inspections');

                throw new RuntimeException('fixture: falló la transacción de evidencia');
            }
        });

        foreach (['insert into "return_events"', 'update "mobile_operation_receipts"'] as $faultQuery) {
            $fault = $faultQuery;
            $during = [];
            $this->postUpload($base.'/inspect-with-evidence', $key, $meta, self::pdf(), $session)->assertInternalServerError();
            $this->assertCount(2, $during);
            $this->assertSame([$otherEvidence], Storage::disk('local')->files('return-inspections'));
            $this->assertSame('pending', $line->refresh()->state);
            $this->assertNull($line->evidence_path);
            $this->assertDatabaseMissing('return_events', ['operation_key' => $key]);
            $this->assertDatabaseMissing('mobile_operation_receipts', ['operation_key' => $key]);
            $this->getJson($base.'/evidence-inspection-operations/'.$key, $session)->assertNotFound();
        }
        $fault = null;
        $this->postUpload($base.'/inspect-with-evidence', $key, $meta, self::pdf(), $session)->assertOk();
        $this->assertCount(2, Storage::disk('local')->files('return-inspections'));
        $this->assertSame(self::PDF, Storage::disk('local')->get($otherEvidence));
        $this->assertSame(self::PDF, Storage::disk('local')->get($line->refresh()->evidence_path));
    }

    public function test_commit_retry_confirms_one_file_and_recovers_its_receipt(): void
    {
        [$fixture, $case] = $this->pendingReturn();
        $line = $case->lines()->sole();
        $session = $this->headers($fixture['operator']);
        $base = self::API.'/returns/'.$case->public_id.'/lines/'.$line->id;
        $meta = $this->metadata($this->queue($fixture), $session);
        $key = (string) Str::uuid();

        $commits = 0;
        Event::listen(TransactionCommitting::class, static function () use ($key, &$commits): void {
            if (! DB::table('mobile_operation_receipts')->where('operation_key', $key)->whereNotNull('completed_at')->exists()) {
                return;
            }
            $commits++;
            if ($commits === 1) {
                throw new RuntimeException('database is locked');
            }
        });

        $proof = $this->postUpload($base.'/inspect-with-evidence', $key, $meta, self::pdf(), $session)
            ->assertOk()->assertJsonPath('evidenceRecorded', true)->json();
        $this->assertSame(2, $commits);
        $this->assertSame(1, $case->events()->where('action', 'inspect')->count());
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertSame([$line->refresh()->evidence_path], Storage::disk('local')->files('return-inspections'));
        $this->getJson($base.'/evidence-inspection-operations/'.$key, $session)->assertOk()->assertExactJson($proof);
    }

    public function test_exhausted_commit_retries_rollback_and_remove_the_attempted_file(): void
    {
        [$fixture, $case] = $this->pendingReturn();
        $line = $case->lines()->sole();
        $session = $this->headers($fixture['operator']);
        $base = self::API.'/returns/'.$case->public_id.'/lines/'.$line->id;
        $meta = $this->metadata($this->queue($fixture), $session);
        $key = (string) Str::uuid();
        $commits = 0;
        Event::listen(TransactionCommitting::class, static function () use ($key, &$commits): void {
            if (DB::table('mobile_operation_receipts')->where('operation_key', $key)->whereNotNull('completed_at')->exists()) {
                $commits++;

                throw new RuntimeException('database is locked');
            }
        });

        $this->postUpload($base.'/inspect-with-evidence', $key, $meta, self::pdf(), $session)->assertInternalServerError();
        $this->assertSame(3, $commits);
        $this->assertFalse(DB::connection()->getPdo()->inTransaction());
        $this->assertSame('pending', $line->refresh()->state);
        $this->assertNull($line->evidence_path);
        $this->assertDatabaseMissing('return_events', ['operation_key' => $key]);
        $this->assertDatabaseMissing('mobile_operation_receipts', ['operation_key' => $key]);
        $this->assertSame([], Storage::disk('local')->files('return-inspections'));
    }

    private function pendingReturn(): array
    {
        $fixture = ReturnFixture::make();
        $requested = app(ClientReturns::class)->request($fixture['customer'], $fixture['dispatch']->id, [
            ['movement_id' => $fixture['original']->id, 'quantity' => 3],
        ], 'Devolución sintética de tres unidades', (string) Str::uuid(), null);
        $case = ReturnCase::query()->where('public_id', $requested['public_id'])->sole();
        $workflow = app(ReturnWorkflow::class);
        $workflow->execute($fixture['admin'], $case, 'authorize', ReturnFixture::key() + ['reason' => 'Autorización previa']);
        $workflow->execute($fixture['operator'], $case, 'arrive', ReturnFixture::key() + ['reason' => 'Llegada previa']);
        $workflow->execute($fixture['operator'], $case, 'receive', ReturnFixture::key() + [
            'reason' => 'Captura previa', 'line_id' => $case->lines()->sole()->id, 'received' => 2,
        ]);

        return [$fixture, $case];
    }

    private function queue(array $fixture): string
    {
        return self::API.'/returns/inspection-queue?'.http_build_query([
            'clientId' => $fixture['client']->id, 'warehouseId' => $fixture['warehouse']->id,
        ]);
    }

    private function metadata(string $queue, array $session): array
    {
        return ['precondition' => $this->getJson($queue, $session)->assertOk()->assertJsonCount(1, 'items')->json('items.0.precondition'),
            'reason' => 'Daño acreditado en inspección', 'classification' => 'damaged', 'lot' => 'LOTE-DEV'];
    }

    private static function pdf(string $content = self::PDF): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('comprobante.pdf', $content);
    }

    private function postUpload(string $uri, string $key, string|array $metadata, ?UploadedFile $file, array $session): TestResponse
    {
        $data = ['metadata' => is_string($metadata) ? $metadata : json_encode($metadata, JSON_THROW_ON_ERROR)];
        if ($file !== null) {
            $data['evidence'] = $file;
        }

        return $this->post($uri, $data, $session + [
            'Idempotency-Key' => $key, 'Content-Type' => 'multipart/form-data; boundary=fixture', 'Accept' => 'application/json',
        ]);
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password', ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
