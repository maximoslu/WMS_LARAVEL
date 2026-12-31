<?php

namespace App\Http\Controllers\Mobile;

use App\Models\AuditLog;
use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileSessionService;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\OperationalTasks\TaskCommands;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class ReceiptTaskAssignmentController
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly TaskAccess $access,
        private readonly TaskCommands $commands,
    ) {}

    public function context(Request $request, int $task): JsonResponse
    {
        $actor = $this->authorize($request->user());
        $record = $this->task($actor, $task);
        $input = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000']]);
        $eligible = $record->status === OperationalTask::PENDING && $record->assignee_id === null;
        $operators = User::query()->where('active', true)
            ->whereHas('role', fn ($role) => $role->where('slug', Role::ALMACEN))
            ->where(fn ($users) => $users->whereNull('client_id')->orWhere('client_id', $record->client_id))
            ->whereIn('id', OperationalTaskScope::query()->select('user_id')->where('enabled', true)
                ->where('client_id', $record->client_id)->where('warehouse_id', $record->warehouse_id))
            ->when(! $eligible, fn ($users) => $users->whereRaw('1 = 0'))
            ->orderBy('name')->orderBy('id')->simplePaginate(25, ['id', 'name'], page: (int) ($input['page'] ?? 1));

        return response()->json([
            'taskId' => (string) $record->id,
            'clientId' => (string) $record->client_id,
            'warehouseId' => (string) $record->warehouse_id,
            'version' => $record->version, 'assignable' => $eligible,
            'items' => $operators->getCollection()->map(fn (User $operator): array => [
                'id' => (string) $operator->id, 'name' => $operator->name,
            ])->all(),
            'page' => $operators->currentPage(),
            'nextPage' => $operators->hasMorePages() ? $operators->currentPage() + 1 : null,
        ]);
    }

    public function store(Request $request, int $task): JsonResponse
    {
        $this->authorize($request->user());
        $key = $request->header('Idempotency-Key');
        if ($key === null || preg_match(self::UUID_V4, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }
        abort_if(strlen($request->getContent()) > 1024, 413);
        abort_unless($request->isJson() && count($request->json()->all()) === 2, 422);
        $input = Validator::make($request->json()->all(), [
            'version' => ['required', 'integer', 'min:1', 'max:4294967294'],
            'operatorId' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'],
        ])->validate();

        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($task, $key, $input): array {
            $this->authorize($actor);
            $record = $this->task($actor, $task, lock: true);
            $this->access->view($actor, $record, lock: true);
            $existing = $record->events()->where('operation_key', $key)->lockForUpdate()->first();
            if ($existing) {
                $this->assertMobileReceipt($record, $actor, $existing);
            }
            $this->commands->execute($actor, $task, [
                'operation_key' => $key, 'action' => 'assign', 'version' => (int) $input['version'],
                'assignee_id' => (int) $input['operatorId'],
            ], source: 'mobile');

            return $this->receipt($record, $actor, $key);
        }));
    }

    public function operation(Request $request, int $task, string $key): JsonResponse
    {
        $this->authorize($request->user());
        abort_unless(preg_match(self::UUID_V4, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($task, $key): array {
            $this->authorize($actor);
            $record = $this->task($actor, $task, lock: true);
            $this->access->view($actor, $record, lock: true);

            return $this->receipt($record, $actor, $key);
        }));
    }

    private function authorize(User $actor): User
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.task_supervisor_assignment') === true, 404);
        abort_unless($actor->active && $actor->canAccessRole(Role::ADMINISTRACION) && $this->mobile->hasOperationalScope($actor), 403);

        return $actor;
    }

    private function task(User $actor, int $id, bool $lock = false): OperationalTask
    {
        return $this->access->visible($actor)->where('source_type', 'receipt')
            ->when($lock, fn ($tasks) => $tasks->lockForUpdate())->findOrFail($id);
    }

    private function assertMobileReceipt(OperationalTask $task, User $actor, OperationalTaskEvent $event): void
    {
        abort_unless($event->action === 'assign' && (int) $event->actor_id === $actor->id && AuditLog::query()
            ->where('event', 'operational_task_assign')->where('source', 'mobile')
            ->where('auditable_type', $task->getMorphClass())->where('auditable_id', $task->id)
            ->where('client_id', $task->client_id)->where('user_id', $actor->id)
            ->where('correlation_id', $event->correlation_id)->sharedLock()->first(['id']) !== null, 404);
    }

    private function receipt(OperationalTask $task, User $actor, string $key): array
    {
        $event = $task->events()->where('operation_key', $key)->sharedLock()->firstOrFail();
        $this->assertMobileReceipt($task, $actor, $event);

        return [
            'operationKey' => $event->operation_key, 'taskId' => (string) $task->id,
            'clientId' => (string) $task->client_id, 'warehouseId' => (string) $task->warehouse_id,
            'operatorId' => (string) $event->new_assignee_id, 'version' => $event->result['version'],
            'recordedAt' => $event->created_at->toJSON(), 'correlationId' => $event->correlation_id,
        ];
    }
}
