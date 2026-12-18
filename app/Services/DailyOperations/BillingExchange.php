<?php

namespace App\Services\DailyOperations;

use App\Models\Client;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use JsonException;

final class BillingExchange
{
    private const EXPORT_FORMAT = 'maximo.billing-settlement.v1';

    private const RESPONSE_FORMAT = 'maximo.billing-reconciliation.v1';

    public function __construct(private readonly BillingDocuments $documents) {}

    public function export(Client $client, string $month): array
    {
        $period = $this->documents->closedPeriod($client, $month);
        $snapshot = json_decode($period->snapshot, true, flags: JSON_THROW_ON_ERROR);
        $lines = array_map(fn (array $row): array => [
            'date' => $row['date'],
            'service' => $row['service'],
            'source' => $row['source'],
            'reference' => $row['reference'],
            'unit' => $row['unit'],
            'measured_milli' => $row['measured'],
            'billable_milli' => $row['quantity'],
            'unit_price_1e4' => $row['price'],
            'surcharge_bps' => $row['surcharge'],
            'net_cents' => $row['cents'],
        ], $snapshot['rows']);

        return [
            'format' => self::EXPORT_FORMAT,
            'response_format' => self::RESPONSE_FORMAT,
            'exchange_id' => $this->exchangeId($period),
            'client_id' => $client->id,
            'client_code' => $client->code,
            'month' => substr($month, 0, 7),
            'currency' => 'EUR',
            'lines' => $lines,
            'net_cents' => $snapshot['total'],
        ];
    }

    public function import(Client $client, string $month, string $json, string $pdf, User $actor): void
    {
        try {
            $data = json_decode($json, true, 6, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['response' => 'La respuesta debe ser un JSON válido.']);
        }
        if (! is_array($data)) {
            throw ValidationException::withMessages(['response' => 'La respuesta debe contener un objeto JSON.']);
        }
        $data = Validator::make($data, [
            'format' => ['required', Rule::in([self::RESPONSE_FORMAT])],
            'exchange_id' => ['required', 'regex:/\A[a-f0-9]{64}\z/'],
            'currency' => ['required', Rule::in(['EUR'])],
            'issuer' => ['required', 'string', 'max:90'],
            'external_key' => ['required', 'string', 'max:100'],
            'series' => ['required', 'string', 'max:32'],
            'number' => ['required', 'string', 'max:48'],
            'issued_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:issued_on'],
            'rectifies' => ['nullable', 'uuid'],
            'paid_cents' => ['required', 'integer:strict', 'between:0,999999999999'],
            ...array_fill_keys(['net_cents', 'tax_cents', 'total_cents'], ['required', 'integer:strict', 'between:-999999999999,999999999999']),
        ])->validate();

        $period = $this->documents->closedPeriod($client, $month);
        if (! hash_equals($this->exchangeId($period), $data['exchange_id'])) {
            throw ValidationException::withMessages(['exchange_id' => 'La respuesta corresponde a otra preliquidación.']);
        }

        $this->documents->register($client, $month, $data, $pdf, $actor);
    }

    private function exchangeId(object $period): string
    {
        return hash('sha256', $period->client_id.'|'.$period->month.'|'.$period->snapshot);
    }
}
