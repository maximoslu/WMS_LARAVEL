<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\InboundNotice;
use App\Models\IntegrationCarrierLabel;
use App\Models\IntegrationConnection;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\ReturnCase;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Integrations\ClientIntegrationCatalog;
use App\Services\Integrations\IntegrationQueue;
use App\Services\Integrations\IntegrationReconciliation;
use App\Services\Inventory\InventoryMovementService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\ReturnFixture;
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

    public function test_incremental_window_drains_and_replays_while_new_changes_are_committed(): void
    {
        $this->freezeTime();
        $scopes = ['changes.read', 'items.read', 'shipments.read'];
        [$connection, $headers] = $this->connection($scopes);
        [$sameClient, $sameClientHeaders] = $this->connection($scopes);
        $other = Client::factory()->create();
        [$foreign, $foreignHeaders] = $this->connection($scopes, client: $other);
        Item::factory()->for($this->client)->create(['sku' => 'I1-INICIAL-A']);
        Item::factory()->for($this->client)->create(['sku' => 'I1-INICIAL-B']);
        Item::factory()->for($other)->create(['sku' => 'I1-AJENO']);
        $shipment = GoodsDispatch::factory()->for($this->client)->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        $service = app(IntegrationReconciliation::class);
        $this->assertSame(3, $service->run($connection->id)['changes']);

        $first = $this->getJson('/api/v1/changes?limit=1', $headers)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('has_more', true)
            ->assertJsonCount(1, 'data')->json();
        $through = $first['through_id'];
        $tail = '/api/v1/changes?limit=2&after_id='.$first['next_after_id'].'&through_id='.$through;
        $last = $this->getJson($tail, $headers)->assertOk()->assertJsonPath('has_more', false)
            ->assertJsonCount(2, 'data')->assertJsonPath('next_after_id', $through)
            ->assertJsonPath('data.1.data.status', GoodsDispatch::STATUS_PREPARING)->json();
        $this->assertSame($first['data'][0]['observed_at'], $last['data'][1]['observed_at']);
        $this->assertCount(3, array_unique([$first['data'][0]['id'], ...array_column($last['data'], 'id')]));

        $this->assertSame(1, $service->run($foreign->id)['changes']);
        $item = Item::factory()->for($this->client)->create(['sku' => 'I1-SIGUIENTE']);
        $shipment->update(['status' => GoodsDispatch::STATUS_SENT, 'sent_at' => now()]);
        $this->assertSame(2, $service->run($connection->id)['changes']);
        $this->assertSame(0, $service->run($connection->id)['changes']);

        $this->getJson('/api/v1/changes?limit=1&through_id='.$through, $headers)->assertOk()->assertExactJson($first);
        $this->getJson($tail, $headers)->assertOk()->assertExactJson($last);
        $next = $this->getJson('/api/v1/changes?after_id='.$through, $headers)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.entity_id', $item->id)->assertJsonPath('data.1.entity_id', $shipment->id)
            ->assertJsonPath('data.1.data.status', GoodsDispatch::STATUS_SENT)->assertJsonPath('has_more', false)->json();
        $this->assertGreaterThan($through, $next['through_id']);
        $this->getJson('/api/v1/changes?after_id='.$next['next_after_id'], $headers)->assertOk()->assertExactJson([
            'data' => [], 'next_after_id' => $next['next_after_id'], 'through_id' => $next['next_after_id'], 'has_more' => false,
        ]);

        $this->assertSame(4, $service->run($sameClient->id)['changes']);
        $this->getJson('/api/v1/changes?through_id='.$through, $sameClientHeaders)->assertUnprocessable()
            ->assertJsonValidationErrors('through_id');
        $this->getJson('/api/v1/changes?through_id='.$through, $foreignHeaders)->assertUnprocessable()
            ->assertJsonValidationErrors('through_id');
        $this->getJson('/api/v1/changes?through_id='.$through.'&after_id='.$next['next_after_id'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('through_id');
        $connection->update(['scopes' => ['changes.read', 'items.read']]);
        $this->getJson('/api/v1/changes?through_id='.$through, $headers)->assertUnprocessable()
            ->assertJsonValidationErrors('through_id');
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

    public function test_enterprise_receipt_notices_and_return_requests_are_scoped_idempotent_and_do_not_apply_stock(): void
    {
        $fixture = ReturnFixture::make();
        $this->client = $fixture['client'];
        $this->actor = $fixture['admin'];
        [$connection, $headers] = $this->connection(['receipts.write', 'returns.write', 'returns.read']);
        [, $reader] = $this->connection(['receipts.read', 'returns.read']);
        $otherClient = Client::factory()->create();
        [, $foreign] = $this->connection(['receipts.write', 'returns.write'], client: $otherClient);

        $queue = app(IntegrationQueue::class);
        $receipt = [
            'external_id' => 'ASN-001', 'warehouse_id' => $fixture['warehouse']->id, 'expected_on' => '2027-01-03',
            'lines' => [['item_id' => $fixture['item']->id, 'expected_units' => 12]],
        ];
        $this->postJson('/api/v1/receipts', $receipt, $reader)->assertForbidden();
        $this->postJson('/api/v1/receipts', $receipt + ['client_id' => $otherClient->id], $headers)->assertUnprocessable();
        $noticeOperation = $this->postJson('/api/v1/receipts', $receipt, $headers)->assertAccepted()->json('id');
        $this->postJson('/api/v1/receipts', $receipt, $headers)->assertAccepted()->assertJsonPath('id', $noticeOperation);
        $this->postJson('/api/v1/receipts', [...$receipt, 'expected_on' => '2027-01-04'], $headers)->assertConflict();
        $this->getJson('/api/v1/operations/'.$noticeOperation, $foreign)->assertNotFound();

        $outside = Warehouse::factory()->for($this->client)->create(['active' => true, 'code' => 'ASN-OUT']);
        $this->getJson('/api/v1/warehouses', $reader)->assertForbidden();
        $this->getJson('/api/v1/warehouses', $headers)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $fixture['warehouse']->id);
        $this->getJson('/api/v1/warehouses', $foreign)->assertOk()->assertJsonCount(0, 'data');
        $wrongWarehouse = $this->postJson('/api/v1/receipts', [...$receipt, 'warehouse_id' => $outside->id, 'external_id' => 'ASN-002'],
            [...$headers, 'Idempotency-Key' => 'asn-outside'])->assertAccepted()->json('id');
        $this->assertSame(2, $queue->work(10, $connection->id));
        $notice = InboundNotice::query()->sole();
        $this->assertSame($this->client->id, $notice->client_id);
        $this->assertSame(12, $notice->lines()->sole()->expected_units);
        $this->postJson('/api/v1/receipts', $receipt, $headers)->assertOk()
            ->assertJsonPath('result.notice_reference', $notice->referenceCode());
        $this->getJson('/api/v1/operations/'.$wrongWarehouse, $headers)->assertOk()
            ->assertJsonPath('status', 'failed')->assertJsonPath('error', 'scope_unavailable');

        $options = '/api/v1/shipments/'.$fixture['dispatch']->id.'/return-options';
        $this->getJson($options, $headers)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.movement_id', $fixture['original']->id)->assertJsonPath('data.0.requestable_units', 8);
        $this->getJson($options, $foreign)->assertNotFound();
        $this->getJson($options, $reader)->assertForbidden();

        $returned = [
            'external_id' => 'RMA-001', 'warehouse_id' => $fixture['warehouse']->id, 'dispatch_id' => $fixture['dispatch']->id,
            'reason' => 'Parte ficticio de devolución', 'lines' => [['movement_id' => $fixture['original']->id, 'quantity' => 3]],
        ];
        $returnOperation = $this->postJson('/api/v1/returns', $returned, $headers)->assertAccepted()->json('id');
        $this->postJson('/api/v1/returns', [...$returned, 'reason' => 'Otro motivo'], $headers)->assertConflict();
        $this->assertSame(1, $queue->work(10, $connection->id));
        $case = ReturnCase::query()->sole();
        $this->assertSame('requested', $case->state);
        $this->assertNull($case->authorized_at);
        $this->assertSame(3, $case->lines()->sole()->expected_units);
        $this->postJson('/api/v1/returns', $returned, $headers)->assertOk()->assertJsonPath('id', $returnOperation)
            ->assertJsonPath('result.return_reference', $case->public_id);
        $this->getJson('/api/v1/returns', $reader)->assertOk()->assertJsonPath('data.0.reference', $case->public_id);
        $this->getJson($options, $headers)->assertOk()->assertJsonPath('data.0.requestable_units', 5);

        $excess = $this->postJson('/api/v1/returns', [...$returned, 'external_id' => 'RMA-002',
            'lines' => [['movement_id' => $fixture['original']->id, 'quantity' => 6]]],
            [...$headers, 'Idempotency-Key' => 'rma-excess'])->assertAccepted()->json('id');
        $this->assertSame(1, $queue->work(10, $connection->id));
        $this->getJson('/api/v1/operations/'.$excess, $headers)->assertOk()->assertJsonPath('error', 'invalid_return_request');
        $this->assertDatabaseCount('return_cases', 1);
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertSame(1, InventoryMovement::query()->count());
        $this->assertSame(4, $fixture['stock']->fresh()->quantity_units);

        $this->postJson('/api/v1/receipts', [...$receipt, 'external_id' => 'ASN-003'],
            [...$headers, 'Idempotency-Key' => 'asn-revoked'])->assertAccepted();
        $connection->update(['revoked_at' => now()]);
        $this->assertSame(1, $queue->work(10, $connection->id));
        $this->assertDatabaseHas('integration_operations', ['external_id' => 'asn-003', 'last_error' => 'connection_unavailable']);
        $this->assertDatabaseCount('inbound_notices', 1);
        $this->postJson('/api/v1/returns', $returned, $headers)->assertUnauthorized();

        config(['integrations.lab_enabled' => false]);
        $this->postJson('/api/v1/receipts', $receipt, $headers)->assertNotFound();
    }

    public function test_return_options_require_a_traced_origin_in_the_issuers_warehouse_scope(): void
    {
        $fixture = ReturnFixture::make();
        $this->client = $fixture['client'];
        $this->actor = $fixture['admin'];
        [, $headers] = $this->connection(['returns.write']);
        $outside = Warehouse::factory()->for($this->client)->create(['active' => true]);
        $location = Location::factory()->for($outside)->create();
        $batch = StockPallet::factory()->for($fixture['item'])->for($location)->create(['quantity_units' => 4]);
        $outsideDispatch = GoodsDispatch::factory()->for($this->client)->create([
            'status' => GoodsDispatch::STATUS_SENT, 'sent_at' => now(), 'stock_applied_at' => now(),
        ]);

        $ledger = app(InventoryMovementService::class);
        $after = $ledger->snapshot($batch);
        $ledger->record(array_replace($after, ['units' => 12]), $after, InventoryMovement::DISPATCH,
            (string) Str::uuid(), (string) Str::uuid(), source: $outsideDispatch, user: $this->actor);
        $path = '/api/v1/shipments/';
        $this->getJson($path.$outsideDispatch->id.'/return-options', $headers)->assertNotFound();

        $after = $ledger->snapshot($fixture['stock']);
        $ledger->record($after, array_replace($after, ['units' => 12]), InventoryMovement::REVERSAL,
            (string) Str::uuid(), (string) Str::uuid(), source: $fixture['dispatch'], user: $this->actor,
            reversalOfId: $fixture['original']->id);
        $this->getJson($path.$fixture['dispatch']->id.'/return-options', $headers)->assertOk()
            ->assertExactJson(['data' => [], 'next_after_id' => null]);
    }

    public function test_portal_shows_connection_availability_without_disclosing_the_issuer_or_expanding_permissions(): void
    {
        $this->withoutVite();
        config(['wms.portal_extensions.integrations.enabled' => true]);
        [$shop] = $this->connection(['shop.manage'], provider: 'shop_lab');
        $customerRole = Role::query()->where('slug', Role::CLIENTE)->firstOrFail();
        $holder = User::factory()->withRole($customerRole)->for($this->client)->create();
        $delegate = User::factory()->withRole($customerRole)->for($this->client)->create(['portal_permissions' => ['integrations']]);
        $other = User::factory()->withRole($customerRole)->for(Client::factory())->create();
        $detail = route('client-portal.integrations.show', $shop);
        $update = route('client-portal.integrations.update', $shop);

        $this->actingAs($holder)->get($detail)->assertOk()->assertSee('Guardar preferencias');
        $this->actingAs($delegate)->get($detail)->assertOk()->assertDontSee('Guardar preferencias');
        $this->put($update, ['store_name' => 'Cambio delegado', 'sync_enabled' => true])->assertForbidden();
        $this->actingAs($other)->get($detail)->assertNotFound();

        $shop->update(['expires_at' => now()->subSecond()]);
        $this->actingAs($holder)->get($detail)->assertOk()->assertSee('Caducada')->assertDontSee('Guardar preferencias');
        $shop->update(['expires_at' => now()->addDay()]);
        $this->actor->update(['active' => false]);
        $this->get($detail)->assertOk()->assertSee('No disponible')
            ->assertDontSee('Emisor sin acceso')->assertDontSee('Guardar preferencias');
        $this->put($update, ['store_name' => 'Cambio titular', 'sync_enabled' => false])->assertConflict();
    }

    public function test_documented_api_methods_match_the_versioned_routes(): void
    {
        $spec = json_decode(file_get_contents(base_path('docs/research/UBIKA_U10_API_V1.openapi.json')), true, flags: JSON_THROW_ON_ERROR);
        $documented = collect($spec['paths'])->flatMap(fn (array $operations, string $path) => array_map(
            fn (string $method): string => strtoupper($method).' '.$path,
            array_keys($operations),
        ))->sort()->values()->all();
        $registered = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'))
            ->flatMap(fn ($route) => array_map(
                fn (string $method): string => $method.' '.Str::after($route->uri(), 'api/v1'),
                array_diff($route->methods(), ['HEAD']),
            ))->sort()->values()->all();

        $this->assertSame($registered, $documented);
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
