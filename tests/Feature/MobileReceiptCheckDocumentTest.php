<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\AuditLog;
use App\Models\GoodsReceipt;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Services\GoodsReceipts\GoodsReceiptDocumentStorage;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobileReceiptCheckCompletionFixture;
use Tests\Support\MobileReturnEvidenceFixture;
use Tests\TestCase;

final class MobileReceiptCheckDocumentTest extends TestCase
{
    private const API = '/api/mobile/v1/tasks/';

    private const DOCUMENT = '/receipt-check-document';

    private const AUDIT_EVENT = 'goods_receipt_document_downloaded';

    public function test_private_receipt_pdf_requires_current_mobile_assignment_and_audits_only_the_success(): void
    {
        [$manifest, $admin, $operator] = $this->fixture('RL31DEC73A001');
        $task = self::API.$manifest['taskId'];
        $document = $task.self::DOCUMENT;
        $receipt = $this->receipt($manifest);
        $bytes = $this->attachPdf($receipt);
        $owner = $this->headers($operator);
        $secondSession = $this->headers($operator);

        $capabilities = collect($this->getJson('/api/mobile/v1/me', $owner)->assertOk()->json('capabilities'))->keyBy('key');
        $scopes = $capabilities->get('tasks.receipt-check.document.read')['scopes'];
        $this->assertCount(1, $scopes);
        $this->assertSame($manifest['clientId'], $scopes[0]['clientId']);
        $this->assertSame($manifest['warehouseId'], $scopes[0]['warehouseId']);
        $this->assertFalse($capabilities->has('tasks.receipt-check.complete'));

        $this->getJson($document)->assertUnauthorized();
        $this->getJson($document, $this->headers($admin))->assertForbidden();
        $this->getJson($document, $owner)->assertNotFound();
        $this->getJson(self::API.$manifest['webTaskId'].self::DOCUMENT, $owner)->assertConflict();
        $this->getJson(self::API.$manifest['otherTaskId'].self::DOCUMENT, $owner)->assertNotFound();

        $this->take($task, $owner, 1);
        $this->getJson($document, $secondSession)->assertConflict();
        $this->head($document, $owner)->assertStatus(405);
        $this->getJson($document.'?clientId='.$manifest['clientId'], $owner)->assertUnprocessable();
        $this->getJson($task.'/receipt-check-context', $owner)->assertNotFound();

        $scope = OperationalTaskScope::query()->where('user_id', $operator->id)
            ->where('client_id', $manifest['clientId'])->where('warehouse_id', $manifest['warehouseId'])->sole();
        $scope->update(['enabled' => false]);
        $this->getJson($document, $owner)->assertNotFound();
        $scope->update(['enabled' => true]);

        config(['mobile.receipt_check_document' => false]);
        $this->getJson($document, $owner)->assertNotFound();
        config(['mobile.receipt_check_document' => true]);
        $this->assertSame(0, AuditLog::query()->where('event', self::AUDIT_EVENT)->count());

        $taskBefore = OperationalTask::query()->findOrFail($manifest['taskId']);
        $stepsBefore = $taskBefore->steps()->sole()->getAttributes();
        $receiptBefore = $receipt->refresh()->getAttributes();
        $response = $this->get($document, $owner)->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Length', (string) strlen($bytes))
            ->assertHeader('Content-Disposition', 'attachment; filename="albaran.pdf"')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame($bytes, $response->getContent());

        $audit = AuditLog::query()->where('event', self::AUDIT_EVENT)->sole();
        $this->assertSame('goods_receipts', $audit->module);
        $this->assertSame('mobile_lab', $audit->source);
        $this->assertSame($operator->id, $audit->user_id);
        $this->assertSame($receipt->client_id, $audit->client_id);
        $this->assertSame((string) $receipt->id, (string) $audit->auditable_id);
        $this->assertSame((string) $taskBefore->id, (string) $audit->subject_id);
        $this->assertTrue(Str::isUuid($audit->correlation_id));
        $this->assertSame(['warehouse_id' => (int) $manifest['warehouseId']], $audit->metadata);

        $this->assertSame($taskBefore->getAttributes(), $taskBefore->fresh()->getAttributes());
        $this->assertSame($stepsBefore, $taskBefore->steps()->sole()->getAttributes());
        $this->assertSame($receiptBefore, $receipt->refresh()->getAttributes());
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_pallets', 0);
    }

    public function test_document_access_follows_canonical_release_reassignment_and_lease_expiry(): void
    {
        config(['operational_tasks.assignment_ttl_seconds' => 30]);
        [$manifest, , $operator, $nextOperator] = $this->fixture('RL31DEC73A002', release: true);
        $bytes = $this->attachPdf($this->receipt($manifest));
        $task = self::API.$manifest['taskId'];
        $document = $task.self::DOCUMENT;
        $first = $this->headers($operator);
        $next = $this->headers($nextOperator);
        $take = $this->take($task, $first, 1);
        $this->assertSame($bytes, $this->get($document, $first)->assertOk()->getContent());
        $this->getJson($document, $next)->assertNotFound();

        $this->postJson($task.'/release-receipt-check', [
            'assignmentId' => $take, 'version' => 2, 'reason' => $manifest['reason'],
        ], $first + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('version', 3)->assertJsonPath('taskStatus', 'pending');
        $this->getJson($document, $first)->assertNotFound();
        $this->getJson($document, $next)->assertNotFound();

        $this->take($task, $next, 3);
        $this->getJson($document, $first)->assertNotFound();
        $this->getJson($document, $this->headers($nextOperator))->assertConflict();
        $this->assertSame($bytes, $this->get($document, $next)->assertOk()->getContent());

        $this->travel(31)->seconds();
        $this->getJson($document, $next)->assertConflict();
        $this->getJson($document, $first)->assertNotFound();
        $this->assertSame(
            [$operator->id, $nextOperator->id],
            AuditLog::query()->where('event', self::AUDIT_EVENT)->orderBy('id')->pluck('user_id')->all(),
        );
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_missing_public_unrecognized_and_oversized_documents_share_the_not_found_response(): void
    {
        [$manifest, , $operator] = $this->fixture('RL31DEC73A003');
        $receipt = $this->receipt($manifest);
        $task = self::API.$manifest['taskId'];
        $document = $task.self::DOCUMENT;
        $owner = $this->headers($operator);
        $this->take($task, $owner, 1);
        $this->getJson($document, $owner)->assertNotFound()->assertJsonPath('code', 'not_found');

        $bytes = MobileReturnEvidenceFixture::bytes();
        $path = 'goods-receipts/synthetic-private.pdf';
        $receipt->forceFill(['document_path' => $path, 'document_mime' => 'application/pdf'])->save();
        Storage::disk('public')->put($path, $bytes);
        $this->getJson($document, $owner)->assertNotFound();

        $otherPath = 'unrelated-documents/synthetic-private.pdf';
        Storage::disk('local')->put($otherPath, $bytes);
        $receipt->forceFill(['document_path' => $otherPath])->save();
        $this->getJson($document, $owner)->assertNotFound();

        Storage::disk('local')->put($path, $bytes);
        $receipt->forceFill(['document_path' => $path, 'document_mime' => 'text/plain'])->save();
        $this->getJson($document, $owner)->assertNotFound();

        $receipt->forceFill(['document_mime' => 'application/pdf'])->save();
        Storage::disk('local')->put($path, 'contenido de prueba');
        $this->getJson($document, $owner)->assertNotFound();
        Storage::disk('local')->put($path, str_pad($bytes, 5 * 1024 * 1024 + 1, ' '));
        $this->getJson($document, $owner)->assertNotFound();
        $this->assertSame(0, AuditLog::query()->where('event', self::AUDIT_EVENT)->count());

        Storage::disk('local')->put($path, $bytes);
        $this->assertSame($bytes, $this->get($document, $owner)->assertOk()->getContent());
    }

    private function fixture(string $cohort, bool $release = false): array
    {
        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))
            || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
        Storage::fake('public');
        config([
            'mobile.variant' => 'grouped', 'mobile.receipt_check_document' => true,
            'mobile.receipt_check_completion' => false, 'mobile.receipt_check_release' => $release,
        ]);

        $admin = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())
            ->create(['email' => 'administracion@mobile-lab.test']);
        $warehouseRole = Role::query()->where('slug', Role::ALMACEN)->sole();
        $operator = User::factory()->withRole($warehouseRole)->create(['email' => 'almacen@mobile-lab.test']);
        $next = $release ? User::factory()->withRole($warehouseRole)->create(['email' => 'almacen2@mobile-lab.test']) : null;

        return [(new MobileReceiptCheckCompletionFixture($cohort, $release))->seed(), $admin, $operator, $next];
    }

    private function receipt(array $manifest): GoodsReceipt
    {
        return GoodsReceipt::query()->findOrFail((int) substr($manifest['receiptId'], strlen('entrada-')));
    }

    private function attachPdf(GoodsReceipt $receipt): string
    {
        $bytes = MobileReturnEvidenceFixture::bytes();
        $file = UploadedFile::fake()->createWithContent('nombre-original-privado.pdf', $bytes);
        $receipt->forceFill(app(GoodsReceiptDocumentStorage::class)->store($file))->save();
        $this->assertSame('application/pdf', $receipt->document_mime);
        Storage::disk('local')->assertExists($receipt->document_path);

        return $bytes;
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }

    private function take(string $task, array $headers, int $version): string
    {
        $key = (string) Str::uuid();
        $this->postJson($task.'/assignment', ['version' => $version], $headers + ['Idempotency-Key' => $key])
            ->assertOk()->assertJsonPath('assignment.id', $key)->assertJsonPath('version', $version + 1);

        return $key;
    }
}
