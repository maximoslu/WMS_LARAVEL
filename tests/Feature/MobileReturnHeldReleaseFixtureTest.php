<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\ReceiptQuarantineCase;
use App\Models\ReturnLine;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobileReturnEvidenceFixture;
use Tests\Support\MobileReturnHeldReleaseFixture;
use Tests\TestCase;

final class MobileReturnHeldReleaseFixtureTest extends TestCase
{
    public function test_releases_two_units_from_the_existing_hold_and_recovers_the_same_receipt(): void
    {
        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))
            || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        Storage::fake('local');
        Storage::fake('public');
        Mail::fake();
        Http::preventStrayRequests();
        $cohort = 'RL31DEC61B1234';
        $fixture = new MobileReturnHeldReleaseFixture($cohort);
        config([
            'mobile.variant' => 'grouped', 'mobile.return_held_release' => true, 'mobile.return_hold' => true,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false,
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => $fixture->queueName(),
        ]);
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $worker = $this->actor('almacen', Role::ALMACEN);
        $this->actor('almacen2', Role::ALMACEN);
        $this->actor('aurora', Role::CLIENTE, Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]));

        $cache = config('cache.default');
        config(['cache.default' => 'held_release_seed', 'cache.stores.held_release_seed' => ['driver' => 'array']]);
        $this->app->forgetInstance('cache.store');
        try {
            $manifest = $fixture->seed();
        } finally {
            config(['cache.default' => $cache]);
            $this->app->forgetInstance('cache.store');
        }
        $this->assertSame(30, strlen($manifest['dispatchReference']));
        $baseline = $manifest['baseline'];
        $this->assertSame('held', $fixture->audit($baseline, false)['returnHeldReleaseLineState']);
        $this->assertDatabaseCount('jobs', 0);
        $adminHeaders = $this->headers($admin);
        $workerHeaders = $this->headers($worker);
        $owner = $this->headers(User::query()->where('email', $manifest['ownerLogin'])->sole());
        $outsideOwner = $this->headers(User::query()->where('email', $manifest['otherOwnerLogin'])->sole());
        $base = '/api/mobile/v1/returns';
        $portal = '/api/mobile/v1/portal/returns/';
        $path = $base.'/'.$manifest['returnId'].'/lines/'.$manifest['lineId'];
        $outside = $base.'/'.$manifest['otherReturnId'].'/lines/'.$manifest['otherLineId'];
        $pair = http_build_query(['clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId']]);
        $queue = $base.'/release-hold-queue?'.$pair;
        $locations = $base.'/release-hold-locations?'.$pair;
        $outsideQueue = $base.'/release-hold-queue?'.http_build_query([
            'clientId' => $manifest['otherClientId'], 'warehouseId' => $manifest['otherWarehouseId'],
        ]);
        $this->getJson('/api/mobile/v1/me', $adminHeaders)->assertOk()->assertJsonFragment(['key' => 'returns.release-hold']);
        $this->getJson($queue, $workerHeaders)->assertForbidden();
        $this->getJson($queue, $owner)->assertForbidden();
        $this->getJson($outsideQueue, $adminHeaders)->assertNotFound();
        $this->getJson($locations, $adminHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $manifest['destinationId'])->assertJsonPath('items.0.code', $manifest['destinationCode']);
        $this->getJson($locations.'&query='.$manifest['sourceCode'], $adminHeaders)->assertOk()->assertJsonCount(0, 'items');
        $item = $this->getJson($queue, $adminHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $manifest['returnId'])->assertJsonPath('items.0.lineId', $manifest['lineId'])
            ->assertJsonPath('items.0.quarantineId', $manifest['quarantineId'])->assertJsonPath('items.0.lot', $manifest['lot'])
            ->assertJsonPath('items.0.receivedUnits', 2)->json('items.0');
        $this->getJson($portal.$manifest['returnId'], $owner)->assertOk()
            ->assertJsonPath('summary.state', 'closed')->assertJsonPath('lines.0.stateLabel', 'En cuarentena');
        $oldOperation = $path.'/hold-operations/'.$manifest['holdOperationKey'];
        $originalHold = $this->getJson($oldOperation, $adminHeaders)->assertOk()
            ->assertJsonPath('receiptId', $manifest['receiptId'])->assertJsonPath('quarantineId', $manifest['quarantineId'])->json();

        $key = (string) Str::uuid();
        $operation = '/release-hold-operations/'.$key;
        $intent = ['precondition' => $item['precondition'], 'locationId' => $manifest['destinationId'], 'reason' => $manifest['reason']];
        $this->getJson($path.$operation, $adminHeaders)->assertNotFound();
        $receipt = $this->postJson($path.'/release-hold', $intent, $adminHeaders + ['Idempotency-Key' => $key])->assertOk()->json();
        $this->deleteJson('/api/mobile/v1/auth/sessions/current', [], $adminHeaders)->assertNoContent();
        $recovered = $this->headers($admin);
        $this->getJson($path.$operation, $recovered)->assertOk()->assertExactJson($receipt)->assertJsonPath('operationKey', $key)
            ->assertJsonPath('correlationId', $key)->assertJsonPath('caseId', $manifest['returnId'])->assertJsonPath('lineId', $manifest['lineId'])
            ->assertJsonPath('state', 'accepted')->assertJsonPath('releasedUnits', 2)->assertJsonPath('unitsDelta', 0)
            ->assertJsonPath('locationId', $manifest['destinationId'])->assertJsonPath('quarantineId', $manifest['quarantineId'])
            ->assertJsonPath('receiptId', $manifest['receiptId'])->assertJsonMissingPath('evidencePath');
        $this->getJson($oldOperation, $recovered)->assertOk()->assertExactJson($originalHold);
        $this->getJson($path.$operation, $workerHeaders)->assertForbidden();
        $this->getJson($path.$operation, $owner)->assertForbidden();
        $this->getJson($outside.$operation, $recovered)->assertNotFound();
        $this->getJson($queue, $recovered)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($portal.$manifest['returnId'], $owner)->assertOk()
            ->assertJsonPath('summary.state', 'closed')->assertJsonPath('lines.0.stateLabel', 'Reincorporada');
        $this->getJson($portal.$manifest['otherReturnId'], $outsideOwner)->assertOk()->assertJsonPath('lines.0.stateLabel', 'En cuarentena');
        $this->assertDatabaseHas('inventory_movements', ['id' => $receipt['transferMovementId'], 'movement_type' => 'transfer', 'units_delta' => 0]);
        $this->assertDatabaseHas('inventory_movements', ['id' => $receipt['unblockMovementId'], 'movement_type' => 'unblock', 'units_delta' => 0]);

        $this->assertSame([
            'returnHeldReleaseState' => 'closed', 'returnHeldReleaseLineState' => 'accepted',
            'returnHeldReleaseEvents' => 1, 'returnHeldReleaseReceipts' => 1, 'returnHeldReleaseNewStockMovements' => 2,
            'returnHeldReleaseGoodsReceipts' => 0, 'returnHeldReleasePhysicalUnitsDelta' => 0, 'returnHeldReleaseAvailableUnitsDelta' => 2,
            'returnHeldReleaseEvidencePreserved' => true,
        ], $fixture->audit($baseline, true));
        $retired = $fixture->close();
        $this->assertSame(2, $retired['returnHeldReleaseClientsArchived']);
        $this->assertSame(5, $retired['returnHeldReleaseAccountsRetired']);
        $this->assertSame(4, $retired['returnHeldReleaseScopesRetired']);
        $line = ReturnLine::query()->findOrFail($manifest['lineId']);
        $this->assertNotContains(false, MobileReturnEvidenceFixture::audit($line, true));
        $this->assertSame(ReceiptQuarantineCase::RELEASED, $line->receipt->quarantineCases()->sole()->status);
        $this->assertCount(2, Storage::disk('local')->files('return-inspections'));
        Mail::assertNothingOutgoing();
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
