<?php

namespace App\Http\Controllers;

use App\Models\LogisticUnit;
use App\Models\OperationalTask;
use App\Models\Role;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\PutawayPilot;
use App\Services\Stock\StockPutaway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class PutawayPilotController extends Controller
{
    public function __construct(
        private readonly TaskAccess $access,
        private readonly TaskCommands $commands,
        private readonly StockPutaway $putaway,
        private readonly PutawayPilot $pilot,
    ) {}

    public function task(Request $request, int $task): Response
    {
        $record = $this->record($request, $task);
        $instruction = $this->putaway->instruction($record);

        return response()->view('shift-board.putaway-task', [
            'task' => $record,
            'instruction' => $instruction,
            'history' => $record->events()->with('actor')->latest('id')->paginate(20),
            'canReconcile' => $instruction !== null && ! $record->hasActiveAssignment()
                && $record->steps->sole()->status === OperationalTask::IN_PROGRESS,
            'canClose' => $instruction === null && ! $record->hasActiveAssignment() && $record->status !== OperationalTask::CLOSED,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, int $task): RedirectResponse
    {
        $record = $this->record($request, $task);
        $data = $request->validate([
            'operation_key' => ['required', 'uuid'],
            'version' => ['required', 'integer', 'min:1', 'max:4294967294'],
            'outcome' => ['required', Rule::in(['origin', 'destination', 'unknown', 'close'])],
            'reason' => ['required', 'string', 'max:1000'],
            'unit' => ['nullable', 'required_if:outcome,origin,destination', 'regex:/^'.LogisticUnit::CODE_PATTERN.'$/D'],
            'location' => ['nullable', 'required_if:outcome,origin,destination', 'string', 'max:120'],
            'destination_id' => ['nullable', 'required_if:outcome,destination', 'integer', 'min:1'],
            'serials' => ['nullable', 'string', 'max:605000'],
        ]);
        $outcome = $data['outcome'];
        $command = Arr::only($data, ['operation_key', 'version', 'reason']);
        if ($outcome === 'close') {
            $command['action'] = 'close_putaway';
        } else {
            $command['action'] = 'reconcile_step';
            $command['step_id'] = $record->steps->sole()->id;
            $command['resolution'] = match ($outcome) {
                'origin' => 'not_executed',
                'destination' => 'confirmed',
                default => 'unknown',
            };
            if ($outcome !== 'unknown') {
                $serials = preg_split('/\R/u', $data['serials'] ?? '');
                $serials = array_values(array_filter(array_map('trim', $serials ?: []), fn (string $value): bool => $value !== ''));
                validator(['serials' => $serials], [
                    'serials' => ['array', 'max:5000'], 'serials.*' => ['string', 'max:120', 'distinct:strict'],
                ])->validate();
                $command['putaway'] = ['unit' => $data['unit'], 'location' => $data['location'], 'serials' => $serials];
                if ($outcome === 'destination') {
                    $command['putaway']['destination_id'] = (int) $data['destination_id'];
                }
            }
        }

        try {
            $receipt = $this->commands->execute($request->user(), $record->id, $command);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409) {
                throw $exception;
            }

            return to_route('putaway-admin.task', $task)->withErrors(['putaway' => $exception->getMessage()]);
        }

        return to_route('putaway-admin.task', $task)->with('putaway_status', isset($receipt['confirmation']['movement_id'])
            ? 'Traslado registrado. Comprobante #'.$receipt['confirmation']['movement_id'].'.'
            : match ($outcome) {
                'unknown' => 'Resultado desconocido registrado. La plaza sigue reservada.',
                'origin' => 'Unidad verificada en origen. Instrucción liberada sin traslado.',
                default => 'Tarea cerrada.',
            });
    }

    public function overview(Request $request, int $client, int $warehouse): Response
    {
        return response()->view('shift-board.putaway-pilot', [
            ...$this->pilot->overview($request->user(), $client, $warehouse), 'clientId' => $client,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function close(Request $request, int $client, int $warehouse): RedirectResponse
    {
        $data = $request->validate(['operation_key' => ['required', 'uuid'], 'reason' => ['required', 'string', 'max:1000']]);
        try {
            $this->pilot->close($request->user(), $client, $warehouse, Str::lower($data['operation_key']), $data['reason']);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409) {
                throw $exception;
            }

            return to_route('putaway-admin.pilot', [$client, $warehouse])->withErrors(['putaway' => $exception->getMessage()]);
        }

        return to_route('putaway-admin.pilot', [$client, $warehouse]);
    }

    private function record(Request $request, int $task): OperationalTask
    {
        abort_unless($this->pilot->enabled(), 404);
        $actor = $this->access->actor($request->user());
        abort_unless($actor->canAccessRole(Role::ADMINISTRACION), 403);

        return $this->access->visible($actor)->where('source_type', StockPutaway::SOURCE)->with('steps')->findOrFail($task);
    }
}
