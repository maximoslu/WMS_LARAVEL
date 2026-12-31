<?php

namespace App\Services\Stock;

use App\Models\OperationalTask;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Services\OperationalTasks\TaskAccess;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PutawayPilot
{
    public function __construct(private readonly TaskAccess $access, private readonly AuditLogService $audit) {}

    public function enabled(): bool
    {
        return app()->environment('local', 'testing') && config('wms.putaway_laboratory');
    }

    public function canReadQueue(int $client, int $warehouse): bool
    {
        return $this->enabled()
            && $this->openWarehouses()->whereKey($warehouse)->where('client_id', $client)->exists();
    }

    public function openWarehouses(): EloquentBuilder
    {
        return Warehouse::query()->where('warehouses.active', true)->whereNotNull('warehouses.client_id')
            ->whereNotExists(fn (Builder $closed) => $closed->selectRaw('1')->from('putaway_pilot_closures')
                ->whereColumn('putaway_pilot_closures.client_id', 'warehouses.client_id')
                ->whereColumn('putaway_pilot_closures.warehouse_id', 'warehouses.id'));
    }

    public function assertOpen(int $client, int $warehouse): void
    {
        // The caller's transaction keeps the warehouse stable through commit.
        Warehouse::query()->whereKey($warehouse)->sharedLock()->firstOrFail(['id']);
        abort_if($this->row($client, $warehouse)->sharedLock()->first() !== null, 409, 'El piloto está cerrado para este cliente y nave.');
    }

    public function overview(User $user, int $client, int $warehouse): array
    {
        [, $site] = $this->scope($user, $client, $warehouse);
        $tasks = $this->tasks($client, $warehouse);

        return [
            'warehouse' => $site,
            'closure' => $this->row($client, $warehouse)->first(),
            'total' => (clone $tasks)->count(),
            'open' => (clone $tasks)->where('status', '<>', OperationalTask::CLOSED)->count(),
            'held' => $this->holds($client, $warehouse)->count(),
            'unresolved' => $this->unresolved($client, $warehouse)->count(),
        ];
    }

    public function close(User $user, int $client, int $warehouse, string $key, string $reason): void
    {
        DB::transaction(function () use ($user, $client, $warehouse, $key, $reason): void {
            [$actor, $site] = $this->scope($user, $client, $warehouse, lock: true);
            $previous = $this->row($client, $warehouse)->lockForUpdate()->first();
            if ($previous !== null) {
                abort_unless($previous->operation_key === $key && (int) $previous->closed_by === $actor->id && $previous->reason === $reason,
                    409, 'El piloto ya se cerró con otra decisión.');

                return;
            }

            $tasks = $this->tasks($client, $warehouse);
            abort_unless((clone $tasks)->sharedLock()->first(['id']) !== null, 409, 'No hay tareas de ubicación para cerrar.');
            abort_if((clone $tasks)->where('status', '<>', OperationalTask::CLOSED)->sharedLock()->first(['id']) !== null
                || $this->holds($client, $warehouse)->sharedLock()->first(['stock_putaways.operational_task_id']) !== null
                || $this->unresolved($client, $warehouse)->sharedLock()->first(['pilot_guided_moves.id']) !== null,
                409, 'Cierra las tareas y concilia todas las instrucciones físicas antes de cerrar el piloto.');

            $closure = [
                'client_id' => $client, 'warehouse_id' => $warehouse, 'closed_by' => $actor->id,
                'operation_key' => $key, 'reason' => $reason, 'closed_at' => now(),
            ];
            DB::table('putaway_pilot_closures')->insert($closure);
            $this->audit->record('putaway_pilot_closed', 'stock', 'Cierre funcional del piloto de ubicación.',
                auditable: $site, user: $actor, clientId: $client, newValues: $closure, correlationId: $key);
        }, 3);
    }

    public function assertClosedAndClear(int $client, int $warehouse): object
    {
        $closure = $this->row($client, $warehouse)->sharedLock()->first();
        abort_unless($closure !== null, 409, 'El ámbito requiere un cierre funcional confirmado.');
        $tasks = $this->tasks($client, $warehouse);
        $pending = DB::table('stock_putaways')->whereNotNull('pending_replenishment_unit_id')
            ->whereIn('operational_task_id', (clone $tasks)->select('id'));
        abort_if($tasks->where(fn (Builder $query) => $query->where('status', '<>', OperationalTask::CLOSED)
            ->orWhere('assignment_expires_at', '>', now()))->sharedLock()->first(['id']) !== null
            || $this->holds($client, $warehouse)->sharedLock()->first(['operational_task_id']) !== null
            || $pending->sharedLock()->first(['operational_task_id']) !== null
            || $this->unresolved($client, $warehouse)->sharedLock()->first(['pilot_guided_moves.id']) !== null,
            409, 'Quedan tareas, asignaciones o compromisos físicos de ubicación o reposición.');

        return $closure;
    }

    private function scope(User $user, int $client, int $warehouse, bool $lock = false): array
    {
        abort_unless($this->enabled(), 404);
        $actor = $this->access->actor($user);
        abort_unless($actor->canAccessRole(Role::ADMINISTRACION) && $this->access->allows($actor, $client, $warehouse, $lock), 404);
        $site = Warehouse::query()->where('client_id', $client)->where('active', true)
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($warehouse);

        return [$actor, $site];
    }

    private function row(int $client, int $warehouse): Builder
    {
        return DB::table('putaway_pilot_closures')->where('client_id', $client)->where('warehouse_id', $warehouse);
    }

    private function tasks(int $client, int $warehouse): Builder
    {
        return DB::table('operational_tasks')->where('client_id', $client)->where('warehouse_id', $warehouse)
            ->where('source_type', StockPutaway::SOURCE);
    }

    private function holds(int $client, int $warehouse): Builder
    {
        return DB::table('stock_putaways')->whereNotNull('held_location_id')
            ->whereIn('operational_task_id', $this->tasks($client, $warehouse)->select('id'));
    }

    private function unresolved(int $client, int $warehouse): Builder
    {
        return DB::table('pilot_guided_moves')->join('operational_task_steps', 'operational_task_steps.id', '=', 'pilot_guided_moves.operational_task_step_id')
            ->join('operational_tasks', 'operational_tasks.id', '=', 'operational_task_steps.operational_task_id')
            ->where('operational_tasks.client_id', $client)->where('operational_tasks.warehouse_id', $warehouse)
            ->where(fn (Builder $query) => $query->whereNull('inventory_movement_id')->orWhereNotNull('writer_connection'));
    }
}
