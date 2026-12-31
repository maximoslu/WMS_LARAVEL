<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\PutawayPilot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\PutawayFixture;
use Tests\TestCase;

final class MobilePutawayQueueTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))
            || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }

        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        config(['wms.putaway_laboratory' => true]);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
    }

    public function test_the_queue_is_paged_prioritized_and_excludes_replenishment_without_changes_to_stock(): void
    {
        [, $operator, $origin, $destination, , $a, $b] = PutawayFixture::make();
        $a['task']->update(['priority' => 3]);
        $b['task']->update(['priority' => 1]);
        $token = $this->signIn($operator);
        $warehouse = $origin->warehouse;
        $movementCount = InventoryMovement::query()->count();
        $aOriginal = $a['task']->fresh()->getRawOriginal();
        $aStock = $a['batch']->fresh()->getRawOriginal();

        $this->queue($token, $warehouse, ['limit' => 1])->assertOk()
            ->assertJsonPath('items.0.id', (string) $b['task']->id)
            ->assertJsonPath('items.0.assignment.status', 'unclaimed')->assertJsonPath('nextPage', 2)
            ->assertJsonMissingPath('items.0.sourceId')->assertJsonMissingPath('items.0.steps')
            ->assertJsonMissingPath('items.0.location')->assertJsonMissingPath('items.0.unit');
        $this->queue($token, $warehouse, ['limit' => 1, 'page' => 2])->assertOk()
            ->assertJsonPath('items.0.id', (string) $a['task']->id)->assertJsonPath('nextPage', null);

        DB::table('stock_putaways')->where('operational_task_id', $b['task']->id)
            ->update(['replenishment_destination_id' => $destination->id]);
        $this->queue($token, $warehouse)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', (string) $a['task']->id);
        $this->getJson('/api/mobile/v1/tasks?available=1', $this->headers($token))
            ->assertOk()->assertJsonMissing(['id' => (string) $a['task']->id]);
        $this->getJson('/api/mobile/v1/tasks/'.$a['task']->id, $this->headers($token))
            ->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->postJson('/api/mobile/v1/tasks/'.$a['task']->id.'/assignment', ['version' => $a['task']->version],
            $this->headers($token) + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertNotFound()->assertJsonPath('code', 'not_found');

        $this->assertSame($aOriginal, $a['task']->fresh()->getRawOriginal());
        $this->assertSame($aStock, $a['batch']->fresh()->getRawOriginal());
        $this->assertDatabaseCount('inventory_movements', $movementCount);
        $this->assertDatabaseMissing('stock_putaways', ['operational_task_id' => $a['task']->id, 'held_location_id' => $destination->id]);
    }

    public function test_assignment_status_never_shares_its_identifier_with_another_family_or_operator(): void
    {
        [$admin, $operator, $origin, , , $a, $b] = PutawayFixture::make();
        $warehouse = $origin->warehouse;
        $other = User::factory()->for($operator->role)->create();
        OperationalTaskScope::query()->create([
            'user_id' => $other->id, 'client_id' => $warehouse->client_id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
        $token = $this->signIn($operator);
        $otherFamily = $this->signIn($operator);
        $request = Request::create('https://localhost:18191/api/mobile/v1/tasks/putaway', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
        $assignment = (string) Str::uuid();
        app(TaskCommands::class)->acquire(
            $operator, $a['task']->id, ['version' => $a['task']->version, 'operation_key' => $assignment],
            app(MobileSessionService::class)->assignmentHash($request),
        );

        $this->queue($token, $warehouse)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', (string) $b['task']->id);
        $this->queue($token, $warehouse, ['available' => '0'])->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.assignment.status', 'current')->assertJsonPath('items.0.assignment.id', $assignment);
        $this->queue($otherFamily, $warehouse, ['available' => '0'])->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.assignment.status', 'busy')->assertJsonPath('items.0.assignment.id', null);
        $this->queue($this->signIn($other), $warehouse, ['available' => '0'])->assertOk()->assertJsonCount(0, 'items');
        $this->queue($this->signIn($admin), $warehouse, ['available' => '0'])->assertOk()->assertJsonCount(2, 'items')
            ->assertJsonMissing(['id' => $assignment]);
    }

    public function test_eligibility_requires_an_open_pilot_and_the_exact_authorized_client_and_warehouse(): void
    {
        [$admin, $operator, $origin, , , $a, $b] = PutawayFixture::make();
        $warehouse = $origin->warehouse;
        $client = $warehouse->client;
        $outside = Warehouse::factory()->for($client)->create(['code' => 'MOB-PUTAWAY-OTHER']);
        $shared = Warehouse::factory()->create(['client_id' => null, 'code' => 'MOB-PUTAWAY-SHARED']);
        $foreign = Client::factory()->create(['active' => true]);
        $secondPair = Warehouse::factory()->for($foreign)->create(['active' => true]);
        OperationalTaskScope::query()->create([
            'user_id' => $operator->id, 'client_id' => $foreign->id, 'warehouse_id' => $secondPair->id, 'enabled' => true,
        ]);
        OperationalTaskScope::query()->create([
            'user_id' => $operator->id, 'client_id' => $client->id, 'warehouse_id' => $shared->id, 'enabled' => true,
        ]);
        $role = Role::query()->where('slug', Role::CLIENTE)->sole();
        $owner = User::factory()->for($role)->for($client)->create();
        $delegate = User::factory()->for($role)->for($client)->create(['portal_permissions' => ['reports']]);
        $token = $this->signIn($operator);
        $account = $this->getJson('/api/mobile/v1/me', $this->headers($token))->assertOk()->json('capabilities');
        $pairs = collect($account)->firstWhere('key', 'putaway.read')['scopes'];
        $this->assertSame([
            ['clientId' => (string) $client->id, 'clientName' => $client->name, 'warehouseId' => (string) $warehouse->id, 'warehouseName' => $warehouse->name],
            ['clientId' => (string) $foreign->id, 'clientName' => $foreign->name, 'warehouseId' => (string) $secondPair->id, 'warehouseName' => $secondPair->name],
        ], $pairs);
        $this->queue($this->signIn($owner), $warehouse)->assertForbidden();
        $this->queue($this->signIn($delegate), $warehouse)->assertForbidden();
        $this->queue($token, $outside)->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->queue($token, $shared, ['clientId' => $client->id])->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->queue($token, $warehouse, ['clientId' => $foreign->id])->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->queue($token, $warehouse, ['limit' => 51])->assertUnprocessable();
        $this->getJson('/api/mobile/v1/tasks/putaway', $this->headers($token))->assertUnprocessable();
        config(['wms.putaway_laboratory' => false]);
        $this->queue($token, $warehouse)->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->getJson('/api/mobile/v1/me', $this->headers($token))->assertOk()->assertJsonMissing(['key' => 'putaway.read']);

        config(['wms.putaway_laboratory' => true]);
        $a['task']->update(['status' => OperationalTask::CLOSED]);
        $b['task']->update(['status' => OperationalTask::CLOSED]);
        app(PutawayPilot::class)->close($admin, $client->id, $warehouse->id, (string) Str::uuid(), 'Cierre del piloto de ensayo.');
        $this->queue($token, $warehouse)->assertNotFound()->assertJsonPath('code', 'not_found');
        $account = $this->getJson('/api/mobile/v1/me', $this->headers($token))->assertOk()->json('capabilities');
        $this->assertSame([$pairs[1]], collect($account)->firstWhere('key', 'putaway.read')['scopes']);
    }

    private function signIn(User $user): string
    {
        $request = Request::create('https://localhost:18191/api/mobile/v1/me');

        return app(MobileSessionService::class)->signIn(
            $request, $user->email, 'password', ['id' => (string) Str::uuid(), 'platform' => 'web'],
        )['accessToken'];
    }

    private function headers(string $token): array
    {
        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$token];
    }

    private function queue(string $token, Warehouse $warehouse, array $query = []): TestResponse
    {
        $query += ['clientId' => $warehouse->client_id, 'warehouseId' => $warehouse->id];

        return $this->getJson('/api/mobile/v1/tasks/putaway?'.http_build_query($query), $this->headers($token));
    }
}
