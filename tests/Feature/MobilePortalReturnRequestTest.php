<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\InventoryMovement;
use App\Models\ReturnCase;
use App\Models\User;
use App\Services\Inventory\InventoryMovementService;
use App\Services\Mobile\MobileSessionService;
use App\Services\Returns\ReturnWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\ReturnFixture;
use Tests\TestCase;

final class MobilePortalReturnRequestTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1';

    private const RECEIPTS = self::API.'/portal/return-requests/operations/';

    private const CAPABILITY = 'portal.returns.request';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config([
            'mobile.variant' => 'grouped', 'mobile.portal_return_requests' => true,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false,
        ]);
        Mail::fake();
        Notification::fake();
        Queue::fake();
    }

    public function test_lost_response_recovers_the_initial_receipt_from_a_new_session(): void
    {
        $fixture = ReturnFixture::make();
        $shipment = 'expedicion-'.$fixture['dispatch']->id;
        $paths = $this->paths($fixture);
        $key = (string) Str::uuid();
        $author = $fixture['customer'];
        $headers = $this->bearerHeaders($author);
        $payload = $this->payload($fixture, 6);
        $stock = DB::table('stock_pallets')->get()->all();
        $ledger = DB::table('inventory_movements')->get()->all();
        Queue::fake();

        $this->getJson(self::API.'/me', $headers)->assertOk()
            ->assertJsonFragment(['key' => self::CAPABILITY, 'clientIds' => [(string) $fixture['client']->id]]);
        $this->getJson($paths['options'], $headers)->assertOk()
            ->assertExactJson([
                'shipmentId' => $shipment, 'expeditionReference' => $fixture['dispatch']->dispatchNumber(),
                'orderReference' => $fixture['order']->referenceCode(), 'items' => [[
                    'id' => $payload['lines'][0]['id'], 'warehouseId' => (string) $fixture['warehouse']->id,
                    'warehouseName' => $fixture['warehouse']->name, 'article' => $fixture['original']->sku,
                    'lot' => 'LOTE-DEV', 'shippedUnits' => 8, 'requestableUnits' => 8,
                ]], 'page' => 1, 'nextPage' => null,
            ]);
        $this->getJson(self::RECEIPTS.$key, $headers)->assertNotFound();
        $this->postJson($paths['store'], $payload, $headers + ['Idempotency-Key' => $key])->assertCreated();
        $this->deleteJson(self::API.'/auth/sessions/current', [], $headers)->assertNoContent();

        $case = ReturnCase::query()->sole();
        $expected = [
            'key' => $key, 'shipmentId' => $shipment, 'returnId' => $case->public_id, 'reference' => $payload['externalReference'],
            'state' => 'requested', 'requestedAt' => $case->created_at->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
        $this->getJson(self::RECEIPTS.$key, $headers)->assertUnauthorized();
        $resumed = $this->bearerHeaders($author);
        $this->getJson(self::RECEIPTS.$key, $resumed)->assertOk()->assertExactJson($expected);
        $this->postJson($paths['store'], $payload, $resumed + ['Idempotency-Key' => $key])->assertCreated()->assertExactJson($expected);

        $this->assertSame(1, $case->events()->where('action', 'requested')->where('user_id', $author->id)->count());
        app(ReturnWorkflow::class)->execute($fixture['admin'], $case, 'decline',
            ReturnFixture::key() + ['reason' => 'Resolución sintética de prueba']);
        $this->getJson(self::API.'/portal/returns/'.$case->public_id, $resumed)->assertOk()->assertJsonPath('summary.state', 'declined');
        $this->getJson(self::RECEIPTS.$key, $resumed)->assertOk()->assertExactJson($expected);
        $this->postJson($paths['store'], $payload, $resumed + ['Idempotency-Key' => $key])->assertCreated()->assertExactJson($expected);
        $this->assertDatabaseCount('return_cases', 1);
        $this->assertDatabaseCount('return_lines', 1);
        $this->assertEquals($stock, DB::table('stock_pallets')->get()->all());
        $this->assertEquals($ledger, DB::table('inventory_movements')->get()->all());
        $this->assertNoPhysicalApplicationOrDelivery();
    }

    public function test_stale_options_do_not_double_book_the_allowance_and_receipts_are_bound_to_the_creator(): void
    {
        $fixture = ReturnFixture::make();
        $paths = $this->paths($fixture);
        $first = $this->bearerHeaders($fixture['customer']);
        $second = $this->bearerHeaders($this->sameClientAccount($fixture['customer']));
        Queue::fake();
        $key = (string) Str::uuid();
        foreach ([$first, $second] as $headers) {
            $this->getJson($paths['options'], $headers)->assertOk()->assertJsonPath('items.0.requestableUnits', 8);
        }

        $this->postJson($paths['store'], $this->payload($fixture, 6), $first + ['Idempotency-Key' => $key])->assertCreated();
        $this->postJson($paths['store'], $this->payload($fixture, 5), $first + ['Idempotency-Key' => $key])->assertConflict();
        $this->postJson($paths['store'], $this->payload($fixture, 6), $second + ['Idempotency-Key' => $key])->assertNotFound();
        $this->getJson(self::RECEIPTS.$key, $second)->assertNotFound();

        $otherKey = (string) Str::uuid();
        $thirdHeader = $second + ['Idempotency-Key' => $otherKey];
        $this->postJson($paths['store'], $this->payload($fixture, 3), $thirdHeader)->assertUnprocessable();
        $this->getJson(self::RECEIPTS.$otherKey, $second)->assertNotFound();
        $this->getJson($paths['options'], $second)->assertOk()->assertJsonPath('items.0.requestableUnits', 2);
        $this->postJson($paths['store'], $this->payload($fixture, 2), $thirdHeader)->assertCreated();
        $this->getJson($paths['options'], $first)->assertOk()->assertJsonPath('items.0.requestableUnits', 0);
        $this->assertSame(8, (int) DB::table('return_lines')->sum('expected_units'));
        $this->assertDatabaseCount('return_cases', 2);
        $this->assertDatabaseCount('return_events', 2);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertNoPhysicalApplicationOrDelivery();
    }

    public function test_pilot_delegates_other_clients_and_withdrawn_access_cannot_submit_or_read_receipts(): void
    {
        $own = ReturnFixture::make();
        $other = ReturnFixture::make();
        Queue::fake();
        $paths = $this->paths($own);
        $key = (string) Str::uuid();
        $payload = $this->payload($own, 2);
        $owner = $this->bearerHeaders($own['customer']) + ['Idempotency-Key' => $key];
        $delegate = $this->bearerHeaders($this->sameClientAccount($own['customer'], ['returns'])) + ['Idempotency-Key' => $key];
        $foreign = $this->bearerHeaders($other['customer']) + ['Idempotency-Key' => $key];
        $this->postJson($paths['store'], $payload, $owner)->assertCreated();
        $this->getJson($paths['options'], $foreign)->assertNotFound();
        $this->postJson($paths['store'], $payload, $foreign)->assertNotFound();
        $this->getJson(self::RECEIPTS.$key, $foreign)->assertNotFound();
        $this->getJson(self::API.'/me', $delegate)->assertOk()
            ->assertJsonFragment(['key' => 'portal.returns.read'])->assertJsonMissing(['key' => self::CAPABILITY]);
        $this->getJson($paths['options'], $delegate)->assertForbidden();
        $this->postJson($paths['store'], $payload, $delegate)->assertForbidden();
        $this->getJson(self::RECEIPTS.$key, $delegate)->assertForbidden();
        $otherLine = $this->payload($other, 2);
        $this->postJson($paths['store'], $otherLine, $this->bearerHeaders($own['customer']) + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertUnprocessable();

        $own['client']->forceFill(['portal_self_service_pilot_enabled' => true])->save();
        foreach ([
            ['wms.client_portal_self_service_pilot_only' => true],
            ['wms.client_portal_self_service_pilot_only' => false, 'wms.client_portal_self_service_enabled' => false],
            ['wms.client_portal_self_service_enabled' => true, 'mobile.portal_return_requests' => false],
        ] as $change) {
            config($change);
            $this->getJson(self::API.'/me', $owner)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
            $this->getJson($paths['options'], $owner)->assertNotFound();
            $this->postJson($paths['store'], $payload, $owner)->assertNotFound();
            $this->getJson(self::RECEIPTS.$key, $owner)->assertNotFound();
        }

        config(['mobile.portal_return_requests' => true]);
        $own['customer']->update(['client_id' => $other['client']->id]);
        $reassigned = $this->bearerHeaders($own['customer']);
        $this->getJson(self::RECEIPTS.$key, $reassigned)->assertNotFound();
        $this->assertDatabaseCount('return_cases', 1);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertNoPhysicalApplicationOrDelivery();
    }

    public function test_options_paginate_traced_lines_and_strict_input_never_opens_a_case(): void
    {
        $fixture = ReturnFixture::make();
        $writer = app(InventoryMovementService::class);
        $after = $writer->snapshot($fixture['stock']);
        $anotherMovement = $writer->record(
            before: array_replace($after, ['units' => $after['units'] + 2]), after: $after, movementType: InventoryMovement::DISPATCH,
            idempotencyKey: (string) Str::uuid(), correlationId: (string) Str::uuid(), source: $fixture['dispatch'], user: $fixture['admin'],
        );
        Queue::fake();
        $paths = $this->paths($fixture);
        $headers = $this->bearerHeaders($fixture['customer']) + ['Idempotency-Key' => (string) Str::uuid()];
        $this->getJson($paths['options'].'?limit=1', $headers)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', 'partida-'.$fixture['original']->id)->assertJsonPath('nextPage', 2);
        $this->getJson($paths['options'].'?limit=1&page=2', $headers)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', 'partida-'.$anotherMovement->id)->assertJsonPath('items.0.requestableUnits', 2)
            ->assertJsonPath('nextPage', null);
        $this->getJson($paths['options'].'?limit=101', $headers)->assertUnprocessable();
        $payload = $this->payload($fixture, 2);
        $line = $payload['lines'][0];
        foreach ([
            $payload + ['clientId' => '2'],
            ['lines' => ['0' => $line, '2' => $line]] + $payload,
            ['lines' => [$line, $line]] + $payload,
            ['lines' => [['quantity' => '2'] + $line]] + $payload,
            ['lines' => [['id' => 'partida-9999999999999999999'] + $line]] + $payload,
        ] as $invalid) {
            $this->postJson($paths['store'], $invalid, $headers)->assertUnprocessable();
        }
        $this->postJson($paths['store'].'?quantity=3', $payload, $headers)->assertUnprocessable();
        $this->assertDatabaseCount('return_cases', 0);
        $this->assertDatabaseCount('return_events', 0);
        $this->assertNoPhysicalApplicationOrDelivery();
    }

    private function paths(array $fixture): array
    {
        $shipment = self::API.'/shipments/expedicion-'.$fixture['dispatch']->id;

        return ['options' => $shipment.'/return-options', 'store' => $shipment.'/return-requests'];
    }

    private function payload(array $fixture, int $quantity): array
    {
        return [
            'lines' => [['id' => 'partida-'.$fixture['original']->id, 'quantity' => $quantity]],
            'reason' => 'Embalaje sintético', 'externalReference' => 'DEV-MOB-FICTICIO',
        ];
    }

    private function bearerHeaders(User $actor): array
    {
        $result = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['Authorization' => 'Bearer '.$result['accessToken']];
    }

    private function sameClientAccount(User $owner, ?array $grants = null): User
    {
        return User::factory()->withRole($owner->role)->create([
            'client_id' => $owner->client_id, 'active' => true, 'portal_permissions' => $grants,
        ]);
    }

    private function assertNoPhysicalApplicationOrDelivery(): void
    {
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertDatabaseCount('notification_deliveries', 0);
        $this->assertDatabaseCount('notifications', 0);
        Mail::assertNothingSent();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }
}
