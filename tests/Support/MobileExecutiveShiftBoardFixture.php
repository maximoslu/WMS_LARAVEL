<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskCommands;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class MobileExecutiveShiftBoardFixture
{
    private readonly MobileReceiptTaskCreationFixture $origins;

    public function __construct(private readonly string $cohort)
    {
        $this->origins = new MobileReceiptTaskCreationFixture($cohort);
    }

    public function queueName(): string
    {
        return 'mobile-executive-shift-'.strtolower($this->cohort);
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $manifest = $this->origins->seed();
            $admin = $this->actor('administracion', Role::ADMINISTRACION);
            $executive = $this->actor('direccion', Role::SUPERADMIN);
            $operator = $this->actor('almacen', Role::ALMACEN);
            $client = Client::query()->findOrFail($manifest['clientId']);
            $warehouse = Warehouse::query()->findOrFail($manifest['warehouseId']);
            $other = Client::query()->findOrFail($manifest['otherClientId']);
            $otherWarehouse = Warehouse::query()->findOrFail($manifest['otherWarehouseId']);
            OperationalTaskScope::query()->create([
                'user_id' => $executive->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
            ]);

            $entry = $this->receipt('A1');
            $outsideEntry = $this->receipt('B1');
            $pending = $this->create($admin, $entry, $warehouse, 'turno-pendiente', 'normal');
            $blocked = $this->create($admin, $entry, $warehouse, 'turno-bloqueada', 'urgent');
            $expired = $this->create($admin, $entry, $warehouse, 'turno-vencida', 'high');
            $this->start($blocked, $operator, withIncident: true);
            $lease = $this->start($expired, $operator);
            $changed = DB::table('operational_tasks')->where('id', $expired->id)->where('version', 3)
                ->where('assignment_id', $lease)->where('assignment_expires_at', '>', now())
                ->update(['assignment_expires_at' => now()->subSecond()]);
            if ($changed !== 1) {
                throw new RuntimeException('Falta la toma sintética vencida del Panel.');
            }

            $outsideScope = OperationalTaskScope::query()->where('client_id', $other->id)->where('warehouse_id', $otherWarehouse->id)
                ->where('user_id', $admin->id)->lockForUpdate()->sole();
            $outsideScope->update(['enabled' => true]);
            try {
                $outside = $this->create($admin, $outsideEntry, $otherWarehouse, 'turno-ajena', 'urgent');
            } finally {
                $outsideScope->update(['enabled' => false]);
            }

            $baseline = $this->snapshot($client->id, $other->id);
            $this->audit($baseline);

            return [
                'clientId' => (string) $client->id, 'clientName' => $client->name, 'warehouseId' => (string) $warehouse->id, 'warehouseName' => $warehouse->name,
                'otherClientId' => (string) $other->id, 'otherClientName' => $other->name, 'otherWarehouseId' => (string) $otherWarehouse->id,
                'adminLogin' => $admin->email, 'executiveLogin' => $executive->email, 'operatorLogin' => $operator->email,
                'pendingId' => (string) $pending->id, 'blockedId' => (string) $blocked->id, 'expiredId' => (string) $expired->id,
                'otherTaskId' => (string) $outside->id, 'baseline' => $baseline, 'queue' => $this->queueName(),
            ];
        }, 3);
    }

    public function audit(array $expected): array
    {
        $client = $this->receipt('A1')->client_id;
        $other = $this->receipt('B1')->client_id;
        $snapshot = $this->snapshot($client, $other);
        $tasks = OperationalTask::query()->where('client_id', $client)->orderBy('priority')->get();
        $checks = [
            'base.campos' => count($snapshot) === count($expected),
            'tareas.vigentes' => $tasks->pluck('status')->all() === [OperationalTask::INCIDENT, OperationalTask::IN_PROGRESS, OperationalTask::PENDING],
            'tomas.canonicas' => $tasks->count() === 3 && $tasks[0]->hasActiveAssignment()
                && $tasks[1]->assignment_id !== null && ! $tasks[1]->hasActiveAssignment() && $tasks[2]->assignment_id === null,
            'tareas.ajenas' => OperationalTask::query()->where('client_id', $other)->count() === 1,
        ];
        foreach (['inventario.partidas', 'inventario.movimientos', 'inventario.reservas', 'movil.recibos_adicionales', 'cola'] as $label) {
            $checks[$label.'.vacio'] = $snapshot[$label] === hash('sha256', '[]');
        }
        foreach ($snapshot as $label => $hash) {
            $checks[$label] = is_string($expected[$label] ?? null) && hash_equals($expected[$label], $hash);
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileReceiptTaskCreationAuditException($failed);
        }

        return ['shiftBoardVisibleTasks' => 3, 'shiftBoardExceptions' => 2, 'shiftBoardChanges' => 0, 'shiftBoardMovements' => 0, 'shiftBoardJobs' => 0];
    }

    public function close(): array
    {
        return $this->origins->close();
    }

    private function create(User $admin, GoodsReceipt $receipt, Warehouse $warehouse, string $occurrence, string $priority): OperationalTask
    {
        $created = app(TaskCommands::class)->create($admin, [
            'operation_key' => (string) Str::uuid(), 'source_type' => 'receipt', 'source_id' => $receipt->id,
            'client_id' => $receipt->client_id, 'warehouse_id' => $warehouse->id, 'kind' => 'recepcion', 'occurrence' => $occurrence,
            'priority' => $priority, 'steps' => [['kind' => 'check', 'required' => true, 'instruction' => 'Coteja la documentación de la entrada.']],
        ]);

        return OperationalTask::query()->findOrFail($created['task_id']);
    }

    private function start(OperationalTask $task, User $operator, bool $withIncident = false): string
    {
        $commands = app(TaskCommands::class);
        $lease = (string) Str::uuid();
        $family = hash('sha256', (string) Str::uuid());
        $commands->acquire($operator, $task->id, ['version' => 1, 'operation_key' => $lease], $family);
        $commands->execute($operator, $task->id, [
            'action' => 'start', 'version' => 2, 'operation_key' => (string) Str::uuid(), 'assignment_id' => $lease,
        ], $family);
        if ($withIncident) {
            $commands->execute($operator, $task->id, [
                'action' => 'incident', 'version' => 3, 'operation_key' => (string) Str::uuid(), 'assignment_id' => $lease,
                'reason' => 'Motivo sintético privado del Panel de turno.',
            ], $family);
        }

        return $lease;
    }

    private function snapshot(int $client, int $outside): array
    {
        $clients = [$client, $outside];
        $tasks = DB::table('operational_tasks')->whereIn('client_id', $clients);
        $state = [
            'tareas' => (clone $tasks)->orderBy('id')->get(),
            'pasos' => DB::table('operational_task_steps')->whereIn('operational_task_id', (clone $tasks)->select('id'))->orderBy('id')->get(),
            'eventos' => DB::table('operational_task_events')->whereIn('operational_task_id', (clone $tasks)->select('id'))->orderBy('id')->get(),
            'auditoria' => AuditLog::query()->whereIn('client_id', $clients)->where('module', 'operational_tasks')->orderBy('id')->get(),
            'cola' => DB::table('jobs')->where('queue', $this->queueName())->orderBy('id')->get(),
        ];

        return $this->origins->originSnapshot() + array_map(static fn ($value): string => hash('sha256', $value->toJson(JSON_THROW_ON_ERROR)), $state);
    }

    private function receipt(string $suffix): GoodsReceipt
    {
        return GoodsReceipt::query()->where('receipt_number', 'MOB-'.$this->cohort.'-DOC-'.$suffix)->sole();
    }

    private function actor(string $name, string $role): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)
            ->whereHas('role', fn ($query) => $query->where('slug', $role))->sole();
    }
}
