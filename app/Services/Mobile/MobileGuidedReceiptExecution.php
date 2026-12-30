<?php

namespace App\Services\Mobile;

use App\Enums\MerchandiseManagementMode;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\Location;
use App\Models\LocationCodeAlias;
use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\OperationalTaskStep;
use App\Models\User;
use App\Services\GoodsReceipts\GoodsReceiptStockApplicationService;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\OperationalTasks\TaskOrigin;
use App\Services\Pda\PdaReceipt;
use App\Support\Mobile\MobileProblem;
use App\Support\Stock\LotNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

final class MobileGuidedReceiptExecution
{
    private const ACTIONS = ['start' => 'start', 'issue' => 'start_step', 'confirm' => 'confirm_step', 'close' => 'close'];

    public function __construct(
        private readonly TaskAccess $access,
        private readonly TaskCommands $commands,
        private readonly PdaReceipt $receipts,
        private readonly InboundNotices $notices,
        private readonly GoodsReceiptStockApplicationService $stock,
        private readonly TaskOrigin $origins,
    ) {}

    public function enabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.guided_receipts') === true
            && config('wms.pda_guided_receipts') === true;
    }

    public function show(User $actor, int $taskId, string $family): array
    {
        $task = $this->assignedTask($actor, $taskId);
        [$receipt, $step, $line, $location] = $this->context($actor, $task);
        $details = $this->receipts->details($actor, $receipt, $task);
        $balance = $details['lines'][0]['summary'];
        abort_unless($balance !== null, 404);
        $assignment = $this->commands->assignment($task, $actor, $family);
        $confirmed = $this->physicallyConfirmed($receipt, $step);
        $phase = match (true) {
            $task->status === OperationalTask::CLOSED => 'closed',
            in_array($task->status, [OperationalTask::PAUSED, OperationalTask::INCIDENT], true),
            ! $confirmed && (! $this->receipts->guided($receipt, $step) || $details['block'] !== null) => 'review_required',
            $assignment['status'] === 'busy' => 'busy',
            $assignment['status'] !== 'current' => 'claim',
            $confirmed => 'confirmed',
            $task->status === OperationalTask::PENDING => 'start',
            $step->status === OperationalTask::IN_PROGRESS => 'instructed',
            default => 'issue',
        };

        return [
            'taskId' => (string) $task->id, 'receiptId' => 'entrada-'.$receipt->id, 'stepId' => (string) $step->id,
            'clientId' => (string) $task->client_id, 'warehouseId' => (string) $task->warehouse_id,
            'receiptReference' => $receipt->receipt_number, 'noticeReference' => $details['notice'],
            'version' => $task->version, 'phase' => $phase,
            'assignment' => [
                'id' => $assignment['id'], 'status' => $assignment['status'], 'heartbeatSeconds' => $assignment['heartbeat_seconds'],
                'expiresAt' => $assignment['expires_at'] === null ? null : CarbonImmutable::parse($assignment['expires_at'])->utc()->toIso8601ZuluString(),
            ],
            'line' => [
                'id' => (string) $line->id, 'sku' => $line->item->sku, 'location' => $location->code,
                'lot' => LotNormalizer::isNoLotAlias($line->lot) ? null : $line->lot, 'declaredUnits' => $line->quantity_units,
            ],
            'balance' => [
                'expectedUnits' => $balance['expected_units'], 'receivedUnits' => $balance['received_units'],
                'admittedUnits' => $balance['admitted_units'], 'pendingUnits' => $balance['pending_units'],
            ],
            'precondition' => $phase === 'instructed' ? $this->precondition($receipt, $step, $line, $location) : null,
        ];
    }

    /** The caller locks the actor and Mobile session until the WMS transaction finishes. */
    public function execute(User $actor, int $taskId, string $family, array $input, string $key): array
    {
        $task = $this->assignedTask($actor, $taskId, lock: true);
        [$receipt, $step, $line, $location] = $this->context($actor, $task, lock: true);
        $action = $input['action'];
        if ($action !== 'close' || $task->status !== OperationalTask::CLOSED) {
            $assignment = $this->commands->assignment($task, $actor, $family);
            if ($assignment['status'] !== 'current' || $assignment['id'] !== $input['assignmentId']) {
                throw new MobileProblem(409, 'guided_receipt_assignment_unavailable');
            }
        }
        if ($action === 'close' && ! $this->physicallyConfirmed($receipt, $step)) {
            throw new MobileProblem(409, 'guided_receipt_review_required');
        }

        $command = self::ACTIONS[$action];
        $data = ['action' => $command, 'version' => $input['version'], 'operation_key' => $key, 'assignment_id' => $input['assignmentId']];
        $validate = null;
        if ($action === 'issue' || $action === 'confirm') {
            $data['step_id'] = $step->id;
        }
        if ($action === 'confirm') {
            $lines = [[
                'id' => $line->id, 'article' => $input['article'], 'quantity' => $input['quantityUnits'],
                'lot' => $input['lot'] ?? null, 'condition' => 'intact',
            ]];
            $data['receipt_lines'] = $lines;
            $data['observations'] = ['location' => $input['location'], 'precondition' => $input['precondition']];
            $validate = function (Model $origin, OperationalTask $currentTask, OperationalTaskStep $currentStep) use ($actor, $input, $line, $location, $lines): array {
                if (! $origin instanceof GoodsReceipt || ! $this->receipts->guided($origin, $currentStep)
                    || ! hash_equals($this->precondition($origin, $currentStep, $line, $location), $input['precondition'])) {
                    throw new MobileProblem(409, 'guided_receipt_review_required');
                }
                abort_unless(LocationCodeAlias::matches($location, $input['location']) && $input['quantityUnits'] <= $line->quantity_units, 422);
                $this->origins->requireNoPhysicalResult($origin, $currentTask, $currentStep);
                [$proof, $confirmation] = $this->receipts->record($actor, $origin, $currentTask, $currentStep, $lines, admit: true);

                return [$proof, $confirmation + ['mobile_guided_receipt' => true]];
            };
        } elseif ($action !== 'close' && ! $task->events()->where('operation_key', $key)->lockForUpdate()->first()
            && (! $this->receipts->guided($receipt, $step) || $this->receipts->details($actor, $receipt, $task)['block'] !== null)) {
            throw new MobileProblem(409, 'guided_receipt_review_required');
        }

        $this->commands->execute($actor, $task->id, $data, $family, $validate);

        return $this->proof($task, $actor, $key, lock: true);
    }

    public function operation(User $actor, int $taskId, string $key): array
    {
        $task = $this->assignedTask($actor, $taskId, historical: true);

        return $this->proof($task, $actor, $key);
    }

    private function assignedTask(User $actor, int $id, bool $lock = false, bool $historical = false): OperationalTask
    {
        $task = OperationalTask::query()->where('source_type', 'receipt')
            ->when(! $historical, fn ($query) => $query->where('assignee_id', $actor->id))
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
        abort_unless($this->access->allows($actor, $task->client_id, $task->warehouse_id, lock: $lock), 404);

        return $task;
    }

    /** @return array{GoodsReceipt, OperationalTaskStep, GoodsReceiptLine, Location} */
    private function context(User $actor, OperationalTask $task, bool $lock = false): array
    {
        $receipt = GoodsReceipt::query()->where('client_id', $task->client_id)->whereNotNull('inbound_notice_id')
            ->where('status', '<>', GoodsReceipt::STATUS_CANCELLED)
            ->whereDoesntHave('returnLine')->whereDoesntHave('quarantineCases')
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($task->source_id);
        $steps = $task->steps()->when($lock, fn ($query) => $query->lockForUpdate())->limit(2)->get();
        $lines = $receipt->lines()->with('item.client')->when($lock, fn ($query) => $query->lockForUpdate())->limit(2)->get();
        abort_unless($steps->count() === 1 && $lines->count() === 1 && $receipt->notify_on_confirmation !== true, 404);
        $step = $steps->first();
        $line = $lines->first();
        $item = $line->item;
        $policy = $item?->catalog['shelf_life'] ?? [];
        abort_unless($step->kind === 'physical' && $step->required && (int) $step->source_ref === $line->id
            && $item && (int) $item->client_id === (int) $task->client_id
            && $item->effectiveMerchandiseManagementMode() === MerchandiseManagementMode::Units
            && $line->quantity_units > 0 && ! $line->pallet_count && $line->pico_units === null && $line->peakUnits() === []
            && $line->physical_pallet_count === null && empty($line->serial_numbers) && empty($line->shelf_life)
            && ($policy['serial'] ?? 'off') === 'off' && ($policy['expiry'] ?? 'off') === 'off'
            && ($policy['best_before'] ?? 'off') === 'off' && $line->unlocated_warehouse_id === null, 404);
        abort_unless($this->stock->receiptCapacity($item, $line) === 0, 404);
        // Match the WMS stock admission lock order for the notice and then the destination.
        $notice = $this->notices->findFor($actor, $task->client_id, $task->warehouse_id, $receipt->inbound_notice_id, lock: $lock);
        abort_unless($notice->lines()->where('item_id', $item->id)->exists(), 404);
        $location = Location::query()->catalog()->where('warehouse_id', $task->warehouse_id)->where('active', true)
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($line->location_id);

        return [$receipt, $step, $line, $location];
    }

    private function physicallyConfirmed(GoodsReceipt $receipt, OperationalTaskStep $step): bool
    {
        return $receipt->isConfirmed() && $receipt->hasStockApplied()
            && $step->status === OperationalTaskStep::CONFIRMED && $step->evidence_type === 'inventory_movement';
    }

    private function precondition(GoodsReceipt $receipt, OperationalTaskStep $step, GoodsReceiptLine $line, Location $location): string
    {
        return hash('sha256', json_encode([
            $receipt->id, $receipt->inbound_notice_id, $receipt->status, $receipt->receipt_number,
            $receipt->supplier_id, $receipt->received_at?->toDateString(),
            $step->id, $line->id, $line->item_id, $line->quantity_units, $line->lot, $location->id, $location->code,
        ], JSON_THROW_ON_ERROR));
    }

    private function proof(OperationalTask $task, User $actor, string $key, bool $lock = false): array
    {
        /** @var OperationalTaskEvent $event */
        $event = $task->events()->where('actor_id', $actor->id)->where('operation_key', $key)
            ->whereIn('action', self::ACTIONS)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
        $confirmation = $event->result['confirmation'] ?? [];
        $confirmed = $event->action === 'confirm_step';
        $movement = $event->result['evidence']['id'] ?? null;
        abort_if($confirmed && (($confirmation['mobile_guided_receipt'] ?? false) !== true
            || ($confirmation['mode'] ?? null) !== 'guided_receipt' || (int) ($confirmation['goods_receipt_id'] ?? 0) !== (int) $task->source_id
            || $movement === null || ($event->result['evidence']['type'] ?? null) !== 'inventory_movement'), 404);

        return [
            'operationKey' => $event->operation_key, 'taskId' => (string) $task->id, 'receiptId' => 'entrada-'.$task->source_id,
            'action' => array_search($event->action, self::ACTIONS, true), 'taskStatus' => $event->result['status'],
            'version' => $event->result['version'], 'units' => $confirmed ? $confirmation['quantity_units'] : null,
            'movementId' => $confirmed ? (string) $movement : null,
            'recordedAt' => $event->created_at->copy()->utc()->toIso8601ZuluString(), 'correlationId' => $event->correlation_id,
        ];
    }
}
