<?php

namespace App\Services\DailyOperations;

use App\Models\Client;
use Illuminate\Support\Facades\DB;

final class BillingEstimate
{
    public function calculate(Client $client, string $date, array $items): array
    {
        $versions = DB::table('billing_rates as r')->join('billing_services as s', 's.id', '=', 'r.billing_service_id')
            ->where('r.client_id', $client->id)->where('r.valid_from', '<=', $date)
            ->whereIn('s.code', array_column($items, 'service_code'))->orderByDesc('r.valid_from')
            ->get(['r.*', 's.code'])->groupBy('code');
        $rows = [];
        foreach ($items as $item) {
            $rate = $versions->get($item['service_code'])?->first();
            $issue = match (true) {
                $rate === null => 'Sin tarifa vigente',
                $rate->unit !== $item['unit'] => 'Unidad distinta de la tarifa vigente',
                ! is_int($item['quantity_milli']) || $item['quantity_milli'] < 1
                    || $item['quantity_milli'] > BillingAmounts::MAX_QUANTITY => 'Cantidad fuera de rango',
                default => null,
            };
            $charge = $issue === null ? BillingAmounts::charge($item['quantity_milli'], $rate) : null;
            $rows[] = [
                'service_code' => $item['service_code'], 'unit' => $item['unit'], 'quantity_milli' => $item['quantity_milli'],
                'quantity' => $charge['quantity'] ?? null, 'cents' => $charge['cents'] ?? null,
                'price_ticks' => $issue === null ? (int) $rate->price_ticks : null, 'issue' => $issue,
            ];
        }
        $complete = $rows !== [] && array_filter(array_column($rows, 'issue')) === [];

        return ['currency' => 'EUR', 'date' => $date, 'rows' => $rows, 'complete' => $complete,
            'total_cents' => $complete ? array_sum(array_column($rows, 'cents')) : null];
    }

    public function services(Client $client): array
    {
        return DB::table('billing_services as s')->join('billing_rates as r', 's.id', '=', 'r.billing_service_id')
            ->where('r.client_id', $client->id)->orderBy('s.name')->distinct()->get(['s.code', 's.name'])
            ->map(fn ($row) => (array) $row)->all();
    }
}
