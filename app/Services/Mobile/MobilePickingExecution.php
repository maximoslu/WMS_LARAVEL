<?php

namespace App\Services\Mobile;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GuidedPickingLine;
use App\Models\GuidedPickingRun;
use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\OperationalTaskStep;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\PackingStation;
use App\Support\Mobile\MobileProblem;
use App\Support\WmsLineType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class MobilePickingExecution
{
    private const ACTIONS = ['start' => 'start', 'issue' => 'start_step', 'confirm' => 'confirm_step', 'close' => 'close'];

    public function __construct(
        private readonly TaskAccess $access,
        private readonly TaskCommands $commands,
        private readonly GuidedPicking $picking,
        private readonly PackingStation $packing,
    ) {}

    public function show(User $actor, string $runId, string $family): array
    {
        [$run, $task] = $this->assignedRun($actor, $runId);
        [$step, $line] = $this->singleStep($run, $task);
        $assignment = $this->commands->assignment($task, $actor, $family);
        $phase = match (true) {
            $task->status === OperationalTask::CLOSED => 'closed',
            in_array($task->status, [OperationalTask::PAUSED, OperationalTask::INCIDENT], true)
                || $this->hasShortage($line) => 'review_required',
            $assignment['status'] === 'busy' => 'busy',
            $step->status === OperationalTask::IN_PROGRESS && $assignment['status'] !== 'current' => 'review_required',
            $assignment['status'] !== 'current' => 'claim',
            $task->status === OperationalTask::PENDING => 'start',
            $step->status === OperationalTaskStep::CONFIRMED => 'confirmed',
            $step->status === OperationalTask::IN_PROGRESS => 'instructed',
            default => 'issue',
        };

        return [
            'runId' => (string) $run->id, 'taskId' => (string) $task->id, 'stepId' => (string) $step->id,
            'version' => $task->version, 'phase' => $phase, 'plannedUnits' => $line->planned_units,
            'assignment' => $this->assignment($assignment),
        ];
    }

    /** The caller holds the actor and mobile session locks during all mutations. */
    public function acquire(User $actor, string $runId, string $family, int $version, string $key): array
    {
        [$run, $task] = $this->assignedRun($actor, $runId, lock: true);
        [$step, $line] = $this->singleStep($run, $task, lock: true);
        if ($step->status === OperationalTask::IN_PROGRESS || $this->hasShortage($line)) {
            throw new MobileProblem(409, 'picking_review_required');
        }
        $this->requireReservation($task, $step, $line);
        $this->commands->acquire($actor, $task->id, ['version' => $version, 'operation_key' => $key], $family);

        return $this->receipt($run, $this->event($task, $actor, $key, ['acquire']));
    }

    public function renew(User $actor, string $runId, string $family, string $assignmentId): array
    {
        [$run, $task] = $this->assignedRun($actor, $runId, lock: true);
        [, $line] = $this->singleStep($run, $task, lock: true);
        if ($this->hasShortage($line)) {
            throw new MobileProblem(409, 'picking_review_required');
        }

        return $this->assignment($this->commands->renew($actor, $task->id, $assignmentId, $family));
    }

    public function execute(User $actor, string $runId, string $family, array $input, string $key): array
    {
        [$run, $task] = $this->assignedRun($actor, $runId, lock: true);
        [$step, $line] = $this->singleStep($run, $task, lock: true);
        $action = $input['action'];
        if ($this->hasShortage($line)) {
            throw new MobileProblem(409, 'picking_review_required');
        }
        if ($action !== 'close' || $task->status !== OperationalTask::CLOSED) {
            $this->requireAssignment($task, $actor, $family, $input['assignmentId']);
            $this->requireReservation($task, $step, $line);
        }

        $command = self::ACTIONS[$action];
        $data = ['action' => $command, 'version' => $input['version'], 'operation_key' => $key,
            'assignment_id' => $input['assignmentId']];
        if (in_array($action, ['issue', 'confirm'], true)) {
            $data['step_id'] = $step->id;
        }
        if ($action === 'confirm') {
            abort_unless($input['quantityUnits'] === $line->planned_units, 422, 'Confirma todas las unidades del paso reservado.');
            $data['observations'] = [
                'quantity_units' => $input['quantityUnits'], 'article' => $input['article'],
                'location' => $input['location'], 'lot' => $input['lot'] ?? null,
            ];
        }
        $this->commands->execute($actor, $task->id, $data, $family, guidedPickingConfirmation: $action === 'confirm');

        $receipt = $this->receipt($run, $this->event($task, $actor, $key, [$command]));
        if ($action === 'close') {
            abort_unless($receipt['packingJobId'] !== null, 409, 'El cierre requiere una entrega acreditada a packing.');
        }

        return $receipt;
    }

    public function recordShortage(User $actor, string $runId, string $family, array $input, string $key): array
    {
        [$run, $task] = $this->assignedRun($actor, $runId, lock: true);
        [$step, $line] = $this->singleStep($run, $task, lock: true);
        $this->requireAssignment($task, $actor, $family, $input['assignmentId']);
        $this->requireReservation($task, $step, $line);
        abort_unless($input['quantityUnits'] < $line->planned_units, 422, 'Indica la cantidad parcial preparada.');

        $this->commands->execute($actor, $task->id, [
            'action' => 'confirm_step', 'step_id' => $step->id, 'version' => $input['version'],
            'operation_key' => $key, 'assignment_id' => $input['assignmentId'],
            'observations' => [
                'quantity_units' => $input['quantityUnits'], 'article' => $input['article'],
                'location' => $input['location'], 'lot' => $input['lot'] ?? null, 'shortage' => $input['reason'],
            ],
        ], $family, guidedPickingConfirmation: true);

        return $this->shortageReceipt($run, $task, $this->event($task, $actor, $key, ['confirm_step']));
    }

    public function shortageOperation(User $actor, string $runId, string $key): array
    {
        [$run, $task] = $this->assignedRun($actor, $runId, historical: true);

        return $this->shortageReceipt($run, $task, $this->event($task, $actor, $key, ['confirm_step']));
    }

    public function operation(User $actor, string $runId, string $key): array
    {
        [$run, $task] = $this->assignedRun($actor, $runId, historical: true);

        $event = $this->event($task, $actor, $key, ['acquire', ...self::ACTIONS]);
        abort_if(($event->result['confirmation']['pending_units'] ?? 0) > 0, 404);

        return $this->receipt($run, $event);
    }

    private function assignedRun(User $actor, string $runId, bool $lock = false, bool $historical = false): array
    {
        $run = GuidedPickingRun::query()->when(! $historical, fn ($query) => $query->whereNull('cancelled_at'))->findOrFail($runId);
        $task = OperationalTask::query()->where('source_type', GuidedPicking::SOURCE)->where('source_id', $run->merchandise_request_id)
            ->when(! $historical, fn ($query) => $query->where('assignee_id', $actor->id))
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($run->operational_task_id);
        abort_unless($this->access->allows($actor, $task->client_id, $task->warehouse_id, lock: $lock), 404);
        if ($lock) {
            $run = GuidedPickingRun::query()->whereNull('cancelled_at')->where('operational_task_id', $task->id)
                ->lockForUpdate()->findOrFail($runId);
        }

        return [$run, $task];
    }

    private function singleStep(GuidedPickingRun $run, OperationalTask $task, bool $lock = false): array
    {
        $order = $run->order()->where('client_id', $task->client_id)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
        $orderLines = $order->lines()->limit(2)->get();
        $steps = $task->steps()->when($lock, fn ($query) => $query->lockForUpdate())->limit(2)->get();
        $lines = $run->lines()->when($lock, fn ($query) => $query->lockForUpdate())->limit(2)->get();
        abort_unless($steps->count() === 1 && $lines->count() === 1 && $orderLines->count() === 1, 404);
        $line = $lines->first();
        $step = $steps->first();
        $orderLine = $orderLines->first();
        $plan = $line->plan;
        abort_unless(
            $run->continued_from_id === null && $step->kind === 'physical' && $step->required
            && (int) $line->operational_task_step_id === (int) $step->id
            && (int) $line->merchandise_request_line_id === (int) $orderLine->id
            && $orderLine->lineType() === WmsLineType::UNIT && ($plan['mode'] ?? null) === WmsLineType::UNIT
            && (int) ($plan['size'] ?? 0) === 1 && $line->planned_units === $orderLine->requestedUnitsTotal()
            && $line->planned_units > 0 && $line->stock_reservation_id !== null && $line->stock_pallet_id !== null
            && empty($plan['logistic_unit']) && empty($plan['serials'])
            && ! DB::table('picking_wave_orders')->where('guided_picking_id', $run->id)->exists()
            && ! DB::table('order_process_assignments')->where('merchandise_request_id', $order->id)->exists()
            && (bool) $this->packing->profile($task->client_id, $task->warehouse_id, $lock)?->enabled,
            404,
        );
        if ($task->status !== OperationalTask::CLOSED) {
            abort_unless(in_array($order->status, GuidedPicking::pendingStates(), true) && $order->remainder_closed_at === null
                && ! $order->goodsDispatches()->where('status', '<>', GoodsDispatch::STATUS_CANCELLED)->exists(), 409);
        }

        return [$step, $line];
    }

    private function hasShortage(GuidedPickingLine $line): bool
    {
        return $line->picked_units !== null && $line->picked_units < $line->planned_units;
    }

    private function requireAssignment(OperationalTask $task, User $actor, string $family, string $id): void
    {
        $assignment = $this->commands->assignment($task, $actor, $family);
        if ($assignment['status'] !== 'current' || $assignment['id'] !== $id) {
            throw new MobileProblem(409, 'picking_assignment_unavailable');
        }
    }

    private function requireReservation(OperationalTask $task, OperationalTaskStep $step, GuidedPickingLine $line): void
    {
        $client = Client::query()->whereKey($task->client_id)->where('active', true)
            ->whereNotNull('stock_reservations_enabled_at')->sharedLock()->first();
        abort_unless($client !== null && ! $client->allowsUnitStockDeficit(), 404);
        $batch = $this->picking->reservedBatchForStep($task, $step);
        $reservation = StockReservation::query()->whereKey($line->stock_reservation_id)->where('client_id', $task->client_id)
            ->where('merchandise_request_id', $task->source_id)->where('merchandise_request_line_id', $line->merchandise_request_line_id)
            ->where('stock_pallet_id', $line->stock_pallet_id)->lockForUpdate()->first();
        if ($batch->serial_tracked || $reservation === null || $reservation->remaining_units !== $line->planned_units
            || $reservation->logistic_unit_id !== null || ! empty($reservation->serials)
            || $reservation->expires_at?->isPast() === true) {
            throw new MobileProblem(409, 'picking_reservation_unavailable');
        }
    }

    private function event(OperationalTask $task, User $actor, string $key, array $actions): OperationalTaskEvent
    {
        return $task->events()->where('operation_key', $key)->where('actor_id', $actor->id)
            ->whereIn('action', $actions)->firstOrFail();
    }

    private function shortageReceipt(GuidedPickingRun $run, OperationalTask $task, OperationalTaskEvent $event): array
    {
        $confirmation = $event->result['confirmation'] ?? [];
        abort_unless(($event->result['mobile_picking_shortage'] ?? false) === true
            && ($confirmation['mode'] ?? null) === 'picking' && ($confirmation['quantity_units'] ?? 0) > 0
            && ($confirmation['pending_units'] ?? 0) > 0 && $event->operational_task_step_id !== null, 404);
        $reference = DB::table('guided_picking_shortages')->where('guided_picking_line_id', $confirmation['picking_line_id'])
            ->where('client_id', $task->client_id)->where('warehouse_id', $task->warehouse_id)
            ->where('order_id', $task->source_id)->where('confirmed_by', $event->actor_id)
            ->where('missing_units', $confirmation['pending_units'])->value('reference');
        abort_unless($reference !== null, 404);

        return [
            'operationKey' => $event->operation_key, 'runId' => (string) $run->id, 'taskId' => (string) $task->id,
            'stepId' => (string) $event->operational_task_step_id, 'version' => (int) $event->result['version'],
            'pickedUnits' => $confirmation['quantity_units'], 'missingUnits' => $confirmation['pending_units'],
            'shortageReference' => $reference, 'recordedAt' => $event->created_at->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            'correlationId' => $event->correlation_id,
        ];
    }

    private function receipt(GuidedPickingRun $run, OperationalTaskEvent $event): array
    {
        $packing = $event->action === 'close' ? DB::table('packing_jobs')->where('preparation_key', $run->preparation_uuid)
            ->where('merchandise_request_id', $run->merchandise_request_id)->value('id') : null;

        return [
            'operationKey' => $event->operation_key, 'runId' => (string) $run->id, 'taskId' => (string) $event->operational_task_id,
            'action' => $event->action === 'acquire' ? 'acquire' : array_search($event->action, self::ACTIONS, true),
            'taskStatus' => $event->result['status'], 'version' => (int) $event->result['version'],
            'pickedUnits' => $event->result['confirmation']['quantity_units'] ?? null,
            'packingJobId' => $packing === null ? null : (string) $packing,
            'recordedAt' => $event->created_at->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            'correlationId' => $event->correlation_id,
        ];
    }

    private function assignment(array $assignment): array
    {
        return [
            'id' => $assignment['id'], 'status' => $assignment['status'],
            'expiresAt' => $assignment['expires_at'] === null ? null : CarbonImmutable::parse($assignment['expires_at'])->utc()->format('Y-m-d\TH:i:s\Z'),
            'heartbeatSeconds' => $assignment['heartbeat_seconds'],
        ];
    }
}
