<?php

namespace App\Http\Controllers\Mobile;

use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileReceiptCheckHistory;
use App\Services\Mobile\MobileSessionService;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\PutawayPilot;
use App\Services\Stock\StockPutaway;
use App\Support\Mobile\MobileProblem;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class TaskController
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly TaskAccess $access,
        private readonly TaskCommands $commands,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $input = $request->validate($this->queueRules());
        $query = $this->access->visible($actor, $request->boolean('available'))->where('source_type', 'receipt');

        return $this->queuePage($query, $actor, $request, $input);
    }

    public function putawayIndex(Request $request, PutawayPilot $pilot): JsonResponse
    {
        abort_unless($pilot->enabled(), 404);
        $actor = $this->actor($request);
        $input = $request->validate($this->queueRules() + [
            'clientId' => ['required', 'integer', 'min:1'],
            'warehouseId' => ['required', 'integer', 'min:1'],
        ]);
        $clientId = (int) $input['clientId'];
        $warehouseId = (int) $input['warehouseId'];
        abort_unless($this->access->allows($actor, $clientId, $warehouseId)
            && $pilot->canReadQueue($clientId, $warehouseId), 404);

        $query = $this->access->visible($actor, $request->boolean('available', true))
            ->where('client_id', $clientId)->where('warehouse_id', $warehouseId)
            ->where('source_type', StockPutaway::SOURCE)->where('status', '<>', OperationalTask::CLOSED)
            ->whereExists(fn ($records) => $records->selectRaw('1')->from('stock_putaways')
                ->whereColumn('operational_task_id', 'operational_tasks.id')->whereNull('replenishment_destination_id'));

        return $this->queuePage($query, $actor, $request, $input);
    }

    private function queueRules(): array
    {
        return [
            'available' => ['sometimes', Rule::in(['0', '1', 'true', 'false'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    private function queuePage(Builder $query, User $actor, Request $request, array $input): JsonResponse
    {
        $session = $this->sessions->assignmentHash($request);
        $queue = $query->orderBy('priority')->orderBy('created_at')->orderBy('id')
            ->simplePaginate((int) ($input['limit'] ?? 25), page: (int) ($input['page'] ?? 1));

        return response()->json([
            'items' => $queue->getCollection()->map(fn (OperationalTask $task): array => $this->task($task, $actor, $session))->all(),
            'page' => $queue->currentPage(),
            'nextPage' => $queue->hasMorePages() ? $queue->currentPage() + 1 : null,
        ]);
    }

    public function show(Request $request, int $task): JsonResponse
    {
        $actor = $this->actor($request);
        $record = $this->visible($actor)->findOrFail($task);

        return response()->json($this->task($record, $actor, $this->sessions->assignmentHash($request)));
    }

    public function receiptCheckHistory(Request $request, int $task, MobileReceiptCheckHistory $history): JsonResponse
    {
        abort_unless(MobileReceiptCheckHistory::enabled(), 404);
        $actor = $this->actor($request);
        abort_unless(MobileReceiptCheckHistory::allowsActor($actor), 403);
        abort_unless(array_diff(array_keys($request->query()), ['page', 'limit']) === [], 422);
        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:'.MobileReceiptCheckHistory::MAX_PAGE],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        return response()->json($history->page($actor, $task, (int) ($input['page'] ?? 1), (int) ($input['limit'] ?? 25)));
    }

    public function acquire(Request $request, int $task): JsonResponse
    {
        $input = $this->input($request, 'version', ['required', 'integer', 'min:1', 'max:4294967294']);
        $key = $this->key($request->header('Idempotency-Key'), 422);
        $this->actor($request);
        $receipt = $this->sessions->withLockedAssignmentContext($request, function (User $actor, string $session) use ($task, $input, $key): array {
            $record = $this->mutable($actor)->lockForUpdate()->findOrFail($task);
            $result = $this->commands->acquire($actor, $record->id, ['version' => $input['version'], 'operation_key' => $key], $session);
            $event = $this->event($record, $actor, $key);

            return $this->receipt($event, $result['assignment']);
        });

        return response()->json($receipt);
    }

    public function renew(Request $request, int $task): JsonResponse
    {
        $input = $this->input($request, 'assignmentId', ['required', 'string', 'regex:'.self::UUID_V4]);
        $this->actor($request);
        $result = $this->sessions->withLockedAssignmentContext($request, function (User $actor, string $session) use ($task, $input): array {
            $record = $this->mutable($actor)->lockForUpdate()->findOrFail($task);
            $this->access->view($actor, $record, lock: true);

            return $this->assignment($this->commands->renew($actor, $record->id, $input['assignmentId'], $session));
        });

        return response()->json($result);
    }

    public function operation(Request $request, int $task, string $key): JsonResponse
    {
        $key = $this->key($key, 404);
        $this->actor($request);
        $receipt = $this->sessions->withLockedAssignmentContext($request, function (User $actor, string $session) use ($task, $key): array {
            $record = $this->mutable($actor)->lockForUpdate()->findOrFail($task);
            $this->access->view($actor, $record, lock: true);
            $assignment = $this->commands->assignment($record, $actor, $session);
            if ($assignment['status'] !== 'current' || $assignment['id'] !== $key) {
                throw new MobileProblem(404, 'not_found');
            }

            return $this->receipt($this->event($record, $actor, $key), $assignment);
        });

        return response()->json($receipt);
    }

    private function actor(Request $request): User
    {
        $actor = $this->access->actor($request->user());
        if (! $this->mobile->hasOperationalScope($actor)) {
            throw new MobileProblem(403, 'forbidden');
        }

        return $actor;
    }

    private function visible(User $actor): Builder
    {
        return $this->access->visible($actor)->where('source_type', 'receipt');
    }

    private function mutable(User $actor): Builder
    {
        if (! $actor->hasRole(Role::ALMACEN) || ! $this->mobile->hasOperationalScope($actor)) {
            throw new MobileProblem(403, 'forbidden');
        }

        return $this->access->withinScopes(OperationalTask::query(), $actor, 'operational_tasks')->where('source_type', 'receipt');
    }

    private function event(OperationalTask $task, User $actor, string $key): OperationalTaskEvent
    {
        return $task->events()->where('actor_id', $actor->id)->where('action', 'acquire')->where('operation_key', $key)->firstOrFail();
    }

    private function task(OperationalTask $task, User $actor, string $session): array
    {
        return [
            'id' => (string) $task->id,
            'reference' => 'Tarea #'.$task->id,
            'status' => $task->status,
            'priority' => $task->priority,
            'version' => $task->version,
            'createdAt' => $this->utc($task->created_at),
            'clientId' => (string) $task->client_id,
            'warehouseId' => (string) $task->warehouse_id,
            'assignment' => $this->assignment($this->commands->assignment($task, $actor, $session)),
        ];
    }

    private function receipt(OperationalTaskEvent $event, array $assignment): array
    {
        return [
            'key' => $event->operation_key,
            'operation' => 'task.acquire',
            'state' => 'completed',
            'taskId' => (string) $event->result['task_id'],
            'taskStatus' => $event->result['status'],
            'version' => (int) $event->result['version'],
            'recordedAt' => $this->utc($event->created_at),
            'assignment' => $this->assignment($assignment),
        ];
    }

    private function assignment(array $assignment): array
    {
        return [
            'id' => $assignment['id'],
            'status' => $assignment['status'],
            'expiresAt' => $assignment['expires_at'] === null ? null : $this->utc(CarbonImmutable::parse($assignment['expires_at'])),
            'heartbeatSeconds' => $assignment['heartbeat_seconds'],
        ];
    }

    private function utc(?CarbonInterface $timestamp): ?string
    {
        return $timestamp?->copy()->utc()->format('Y-m-d\TH:i:s\Z');
    }

    private function input(Request $request, string $key, array $rules): array
    {
        return Validator::make(
            ['body' => $request->json()->all()],
            ['body' => ['required', 'array:'.$key], 'body.'.$key => $rules],
        )->validate()['body'];
    }

    private function key(?string $value, int $status): string
    {
        if ($value === null || preg_match(self::UUID_V4, $value) !== 1) {
            throw new MobileProblem($status, $status === 404 ? 'not_found' : 'invalid_idempotency_key');
        }

        return $value;
    }
}
