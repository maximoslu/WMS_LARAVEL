<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockInventoryCountLine;
use App\Models\StockInventorySession;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use App\Services\Stock\BlindStockCount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\BlindInventoryFixture as Fixture;
use Tests\Support\MobileCountDiscrepancyLabFixture;
use Tests\TestCase;

final class MobileCountDiscrepanciesTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1/inventory/count-discrepancies';

    protected function setUp(): void
    {
        parent::setUp();
        config(['mobile.variant' => 'grouped', 'mobile.inventory_count_discrepancies' => true, 'mobile.blind_counts' => true]);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
    }

    public function test_closed_adjusted_and_dismissed_lines_share_the_web_comparison_and_never_include_earlier_versions(): void
    {
        $fixture = Fixture::make();
        ['admin' => $admin, 'counter' => $counter, 'recounter' => $recounter, 'batch' => $batch, 'scope' => $scope] = $fixture;
        foreach (['LAB-MAT-002', 'LAB-MAT-003'] as $label) {
            $other = $batch->replicate();
            $other->forceFill(['pallet_code' => $label, 'lot' => $label])->save();
        }
        $this->grant($admin, $scope);
        $this->grant($counter, $scope);
        $counts = app(BlindStockCount::class);
        $count = $counts->start($admin, $scope);
        [$adjusted, $dismissed, $matched] = $count->countLines()->orderBy('id')->get()->all();
        $path = $this->path($scope, $count->id);
        $supervisor = $this->headers($admin);
        $operator = $this->headers($counter);

        $this->getJson($path, $supervisor)->assertNotFound();
        $blind = $this->getJson('/api/mobile/v1/inventory/blind-counts/'.$count->id, $operator)->assertOk()
            ->assertJsonCount(3, 'items');
        foreach (['expectedUnits', 'firstUnits', 'secondUnits', 'deltaUnits', 'expected_serials'] as $field) {
            $this->assertStringNotContainsString($field, $blind->getContent());
        }
        $this->getJson($path, $operator)->assertForbidden();

        $counts->read($counter, $count, $adjusted, Fixture::reading(1, 131));
        $counts->read($recounter, $count, $adjusted, Fixture::reading(2, 131));
        $counts->decide($admin, $count, $adjusted, ['decision' => 'restart'] + Fixture::approval());
        $counts->read($counter, $count, $adjusted, Fixture::reading(1, 129, 2));
        $counts->read($recounter, $count, $adjusted, Fixture::reading(2, 129, 2));
        $counts->decide($admin, $count, $adjusted, ['version' => 2] + Fixture::approval());
        $this->getJson($path, $supervisor)->assertNotFound();

        $counts->read($counter, $count, $dismissed, ['label' => 'LAB-MAT-002'] + Fixture::reading(1, 140));
        $counts->read($recounter, $count, $dismissed, ['label' => 'LAB-MAT-002'] + Fixture::reading(2, 138));
        $counts->decide($admin, $count, $dismissed, ['decision' => 'dismiss', 'reason' => 'MOTIVO PRIVADO'] + Fixture::approval());
        $counts->read($counter, $count, $matched, ['label' => 'LAB-MAT-003'] + Fixture::reading(1, 137));
        $this->assertSame(StockInventorySession::STATUS_COMPLETED, $count->fresh()->status);

        $before = $this->snapshot($count);
        $this->getJson('/api/mobile/v1/me', $supervisor)->assertOk()->assertJsonFragment([
            'key' => 'inventory-count-discrepancies.read', 'scopes' => [[
                'clientId' => (string) $scope['client_id'], 'clientName' => $fixture['client']->name,
                'warehouseId' => (string) $scope['warehouse_id'], 'warehouseName' => $fixture['warehouse']->name,
            ]],
        ]);
        $this->getJson('/api/mobile/v1/me', $operator)->assertOk()->assertJsonMissing(['key' => 'inventory-count-discrepancies.read']);
        $summary = [
            'id' => (string) $count->id, 'clientId' => (string) $scope['client_id'], 'clientName' => $fixture['client']->name,
            'warehouseId' => (string) $scope['warehouse_id'], 'warehouseName' => $fixture['warehouse']->name,
            'zone' => $scope['zone'], 'completedAt' => $count->fresh()->completed_at->utc()->toIso8601ZuluString(),
            'discrepancyLines' => 2,
        ];
        $this->getJson($this->path($scope), $supervisor)->assertOk()->assertExactJson(['items' => [$summary], 'page' => 1, 'nextPage' => null]);
        $this->getJson($path.'&limit=1', $supervisor)->assertOk()->assertExactJson([
            'count' => $summary, 'page' => 1, 'nextPage' => 2,
            'items' => [[
                'id' => (string) $adjusted->id, 'location' => 'A-01', 'sku' => 'DEMO-CT-01', 'lot' => 'U07-LOTE',
                'logisticUnit' => 'LAB-MAT-001', 'state' => 'adjusted', 'serialTracked' => false, 'expectedUnits' => 137,
                'firstUnits' => 129, 'secondUnits' => 129, 'deltaUnits' => -8, 'movementId' => (string) $adjusted->fresh()->movement_id,
            ]],
        ]);
        $secondPage = $this->getJson($path.'&limit=1&page=2', $supervisor)->assertOk()->assertExactJson([
            'count' => $summary, 'page' => 2, 'nextPage' => null,
            'items' => [[
                'id' => (string) $dismissed->id, 'location' => 'A-01', 'sku' => 'DEMO-CT-01', 'lot' => 'LAB-MAT-002',
                'logisticUnit' => 'LAB-MAT-002', 'state' => 'dismissed', 'serialTracked' => false, 'expectedUnits' => 137,
                'firstUnits' => 140, 'secondUnits' => 138, 'deltaUnits' => 1, 'movementId' => null,
            ]],
        ]);
        $this->assertStringNotContainsString('MOTIVO PRIVADO', $secondPage->getContent());
        $this->assertEquals($before, $this->snapshot($count));
        $this->getJson('/api/mobile/v1/inventory/blind-counts/'.$count->id, $operator)->assertNotFound();
    }

    public function test_live_exact_scopes_flag_paging_and_count_type_bound_reading(): void
    {
        ['admin' => $admin, 'counter' => $counter, 'recounter' => $recounter, 'scope' => $scope] = Fixture::make();
        $counts = app(BlindStockCount::class);
        $count = $counts->start($admin, $scope);
        $line = $count->countLines()->sole();
        $counts->read($counter, $count, $line, Fixture::reading(1));
        $counts->read($recounter, $count, $line, Fixture::reading(2));
        $counts->decide($admin, $count, $line, Fixture::approval());
        $supervisor = $this->headers($admin);
        $direction = $this->headers(User::factory()->withRole(Role::query()->where('slug', Role::SUPERADMIN)->sole())->create(['active' => true]));
        $path = $this->path($scope, $count->id);
        $wrongWarehouse = Warehouse::factory()->create(['active' => true, 'client_id' => null]);
        $wrongScope = ['warehouse_id' => $wrongWarehouse->id] + $scope;
        $this->grant($admin, $wrongScope);

        $this->getJson($path, $supervisor)->assertNotFound();
        $this->getJson($path, $direction)->assertOk();
        $this->getJson($this->path($wrongScope, $count->id), $direction)->assertNotFound();
        $this->getJson($this->path($wrongScope), $supervisor)->assertOk()->assertJsonCount(0, 'items');
        $this->grant($admin, $scope);
        $this->getJson($path, $supervisor)->assertOk();
        $this->getJson($path.'&limit=51', $supervisor)->assertUnprocessable();
        $this->getJson($path.'&page=1001', $supervisor)->assertUnprocessable();
        $this->getJson(self::API.'/'.$count->id, $supervisor)->assertUnprocessable();

        $newer = $counts->start($admin, $scope);
        $latestLine = $newer->countLines()->sole();
        $counts->read($counter, $newer, $latestLine, Fixture::reading(1, 126));
        $counts->read($recounter, $newer, $latestLine, Fixture::reading(2, 126));
        $counts->decide($admin, $newer, $latestLine, ['decision' => 'dismiss'] + Fixture::approval());
        $this->getJson($this->path($scope).'&limit=1', $supervisor)->assertOk()
            ->assertJsonPath('items.0.id', (string) $newer->id)->assertJsonPath('nextPage', 2);
        $this->getJson($this->path($scope).'&limit=1&page=2', $supervisor)->assertOk()
            ->assertJsonPath('items.0.id', (string) $count->id)->assertJsonPath('nextPage', null);

        $newer->update(['mode' => StockInventorySession::MODE_VERIFICATION]);
        $this->getJson($this->path($scope, $newer->id), $supervisor)->assertNotFound();
        // An inconsistent snapshot from another exact source may never qualify or appear in the detail.
        $line->inventoryLocation->update(['warehouse_id' => $wrongWarehouse->id]);
        $this->getJson($path, $direction)->assertNotFound();
        $this->getJson($this->path($scope), $supervisor)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson('/api/mobile/v1/me', $supervisor)->assertOk()
            ->assertJsonMissing(['key' => 'inventory-count-discrepancies.read']);
        $line->inventoryLocation->update(['warehouse_id' => $scope['warehouse_id']]);
        OperationalTaskScope::query()->where('user_id', $admin->id)->where('warehouse_id', $scope['warehouse_id'])->update(['enabled' => false]);
        $this->getJson($path, $supervisor)->assertNotFound();
        $this->getJson($path, $direction)->assertOk();
        config(['mobile.inventory_count_discrepancies' => false]);
        $this->getJson($path, $direction)->assertNotFound();
        $this->getJson('/api/mobile/v1/me', $direction)->assertOk()->assertJsonMissing(['key' => 'inventory-count-discrepancies.read']);
    }

    public function test_dedicated_synthetic_cohort_materializes_canonical_decisions_and_audits_read_only_requests(): void
    {
        $actors = Fixture::make();
        foreach (['administracion' => 'admin', 'almacen' => 'counter', 'almacen2' => 'recounter'] as $login => $actor) {
            $actors[$actor]->update(['email' => $login.'@mobile-lab.test']);
        }
        $fixture = new MobileCountDiscrepancyLabFixture('RL31DEC3207');
        $manifest = $fixture->seed();
        $scope = ['client_id' => $manifest['clientId'], 'warehouse_id' => $manifest['warehouseId']];
        $other = ['client_id' => $manifest['otherClientId'], 'warehouse_id' => $manifest['otherWarehouseId']];
        $admin = $this->headers($actors['admin']);
        $direction = $this->headers(User::factory()->withRole(Role::query()->where('slug', Role::SUPERADMIN)->sole())->create(['active' => true]));
        $this->getJson($this->path($scope, (int) $manifest['countId']), $admin)->assertOk()
            ->assertJsonPath('items.0.expectedUnits', 24)->assertJsonPath('items.0.firstUnits', 18)->assertJsonPath('items.0.secondUnits', 18)
            ->assertJsonPath('items.0.deltaUnits', -6)->assertJsonPath('items.0.movementId', $manifest['movementId']);
        $this->getJson($this->path($scope, (int) $manifest['countId']), $this->headers($actors['counter']))->assertForbidden();
        $this->getJson($this->path($other, (int) $manifest['otherCountId']), $admin)->assertNotFound();
        $this->getJson($this->path($other, (int) $manifest['otherCountId']), $direction)->assertOk()
            ->assertJsonPath('items.0.state', 'dismissed')->assertJsonPath('items.0.movementId', null);
        $this->assertSame([
            'countDiscrepancyClosedCounts' => 2, 'countDiscrepancyAdjustments' => 1, 'countDiscrepancyReadWrites' => 0,
        ], $fixture->audit($manifest['countDiscrepancyAuditSha256']));
        $this->assertSame(['countDiscrepancyScopesRetired' => 3, 'countDiscrepancyClientsArchived' => 2], $fixture->close());
        $this->getJson($this->path($scope), $admin)->assertNotFound();
        $this->getJson($this->path($other), $direction)->assertNotFound();
        $this->assertDatabaseCount('inventory_movements', 3);
    }

    private function path(array $scope, ?int $count = null): string
    {
        $path = $count === null ? self::API : self::API.'/'.$count;

        return $path.'?'.http_build_query(['clientId' => $scope['client_id'], 'warehouseId' => $scope['warehouse_id']]);
    }

    private function grant(User $actor, array $scope): void
    {
        OperationalTaskScope::query()->create([
            'user_id' => $actor->id, 'client_id' => $scope['client_id'], 'warehouse_id' => $scope['warehouse_id'], 'enabled' => true,
        ]);
    }

    private function snapshot(StockInventorySession $count): array
    {
        return [
            $count->fresh()->getAttributes(),
            StockInventoryCountLine::query()->orderBy('id')->get()->toArray(),
            StockPallet::query()->orderBy('id')->get()->toArray(),
            DB::table('stock_inventory_readings')->orderBy('id')->get()->all(),
            DB::table('inventory_movements')->orderBy('id')->get()->all(),
            DB::table('audit_logs')->orderBy('id')->get()->all(),
        ];
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
