<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\OperationalTaskScope;
use App\Models\ReturnCase;
use App\Models\User;
use App\Services\Mobile\MobilePortalReturnIntake;
use App\Services\Mobile\MobileSessionService;
use App\Services\Returns\ReturnWorkflow;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\ReturnFixture;
use Tests\TestCase;

final class MobileReturnAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1';

    private const QUEUE = self::API.'/returns/authorization-queue';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config([
            'mobile.variant' => 'grouped', 'mobile.portal_return_requests' => true, 'mobile.return_authorization' => true,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false,
        ]);
        Mail::fake();
        Notification::fake();
        Queue::fake();
    }

    public function test_supervisor_authorizes_a_scoped_portal_return_and_recovers_the_same_receipt(): void
    {
        $fixture = ReturnFixture::make();
        $other = ReturnFixture::make();
        $case = $this->requestReturn($fixture);
        $foreign = $this->requestReturn($other);
        Queue::fake();
        $admin = $this->headers($fixture['admin']);
        $foreignAdmin = $this->headers($other['admin']);
        $operator = $this->headers($fixture['operator']);
        $customer = $this->headers($fixture['customer']);
        $capability = collect($this->getJson(self::API.'/me', $admin)->assertOk()->json('capabilities'))->firstWhere('key', MobilePortalReturnIntake::OPERATION);
        $this->assertSame([[
            'clientId' => (string) $fixture['client']->id, 'clientName' => $fixture['client']->name,
            'warehouseId' => (string) $fixture['warehouse']->id, 'warehouseName' => $fixture['warehouse']->name,
        ]], $capability['scopes']);
        $this->getJson(self::QUEUE, $operator)->assertForbidden();
        $this->getJson(self::QUEUE, $customer)->assertForbidden();

        $queue = $this->getJson(self::QUEUE, $admin)->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.caseId', $case->public_id)
            ->assertJsonPath('items.0.expectedUnits', 3)->assertJsonPath('items.0.lineCount', 1)
            ->assertJsonPath('items.0.dispatchReference', $fixture['dispatch']->dispatchNumber())
            ->assertJsonPath('items.0.requiresClientDecision', false)->assertJsonPath('page', 1)->assertJsonPath('nextPage', null);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $queue->json('items.0.requestedAt'));
        $key = (string) Str::uuid();
        $base = self::API.'/returns/'.$case->public_id;
        $act = $base.'/authorize';
        $receiptPath = $base.'/authorization-operations/'.$key;
        $input = ['precondition' => $queue->json('items.0.precondition'), 'reason' => 'Autorización de laboratorio', 'requiresClientDecision' => true];
        $stock = DB::table('stock_pallets')->orderBy('id')->get()->all();
        $movements = DB::table('inventory_movements')->orderBy('id')->get()->all();

        $this->getJson($receiptPath, $admin)->assertNotFound();
        $this->postJson($act, $input, $foreignAdmin + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($act, $input, $operator + ['Idempotency-Key' => $key])->assertForbidden();
        $samePairAdmin = User::factory()->withRole($fixture['admin']->role)->create(['active' => true]);
        OperationalTaskScope::query()->create([
            'user_id' => $samePairAdmin->id, 'client_id' => $case->client_id, 'warehouse_id' => $case->warehouse_id, 'enabled' => true,
        ]);
        $samePair = $this->headers($samePairAdmin);
        $this->getJson(self::QUEUE, $samePair)->assertOk()->assertJsonPath('items.0.precondition', $input['precondition']);
        $this->postJson($act, array_replace($input, ['precondition' => str_repeat('0', 64)]),
            $admin + ['Idempotency-Key' => $key])->assertConflict();
        $this->getJson($receiptPath, $admin)->assertNotFound();
        $response = $this->postJson($act, $input, $admin + ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('state', 'authorized')->assertJsonPath('operationKey', $key)
            ->assertJsonPath('correlationId', $key)->assertJsonPath('caseId', $case->public_id)->assertJsonPath('requiresClientDecision', true)->json();
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $response['recordedAt']);
        $this->assertArrayNotHasKey('reason', $response);
        $this->deleteJson(self::API.'/auth/sessions/current', [], $admin)->assertNoContent();

        $resumed = $this->headers($fixture['admin']);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($response);
        $this->getJson($receiptPath, $foreignAdmin)->assertNotFound();
        $this->getJson($receiptPath, $samePair)->assertNotFound();
        $this->postJson($act, $input, $samePair + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->postJson($act, $input, $resumed + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($response);
        $this->postJson($act, array_replace($input, ['requiresClientDecision' => false]),
            $resumed + ['Idempotency-Key' => $key])->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->getJson(self::QUEUE, $resumed)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson(self::API.'/portal/returns/'.$case->public_id, $customer)->assertOk()->assertJsonPath('summary.state', 'authorized');
        $this->assertTrue($case->refresh()->requires_client_decision);
        $this->assertNull($case->arrived_at);
        $this->assertSame('requested', $foreign->refresh()->state);
        $this->assertSame(1, $case->events()->where('action', 'authorize')->where('operation_key', $key)->count());
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertEquals($stock, DB::table('stock_pallets')->orderBy('id')->get()->all());
        $this->assertEquals($movements, DB::table('inventory_movements')->orderBy('id')->get()->all());
        $this->assertDatabaseCount('goods_receipts', 0);
        Mail::assertNothingSent();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();

        app(ReturnWorkflow::class)->execute($fixture['operator'], $case, 'arrive', ReturnFixture::key() + ['reason' => 'Llegada de ensayo']);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($response);

        OperationalTaskScope::query()->where('user_id', $fixture['admin']->id)->update(['enabled' => false]);
        $this->getJson($receiptPath, $resumed)->assertForbidden();
    }

    public function test_returns_named_pagination_and_excludes_web_only_and_arrived_cases(): void
    {
        $fixture = ReturnFixture::make();
        $other = ReturnFixture::make();
        $first = $this->requestReturn($fixture);
        $second = $this->requestReturn($fixture);
        $arrived = $this->requestReturn($other);
        $webOnly = app(ReturnWorkflow::class)->create($fixture['admin'], ReturnFixture::creation($fixture));
        app(ReturnWorkflow::class)->execute($other['operator'], $arrived, 'arrive', ReturnFixture::key() + ['reason' => 'Llegada']);
        $session = $this->headers($fixture['admin']);
        OperationalTaskScope::query()->create([
            'user_id' => $fixture['admin']->id, 'client_id' => $other['client']->id, 'warehouse_id' => $other['warehouse']->id, 'enabled' => true,
        ]);
        $pair = '?'.http_build_query(['clientId' => $fixture['client']->id, 'warehouseId' => $fixture['warehouse']->id]);
        $this->getJson(self::QUEUE.$pair.'&limit=1', $session)->assertOk()->assertJsonPath('items.0.caseId', $second->public_id)
            ->assertJsonPath('page', 1)->assertJsonPath('nextPage', 2)->assertJsonCount(1, 'items');
        $this->getJson(self::QUEUE.$pair.'&limit=1&page=2', $session)->assertOk()->assertJsonPath('items.0.caseId', $first->public_id)
            ->assertJsonPath('page', 2)->assertJsonPath('nextPage', null)->assertJsonCount(1, 'items');
        $this->getJson(self::QUEUE.$pair.'&limit=1&page=1000', $session)->assertOk()->assertJsonPath('page', 1000)
            ->assertJsonPath('nextPage', null)->assertJsonPath('items', []);
        $this->getJson(self::QUEUE.'?clientId='.$fixture['client']->id, $session)->assertUnprocessable();
        $this->getJson(self::QUEUE.'?warehouseId=', $session)->assertUnprocessable();
        $this->getJson(self::QUEUE.'?clientId='.$fixture['client']->id.'&warehouseId='.$other['warehouse']->id, $session)->assertNotFound();
        $this->getJson(self::QUEUE, $session)->assertOk()->assertJsonCount(2, 'items');
        $input = ['precondition' => str_repeat('a', 64), 'reason' => 'Cotejo sintético', 'requiresClientDecision' => false];
        $this->postJson(self::API.'/returns/'.$webOnly->public_id.'/authorize', $input, $session + ['Idempotency-Key' => (string) Str::uuid()])->assertNotFound();
        $this->postJson(self::API.'/returns/'.$arrived->public_id.'/authorize', $input, $session + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
    }

    public function test_rejects_a_changed_line_without_quantity_delta_and_keeps_case_and_proof_atomic(): void
    {
        $fixture = ReturnFixture::make();
        $case = $this->requestReturn($fixture);
        Queue::fake();
        $case->update(['requires_client_decision' => true]);
        $session = $this->headers($fixture['admin']);
        $base = self::API.'/returns/'.$case->public_id;
        $key = (string) Str::uuid();
        $headers = $session + ['Idempotency-Key' => $key];
        $precondition = $this->getJson(self::QUEUE, $session)->assertOk()->json('items.0.precondition');
        $input = ['precondition' => $precondition, 'reason' => '  Inspección sintética  ', 'requiresClientDecision' => false];
        $this->postJson($base.'/authorize', array_replace($input, ['requiresClientDecision' => 1]), $headers)->assertUnprocessable();
        $this->postJson($base.'/authorize', array_replace($input, ['reason' => "\u{00A0}"]), $headers)->assertUnprocessable();
        $line = $case->lines()->sole();
        $line->update(['inventory_movement_id' => null]);
        $different = $this->getJson(self::QUEUE, $session)->assertOk()->assertJsonPath('items.0.expectedUnits', 3)->json('items.0.precondition');
        $this->assertNotSame($precondition, $different);
        $this->postJson($base.'/authorize', $input, $headers)->assertConflict();
        $line->update(['inventory_movement_id' => $fixture['original']->id]);
        $input['precondition'] = $this->getJson(self::QUEUE, $session)->assertOk()->json('items.0.precondition');

        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "return_events"')) {
                throw new RuntimeException('fixture: return authorization event failed');
            }
        });
        $this->postJson($base.'/authorize', $input, $headers)->assertInternalServerError();
        $this->assertNull($case->refresh()->authorized_at);
        $this->assertDatabaseMissing('return_events', ['operation_key' => $key]);
        $this->assertDatabaseMissing('mobile_operation_receipts', ['operation_key' => $key]);
        $fail = false;
        $this->postJson($base.'/authorize', $input, $headers)->assertOk()->assertJsonPath('requiresClientDecision', true);
        $this->assertSame('Inspección sintética', $case->events()->where('action', 'authorize')->sole()->message);
        Queue::assertNothingPushed();
    }

    public function test_warehouse_records_arrival_for_an_authorized_portal_return_and_recovers_the_proof(): void
    {
        config(['mobile.return_arrival' => true]);
        $fixture = ReturnFixture::make();
        $other = ReturnFixture::make();
        $case = $this->requestReturn($fixture);
        $foreign = $this->requestReturn($other);
        Queue::fake();
        $warehouse = $this->headers($fixture['operator']);
        $admin = $this->headers($fixture['admin']);
        $customer = $this->headers($fixture['customer']);
        $foreignWarehouse = $this->headers($other['operator']);
        $queue = self::API.'/returns/arrival-queue';
        $base = self::API.'/returns/'.$case->public_id;
        $act = $base.'/arrive';
        $key = (string) Str::uuid();
        $receiptPath = $base.'/arrival-operations/'.$key;
        $invalid = ['reason' => 'Recepción de bulto de retorno', 'precondition' => str_repeat('0', 64)];
        $this->getJson(self::API.'/me', $warehouse)->assertOk()->assertJsonFragment(['key' => MobilePortalReturnIntake::ARRIVAL]);
        $this->getJson($queue, $warehouse)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($queue, $admin)->assertForbidden();
        $this->getJson($queue, $customer)->assertForbidden();
        $this->postJson($act, $invalid, $warehouse + ['Idempotency-Key' => $key])->assertConflict();

        app(ReturnWorkflow::class)->execute($fixture['admin'], $case, 'authorize', ReturnFixture::key() + ['reason' => 'Autorización previa']);
        app(ReturnWorkflow::class)->execute($other['admin'], $foreign, 'authorize', ReturnFixture::key() + ['reason' => 'Autorización ajena']);
        $response = $this->getJson($queue, $warehouse)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $case->public_id)->assertJsonPath('items.0.expectedUnits', 3);
        $input = ['reason' => $invalid['reason'], 'precondition' => $response->json('items.0.precondition')];
        $inventory = DB::table('inventory_movements')->orderBy('id')->get()->all();
        $stock = DB::table('stock_pallets')->orderBy('id')->get()->all();
        $this->postJson($act, $input, $foreignWarehouse + ['Idempotency-Key' => $key])->assertNotFound();
        $proof = $this->postJson($act, $input, $warehouse + ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('caseId', $case->public_id)->assertJsonPath('state', 'inspection')->assertJsonPath('operationKey', $key)->json();
        $this->deleteJson(self::API.'/auth/sessions/current', [], $warehouse)->assertNoContent();
        $resumed = $this->headers($fixture['operator']);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($proof);
        $this->getJson($receiptPath, $foreignWarehouse)->assertNotFound();
        $this->postJson($act, $input, $resumed + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($proof);
        $this->postJson($act, array_replace($input, ['reason' => 'Otro motivo']), $resumed + ['Idempotency-Key' => $key])->assertConflict();
        $this->getJson($queue, $resumed)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson(self::API.'/portal/returns/'.$case->public_id, $customer)->assertOk()->assertJsonPath('summary.state', 'inspection');
        $this->assertNotNull($case->refresh()->arrived_at);
        $this->assertSame('authorized', $foreign->refresh()->state);
        $this->assertSame(1, $case->events()->where('action', 'arrive')->where('operation_key', $key)->count());
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertEquals($inventory, DB::table('inventory_movements')->orderBy('id')->get()->all());
        $this->assertEquals($stock, DB::table('stock_pallets')->orderBy('id')->get()->all());
        Mail::assertNothingSent();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }

    private function requestReturn(array $fixture): ReturnCase
    {
        $path = self::API.'/shipments/expedicion-'.$fixture['dispatch']->id.'/return-requests';
        $response = $this->postJson($path, [
            'lines' => [['id' => 'partida-'.$fixture['original']->id, 'quantity' => 3]],
            'reason' => 'Embalaje sintético', 'externalReference' => 'DEV-MOB-AUTORIZACION',
        ], $this->headers($fixture['customer']) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

        return ReturnCase::query()->where('public_id', $response->json('returnId'))->firstOrFail();
    }

    private function headers(User $actor): array
    {
        $result = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['Authorization' => 'Bearer '.$result['accessToken']];
    }
}
