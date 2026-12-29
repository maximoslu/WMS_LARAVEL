<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ExecutiveTaskQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_queue_uses_the_same_scoped_counts_in_summary_detail_and_csv(): void
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $this->travelTo(now('Europe/Madrid')->setDate(2026, 12, 4)->setTime(8, 30, 0));
        $client = Client::factory()->create(['active' => true, 'name' => 'Cliente H1']);
        $other = Client::factory()->create(['active' => true, 'name' => 'Cliente ajeno H1']);
        $warehouse = Warehouse::factory()->create(['active' => true, 'client_id' => null, 'name' => 'Nave compartida H1']);
        $otherWarehouse = Warehouse::factory()->for($client)->create(['active' => true, 'name' => 'Otra nave H1']);
        $incompatible = Warehouse::factory()->for($other)->create(['active' => true, 'name' => 'Nave ajena H1']);
        $inactive = Warehouse::factory()->for($client)->create(['active' => false, 'name' => 'Nave inactiva H1']);
        $admin = $this->staff(Role::ADMINISTRACION, $client);
        $operator = $this->staff(Role::ALMACEN, $client);
        OperationalTaskScope::query()->create([
            'user_id' => $admin->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
        $pending = $this->task($client, $warehouse, $admin, OperationalTask::PENDING, 'recepcion');
        $assigned = $this->task($client, $warehouse, $admin, OperationalTask::PENDING, 'preparacion', $operator);
        $this->task($client, $warehouse, $admin, OperationalTask::IN_PROGRESS, 'ubicacion', $operator);
        $this->task($client, $warehouse, $admin, OperationalTask::PAUSED, 'inventario', $operator);
        $this->task($client, $warehouse, $admin, OperationalTask::INCIDENT, 'expedicion', $operator);
        $closed = $this->task($client, $warehouse, $admin, OperationalTask::CLOSED, 'tarea-cerrada', $operator);
        $withoutScope = $this->task($client, $otherWarehouse, $admin, OperationalTask::PENDING, 'reposicion');
        $this->task($other, $warehouse, $admin, OperationalTask::PENDING, 'tarea-ajena');
        $this->task($client, $incompatible, $admin, OperationalTask::PENDING, 'tarea-incompatible');
        $this->task($client, $inactive, $admin, OperationalTask::PENDING, 'tarea-inactiva');

        $expected = ['pending' => 1, 'assigned' => 1, 'in_progress' => 1, 'paused' => 1, 'incident' => 1];
        $filters = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'from' => '2026-11', 'to' => '2026-11'];
        $this->actingAs($admin)->get(route('executive.index', $filters + ['detail' => 'task_queue']))
            ->assertOk()->assertSee('Cola operativa actual')->assertSee('04/12/2026 08:30')
            ->assertViewHas('queue', fn (array $queue) => $queue['counts'] === $expected && $queue['total'] === 5 && count($queue['sites']) === 1)
            ->assertViewHas('detailRows', fn (LengthAwarePaginator $page) => $page->total() === 5)
            ->assertSee('15/10/2026 10:00')->assertSee(route('operational-tasks.show', $pending))
            ->assertDontSee('Tarea #'.$closed->id)->assertDontSee('tarea ajena');
        $this->get(route('executive.index', $filters + ['detail' => 'task_queue', 'queue_state' => 'assigned']))
            ->assertOk()
            ->assertViewHas('detailRows', fn (LengthAwarePaginator $page) => $page->total() === 1
                && $page->items()[0]->reference === 'Tarea #'.$assigned->id && $page->items()[0]->type === 'Asignadas');

        $csv = $this->get(route('executive.export', $filters))->assertOk()->streamedContent();
        $rows = array_map(fn (string $row) => str_getcsv($row, ';', '"', ''), explode("\n", trim($csv)));
        $this->assertContains(['Cola de tareas al', '04/12/2026 08:30:00', 'Europe/Madrid'], $rows);
        $this->assertContains(['Total del ámbito', '', '1', '1', '1', '1', '1', '5'], $rows);
        $this->assertContains(['Cliente H1', 'Nave compartida H1', '1', '1', '1', '1', '1', '5'], $rows);
        $this->assertStringNotContainsString('Cliente ajeno H1', $csv);
        $this->assertStringNotContainsString('Otra nave H1', $csv);

        unset($filters['warehouse_id']);
        $this->get(route('executive.index', $filters + ['detail' => 'task_queue']))
            ->assertOk()->assertViewHas('queue', fn (array $queue) => $queue['counts']['pending'] === 2 && $queue['total'] === 6)
            ->assertSee('Tarea #'.$withoutScope->id)->assertDontSee(route('operational-tasks.show', $withoutScope));
        $this->get(route('executive.index', $filters + ['warehouse_id' => $inactive->id, 'detail' => 'task_queue']))
            ->assertOk()->assertSee('Sin tareas abiertas')->assertViewHas('detailRows', fn (LengthAwarePaginator $page) => $page->total() === 0);
        $this->get(route('executive.index', ['client_id' => $other->id]))->assertNotFound();
        $this->get(route('executive.export', $filters + ['warehouse_id' => $incompatible->id]))->assertNotFound();
        $this->getJson(route('executive.index', $filters + ['detail' => 'task_queue', 'queue_state' => 'inventado']))->assertUnprocessable();
        $this->actingAs($operator)->get(route('executive.index', $filters + ['detail' => 'task_queue']))->assertForbidden();
        $this->assertDatabaseCount('operational_tasks', 10);
        $this->assertDatabaseCount('operational_task_events', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_state_and_scope_are_preserved_across_all_detail_pages(): void
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $admin = $this->staff(Role::SUPERADMIN);
        $first = $this->task($client, $warehouse, $admin, OperationalTask::PENDING, 'control');
        foreach (range(1, 39) as $index) {
            $this->task($client, $warehouse, $admin, OperationalTask::PENDING, 'control');
        }
        $last = $this->task($client, $warehouse, $admin, OperationalTask::PENDING, 'control');
        $this->task($client, $warehouse, $admin, OperationalTask::INCIDENT, 'control');

        $filter = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'detail' => 'task_queue', 'queue_state' => 'pending'];
        $this->actingAs($admin)->get(route('executive.index', $filter))->assertOk()
            ->assertViewHas('detailRows', fn (LengthAwarePaginator $page) => $page->total() === 41 && $page->count() === 40
                && str_contains($page->nextPageUrl(), 'queue_state=pending') && str_ends_with($page->nextPageUrl(), '#detalle')
                && $page->items()[0]->reference === 'Tarea #'.$first->id);
        $this->get(route('executive.index', $filter + ['queue_page' => 2]))->assertOk()
            ->assertViewHas('detailRows', fn (LengthAwarePaginator $page) => $page->total() === 41 && $page->count() === 1
                && $page->items()[0]->reference === 'Tarea #'.$last->id);
    }

    private function staff(string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create(['client_id' => $client?->id, 'active' => true]);
    }

    private function task(Client $client, Warehouse $warehouse, User $admin, string $status, string $kind, ?User $operator = null): OperationalTask
    {
        return OperationalTask::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'created_by' => $admin->id, 'assignee_id' => $operator?->id,
            'source_type' => 'receipt', 'source_id' => 1, 'kind' => $kind, 'status' => $status, 'priority' => 3, 'version' => 1,
            'occurrence' => (string) Str::uuid(), 'creation_key' => (string) Str::uuid(),
            'created_at' => '2026-10-15 08:00:00', 'closed_at' => $status === OperationalTask::CLOSED ? '2026-11-16 10:00:00' : null,
        ]);
    }
}
