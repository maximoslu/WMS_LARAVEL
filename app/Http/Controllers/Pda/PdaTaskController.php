<?php

namespace App\Http\Controllers\Pda;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\GuidedPickingLine;
use App\Models\OperationalTask;
use App\Models\OperationalTaskStep;
use App\Models\StockInventoryLocation;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\OperationalTasks\TaskOrigin;
use App\Services\Pda\PdaConfirmation;
use App\Services\Pda\PdaIdentity;
use App\Services\Pda\PdaReceipt;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\GuidedPickingQueue;
use App\Services\Stock\PickingWaves;
use App\Services\Stock\StockPutaway;
use App\Support\Stock\LotNormalizer;
use App\Support\WmsLineType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PdaTaskController extends Controller
{
    public function __construct(
        private readonly PdaIdentity $identity,
        private readonly TaskCommands $commands,
        private readonly TaskOrigin $origins,
        private readonly PdaConfirmation $confirmations,
        private readonly PdaReceipt $receipts,
        private readonly StockPutaway $putaway,
    ) {}

    public function page(): View
    {
        return view('pda.terminal');
    }

    public function session(Request $request): JsonResponse
    {
        $context = $this->identity->context($request);

        return $this->json([
            'operator_id' => $context['user']->id,
            'device_id' => $context['device']->id,
            'client_id' => $context['client_id'],
            'warehouse_id' => $context['warehouse_id'],
            'operator' => $context['user']->name,

            'device' => $context['device']->label,
            'client' => Client::query()->whereKey($context['client_id'])->value('name'),
            'warehouse' => Warehouse::query()->whereKey($context['warehouse_id'])->value('name'),
        ]);
    }

    public function index(Request $request, GuidedPickingQueue $queue): JsonResponse
    {
        $context = $this->identity->context($request);
        $picking = GuidedPicking::enabled();
        $filter = $request->input('queue', 'all');
        $shiftFilters = ['pending', 'assigned', 'running', 'completed'];
        abort_unless(in_array($filter, ['all', 'exceptions', ...$shiftFilters], true) || ($picking && $filter === 'picking'), 404);
        $at = now()->startOfSecond();
        $scope = OperationalTask::query()->where('operational_tasks.client_id', $context['client_id'])
            ->where('operational_tasks.warehouse_id', $context['warehouse_id'])
            ->when(! $this->putaway->enabled(), fn (Builder $query) => $query->where('operational_tasks.source_type', '<>', StockPutaway::SOURCE))
            ->when(! $picking, fn (Builder $query) => $query->where('operational_tasks.source_type', '<>', GuidedPicking::SOURCE));
        $actor = $context['user']->id;
        if ($context['user']->isWarehouseOperator()) {
            $scope->where('operational_tasks.assignee_id', $actor);
        }
        $today = now('Europe/Madrid')->startOfDay();
        $shift = [
            'pending' => (clone $scope)->whereNull('operational_tasks.assignee_id')->where('operational_tasks.status', OperationalTask::PENDING),
            'assigned' => (clone $scope)->where('operational_tasks.assignee_id', $actor)->where('operational_tasks.status', OperationalTask::PENDING),
            'running' => (clone $scope)->where('operational_tasks.assignee_id', $actor)->whereIn('operational_tasks.status', [OperationalTask::IN_PROGRESS, OperationalTask::PAUSED]),
            'completed' => (clone $scope)->where('operational_tasks.assignee_id', $actor)->where('operational_tasks.status', OperationalTask::CLOSED)
                ->where('operational_tasks.closed_at', '>=', $today->copy()->utc())
                ->where('operational_tasks.closed_at', '<', $today->copy()->addDay()->utc()),
        ];
        $tasks = isset($shift[$filter]) ? clone $shift[$filter] : (clone $scope)
            ->when($filter === 'picking', fn (Builder $query) => $query->where('operational_tasks.source_type', GuidedPicking::SOURCE))
            ->when($filter === 'exceptions', fn (Builder $query) => $query->where(fn (Builder $exceptions) => $exceptions
                ->where('operational_tasks.status', OperationalTask::INCIDENT)
                ->orWhere(fn (Builder $expired) => $expired->whereNotNull('operational_tasks.assignment_id')
                    ->where('operational_tasks.assignment_expires_at', '<=', $at))))
            ->where('operational_tasks.status', '<>', OperationalTask::CLOSED)
            ->where(fn (Builder $query) => $query->where('operational_tasks.assignee_id', $context['user']->id)
                ->orWhere(fn (Builder $free) => $free->whereNull('operational_tasks.assignee_id')->where('operational_tasks.status', OperationalTask::PENDING)));
        $columns = ['operational_tasks.id', 'operational_tasks.kind', 'operational_tasks.priority', 'operational_tasks.status',
            'operational_tasks.version', 'operational_tasks.source_type', 'operational_tasks.source_id', 'operational_tasks.assignee_id'];
        $tasks->select($columns)
            ->selectRaw('CASE WHEN operational_tasks.assignment_id IS NOT NULL AND operational_tasks.assignment_expires_at <= ? THEN 1 ELSE 0 END AS assignment_expired', [$at])
            ->orderBy('operational_tasks.priority');

        $next = (clone $shift['pending'])->select($columns)->orderBy('operational_tasks.priority');
        if ($picking) {
            $queue->byLocation($queue->withNextLocation($next, $context['client_id'], $context['warehouse_id'], 'operational_tasks'));
        }
        $extra = [
            'shift' => array_map(fn (Builder $query) => $query->count(), $shift),
            'next_task' => $next->orderBy('operational_tasks.created_at')->orderBy('operational_tasks.id')->first(),
            'resume_task' => (clone $shift['running'])->select($columns)
                ->orderByRaw('CASE WHEN operational_tasks.status = ? THEN 0 ELSE 1 END', [OperationalTask::IN_PROGRESS])
                ->orderByDesc('operational_tasks.updated_at')->orderByDesc('operational_tasks.id')->first()
                ?? (clone $shift['assigned'])->select($columns)->orderBy('operational_tasks.priority')->orderBy('operational_tasks.id')->first(),
        ];
        if ($picking) {
            $queue->byLocation($queue->withNextLocation($tasks, $context['client_id'], $context['warehouse_id'], 'operational_tasks'));
            $extra['picking_workload'] = $queue->workload($context['client_id'], $context['warehouse_id'], $context['user']->id)
                ->get($context['user']->id, ['tasks' => 0, 'units' => 0, 'at_risk' => 0]);
        }

        return $this->json($tasks->orderBy('operational_tasks.created_at')->orderBy('operational_tasks.id')->paginate(24)->toArray() + $extra);
    }

    public function show(Request $request, int $task): JsonResponse
    {
        $context = $this->identity->context($request);
        $record = $this->task($context, $task)->load('steps');
        $closed = $record->status === OperationalTask::CLOSED;
        $closedPutaway = $record->source_type === StockPutaway::SOURCE && $closed;
        $step = $closed ? null : $record->nextStep();
        $identity = $this->commands->assignment($record, $context['user'], $context['session_hash']);

        return $this->json([
            'task' => $record->only(['id', 'kind', 'status', 'version', 'source_type', 'source_id']),
            'warehouse' => Warehouse::query()->whereKey($record->warehouse_id)->value('name'),
            'assignment' => $identity,
            'wave' => app(PickingWaves::class)->instruction($record, $step),
            'step' => $step === null ? null : $this->stepDetails($record, $step, $context['user'], $identity['status'] === 'current'),
            'confirmed' => $record->steps->where('status', OperationalTaskStep::CONFIRMED)->count(),
            'total' => $record->steps->count(),
            'physical_uncertain' => $step?->kind === 'physical' && $step->status === OperationalTask::IN_PROGRESS,
            'picking_has_cargo' => $step === null && $record->source_type === GuidedPicking::SOURCE
                ? GuidedPickingLine::query()->whereHas('picking', fn ($query) => $query->where('operational_task_id', $record->id))
                    ->where('picked_units', '>', 0)->exists() : null,
            'closure_outcome' => $closedPutaway ? $record->events()->where('action', 'close_putaway')->latest('id')->first()?->result['closure'] : null,
        ]);
    }

    public function acquire(Request $request, int $task): JsonResponse
    {
        $data = $request->validate([
            'operation_key' => ['required', 'uuid'],
            'version' => ['required', 'integer', 'min:1', 'max:4294967294'],
        ]);

        return $this->json(DB::transaction(function () use ($request, $task, $data): array {
            $context = $this->identity->context($request, lock: true);
            $this->task($context, $task, allowUnassigned: true);

            return $this->commands->acquire($context['user'], $task, $data, $context['session_hash']);
        }, 3));
    }

    public function renew(Request $request, int $task): JsonResponse
    {
        $data = $request->validate(['assignment_id' => ['required', 'uuid']]);

        return $this->json(DB::transaction(function () use ($request, $task, $data): array {
            $context = $this->identity->context($request, lock: true);
            $this->task($context, $task);

            return ['assignment' => $this->commands->renew($context['user'], $task, $data['assignment_id'], $context['session_hash'])];
        }, 3));
    }

    public function wave(Request $request, int $task, PickingWaves $waves): JsonResponse
    {
        $data = $request->validate([
            'operation_key' => ['required', 'uuid'],
            'assignment_id' => ['required', 'uuid'],
            'version' => ['required', 'integer', 'min:1', 'max:4294967294'],
            'tote' => ['required', 'string', 'max:48'],
            'location' => ['required', 'string', 'max:120'],
            'order_reference' => ['nullable', 'string', 'max:120'],
        ]);

        return $this->json(DB::transaction(function () use ($request, $task, $data, $waves): array {
            $context = $this->identity->context($request, lock: true);
            $record = $this->task($context, $task, lock: true);

            return $waves->record($record, $context['user'], $context['session_hash'], $data);
        }, 3));
    }

    public function receiptDestinations(Request $request, int $task): JsonResponse
    {
        $data = $request->validate([
            'line_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['required', 'integer', 'min:1', 'max:4294967294'],
            'physical_pallet_count' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
        ]);
        $context = $this->identity->context($request);
        $record = $this->task($context, $task)->load('steps');
        $assignment = $this->commands->assignment($record, $context['user'], $context['session_hash']);
        $step = $record->nextStep();
        abort_unless($assignment['status'] === 'current' && $record->status === OperationalTask::IN_PROGRESS
            && $step?->status === OperationalTask::IN_PROGRESS, 409, 'Recupera la asignación y el paso de recepción vigente.');
        $origin = $this->origins->resolve($record);
        abort_unless($origin instanceof GoodsReceipt && $this->receipts->guided($origin, $step), 404);

        return $this->json([
            'recommendations' => $this->receipts->recommend($context['user'], $origin, $record, $step, (int) $data['line_id'], (int) $data['quantity'],
                isset($data['physical_pallet_count']) ? (int) $data['physical_pallet_count'] : null),
        ]);
    }

    public function command(Request $request, int $task): JsonResponse
    {
        $data = $request->validate([
            'operation_key' => ['required', 'uuid'],
            'assignment_id' => ['required', 'uuid'],
            'version' => ['required', 'integer', 'min:1', 'max:4294967294'],
            'action' => ['required', Rule::in(['start', 'resume', 'start_step', 'confirm_step', 'review_receipt', 'incident', 'pause', 'release', 'close'])],
            'reason' => ['nullable', 'string', 'max:1000', 'required_if:action,incident,pause,release'],
            'step_id' => ['nullable', 'integer', 'min:1', 'required_if:action,start_step,confirm_step,review_receipt'],
            'evidence_id' => ['nullable', 'integer', 'min:1'],
            'code' => ['nullable', 'string', 'max:120', 'prohibited_unless:action,confirm_step'],
            'observations' => ['prohibited_unless:action,confirm_step', 'array:article,location,lot,quantity_units,logistic_unit,serials,shortage'],
            'observations.article' => ['sometimes', 'required', 'string', 'max:120'],
            'observations.location' => ['sometimes', 'required', 'string', 'max:120'],
            'observations.lot' => ['sometimes', 'required', 'string', 'max:120'],
            'observations.quantity_units' => ['sometimes', 'required', 'integer', 'min:0', 'max:4294967294'],
            'observations.shortage' => ['sometimes', 'required', 'string', 'max:1000'],
            'observations.serials' => ['sometimes', 'array', 'list', 'max:5000'],
            'observations.serials.*' => ['required', 'string', 'max:120', 'distinct:strict'],
            'observations.logistic_unit' => ['sometimes', 'required', 'string', 'max:120'],
            'receipt_lines' => ['prohibited_unless:action,confirm_step,review_receipt', 'sometimes', 'required', 'array', 'list'],
            'receipt_lines.*' => ['required', 'array:id,article,quantity,lot,expiry,best_before,serials,condition,location_code,physical_pallet_count'],
            'receipt_lines.*.physical_pallet_count' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'receipt_lines.*.location_code' => ['nullable', 'string', 'max:120'],
            'receipt_lines.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'receipt_lines.*.article' => ['required', 'string', 'max:120'],
            'receipt_lines.*.quantity' => ['required', 'integer', 'min:1', 'max:4294967294'],
            'receipt_lines.*.lot' => ['nullable', 'string', 'max:120'],
            'receipt_lines.*.expiry' => ['nullable', 'date_format:Y-m-d'],
            'receipt_lines.*.best_before' => ['nullable', 'date_format:Y-m-d'],
            'receipt_lines.*.serials' => ['sometimes', 'array', 'list'],
            'receipt_lines.*.serials.*' => ['required', 'string', 'max:120'],
            'receipt_lines.*.condition' => ['required', Rule::in(['intact', 'damaged'])],
            ...StockPutaway::intentRules('start_step,confirm_step'),
        ]);

        $code = $data['code'] ?? null;
        $observations = $data['observations'] ?? [];
        if (isset($observations['quantity_units'])) {
            $observations['quantity_units'] = (int) $observations['quantity_units'];
        }
        if (isset($observations['serials'])) {
            sort($observations['serials'], SORT_STRING);
        }
        ksort($observations);
        $data['observations'] = $observations;
        if (isset($data['receipt_lines'])) {
            $data['receipt_lines'] = collect($data['receipt_lines'])->sortBy('id')->values()->map(function (array $line): array {
                $line['id'] = (int) $line['id'];
                $line['quantity'] = (int) $line['quantity'];
                if (isset($line['physical_pallet_count'])) {
                    $line['physical_pallet_count'] = (int) $line['physical_pallet_count'];
                }
                ksort($line);

                return $line;
            })->all();
        }
        if ($code !== null) {
            $data['reason'] = 'Código cotejado: '.$code;
        }

        return $this->json(DB::transaction(function () use ($request, $task, $data, $code, $observations): array {
            $context = $this->identity->context($request, lock: true);
            $record = $this->task($context, $task, lock: true);
            if ($record->source_type === GuidedPicking::SOURCE && $data['action'] === 'confirm_step') {
                abort_unless($code === null && ! isset($data['receipt_lines']) && ! isset($data['evidence_id']), 422);
            } else {
                abort_if(isset($observations['shortage']) || isset($observations['serials']) || ($observations['quantity_units'] ?? 1) === 0, 422);
            }
            $validate = in_array($data['action'], ['confirm_step', 'review_receipt'], true)
                ? function (Model $origin, OperationalTask $task, OperationalTaskStep $step, ?int $evidenceId) use ($context, $data, $code, $observations): array {
                    if ($origin instanceof GoodsReceipt && $this->receipts->guided($origin, $step)) {
                        abort_unless(isset($data['receipt_lines']) && $evidenceId === null && $code === null && $observations === [],
                            422, 'Revisa la mercancía y confirma todas las líneas de la recepción.');

                        return $this->receipts->record($context['user'], $origin, $task, $step, $data['receipt_lines'], $data['action'] === 'confirm_step');
                    }
                    abort_if(isset($data['receipt_lines']) || $data['action'] === 'review_receipt', 409, 'El albarán ya no está disponible para recepción guiada.');

                    return $this->confirmations->validate($origin, $task, $step, $evidenceId, $code, $observations);
                }
            : null;

            return $this->commands->execute($context['user'], $task, $data, $context['session_hash'], $validate);
        }, 3));
    }

    public function damage(Request $request, int $task): JsonResponse
    {
        $data = $request->validate([
            'operation_key' => ['required', 'uuid'],
            'assignment_id' => ['required', 'uuid'],
            'version' => ['required', 'integer', 'min:1', 'max:4294967294'],
            'line_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['required', 'integer', 'min:1', 'max:4294967294'],
            'reason' => ['required', 'string', 'max:1000'],
            'evidence' => ['required', 'file', 'mimes:jpeg,png,pdf', 'max:10240'],
        ]);

        return $this->json(DB::transaction(function () use ($request, $task, $data): array {
            $context = $this->identity->context($request, lock: true);
            $record = $this->task($context, $task, lock: true)->load('steps');
            $assignment = $this->commands->assignment($record, $context['user'], $context['session_hash']);
            $step = $record->nextStep();
            abort_unless($assignment['id'] === strtolower($data['assignment_id'])
                && $record->version === (int) $data['version'] && $record->status === OperationalTask::IN_PROGRESS
                && $step?->status === OperationalTask::IN_PROGRESS, 409, 'Recupera la asignación y el paso físico vigente.');
            $origin = $this->origins->resolve($record);
            abort_unless($origin instanceof GoodsReceipt && $this->receipts->guided($origin, $step), 409);

            $case = $this->receipts->recordDamage($context['user'], $origin, $record, $data, $request->file('evidence'));

            return ['line_id' => $case->goods_receipt_line_id, 'quantity_units' => $case->quantity_units, 'status' => $case->status];
        }));
    }

    public function receipt(Request $request, int $task, string $operation): JsonResponse
    {
        return $this->json(DB::transaction(function () use ($request, $task, $operation): array {
            $context = $this->identity->context($request, lock: true);
            $record = $this->task($context, $task, allowUnassigned: true, lock: true);
            $event = $record->events()->where('operation_key', strtolower($operation))->where('actor_id', $context['user']->id)
                ->whereIn('action', ['acquire', 'confirm_step', 'start_step', 'review_receipt'])->lockForUpdate()->first();

            return ['receipt' => $event?->result] + ($event?->action === 'acquire' ? ['action' => 'acquire'] : []);
        }, 3));
    }

    private function task(array $context, int $id, bool $allowUnassigned = false, bool $lock = false): OperationalTask
    {
        return OperationalTask::query()->where('client_id', $context['client_id'])->where('warehouse_id', $context['warehouse_id'])
            ->when(! $this->putaway->enabled(), fn (Builder $query) => $query->where('source_type', '<>', StockPutaway::SOURCE))
            ->when(! GuidedPicking::enabled(), fn (Builder $query) => $query->where('source_type', '<>', GuidedPicking::SOURCE))
            ->where(fn (Builder $query) => $query->where('assignee_id', $context['user']->id)
                ->when($allowUnassigned && ! $context['user']->isWarehouseOperator(), fn (Builder $owner) => $owner
                    ->orWhere(fn (Builder $free) => $free->whereNull('assignee_id')->where('status', OperationalTask::PENDING))))
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->findOrFail($id);
    }

    private function stepDetails(OperationalTask $task, OperationalTaskStep $step, User $actor, bool $current): array
    {
        $origin = $this->origins->resolve($task);
        $this->origins->validateStep($origin, $task, $step);
        if ($task->source_type === GuidedPicking::SOURCE) {
            $line = app(GuidedPicking::class)->step($task, $step);
            $plan = $line->plan;

            return [
                'id' => $step->id, 'instruction' => $step->instruction, 'kind' => $step->kind, 'status' => $step->status,
                'sku' => $plan['sku'], 'description' => $plan['description'],
                'quantity' => $line->planned_units.' uds. · '.WmsLineType::label($plan['mode']),
                'locations' => isset($plan['location_label']) ? [[
                    'location' => $this->locationLabel($plan['location'] ?? null, $plan['location_label']), 'lot' => $plan['lot'],
                ]] : [],
                'codes' => [], 'evidence' => [], 'picking' => [
                    'planned_units' => $line->planned_units, 'booked' => $line->stock_reservation_id !== null,
                    'logistic_unit' => $plan['logistic_unit'] ?? null, 'serials' => ! empty($plan['serials']),
                    'fast_label' => $line->canConfirmByLabel(),
                    'placement_notice' => ($plan['pending_placement'] ?? false) ? StockPallet::PENDING_PLACEMENT_NOTICE : null,
                    'lot' => ($plan['lot'] ?? LotNormalizer::NO_LOT) !== LotNormalizer::NO_LOT,
                ],
            ];
        }

        $detail = [
            'id' => $step->id, 'instruction' => $step->instruction, 'kind' => $step->kind, 'status' => $step->status,
            'sku' => null, 'description' => null, 'quantity' => null, 'locations' => [], 'codes' => [],
            'evidence' => $this->origins->terminalEvidence($origin, $task, $step), 'automatic_evidence' => false,
        ];
        if ($task->source_type === StockPutaway::SOURCE && $current) {
            $detail['putaway'] = $this->putaway->view($task);

            return $detail;
        }
        if ($step->source_ref === null) {
            return $detail;
        }
        if ($task->source_type === 'inventory') {
            $line = StockInventoryLocation::query()->findOrFail($step->source_ref);
            $detail['locations'] = [['location' => $this->locationLabel($line->location_code, $line->location_label)]];
            $detail['codes'] = array_values(array_filter([$line->location_code]));

            return $detail;
        }

        $line = $origin->lines()->with('item.codes')->findOrFail($step->source_ref);
        $detail['sku'] = $line->sku ?? $line->item?->sku;
        $detail['description'] = $line->description ?? $line->item?->description;
        if ($line instanceof GoodsDispatchLine) {
            $detail['automatic_evidence'] = $step->kind === 'physical' && $line->automatic_unit_allocation;
            $line->loadMissing(['stockPallet.location', 'allocations.stockPallet.location']);
            $detail['quantity'] = $line->requestedQuantityLabel();
            $locations = $line->allocations->isEmpty()
                ? collect([$line->stockPallet?->location?->code])
                : $line->allocations->map(fn ($allocation) => $allocation->stockPallet?->location?->code);
            $detail['locations'] = $line->pickingLocationSummaries()->map(function (array $row, int $index) use ($locations): array {
                $row['location'] = $this->locationLabel($locations->get($index), $row['location']);

                return $row;
            })->all();
        } elseif ($line instanceof GoodsReceiptLine) {
            if ($current && $origin instanceof GoodsReceipt && $this->receipts->guided($origin, $step)) {
                $detail['receipt'] = $this->receipts->details($actor, $origin, $task);
            }
            $detail['quantity'] = number_format($line->quantity_units, 0, ',', '.').' uds.';
            if ($line->location !== null) {
                $detail['locations'] = [['location' => $this->locationLabel($line->location->code, $line->location->displayLabel()), 'lot' => $line->lot]];
            }
            $locations = collect([$line->location?->code]);
        }

        $detail['codes'] = collect([$detail['sku']])
            ->concat($line->item?->codes->where('client_id', $task->client_id)->pluck('value') ?? [])
            ->concat($locations)->filter(fn ($value) => is_string($value) && $value !== '')->unique()->values()->all();

        return $detail;
    }

    private function locationLabel(?string $code, ?string $label): string
    {
        return implode(' · ', array_unique(array_filter([$code, $label])));
    }

    private function json(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }
}
