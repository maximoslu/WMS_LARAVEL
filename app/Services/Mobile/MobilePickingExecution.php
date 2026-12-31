<?php

namespace App\Services\Mobile;

use App\Models\AuditLog;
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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class MobilePickingExecution
{
    public const RELEASE_CAPABILITY = 'picking.release';

    private const MAX_RELEASE_VERSION = 4294967294;

    private const ACTIONS = ['start' => 'start', 'issue' => 'start_step', 'confirm' => 'confirm_step', 'close' => 'close'];

    public function __construct(
        private readonly TaskAccess $access,
        private readonly TaskCommands $commands,
        private readonly GuidedPicking $picking,
        private readonly PackingStation $packing,
    ) {}

    public function show(User $actor, string $runId, string $family, bool $multi = false): array
    {
        return DB::transaction(function () use ($actor, $runId, $family, $multi): array {
            [$run, $task] = $this->assignedRun($actor, $runId);
            $lines = $this->linesForRun($run, $task, $multi);
            $next = $task->nextStep();
            $assignment = $this->commands->assignment($task, $actor, $family);
            $phase = match (true) {
                $task->status === OperationalTask::CLOSED => 'closed',
                in_array($task->status, [OperationalTask::PAUSED, OperationalTask::INCIDENT], true)
                    || $lines->contains($this->hasShortage(...)) => 'review_required',
                $assignment['status'] === 'busy' => 'busy',
                $next?->status === OperationalTask::IN_PROGRESS && $assignment['status'] !== 'current' => 'review_required',
                $assignment['status'] !== 'current' => 'claim',
                $task->status === OperationalTask::PENDING => 'start',
                $next === null => 'confirmed',
                $next->status === OperationalTask::IN_PROGRESS => 'instructed',
                default => 'issue',
            };
            $step = $multi ? $next : $task->steps->first();

            return [
                'runId' => (string) $run->id, 'taskId' => (string) $task->id,
                'stepId' => $step === null ? null : (string) $step->id,
                'version' => $task->version, 'phase' => $phase, 'plannedUnits' => $step === null ? null : $lines->get($step->id)->planned_units,
                'assignment' => $this->assignment($assignment),
            ] + ($multi ? [
                'position' => $step?->position,
                'confirmedSteps' => $task->steps->where('status', OperationalTaskStep::CONFIRMED)->count(),
                'totalSteps' => $task->steps->count(),
            ] : []);
        });
    }

    /** The caller holds the actor and mobile session locks during all mutations. */
    public function acquire(User $actor, string $runId, string $family, int $version, string $key, bool $multi = false): array
    {
        [$run, $task] = $this->assignedRun($actor, $runId, lock: true);
        $lines = $this->linesForRun($run, $task, $multi, lock: true);
        if ($task->steps->contains('status', OperationalTask::IN_PROGRESS) || $lines->contains($this->hasShortage(...))) {
            throw new MobileProblem(409, 'picking_review_required');
        }
        $this->requireReservations($task, $lines);
        $this->commands->acquire($actor, $task->id, ['version' => $version, 'operation_key' => $key], $family);

        return $this->receipt($run, $this->event($task, $actor, $key, ['acquire'], lock: true), $multi);
    }

    public function renew(User $actor, string $runId, string $family, string $assignmentId, bool $multi = false): array
    {
        [$run, $task] = $this->assignedRun($actor, $runId, lock: true);
        $lines = $this->linesForRun($run, $task, $multi, lock: true);
        if ($lines->contains($this->hasShortage(...))) {
            throw new MobileProblem(409, 'picking_review_required');
        }

        return $this->assignment($this->commands->renew($actor, $task->id, $assignmentId, $family));
    }

    public function execute(User $actor, string $runId, string $family, array $input, string $key, bool $multi = false): array
    {
        [$run, $task] = $this->assignedRun($actor, $runId, lock: true);
        $lines = $this->linesForRun($run, $task, $multi, lock: true);
        $action = $input['action'];
        $step = isset($input['stepId']) ? $task->steps->firstWhere('id', (int) $input['stepId']) : ($task->nextStep() ?? $task->steps->last());
        abort_unless($step instanceof OperationalTaskStep, 404);
        $line = $lines->get($step->id);
        if ($lines->contains($this->hasShortage(...))) {
            throw new MobileProblem(409, 'picking_review_required');
        }
        if ($action !== 'close' || $task->status !== OperationalTask::CLOSED) {
            $this->requireAssignment($task, $actor, $family, $input['assignmentId']);
            if ($action === 'close') {
                $this->requireReservations($task, $lines);
            } else {
                $this->requireReservation($task, $step, $line);
            }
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

        $receipt = $this->receipt($run, $this->event($task, $actor, $key, [$command], lock: true), $multi);
        if ($action === 'close') {
            abort_unless($receipt['packingJobId'] !== null, 409, 'El cierre requiere una entrega acreditada a packing.');
        }

        return $receipt;
    }

    public function recordShortage(User $actor, string $runId, string $family, array $input, string $key): array
    {
        [$run, $task] = $this->assignedRun($actor, $runId, lock: true);
        $line = $this->linesForRun($run, $task, multi: false, lock: true)->sole();
        $step = $task->steps->sole();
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

    public function releaseContext(User $actor, string $runId, string $family): array
    {
        [$run, $task] = $this->assignedRun($actor, $runId, lock: true);
        [$step, $assignment] = $this->releasable($run, $task, $actor, $family);

        return $this->releaseIdentity($run, $task, $step->id) + [
            'version' => $task->version, 'assignmentId' => $assignment,
        ];
    }

    /** The caller locks the actor, active Mobile session and family until the canonical release commits. */
    public function release(User $actor, string $runId, string $family, array $input, string $key): array
    {
        [$run, $task] = $this->assignedRun($actor, $runId, lock: true, historical: true);
        $event = $task->events()->where('operation_key', $key)->lockForUpdate()->first();
        if ($event !== null) {
            abort_unless((int) $event->actor_id === $actor->id, 404);
            if (! $this->provesRelease($task, $event)
                || ! $this->commands->matchesReleaseReceipt($event, $input['version'], $input['reason'], $input['assignmentId'], $family)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->releaseReceipt($run, $task, $event);
        }

        abort_unless((int) $task->assignee_id === $actor->id, 404);
        [$step, $assignment] = $this->releasable($run, $task, $actor, $family);
        abort_unless($input['version'] === $task->version && $input['assignmentId'] === $assignment, 409);

        $this->commands->execute($actor, $task->id, [
            'action' => 'release', 'version' => $input['version'], 'reason' => $input['reason'],
            'assignment_id' => $assignment, 'operation_key' => $key,
        ], $family, source: 'mobile');
        $event = $this->event($task, $actor, $key, ['release'], lock: true);
        abort_unless($this->provesRelease($task, $event) && ($event->result['version'] ?? null) === $input['version'] + 1
            && (int) ($event->result['next_step_id'] ?? 0) === $step->id, 409);

        return $this->releaseReceipt($run, $task, $event);
    }

    public function releaseOperation(User $actor, string $runId, string $key): array
    {
        [$run, $task] = $this->assignedRun($actor, $runId, lock: true, historical: true);
        $event = $this->event($task, $actor, $key, ['release'], lock: true);
        abort_unless($this->provesRelease($task, $event), 404);

        return $this->releaseReceipt($run, $task, $event);
    }

    public function operation(User $actor, string $runId, string $key, bool $multi = false): array
    {
        [$run, $task] = $this->assignedRun($actor, $runId, historical: true);
        abort_unless($run->lines()->count() === ($multi ? 2 : 1), 404);

        $event = $this->event($task, $actor, $key, ['acquire', ...self::ACTIONS]);
        abort_if(($event->result['confirmation']['pending_units'] ?? 0) > 0, 404);

        return $this->receipt($run, $event, $multi);
    }

    private function assignedRun(User $actor, string $runId, bool $lock = false, bool $historical = false): array
    {
        $run = GuidedPickingRun::query()->when(! $historical, fn ($query) => $query->whereNull('cancelled_at'))->findOrFail($runId);
        $task = OperationalTask::query()->where('source_type', GuidedPicking::SOURCE)->where('source_id', $run->merchandise_request_id)
            ->when(! $historical, fn ($query) => $query->where('assignee_id', $actor->id))
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($run->operational_task_id);
        abort_unless($this->access->allows($actor, $task->client_id, $task->warehouse_id, lock: $lock), 404);
        if ($lock) {
            $run = GuidedPickingRun::query()->when(! $historical, fn ($query) => $query->whereNull('cancelled_at'))
                ->where('operational_task_id', $task->id)
                ->lockForUpdate()->findOrFail($runId);
        }

        return [$run, $task];
    }

    /** @return Collection<int, GuidedPickingLine> */
    private function linesForRun(GuidedPickingRun $run, OperationalTask $task, bool $multi, bool $lock = false): Collection
    {
        $expected = $multi ? 2 : 1;
        $order = $run->order()->where('client_id', $task->client_id)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
        $orderLines = $order->lines()->limit($expected + 1)->get()->keyBy('id');
        $steps = $task->steps()->when($lock, fn ($query) => $query->lockForUpdate())->limit($expected + 1)->get();
        $lines = $run->lines()->when($lock, fn ($query) => $query->lockForUpdate())->limit($expected + 1)->get();
        $abort = $steps->count() !== $expected || $lines->count() !== $expected || $orderLines->count() !== $expected
            || $lines->pluck('merchandise_request_line_id')->unique()->count() !== $expected
            || $lines->pluck('stock_pallet_id')->unique()->count() !== $expected
            || $lines->pluck('stock_reservation_id')->unique()->count() !== $expected
            || $run->continued_from_id !== null
            || DB::table('picking_wave_orders')->where('guided_picking_id', $run->id)->exists()
            || DB::table('order_process_assignments')->where('merchandise_request_id', $order->id)->exists()
            || ! $this->packing->profile($task->client_id, $task->warehouse_id, $lock)?->enabled;
        abort_if($abort, 404);
        $lines = $lines->keyBy('operational_task_step_id');
        foreach ($steps as $position => $step) {
            $line = $lines->get($step->id);
            $orderLine = $line === null ? null : $orderLines->get($line->merchandise_request_line_id);
            $plan = $line?->plan ?? [];
            abort_unless($line !== null && $orderLine !== null && $step->kind === 'physical' && $step->required
                && (! $multi || ((int) $step->source_ref === $orderLine->id && (int) $step->position === $position + 1))
                && $orderLine->lineType() === WmsLineType::UNIT && ($plan['mode'] ?? null) === WmsLineType::UNIT
                && (int) ($plan['size'] ?? 0) === 1 && $line->planned_units === $orderLine->requestedUnitsTotal()
                && $line->planned_units > 0 && $line->stock_reservation_id !== null && $line->stock_pallet_id !== null
                && empty($plan['logistic_unit']) && empty($plan['serials']), 404);
        }
        if ($task->status !== OperationalTask::CLOSED) {
            abort_unless(in_array($order->status, GuidedPicking::pendingStates(), true) && $order->remainder_closed_at === null
                && ! $order->goodsDispatches()->where('status', '<>', GoodsDispatch::STATUS_CANCELLED)->exists(), 409);
        }

        $task->setRelation('steps', $steps);

        return $lines;
    }

    private function releasable(GuidedPickingRun $run, OperationalTask $task, User $actor, string $family): array
    {
        abort_unless($run->cancelled_at === null, 404);
        $assignment = $this->commands->assignment($task, $actor, $family);
        if ($assignment['status'] !== 'current' || $assignment['id'] === null) {
            throw new MobileProblem(409, 'picking_assignment_unavailable');
        }
        abort_unless($task->status === OperationalTask::PENDING && $task->started_at === null
            && $task->version <= self::MAX_RELEASE_VERSION && $run->handoff === null && $run->handed_off_at === null
            && $run->reviewed_at === null, 409);
        $line = $this->linesForRun($run, $task, multi: false, lock: true)->sole();
        $step = $task->steps->sole();
        abort_unless($step->status === OperationalTask::PENDING && $step->started_at === null
            && $step->confirmed_at === null && $step->evidence === null && $line->picked_units === null, 409);
        // Check the subordinate records after taking the canonical order and step locks.
        abort_if(DB::table('picking_wave_orders')->where('guided_picking_id', $run->id)->sharedLock()->first(['id'])
            || DB::table('order_process_assignments')->where('merchandise_request_id', $run->merchandise_request_id)->sharedLock()->first(['id']), 404);
        abort_if(DB::table('guided_picking_shortages')->where('guided_picking_line_id', $line->id)->sharedLock()->first(['id'])
            || DB::table('packing_jobs')->where('merchandise_request_id', $run->merchandise_request_id)->sharedLock()->first(['id'])
            || $run->order()->sole()->goodsDispatches()->sharedLock()->first(['id']), 409);
        $this->requireReservation($task, $step, $line);

        return [$step, $assignment['id']];
    }

    private function provesRelease(OperationalTask $task, OperationalTaskEvent $event): bool
    {
        $result = $event->result;
        if ($event->action !== 'release' || $event->previous_status !== OperationalTask::PENDING
            || $event->new_status !== OperationalTask::PENDING || (int) $event->previous_assignee_id !== (int) $event->actor_id
            || $event->new_assignee_id !== null || $event->operational_task_step_id !== null
            || (int) ($result['task_id'] ?? 0) !== $task->id || (int) ($result['next_step_id'] ?? 0) < 1
            || ($result['status'] ?? null) !== OperationalTask::PENDING || (int) ($result['version'] ?? 0) < 2) {
            return false;
        }

        return AuditLog::query()->where('event', 'operational_task_release')->where('source', 'mobile')
            ->where('auditable_type', $task->getMorphClass())->where('auditable_id', $task->id)
            ->where('user_id', $event->actor_id)->where('client_id', $task->client_id)->where('correlation_id', $event->correlation_id)
            ->where('metadata->task_event_id', $event->id)->where('metadata->warehouse_id', $task->warehouse_id)
            ->sharedLock()->first(['id']) !== null;
    }

    private function releaseIdentity(GuidedPickingRun $run, OperationalTask $task, int $stepId): array
    {
        return [
            'runId' => (string) $run->id, 'taskId' => (string) $task->id, 'stepId' => (string) $stepId,
            'clientId' => (string) $task->client_id, 'warehouseId' => (string) $task->warehouse_id,
            'taskStatus' => OperationalTask::PENDING, 'stepStatus' => OperationalTask::PENDING,
        ];
    }

    private function releaseReceipt(GuidedPickingRun $run, OperationalTask $task, OperationalTaskEvent $event): array
    {
        return $this->releaseIdentity($run, $task, (int) $event->result['next_step_id']) + [
            'version' => (int) $event->result['version'], 'operationKey' => $event->operation_key,
            'recordedAt' => $event->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $event->correlation_id,
        ];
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

    private function requireReservations(OperationalTask $task, Collection $lines): void
    {
        $steps = $task->steps->keyBy('id');
        foreach ($lines->sortBy('stock_pallet_id') as $line) {
            $this->requireReservation($task, $steps->get($line->operational_task_step_id), $line);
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

    private function event(OperationalTask $task, User $actor, string $key, array $actions, bool $lock = false): OperationalTaskEvent
    {
        return $task->events()->where('operation_key', $key)->where('actor_id', $actor->id)
            ->whereIn('action', $actions)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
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

    private function receipt(GuidedPickingRun $run, OperationalTaskEvent $event, bool $multi): array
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
        ] + ($multi ? ['stepId' => $event->operational_task_step_id === null ? null : (string) $event->operational_task_step_id] : []);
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
