<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\LogisticUnit;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\PutawayPilot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class MobilePutawayWindowFixture
{
    private readonly string $domain;

    public function __construct(private readonly string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética inválida.');
        }
        $this->domain = 'putaway-confirm-'.strtolower($cohort).'.mobile-lab.test';
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            if (User::query()->where('email', 'admin@'.$this->domain)->exists()) {
                throw new RuntimeException('Usa una cohorte nueva para conservar el ensayo anterior.');
            }
            [$admin, $temporary, $origin, $first, $second, $a, $b] = PutawayFixture::make($this->domain);
            foreach ([$admin, $temporary] as $actor) {
                $actor->update(['password' => Str::password(48)]);
            }
            PutawayFixture::capacity($second, 2);
            PutawayFixture::protect($second);
            foreach (['almacen', 'almacen2'] as $name) {
                OperationalTaskScope::query()->create([
                    'user_id' => $this->actor($name)->id, 'client_id' => $origin->warehouse->client_id,
                    'warehouse_id' => $origin->warehouse_id, 'enabled' => true,
                ]);
            }

            return [
                'putawayHttp' => $this->manifest($a, $first),
                'putawayConsumer' => $this->manifest($b, $second),
            ];
        }, 3);
    }

    public function audit(bool $browser): array
    {
        [, $scope, $tasks] = $this->records();
        $destinations = Location::query()->where('warehouse_id', $scope->warehouse_id)->whereIn('code', ['7', '8'])->get()->keyBy('code');
        $cases = [
            [$tasks[0], $destinations['7'], $this->actor('almacen2'), ['01001', '01002'], true],
            [$tasks[1], $destinations['8'], $this->actor('almacen'), ['02001', '02002'], $browser],
        ];
        foreach ($cases as [$task, $destination, $actor, $serials, $confirmed]) {
            $putaway = DB::table('stock_putaways')->where('operational_task_id', $task->id)->sole();
            $initial = InventoryMovement::query()->whereKey($putaway->receipt_movement_id)->firstOrFail();
            $batch = StockPallet::query()->findOrFail($initial->stock_pallet_id);
            $unit = LogisticUnit::query()->findOrFail($putaway->logistic_unit_id);
            $movements = InventoryMovement::query()->where('stock_pallet_id', $batch->id)->orderBy('id')->get();
            if ((int) $batch->quantity_units !== 2 || (int) $unit->stock_pallet_id !== (int) $batch->id || $batch->serialNumbers() !== $serials
                || $movements->count() !== 1 + (int) $confirmed || $putaway->held_location_id !== null) {
                throw new RuntimeException('No concilian las unidades, la intención vigente o el número de movimientos guiados.');
            }
            if (! $confirmed) {
                if ($task->status !== OperationalTask::PENDING || $putaway->transfer_id !== null
                    || (int) $batch->location_id !== (int) $putaway->origin_location_id) {
                    throw new RuntimeException('Cambió la tarea sintética reservada al consumidor.');
                }

                continue;
            }

            $movement = $movements[1];
            $step = $task->steps()->sole();
            $event = $task->events()->where('action', 'confirm_step')->sole();
            $intent = DB::table('pilot_guided_moves')->where('operational_task_step_id', $step->id)->sole();
            $sameAudit = DB::table('audit_logs')->where('event', 'operational_task_confirm_step')
                ->where('correlation_id', $event->correlation_id)->count() === 1;
            if ($task->status !== OperationalTask::CLOSED || (int) $batch->location_id !== (int) $destination->id
                || $movement->movement_type !== InventoryMovement::TRANSFER || (int) $movement->units_delta !== 0
                || (int) $movement->from_location_id !== (int) $putaway->origin_location_id
                || (int) $movement->to_location_id !== (int) $destination->id
                || (int) $movement->user_id !== (int) $actor->id || (int) $event->actor_id !== (int) $actor->id
                || (int) $step->evidence_id !== (int) $movement->id || (int) $putaway->transfer_id !== (int) $movement->id
                || (int) $intent->inventory_movement_id !== (int) $movement->id || $intent->writer_connection !== null
                || (int) $event->result['confirmation']['movement_id'] !== (int) $movement->id
                || $movement->correlation_id !== $event->operation_key || ! $sameAudit) {
                throw new RuntimeException('No concilian el traslado guiado, paso, recibo y auditoría.');
            }
        }

        return [
            'putawayCohort' => $this->cohort, 'putawayStockUnits' => 4, 'putawayTransfers' => 1 + (int) $browser,
            'putawayDelta' => 0, 'putawayReceipts' => 1 + (int) $browser, 'putawayActiveHolds' => 0,
        ];
    }

    public function close(): array
    {
        [$admin, $scope, $tasks] = $this->records();
        $operators = [$this->actor('almacen')->id, $this->actor('almacen2')->id];
        $held = false;
        try {
            foreach ($tasks as $task) {
                if ($task->status === OperationalTask::CLOSED) {
                    continue;
                }
                $putaway = DB::table('stock_putaways')->where('operational_task_id', $task->id)->sole();
                if ($putaway->held_location_id !== null || $task->hasActiveAssignment()) {
                    $held = true;

                    continue;
                }
                app(TaskCommands::class)->execute($admin, $task->id, [
                    'action' => 'close_putaway', 'operation_key' => (string) Str::uuid(), 'version' => $task->version,
                    'reason' => 'Cierre del ensayo sintético de ubicación Mobile.',
                ]);
            }
            if (! $held) {
                app(PutawayPilot::class)->close($admin, $scope->client_id, $scope->warehouse_id,
                    (string) Str::uuid(), 'Fin del ensayo sintético de ubicación Mobile.');
            }
        } finally {
            $retired = OperationalTaskScope::query()->where('client_id', $scope->client_id)->where('warehouse_id', $scope->warehouse_id)
                ->whereIn('user_id', $operators)->where('enabled', true)->update(['enabled' => false]);
            User::query()->whereIn('email', ['admin@'.$this->domain, 'operario@'.$this->domain])->update(['active' => false]);
        }
        if ($held || $retired !== 2) {
            throw new RuntimeException('La cohorte mantiene una instrucción pendiente de conciliación WMS.');
        }

        return ['putawayScopesRetired' => $retired, 'putawayPilotClosed' => true];
    }

    private function records(): array
    {
        $admin = User::query()->where('email', 'admin@'.$this->domain)->where('active', true)->sole();
        $scope = OperationalTaskScope::query()->where('user_id', $admin->id)->where('enabled', true)->sole();
        $tasks = OperationalTask::query()->where('created_by', $admin->id)->where('source_type', 'putaway')
            ->where('client_id', $scope->client_id)->where('warehouse_id', $scope->warehouse_id)->orderBy('id')->get();
        if ($tasks->count() !== 2) {
            throw new RuntimeException('El alcance no corresponde a las dos tareas sintéticas del ensayo.');
        }

        return [$admin, $scope, $tasks];
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)->sole();
    }

    private function manifest(array $work, Location $destination): array
    {
        $task = $work['task'];

        return [
            'taskId' => (string) $task->id, 'reference' => 'Tarea #'.$task->id,
            'clientId' => (string) $task->client_id, 'warehouseId' => (string) $task->warehouse_id,
            'destinationId' => (string) $destination->id, 'location' => $destination->code,
            'unit' => $work['unit']->code, 'serials' => $work['intent']['serials'],
        ];
    }
}
