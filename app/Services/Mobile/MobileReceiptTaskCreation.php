<?php

namespace App\Services\Mobile;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\ReceiptTaskOrigins;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\OperationalTasks\TaskCommands;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\Eloquent\Builder as Eloquent;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;

final class MobileReceiptTaskCreation
{
    public const PERMISSION = 'tasks.supervisor.create';

    private const KIND = 'recepcion';

    private const OCCURRENCE = 'comprobacion';

    public function __construct(
        private readonly MobileAccess $mobile,
        private readonly TaskAccess $access,
        private readonly ReceiptTaskOrigins $origins,
        private readonly TaskCommands $commands,
    ) {}

    public function options(User $actor, int $clientId, int $warehouseId, int $page, int $limit, ?string $search): array
    {
        $this->authorizePair($actor, $clientId, $warehouseId);
        $query = $this->candidates($clientId, $warehouseId);
        if ($search !== null) {
            $literal = strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']);
            $query->whereRaw("LOWER(receipt.receipt_number) LIKE ? ESCAPE '!'", ['%'.$literal.'%']);
        }
        $receipts = $query->orderByDesc('receipt.id')->simplePaginate(
            $limit, ['receipt.id', 'receipt.receipt_number', 'receipt.status'], page: $page,
        );

        return [
            'clientId' => (string) $clientId, 'warehouseId' => (string) $warehouseId,
            'items' => $receipts->getCollection()->map(fn (object $receipt): array => [
                'receiptId' => 'entrada-'.$receipt->id, 'reference' => $receipt->receipt_number, 'receiptStatus' => $receipt->status,
            ])->all(),
            'page' => $page, 'nextPage' => $receipts->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ];
    }

    /** The caller locks the actor and session through task creation and its canonical event. */
    public function create(User $actor, int $clientId, int $warehouseId, int $receiptId, string $priority, string $key): array
    {
        $this->authorizePair($actor, $clientId, $warehouseId);
        $prior = OperationalTask::query()->where('creation_key', $key)->first();
        if ($prior !== null) {
            $receipt = $this->proof($prior, $actor, $key);
            if ($receipt['clientId'] !== (string) $clientId || $receipt['warehouseId'] !== (string) $warehouseId
                || $receipt['receiptId'] !== 'entrada-'.$receiptId || $receipt['priority'] !== $priority) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $receipt;
        }

        GoodsReceipt::query()->where('client_id', $clientId)->whereHas('inboundNotice', fn (Eloquent $notice) => $notice
            ->where('client_id', $clientId)->where('warehouse_id', $warehouseId))->whereKey($receiptId)->firstOrFail(['id']);
        $result = $this->commands->create($actor, [
            'operation_key' => $key, 'source_type' => 'receipt', 'source_id' => $receiptId,
            'client_id' => $clientId, 'warehouse_id' => $warehouseId,
            'kind' => self::KIND, 'occurrence' => self::OCCURRENCE, 'priority' => $priority,
            'steps' => [['kind' => 'check', 'required' => true, 'instruction' => 'Coteja la documentación de la entrada.']],
        ], validateOrigin: function (GoodsReceipt $origin) use ($clientId, $warehouseId): void {
            // TaskCommands has the origin locked. Recheck the proposal against current tasks and destinations.
            abort_unless($this->candidates($clientId, $warehouseId, currentRead: true)
                ->where('receipt.id', $origin->id)->sharedLock()->first(['receipt.id']) !== null, 409);
        }, source: 'mobile');

        return $this->proof(OperationalTask::query()->whereKey($result['task_id'])->sharedLock()->firstOrFail(), $actor, $key);
    }

    public function operation(User $actor, string $key): array
    {
        $task = OperationalTask::query()->where('creation_key', $key)->where('created_by', $actor->id)
            ->where('source_type', 'receipt')->where('kind', self::KIND)->where('occurrence', self::OCCURRENCE)
            ->firstOrFail();

        return $this->proof($task, $actor, $key);
    }

    private function candidates(int $clientId, int $warehouseId, bool $currentRead = false): Builder
    {
        return $this->origins->pending($currentRead)->where('receipt.client_id', $clientId)->where('notice.warehouse_id', $warehouseId)
            ->whereNotExists(fn (Builder $lines) => $lines->selectRaw('1')->from('goods_receipt_lines as line')
                ->leftJoin('locations as destination', fn (JoinClause $join) => $join->on('destination.id', '=', 'line.location_id'))
                ->whereColumn('line.goods_receipt_id', 'receipt.id')
                ->where(fn (Builder $outside) => $outside->where('line.unlocated_warehouse_id', '<>', $warehouseId)
                    ->orWhere('destination.warehouse_id', '<>', $warehouseId))
                ->when($currentRead, fn (Builder $lines) => $lines->sharedLock()))
            ->whereNotExists(fn (Builder $tasks) => $tasks->selectRaw('1')->from('operational_tasks as task')
                ->where('task.source_type', 'receipt')->whereColumn('task.source_id', 'receipt.id')
                ->whereColumn('task.client_id', 'receipt.client_id')->whereColumn('task.warehouse_id', 'notice.warehouse_id')
                ->where('task.kind', self::KIND)->where('task.occurrence', self::OCCURRENCE)
                ->when($currentRead, fn (Builder $tasks) => $tasks->sharedLock()));
    }

    private function authorizePair(User $actor, int $clientId, int $warehouseId): void
    {
        abort_unless($this->mobile->allowsReceiptTaskScope($actor, $clientId, $warehouseId, lock: true)
            && $this->access->allows($actor, $clientId, $warehouseId, lock: true), 404);
        $client = Client::query()->whereKey($clientId)->where('active', true)->sharedLock()->first(['id']);
        $warehouse = Warehouse::query()->whereKey($warehouseId)->where('active', true)
            ->where(fn (Eloquent $query) => $query->whereNull('client_id')->orWhere('client_id', $clientId))
            ->sharedLock()->first(['id']);
        abort_unless($client !== null && $warehouse !== null, 404);
    }

    private function proof(OperationalTask $task, User $actor, string $key): array
    {
        abort_unless($task->source_type === 'receipt' && $task->kind === self::KIND && $task->occurrence === self::OCCURRENCE
            && (int) $task->created_by === (int) $actor->id, 404);
        $this->authorizePair($actor, (int) $task->client_id, (int) $task->warehouse_id);
        $event = $task->events()->where('action', 'create')->where('actor_id', $actor->id)
            ->where('operation_key', $key)->sharedLock()->firstOrFail();

        return $this->project($task, $event);
    }

    private function project(OperationalTask $task, OperationalTaskEvent $event): array
    {
        $record = $event->result;
        $priority = array_search($record['creation_priority'] ?? null, OperationalTask::PRIORITIES, true);
        abort_unless(($record['creation_source'] ?? null) === 'mobile' && $priority !== false
            && ($record['status'] ?? null) === OperationalTask::PENDING && ($record['version'] ?? null) === 1
            && isset($record['next_step_id']), 404);

        return [
            'operationKey' => $event->operation_key, 'taskId' => (string) $task->id, 'receiptId' => 'entrada-'.$task->source_id,
            'clientId' => (string) $task->client_id, 'warehouseId' => (string) $task->warehouse_id,
            'priority' => $priority, 'taskStatus' => $record['status'], 'version' => $record['version'],
            'nextStepId' => (string) $record['next_step_id'], 'recordedAt' => $event->created_at->utc()->toIso8601ZuluString(),
            'correlationId' => $event->correlation_id,
        ];
    }
}
