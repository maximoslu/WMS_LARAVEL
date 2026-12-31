<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\OperationalTaskScope;
use App\Models\ReturnCase;
use App\Models\User;
use App\Services\Mobile\MobilePortalReturnIntake;
use App\Services\Mobile\MobileSessionService;
use App\Services\Returns\ClientReturns;
use App\Services\Returns\ReturnWorkflow;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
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
        $capability = collect($this->getJson(self::API.'/me', $warehouse)->assertOk()->json('capabilities'))->firstWhere('key', MobilePortalReturnIntake::ARRIVAL);
        $this->assertSame([[
            'clientId' => (string) $fixture['client']->id, 'clientName' => $fixture['client']->name,
            'warehouseId' => (string) $fixture['warehouse']->id, 'warehouseName' => $fixture['warehouse']->name,
        ]], $capability['scopes']);
        $this->getJson($queue, $warehouse)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($queue.'?arrival=false', $admin)->assertForbidden();
        $this->getJson(self::QUEUE.'?arrival=true', $warehouse)->assertForbidden();
        $this->getJson($queue, $customer)->assertForbidden();
        $this->postJson($act, $invalid, $warehouse + ['Idempotency-Key' => $key])->assertConflict();

        $web = app(ReturnWorkflow::class);
        $web->execute($fixture['admin'], $case, 'authorize', ReturnFixture::key() + ['reason' => 'Autorización previa', 'requires_client_decision' => true]);
        $web->execute($other['admin'], $foreign, 'authorize', ReturnFixture::key() + ['reason' => 'Autorización ajena']);
        $webOnly = $web->create($fixture['admin'], ReturnFixture::creation($fixture));
        $web->execute($fixture['admin'], $webOnly, 'authorize', ReturnFixture::key() + ['reason' => 'Expediente Web']);
        config(['mobile.return_authorization' => false]);
        $response = $this->getJson($queue, $warehouse)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $case->public_id)->assertJsonPath('items.0.expectedUnits', 3)
            ->assertJsonPath('items.0.requiresClientDecision', true)->assertJsonPath('nextPage', null);
        $input = ['reason' => $invalid['reason'], 'precondition' => $response->json('items.0.precondition')];
        $inventory = DB::table('inventory_movements')->orderBy('id')->get()->all();
        $stock = DB::table('stock_pallets')->orderBy('id')->get()->all();
        $lines = $case->lines()->get()->map->getRawOriginal()->all();
        $pair = '?'.http_build_query(['clientId' => $fixture['client']->id, 'warehouseId' => $fixture['warehouse']->id]);
        $this->getJson($queue.$pair, $foreignWarehouse)->assertNotFound();
        $this->getJson($queue.$pair, $warehouse)->assertOk()->assertJsonPath('items.0.precondition', $input['precondition']);
        $this->postJson(self::API.'/returns/'.$webOnly->public_id.'/arrive', $input, $warehouse + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($act, $input, $foreignWarehouse + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($act, $input + ['requiresClientDecision' => false], $warehouse + ['Idempotency-Key' => $key])->assertUnprocessable();
        $proof = $this->postJson($act, $input, $warehouse + ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('caseId', $case->public_id)->assertJsonPath('state', 'inspection')->assertJsonPath('operationKey', $key)
            ->assertJsonPath('requiresClientDecision', true)->assertJsonMissingPath('reason')->json();
        $this->deleteJson(self::API.'/auth/sessions/current', [], $warehouse)->assertNoContent();
        $resumed = $this->headers($fixture['operator']);
        $peer = User::factory()->withRole($fixture['operator']->role)->create(['active' => true]);
        OperationalTaskScope::query()->create([
            'user_id' => $peer->id, 'client_id' => $case->client_id, 'warehouse_id' => $case->warehouse_id, 'enabled' => true,
        ]);
        $peerSession = $this->headers($peer);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($proof);
        $this->getJson($receiptPath, $peerSession)->assertNotFound();
        $this->getJson($receiptPath, $foreignWarehouse)->assertNotFound();
        $this->postJson($act, $input, $peerSession + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($act, $input, $peerSession + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->postJson($act, $input, $resumed + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($proof);
        $this->postJson($act, array_replace($input, ['reason' => 'Otro motivo']), $resumed + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->getJson($queue, $resumed)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson(self::API.'/portal/returns/'.$case->public_id, $customer)->assertOk()->assertJsonPath('summary.state', 'inspection');
        $this->assertNotNull($case->refresh()->arrived_at);
        $this->assertSame('authorized', $foreign->refresh()->state);
        $event = $case->events()->where('action', 'arrive')->where('operation_key', $key)->sole();
        $this->assertSame($event->created_at->utc()->toIso8601ZuluString(), $proof['recordedAt']);
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertSame($lines, $case->lines()->get()->map->getRawOriginal()->all());
        $this->assertEquals($inventory, DB::table('inventory_movements')->orderBy('id')->get()->all());
        $this->assertEquals($stock, DB::table('stock_pallets')->orderBy('id')->get()->all());
        Mail::assertNothingSent();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();

        $web->execute($fixture['operator'], $case, 'receive', ReturnFixture::key() + [
            'line_id' => $case->lines()->sole()->id, 'received' => 3, 'reason' => 'Cotejo posterior de ensayo',
        ]);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($proof);
        OperationalTaskScope::query()->where('user_id', $fixture['operator']->id)->update(['enabled' => false]);
        $this->getJson($receiptPath, $resumed)->assertForbidden();
    }

    public function test_arrival_rolls_back_state_and_receipt_if_the_canonical_event_fails(): void
    {
        $fixture = ReturnFixture::make();
        $case = $this->requestReturn($fixture);
        Queue::fake();
        app(ReturnWorkflow::class)->execute($fixture['admin'], $case, 'authorize', ReturnFixture::key() + ['reason' => 'Autorización de ensayo']);
        config(['mobile.return_arrival' => true]);
        $session = $this->headers($fixture['operator']);
        $base = self::API.'/returns/'.$case->public_id;
        $key = (string) Str::uuid();
        $headers = $session + ['Idempotency-Key' => $key];
        $input = ['precondition' => $this->getJson(self::API.'/returns/arrival-queue', $session)->assertOk()->json('items.0.precondition'),
            'reason' => 'Llegada de ensayo'];
        config(['mobile.return_arrival' => false]);
        $this->postJson($base.'/arrive', $input, $headers)->assertNotFound();
        config(['mobile.return_arrival' => true]);

        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "return_events"')) {
                throw new RuntimeException('fixture: return arrival event failed');
            }
        });
        $this->postJson($base.'/arrive', $input, $headers)->assertInternalServerError();
        $this->assertSame('authorized', $case->refresh()->state);
        $this->assertNull($case->arrived_at);
        $this->assertDatabaseMissing('return_events', ['operation_key' => $key]);
        $this->assertDatabaseMissing('mobile_operation_receipts', ['operation_key' => $key]);
        $this->getJson($base.'/arrival-operations/'.$key, $session)->assertNotFound();
        $fail = false;
        $this->postJson($base.'/arrive', $input, $headers)->assertOk()->assertJsonPath('state', 'inspection');
        Queue::assertNothingPushed();
    }

    public function test_warehouse_records_partial_and_missing_return_lines_without_restocking(): void
    {
        config(['mobile.return_receiving' => true]);
        $fixture = ReturnFixture::make();
        $other = ReturnFixture::make();
        $case = $this->requestReturn($fixture);
        $missing = $this->requestReturn($fixture);
        $foreign = $this->requestReturn($other);
        foreach ([[$fixture, $case], [$fixture, $missing], [$other, $foreign]] as [$subject, $record]) {
            app(ReturnWorkflow::class)->execute($subject['admin'], $record, 'authorize', ReturnFixture::key() + ['reason' => 'Autorización previa']);
            app(ReturnWorkflow::class)->execute($subject['operator'], $record, 'arrive', ReturnFixture::key() + ['reason' => 'Llegada previa']);
        }
        Queue::fake();
        $warehouse = $this->headers($fixture['operator']);
        $admin = $this->headers($fixture['admin']);
        $customer = $this->headers($fixture['customer']);
        $foreignWarehouse = $this->headers($other['operator']);
        $peer = User::factory()->withRole($fixture['operator']->role)->create(['active' => true]);
        OperationalTaskScope::query()->create([
            'user_id' => $peer->id, 'client_id' => $fixture['client']->id, 'warehouse_id' => $fixture['warehouse']->id, 'enabled' => true,
        ]);
        $peerSession = $this->headers($peer);
        $queue = self::API.'/returns/receiving-queue?'.http_build_query([
            'clientId' => $fixture['client']->id, 'warehouseId' => $fixture['warehouse']->id,
        ]);
        $this->getJson($queue.'&limit=1', $warehouse)->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('nextPage', 2);
        $this->getJson($queue.'&limit=1&page=2', $warehouse)->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('nextPage', null);
        $items = $this->getJson($queue, $warehouse)->assertOk()->assertJsonCount(2, 'items')->json('items');
        $this->getJson($queue, $admin)->assertForbidden();
        $this->getJson($queue, $customer)->assertForbidden();
        $this->getJson($queue, $foreignWarehouse)->assertNotFound();

        $inventory = DB::table('inventory_movements')->orderBy('id')->get()->all();
        $stock = DB::table('stock_pallets')->orderBy('id')->get()->all();
        foreach ([[$case, 2, 'pending'], [$missing, 0, 'missing']] as [$record, $units, $state]) {
            $line = $record->lines()->sole();
            $candidate = collect($items)->firstWhere('lineId', (string) $line->id);
            $base = self::API.'/returns/'.$record->public_id.'/lines/'.$line->id;
            $key = (string) Str::uuid();
            $receiptPath = $base.'/receiving-operations/'.$key;
            $input = ['reason' => 'Comprobación de bultos recibidos', 'precondition' => $candidate['precondition'], 'receivedUnits' => $units];
            $session = $this->headers($fixture['operator']);
            $this->getJson($receiptPath, $session)->assertNotFound();
            $this->postJson($base.'/receive', $input, $foreignWarehouse + ['Idempotency-Key' => $key])->assertNotFound();
            $this->postJson($base.'/receive', array_replace($input, ['receivedUnits' => -1]), $session + ['Idempotency-Key' => $key])
                ->assertUnprocessable();
            $response = $this->postJson($base.'/receive', $input, $session + ['Idempotency-Key' => $key])->assertOk()
                ->assertJsonPath('caseId', $record->public_id)->assertJsonPath('lineId', (string) $line->id)
                ->assertJsonPath('expectedUnits', 3)->assertJsonPath('receivedUnits', $units)->assertJsonPath('state', $state)->json();
            $this->deleteJson(self::API.'/auth/sessions/current', [], $session)->assertNoContent();
            $resumed = $this->headers($fixture['operator']);
            $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($response);
            $this->postJson($base.'/receive', $input, $resumed + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($response);
            $this->postJson($base.'/receive', array_replace($input, ['receivedUnits' => 3]), $resumed + ['Idempotency-Key' => $key])
                ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
            $this->getJson($receiptPath, $peerSession)->assertNotFound();
            $this->postJson($base.'/receive', $input, $peerSession + ['Idempotency-Key' => $key])->assertNotFound();
            $this->postJson($base.'/receive', $input, $resumed + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
            $this->assertSame(1, $record->events()->where('action', 'receive')->where('operation_key', $key)->count());
            $this->assertSame($state, $line->refresh()->state);
        }
        $this->getJson($queue, $warehouse)->assertOk()->assertJsonCount(0, 'items');
        OperationalTaskScope::query()->where('user_id', $fixture['operator']->id)->update(['enabled' => false]);
        $this->getJson($receiptPath, $resumed)->assertForbidden();
        $this->assertSame('expected', $foreign->lines()->sole()->state);
        $this->assertDatabaseCount('mobile_operation_receipts', 2);
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertEquals($inventory, DB::table('inventory_movements')->orderBy('id')->get()->all());
        $this->assertEquals($stock, DB::table('stock_pallets')->orderBy('id')->get()->all());
        Mail::assertNothingSent();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_portal_owner_records_a_return_decision_and_recovers_the_same_evidence(): void
    {
        config(['mobile.portal_return_decision' => true]);
        $fixture = ReturnFixture::make();
        $other = ReturnFixture::make();
        $case = $this->requestReturn($fixture);
        $line = $case->lines()->sole();
        $owner = $fixture['customer'];
        $session = $this->headers($owner);
        $base = self::API.'/portal/returns/'.$case->public_id;
        $context = $base.'/decision-context';
        $this->getJson($context, $session)->assertOk()->assertJsonPath('precondition', null);
        $workflow = app(ReturnWorkflow::class);
        $workflow->execute($fixture['admin'], $case, 'authorize', ReturnFixture::key() + [
            'reason' => 'Solicitar decisión al cliente', 'requires_client_decision' => true,
        ]);
        $warehouse = $fixture['operator'];
        $workflow->execute($warehouse, $case, 'arrive', ReturnFixture::key() + ['reason' => 'Llegada registrada']);
        $workflow->execute($warehouse, $case, 'receive', ReturnFixture::key() + [
            'reason' => 'Cotejo de unidades', 'line_id' => $line->id, 'received' => 3,
        ]);
        $workflow->execute($warehouse, $case, 'inspect', ReturnFixture::key() + [
            'reason' => 'Partida conforme', 'line_id' => $line->id, 'classification' => 'conforming', 'lot' => 'LOTE-DEV',
        ]);
        Queue::fake();
        $foreign = $this->headers($other['customer']);
        $delegated = $this->headers(User::factory()->withRole($owner->role)->create([
            'client_id' => $owner->client_id, 'portal_permissions' => ['returns'],
        ]));
        $peer = $this->headers(User::factory()->withRole($owner->role)->create(['client_id' => $owner->client_id]));
        $this->getJson(self::API.'/me', $session)->assertOk()->assertJsonFragment(['key' => 'portal.returns.decide']);
        $state = $this->getJson($context, $session)->assertOk()->assertJsonPath('caseId', $case->public_id);
        $this->getJson($context, $foreign)->assertNotFound();
        $this->getJson($context, $delegated)->assertForbidden();
        $this->getJson($context, $peer)->assertOk();
        $inventory = DB::table('inventory_movements')->orderBy('id')->get()->all();
        $stock = DB::table('stock_pallets')->orderBy('id')->get()->all();
        $key = (string) Str::uuid();
        $input = ['precondition' => $state->json('precondition'), 'outcome' => 'approved', 'reason' => 'Conformidad del titular'];
        $receiptPath = $base.'/decision-operations/'.$key;
        $this->getJson($receiptPath, $session)->assertNotFound();
        $command = $session + ['Idempotency-Key' => $key];
        $this->postJson($base.'/decision', $input, $foreign + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($base.'/decision', $input, $delegated + ['Idempotency-Key' => $key])->assertForbidden();
        $case->update(['external_reference' => 'DEV-REFERENCIA-REVISION']);
        $this->postJson($base.'/decision', $input, $command)->assertConflict();
        $input['precondition'] = $this->getJson($context, $session)->assertOk()->json('precondition');

        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "return_events"')) {
                throw new RuntimeException('fixture: portal return decision event failed');
            }
        });
        $this->postJson($base.'/decision', $input, $command)->assertInternalServerError();
        $this->assertDatabaseMissing('return_events', ['operation_key' => $key]);
        $this->assertDatabaseMissing('mobile_operation_receipts', ['operation_key' => $key]);
        $this->getJson($receiptPath, $session)->assertNotFound();
        $fail = false;

        $proof = $this->postJson($base.'/decision', $input, $command)->assertOk()
            ->assertJsonPath('caseId', $case->public_id)->assertJsonPath('outcome', 'approved')->assertJsonMissingPath('reason')->json();
        $this->deleteJson(self::API.'/auth/sessions/current', [], $session)->assertNoContent();

        $resumed = $this->headers($owner);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($proof);
        $this->getJson($receiptPath, $foreign)->assertNotFound();
        $this->getJson($receiptPath, $delegated)->assertForbidden();
        $this->getJson($receiptPath, $peer)->assertNotFound();
        $this->postJson($base.'/decision', $input, $peer + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($base.'/decision', $input, $resumed + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($proof);
        $this->postJson($base.'/decision', array_replace($input, ['outcome' => 'declined']),
            $resumed + ['Idempotency-Key' => $key])->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($base.'/decision', array_replace($input, ['outcome' => 'declined']),
            $resumed + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->getJson($base, $resumed)->assertOk()->assertJsonPath('summary.state', 'inspection')
            ->assertJsonFragment(['decision' => 'approved', 'message' => 'Conformidad del titular']);
        $this->assertSame(1, $case->events()->where('action', 'client_decision')->count());
        $review = $this->getJson($context, $resumed)->assertOk()->json('precondition');
        $this->assertNotSame($input['precondition'], $review);
        $this->actingAs($owner)->post(route('client-portal.return-request.respond', $case->public_id), ReturnFixture::key() + [
            'outcome' => 'declined', 'reason' => 'Decisión posterior del titular en Web',
        ])->assertRedirect(route('client-portal.returns.show', $case->public_id));
        $nextIntent = array_replace($input, ['precondition' => $review]);
        $this->postJson($base.'/decision', $nextIntent, $resumed + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->assertSame(2, $case->events()->where('action', 'client_decision')->count());
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($proof);

        $workflow->execute($fixture['admin'], $case, 'decide', ReturnFixture::key() + [
            'reason' => 'Respetar la decisión final del titular', 'line_id' => $line->id, 'outcome' => 'reject',
        ]);
        $workflow->execute($fixture['admin'], $case, 'close', ReturnFixture::key() + ['reason' => 'Cierre de inspección']);
        $this->assertSame('closed', $case->refresh()->state);
        $this->getJson($context, $resumed)->assertOk()->assertJsonPath('precondition', null);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($proof);

        config(['wms.client_portal_self_service_pilot_only' => true]);
        $this->getJson($receiptPath, $resumed)->assertNotFound();
        config(['wms.client_portal_self_service_pilot_only' => false]);
        $owner->forceFill(['portal_permissions' => ['returns']])->save();
        $this->getJson($receiptPath, $resumed)->assertForbidden();
        $owner->forceFill(['active' => false])->save();
        $this->getJson($receiptPath, $resumed)->assertUnauthorized();
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertEquals($inventory, DB::table('inventory_movements')->orderBy('id')->get()->all());
        $this->assertEquals($stock, DB::table('stock_pallets')->orderBy('id')->get()->all());
        Mail::assertNothingSent();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_receiving_rolls_back_without_evidence_and_respects_the_web_commit(): void
    {
        $fixture = ReturnFixture::make();
        $case = $this->requestReturn($fixture);
        $workflow = app(ReturnWorkflow::class);
        $workflow->execute($fixture['admin'], $case, 'authorize', ReturnFixture::key() + ['reason' => 'Autorización previa']);
        $workflow->execute($fixture['operator'], $case, 'arrive', ReturnFixture::key() + ['reason' => 'Llegada previa']);
        Queue::fake();
        $line = $case->lines()->sole();
        $session = $this->headers($fixture['operator']);
        $queue = self::API.'/returns/receiving-queue?'.http_build_query([
            'clientId' => $fixture['client']->id, 'warehouseId' => $fixture['warehouse']->id,
        ]);
        $base = self::API.'/returns/'.$case->public_id.'/lines/'.$line->id;
        $key = (string) Str::uuid();
        $headers = $session + ['Idempotency-Key' => $key];
        $this->getJson($queue, $session)->assertNotFound();
        config(['mobile.return_receiving' => true]);
        $input = ['reason' => 'Comprobación de bultos', 'receivedUnits' => 2,
            'precondition' => $this->getJson($queue, $session)->assertOk()->json('items.0.precondition')];

        $case->update(['external_reference' => 'DEV-REFERENCIA-ACTUALIZADA']);
        $this->postJson($base.'/receive', $input, $headers)->assertConflict();
        $input['precondition'] = $this->getJson($queue, $session)->assertOk()->json('items.0.precondition');
        $this->postJson($base.'/receive', array_replace($input, ['receivedUnits' => '2']), $headers)->assertUnprocessable();
        $this->postJson($base.'/receive', array_replace($input, ['reason' => '   ']), $headers)->assertUnprocessable();

        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "return_events"')) {
                throw new RuntimeException('fixture: return receiving event failed');
            }
        });
        $this->postJson($base.'/receive', $input, $headers)->assertInternalServerError();
        $this->assertSame('expected', $line->refresh()->state);
        $this->assertNull($line->received_units);
        $this->assertDatabaseMissing('return_events', ['operation_key' => $key]);
        $this->assertDatabaseMissing('mobile_operation_receipts', ['operation_key' => $key]);
        $this->getJson($base.'/receiving-operations/'.$key, $session)->assertNotFound();
        $fail = false;

        $this->actingAs($fixture['operator'])->post(route('returns.act', [$case, 'receive']), ReturnFixture::key() + [
            'reason' => 'Conteo por Web', 'line_id' => $line->id, 'received' => 1,
        ])->assertRedirect(route('returns.show', $case));
        $this->postJson($base.'/receive', $input, $headers)->assertConflict();
        $this->getJson($base.'/receiving-operations/'.$key, $session)->assertNotFound();
        $this->getJson($queue, $session)->assertOk()->assertJsonCount(0, 'items');
        $this->assertSame(1, $line->refresh()->received_units);
        $this->assertSame('inspection', $case->refresh()->state);
        $this->assertSame(1, $case->events()->where('action', 'receive')->count());
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        Queue::assertNothingPushed();
    }

    public function test_warehouse_records_a_conforming_inspection_without_posting_stock(): void
    {
        config(['mobile.return_receiving' => true, 'mobile.return_inspection' => true]);
        $fixture = ReturnFixture::make();
        $other = ReturnFixture::make();
        $case = $this->requestReturn($fixture);
        $foreign = $this->requestReturn($other);
        foreach ([[$fixture, $case], [$other, $foreign]] as [$subject, $record]) {
            app(ReturnWorkflow::class)->execute($subject['admin'], $record, 'authorize', ReturnFixture::key() + [
                'reason' => 'Autorización previa', 'requires_client_decision' => true,
            ]);
            app(ReturnWorkflow::class)->execute($subject['operator'], $record, 'arrive', ReturnFixture::key() + ['reason' => 'Llegada previa']);
        }
        app(ReturnWorkflow::class)->execute($other['operator'], $foreign, 'receive', ReturnFixture::key() + [
            'reason' => 'Captura previa', 'line_id' => $foreign->lines()->sole()->id, 'received' => 2,
        ]);
        Queue::fake();
        $operator = $fixture['operator'];
        $session = $this->headers($operator);
        $pair = http_build_query(['clientId' => $fixture['client']->id, 'warehouseId' => $fixture['warehouse']->id]);
        $queue = self::API.'/returns/inspection-queue?'.$pair;
        $line = $case->lines()->sole();
        $base = self::API.'/returns/'.$case->public_id.'/lines/'.$line->id;
        $receivingKey = (string) Str::uuid();
        $receivingOperation = $base.'/receiving-operations/'.$receivingKey;
        $receive = $this->getJson(self::API.'/returns/receiving-queue?'.$pair, $session)->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonMissingPath('items.0.receivedUnits')->json('items.0.precondition');
        $this->getJson($queue, $session)->assertOk()->assertJsonCount(0, 'items');
        $receivedProof = $this->postJson($base.'/receive', [
            'precondition' => $receive, 'reason' => 'Captura Mobile previa', 'receivedUnits' => 2,
        ], $session + ['Idempotency-Key' => $receivingKey])->assertOk()->assertJsonPath('state', 'pending')->json();
        config(['mobile.return_receiving' => false]);
        $ctx = $this->getJson($queue, $session)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $case->public_id)->assertJsonPath('items.0.receivedUnits', 2);
        $this->getJson($queue, $this->headers($fixture['admin']))->assertForbidden();
        $otherSession = $this->headers($other['operator']);
        $this->getJson($queue, $otherSession)->assertNotFound();
        $peer = User::factory()->withRole($operator->role)->create(['active' => true]);
        OperationalTaskScope::query()->create([
            'user_id' => $peer->id, 'client_id' => $fixture['client']->id, 'warehouse_id' => $fixture['warehouse']->id, 'enabled' => true,
        ]);
        $peerSession = $this->headers($peer);
        $this->getJson($queue, $peerSession)->assertOk()->assertJsonCount(1, 'items');
        $inventory = DB::table('inventory_movements')->orderBy('id')->get()->all();
        $stock = DB::table('stock_pallets')->orderBy('id')->get()->all();
        $key = (string) Str::uuid();
        $input = [
            'precondition' => $ctx->json('items.0.precondition'), 'reason' => 'Inspección conforme tras cotejo',
            'lot' => 'LOTE-DEV', 'unitsPerPallet' => 10, 'palletCount' => 0, 'peakQuantities' => '2',
        ];
        $receiptPath = $base.'/inspection-operations/'.$key;
        $this->getJson($receiptPath, $session)->assertNotFound();
        $this->postJson($base.'/inspect', $input, $otherSession + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($base.'/inspect', $input, $session + ['Idempotency-Key' => $receivingKey])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $headers = $session + ['Idempotency-Key' => $key];
        $this->postJson($base.'/inspect', array_replace($input, ['peakQuantities' => '3']), $headers)->assertUnprocessable();
        $this->postJson($base.'/inspect', $input + ['classification' => 'damaged'], $headers)->assertUnprocessable();
        $this->postJson($base.'/inspect', $input + ['expiryDate' => '2027-01-30', 'expiryUnknown' => true], $headers)
            ->assertUnprocessable();
        $proof = $this->postJson($base.'/inspect', $input, $headers)->assertOk()
            ->assertJsonPath('classification', 'conforming')->assertJsonPath('state', 'inspected')
            ->assertJsonPath('receivedUnits', 2)->assertJsonPath('expectedUnits', 3)->json();
        $this->deleteJson(self::API.'/auth/sessions/current', [], $session)->assertNoContent();

        $resumed = $this->headers($operator);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($proof);
        $this->getJson($receiptPath, $otherSession)->assertNotFound();
        $this->getJson($receiptPath, $peerSession)->assertNotFound();
        $this->postJson($base.'/inspect', $input, $peerSession + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($base.'/inspect', $input, $resumed + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($proof);
        $this->postJson($base.'/inspect', array_replace($input, ['lot' => 'LOTE-CAMBIADO']), $resumed + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($base.'/inspect', $input, $resumed + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        config(['mobile.return_receiving' => true]);
        $this->getJson($receivingOperation, $resumed)->assertOk()->assertExactJson($receivedProof);
        $this->getJson($base.'/inspection-operations/'.$receivingKey, $resumed)->assertNotFound();
        $this->getJson($base.'/receiving-operations/'.$key, $resumed)->assertNotFound();
        $this->getJson($queue, $resumed)->assertOk()->assertJsonCount(0, 'items');
        $this->assertSame(1, $case->events()->where('action', 'inspect')->where('operation_key', $key)->count());
        $this->assertSame('conforming', $line->refresh()->classification);
        $this->assertSame([2], $line->observations['peaks']);
        $this->assertSame('pending', $foreign->lines()->sole()->state);
        $workflow = app(ReturnWorkflow::class);
        $workflow->execute($fixture['admin'], $case, 'decide', ReturnFixture::key() + [
            'reason' => 'Resolución WMS posterior', 'line_id' => $line->id, 'outcome' => 'reject',
        ]);
        $workflow->execute($fixture['admin'], $case, 'close', ReturnFixture::key() + ['reason' => 'Cierre WMS posterior']);
        $this->assertSame('closed', $case->refresh()->state);
        $this->assertSame('rejected', $line->refresh()->state);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($proof);
        $this->getJson($receivingOperation, $resumed)->assertOk()->assertExactJson($receivedProof);
        OperationalTaskScope::query()->where('user_id', $operator->id)->update(['enabled' => false]);
        $this->getJson($receiptPath, $resumed)->assertForbidden();
        $this->assertDatabaseCount('mobile_operation_receipts', 2);
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertEquals($inventory, DB::table('inventory_movements')->orderBy('id')->get()->all());
        $this->assertEquals($stock, DB::table('stock_pallets')->orderBy('id')->get()->all());
        Mail::assertNothingSent();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_admin_reintegrates_the_conforming_return_once_after_customer_agreement(): void
    {
        config(['mobile.return_reintegration' => true]);
        $fixture = ReturnFixture::make();
        $other = ReturnFixture::make();
        $case = $this->requestReturn($fixture);
        $foreign = $this->requestReturn($other);
        $line = ReturnFixture::inspectTwoReturnedUnits($fixture, $case, requiresClientDecision: true);
        $foreignLine = ReturnFixture::inspectTwoReturnedUnits($other, $foreign, requiresClientDecision: true);
        Queue::fake();
        $admin = $fixture['admin'];
        $session = $this->headers($admin);
        $outside = $this->headers($other['admin']);
        $peer = User::factory()->withRole($admin->role)->create(['active' => true]);
        OperationalTaskScope::query()->create([
            'user_id' => $peer->id, 'client_id' => $fixture['client']->id, 'warehouse_id' => $fixture['warehouse']->id, 'enabled' => true,
        ]);
        $peerSession = $this->headers($peer);
        $pair = http_build_query(['clientId' => $fixture['client']->id, 'warehouseId' => $fixture['warehouse']->id]);
        $queue = self::API.'/returns/reintegration-queue?'.$pair;
        $base = self::API.'/returns/'.$case->public_id.'/lines/'.$line->id;
        $key = (string) Str::uuid();
        $locationId = (string) $fixture['destination']->id;
        $invalid = ['locationId' => $locationId, 'reason' => 'Reposición tras inspección', 'precondition' => str_repeat('0', 64)];
        $this->getJson(self::API.'/me', $session)->assertOk()->assertJsonFragment(['key' => 'returns.reintegrate']);
        $this->getJson($queue, $session)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $case->public_id)->assertJsonPath('items.0.precondition', null);
        $this->getJson($queue, $this->headers($fixture['operator']))->assertForbidden();
        $this->getJson($queue, $outside)->assertNotFound();
        $this->postJson($base.'/reintegrate', $invalid, $session + ['Idempotency-Key' => $key])->assertConflict();
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $portal = app(ClientReturns::class);
        $portal->respond($fixture['customer'], $case->public_id, 'approved', 'Conforme', (string) Str::uuid());
        $review = $this->getJson($queue, $session)->assertOk()->assertJsonPath('items.0.receivedUnits', 2);
        $portal->respond($fixture['customer'], $case->public_id, 'declined', 'Nueva revisión', (string) Str::uuid());
        $input = array_replace($invalid, ['precondition' => $review->json('items.0.precondition')]);
        $this->postJson($base.'/reintegrate', $input, $session + ['Idempotency-Key' => $key])->assertConflict();
        $this->getJson($queue, $session)->assertOk()->assertJsonPath('items.0.precondition', null);
        $portal->respond($fixture['customer'], $case->public_id, 'approved', 'Conformidad final', (string) Str::uuid());
        $input['precondition'] = $this->getJson($queue, $session)->assertOk()->json('items.0.precondition');

        $locationPath = self::API.'/returns/reintegration-locations?'.$pair.'&query=DIS-01';
        $this->getJson($locationPath, $outside)->assertNotFound();
        $this->getJson($locationPath, $session)->assertOk()->assertJsonPath('items.0.id', $locationId);
        $blocked = LocationCapacitySetting::query()->create([
            'location_id' => $fixture['destination']->id, 'version' => 1,
            'facts' => ['use' => ['status' => 'accredited', 'value' => 'blocked']],
        ]);
        $this->getJson($locationPath, $session)->assertOk()->assertJsonCount(0, 'items');
        $this->postJson($base.'/reintegrate', $input, $session + ['Idempotency-Key' => $key])->assertUnprocessable();
        $blocked->delete();
        $this->postJson($base.'/reintegrate', array_replace($input, ['locationId' => (string) $other['destination']->id]),
            $session + ['Idempotency-Key' => $key])->assertUnprocessable();
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $this->assertDatabaseCount('goods_receipts', 0);
        $totalBefore = DB::table('stock_pallets')->where('client_id', $fixture['client']->id)->sum('quantity_units');
        $movementsBefore = DB::table('inventory_movements')->count();
        $receiptPath = $base.'/reintegration-operations/'.$key;
        $this->getJson($receiptPath, $session)->assertNotFound();
        $this->postJson($base.'/reintegrate', $input, $outside + ['Idempotency-Key' => $key])->assertNotFound();
        $proof = $this->postJson($base.'/reintegrate', $input, $session + ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('state', 'accepted')->assertJsonPath('receivedUnits', 2)->assertJsonPath('locationId', $locationId)->json();
        $this->deleteJson(self::API.'/auth/sessions/current', [], $session)->assertNoContent();

        $resumed = $this->headers($admin);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($proof);
        $this->getJson($receiptPath, $outside)->assertNotFound();
        $this->getJson($receiptPath, $peerSession)->assertNotFound();
        $this->postJson($base.'/reintegrate', $input, $peerSession + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($base.'/reintegrate', $input, $resumed + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($proof);
        $this->postJson($base.'/reintegrate', array_replace($input, ['reason' => 'Motivo diferente']), $resumed + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($base.'/reintegrate', $input, $resumed + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->getJson($queue, $resumed)->assertOk()->assertJsonCount(0, 'items');
        $this->actingAs($admin)->post(route('returns.act', [$case, 'decide']), ReturnFixture::key() + [
            'reason' => 'Otro intento por Web', 'line_id' => $line->id, 'outcome' => 'accept', 'location_id' => $fixture['destination']->id,
        ])->assertConflict();
        $this->assertSame(1, $case->events()->where('action', 'decide')->count());
        $this->assertSame(1, $case->events()->where('action', 'decide')->where('operation_key', $key)->count());
        $this->assertSame('accepted', $line->refresh()->state);
        $this->assertSame('inspected', $foreignLine->refresh()->state);
        $entry = GoodsReceipt::query()->findOrFail($line->goods_receipt_id);
        $this->assertSame(GoodsReceipt::STATUS_CONFIRMED, $entry->status);
        $this->assertSame(2, $entry->lines()->sole()->quantity_units);
        $this->assertSame(3, $line->expected_units);
        $this->assertSame('entrada-'.$entry->id, $proof['receiptId']);
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('inventory_movements', $movementsBefore + 1);
        $this->assertSame((int) $totalBefore + 2, (int) DB::table('stock_pallets')->where('client_id', $fixture['client']->id)->sum('quantity_units'));
        $this->assertDatabaseHas('inventory_movements', [
            'id' => (int) $proof['movementId'], 'to_location_id' => (int) $locationId, 'units_delta' => 2,
            'source_id' => $entry->id, 'movement_type' => InventoryMovement::RECEIPT,
        ]);
        app(ReturnWorkflow::class)->execute($admin, $case, 'close', ReturnFixture::key() + ['reason' => 'Cierre WMS']);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($proof);
        OperationalTaskScope::query()->where('user_id', $admin->id)->update(['enabled' => false]);
        $this->getJson($receiptPath, $resumed)->assertForbidden();
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_reintegration_rolls_back_all_stock_if_event_fails_and_then_respects_web(): void
    {
        config(['mobile.return_reintegration' => true]);
        $fixture = ReturnFixture::make();
        $case = $this->requestReturn($fixture);
        $line = ReturnFixture::inspectTwoReturnedUnits($fixture, $case);
        Queue::fake();

        $admin = $fixture['admin'];
        $session = $this->headers($admin);
        $pair = http_build_query(['clientId' => $fixture['client']->id, 'warehouseId' => $fixture['warehouse']->id]);
        $queue = self::API.'/returns/reintegration-queue?'.$pair;
        $base = self::API.'/returns/'.$case->public_id.'/lines/'.$line->id;
        $key = (string) Str::uuid();
        $reason = 'Reintegración Mobile tras inspección';
        $headers = $session + ['Idempotency-Key' => $key];
        $input = ['precondition' => $this->getJson($queue, $session)->assertOk()->json('items.0.precondition'),
            'locationId' => (string) $fixture['destination']->id, 'reason' => $reason];
        $inventory = DB::table('inventory_movements')->orderBy('id')->get()->all();
        $stock = DB::table('stock_pallets')->orderBy('id')->get()->all();
        $unitsBefore = DB::table('logistic_units')->count();

        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "return_events"')) {
                throw new RuntimeException('fixture: return reintegration event failed');
            }
        });
        $this->postJson($base.'/reintegrate', $input, $headers)->assertInternalServerError();
        $this->assertSame('inspected', $line->refresh()->state);
        $this->assertNull($line->goods_receipt_id);
        $this->assertDatabaseMissing('return_events', ['operation_key' => $key]);
        $this->assertDatabaseMissing('mobile_operation_receipts', ['operation_key' => $key]);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'goods_receipt_confirmed']);
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('goods_receipt_lines', 0);
        $this->assertDatabaseCount('logistic_units', $unitsBefore);
        $this->assertEquals($inventory, DB::table('inventory_movements')->orderBy('id')->get()->all());
        $this->assertEquals($stock, DB::table('stock_pallets')->orderBy('id')->get()->all());
        $this->getJson($base.'/reintegration-operations/'.$key, $session)->assertNotFound();
        Queue::assertNothingPushed();
        $fail = false;

        $this->actingAs($admin)->post(route('returns.act', [$case, 'decide']), ReturnFixture::key() + [
            'reason' => 'Reintegración por Web', 'line_id' => $line->id, 'outcome' => 'accept', 'location_id' => $fixture['destination']->id,
        ])->assertRedirect(route('returns.show', $case));
        $this->postJson($base.'/reintegrate', $input, $headers)->assertConflict();
        $this->getJson($base.'/reintegration-operations/'.$key, $session)->assertNotFound();
        $this->getJson($queue, $session)->assertOk()->assertJsonCount(0, 'items');
        $this->assertSame('accepted', $line->refresh()->state);
        $this->assertSame(1, $case->events()->where('action', 'decide')->count());
        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('inventory_movements', count($inventory) + 1);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
    }

    public function test_inspection_rolls_back_without_evidence_and_respects_the_web_commit(): void
    {
        $fixture = ReturnFixture::make();
        $case = $this->requestReturn($fixture);
        $line = $case->lines()->sole();
        $operator = $fixture['operator'];
        $workflow = app(ReturnWorkflow::class);
        $workflow->execute($fixture['admin'], $case, 'authorize', ReturnFixture::key() + ['reason' => 'Autorización previa']);
        $workflow->execute($operator, $case, 'arrive', ReturnFixture::key() + ['reason' => 'Llegada previa']);
        $workflow->execute($operator, $case, 'receive', ReturnFixture::key() + [
            'reason' => 'Captura previa', 'line_id' => $line->id, 'received' => 2,
        ]);
        Queue::fake();
        $session = $this->headers($operator);
        $queue = self::API.'/returns/inspection-queue?'.http_build_query([
            'clientId' => $fixture['client']->id, 'warehouseId' => $fixture['warehouse']->id,
        ]);
        $this->getJson($queue, $session)->assertNotFound();
        config(['mobile.return_inspection' => true]);
        $base = self::API.'/returns/'.$case->public_id.'/lines/'.$line->id;
        $key = (string) Str::uuid();
        $headers = $session + ['Idempotency-Key' => $key];
        $input = ['reason' => 'Primera inspección Mobile',
            'precondition' => $this->getJson($queue, $session)->assertOk()->json('items.0.precondition')];

        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "return_events"')) {
                throw new RuntimeException('fixture: return inspection event failed');
            }
        });
        $this->postJson($base.'/inspect', $input, $headers)->assertInternalServerError();
        $this->assertSame('pending', $line->refresh()->state);
        $this->assertNull($line->classification);
        $this->assertNull($line->observations);
        $this->assertDatabaseMissing('return_events', ['operation_key' => $key]);
        $this->assertDatabaseMissing('mobile_operation_receipts', ['operation_key' => $key]);
        $this->getJson($base.'/inspection-operations/'.$key, $session)->assertNotFound();
        $fail = false;

        $this->actingAs($operator)->post(route('returns.act', [$case, 'inspect']), ReturnFixture::key() + [
            'reason' => 'Inspección por Web', 'line_id' => $line->id, 'classification' => 'conforming', 'lot' => 'LOTE-WEB',
        ])->assertRedirect(route('returns.show', $case));
        $this->postJson($base.'/inspect', $input, $headers)->assertConflict();
        $this->getJson($base.'/inspection-operations/'.$key, $session)->assertNotFound();
        $this->getJson($queue, $session)->assertOk()->assertJsonCount(0, 'items');
        $this->assertSame('LOTE-WEB', $line->refresh()->observations['lot']);
        $this->assertSame('inspection', $case->refresh()->state);
        $this->assertSame(1, $case->events()->where('action', 'inspect')->count());
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        Queue::assertNothingPushed();
    }

    public function test_admin_closes_a_resolved_return_and_recovers_the_same_receipt(): void
    {
        config(['mobile.return_closure' => true]);
        $fixture = ReturnFixture::make();
        $other = ReturnFixture::make();
        $case = $this->requestReturn($fixture);
        $foreign = $this->requestReturn($other);
        $line = ReturnFixture::inspectTwoReturnedUnits($fixture, $case);
        ReturnFixture::inspectTwoReturnedUnits($other, $foreign);
        Queue::fake();
        $admin = $fixture['admin'];
        $session = $this->headers($admin);
        $outside = $this->headers($other['admin']);
        $peer = User::factory()->withRole($admin->role)->create(['active' => true]);
        OperationalTaskScope::query()->create([
            'user_id' => $peer->id, 'client_id' => $fixture['client']->id, 'warehouse_id' => $fixture['warehouse']->id, 'enabled' => true,
        ]);
        $peerSession = $this->headers($peer);
        $pair = http_build_query(['clientId' => $fixture['client']->id, 'warehouseId' => $fixture['warehouse']->id]);
        $queue = self::API.'/returns/closure-queue?'.$pair;
        $base = self::API.'/returns/'.$case->public_id;
        $key = (string) Str::uuid();
        $invalid = ['reason' => 'Fin de revisión de la devolución', 'precondition' => str_repeat('0', 64)];
        $this->getJson(self::API.'/me', $session)->assertOk()->assertJsonFragment(['key' => 'returns.close']);
        $this->getJson($queue, $session)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($queue, $this->headers($fixture['operator']))->assertForbidden();
        $this->getJson($queue, $outside)->assertNotFound();
        $this->postJson($base.'/close', $invalid, $session + ['Idempotency-Key' => $key])->assertConflict();
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $workflow = app(ReturnWorkflow::class);
        $workflow->execute($admin, $case, 'decide', ReturnFixture::key() + [
            'outcome' => 'reject', 'line_id' => $line->id, 'reason' => 'Resolución documentada en WMS',
        ]);
        $ctx = $this->getJson($queue, $session)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $case->public_id)->assertJsonPath('items.0.rejectedLines', 1)
            ->assertJsonPath('items.0.acceptedLines', 0)->assertJsonPath('items.0.heldLines', 0);
        $input = array_replace($invalid, ['precondition' => $ctx->json('items.0.precondition')]);
        $route = $base.'/close';
        $headers = $session + ['Idempotency-Key' => $key];
        $case->update(['external_reference' => 'DEV-REFERENCIA-ACTUALIZADA']);
        $this->postJson($route, $input, $headers)->assertConflict();
        $input['precondition'] = $this->getJson($queue, $session)->assertOk()->json('items.0.precondition');

        $workflow->execute($fixture['operator'], $case, 'add_line', ReturnFixture::key() + [
            'description' => 'Segundo bulto anunciado', 'expected' => 1,
        ]);
        $missing = $case->lines()->whereKeyNot($line->id)->sole();
        $this->getJson($queue, $session)->assertOk()->assertJsonCount(0, 'items');
        $this->postJson($route, $input, $headers)->assertConflict();
        $workflow->execute($fixture['operator'], $case, 'receive', ReturnFixture::key() + [
            'reason' => 'Segundo bulto no recibido', 'line_id' => $missing->id, 'received' => 0,
        ]);
        $input['precondition'] = $this->getJson($queue, $session)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.lineCount', 2)->assertJsonPath('items.0.missingLines', 1)
            ->json('items.0.precondition');
        $inventory = DB::table('inventory_movements')->orderBy('id')->get()->all();
        $stock = DB::table('stock_pallets')->orderBy('id')->get()->all();
        $receiptPath = $base.'/closure-operations/'.$key;
        $linesBefore = $case->lines()->get()->modelKeys();
        $this->getJson($receiptPath, $session)->assertNotFound();
        $this->postJson($route, $input, $outside + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($route, $input, $session + ['Idempotency-Key' => 'no-valida'])->assertUnprocessable()
            ->assertJsonPath('code', 'invalid_idempotency_key');
        $this->postJson($route, array_replace($input, ['reason' => str_repeat('a', 8193)]), $headers)->assertStatus(413);
        $this->postJson($route, array_replace($input, ['reason' => '   ']), $headers)->assertUnprocessable();
        $this->postJson($route, $input + ['state' => 'closed'], $headers)->assertUnprocessable();
        $proof = $this->postJson($route, $input, $headers)->assertOk()
            ->assertJsonPath('state', 'closed')->assertJsonPath('caseId', $case->public_id)->json();
        $this->deleteJson(self::API.'/auth/sessions/current', [], $session)->assertNoContent();

        $resumed = $this->headers($admin);
        $this->getJson($receiptPath, $session)->assertUnauthorized();
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($proof);
        $this->getJson($receiptPath, $outside)->assertNotFound();
        $this->getJson($receiptPath, $peerSession)->assertNotFound();
        $this->postJson($route, $input, $peerSession + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($route, $input, $resumed + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($proof);
        $this->postJson($route, array_replace($input, ['reason' => 'Otro motivo']), $resumed + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($route, $input, $resumed + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->actingAs($admin)->post(route('returns.act', [$case, 'close']), ReturnFixture::key() + [
            'reason' => 'Segundo cierre por Web',
        ])->assertConflict();
        $this->getJson($queue, $resumed)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson(self::API.'/portal/returns/'.$case->public_id, $this->headers($fixture['customer']))
            ->assertOk()->assertJsonPath('summary.state', 'closed');
        $this->assertSame(1, $case->events()->where('action', 'close')->where('operation_key', $key)->count());
        $this->assertSame('rejected', $line->refresh()->state);
        $this->assertSame('missing', $missing->refresh()->state);
        $this->assertSame($linesBefore, $case->lines()->get()->modelKeys());
        $this->assertSame('inspection', $foreign->refresh()->state);
        OperationalTaskScope::query()->where('user_id', $admin->id)->update(['enabled' => false]);
        $this->getJson($receiptPath, $resumed)->assertForbidden();
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertEquals($inventory, DB::table('inventory_movements')->orderBy('id')->get()->all());
        $this->assertEquals($stock, DB::table('stock_pallets')->orderBy('id')->get()->all());
        Mail::assertNothingSent();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_closure_preserves_a_live_hold_and_rolls_back_if_the_event_fails(): void
    {
        config(['mobile.return_closure' => true]);
        Storage::fake('local');
        $fixture = ReturnFixture::make();
        $case = $this->requestReturn($fixture);
        $line = ReturnFixture::inspectTwoReturnedUnits($fixture, $case);
        $quarantine = Location::factory()->for($fixture['warehouse'])->create(['active' => true, 'code' => 'CUARENTENA-MOVIL']);
        LocationCapacitySetting::query()->create([
            'location_id' => $quarantine->id, 'version' => 1, 'facts' => ['use' => ['status' => 'accredited', 'value' => 'quarantine']],
        ]);
        $observations = ['line_id' => $line->id, 'classification' => 'damaged', 'lot' => 'LOTE-DEV',
            'units_per_pallet' => 10, 'pallet_count' => 0, 'peak_quantities' => '2'];
        $workflow = app(ReturnWorkflow::class);
        $workflow->execute($fixture['operator'], $case, 'inspect', ReturnFixture::key() + $observations + [
            'reason' => 'Daño documentado en WMS',
        ], UploadedFile::fake()->createWithContent('inspeccion.pdf', "%PDF-1.4\n% inspección"));
        $workflow->execute($fixture['admin'], $case, 'decide', ReturnFixture::key() + [
            'reason' => 'Retención para revisión', 'line_id' => $line->id, 'outcome' => 'hold', 'location_id' => $quarantine->id,
        ]);
        $this->assertSame('held', $line->refresh()->state);
        $stockTables = ['inventory_movements', 'stock_pallets', 'goods_receipts', 'goods_receipt_lines',
            'receipt_quarantine_cases', 'logistic_units', 'return_lines'];
        $snapshot = fn (): array => array_map(fn (string $table): array => DB::table($table)->orderBy('id')->get()->all(), $stockTables);
        $before = $snapshot();
        Queue::fake();

        $session = $this->headers($fixture['admin']);
        $queue = self::API.'/returns/closure-queue?'.http_build_query([
            'clientId' => $fixture['client']->id, 'warehouseId' => $fixture['warehouse']->id,
        ]);
        $ctx = $this->getJson($queue, $session)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.heldLines', 1)->assertJsonPath('items.0.caseId', $case->public_id);
        $base = self::API.'/returns/'.$case->public_id;
        $key = (string) Str::uuid();
        $headers = $session + ['Idempotency-Key' => $key];
        $input = ['reason' => 'Cierre con retención activa', 'precondition' => $ctx->json('items.0.precondition')];
        $receiptPath = $base.'/closure-operations/'.$key;
        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "return_events"')) {
                throw new RuntimeException('fixture: portal return close event failed');
            }
        });
        $this->postJson($base.'/close', $input, $headers)->assertInternalServerError();
        $this->assertSame('inspection', $case->refresh()->state);
        $this->assertNull($case->closed_at);
        $this->assertSame('held', $line->refresh()->state);
        $this->assertDatabaseMissing('return_events', ['operation_key' => $key]);
        $this->assertDatabaseMissing('mobile_operation_receipts', ['operation_key' => $key]);
        $this->getJson($receiptPath, $session)->assertNotFound();
        $this->assertEquals($before, $snapshot());
        $fail = false;

        $proof = $this->postJson($base.'/close', $input, $headers)->assertOk()->assertJsonPath('state', 'closed')->json();
        $this->getJson($receiptPath, $session)->assertOk()->assertExactJson($proof);
        $this->assertSame('closed', $case->refresh()->state);
        $this->assertSame('held', $line->refresh()->state);
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertEquals($before, $snapshot());
        Queue::assertNothingPushed();
    }

    public function test_web_closure_rejects_a_stale_mobile_command_without_creating_a_receipt(): void
    {
        $fixture = ReturnFixture::make();
        $case = $this->requestReturn($fixture);
        $line = ReturnFixture::inspectTwoReturnedUnits($fixture, $case);
        $admin = $fixture['admin'];
        app(ReturnWorkflow::class)->execute($admin, $case, 'decide', ReturnFixture::key() + [
            'line_id' => $line->id, 'outcome' => 'reject', 'reason' => 'Línea resuelta en WMS',
        ]);
        Queue::fake();
        $session = $this->headers($admin);
        $queue = self::API.'/returns/closure-queue?'.http_build_query([
            'clientId' => $fixture['client']->id, 'warehouseId' => $fixture['warehouse']->id,
        ]);
        $this->getJson($queue, $session)->assertNotFound();
        config(['mobile.return_closure' => true]);
        $input = ['reason' => 'Cierre por Mobile', 'precondition' => $this->getJson($queue, $session)->assertOk()->json('items.0.precondition')];
        $key = (string) Str::uuid();
        $base = self::API.'/returns/'.$case->public_id;

        $this->actingAs($admin)->post(route('returns.act', [$case, 'close']), ReturnFixture::key() + [
            'reason' => 'Cierre por Web',
        ])->assertRedirect(route('returns.show', $case));
        $this->postJson($base.'/close', $input, $session + ['Idempotency-Key' => $key])->assertConflict();
        $this->getJson($base.'/closure-operations/'.$key, $session)->assertNotFound();
        $this->getJson($queue, $session)->assertOk()->assertJsonCount(0, 'items');
        $this->assertSame('closed', $case->refresh()->state);
        $this->assertSame(1, $case->events()->where('action', 'close')->count());
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        Queue::assertNothingPushed();
    }

    public function test_admin_rejects_an_inspected_line_with_one_recoverable_receipt_and_no_stock_effect(): void
    {
        config(['mobile.return_rejection' => true, 'mobile.return_reintegration' => true]);
        Storage::fake('local');
        $fixture = ReturnFixture::make();
        $other = ReturnFixture::make();
        $case = $this->requestReturn($fixture);
        $foreign = $this->requestReturn($other);
        $line = ReturnFixture::inspectTwoReturnedUnits($fixture, $case, requiresClientDecision: true);
        $foreignLine = ReturnFixture::inspectTwoReturnedUnits($other, $foreign);
        $workflow = app(ReturnWorkflow::class);
        $workflow->execute($fixture['operator'], $case, 'inspect', ReturnFixture::key() + [
            'line_id' => $line->id, 'classification' => 'damaged', 'reason' => 'Embalaje sintético dañado',
        ], UploadedFile::fake()->createWithContent('prueba.pdf', "%PDF-1.4\n%%EOF\n"));
        $evidencePath = $line->refresh()->evidence_path;
        $evidenceHash = $line->evidence_hash;
        $movementsBefore = DB::table('inventory_movements')->count();
        $stockBefore = DB::table('stock_pallets')->orderBy('id')->get()->toArray();
        $session = $this->headers($fixture['admin']);
        $foreignSession = $this->headers($other['admin']);
        $workerSession = $this->headers($fixture['operator']);
        $pair = http_build_query(['clientId' => $fixture['client']->id, 'warehouseId' => $fixture['warehouse']->id]);
        $queue = self::API.'/returns/rejection-queue?'.$pair;
        $base = self::API.'/returns/'.$case->public_id.'/lines/'.$line->id;
        $this->getJson(self::API.'/me', $session)->assertOk()->assertJsonFragment(['key' => 'returns.reject']);
        $this->getJson($queue, $foreignSession)->assertNotFound();
        $this->getJson($queue, $workerSession)->assertForbidden();
        $row = $this->getJson($queue, $session)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $case->public_id)->assertJsonPath('items.0.lineId', (string) $line->id)
            ->assertJsonPath('items.0.classification', 'damaged')->assertJsonPath('items.0.expectedUnits', 3)
            ->assertJsonPath('items.0.receivedUnits', 2)->assertJsonMissingPath('items.0.evidencePath')->json('items.0');
        $this->getJson(self::API.'/returns/reintegration-queue?'.$pair, $session)->assertOk()->assertJsonCount(0, 'items');

        $key = (string) Str::uuid();
        $reason = 'Rechazo documentado tras inspección';
        $body = ['precondition' => $row['precondition'], 'reason' => $reason];
        $header = $session + ['Idempotency-Key' => $key];
        $receiptPath = $base.'/rejection-operations/'.$key;
        $this->postJson($base.'/reject', $body + ['locationId' => (string) $fixture['destination']->id], $header)->assertUnprocessable();
        $this->postJson($base.'/reject', ['precondition' => str_repeat('0', 64)] + $body, $header)->assertConflict();
        $this->postJson($base.'/reject', $body, $workerSession + ['Idempotency-Key' => $key])->assertForbidden();
        $this->postJson($base.'/reject', $body, $foreignSession + ['Idempotency-Key' => $key])->assertNotFound();
        $this->getJson($receiptPath, $session)->assertNotFound();
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $proof = $this->postJson($base.'/reject', $body, $header)->assertOk()
            ->assertJsonPath('state', 'rejected')->assertJsonPath('receivedUnits', 2)->assertJsonPath('expectedUnits', 3)
            ->assertJsonPath('classification', 'damaged')->assertJsonMissingPath('receiptId')->assertJsonMissingPath('reason')->json();
        $this->deleteJson(self::API.'/auth/sessions/current', [], $session)->assertNoContent();

        $resumed = $this->headers($fixture['admin']);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($proof);
        $this->getJson($base.'/reintegration-operations/'.$key, $resumed)->assertNotFound();
        $this->postJson($base.'/reject', $body, $resumed + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($proof);
        $this->postJson($base.'/reject', ['reason' => 'Otro motivo'] + $body, $resumed + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->getJson($queue, $resumed)->assertOk()->assertJsonCount(0, 'items');
        $this->actingAs($fixture['admin'])->post(route('returns.act', [$case, 'decide']), ReturnFixture::key() + [
            'line_id' => $line->id, 'reason' => 'Segundo rechazo por Web', 'outcome' => 'reject',
        ])->assertConflict();
        $this->getJson(self::API.'/portal/returns/'.$case->public_id, $this->headers($fixture['customer']))
            ->assertOk()->assertJsonPath('lines.0.stateLabel', 'Rechazada')->assertJsonMissing(['reason' => $reason]);
        $this->assertSame('inspected', $foreignLine->refresh()->state);
        $this->assertSame(1, $case->events()->where('action', 'decide')->where('message', $reason)->count());
        $this->assertSame($evidencePath, $line->refresh()->evidence_path);
        $this->assertSame($evidenceHash, $line->evidence_hash);
        Storage::disk('local')->assertExists($evidencePath);
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('inventory_movements', $movementsBefore);
        $this->assertEquals($stockBefore, DB::table('stock_pallets')->orderBy('id')->get()->toArray());
    }


    public function test_admin_declines_a_requested_portal_return_and_owner_reads_the_outcome(): void
    {
        config(['mobile.return_decline' => true]);
        $fixture = ReturnFixture::make();
        $other = ReturnFixture::make();
        $case = $this->requestReturn($fixture);
        $foreign = $this->requestReturn($other);
        $headers = $this->headers($fixture['admin']);
        $foreignHeaders = $this->headers($other['admin']);
        $pair = http_build_query(['clientId' => $fixture['client']->id, 'warehouseId' => $fixture['warehouse']->id]);
        $queue = self::API.'/returns/decline-queue?'.$pair;
        $path = self::API.'/returns/'.$case->public_id;
        $movements = DB::table('inventory_movements')->count();
        $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonFragment(['key' => 'returns.decline']);
        $this->getJson($queue, $foreignHeaders)->assertNotFound();
        $this->getJson($queue, $this->headers($fixture['operator']))->assertForbidden();
        $precondition = $this->getJson($queue, $headers)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $case->public_id)->assertJsonPath('items.0.expectedUnits', 3)
            ->json('items.0.precondition');
        $key = (string) Str::uuid();
        $receiptPath = $path.'/decline-operations/'.$key;
        $body = ['precondition' => $precondition, 'reason' => 'La documentación de la solicitud ficticia no coincide'];
        $writeHeaders = $headers + ['Idempotency-Key' => $key];
        $this->postJson($path.'/decline', $body + ['requiresClientDecision' => true], $writeHeaders)->assertUnprocessable();
        $this->postJson($path.'/decline', ['precondition' => str_repeat('0', 64)] + $body, $writeHeaders)->assertConflict();
        $this->getJson($receiptPath, $headers)->assertNotFound();
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $proof = $this->postJson($path.'/decline', $body, $writeHeaders)->assertOk()->assertJsonPath('operationKey', $key)
            ->assertJsonPath('state', 'declined')->assertJsonMissingPath('reason')->json();
        $this->assertNotEmpty($proof['closedAt']);
        $this->deleteJson(self::API.'/auth/sessions/current', [], $headers)->assertNoContent();

        $resumed = $this->headers($fixture['admin']);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($proof);
        $this->getJson($receiptPath, $foreignHeaders)->assertNotFound();
        $this->getJson($path.'/authorization-operations/'.$key, $resumed)->assertNotFound();
        $this->postJson($path.'/decline', $body, $resumed + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($proof);
        $this->postJson($path.'/decline', ['reason' => 'Otro motivo'] + $body, $resumed + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($path.'/authorize', $body + ['requiresClientDecision' => false], $resumed + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertConflict();
        $this->getJson($queue, $resumed)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson(self::API.'/portal/returns/'.$case->public_id, $this->headers($fixture['customer']))
            ->assertOk()->assertJsonPath('summary.state', 'declined')->assertJsonPath('summary.stateLabel', 'Denegada')
            ->assertJsonMissing(['reason' => $body['reason']]);
        $this->assertSame('requested', $foreign->refresh()->state);
        $this->assertSame('expected', $case->lines()->sole()->state);
        $this->assertNull($case->refresh()->arrived_at);
        $this->assertNull($case->authorized_at);
        $this->assertSame(1, $case->events()->where('action', 'decline')->where('message', $body['reason'])->count());
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('inventory_movements', $movements);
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
