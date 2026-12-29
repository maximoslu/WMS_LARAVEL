<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Services\DailyOperations\BillingSources;
use App\Support\OperationalTable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExecutedServiceReportController extends Controller
{
    private const PER_PAGE = 25;

    private const SERVICES = [
        'receipt' => 'Recepción',
        'storage' => 'Almacenaje medido',
        'picking' => 'Picking entregado',
        'packing' => 'Embalaje entregado',
        'dispatch' => 'Expedición',
    ];

    public function index(Request $request, BillingSources $sources): Response|StreamedResponse
    {
        $filter = $request->validate([
            'client_id' => ['nullable', 'integer', 'min:1'],
            'month' => ['nullable', 'date_format:Y-m'],
            'format' => ['nullable', 'in:csv'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $actor = $request->user();
        abort_unless($actor->active, 403);
        $scope = Client::query()->when($actor->client_id !== null, fn ($query) => $query->whereKey($actor->client_id));
        $client = isset($filter['client_id']) ? (clone $scope)->findOrFail($filter['client_id']) : null;
        $month = $filter['month'] ?? now('Europe/Madrid')->format('Y-m');
        $monthStart = $month.'-01';

        if (($filter['format'] ?? null) === 'csv') {
            abort_if($client === null, 404);
            $records = $this->csvRows($sources->operations($client->id, $monthStart, $monthStart), $client, $month);

            return OperationalTable::streamCsv(
                "servicios-ejecutados-{$client->id}-{$month}.csv",
                ['Cliente', 'Mes', 'Fecha de origen', 'Servicio', 'Unidad de servicio', 'Cantidad', 'Fuente', 'Referencia'],
                $records,
                fn (array $row) => $row,
            );
        }

        $page = $filter['page'] ?? 1;
        $start = ($page - 1) * self::PER_PAGE;
        $operations = $client === null ? [] : $sources->operations($client->id, $monthStart, $monthStart);
        $summary = [];
        $rows = [];
        $total = 0;
        foreach ($operations as [$kind, $source, $date, $reference, $measurements]) {
            $summary[$kind]['records'] = ($summary[$kind]['records'] ?? 0) + 1;
            foreach ($measurements as $unit => $quantity) {
                $summary[$kind]['units'][$unit] = ($summary[$kind]['units'][$unit] ?? 0) + $quantity;
            }
            if ($total >= $start && count($rows) < self::PER_PAGE) {
                $rows[] = compact('kind', 'source', 'date', 'reference', 'measurements');
            }
            $total++;
        }

        $records = new LengthAwarePaginator($rows, $total, self::PER_PAGE, $page, ['path' => $request->url()]);

        return response()->view('daily-operations.executed-services', [
            'clients' => $scope->orderBy('name')->get(['id', 'name', 'active']),
            'client' => $client,
            'month' => $month,
            'summary' => $summary,
            'services' => self::SERVICES,
            'units' => BillingSources::UNITS,
            'records' => $records->appends(['client_id' => $client?->id, 'month' => $month]),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function csvRows(iterable $operations, Client $client, string $month): iterable
    {
        foreach ($operations as [$kind, $source, $date, $reference, $measurements]) {
            foreach ($measurements as $unit => $quantity) {
                yield [$client->name, $month, $date, self::SERVICES[$kind], BillingSources::UNITS[$unit], $quantity, $source, $reference];
            }
        }
    }
}
