<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\OperationalTaskScope;
use App\Models\StockInventorySession;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use App\Services\Stock\BlindStockCount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\Support\BlindInventoryFixture as Fixture;
use Tests\TestCase;

final class MobileBlindInventoryReaderTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1/inventory/blind-counts';

    protected function setUp(): void
    {
        parent::setUp();

        config(['mobile.blind_counts' => true]);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
    }

    public function test_both_rounds_expose_only_the_current_operators_pending_work(): void
    {
        ['counter' => $counter, 'recounter' => $recounter, 'client' => $client, 'warehouse' => $warehouse, 'count' => $count] = $this->fixture();
        $line = $count->countLines()->sole();
        $first = $this->headers($counter);
        $second = $this->headers($recounter);
        $path = self::API.'/'.$count->id;
        $summary = [
            'id' => (string) $count->id,
            'clientId' => (string) $client->id,
            'clientName' => $client->name,
            'warehouseId' => (string) $warehouse->id,
            'warehouseName' => $warehouse->name,
            'pendingLines' => 1,
        ];
        $item = [
            'id' => (string) $line->id,
            'location' => 'A-01',
            'sku' => 'DEMO-CT-01',
            'lot' => 'U07-LOTE',
            'logisticUnit' => 'LAB-MAT-001',
            'round' => 1,
            'requiresSerials' => false,
        ];

        $this->getJson('/api/mobile/v1/me', $first)->assertOk()
            ->assertJsonFragment(['key' => 'blind-counts.read']);
        $this->getJson(self::API, $first)->assertOk()
            ->assertExactJson(['items' => [$summary], 'page' => 1, 'nextPage' => null]);
        $this->getJson($path, $first)->assertOk()
            ->assertExactJson(['count' => $summary, 'items' => [$item], 'page' => 1, 'nextPage' => null]);
        $this->getJson($path, $second)->assertOk()->assertJsonCount(0, 'items')->assertJsonPath('count.pendingLines', 0);
        $this->assertDatabaseCount('stock_inventory_readings', 0);

        app(BlindStockCount::class)->read($counter, $count, $line, Fixture::reading(1));
        $this->getJson($path, $first)->assertOk()->assertJsonCount(0, 'items')->assertJsonPath('count.pendingLines', 0);
        $this->getJson($path, $second)->assertOk()
            ->assertExactJson(['count' => $summary, 'items' => [array_replace($item, ['round' => 2])], 'page' => 1, 'nextPage' => null]);
        $this->assertDatabaseCount('stock_inventory_readings', 1);
    }

    public function test_each_request_checks_assignment_pair_role_and_current_count_state(): void
    {
        ['admin' => $admin, 'counter' => $counter, 'client' => $client, 'warehouse' => $warehouse, 'count' => $count] = $this->fixture();
        $path = self::API.'/'.$count->id;
        $actor = $this->headers($counter);
        $other = User::factory()->for($counter->role)->create();
        $this->allow($other, $client, $warehouse);
        $this->allow($admin, $client, $warehouse);
        $this->getJson($path, $this->headers($other))->assertNotFound();
        $this->getJson(self::API, $this->headers($admin))->assertForbidden();
        $this->getJson($path, ['X-Mobile-Revision' => '1'])->assertUnauthorized();

        $otherWarehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $this->allow($counter, $client, $otherWarehouse);
        OperationalTaskScope::query()->where('user_id', $counter->id)->where('warehouse_id', $warehouse->id)
            ->update(['enabled' => false]);
        $this->getJson(self::API, $actor)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($path, $actor)->assertNotFound();

        OperationalTaskScope::query()->where('user_id', $counter->id)->where('warehouse_id', $warehouse->id)
            ->update(['enabled' => true]);
        $this->getJson($path, $actor)->assertOk();
        $count->update(['status' => StockInventorySession::STATUS_COMPLETED, 'final_summary' => ['qty' => 137]]);
        $this->getJson(self::API, $actor)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($path, $actor)->assertNotFound();
    }

    public function test_the_grouped_flag_bounds_paging_and_a_serial_prompt_never_returns_expected_serials(): void
    {
        ['counter' => $counter, 'admin' => $admin, 'scope' => $scope, 'count' => $count] = $this->fixture();
        $line = $count->countLines()->sole();
        $line->update(['identity' => $line->identity + ['expected_serials' => ['PRIVATE-SERIAL-TEST']]]);
        $actor = $this->headers($counter);
        $path = self::API.'/'.$count->id;

        $detail = $this->getJson($path, $actor)->assertOk()->assertJsonPath('items.0.requiresSerials', true);
        $this->assertStringNotContainsString('PRIVATE-SERIAL-TEST', $detail->getContent());
        $this->getJson(self::API.'?limit=51', $actor)->assertUnprocessable();
        $this->getJson($path.'?page=1001', $actor)->assertUnprocessable();

        $newer = app(BlindStockCount::class)->start($admin, $scope);
        $this->getJson(self::API.'?limit=1', $actor)->assertOk()
            ->assertJsonPath('items.0.id', (string) $newer->id)->assertJsonPath('nextPage', 2);
        $this->getJson(self::API.'?limit=1&page=2', $actor)->assertOk()
            ->assertJsonPath('items.0.id', (string) $count->id)->assertJsonPath('nextPage', null);

        config(['mobile.blind_counts' => false]);
        $this->getJson('/api/mobile/v1/me', $actor)->assertOk()
            ->assertJsonMissing(['key' => 'blind-counts.read']);
        $this->getJson(self::API, $actor)->assertNotFound();
        $this->getJson($path, $actor)->assertNotFound();
    }

    private function fixture(): array
    {
        $fixture = Fixture::make();
        $this->allow($fixture['counter'], $fixture['client'], $fixture['warehouse']);
        $this->allow($fixture['recounter'], $fixture['client'], $fixture['warehouse']);
        $fixture['count'] = app(BlindStockCount::class)->start($fixture['admin'], $fixture['scope']);

        return $fixture;
    }

    private function allow(User $actor, Client $client, Warehouse $warehouse): void
    {
        OperationalTaskScope::query()->create([
            'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191/api/mobile/v1/me'),
            $actor->email,
            'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
