<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\IntegrationConnection;
use App\Models\IntegrationOperation;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Returns\ReturnWorkflow;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class IntegrationBuyerAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_buyer_access_is_limited_to_one_order_and_one_set_of_requested_actions(): void
    {
        config(['integrations.lab_enabled' => true]);
        $this->seed(RoleSeeder::class);
        $actor = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->firstOrFail())->create();
        $client = Client::factory()->create(['name' => 'TITULAR NO PUBLICO']);
        $foreign = Client::factory()->create();
        $token = $this->store($actor, $client);
        $otherStore = $this->store($actor, $foreign);
        [$one, $ownDispatch] = $this->order($token[0], 'shop-1');
        [, $otherDispatch] = $this->order($token[0], 'shop-2');
        $this->order($otherStore[0], 'shop-3');
        $issuer = '/api/v1/orders/by-external/shop-1/buyer-access';
        $this->postJson($issuer, ['buyer_reference' => 'opaque-subject-a'], $otherStore[1])->assertNotFound();
        $this->postJson($issuer, ['buyer_reference' => 'opaque-subject-a'], $this->store($actor, $client, ['orders.read'])[1])->assertForbidden();
        $first = $this->postJson($issuer, ['buyer_reference' => 'opaque-subject-a'], $token[1])->assertCreated()
            ->assertJsonPath('abilities', ['order.read'])->json('token');
        $firstHeaders = ['Authorization' => 'Bearer '.$first];
        $this->getJson('/api/v1/buyer/operation', $token[1])->assertUnauthorized();
        $this->getJson('/api/v1/buyer/operation', $firstHeaders)->assertOk()
            ->assertJsonPath('reference', 'shop-1')->assertJsonPath('shipments.0.reference', $ownDispatch->dispatchNumber())
            ->assertDontSee('TITULAR NO PUBLICO')->assertDontSee($otherDispatch->dispatchNumber())->assertJsonMissingPath('client_id');
        $this->getJson('/api/v1/items', $firstHeaders)->assertUnauthorized();
        $this->getJson('/api/v1/orders', $firstHeaders)->assertUnauthorized();
        $this->getJson('/api/v1/stock/1', $firstHeaders)->assertUnauthorized();
        $this->getJson('/api/v1/buyer/return-requests', $firstHeaders)->assertForbidden();
        $this->postJson($issuer, ['buyer_reference' => 'opaque-subject-b'], $token[1])->assertConflict();
        $new = $this->postJson($issuer, [
            'buyer_reference' => 'opaque-subject-a', 'can_request_return' => true, 'expires_in_hours' => 1,
        ], $token[1])->assertCreated()->json('token');
        $this->getJson('/api/v1/buyer/operation', $firstHeaders)->assertUnauthorized();
        $headers = ['Authorization' => 'Bearer '.$new, 'Idempotency-Key' => (string) Str::uuid()];
        $input = ['shipment_reference' => $ownDispatch->dispatchNumber(), 'reason' => 'damaged', 'comment' => 'Caja dañada'];
        $this->postJson('/api/v1/buyer/return-requests', [...$input, 'shipment_reference' => $otherDispatch->dispatchNumber()], $headers)
            ->assertNotFound();
        $reference = $this->postJson('/api/v1/buyer/return-requests', $input, $headers)
            ->assertAccepted()->assertJsonPath('status', 'pending_review')->json('reference');
        $this->postJson('/api/v1/buyer/return-requests', $input, $headers)->assertAccepted()->assertJsonPath('reference', $reference);
        $this->postJson('/api/v1/buyer/return-requests', [...$input, 'reason' => 'other'], $headers)->assertConflict();
        $this->getJson('/api/v1/buyer/return-requests', $headers)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reference', $reference)->assertDontSee('Caja dañada');
        $this->assertDatabaseCount('integration_buyer_returns', 1);
        $this->assertDatabaseCount('return_cases', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('integration_buyer_grants', 1);
        $warehouse = Warehouse::factory()->for($client)->create();
        OperationalTaskScope::query()->create([
            'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
        $workflow = app(ReturnWorkflow::class);
        $caseData = [
            'kind' => 'announced', 'warehouse_id' => $warehouse->id, 'client_id' => $client->id, 'reason' => 'Devolución ficticia',
        ];
        $wrong = $workflow->create($actor, [...$caseData, 'dispatch_id' => $otherDispatch->id, 'operation_key' => (string) Str::uuid()]);
        $case = $workflow->create($actor, [...$caseData, 'dispatch_id' => $ownDispatch->id, 'operation_key' => (string) Str::uuid()]);
        $link = route('integration-admin.buyer-return.link');
        $this->actingAs($actor)->post($link, ['buyer_reference' => $reference, 'case_reference' => $wrong->public_id])->assertNotFound();
        $this->post($link, ['buyer_reference' => $reference, 'case_reference' => $case->public_id])->assertSessionHas('status');
        $this->post($link, ['buyer_reference' => $reference, 'case_reference' => $case->public_id])->assertSessionHas('status');
        $this->getJson('/api/v1/buyer/return-requests', $headers)->assertOk()->assertJsonPath('data.0.status', 'requested');
        $workflow->execute($actor, $case, 'authorize', ['operation_key' => (string) Str::uuid()]);
        $this->getJson('/api/v1/buyer/return-requests', $headers)->assertOk()->assertJsonPath('data.0.status', 'authorized')
            ->assertJsonMissingPath('data.0.case_reference');
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseHas('integration_buyer_grants', ['operation_id' => $one->id, 'token_hash' => hash('sha256', $new)]);
        $this->travel(61)->minutes();
        $this->getJson('/api/v1/buyer/return-requests', $headers)->assertUnauthorized();
        $future = $this->postJson($issuer, ['buyer_reference' => 'opaque-subject-a'], $token[1])->assertCreated()->json('token');
        $this->deleteJson($issuer, [], $token[1])->assertNoContent();
        $this->getJson('/api/v1/buyer/operation', ['Authorization' => 'Bearer '.$future])->assertUnauthorized();
    }

    private function store(User $actor, Client $client, array $scopes = ['buyer.grants']): array
    {
        $raw = 'wms_lab_'.bin2hex(random_bytes(32));
        $connection = IntegrationConnection::query()->create([
            'client_id' => $client->id, 'actor_id' => $actor->id, 'name' => 'Tienda ficticia',
            'token_hash' => hash('sha256', $raw), 'scopes' => $scopes, 'expires_at' => now()->addDay(),
        ]);

        return [$connection, ['Authorization' => 'Bearer '.$raw]];
    }

    private function order(IntegrationConnection $connection, string $external): array
    {
        $order = MerchandiseRequest::query()->create([
            'client_id' => $connection->client_id, 'requested_by' => $connection->actor_id,
            'status' => MerchandiseRequest::STATUS_SENT, 'service_level' => 'standard_24h', 'requested_date' => today()->toDateString(),
        ]);
        $operation = $connection->operations()->create([
            'kind' => IntegrationOperation::ORDER, 'request_key' => $external, 'external_id' => $external,
            'fingerprint' => str_repeat('0', 64), 'payload' => [], 'status' => IntegrationOperation::SUCCEEDED,
            'order_id' => $order->id, 'available_at' => now(),
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'merchandise_request_id' => $order->id, 'client_id' => $connection->client_id,
            'status' => GoodsDispatch::STATUS_SENT, 'sent_at' => now(), 'stock_applied_at' => now(),
        ]);

        return [$operation, $dispatch];
    }
}
