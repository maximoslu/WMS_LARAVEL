<?php

namespace App\Services\Executive;

use App\Models\Client;
use App\Services\DailyOperations\LogisticsBilling;
use Illuminate\Support\Facades\DB;

final class ExecutiveFinance
{
    public function __construct(private readonly LogisticsBilling $billing) {}

    public function report(ExecutiveScope $scope): array
    {
        if ($scope->warehouseId !== null) {
            return ['available' => false, 'periods' => [], 'clients' => [], 'services' => [], 'months' => []];
        }

        $periods = $scope->client(DB::table('billing_periods as p'), 'p.client_id')
            ->leftJoin('billing_external_documents as d', fn ($join) => $join->on('d.billing_period_id', '=', 'p.id')
                ->on('d.client_id', '=', 'p.client_id'))
            ->join('clients as c', 'c.id', '=', 'p.client_id')
            ->where('p.month', '>=', $scope->from->toDateString())->where('p.month', '<', $scope->until->toDateString())
            ->orderBy('p.month')->orderBy('c.name')->get(['p.id', 'p.month', 'p.client_id', 'c.name as client_name', 'p.snapshot', 'p.reviewed_at',
                'd.id as document_id', 'd.net_cents', 'd.total_cents', 'd.paid_cents', 'd.issued_on', 'd.series', 'd.number']);
        $clientsById = Client::query()->whereIn('id', $periods->pluck('client_id'))->get()->keyBy('id');
        $rows = [];
        $services = [];

        foreach ($periods as $period) {
            $snapshot = $period->reviewed_at === null
                ? $this->billing->preview($clientsById[$period->client_id], $period->month)
                : json_decode($period->snapshot, true, flags: JSON_THROW_ON_ERROR);
            $draft = $period->reviewed_at === null;
            $mismatch = $period->document_id !== null && (int) $period->net_cents !== (int) $snapshot['total'];
            $state = match (true) {
                $mismatch => 'mismatch',
                $draft => 'draft',
                $period->document_id === null => 'unbilled',
                default => 'invoiced',
            };
            $hasPricedRows = array_filter(array_column($snapshot['rows'], 'cents'), fn ($cents) => $cents !== null) !== [];
            $netCents = match (true) {
                $state === 'invoiced' => (int) $period->net_cents,
                $mismatch, $draft && ! $hasPricedRows => null,
                default => (int) $snapshot['total'],
            };
            $rows[] = [
                'client' => (int) $period->client_id, 'name' => $period->client_name, 'month' => substr($period->month, 0, 7),
                'state' => $state, 'net_cents' => $netCents,
                'mismatch' => $mismatch,
                'paid_cents' => $mismatch || $period->paid_cents === null ? null : (int) $period->paid_cents,
                'issue_count' => (int) $snapshot['issues'], 'missing_days' => count($snapshot['missing_days']),
                'services' => count($snapshot['rows']), 'reference' => $period->document_id ? $period->series.'/'.$period->number : null,
                'issued_on' => $period->issued_on,
            ];
            foreach ($snapshot['rows'] as $row) {
                if ($row['cents'] === null || $mismatch) {
                    continue;
                }
                $name = $row['service'];
                $services[$name] ??= ['service' => $name, 'invoiced' => null, 'unbilled' => null, 'draft' => null];
                $services[$name][$state] = ($services[$name][$state] ?? 0) + (int) $row['cents'];
            }
        }

        ksort($services, SORT_NATURAL | SORT_FLAG_CASE);
        $months = collect($scope->months())->mapWithKeys(fn (string $month) => [
            $month => $this->totals(array_values(array_filter($rows, fn ($row) => $row['month'] === $month))),
        ])->all();
        $byClient = collect($rows)->groupBy('client')->map(fn ($group) => [
            'client' => $group->first()['client'], 'name' => $group->first()['name'],
        ] + $this->totals($group->all()))->values()->all();

        return ['available' => true, 'periods' => $rows, 'clients' => $byClient, 'services' => array_values($services), 'months' => $months]
            + $this->totals($rows);
    }

    private function totals(array $rows): array
    {
        $totals = ['invoiced' => null, 'unbilled' => null, 'draft' => null, 'paid' => null, 'issue_count' => 0, 'missing_days' => 0,
            'period_count' => count($rows), 'unbilled_services' => 0, 'mismatches' => 0];
        foreach ($rows as $row) {
            if ($row['net_cents'] !== null) {
                $totals[$row['state']] = ($totals[$row['state']] ?? 0) + $row['net_cents'];
            }
            if ($row['paid_cents'] !== null) {
                $totals['paid'] = ($totals['paid'] ?? 0) + $row['paid_cents'];
            }
            $totals['issue_count'] += $row['issue_count'];
            $totals['mismatches'] += (int) $row['mismatch'];
            $totals['missing_days'] += $row['missing_days'];
            if (in_array($row['state'], ['draft', 'unbilled'], true)) {
                $totals['unbilled_services'] += $row['services'];
            }
        }

        return $totals;
    }
}
