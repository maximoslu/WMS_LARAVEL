<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\MerchandiseRequests\MerchandiseRequestCancellationService;
use App\Services\Mobile\MobilePortalOrderCancellation;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobilePortalOrderCancellationFixture;
use Tests\TestCase;
use UnexpectedValueException;

final class MobilePortalOrderCancellationTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1';

    private const RECEIPTS = 'mobile_portal_order_cancellation_receipts';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config(['mobile.variant' => 'grouped', 'mobile.portal_order_cancellation' => true]);
        Mail::fake();
        Queue::fake();
        Http::preventStrayRequests();
    }

    public function test_a_titular_cancels_a_pending_order_once_and_recovers_its_original_receipt_in_another_session(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $requester = $this->actor($client);
        $owner = $this->actor($client);
        $order = $this->order($requester);
        $line = $order->lines()->sole();
        $outside = $this->actor(Client::factory()->create(['active' => true]));
        $delegate = $this->actor($client, ['cases', 'reports', 'returns']);
        $key = (string) Str::uuid();
        $path = $this->path($order);
        $headers = $this->headers($owner);
        $outsideHeaders = $this->headers($outside);
        $delegateHeaders = $this->headers($delegate);
        $operation = $path.'/cancellation-operations/'.$key;
        $snapshots = $this->physicalSnapshot();

        $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonFragment([
            'key' => MobilePortalOrderCancellation::CAPABILITY, 'clientIds' => [(string) $client->id],
        ]);
        $this->getJson(self::API.'/me', $delegateHeaders)->assertOk()->assertJsonMissing(['key' => MobilePortalOrderCancellation::CAPABILITY]);
        $this->getJson($path.'/cancellation-context', $delegateHeaders)->assertForbidden();
        $this->getJson($path.'/cancellation-context', $outsideHeaders)->assertNotFound();
        $context = $this->getJson($path.'/cancellation-context', $headers)->assertOk()
            ->assertJsonPath('orderId', 'pedido-'.$order->id)->assertJsonPath('clientId', (string) $client->id)
            ->assertJsonPath('reference', $order->referenceCode())->assertJsonPath('state', 'pending')->json();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $context['precondition']);
        $input = ['precondition' => $context['precondition']];
        $write = $headers + ['Idempotency-Key' => $key];
        $this->postJson($path.'/cancel', $input, $delegateHeaders + ['Idempotency-Key' => $key])->assertForbidden();
        $this->postJson($path.'/cancel', $input, $outsideHeaders + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($path.'/cancel', $input + ['state' => 'cancelled'], $write)->assertUnprocessable();
        $this->getJson($operation, $headers)->assertNotFound();

        $receipt = $this->postJson($path.'/cancel', $input, $write)->assertOk()->json();
        $event = $this->cancellationEvent($order, $owner, $key);
        $this->assertSame([
            'operationKey' => $key, 'orderId' => 'pedido-'.$order->id, 'clientId' => (string) $client->id,
            'reference' => $context['reference'], 'state' => 'cancelled',
            'recordedAt' => $event->occurred_at->utc()->toIso8601ZuluString(), 'correlationId' => $key,
        ], $receipt);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->cancelled_at);
        $this->assertEquals($line->getAttributes(), $line->fresh()->getAttributes());
        $this->assertDatabaseHas(self::RECEIPTS, [
            'operation_key' => $key, 'actor_id' => $owner->id, 'client_id' => $client->id,
            'merchandise_request_id' => $order->id, 'audit_log_id' => $event->id,
        ]);
        $this->postJson($path.'/cancel', $input, $write)->assertOk()->assertExactJson($receipt);
        $this->postJson($path.'/cancel', ['precondition' => str_repeat('a', 64)], $write)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($path.'/cancel', $input, $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->getJson($operation, $this->headers($requester))->assertNotFound();
        $this->getJson($operation, $outsideHeaders)->assertNotFound();
        $this->getJson($operation, $delegateHeaders)->assertForbidden();
        $this->deleteJson(self::API.'/auth/sessions/current', [], $headers)->assertNoContent();
        $this->getJson($operation, $headers)->assertUnauthorized();
        $newSession = $this->headers($owner);
        $this->getJson($operation, $newSession)->assertOk()->assertExactJson($receipt);
        $this->getJson($path.'/cancellation-context', $newSession)->assertOk()->assertJsonPath('state', 'cancelled')
            ->assertJsonPath('precondition', null);
        $this->actingAs($delegate)->patch(route('merchandise-requests.cancel', $order))->assertForbidden();
        $this->assertDatabaseCount(self::RECEIPTS, 1);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'merchandise_request_cancelled')->count());
        $this->assertEquals($snapshots, $this->physicalSnapshot());
        $this->assertNoDelivery();
    }

    public function test_context_rejects_stale_lines_and_new_reservations_or_expeditions_without_side_effects(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->actor($client);
        $order = $this->order($owner);
        $line = $order->lines()->sole();
        $path = $this->path($order);
        $headers = $this->headers($owner);
        $write = $headers + ['Idempotency-Key' => (string) Str::uuid()];
        $token = $this->getJson($path.'/cancellation-context', $headers)->assertOk()->json('precondition');
        DB::table('merchandise_request_lines')->where('id', $line->id)->update(['requested_units' => $line->requested_units + 1]);
        $this->postJson($path.'/cancel', ['precondition' => $token], $write)->assertConflict();
        $next = $this->getJson($path.'/cancellation-context', $headers)->assertOk()->json('precondition');
        $this->assertIsString($next);
        $this->assertNotSame($token, $next);

        $batch = StockPallet::factory()->create(['client_id' => $client->id, 'item_id' => $line->item_id, 'quantity_units' => 80]);
        $reservation = StockReservation::query()->create([
            'client_id' => $client->id, 'merchandise_request_id' => $order->id, 'merchandise_request_line_id' => $line->id,
            'stock_pallet_id' => $batch->id, 'remaining_units' => 7,
        ]);
        $snapshot = $this->physicalSnapshot();
        $this->getJson($path.'/cancellation-context', $headers)->assertOk()->assertJsonPath('precondition', null);
        $this->postJson($path.'/cancel', ['precondition' => $next], $write)->assertConflict();
        $this->assertEquals($snapshot, $this->physicalSnapshot());
        $this->assertSame(7, $reservation->fresh()->remaining_units);
        $this->assertDatabaseCount('stock_reservation_events', 0);

        $dispatchOrder = $this->order($owner);
        $dispatchPath = $this->path($dispatchOrder);
        $dispatchToken = $this->getJson($dispatchPath.'/cancellation-context', $headers)->assertOk()->json('precondition');
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id, 'merchandise_request_id' => $dispatchOrder->id, 'status' => GoodsDispatch::STATUS_DRAFT,
        ]);
        $this->getJson($dispatchPath.'/cancellation-context', $headers)->assertOk()->assertJsonPath('precondition', null);
        $this->postJson($dispatchPath.'/cancel', ['precondition' => $dispatchToken], $write)->assertConflict();
        $this->assertSame(GoodsDispatch::STATUS_DRAFT, $dispatch->fresh()->status);
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame('pending', $dispatchOrder->fresh()->status);
        $this->assertDatabaseCount(self::RECEIPTS, 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertNoDelivery();
    }

    public function test_web_status_request_with_a_stale_bound_model_cannot_overwrite_a_committed_cancellation(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->actor($client);
        $warehouse = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->sole())->create();
        $order = $this->order($owner);
        $path = $this->path($order);
        $headers = $this->headers($owner);
        $token = $this->getJson($path.'/cancellation-context', $headers)->assertOk()->json('precondition');
        $interleave = true;
        DB::listen(static function (QueryExecuted $query) use ($order, $owner, &$interleave): void {
            if ($interleave && str_starts_with($query->sql, 'select * from "merchandise_requests" where "id" = ?')
                && (int) ($query->bindings[0] ?? 0) === $order->id) {
                $interleave = false;
                app(MerchandiseRequestCancellationService::class)->cancel($order, $owner);
            }
        });

        $this->actingAs($warehouse)->patch(route('merchandise-requests.update-status', $order), ['status' => 'preparing'])
            ->assertRedirect(route('merchandise-requests.show', $order))
            ->assertSessionHasErrors(['status' => 'El pedido ha cambiado. Revisa su estado antes de continuar.']);
        $this->assertFalse($interleave);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'merchandise_request_status_changed', 'auditable_id' => $order->id]);
        $this->postJson($path.'/cancel', ['precondition' => $token], $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->assertDatabaseCount(self::RECEIPTS, 0);
        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertNoDelivery();
    }

    public function test_unsupported_states_and_failed_receipt_do_not_commit_the_mobile_cancellation(): void
    {
        $owner = $this->actor(Client::factory()->create(['active' => true]));
        $headers = $this->headers($owner);
        $draft = $this->order($owner, 'draft');
        $preparing = $this->order($owner, 'preparing');
        $this->getJson($this->path($draft).'/cancellation-context', $headers)->assertNotFound();
        $this->getJson($this->path($preparing).'/cancellation-context', $headers)->assertOk()
            ->assertJsonPath('state', 'preparing')->assertJsonPath('precondition', null);
        $order = $this->order($owner);
        $path = $this->path($order);
        $input = ['precondition' => $this->getJson($path.'/cancellation-context', $headers)->assertOk()->json('precondition')];
        $key = (string) Str::uuid();
        $write = $headers + ['Idempotency-Key' => $key];
        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'update "'.self::RECEIPTS.'"')) {
                throw new RuntimeException('fixture: falló el acuse después de cancelar');
            }
        });
        $before = $order->getAttributes();
        $this->postJson($path.'/cancel', $input, $write)->assertInternalServerError();
        $this->assertEquals($before, $order->fresh()->getAttributes());
        $this->assertDatabaseMissing('audit_logs', ['event' => 'merchandise_request_cancelled']);
        $this->assertDatabaseCount(self::RECEIPTS, 0);
        $this->getJson($path.'/cancellation-operations/'.$key, $headers)->assertNotFound();
        $fail = false;
        $this->postJson($path.'/cancel', $input, $write)->assertOk()->assertJsonPath('state', 'cancelled');
        config(['mobile.portal_order_cancellation' => false]);
        $this->getJson($path.'/cancellation-operations/'.$key, $headers)->assertNotFound();
        $this->assertDatabaseCount(self::RECEIPTS, 1);
        $this->assertNoDelivery();
    }

    public function test_the_synthetic_cohort_audits_exactly_one_cancellation_and_retires_access(): void
    {
        $template = $this->actor(Client::factory()->create(['active' => true, 'code' => 'MOB-AURORA']));
        $template->forceFill(['email' => 'aurora@mobile-lab.test'])->save();
        $fixture = new MobilePortalOrderCancellationFixture('RL31DEC72A001');
        $manifest = $fixture->seed();
        $this->assertSame($fixture->queueName(), $manifest['queue']);
        $primary = self::API.'/orders/'.$manifest['orderId'];
        $otherOrder = self::API.'/orders/'.$manifest['otherOrderId'];
        $control = self::API.'/orders/'.$manifest['ineligibleOrderId'];
        $owner = User::query()->where('email', $manifest['ownerLogin'])->sole();
        $delegate = $this->headers(User::query()->where('email', $manifest['delegateLogin'])->sole());
        $outside = $this->headers(User::query()->where('email', $manifest['otherOwnerLogin'])->sole());
        $headers = $this->headers($owner);
        $key = (string) Str::uuid();
        $proof = $primary.'/cancellation-operations/'.$key;
        $this->getJson($control.'/cancellation-context', $headers)->assertOk()
            ->assertJsonPath('reference', $manifest['ineligibleReference'])->assertJsonPath('state', 'preparing')->assertJsonPath('precondition', null);
        $this->getJson($otherOrder.'/cancellation-context', $outside)->assertOk()
            ->assertJsonPath('reference', $manifest['otherReference'])->assertJsonPath('clientId', $manifest['otherClientId']);
        $this->getJson($primary.'/cancellation-context', $outside)->assertNotFound();
        $this->getJson($primary.'/cancellation-context', $delegate)->assertForbidden();
        $input = ['precondition' => $this->getJson($primary.'/cancellation-context', $headers)->assertOk()
            ->assertJsonPath('reference', $manifest['reference'])->json('precondition')];
        $this->assertSame(0, $fixture->audit($manifest['baseline'], $manifest['updatedAt'], cancelled: false)['cancelled']);
        $receipt = $this->postJson($primary.'/cancel', $input, $headers + ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('state', 'cancelled')->assertJsonPath('clientId', $manifest['clientId'])->json();
        $this->getJson($proof, $this->headers($owner))->assertOk()->assertExactJson($receipt);
        $this->getJson($proof, $delegate)->assertForbidden();
        $this->getJson($proof, $outside)->assertNotFound();
        $this->assertSame(
            ['orders' => 3, 'cancelled' => 1, 'receipts' => 1, 'movements' => 0, 'reservations' => 0, 'notices' => 0],
            $fixture->audit($manifest['baseline'], $manifest['updatedAt'], cancelled: true),
        );
        $foreign = MerchandiseRequest::query()->findOrFail(substr($manifest['otherOrderId'], strlen('pedido-')));
        $original = $foreign->only(['notes', 'updated_at']);
        $foreign->update(['notes' => 'Alteración de control.']);
        try {
            $fixture->audit($manifest['baseline'], $manifest['updatedAt'], cancelled: true);
            $this->fail('El auditor debe rechazar cambios de los pedidos de control.');
        } catch (UnexpectedValueException $error) {
            $this->assertStringContainsString('orders', $error->getMessage());
        } finally {
            $foreign->forceFill($original)->save();
        }
        $this->assertSame(['retiredClients' => 2, 'retiredAccounts' => 3, 'revokedSessions' => 4], $fixture->close());
        $this->getJson($proof, $headers)->assertUnauthorized();
        $this->assertDatabaseCount(self::RECEIPTS, 1);
        $this->assertNoDelivery();
    }

    private function actor(Client $client, ?array $grants = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', Role::CLIENTE)->sole())->create([
            'client_id' => $client->id, 'active' => true, 'portal_permissions' => $grants,
        ]);
    }

    private function order(User $requester, string $state = 'pending'): MerchandiseRequest
    {
        $order = MerchandiseRequest::factory()->create(['client_id' => $requester->client_id, 'requested_by' => $requester->id, 'status' => $state]);
        $item = Item::factory()->create(['client_id' => $requester->client_id]);
        MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $order->id, 'item_id' => $item->id, 'requested_units' => 20,
        ]);

        return $order->fresh();
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }

    private function path(MerchandiseRequest $order): string
    {
        return self::API.'/orders/pedido-'.$order->id;
    }

    private function cancellationEvent(MerchandiseRequest $order, User $actor, string $key): AuditLog
    {
        return AuditLog::query()->where('event', 'merchandise_request_cancelled')->where('source', 'mobile')
            ->where('correlation_id', $key)->where('client_id', $order->client_id)->where('user_id', $actor->id)
            ->where('auditable_id', $order->id)->sole();
    }

    private function physicalSnapshot(): array
    {
        return array_map(static fn (string $table): array => DB::table($table)->orderBy('id')->get()->all(), [
            'goods_dispatches', 'inventory_movements', 'stock_pallets', 'stock_reservations', 'stock_reservation_events',
        ]);
    }

    private function assertNoDelivery(): void
    {
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('notification_deliveries', 0);
        Queue::assertNothingPushed();
        Mail::assertNothingOutgoing();
        Http::assertNothingSent();
    }
}
