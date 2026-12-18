<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\IntegrationCarrierLabel;
use App\Models\IntegrationConnection;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\ReturnCase;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Integrations\ClientIntegrationCatalog;
use App\Services\Integrations\IntegrationQueue;
use App\Services\Integrations\IntegrationReconciliation;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class IntegrationConnectorsTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['integrations.lab_enabled' => true]);
        $this->seed(RoleSeeder::class);
        $this->client = Client::factory()->create();
        $this->actor = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->firstOrFail())->create();
    }

    public function test_shop_catalog_orders_revision_cancellation_and_drift_conciliation(): void
    {
        [$connection, $headers] = $this->connection(['orders.write', 'orders.read', 'shop.manage', 'connections.read'], provider: 'shop_lab');
        $item = $this->item($this->client);
        $foreign = $this->item(Client::factory()->create());
        $variant = ['line_type' => 'unit', 'simulated_available' => 999];
        $this->putJson('/api/v1/shop/variants/VAR-A', ['item_id' => $foreign->id, ...$variant], $headers)->assertNotFound();
        $this->putJson('/api/v1/shop/variants/VAR-A', ['item_id' => $item->id, ...$variant], $headers)->assertOk()
            ->assertJsonPath('sku', 'var-a');
        $this->getJson('/api/v1/shop/variants', $headers)->assertOk()->assertJsonPath('data.0.available_units', 999);
        $this->artisan('integrations:reconcile', ['--connection' => $connection->id])
            ->expectsOutput('0 cambios y 1 diferencias de tienda conciliadas.')->assertSuccessful();
        $this->getJson('/api/v1/shop/variants', $headers)->assertOk()->assertJsonPath('data.0.available_units', 60);
        $this->assertDatabaseHas('integration_shop_variants', ['item_id' => $item->id, 'last_discrepancy' => 999]);
        $this->assertSame(0, app(IntegrationReconciliation::class)->run($connection->id)['discrepancies']);

        $data = ['external_id' => 'shop-001', 'service_level' => 'standard_24h', 'lines' => [['sku' => 'VAR-A', 'quantity' => 12]]];
        $id = $this->postJson('/api/v1/shop/orders', $data, $headers)->assertAccepted()->json('id');
        $this->postJson('/api/v1/shop/orders', $data, $headers)->assertAccepted()->assertJsonPath('id', $id);
        $this->postJson('/api/v1/orders', [], $headers)->assertConflict();
        $queue = app(IntegrationQueue::class);
        $this->assertSame(1, $queue->work(10));
        $order = MerchandiseRequest::query()->sole();
        $this->assertSame(12, $order->lines()->sole()->requestedUnitsTotal());

        $change = ['revision' => 2, 'service_level' => 'same_day', 'lines' => [['sku' => 'var-a', 'quantity' => 9]]];
        $changeId = $this->postJson('/api/v1/shop/orders/shop-001/changes', $change, $headers)->assertAccepted()->json('id');
        $this->postJson('/api/v1/shop/orders/shop-001/changes', $change, $headers)->assertAccepted()->assertJsonPath('id', $changeId);
        $queue->work(10);
        $this->assertSame(9, $order->lines()->sole()->requestedUnitsTotal());
        $this->assertSame('same_day', $order->fresh()->service_level->value);
        $outdated = $this->postJson('/api/v1/shop/orders/shop-001/changes', [...$change, 'revision' => 1],
            [...$headers, 'Idempotency-Key' => 'old-revision'])->assertAccepted()->json('id');
        $queue->work(10);
        $this->getJson('/api/v1/operations/'.$outdated, $headers)->assertOk()->assertJsonPath('error', 'revision_outdated');
        $this->postJson('/api/v1/shop/orders/shop-001/cancel', [], $headers)->assertAccepted();
        $queue->work(10);
        $this->getJson('/api/v1/orders/by-external/shop-001', $headers)->assertOk()->assertJsonPath('status', 'cancelled');
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('merchandise_requests', 1);
        $this->getJson('/api/v1/connections', $headers)->assertOk()->assertJsonPath('data.0.contract', 'u10-shop-v1')
            ->assertJsonMissingPath('data.0.token_hash');
        $projection = app(ClientIntegrationCatalog::class)->orderSync($this->client->id, $connection->id);
        $this->assertSame(['external_id', 'kind', 'status', 'updated_at'], array_keys($projection[0]));
        $this->assertSame('shop-001', $projection[0]['external_id']);
        $customerRole = Role::query()->where('slug', Role::CLIENTE)->firstOrFail();
        $holder = User::factory()->withRole($customerRole)->for($this->client)->create();
        $catalog = app(ClientIntegrationCatalog::class);
        $catalog->configureStore($holder, $connection->id, ['store_name' => 'Tienda renovada', 'sync_enabled' => false]);
        $this->assertDatabaseHas('integration_connections', ['id' => $connection->id, 'store_name' => 'Tienda renovada', 'sync_enabled' => false]);
        $this->expectException(ModelNotFoundException::class);
        $catalog->orderSync($foreign->client_id, $connection->id);
    }

    public function test_incremental_cursor_only_contains_permitted_client_snapshots_and_is_recoverable(): void
    {
        $other = Client::factory()->create();
        $item = $this->item($this->client);
        $this->item($other);
        GoodsReceipt::factory()->for($this->client)->create(['status' => GoodsReceipt::STATUS_CONFIRMED, 'external_document_number' => 'RE-LOCAL']);
        GoodsReceipt::factory()->for($other)->create(['status' => GoodsReceipt::STATUS_CONFIRMED, 'external_document_number' => 'RE-AJENA']);
        $case = $this->returnCase(GoodsDispatch::factory()->for($this->client)->create());
        $scopes = ['receipts.read', 'returns.read', 'items.read', 'stock.read', 'changes.read'];
        [$connection, $headers] = $this->connection($scopes);
        [, $foreign] = $this->connection($scopes, client: $other);
        $service = app(IntegrationReconciliation::class);
        $this->assertSame(4, $service->run($connection->id)['changes']);
        $this->assertSame(0, $service->run($connection->id)['changes']);
        $this->getJson('/api/v1/receipts', $headers)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.external_id', 'RE-LOCAL');
        $this->getJson('/api/v1/returns', $headers)->assertOk()->assertJsonPath('data.0.reference', $case->public_id);
        $first = $this->getJson('/api/v1/changes?limit=2', $headers)->assertOk()->assertJsonPath('has_more', true)
            ->assertJsonCount(2, 'data')->json('next_after_id');
        $end = $this->getJson('/api/v1/changes?after_id='.$first, $headers)->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('has_more', false)->json('next_after_id');
        $this->getJson('/api/v1/changes', $foreign)->assertOk()->assertJsonCount(0, 'data');
        $item->update(['description' => 'Descripción revisada']);
        $this->assertSame(1, $service->run($connection->id)['changes']);
        $this->getJson('/api/v1/changes?after_id='.$end, $headers)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.data.description', 'Descripción revisada');
        $connection->update(['scopes' => ['changes.read', 'receipts.read']]);
        $this->getJson('/api/v1/changes', $headers)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.topic', 'receipts');
    }

    public function test_carrier_recovers_ambiguous_label_cancel_and_return_without_duplicates_or_stock_effects(): void
    {
        [$connection, $headers] = $this->connection(['transport.write'], failure: true);
        [, $rival] = $this->connection(['transport.write']);
        $dispatch = GoodsDispatch::factory()->for($this->client)->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        $prefix = '/api/v1/shipments/'.$dispatch->id.'/lab-';
        $queue = app(IntegrationQueue::class);

        $label = $this->postJson($prefix.'label', [], $headers)->assertAccepted()->json('id');
        $queue->work(10);
        $this->getJson('/api/v1/operations/'.$label, $headers)->assertJsonPath('error', 'connector_timeout');
        $this->assertDatabaseCount('integration_carrier_labels', 1);
        $rivalId = $this->postJson($prefix.'label', [], $rival)->assertAccepted()->json('id');
        $queue->work(10);
        $this->getJson('/api/v1/operations/'.$rivalId, $rival)->assertJsonPath('error', 'label_on_other_connection');
        $this->travel(31)->seconds();
        $queue->work(10);
        $tracking = $this->getJson($prefix.'tracking', $headers)->assertOk()->assertJsonPath('label_status', 'active')->json('tracking');
        $this->assertSame('LAB-'.$connection->id.'-'.$dispatch->id, $tracking);
        $cancel = $this->postJson($prefix.'label/cancel', [], $headers)->assertAccepted()->json('id');
        $queue->work(10);
        $this->getJson('/api/v1/operations/'.$cancel, $headers)->assertJsonPath('error', 'connector_timeout');
        $this->travel(31)->seconds();
        $queue->work(10);
        $this->getJson($prefix.'tracking', $headers)->assertOk()->assertJsonPath('label_status', 'cancelled');
        $this->assertSame(GoodsDispatch::STATUS_PREPARING, $dispatch->fresh()->status);

        $dispatch->update(['status' => GoodsDispatch::STATUS_SENT, 'sent_at' => now(), 'stock_applied_at' => now()]);
        $case = $this->returnCase($dispatch);
        $returnId = $this->postJson($prefix.'return-label', ['return_reference' => $case->public_id], $headers)
            ->assertAccepted()->json('id');
        $queue->work(10);
        $this->getJson('/api/v1/operations/'.$returnId, $headers)->assertJsonPath('error', 'connector_timeout');
        $this->travel(31)->seconds();
        $queue->work(10);
        $this->getJson('/api/v1/operations/'.$returnId, $headers)->assertJsonPath('result.direction', 'return');
        $returnTracking = $this->getJson($prefix.'tracking?return_reference='.$case->public_id, $headers)->assertOk()->json('tracking');
        $this->assertNotSame($tracking, $returnTracking);
        $this->assertSame(2, IntegrationCarrierLabel::query()->count());
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    private function connection(array $scopes, string $provider = 'erp_lab', bool $failure = false, ?Client $client = null): array
    {
        $token = 'wms_lab_'.bin2hex(random_bytes(32));
        $connection = IntegrationConnection::query()->create([
            'client_id' => ($client ?? $this->client)->id, 'actor_id' => $this->actor->id, 'name' => 'Conector ficticio',
            'token_hash' => hash('sha256', $token), 'scopes' => $scopes, 'expires_at' => now()->addDay(),
            'simulate_failure' => $failure, 'provider' => $provider, 'store_code' => $provider === 'shop_lab' ? 'shop-a' : null,
            'sync_enabled' => $provider === 'shop_lab',
        ]);

        return [$connection, ['Authorization' => 'Bearer '.$token, 'Idempotency-Key' => 'operation-a']];
    }

    private function item(Client $client): Item
    {
        $item = Item::factory()->for($client)->create(['merchandise_management_mode' => 'units']);
        StockPallet::factory()->for($item)->create(['quantity_units' => 60, 'units_per_pallet' => 60, 'full_pallets' => 1,
            'peaks_count' => 0, 'peak_1' => 0, 'received_at' => null]);

        return $item;
    }

    private function returnCase(GoodsDispatch $dispatch): ReturnCase
    {
        $warehouse = Warehouse::factory()->create(['client_id' => $dispatch->client_id]);

        return ReturnCase::query()->create([
            'public_id' => (string) Str::uuid(), 'creation_hash' => hash('sha256', (string) Str::uuid()), 'client_id' => $dispatch->client_id,
            'warehouse_id' => $warehouse->id, 'goods_dispatch_id' => $dispatch->id, 'kind' => 'announced',
            'state' => 'authorized', 'reason' => 'Ficticia', 'authorized_at' => now(),
        ]);
    }
}
