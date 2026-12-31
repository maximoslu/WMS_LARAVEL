<?php

namespace Tests\Integration;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\OperationalTaskScope;
use App\Models\ReturnCase;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use App\Services\Returns\ClientReturns;
use App\Services\Returns\ReturnWorkflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use Tests\Support\ReturnFixture as Fixture;
use Tests\TestCase;

class ReturnConcurrencyTest extends TestCase
{
    public function test_two_cases_cannot_double_reintegrate_units_from_the_same_expedition(): void
    {
        $this->laboratory();
        $fixture = Fixture::make();
        [$one, $first] = Fixture::inspected($fixture, 6);
        [$two, $second] = Fixture::inspected($fixture, 3, expected: 2);
        $firstInput = $this->input($fixture, $first->id);
        $secondInput = $this->input($fixture, $second->id);
        $other = User::factory()->create(['role_id' => $fixture['admin']->role_id, 'active' => true]);
        OperationalTaskScope::query()->create([
            'user_id' => $other->id, 'client_id' => $fixture['client']->id, 'warehouse_id' => $fixture['warehouse']->id, 'enabled' => true,
        ]);
        $worker = $this->worker(array_replace($fixture, ['admin' => $other]), $two, $secondInput);
        DB::beginTransaction();
        try {
            GoodsDispatch::query()->lockForUpdate()->findOrFail($fixture['dispatch']->id);
            $this->waitForLock($worker, 'goods_dispatches');
            app(ReturnWorkflow::class)->execute($fixture['admin'], $one, 'decide', $firstInput);
            DB::commit();
            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            $this->assertStringStartsWith('rejected:', $worker->getOutput());
            $this->assertSame('accepted', $first->fresh()->state);
            $this->assertSame('inspected', $second->fresh()->state);
            $this->assertSame(1, GoodsReceipt::where('client_id', $fixture['client']->id)->count());
            $this->assertSame(6, (int) InventoryMovement::where('client_id', $fixture['client']->id)->where('movement_type', InventoryMovement::RECEIPT)->sum('units_delta'));
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $worker->stop();
        }
    }

    public function test_identical_retries_racing_on_one_line_publish_a_single_receipt(): void
    {
        $this->laboratory();
        $fixture = Fixture::make();
        [$case, $line] = Fixture::inspected($fixture, 4);
        $input = $this->input($fixture, $line->id);
        $worker = $this->worker($fixture, $case, $input);
        DB::beginTransaction();
        try {
            app(ReturnWorkflow::class)->execute($fixture['admin'], $case, 'decide', $input);
            $this->waitForLock($worker, 'return_cases');
            DB::commit();
            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            $this->assertSame('accepted', $worker->getOutput());
            $this->assertSame(1, $case->events()->where('action', 'decide')->count());
            $this->assertSame(1, GoodsReceipt::where('client_id', $fixture['client']->id)->count());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $worker->stop();
        }
    }

    public function test_mobile_and_web_contend_on_the_same_portal_reintegration(): void
    {
        $this->laboratory();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config(['mobile.variant' => 'grouped', 'mobile.return_reintegration' => true]);
        Queue::fake();
        $fixture = Fixture::make();
        $requested = app(ClientReturns::class)->request($fixture['customer'], $fixture['dispatch']->id, [
            ['movement_id' => $fixture['original']->id, 'quantity' => 3],
        ], 'Devolución sintética de tres unidades', (string) Str::uuid(), null);
        $case = ReturnCase::query()->where('public_id', $requested['public_id'])->sole();
        $line = Fixture::inspectTwoReturnedUnits($fixture, $case);

        $admin = $fixture['admin'];
        $webAdmin = User::factory()->withRole($admin->role)->create(['active' => true]);
        OperationalTaskScope::query()->create([
            'user_id' => $webAdmin->id, 'client_id' => $fixture['client']->id, 'warehouse_id' => $fixture['warehouse']->id, 'enabled' => true,
        ]);
        $worker = $this->worker(array_replace($fixture, ['admin' => $webAdmin]), $case, $this->input($fixture, $line->id), 'web');
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $admin->email, 'password', ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );
        $headers = ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
        $queue = '/api/mobile/v1/returns/reintegration-queue?'.http_build_query([
            'clientId' => $fixture['client']->id, 'warehouseId' => $fixture['warehouse']->id,
        ]);
        $mobile = ['precondition' => $this->getJson($queue, $headers)->assertOk()->json('items.0.precondition'),
            'locationId' => (string) $fixture['destination']->id, 'reason' => 'Conformidad inspeccionada por Mobile'];
        $base = '/api/mobile/v1/returns/'.$case->public_id.'/lines/'.$line->id;
        $key = (string) Str::uuid();

        DB::beginTransaction();
        try {
            ReturnCase::query()->lockForUpdate()->findOrFail($case->id);
            $this->waitForLock($worker, 'return_cases');
            $proof = $this->postJson($base.'/reintegrate', $mobile, $headers + ['Idempotency-Key' => $key])
                ->assertOk()->assertJsonPath('receivedUnits', 2)->json();
            DB::commit();

            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            $this->assertSame('409', $worker->getOutput());
            $this->getJson($base.'/reintegration-operations/'.$key, $headers)->assertOk()->assertExactJson($proof);
            $this->assertSame('accepted', $line->fresh()->state);
            $this->assertSame(1, $case->events()->where('action', 'decide')->count());
            $this->assertSame(1, GoodsReceipt::where('client_id', $fixture['client']->id)->count());
            $this->assertSame(2, (int) InventoryMovement::where('client_id', $fixture['client']->id)
                ->where('movement_type', InventoryMovement::RECEIPT)->sum('units_delta'));
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $worker->stop();
        }
    }

    public function test_two_portal_submissions_serialize_allowance_before_publishing_cases(): void
    {
        $this->laboratory();
        $f = Fixture::make();
        $actor = $f['customer'];
        $dispatch = $f['dispatch']->id;
        $first = ['lines' => [['movement_id' => $f['original']->id, 'quantity' => 6]], 'key' => Str::uuid()->toString()];
        $second = ['lines' => [['movement_id' => $f['original']->id, 'quantity' => 3]], 'key' => Str::uuid()->toString()];
        $worker = new Process([
            PHP_BINARY, base_path('tests/Support/ReturnDecisionWorker.php'), $actor->id, $dispatch,
            base64_encode(json_encode($second, JSON_THROW_ON_ERROR)), 'portal',
        ], base_path(), timeout: 20);
        DB::beginTransaction();
        try {
            Client::query()->lockForUpdate()->findOrFail($f['client']->id);
            $this->waitForLock($worker, 'clients');
            app(ClientReturns::class)->request($actor, $dispatch, $first['lines'], 'Laboratorio', $first['key']);
            DB::commit();

            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            $this->assertStringStartsWith('rejected:', $worker->getOutput());
            $this->assertSame(1, ReturnCase::query()->where('client_id', $f['client']->id)->count());
            $this->assertSame(0, GoodsReceipt::query()->where('client_id', $f['client']->id)->count());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $worker->stop();
        }
    }

    public function test_mobile_request_rechecks_an_allowance_committed_after_its_session_snapshot(): void
    {
        $this->laboratory();
        $f = Fixture::make();
        $actor = $f['customer'];
        $other = User::factory()->withRole($actor->role)->create(['client_id' => $actor->client_id, 'active' => true]);
        $dispatch = $f['dispatch']->id;
        $first = ['lines' => [['movement_id' => $f['original']->id, 'quantity' => 6]], 'key' => Str::uuid()->toString()];
        $worker = new Process([
            PHP_BINARY, base_path('tests/Support/ReturnDecisionWorker.php'), $other->id, $dispatch,
            base64_encode(json_encode($first, JSON_THROW_ON_ERROR)), 'portal',
        ], base_path(), timeout: 20);
        $service = app(ClientReturns::class);

        DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        DB::beginTransaction();
        try {
            $this->assertSame(8, $service->requestOptions($actor, $dispatch)['lines'][0]['requestable_units']);
            $this->assertSame(0, $worker->run(), $worker->getErrorOutput());
            $this->assertTrue(Str::isUuid($worker->getOutput()));
            $this->assertSame(8, $service->requestOptions($actor, $dispatch)['lines'][0]['requestable_units']);
            try {
                $service->requestWithReceipt($actor, $dispatch, [['movement_id' => $f['original']->id, 'quantity' => 3]],
                    'Laboratorio', Str::uuid()->toString(), null);
                $this->fail('Se aceptó un saldo superado después de la lectura de sesión.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('lines', $exception->errors());
            }
        } finally {
            DB::rollBack();
            $worker->stop();
        }

        $this->assertSame(2, $service->requestOptions($actor, $dispatch)['lines'][0]['requestable_units']);
        $this->assertSame(1, ReturnCase::query()->where('client_id', $actor->client_id)->count());
        $this->assertSame(0, GoodsReceipt::query()->where('client_id', $actor->client_id)->count());
    }

    private function laboratory(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'mysql'
            || config('database.connections.mysql.host') !== '127.0.0.1' || (int) config('database.connections.mysql.port') !== 33685
            || ! in_array(config('database.connections.mysql.database'), ['wms_u07_returns_test', 'wms_u07_returns_race'], true) || config('database.connections.mysql.url')) {
            $this->markTestSkipped('Requiere el MySQL local aislado de devoluciones.');
        }
    }

    private function input(array $fixture, int $lineId): array
    {
        return Fixture::key() + ['line_id' => $lineId, 'outcome' => 'accept', 'location_id' => $fixture['destination']->id, 'reason' => 'Conciliación concurrente'];
    }

    private function worker(array $fixture, ReturnCase $case, array $input, string $channel = 'workflow'): Process
    {
        return new Process([
            PHP_BINARY, base_path('tests/Support/ReturnDecisionWorker.php'), $fixture['admin']->id, $case->id,
            base64_encode(json_encode($input, JSON_THROW_ON_ERROR)), $channel,
        ], base_path(), timeout: 20);
    }

    private function waitForLock(Process $worker, string $table): void
    {
        $worker->start();
        $deadline = microtime(true) + 10;
        do {
            usleep(50_000);
            $wait = DB::selectOne(
                'select count(*) as total from performance_schema.data_lock_waits w join performance_schema.data_locks l
                 on l.ENGINE_LOCK_ID = w.REQUESTING_ENGINE_LOCK_ID and l.ENGINE = w.ENGINE
                 where l.OBJECT_SCHEMA = database() and l.OBJECT_NAME = ?',
                [$table],
            );
        } while ((int) $wait->total === 0 && $worker->isRunning() && microtime(true) < $deadline);

        $blockedTables = DB::select(
            'select distinct l.OBJECT_NAME from performance_schema.data_lock_waits w join performance_schema.data_locks l
             on l.ENGINE_LOCK_ID = w.REQUESTING_ENGINE_LOCK_ID and l.ENGINE = w.ENGINE where l.OBJECT_SCHEMA = database()'
        );
        $this->assertGreaterThan(0, (int) $wait->total, $worker->getOutput().$worker->getErrorOutput().json_encode($blockedTables));
    }
}
