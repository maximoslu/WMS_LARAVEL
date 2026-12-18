<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\IntegrationConnection;
use App\Models\IntegrationOperation;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DailyOperations\LogisticsBilling;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\Integrations\IntegrationQueue;
use App\Services\Returns\ClientReturns;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class IntegrationLabTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->client = Client::factory()->create();
        $this->actor = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->firstOrFail())->create();
        config(['integrations.lab_enabled' => true]);
        Bus::fake();
    }

    public function test_order_enters_the_normal_workflow_and_can_be_read_from_the_external_system(): void
    {
        $item = $this->stockItem($this->client);
        $foreign = $this->stockItem(Client::factory()->create());
        StockPallet::factory()->for($item)->create(['quantity_units' => 8, 'status' => StockPallet::STATUS_BLOCKED,
            'stock_category' => StockPallet::CATEGORY_BLOCKED, 'units_per_pallet' => 8, 'full_pallets' => 1,
            'peaks_count' => 0, 'peak_1' => 0, 'received_at' => null]);
        [$connection, $headers] = $this->credentials(IntegrationConnection::SCOPES, true);

        $this->getJson('/api/v1/items', $headers)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $item->id);
        $this->getJson('/api/v1/stock/'.$item->id, $headers)->assertOk()
            ->assertJsonPath('units.available', 60)->assertJsonPath('units.blocked', 8);
        $this->getJson('/api/v1/stock/'.$foreign->id, $headers)->assertNotFound();
        $payload = $this->orderPayload($item);
        $operation = $this->postJson('/api/v1/orders', $payload, $headers)->assertAccepted()->assertJsonPath('attempts', 0)->json('id');
        $this->postJson('/api/v1/orders', $payload, $headers)->assertAccepted()->assertJsonPath('id', $operation);
        $this->getJson('/api/v1/orders/by-external/erp-001', $headers)->assertNotFound();
        $this->assertDatabaseCount('merchandise_requests', 0);
        $this->artisan('integrations:work')->expectsOutput('1 operaciones procesadas.')->assertSuccessful();
        $order = MerchandiseRequest::query()->sole();
        $this->assertSame($this->client->id, $order->client_id);
        $this->assertSame(12, $order->lines()->sole()->requestedUnitsTotal());
        $this->assertDatabaseHas('audit_logs', ['event' => 'merchandise_request_created', 'source' => 'integration', 'auditable_id' => $order->id, 'user_id' => $this->actor->id]);
        $this->getJson('/api/v1/operations/'.$operation, $headers)->assertOk()->assertJsonPath('result.order_id', $order->id);
        $this->postJson('/api/v1/orders', $payload, $headers)->assertOk()->assertJsonPath('id', $operation);
        $this->getJson('/api/v1/orders/by-external/ERP-001', $headers)->assertOk()->assertJsonPath('id', $order->id);
        $this->getJson('/api/v1/orders?limit=1', $headers)->assertOk()->assertJsonPath('data.0.status', 'pending');

        $this->actingAs($this->actor)->post(route('dispatches.requests.generate', $order))->assertSessionHasNoErrors();
        $dispatch = GoodsDispatch::query()->sole();
        $batch = StockPallet::query()->where('item_id', $item->id)->where('status', StockPallet::STATUS_AVAILABLE)->sole();
        $this->patch(route('dispatches.confirm-loading', $dispatch), ['lines' => [[
            'line_id' => $dispatch->lines()->sole()->id,
            'allocations' => [['stock_pallet_id' => $batch->id, 'loaded_partial_units' => 12]],
        ]]])->assertSessionHasNoErrors();
        $dispatch->update(['vehicle_type' => 'rigid', 'transport_mode' => 'client',
            'transport_data' => ['tractor_plate' => '1234ABC', 'carrier_name' => 'Transportista ficticio', 'carrier_tax_id' => 'X1234567X']]);
        $workflow = app(GoodsDispatchWorkflowService::class);
        $workflow->changeStatus($dispatch, GoodsDispatch::STATUS_SENT, $this->actor);
        $workflow->changeStatus($dispatch, GoodsDispatch::STATUS_SENT, $this->actor);
        $this->getJson('/api/v1/shipments?order_id='.$order->id, $headers)->assertOk()
            ->assertJsonPath('data.0.reference', $dispatch->dispatchNumber())->assertJsonPath('data.0.status', 'sent');

        $labelHeaders = [...$headers, 'Idempotency-Key' => 'lab-label-1'];
        $label = $this->postJson('/api/v1/shipments/'.$dispatch->id.'/lab-label', [], $labelHeaders)->assertAccepted()->json('id');
        $queue = app(IntegrationQueue::class);
        $this->assertSame(3, $queue->work(10));
        $this->getJson('/api/v1/operations/'.$label, $headers)->assertOk()->assertJsonPath('error', 'connector_timeout')
            ->assertJsonPath('status', 'pending')->assertJsonPath('attempts', 1);
        $this->assertSame(0, $queue->work(10));
        $this->travel(31)->seconds();
        $this->assertSame(3, $queue->work(10));
        $this->getJson('/api/v1/operations/'.$label, $headers)->assertOk()->assertJsonPath('attempts', 2)
            ->assertJsonPath('result.simulated', true)->assertJsonPath('result.label_text', fn (string $label) => str_contains($label, 'NO VÁLIDA PARA TRANSPORTE'));
        $this->getJson('/api/v1/shipments/'.$dispatch->id.'/lab-tracking', $headers)->assertOk()
            ->assertJsonPath('tracking', 'LAB-'.$connection->id.'-'.$dispatch->id)
            ->assertJsonPath('status', 'sent')->assertJsonPath('delivered_at', null);
        $events = $this->getJson('/api/v1/lab-events', $headers)->assertOk()->assertJsonCount(2, 'data')->json('data');
        $this->assertSame(['order.accepted', 'shipment.status_changed'], array_map(
            fn (array $entry): string => json_decode($entry['result']['body'], true, flags: JSON_THROW_ON_ERROR)['type'], $events
        ));
        foreach ($events as $entry) {
            $delivery = $entry['result'];
            $this->assertSame(202, $delivery['http_status']);
            $this->assertSame('sha256='.hash_hmac('sha256', $delivery['headers']['X-WMS-Timestamp'].'.'.$delivery['body'], $connection->webhook_secret),
                $delivery['headers']['X-WMS-Signature']);
            $this->assertSame(2, $entry['attempts']);
        }
        $this->assertDatabaseCount('merchandise_requests', 1);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->getJson('/api/v1/stock/'.$item->id, $headers)->assertJsonPath('units.registered', 56);

        $month = today()->startOfMonth()->toDateString();
        $billing = app(LogisticsBilling::class);
        $service = DB::table('billing_services')->where('code', 'DISPATCH')->sole();
        $billing->addRate($this->client, $service, [
            'unit' => 'unit', 'price' => '0,25', 'minimum' => '0', 'round_step' => '1',
            'surcharge' => '0', 'valid_from' => $month,
        ], $this->actor);
        $billing->refresh($this->client, $month, $this->actor);
        $billing->refresh($this->client, $month, $this->actor);
        $charged = collect($billing->preview($this->client, $month)['rows'])->sole('source', 'dispatch:'.$dispatch->id);
        $this->assertSame(300, $charged['cents']);
        $this->assertSame($dispatch->dispatchNumber(), $charged['reference']);

        $customer = User::factory()->for($this->client)->withRole(Role::query()->where('slug', Role::CLIENTE)->sole())->create();
        $returns = app(ClientReturns::class);
        $options = $returns->requestOptions($customer, $dispatch->id);
        $movement = InventoryMovement::query()->sole();
        $this->assertSame($movement->id, $options['lines'][0]['movement_id']);
        $this->assertSame(12, $options['lines'][0]['requestable_units']);
        $key = (string) Str::uuid();
        $lines = [['movement_id' => $movement->id, 'quantity' => 2]];
        $created = $returns->request($customer, $dispatch->id, $lines, 'Retorno ficticio de la API', $key);
        $this->assertSame($created, $returns->request($customer, $dispatch->id, $lines, 'Retorno ficticio de la API', $key));
        $this->assertDatabaseCount('return_cases', 1);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertSame(48, $batch->fresh()->quantity_units);
    }

    public function test_scope_expiry_revocation_idempotency_conflicts_and_tenant_boundaries(): void
    {
        $item = $this->stockItem($this->client);
        $foreignClient = Client::factory()->create();
        $foreignItem = $this->stockItem($foreignClient);
        $foreignShipment = GoodsDispatch::factory()->for($foreignClient)->create();
        [$connection, $headers] = $this->credentials(IntegrationConnection::SCOPES);
        [, $readonly] = $this->credentials(['items.read']);
        [, $foreign] = $this->credentials(IntegrationConnection::SCOPES, client: $foreignClient);

        $this->getJson('/api/v1/items')->assertUnauthorized();
        $this->getJson('/api/v1/stock/'.$item->id, $readonly)->assertForbidden();
        $this->postJson('/api/v1/orders', $this->orderPayload($item), $readonly)->assertForbidden();
        $this->postJson('/api/v1/shipments/'.$foreignShipment->id.'/lab-label', [], $headers)->assertNotFound();
        $this->getJson('/api/v1/shipments', $headers)->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/orders', ['client_id' => $foreignClient->id, ...$this->orderPayload($item)], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('client_id');
        $payload = $this->orderPayload($item);
        $operation = $this->postJson('/api/v1/orders', $payload, $headers)->assertAccepted()->assertJsonPath('attempts', 0)->json('id');
        $this->getJson('/api/v1/operations/'.$operation, $foreign)->assertNotFound();
        $this->postJson('/api/v1/orders', [...$payload, 'external_id' => 'already-claimed'], $headers)->assertConflict();
        $this->postJson('/api/v1/orders', $payload, [...$headers, 'Idempotency-Key' => 'changed-key'])->assertConflict();
        $this->postJson('/api/v1/orders', [...$payload, 'notes' => 'change'], $headers)->assertConflict();
        $foreignOrder = $this->postJson('/api/v1/orders', [...$this->orderPayload($foreignItem), 'external_id' => 'other'],
            [...$headers, 'Idempotency-Key' => 'other'])->assertAccepted()->json('id');
        app(IntegrationQueue::class)->work(10);
        $this->getJson('/api/v1/operations/'.$foreignOrder, $headers)->assertOk()->assertJsonPath('error', 'invalid_order_lines');
        $this->getJson('/api/v1/orders/by-external/erp-001', $foreign)->assertNotFound();
        $this->assertDatabaseCount('merchandise_requests', 1);

        $connection->update(['expires_at' => now()->subSecond()]);
        $this->getJson('/api/v1/items', $headers)->assertUnauthorized();
        $connection->update(['expires_at' => now()->addDay(), 'revoked_at' => now()]);
        $this->getJson('/api/v1/items', $headers)->assertUnauthorized();
        $this->getJson('/api/v1/items', $readonly)->assertOk();
        config(['integrations.lab_enabled' => false]);
        $this->getJson('/api/v1/items', $readonly)->assertNotFound();
    }

    public function test_admin_is_scoped_and_can_retry_only_terminal_temporary_failures_once(): void
    {
        $other = Client::factory()->create();
        $operator = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->firstOrFail())->create();
        $this->actingAs($operator)->get(route('integration-admin.index'))->assertForbidden();
        $this->actor->update(['client_id' => $this->client->id]);
        $this->actingAs($this->actor)->post(route('integration-admin.store'), [
            'name' => 'Foreign', 'client_id' => $other->id, 'scopes' => ['stock.read'],
        ])->assertForbidden();
        $issued = $this->post(route('integration-admin.store'), [
            'name' => 'ERP laboratorio', 'client_id' => $this->client->id, 'scopes' => ['webhooks.read'],
        ])->assertCreated();
        $this->assertStringContainsString('no-store', $issued->headers->get('Cache-Control'));
        $connection = IntegrationConnection::query()->sole();
        $this->assertStringNotContainsString($connection->webhook_secret, DB::table('integration_connections')->first()->webhook_secret);
        $this->assertArrayNotHasKey('webhook_secret', $connection->toArray());
        $operation = $connection->operations()->create([
            'kind' => IntegrationOperation::WEBHOOK, 'request_key' => 'retry-1', 'status' => IntegrationOperation::FAILED,
            'fingerprint' => str_repeat('0', 64), 'payload' => [], 'available_at' => now(),
            'attempts' => 3, 'last_error' => 'connector_timeout',
        ]);
        $this->get(route('integration-admin.index'))->assertOk()->assertSeeText('Reintentar')->assertDontSee($connection->webhook_secret);
        $this->post(route('integration-admin.retry', $operation))->assertSessionHasNoErrors();
        $this->assertSame('pending', $operation->fresh()->status);
        $operation->update(['status' => 'failed']);
        $this->post(route('integration-admin.retry', $operation))->assertSessionHasErrors('retry');
        $this->post(route('integration-admin.revoke', $connection))->assertSessionHas('status');
        $this->assertNotNull($connection->fresh()->revoked_at);
    }

    private function stockItem(Client $client): Item
    {
        $item = Item::factory()->for($client)->create(['merchandise_management_mode' => 'units']);
        StockPallet::factory()->for($item)->create([
            'quantity_units' => 60, 'units_per_pallet' => 60, 'full_pallets' => 1, 'peaks_count' => 0,
            'peak_1' => 0, 'lot' => 'LAB-A', 'received_at' => null,
            'location_id' => Location::factory()->for(Warehouse::factory()->for($client)->create())->create()->id,
        ]);

        return $item;
    }

    private function orderPayload(Item $item): array
    {
        return ['external_id' => 'ERP-001', 'service_level' => 'standard_24h',
            'lines' => [['item_id' => $item->id, 'line_type' => 'unit', 'quantity' => 12]]];
    }

    private function credentials(array $scopes, bool $fail = false, ?Client $client = null): array
    {
        $token = 'wms_lab_'.bin2hex(random_bytes(32));
        $connection = IntegrationConnection::query()->create([
            'client_id' => ($client ?? $this->client)->id, 'actor_id' => $this->actor->id,
            'name' => 'Conector ficticio', 'token_hash' => hash('sha256', $token),
            'scopes' => $scopes, 'webhook_secret' => bin2hex(random_bytes(32)),
            'simulate_failure' => $fail, 'expires_at' => now()->addDay(),
        ]);

        return [$connection, ['Authorization' => 'Bearer '.$token, 'Idempotency-Key' => 'erp-001-create']];
    }
}
