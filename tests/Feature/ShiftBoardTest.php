<?php

namespace Tests\Feature;

use App\Http\Controllers\ShiftBoardController;
use App\Models\Client;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Carbon\CarbonInterface;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ShiftBoardTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/panel-turno-prueba';

    private Client $client;

    private Warehouse $warehouse;

    private User $admin;

    private int $sourceId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('auth')->get(self::PATH, ShiftBoardController::class);
        $this->travelTo(now()->setDate(2026, 12, 15)->setTime(12, 0));
        $this->seed(RoleSeeder::class);
        $this->client = Client::factory()->create(['name' => 'Cliente habilitado', 'code' => 'TABLERO-A']);
        $this->warehouse = Warehouse::factory()->for($this->client)->create(['code' => 'TABLERO-A', 'name' => 'Nave habilitada']);
        $this->admin = $this->actor(Role::ADMINISTRACION);
        $this->scope($this->admin, $this->client, $this->warehouse);
    }

    public function test_the_board_requires_active_administration_and_has_no_registered_productive_route(): void
    {
        $boardRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => $route->getControllerClass() === ShiftBoardController::class)
            ->map(fn ($route) => '/'.$route->uri())
            ->values()
            ->all();
        $this->assertSame([self::PATH], $boardRoutes);
        $this->getJson(self::PATH)->assertUnauthorized();

        $operator = $this->actor(Role::ALMACEN);
        $this->scope($operator, $this->client, $this->warehouse);
        $this->task(['assignee_id' => $operator->id]);
        $this->actingAs($operator)->get(self::PATH)->assertForbidden();
        $this->actingAs($this->actor(Role::CLIENTE, ['client_id' => $this->client->id]))->get(self::PATH)->assertForbidden();

        $inactive = $this->actor(Role::ADMINISTRACION, ['active' => false]);
        $this->scope($inactive, $this->client, $this->warehouse);
        $this->actingAs($inactive)->get(self::PATH)->assertForbidden();

        $this->actingAs($this->actor(Role::ADMINISTRACION));
        $this->assertEmptyBoard($this->board());
    }

    public function test_the_board_isolates_enabled_client_warehouse_pairs_in_rows_totals_filters_and_options(): void
    {
        $other = Client::factory()->create(['name' => 'Segundo cliente habilitado', 'code' => 'TABLERO-B']);
        $shared = Warehouse::factory()->create(['client_id' => null, 'code' => 'TABLERO-SHARED']);
        $disabled = Warehouse::factory()->create(['client_id' => null, 'name' => 'Nave fuera de ámbito', 'code' => 'TABLERO-DISABLED']);
        $inactiveWarehouse = Warehouse::factory()->inactive()->create(['client_id' => null, 'code' => 'TABLERO-INACTIVE']);
        $inactiveClient = Client::factory()->inactive()->create(['code' => 'TABLERO-C']);
        $visibleOwner = $this->actor(Role::ALMACEN, ['name' => 'Responsable visible']);
        $hiddenOwner = $this->actor(Role::ALMACEN, ['name' => 'Responsable fuera de ámbito']);

        $this->scope($this->admin, $other, $shared);
        $this->scope($this->admin, $this->client, $disabled, enabled: false);
        $this->scope($this->admin, $this->client, $inactiveWarehouse);
        $this->scope($this->admin, $inactiveClient, $shared);
        $this->scope($this->admin, $other, $this->warehouse);
        $visible = $this->task(['assignee_id' => $visibleOwner->id]);
        $visibleShared = $this->task(['client_id' => $other->id, 'warehouse_id' => $shared->id]);
        $hidden = ['assignee_id' => $hiddenOwner->id, 'status' => OperationalTask::INCIDENT, 'kind' => 'tarea-fuera-de-ambito'];
        $this->task(['warehouse_id' => $shared->id] + $hidden);
        $this->task(['warehouse_id' => $disabled->id] + $hidden);
        $this->task(['warehouse_id' => $inactiveWarehouse->id] + $hidden);
        $this->task(['client_id' => $inactiveClient->id, 'warehouse_id' => $shared->id] + $hidden);
        $this->task(['client_id' => $other->id] + $hidden);

        $this->actingAs($this->admin);
        $board = $this->board()->assertDontSee($hiddenOwner->name)->assertDontSee('tarea-fuera-de-ambito');
        $this->assertSame(2, $board->viewData('tasks')->total());
        $this->assertSame([$visible->id, $visibleShared->id], array_column($board->viewData('tasks')->items(), 'id'));
        $this->assertEquals(['pending' => 1, 'assigned' => 1, 'active' => 0, 'paused' => 0, 'blocked' => 0, 'closed' => 0], $board->viewData('counts'));
        $this->assertSame(1, $board->viewData('workload')->total());
        $options = $board->viewData('options');
        $this->assertEqualsCanonicalizing([$this->client->id, $other->id], array_keys($options['client_id']));
        $this->assertEqualsCanonicalizing([$this->warehouse->id, $shared->id], array_keys($options['warehouse_id']));
        $this->assertSame([$visibleOwner->id => $visibleOwner->name], $options['assignee_id']);

        foreach ([
            ['client_id' => $this->client->id, 'warehouse_id' => $shared->id],
            ['client_id' => $other->id, 'warehouse_id' => $this->warehouse->id],
            ['warehouse_id' => $disabled->id],
            ['warehouse_id' => $inactiveWarehouse->id],
            ['client_id' => $inactiveClient->id],
            ['assignee_id' => $hiddenOwner->id],
        ] as $filters) {
            $filtered = $this->board($filters)->assertDontSee($hiddenOwner->name);
            $this->assertEmptyBoard($filtered);
            $this->assertSame($options, $filtered->viewData('options'));
        }

        $fixedAdmin = $this->actor(Role::ADMINISTRACION, ['client_id' => $this->client->id]);
        $this->scope($fixedAdmin, $this->client, $this->warehouse);
        $this->scope($fixedAdmin, $other, $shared);
        $this->actingAs($fixedAdmin);
        $this->assertSame([$visible->id], array_column($this->board()->viewData('tasks')->items(), 'id'));

        $this->actingAs($this->actor(Role::SUPERADMIN));
        $this->assertSame(4, $this->board()->viewData('tasks')->total());
    }

    public function test_the_board_counts_disjoint_states_leases_and_open_workload_and_reads_without_writing(): void
    {
        $lola = $this->actor(Role::ALMACEN, ['name' => 'Lola Turno']);
        $mateo = $this->actor(Role::ALMACEN, ['name' => 'Mateo Turno']);
        $closedOwner = $this->actor(Role::ALMACEN, ['name' => 'Responsable de cerradas']);
        $pending = $this->task(['priority' => 4]);
        $assigned = $this->task(['assignee_id' => $lola->id, 'priority' => 2]);
        $active = $this->task([
            'assignee_id' => $lola->id, 'status' => OperationalTask::IN_PROGRESS, 'priority' => 1,
            'started_at' => now()->subMinutes(37)->subSeconds(15), ...$this->lease(1),
        ]);
        $paused = $this->task([
            'assignee_id' => $mateo->id, 'status' => OperationalTask::PAUSED, ...$this->lease(-1),
        ]);
        $blocked = $this->task([
            'assignee_id' => $lola->id, 'status' => OperationalTask::INCIDENT, ...$this->lease(0),
        ]);
        $closed = $this->task([
            'assignee_id' => $closedOwner->id, 'status' => OperationalTask::CLOSED,
            'started_at' => now()->subMinutes(90), 'closed_at' => now()->subMinutes(71), ...$this->lease(300),
        ]);
        $this->event($blocked, 'incident', 'Motivo anterior');
        $this->event($blocked, 'incident', 'Motivo vigente');
        $this->event($blocked, 'reconcile_step', 'Evidencia de comprobación');
        $this->event($closed, 'incident', 'Motivo ya resuelto');

        $this->actingAs($this->admin);
        DB::enableQueryLog();
        try {
            $board = $this->board();
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        foreach ($queries as $query) {
            $this->assertMatchesRegularExpression('/^\s*select\b/i', $query['query']);
        }
        $this->assertTrue($board->headers->hasCacheControlDirective('private'));
        $this->assertTrue($board->headers->hasCacheControlDirective('no-store'));
        $this->assertInstanceOf(CarbonInterface::class, $board->viewData('generatedAt'));
        $this->assertTrue($board->viewData('generatedAt')->equalTo(now()));

        $this->assertEquals(array_fill_keys(['pending', 'assigned', 'active', 'paused', 'blocked', 'closed'], 1), $board->viewData('counts'));
        $this->assertEquals(['current' => 1, 'expired' => 2, 'none' => 3], $board->viewData('assignmentCounts'));
        $this->assertSame(6, $board->viewData('tasks')->total());
        $this->assertSame([$active->id, $assigned->id, $paused->id, $blocked->id, $closed->id, $pending->id], array_column($board->viewData('tasks')->items(), 'id'));
        $rows = collect($board->viewData('tasks')->items())->keyBy('id');
        $this->assertSame('preparacion', $rows[$active->id]['kind']);
        $this->assertSame('urgent', $rows[$active->id]['priority']);
        $this->assertSame('active', $rows[$active->id]['state']);
        $this->assertSame('current', $rows[$active->id]['assignment']);
        $this->assertInstanceOf(CarbonInterface::class, $rows[$active->id]['expires_at']);
        $this->assertTrue($rows[$active->id]['expires_at']->equalTo(now()->addSecond()));
        $this->assertSame(37, $rows[$active->id]['elapsed_minutes']);
        $this->assertSame('expired', $rows[$blocked->id]['assignment']);
        $this->assertSame('Motivo vigente', $rows[$blocked->id]['incident']);
        $this->assertNull($rows[$pending->id]['elapsed_minutes']);
        $this->assertNull($rows[$pending->id]['expires_at']);
        $this->assertSame(19, $rows[$closed->id]['elapsed_minutes']);
        $this->assertSame('none', $rows[$closed->id]['assignment']);
        $this->assertNull($rows[$closed->id]['incident']);
        $this->assertArrayNotHasKey('assignment_id', $rows[$active->id]);
        $this->assertArrayNotHasKey('assignment_session_hash', $rows[$active->id]);
        $board->assertDontSee($active->assignment_id)->assertDontSee($active->assignment_session_hash);

        $workload = collect($board->viewData('workload')->items())->keyBy('name');
        $this->assertSame(2, $board->viewData('workload')->total());
        $columns = array_flip(['total', 'active', 'blocked', 'current', 'expired']);
        $this->assertEquals(['total' => 3, 'active' => 1, 'blocked' => 1, 'current' => 1, 'expired' => 1], array_intersect_key($workload[$lola->name], $columns));
        $this->assertEquals(['total' => 1, 'active' => 0, 'blocked' => 0, 'current' => 0, 'expired' => 1], array_intersect_key($workload[$mateo->name], $columns));

        $filters = [
            'client_id' => $this->client->id, 'warehouse_id' => $this->warehouse->id, 'assignee_id' => $lola->id,
            'state' => 'blocked', 'priority' => 'normal', 'assignment' => 'expired',
        ];
        $filtered = $this->board($filters);
        $this->assertEquals($filters, array_intersect_key($filtered->viewData('filters'), $filters));
        $this->assertSame([$blocked->id], array_column($filtered->viewData('tasks')->items(), 'id'));
        $this->assertSame(1, $filtered->viewData('tasks')->total());
        $this->assertEquals(['pending' => 0, 'assigned' => 0, 'active' => 0, 'paused' => 0, 'blocked' => 1, 'closed' => 0], $filtered->viewData('counts'));
        $this->assertEquals(['current' => 0, 'expired' => 1, 'none' => 0], $filtered->viewData('assignmentCounts'));
        $this->assertSame(1, $filtered->viewData('workload')->total());
        $this->assertEquals(['total' => 1, 'active' => 0, 'blocked' => 1, 'current' => 0, 'expired' => 1], array_intersect_key($filtered->viewData('workload')->items()[0], $columns));

        foreach ([
            ['state' => 'pending', 'assignee_id' => $lola->id],
            ['state' => 'active', 'priority' => 'normal'],
            ['state' => 'blocked', 'assignment' => 'current'],
        ] as $contradictoryFilters) {
            $this->assertEmptyBoard($this->board($contradictoryFilters));
        }
    }

    public function test_the_board_rejects_malformed_filters(): void
    {
        $this->actingAs($this->admin);
        $this->getJson(self::PATH.'?'.http_build_query([
            'client_id' => 'x', 'warehouse_id' => 0, 'assignee_id' => ['x'],
            'state' => 'in_progress', 'priority' => 'critical', 'assignment' => 'busy',
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['client_id', 'warehouse_id', 'assignee_id', 'state', 'priority', 'assignment']);
    }

    public function test_the_board_paginates_a_large_queue_stably_with_a_bounded_query_count(): void
    {
        $this->actingAs($this->admin);
        $owner = $this->actor(Role::ALMACEN);
        $this->task(['assignee_id' => $owner->id]);
        $smallQueryCount = $this->boardQueryCount();
        $tasks = [];
        for ($i = 1; $i <= 1040; $i++) {
            $date = now()->subMinutes($i % 7)->format('Y-m-d H:i:s');
            $tasks[] = [
                'id' => 10000 + $i, 'source_id' => 10000 + $i, 'assignee_id' => $owner->id,
                'priority' => ($i % 4) + 1, 'created_at' => $date, 'updated_at' => $date,
            ] + $this->taskAttributes();
        }
        foreach (array_chunk($tasks, 40) as $chunk) {
            DB::table('operational_tasks')->insert($chunk);
        }
        $this->assertLessThanOrEqual($smallQueryCount + 2, $this->boardQueryCount());

        $tasks[] = OperationalTask::query()->where('source_id', 1)->sole()->getAttributes();
        $expected = collect($tasks)->sortBy(['priority', 'created_at', 'id'])->pluck('id')->values()->all();
        $first = $this->board(['state' => 'assigned']);
        $page = $first->viewData('tasks');
        $this->assertSame(1041, $page->total());
        $this->assertSame(1041, $first->viewData('counts')['assigned']);
        $this->assertSame(1041, $first->viewData('assignmentCounts')['none']);
        $this->assertSame(1041, $first->viewData('workload')->items()[0]['total']);
        $this->assertGreaterThan(2, $page->lastPage());
        $this->assertStringContainsString('state=assigned', $page->nextPageUrl());
        foreach ([1, 2, $page->lastPage(), 1] as $number) {
            $result = $this->board(['state' => 'assigned', $page->getPageName() => $number])->viewData('tasks');
            $this->assertSame(1041, $result->total());
            $this->assertSame(array_slice($expected, ($number - 1) * $page->perPage(), $page->perPage()), array_column($result->items(), 'id'));
        }
    }

    public function test_task_and_workload_pages_keep_their_own_position_and_the_selected_filters(): void
    {
        $roleId = Role::query()->where('slug', Role::ALMACEN)->valueOrFail('id');
        $operators = User::factory()->count(61)->sequence(fn ($sequence) => [
            'name' => sprintf('Operario turno %02d', $sequence->index),
        ])->create(['role_id' => $roleId]);
        foreach ($operators as $operator) {
            $this->task(['assignee_id' => $operator->id]);
        }

        $this->actingAs($this->admin);
        $filters = ['client_id' => $this->client->id, 'state' => 'assigned'];
        $first = $this->board($filters);
        $tasks = $first->viewData('tasks');
        $workload = $first->viewData('workload');
        $this->assertSame(61, $workload->total());
        $this->assertNotSame($tasks->getPageName(), $workload->getPageName());

        $movedWorkload = $this->board($filters + [$workload->getPageName() => 2]);
        $this->assertSame($tasks->items(), $movedWorkload->viewData('tasks')->items());
        $secondWorkload = $movedWorkload->viewData('workload');
        $this->assertSame(61, $secondWorkload->total());
        $this->assertSame(2, $secondWorkload->currentPage());
        $this->assertNotEmpty($secondWorkload->items());
        $this->assertSame([], array_intersect(
            array_column($workload->items(), 'name'),
            array_column($secondWorkload->items(), 'name'),
        ));

        $both = $this->board($filters + [$tasks->getPageName() => 2, $workload->getPageName() => 2]);
        $this->assertSame(2, $both->viewData('tasks')->currentPage());
        $this->assertSame($secondWorkload->items(), $both->viewData('workload')->items());
        parse_str(parse_url($both->viewData('workload')->previousPageUrl(), PHP_URL_QUERY), $urlFilters);
        $this->assertSame((string) $this->client->id, $urlFilters['client_id']);
        $this->assertSame('assigned', $urlFilters['state']);
        $this->assertSame('2', $urlFilters[$tasks->getPageName()]);
    }

    private function actor(string $role, array $attributes = []): User
    {
        return User::factory()->create($attributes + ['role_id' => Role::query()->where('slug', $role)->valueOrFail('id')]);
    }

    private function scope(User $user, Client $client, Warehouse $warehouse, bool $enabled = true): void
    {
        OperationalTaskScope::query()->create([
            'user_id' => $user->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => $enabled,
        ]);
    }

    private function task(array $attributes = []): OperationalTask
    {
        return OperationalTask::query()->create($attributes + $this->taskAttributes());
    }

    private function taskAttributes(): array
    {
        return [
            'client_id' => $this->client->id, 'warehouse_id' => $this->warehouse->id, 'created_by' => $this->admin->id,
            'kind' => 'preparacion', 'source_type' => 'dispatch', 'source_id' => ++$this->sourceId,
            'occurrence' => 'turno-sintetico', 'creation_key' => (string) Str::uuid(),
            'priority' => OperationalTask::PRIORITIES['normal'], 'status' => OperationalTask::PENDING, 'version' => 1,
        ];
    }

    private function lease(int $seconds): array
    {
        return [
            'assignment_id' => (string) Str::uuid(), 'assignment_session_hash' => hash('sha256', 'sesion-sintetica'),
            'assignment_expires_at' => now()->addSeconds($seconds),
        ];
    }

    private function event(OperationalTask $task, string $action, string $reason): void
    {
        $key = (string) Str::uuid();
        $task->events()->create([
            'actor_id' => $this->admin->id, 'operation_key' => $key, 'correlation_id' => $key,
            'fingerprint' => hash('sha256', $key), 'action' => $action, 'new_status' => $task->status,
            'reason' => $reason, 'result' => [], 'created_at' => now(),
        ]);
    }

    private function board(array $query = []): TestResponse
    {
        $url = $query === [] ? self::PATH : self::PATH.'?'.http_build_query($query);

        return $this->get($url)->assertOk()->assertViewIs('shift-board.index');
    }

    private function assertEmptyBoard(TestResponse $board): void
    {
        $this->assertSame(0, $board->viewData('tasks')->total());
        $this->assertSame(0, $board->viewData('workload')->total());
        $this->assertSame(0, array_sum($board->viewData('counts')));
        $this->assertSame(0, array_sum($board->viewData('assignmentCounts')));
    }

    private function boardQueryCount(): int
    {
        DB::enableQueryLog();
        try {
            $this->board();

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }
}
