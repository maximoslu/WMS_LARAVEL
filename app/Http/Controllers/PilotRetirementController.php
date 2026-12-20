<?php

namespace App\Http\Controllers;

use App\Services\Stock\PilotRetirement;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use JsonException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class PilotRetirementController extends Controller
{
    public function __construct(private readonly PilotRetirement $retirement) {}

    public function show(Request $request, int $client, int $warehouse)
    {
        return response()->view('shift-board.pilot-retirement', $this->retirement->overview($request->user(), $client, $warehouse))
            ->header('Cache-Control', 'private, no-store');
    }

    public function template(Request $request, int $client, int $warehouse)
    {
        return response()->json(['physical' => $this->retirement->countTemplate($request->user(), $client, $warehouse)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function event(Request $request, int $client, int $warehouse, string $key)
    {
        return response()->json($this->retirement->event($request->user(), $client, $warehouse, $key))
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, int $client, int $warehouse)
    {
        $input = $request->all();
        if (! $request->isJson()) {
            try {
                $payload = json_decode((string) $request->input('payload', '{}'), true, flags: JSON_THROW_ON_ERROR);
                $input += is_array($payload) ? $payload : [];
            } catch (JsonException) {
                throw ValidationException::withMessages(['payload' => 'El parte debe ser un objeto JSON válido.']);
            }
        }
        $command = validator($input, [
            'action' => ['required', Rule::in(array_keys(PilotRetirement::ROLES))],
            'operation_key' => ['required', 'uuid'],
            'retirement_id' => ['required_unless:action,request', 'nullable', 'integer', 'min:1'],
            'version' => ['required_unless:action,request', 'nullable', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:1000'],
        ])->validate();
        $specific = validator($input, match ($command['action']) {
            'request' => [
                'scope' => ['required', 'array', 'list', 'max:1000'],
                'scope.*' => ['required', 'array:location_id,role'],
                'scope.*.location_id' => ['required', 'integer', 'min:1', 'distinct'],
                'scope.*.role' => ['required', Rule::in(['origin', 'destination', 'both'])],
            ],
            'count' => [
                'counted_at' => ['required', 'date'],
                'part_reference' => ['required', 'string', 'max:250'],
                'physical' => ['required', 'array', 'list', 'max:1000'],
                'custody' => ['present', 'array', 'list', 'max:1000'],
                'custody.*' => ['required', 'array:batch_id,location_id,custodian,handover'],
                'custody.*.batch_id' => ['required', 'integer', 'min:1', 'distinct'],
                'custody.*.location_id' => ['required', 'integer', 'min:1'],
                'custody.*.custodian' => ['required', 'string', 'max:200'],
                'custody.*.handover' => ['required', 'string', 'max:500'],
            ],
            'authorize' => [
                'executor_id' => ['required', 'integer', 'min:1'],
                'starts_at' => ['required', 'date'],
                'ends_at' => ['required', 'date', 'after:starts_at'],
            ],
            'review', 'retire', 'reopen', 'incident', 'recover' => ['part_reference' => ['required', 'string', 'max:250']],
            default => [],
        })->validate();
        $data = Arr::except($command, ['action', 'operation_key']) + $specific;
        foreach (['retirement_id', 'version'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = (int) $data[$field];
            }
        }
        foreach (['scope' => ['location_id'], 'custody' => ['location_id', 'batch_id']] as $group => $fields) {
            if (isset($data[$group])) {
                foreach ($data[$group] as &$row) {
                    foreach ($fields as $field) {
                        $row[$field] = (int) $row[$field];
                    }
                }
                unset($row);
            }
        }

        try {
            $result = $this->retirement->execute($request->user(), $client, $warehouse,
                $command['action'], $command['operation_key'], $data);
        } catch (HttpExceptionInterface $error) {
            if ($request->expectsJson() || ! in_array($error->getStatusCode(), [409, 422], true)) {
                throw $error;
            }

            return back()->withInput()->withErrors(['retirement' => $error->getMessage()]);
        }
        if ($request->expectsJson()) {
            return response()->json($result, isset($result['rejected']) ? 409 : 200);
        }
        if (isset($result['rejected'])) {
            return to_route('putaway-retirement.show', [$client, $warehouse])->withErrors(['retirement' => $result['rejected']]);
        }

        return to_route('putaway-retirement.show', [$client, $warehouse])->with('retirement_receipt', $result['operation_key']);
    }
}
