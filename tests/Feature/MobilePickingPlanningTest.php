<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use App\Services\Stock\GuidedPicking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\Support\GuidedPickingFixture;
use Tests\TestCase;

final class MobilePickingPlanningTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1';

    protected function setUp(): void
    {
        parent::setUp();

        config(['mobile.picking_planning' => true, 'wms.picking_laboratory' => true]);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
    }

    public function test_a_visible_plan_uses_canonical_priority_location_and_workload_without_changing_stock_or_reservations(): void
    {
        ['admin' => $admin, 'client' => $client, 'warehouse' => $warehouse, 'operator' => $operator, 'order' => $order,
            'scope' => $scope] = GuidedPickingFixture::make();
        $order->update(['requested_date' => today()->toDateString()]);
        $run = app(GuidedPicking::class)->create($admin, $order->id, $warehouse->id, $operator->id, (string) Str::uuid());
        $original = $run->task->getRawOriginal();
        $moves = InventoryMovement::query()->count();
        $reserves = StockReservation::query()->orderBy('id')->get()->toArray();
        $next = Location::query()->findOrFail($run->lines()->orderBy('id')->firstOrFail()->plan['location_id']);
        $first = $this->headers($operator);
        $planner = $this->headers($admin);
        $other = User::factory()->withRole($operator->role)->create();
        OperationalTaskScope::query()->create($scope + ['user_id' => $other->id, 'enabled' => true]);
        $path = $this->queue($warehouse);

        $pair = [
            'clientId' => (string) $client->id, 'clientName' => $client->name,
            'warehouseId' => (string) $warehouse->id, 'warehouseName' => $warehouse->name,
        ];
        $capabilities = $this->getJson(self::API.'/me', $first)->assertOk()->json('capabilities');
        $this->assertSame([$pair], collect($capabilities)->firstWhere('key', 'picking.read')['scopes']);
        $this->getJson($path.'&limit=1', $first)->assertOk()->assertExactJson([
            'items' => [[
                'id' => (string) $run->id, 'orderReference' => $order->referenceCode(), 'status' => OperationalTask::PENDING,
                'priority' => 1, 'requestedDate' => today()->toDateString(), 'nextLocation' => $next->code,
                'zone' => $next->zone, 'atRisk' => true,
            ]],
            'page' => 1, 'nextPage' => null,
            'workload' => ['tasks' => 1, 'remainingUnits' => (int) $run->lines()->sum('planned_units'), 'atRisk' => 1],
        ]);
        $this->getJson($path, $planner)->assertOk()->assertJsonPath('workload.tasks', 1);
        $this->getJson($path, $this->headers($other))->assertOk()->assertJsonCount(0, 'items')
            ->assertJsonPath('workload', ['tasks' => 0, 'remainingUnits' => 0, 'atRisk' => 0]);
        $this->assertSame($original, $run->task->fresh()->getRawOriginal());
        $this->assertSame($reserves, StockReservation::query()->orderBy('id')->get()->toArray());
        $this->assertDatabaseCount('inventory_movements', $moves);
    }

    public function test_each_read_checks_current_pair_and_flags(): void
    {
        ['admin' => $admin, 'client' => $client, 'warehouse' => $warehouse, 'operator' => $operator,
            'order' => $order] = GuidedPickingFixture::make();
        $run = app(GuidedPicking::class)->create($admin, $order->id, $warehouse->id, $operator->id, (string) Str::uuid());
        $otherWarehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        OperationalTaskScope::query()->create([
            'user_id' => $operator->id, 'client_id' => $client->id, 'warehouse_id' => $otherWarehouse->id, 'enabled' => true,
        ]);
        $actor = $this->headers($operator);
        $path = $this->queue($warehouse);
        $this->getJson($path.'&page=1001', $actor)->assertUnprocessable();
        $this->getJson(self::API.'/tasks/picking?clientId='.$client->id, $actor)->assertUnprocessable();
        $run->task->update(['status' => OperationalTask::CLOSED]);
        $this->getJson($path, $actor)->assertOk()->assertJsonCount(0, 'items')->assertJsonPath('workload.tasks', 0);
        $run->task->update(['status' => OperationalTask::PENDING]);

        OperationalTaskScope::query()->where('user_id', $operator->id)->where('warehouse_id', $warehouse->id)
            ->update(['enabled' => false]);
        $this->getJson($path, $actor)->assertNotFound();
        $this->getJson($this->queue($otherWarehouse), $actor)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson(self::API.'/me', $actor)->assertOk()->assertJsonMissing(['key' => 'picking.read']);
        config(['wms.picking_laboratory' => false]);
        $this->getJson($this->queue($otherWarehouse), $actor)->assertNotFound();
        config(['wms.picking_laboratory' => true, 'mobile.picking_planning' => false]);
        $this->getJson($this->queue($otherWarehouse), $actor)->assertNotFound();
    }

    private function queue(Warehouse $warehouse): string
    {
        return self::API.'/tasks/picking?'.http_build_query(['clientId' => $warehouse->client_id, 'warehouseId' => $warehouse->id]);
    }

    private function headers(User $user): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $user->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
