<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\ReturnLine;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobileReturnEvidenceFixture;
use Tests\Support\MobileReturnReinspectionFixture;
use Tests\Support\MobileSupervisorReturnAuthorizationAuditException;
use Tests\TestCase;

final class MobileReturnReinspectionFixtureTest extends TestCase
{
    private const API = '/api/mobile/v1';

    public function test_private_held_reinspection_cohort_conciles_the_single_new_event_and_receipt_and_retires_access(): void
    {
        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))
            || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        Storage::fake('local');
        Storage::fake('public');
        Queue::fake();
        $this->seed(RoleSeeder::class);
        $fixture = new MobileReturnReinspectionFixture('RL31DEC60F1234');
        config([
            'mobile.variant' => 'grouped', 'mobile.return_reinspection' => true, 'mobile.return_evidence_read' => true,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false,
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => $fixture->queueName(),
        ]);
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $operator = $this->actor('almacen', Role::ALMACEN);
        $outside = $this->actor('almacen2', Role::ALMACEN);
        $this->actor('aurora', Role::CLIENTE, Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]));

        $manifest = DB::transaction(fn (): array => $fixture->seed());
        $this->assertSame(30, strlen($manifest['dispatchReference']));
        $this->assertSame($fixture->queueName(), $manifest['queue']);
        $baseline = $manifest['baseline'];
        $this->assertSame(0, $fixture->audit($baseline)['returnReinspectionReceipts']);
        try {
            $fixture->audit($baseline, true);
            $this->fail('El auditor debe exigir el evento y el acuse del consumidor.');
        } catch (MobileSupervisorReturnAuthorizationAuditException $exception) {
            $this->assertContains('reinspeccion.evento_acuse_unicos', $exception->failedChecks);
        }

        $session = $this->headers($operator);
        $peerActor = User::query()->where('email', $manifest['peerLogin'])->sole();
        $peer = $this->headers($peerActor);
        $otherSession = $this->headers($outside);
        $owner = $this->headers(User::query()->where('email', $manifest['ownerLogin'])->sole());
        $delegate = $this->headers(User::query()->where('email', $manifest['delegateLogin'])->sole());
        $pair = http_build_query(['clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId']]);
        $otherPair = http_build_query(['clientId' => $manifest['otherClientId'], 'warehouseId' => $manifest['otherWarehouseId']]);
        $queue = self::API.'/returns/held-inspection-queue?'.$pair;
        $otherQueue = self::API.'/returns/held-inspection-queue?'.$otherPair;
        $path = self::API.'/returns/'.$manifest['returnId'].'/lines/'.$manifest['lineId'];
        $outsidePath = self::API.'/returns/'.$manifest['otherReturnId'].'/lines/'.$manifest['otherLineId'];
        $key = (string) Str::uuid();
        $operation = $path.'/reinspection-operations/'.$key;
        $this->getJson($queue, $this->headers($admin))->assertForbidden();
        $this->getJson($queue, $owner)->assertForbidden();
        $this->getJson($queue, $otherSession)->assertNotFound();
        $this->getJson($otherQueue, $session)->assertNotFound();
        $this->getJson($otherQueue, $otherSession)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseState', 'inspection')->assertJsonPath('items.0.caseId', $manifest['otherReturnId']);
        $this->getJson($queue, $peer)->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.caseId', $manifest['returnId']);
        $item = $this->getJson($queue, $session)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseState', 'closed')->assertJsonPath('items.0.state', 'held')
            ->assertJsonPath('items.0.classification', 'damaged')->assertJsonPath('items.0.evidenceRecorded', true)->json('items.0');
        $this->get($path.'/evidence-content', $peer)->assertOk()->assertContent(MobileReturnEvidenceFixture::bytes());
        $this->getJson($path.'/evidence-content', $otherSession)->assertNotFound();
        $this->getJson($outsidePath.'/evidence-content', $session)->assertNotFound();
        $this->getJson($path.'/evidence-content', $delegate)->assertForbidden();

        $receipt = $this->postJson($path.'/reinspect-held', [
            'precondition' => $item['precondition'], 'reason' => $manifest['reason'],
        ], $session + ['Idempotency-Key' => $key])->assertOk()->assertJsonPath('state', 'held')
            ->assertJsonPath('classification', 'conforming')->assertJsonPath('quarantineId', $manifest['quarantineId'])
            ->assertJsonMissingPath('evidencePath')->json();
        $this->deleteJson(self::API.'/auth/sessions/current', [], $session)->assertNoContent();
        $resumed = $this->headers($operator);
        $this->getJson($operation, $resumed)->assertOk()->assertExactJson($receipt);
        $this->getJson($operation, $peer)->assertNotFound();
        $this->getJson($operation, $otherSession)->assertNotFound();
        $this->getJson($operation, $owner)->assertForbidden();
        $this->getJson($queue, $resumed)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($otherQueue, $otherSession)->assertOk()->assertJsonPath('items.0.classification', 'damaged');
        $file = $this->get($path.'/evidence-content', $resumed)->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff')->getContent();
        $this->assertSame($manifest['fileSha256'], hash('sha256', $file));
        $this->assertSame($manifest['fileBytes'], strlen($file));
        $this->assertSame([
            'returnReinspectionConsumerStarted' => true, 'returnReinspectionEvents' => 1, 'returnReinspectionReceipts' => 1,
            'returnReinspectionPriorHolds' => 2, 'returnReinspectionRetainedUnits' => 2,
            'returnReinspectionNewStockMovements' => 0, 'returnReinspectionNewGoodsReceipts' => 0, 'returnReinspectionNewJobs' => 0,
        ], $fixture->audit($baseline, true));

        $closed = $fixture->close();
        $this->assertSame(2, $closed['returnReinspectionClientsArchived']);
        $this->assertSame(5, $closed['returnReinspectionAccountsRetired']);
        $this->assertSame(5, $closed['returnReinspectionScopesRetired']);
        $this->assertSame(3, $closed['returnReinspectionSessionsRevoked']);
        $this->getJson($operation, $peer)->assertUnauthorized();
        $this->getJson($operation, $resumed)->assertForbidden();
        $this->assertTrue($operator->refresh()->active);
        $this->assertNotContains(false, MobileReturnEvidenceFixture::audit(ReturnLine::query()->findOrFail($manifest['lineId']), true));
        $this->assertCount(2, Storage::disk('local')->files('return-inspections'));
    }

    private function actor(string $name, string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())
            ->create(['email' => $name.'@mobile-lab.test', 'client_id' => $client?->id, 'active' => true]);
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
