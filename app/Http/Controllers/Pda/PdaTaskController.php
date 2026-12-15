<?php

namespace App\Http\Controllers\Pda;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsReceiptLine;
use App\Models\OperationalTask;
use App\Models\OperationalTaskStep;
use App\Models\StockInventoryLocation;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\OperationalTasks\TaskOrigin;
use App\Services\Pda\PdaIdentity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PdaTaskController extends Controller
{
    public function __construct(
        private readonly PdaIdentity $identity,
        private readonly TaskCommands $commands,
        private readonly TaskOrigin $origins,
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

    public function index(Request $request): JsonResponse
    {
        $context = $this->identity->context($request);
        $tasks = OperationalTask::query()->where('client_id', $context['client_id'])->where('warehouse_id', $context['warehouse_id'])
            ->where('status', '<>', OperationalTask::CLOSED)
            ->where(fn (Builder $query) => $query->where('assignee_id', $context['user']->id)
                ->orWhere(fn (Builder $free) => $free->whereNull('assignee_id')->where('status', OperationalTask::PENDING)))
            ->orderBy('priority')->orderBy('created_at')->orderBy('id')
            ->paginate(24, ['id', 'kind', 'priority', 'status', 'version', 'source_type', 'source_id', 'assignee_id']);

        return $this->json($tasks->toArray());
    }

    public function show(Request $request, int $task): JsonResponse
    {
        $context = $this->identity->context($request);
        $record = $this->task($context, $task)->load('steps');
        $step = $record->nextStep();
        $identity = $this->commands->assignment($record, $context['user'], $context['session_hash']);

        return $this->json([
            'task' => $record->only(['id', 'kind', 'status', 'version', 'source_type', 'source_id']),
            'assignment' => $identity,
            'step' => $step === null ? null : $this->stepDetails($record, $step),
            'confirmed' => $record->steps->where('status', OperationalTaskStep::CONFIRMED)->count(),
            'total' => $record->steps->count(),
            'physical_uncertain' => $step?->kind === 'physical' && $step->status === OperationalTask::IN_PROGRESS,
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

    public function command(Request $request, int $task): JsonResponse
    {
        $data = $request->validate([
            'operation_key' => ['required', 'uuid'],
            'assignment_id' => ['required', 'uuid'],
            'version' => ['required', 'integer', 'min:1', 'max:4294967294'],
            'action' => ['required', Rule::in(['start', 'resume', 'start_step', 'confirm_step', 'incident', 'pause', 'release', 'close'])],
            'reason' => ['nullable', 'string', 'max:1000', 'required_if:action,incident,pause,release'],
            'step_id' => ['nullable', 'integer', 'min:1', 'required_if:action,start_step,confirm_step'],
            'evidence_id' => ['nullable', 'integer', 'min:1'],
            'code' => ['nullable', 'string', 'max:120', 'prohibited_unless:action,confirm_step'],
        ]);

        return $this->json(DB::transaction(function () use ($request, $task, $data): array {
            $context = $this->identity->context($request, lock: true);
            $record = $this->task($context, $task, lock: true);
            if (isset($data['code'])) {
                $code = trim($data['code'], " \t\r\n");
                $step = $record->steps()->findOrFail($data['step_id']);
                if (! $record->events()->where('operation_key', strtolower($data['operation_key']))->lockForUpdate()->first(['id'])) {
                    $details = $this->stepDetails($record, $step);
                    if (! in_array($code, $details['codes'], true)) {
                        throw ValidationException::withMessages(['code' => 'El código no coincide con la referencia o ubicación de este paso.']);
                    }
                }
                $data['reason'] = 'Código cotejado: '.$code;
            }

            return $this->commands->execute($context['user'], $task, $data, $context['session_hash']);
        }, 3));
    }

    private function task(array $context, int $id, bool $allowUnassigned = false, bool $lock = false): OperationalTask
    {
        return OperationalTask::query()->where('client_id', $context['client_id'])->where('warehouse_id', $context['warehouse_id'])
            ->where(fn (Builder $query) => $query->where('assignee_id', $context['user']->id)
                ->when($allowUnassigned, fn (Builder $owner) => $owner
                    ->orWhere(fn (Builder $free) => $free->whereNull('assignee_id')->where('status', OperationalTask::PENDING))))
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->findOrFail($id);
    }

    private function stepDetails(OperationalTask $task, OperationalTaskStep $step): array
    {
        $origin = $this->origins->resolve($task);
        $this->origins->validateStep($origin, $task, $step);
        $detail = [
            'id' => $step->id, 'instruction' => $step->instruction, 'kind' => $step->kind, 'status' => $step->status,
            'sku' => null, 'description' => null, 'quantity' => null, 'locations' => [], 'codes' => [],
            'evidence' => $this->origins->terminalEvidence($origin, $task, $step),
        ];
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
