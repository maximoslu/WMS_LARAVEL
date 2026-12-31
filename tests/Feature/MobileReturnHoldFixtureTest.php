<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Jobs\EvaluateStockAlertsJob;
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
use Tests\Support\MobileReturnHoldFixture;
use Tests\Support\MobileReturnReintegrationStockFixture;
use Tests\TestCase;

final class MobileReturnHoldFixtureTest extends TestCase
{
    public function test_hold_moves_only_two_returned_units_to_blocked_stock_and_recovers_the_same_proof(): void
    {
        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))
            || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
        Storage::fake('public');
        Mail::fake();
        Http::preventStrayRequests();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $cohort = 'RL31DEC55B1234';
        $stock = new MobileReturnReintegrationStockFixture($cohort, hold: true);
        config([
            'mobile.variant' => 'grouped', 'mobile.return_hold' => true, 'mobile.return_reintegration' => false,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false,
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => $stock->queueName(),
        ]);
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $worker = $this->actor('almacen', Role::ALMACEN);
        $this->actor('almacen2', Role::ALMACEN);
        $this->actor('aurora', Role::CLIENTE, Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]));

        $fixture = new MobileReturnHoldFixture($cohort);
        $cache = config('cache.default');
        config(['cache.default' => 'hold_fixture_seed', 'cache.stores.hold_fixture_seed' => ['driver' => 'array']]);
        $this->app->forgetInstance('cache.store');
        try {
            $manifest = $fixture->seed();
        } finally {
            config(['cache.default' => $cache]);
            $this->app->forgetInstance('cache.store');
        }
        $this->assertSame(30, strlen($manifest['dispatchReference']));
        $proof = $manifest['baseline'];
        $this->assertSame('inspected', $fixture->audit($proof, false)['returnHoldLineState']);
        $this->assertDatabaseCount('jobs', 0);
        $adminHeaders = $this->headers($admin);
        $workerHeaders = $this->headers($worker);
        $owner = $this->headers(User::query()->where('email', $manifest['ownerLogin'])->sole());
        $outsideOwner = $this->headers(User::query()->where('email', $manifest['otherOwnerLogin'])->sole());
        $return = '/api/mobile/v1/returns';
        $portal = '/api/mobile/v1/portal/returns/';
        $path = $return.'/'.$manifest['returnId'].'/lines/'.$manifest['lineId'];
        $outside = $return.'/'.$manifest['otherReturnId'].'/lines/'.$manifest['otherLineId'];
        $pair = http_build_query(['clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId']]);
        $queue = $return.'/hold-queue?'.$pair;
        $locations = $return.'/hold-locations?'.$pair;
        $outsideQueue = $return.'/hold-queue?'.http_build_query([
            'clientId' => $manifest['otherClientId'], 'warehouseId' => $manifest['otherWarehouseId'],
        ]);
        $this->getJson('/api/mobile/v1/me', $adminHeaders)->assertOk()->assertJsonFragment(['key' => 'returns.hold']);
        $this->getJson($queue, $workerHeaders)->assertForbidden();
        $this->getJson($outsideQueue, $adminHeaders)->assertNotFound();
        $this->getJson($locations, $adminHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $manifest['destinationId'])->assertJsonPath('items.0.code', $manifest['destinationCode']);
        $this->getJson($locations.'&query='.$manifest['nonQuarantineDestinationCode'], $adminHeaders)->assertOk()->assertJsonCount(0, 'items');
        $item = $this->getJson($queue, $adminHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $manifest['returnId'])->assertJsonPath('items.0.lineId', $manifest['lineId'])
            ->assertJsonPath('items.0.classification', 'damaged')->assertJsonPath('items.0.expectedUnits', 3)
            ->assertJsonPath('items.0.receivedUnits', 2)->assertJsonPath('items.0.evidenceRecorded', true)->json('items.0');

        $line = ReturnLine::query()->findOrFail($manifest['lineId']);
        $before = $line->evidence_path;
        $key = (string) Str::uuid();
        $intent = ['precondition' => $item['precondition'], 'locationId' => $manifest['destinationId'], 'reason' => $manifest['reason']];
        $operation = '/hold-operations/'.$key;
        $this->getJson($path.$operation, $adminHeaders)->assertNotFound();
        $receipt = $this->postJson($path.'/hold', $intent, $adminHeaders + ['Idempotency-Key' => $key])->assertOk()->json();
        $this->deleteJson('/api/mobile/v1/auth/sessions/current', [], $adminHeaders)->assertNoContent();
        $recovered = $this->headers($admin);
        $quarantine = ReceiptQuarantineCase::query()->sole();
        $this->getJson($path.$operation, $recovered)->assertOk()->assertExactJson($receipt)->assertJsonPath('operationKey', $key)
            ->assertJsonPath('correlationId', $key)->assertJsonPath('caseId', $manifest['returnId'])->assertJsonPath('lineId', $manifest['lineId'])
            ->assertJsonPath('state', 'held')->assertJsonPath('receivedUnits', 2)->assertJsonPath('locationId', $manifest['destinationId'])
            ->assertJsonPath('quarantineId', (string) $quarantine->id)->assertJsonPath('receiptId', 'entrada-'.$quarantine->goods_receipt_id)
            ->assertJsonMissingPath('evidencePath')->assertJsonMissingPath('evidenceHash')->assertJsonMissingPath('evidenceMime');
        $this->assertDatabaseHas('inventory_movements', ['id' => $receipt['movementId'], 'source_id' => $quarantine->goods_receipt_id, 'units_delta' => 2]);
        $this->getJson($path.$operation, $workerHeaders)->assertForbidden();
        $this->getJson($outside.$operation, $recovered)->assertNotFound();
        $this->getJson($queue, $recovered)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($portal.$manifest['returnId'], $owner)->assertOk()
            ->assertJsonPath('summary.state', 'inspection')->assertJsonPath('lines.0.stateLabel', 'En cuarentena');
        $this->getJson($portal.$manifest['otherReturnId'], $outsideOwner)->assertOk()->assertJsonPath('lines.0.stateLabel', 'Inspeccionada');

        $this->assertSame($before, $line->refresh()->evidence_path);
        $this->assertSame($before, $quarantine->evidence_path);
        $this->assertSame([EvaluateStockAlertsJob::class], DB::table('jobs')->get()->map(
            fn (object $job): string => json_decode($job->payload, true, flags: JSON_THROW_ON_ERROR)['data']['commandName'],
        )->all());
        $this->assertSame([
            'returnHoldState' => 'inspection', 'returnHoldLineState' => 'held', 'returnHoldClassification' => 'damaged',
            'returnHoldReceivedUnits' => 2, 'returnHoldEvents' => 1, 'returnHoldReceipts' => 1, 'returnHoldNewStockMovements' => 1,
            'returnHoldGoodsReceipts' => 1, 'returnHoldPhysicalUnitsDelta' => 2, 'returnHoldAvailableUnitsDelta' => 0, 'returnHoldEvidencePreserved' => true,
        ], $fixture->audit($proof, true));
        $retired = $fixture->close();
        $this->assertSame(2, $retired['returnHoldClientsArchived']);
        $this->assertSame(4, $retired['returnHoldAccountsRetired']);
        $this->assertSame(3, $retired['returnHoldScopesRetired']);
        $this->assertNotContains(false, MobileReturnEvidenceFixture::audit($line->refresh(), true));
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
