<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\InventoryMovement;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\GuidedPicking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\Support\GuidedPickingFixture;
use Tests\TestCase;

final class MobilePickingDetailTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1/tasks/picking';

    protected function setUp(): void
    {
        parent::setUp();

        config(['mobile.picking_planning' => true, 'mobile.picking_detail' => true, 'wms.picking_laboratory' => true]);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
    }

    public function test_detail_pages_the_canonical_steps_and_reads_the_progress_recorded_by_pda(): void
    {
        ['run' => $run, 'operator' => $operator, 'order' => $order, 'warehouse' => $warehouse, 'client' => $client] = $this->fixture();
        $task = $run->task;
        $first = $run->lines()->with('step')->orderBy('id')->firstOrFail();
        $planned = $run->lines()->sum('planned_units');
        $count = $run->lines()->count();
        $path = self::API.'/'.$run->id;
        $headers = $this->headers($operator);
        $before = $run->lines()->orderBy('id')->get()->toArray();
        $holds = StockReservation::query()->orderBy('id')->get()->toArray();
        $movements = InventoryMovement::query()->count();

        $capabilities = $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->json('capabilities');
        $scope = [
            'clientId' => (string) $client->id, 'clientName' => $client->name,
            'warehouseId' => (string) $warehouse->id, 'warehouseName' => $warehouse->name,
        ];
        $this->assertSame([$scope], collect($capabilities)->firstWhere('key', 'picking.detail')['scopes']);
        $this->getJson($path.'?limit=1', $headers)->assertOk()
            ->assertJsonPath('id', (string) $run->id)->assertJsonPath('taskId', (string) $task->id)
            ->assertJsonPath('orderReference', $order->referenceCode())
            ->assertJsonPath('nextStepId', (string) $first->step->id)->assertJsonPath('nextPage', 2)
            ->assertJsonPath('progress', [
                'totalSteps' => $count, 'confirmedSteps' => 0, 'plannedUnits' => (int) $planned, 'pickedUnits' => 0,
            ])
            ->assertJsonPath('steps.0.sku', $first->plan['sku'])
            ->assertJsonPath('steps.0.location.code', $first->plan['location'])
            ->assertJsonPath('steps.0.lot', $first->plan['lot'])
            ->assertJsonPath('steps.0.reservation.status', 'active')
            ->assertJsonPath('steps.0.reservation.id', (string) $first->stock_reservation_id)
            ->assertJsonMissingPath('steps.0.observation')->assertJsonMissingPath('steps.0.serials');
        $this->getJson($path.'?limit=1&page=2', $headers)->assertOk()->assertJsonPath('steps.0.position', 2);
        $this->getJson($path.'?limit=51', $headers)->assertUnprocessable();
        $this->assertSame($before, $run->lines()->orderBy('id')->get()->toArray());
        $this->assertSame($holds, StockReservation::query()->orderBy('id')->get()->toArray());

        $commands = app(TaskCommands::class);
        $assignment = (string) Str::uuid();
        $family = 'pda-fixture';
        $commands->acquire($operator, $task->id, ['version' => $task->version, 'operation_key' => $assignment], $family);
        foreach (['start', 'start_step', 'confirm_step'] as $action) {
            $command = [
                'action' => $action, 'operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version,
                'assignment_id' => $assignment, 'step_id' => $first->step->id,
                'observations' => $action === 'confirm_step' ? [
                    'quantity_units' => $first->planned_units, 'location' => $first->plan['location'],
                    'article' => $first->plan['sku'], 'lot' => $first->plan['lot'], 'logistic_unit' => $first->plan['logistic_unit'],
                    'serials' => $first->plan['serials'],
                ] : [],
            ];
            $receipt = $commands->execute($operator, $task->id, $command, $family, $action === 'confirm_step' ? fn () => [] : null);
        }
        $this->assertSame($receipt, $commands->execute($operator, $task->id, $command, $family, fn () => []));
        $this->assertSame(1, $task->events()->where('action', 'confirm_step')->count());
        $this->assertSame($command['operation_key'], $receipt['confirmation']['operation_key']);

        $this->getJson($path.'?limit=1', $headers)->assertOk()->assertJsonPath('steps.0.status', 'confirmed')
            ->assertJsonPath('progress.confirmedSteps', 1)->assertJsonPath('progress.pickedUnits', $first->planned_units)
            ->assertJsonPath('nextStepId', (string) $task->fresh()->steps()->where('position', 2)->sole()->id);
        $this->assertDatabaseCount('inventory_movements', $movements);
    }

    public function test_detail_revalidates_current_assignment_pair_gate_and_reservation(): void
    {
        ['run' => $run, 'operator' => $operator, 'admin' => $admin, 'client' => $client, 'warehouse' => $warehouse,
            'scope' => $scope] = $this->fixture();
        $another = User::factory()->for($operator->role)->create();
        OperationalTaskScope::query()->create($scope + ['user_id' => $another->id, 'enabled' => true]);
        $operatorHeaders = $this->headers($operator);
        $anotherHeaders = $this->headers($another);
        $path = self::API.'/'.$run->id;
        $this->getJson($path, $this->headers($admin))->assertOk();
        $this->getJson($path, $anotherHeaders)->assertNotFound();
        $this->getJson($path, ['X-Mobile-Revision' => '1'])->assertUnauthorized();
        $first = $run->lines()->orderBy('id')->firstOrFail();
        $first->update(['plan' => array_replace($first->plan, ['serials' => ['SERIE-SINTETICA-RESERVADA']])]);
        StockReservation::query()->whereKey($first->stock_reservation_id)->update(['remaining_units' => 0]);
        $this->getJson($path, $operatorHeaders)->assertOk()->assertJsonPath('steps.0.reservation.status', 'unavailable')
            ->assertJsonPath('steps.0.reservation.id', null)->assertJsonPath('steps.0.requiresSerials', true)
            ->assertDontSee('SERIE-SINTETICA-RESERVADA');

        $run->task->update(['assignee_id' => $another->id]);
        $this->getJson($path, $operatorHeaders)->assertNotFound();
        $this->getJson($path, $anotherHeaders)->assertOk();
        $extra = Warehouse::factory()->for($client)->create(['active' => true]);
        OperationalTaskScope::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $extra->id, 'user_id' => $another->id, 'enabled' => true,
        ]);
        OperationalTaskScope::query()->where('user_id', $another->id)->where('warehouse_id', $warehouse->id)->update(['enabled' => false]);
        $this->getJson($path, $anotherHeaders)->assertNotFound();
        $run->task->update(['status' => OperationalTask::CLOSED]);
        $this->getJson($path, $this->headers($admin))->assertNotFound();
        $run->task->update(['status' => OperationalTask::PENDING, 'assignee_id' => $operator->id]);
        config(['mobile.picking_detail' => false]);
        $this->getJson($path, $operatorHeaders)->assertNotFound();
        $this->getJson('/api/mobile/v1/me', $operatorHeaders)->assertOk()->assertJsonMissing(['key' => 'picking.detail'])
            ->assertJsonFragment(['key' => 'picking.read']);
    }

    private function fixture(): array
    {
        $base = GuidedPickingFixture::make();
        $base['run'] = app(GuidedPicking::class)->create(
            $base['admin'], $base['order']->id, $base['warehouse']->id, $base['operator']->id, (string) Str::uuid(),
        );

        return $base;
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
