<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\OperationalTaskScope;
use App\Models\ReturnCase;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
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
        $this->getJson(self::API.'/me', $admin)->assertOk()->assertJsonFragment(['key' => 'returns.authorize']);
        $this->getJson(self::QUEUE, $operator)->assertForbidden();
        $this->getJson(self::QUEUE, $customer)->assertForbidden();

        $queue = $this->getJson(self::QUEUE, $admin)->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.caseId', $case->public_id)
            ->assertJsonPath('items.0.expectedUnits', 3)->assertJsonPath('items.0.lineCount', 1)
            ->assertJsonPath('items.0.dispatchReference', $fixture['dispatch']->dispatchNumber())
            ->assertJsonPath('items.0.requiresClientDecision', false);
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
        $this->postJson($act, array_replace($input, ['precondition' => str_repeat('0', 64)]),
            $admin + ['Idempotency-Key' => $key])->assertConflict();
        $this->getJson($receiptPath, $admin)->assertNotFound();
        $response = $this->postJson($act, $input, $admin + ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('state', 'authorized')->assertJsonPath('operationKey', $key)
            ->assertJsonPath('correlationId', $key)->assertJsonPath('caseId', $case->public_id)->json();
        $this->assertArrayNotHasKey('reason', $response);
        $this->deleteJson(self::API.'/auth/sessions/current', [], $admin)->assertNoContent();

        $resumed = $this->headers($fixture['admin']);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($response);
        $this->getJson($receiptPath, $foreignAdmin)->assertNotFound();
        $this->postJson($act, $input, $resumed + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($response);
        $this->postJson($act, array_replace($input, ['requiresClientDecision' => false]),
            $resumed + ['Idempotency-Key' => $key])->assertConflict();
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

        OperationalTaskScope::query()->where('user_id', $fixture['admin']->id)->update(['enabled' => false]);
        $this->getJson($receiptPath, $resumed)->assertForbidden();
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
