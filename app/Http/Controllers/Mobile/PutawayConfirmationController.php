<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Client;
use App\Models\LogisticUnit;
use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\OperationalTaskStep;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileSessionService;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\PutawayPilot;
use App\Services\Stock\StockPutaway;
use App\Support\Mobile\MobileProblem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class PutawayConfirmationController
{
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    private const COMMANDS = ['start' => 'start', 'issue' => 'start_step', 'confirm' => 'confirm_step', 'close' => 'close'];

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly TaskAccess $access,
        private readonly TaskCommands $commands,
        private readonly PutawayPilot $pilot,
        private readonly StockPutaway $putaway,
    ) {}

    public function show(Request $request, int $task): JsonResponse
    {
        $actor = $this->actor($request);
        $record = $this->task($actor, $task);
        $this->openPilot($record);
        abort_unless($record->assignee_id === null || (int) $record->assignee_id === $actor->id, 404);
        $assignment = $this->commands->assignment($record, $actor, $this->sessions->assignmentHash($request));
        $step = $record->steps()->sole();
        $phase = $this->phase($record, $step, $assignment['status']);
        $view = in_array($phase, ['choose_destination', 'instructed'], true)
            ? $this->putaway->view($record, includeHeldChecks: true) : [];
        if ($phase === 'instructed' && ! isset($view['serial_count'])) {
            $phase = 'review_required';
        }
        $destination = $view['held'] ?? collect($view['proposals'] ?? [])
            ->first(fn (array $candidate): bool => $candidate['status'] === 'eligible' && $candidate['authorized']);

        return response()->json([
            'taskId' => (string) $record->id,
            'version' => $record->version,
            'phase' => $phase,
            'assignment' => $this->assignment($assignment),
            'origin' => $view['origin'] ?? null,
            'serialCount' => $view['serial_count'] ?? null,
            'destination' => $destination === null ? null : ['id' => (string) $destination['id'], 'label' => $destination['label']],
            'reconciliation' => (int) $record->assignee_id === $actor->id ? $this->reconciliation($record, $step) : null,
        ]);
    }

    public function acquire(Request $request, int $task): JsonResponse
    {
        $this->actor($request);
        $key = $this->key($request->header('Idempotency-Key'), 422);
        $input = $this->input($request, ['version' => $this->versionRule()]);
        $receipt = $this->sessions->withLockedAssignmentContext($request, function (User $actor, string $session) use ($task, $key, $input): array {
            $record = $this->task($actor, $task, lock: true);
            $this->openPilot($record, lock: true);
            $this->commands->acquire($actor, $record->id, ['version' => $input['version'], 'operation_key' => $key], $session);

            return $this->receipt($this->event($record, $actor, $key, ['acquire']));
        });

        return response()->json($receipt);
    }

    public function renew(Request $request, int $task): JsonResponse
    {
        $this->actor($request);
        $input = $this->input($request, ['assignmentId' => ['required', 'string', 'regex:'.self::UUID]]);
        $assignment = $this->sessions->withLockedAssignmentContext($request, function (User $actor, string $session) use ($task, $input): array {
            $record = $this->task($actor, $task, lock: true);
            $this->openPilot($record, lock: true);

            return $this->assignment($this->commands->renew($actor, $record->id, $input['assignmentId'], $session));
        });

        return response()->json($assignment);
    }

    public function execute(Request $request, int $task): JsonResponse
    {
        $this->actor($request);
        $key = $this->key($request->header('Idempotency-Key'), 422);
        $input = $this->input($request, [
            'version' => $this->versionRule(),
            'assignmentId' => ['required', 'string', 'regex:'.self::UUID],
            'action' => ['required', Rule::in(array_keys(self::COMMANDS))],
            'destinationId' => ['required_if:body.action,issue,confirm', 'prohibited_unless:body.action,issue,confirm',
                'string', 'regex:/\A[1-9][0-9]{0,17}\z/'],
            'unit' => ['required_if:body.action,issue,confirm', 'prohibited_unless:body.action,issue,confirm',
                'string', 'regex:/\A'.LogisticUnit::CODE_PATTERN.'\z/'],
            'serials' => ['prohibited_unless:body.action,issue,confirm', 'array', 'list', 'max:5000'],
            'serials.*' => ['required', 'string', 'distinct:strict', 'max:120'],
            'location' => ['required_if:body.action,confirm', 'prohibited_unless:body.action,confirm', 'string', 'max:120'],
        ]);
        $receipt = $this->sessions->withLockedAssignmentContext($request, function (User $actor, string $session) use ($task, $key, $input): array {
            $record = $this->task($actor, $task, lock: true);
            $this->openPilot($record, lock: true);
            abort_unless((int) $record->assignee_id === $actor->id, 404);
            $assignment = $this->commands->assignment($record, $actor, $session);
            $action = $input['action'];
            if ($action !== 'close' || $record->status !== OperationalTask::CLOSED) {
                if ($assignment['status'] !== 'current' || $assignment['id'] !== $input['assignmentId']) {
                    throw new MobileProblem(409, 'putaway_assignment_unavailable');
                }
            }

            $command = self::COMMANDS[$action];
            $arguments = [
                'version' => $input['version'], 'assignment_id' => $input['assignmentId'],
                'operation_key' => $key, 'action' => $command,
            ];
            if (in_array($action, ['issue', 'confirm'], true)) {
                $arguments['step_id'] = $record->steps()->sole()->id;
                $arguments['putaway'] = [
                    'destination_id' => (int) $input['destinationId'], 'unit' => $input['unit'],
                    'serials' => $input['serials'] ?? [],
                ];
                if ($action === 'confirm') {
                    $arguments['putaway']['location'] = $input['location'];
                }
            }
            $this->commands->execute($actor, $record->id, $arguments, $session);

            return $this->receipt($this->event($record, $actor, $key, [$command]));
        });

        return response()->json($receipt);
    }

    public function operation(Request $request, int $task, string $key): JsonResponse
    {
        $actor = $this->actor($request);
        $record = $this->task($actor, $task);
        $receipt = $this->event($record, $actor, $this->key($key, 404), ['acquire', ...self::COMMANDS]);

        return response()->json($this->receipt($receipt));
    }

    private function actor(Request $request): User
    {
        abort_unless(config('mobile.putaway_confirm') === true && $this->pilot->enabled(), 404);
        $actor = $request->user();
        abort_unless($actor->hasRole(Role::ALMACEN) && $this->mobile->hasOperationalScope($actor), 403);

        return $actor;
    }

    private function task(User $actor, int $task, bool $lock = false): OperationalTask
    {
        abort_unless($actor->hasRole(Role::ALMACEN) && $this->mobile->hasOperationalScope($actor), 403);
        if ($lock) {
            $record = OperationalTask::query()->where('source_type', StockPutaway::SOURCE)->lockForUpdate()->findOrFail($task);
            $link = $this->link($record)->lockForUpdate()->first(['operational_task_id']);
            abort_unless($link !== null && $this->access->allows($actor, $record->client_id, $record->warehouse_id, lock: true), 404);

            return $record;
        }
        $record = $this->access->withinScopes(OperationalTask::query(), $actor, 'operational_tasks')
            ->where('source_type', StockPutaway::SOURCE)->findOrFail($task);
        abort_unless($this->link($record)->exists(), 404);

        return $record;
    }

    private function link(OperationalTask $task): Builder
    {
        return DB::table('stock_putaways')->where('operational_task_id', $task->id)
            ->whereNull('replenishment_destination_id');
    }

    private function openPilot(OperationalTask $task, bool $lock = false): void
    {
        abort_unless($this->pilot->canReadQueue($task->client_id, $task->warehouse_id), 404);
        if ($lock) {
            $client = Client::query()->whereKey($task->client_id)->where('active', true)->sharedLock()->first(['id']);
            $warehouse = Warehouse::query()->whereKey($task->warehouse_id)->where('client_id', $task->client_id)
                ->where('active', true)->sharedLock()->first(['id']);
            abort_unless($client !== null && $warehouse !== null, 404);
            $this->pilot->assertOpen($task->client_id, $task->warehouse_id);
        }
    }

    private function phase(OperationalTask $task, OperationalTaskStep $step, string $assignment): string
    {
        return match (true) {
            $task->status === OperationalTask::CLOSED => 'closed',
            $task->status === OperationalTask::PAUSED || $task->status === OperationalTask::INCIDENT => 'review_required',
            $assignment === 'busy' => 'busy',
            $step->status === OperationalTask::IN_PROGRESS && $assignment !== 'current' => 'review_required',
            $assignment !== 'current' => 'claim',
            $task->status === OperationalTask::PENDING => 'start',
            $step->status === OperationalTaskStep::CONFIRMED => 'confirmed',
            $step->status === OperationalTask::IN_PROGRESS => 'instructed',
            default => 'choose_destination',
        };
    }

    private function reconciliation(OperationalTask $task, OperationalTaskStep $step): ?array
    {
        $events = $task->events()->where('operational_task_step_id', $step->id);
        $last = (clone $events)->whereIn('action', ['start_step', 'confirm_step', 'reconcile_step'])->latest('id')->first();
        if ($last?->action !== 'reconcile_step') {
            return null;
        }
        $outcome = $last->result['reconciliation']['outcome'] ?? null;
        $instruction = $events->where('action', 'start_step')->where('id', '<', $last->id)->latest('id')->first();
        if ($instruction === null || ! in_array($outcome, ['origin', 'destination', 'unknown'], true)) {
            return null;
        }

        $movement = $outcome === 'destination' ? ($last->result['evidence']['id'] ?? null) : null;

        return [
            'outcome' => $outcome, 'instructionVersion' => (int) $instruction->result['version'],
            'version' => (int) $last->result['version'], 'movementId' => $movement === null ? null : (string) $movement,
            'recordedAt' => $last->created_at->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    private function event(OperationalTask $task, User $actor, string $key, array $actions): OperationalTaskEvent
    {
        return $task->events()->where('operation_key', $key)->where('actor_id', $actor->id)
            ->whereIn('action', $actions)->firstOrFail();
    }

    private function receipt(OperationalTaskEvent $event): array
    {
        $movement = $event->result['confirmation']['movement_id'] ?? null;

        return [
            'operationKey' => $event->operation_key, 'taskId' => (string) $event->operational_task_id,
            'action' => $event->action === 'acquire' ? 'acquire' : array_search($event->action, self::COMMANDS, true),
            'taskStatus' => $event->result['status'], 'version' => (int) $event->result['version'],
            'movementId' => $movement === null ? null : (string) $movement,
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

    private function input(Request $request, array $rules): array
    {
        abort_if(strlen($request->getContent()) > 700000, 413);
        abort_unless($request->isJson(), 422);
        $keys = array_filter(array_keys($rules), fn (string $key): bool => ! str_contains($key, '.'));
        $validation = ['body' => ['required', 'array:'.implode(',', $keys)]];
        foreach ($rules as $name => $rule) {
            $validation['body.'.$name] = $rule;
        }

        $body = $request->json()->all();
        abort_if(array_key_exists('version', $body) && ! is_int($body['version']), 422);

        return Validator::make(['body' => $body], $validation)->validate()['body'];
    }

    private function versionRule(): array
    {
        return ['required', 'integer', 'min:1', 'max:4294967294'];
    }

    private function key(?string $value, int $status): string
    {
        if ($value === null || preg_match(self::UUID, $value) !== 1) {
            throw new MobileProblem($status, $status === 404 ? 'not_found' : 'invalid_idempotency_key');
        }

        return $value;
    }
}
