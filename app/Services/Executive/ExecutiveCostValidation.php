<?php

namespace App\Services\Executive;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use JsonException;

final class ExecutiveCostValidation
{
    public const FORMAT = 'maximo.cost-to-serve.v1';

    public function inspect(ExecutiveScope $scope, string $json): array
    {
        try {
            $payload = json_decode($json, true, 6, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['costs' => 'Adjunta un fichero JSON de costes válido.']);
        }

        $data = Validator::make(['costs' => $payload], [
            'costs' => ['required', 'array:format,client_id,month,currency,source_reference,allocation_basis,lines'],
            'costs.format' => ['required', Rule::in([self::FORMAT])],
            'costs.client_id' => ['required', 'integer:strict', 'min:1'],
            'costs.month' => ['required', 'date_format:Y-m'],
            'costs.currency' => ['required', Rule::in(['EUR'])],
            'costs.source_reference' => ['required', 'string', 'max:160'],
            'costs.allocation_basis' => ['required', 'string', 'max:240'],
            'costs.lines' => ['required', 'array', 'list', 'min:1', 'max:200'],
            'costs.lines.*' => ['required', 'array:source_line,activity,cost_cents'],
            'costs.lines.*.source_line' => ['required', 'string', 'max:80', 'distinct:strict'],
            'costs.lines.*.activity' => ['required', 'string', 'max:120'],
            'costs.lines.*.cost_cents' => ['required', 'integer:strict', 'between:0,999999999999'],
        ])->validate()['costs'];

        if ($data['client_id'] !== $scope->clientId || $data['month'] !== $scope->from->format('Y-m')) {
            throw ValidationException::withMessages(['costs' => 'El fichero debe corresponder al cliente y mes seleccionados.']);
        }

        return $data + ['total_cents' => array_sum(array_column($data['lines'], 'cost_cents'))];
    }
}
