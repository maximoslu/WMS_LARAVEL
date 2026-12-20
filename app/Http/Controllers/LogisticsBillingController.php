<?php

namespace App\Http\Controllers;

use App\Models\BillingServiceWork;
use App\Models\Client;
use App\Services\DailyOperations\BillingAdjustments;
use App\Services\DailyOperations\BillingAmounts;
use App\Services\DailyOperations\BillingDocuments;
use App\Services\DailyOperations\BillingEstimate;
use App\Services\DailyOperations\BillingExchange;
use App\Services\DailyOperations\BillingIncidents;
use App\Services\DailyOperations\BillingSources;
use App\Services\DailyOperations\BillingWork;
use App\Services\DailyOperations\LogisticsBilling;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\WmsNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class LogisticsBillingController extends Controller
{
    public function __construct(private readonly LogisticsBilling $billing) {}

    public function index(Request $request, TaskAccess $access)
    {
        $filter = $request->validate(['client_id' => ['nullable', 'integer', 'min:1'], 'month' => ['nullable', 'date_format:Y-m']]);
        [$clients, $client, $month] = $this->screenScope($request, $filter);
        $services = DB::table('billing_services')->orderBy('id')->get();
        $period = $client ? $this->billing->preview($client, $month.'-01') : null;
        $storedPeriod = $client && $period['closed'] ? DB::table('billing_periods')->where('client_id', $client->id)
            ->where('month', $month.'-01')->first(['id', 'shared_at']) : null;
        $external = $storedPeriod ? DB::table('billing_external_documents')->where('billing_period_id', $storedPeriod->id)
            ->first(['public_id', 'issuer', 'series', 'number', 'total_cents', 'paid_cents', 'shared_at']) : null;
        $actor = $request->user();
        $warehouses = $client ? DB::table('warehouses')->where('active', true)
            ->where(fn ($query) => $query->whereNull('client_id')->orWhere('client_id', $client->id))->orderBy('name')->get()
            ->filter(fn ($row) => $access->allows($actor, $client->id, $row->id)) : collect();
        $works = $client ? DB::table('billing_service_works as w')->join('operational_tasks as t', 't.source_id', '=', 'w.id')
            ->where('t.source_type', BillingServiceWork::SOURCE)->where('w.client_id', $client->id)
            ->whereIn('w.warehouse_id', $warehouses->pluck('id'))->orderByDesc('w.id')->limit(40)
            ->get(['w.id', 'w.reference', 'w.warehouse_id', 't.id as task_id', 't.status', 't.closed_at']) : collect();
        $workCharges = $client ? DB::table('billing_operations')->where('client_id', $client->id)
            ->whereIn('source_key', $works->map(fn ($work) => 'work:'.$work->id))->pluck('id', 'source_key') : collect();

        return response()->view('daily-operations.billing', [
            'clients' => $clients, 'client' => $client, 'month' => $month, 'units' => BillingSources::UNITS, 'services' => $services,
            'rateUnits' => BillingSources::SOURCE_UNITS,
            'catalogAdmin' => $request->user()->client_id === null,
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
            'period' => $period, 'storedPeriod' => $storedPeriod, 'external' => $external,
            'warehouses' => $warehouses, 'works' => $works, 'workCharges' => $workCharges,
            'rates' => $client ? DB::table('billing_rates')->where('client_id', $client->id)
                ->orderBy('billing_service_id')->orderByDesc('valid_from')->get()->groupBy('billing_service_id') : collect(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function incidents(Request $request, BillingIncidents $incidents)
    {
        $filter = $request->validate([
            'client_id' => ['nullable', 'integer', 'min:1'], 'month' => ['nullable', 'date_format:Y-m'],
            'kind' => ['nullable', Rule::in(array_keys(BillingIncidents::KINDS))], 'format' => ['nullable', 'in:csv'],
        ]);
        [$clients, $client, $month] = $this->screenScope($request, $filter);
        $actor = $request->user();
        $report = $client ? $incidents->read($client, $month, $actor) : ['closed' => false, 'captured' => false, 'rows' => collect()];
        $kind = $filter['kind'] ?? null;
        $rows = $kind ? $report['rows']->where('kind', $kind)->values() : $report['rows'];
        $kinds = BillingIncidents::KINDS;

        if (($filter['format'] ?? null) === 'csv') {
            abort_unless($client, 404);

            return response()->streamDownload(function () use ($client, $month, $rows, $kinds): void {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['Cliente ID', 'Período', 'Fecha', 'Tipo', 'Servicio', 'Referencia', 'Nave', 'Incidencia', 'Importe de borrador EUR'], ';', '"', '');
                foreach ($rows as $row) {
                    fputcsv($out, [
                        $client->id, $month, $row['date'], $kinds[$row['kind']], $this->csvText($row['service']),
                        $this->csvText($row['reference']), $this->csvText($row['warehouse'] ?? ''), $row['detail'],
                        $row['cents'] === null ? '' : BillingAmounts::format($row['cents'], 2),
                    ], ';', '"', '');
                }
                fclose($out);
            }, "incidencias-preliquidacion-{$client->id}-{$month}.csv", ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
        }

        $page = LengthAwarePaginator::resolveCurrentPage();
        $results = new LengthAwarePaginator(
            $rows->forPage($page, 25)->map(fn ($row) => $row + ['origin_url' => $incidents->origin($client, $actor, $row)]),
            $rows->count(), 25, $page, ['path' => $request->url()],
        );
        $results->appends(array_filter(['client_id' => $client?->id, 'month' => $month, 'kind' => $kind]));

        return response()->view('daily-operations.billing-incidents', [
            'clients' => $clients, 'client' => $client, 'month' => $month, 'kind' => $kind, 'kinds' => $kinds,
            'rows' => $results, 'closed' => $report['closed'], 'captured' => $report['captured'], 'units' => BillingSources::UNITS,
            'counts' => $report['rows']->countBy('kind'), 'navigationSections' => WmsNavigation::sectionsForUser($actor),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function refresh(Request $request): RedirectResponse
    {
        [$client, $month] = $this->selection($request);
        $this->billing->refresh($client, $month.'-01', $request->user());

        return $this->backToPeriod($client, $month, 'Actividad conciliada con los documentos del período.');
    }

    public function close(Request $request): RedirectResponse
    {
        [$client, $month] = $this->selection($request);
        $data = $request->validate(['review_key' => ['required', 'regex:/\A[a-f0-9]{64}\z/'], 'review_note' => ['required', 'string', 'max:1000']]);
        $this->billing->close($client, $month.'-01', $data['review_key'], $data['review_note'], $request->user());

        return $this->backToPeriod($client, $month, 'Preliquidación consolidada para revisión de facturación.');
    }

    public function addService(Request $request): RedirectResponse
    {
        abort_unless($request->user()->client_id === null, 403);
        [$client, $month] = $this->selection($request);
        $data = $request->validate([
            'code' => ['required', 'regex:/\A[A-Z0-9_-]{2,32}\z/', 'unique:billing_services,code'],
            'name' => ['required', 'string', 'max:120'], 'unit' => ['required', Rule::in(array_keys(BillingSources::UNITS))],
        ]);
        DB::table('billing_services')->insert($data + ['source' => 'extra']);

        return $this->backToPeriod($client, $month, 'Servicio adicional incorporado al catálogo.');
    }

    public function addRate(Request $request): RedirectResponse
    {
        [$client, $month] = $this->selection($request);
        $data = $request->validate([
            'service_id' => ['required', 'integer', 'min:1'],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'unit' => ['required', Rule::in(array_keys(BillingSources::UNITS))],
            'price' => ['required', 'string', 'max:12'], 'minimum' => ['required', 'string', 'max:12'],
            'round_step' => ['required', 'string', 'max:12'], 'surcharge' => ['required', 'string', 'max:12'],
        ]);
        $service = DB::table('billing_services')->where('id', $data['service_id'])->firstOrFail();
        $this->billing->addRate($client, $service, $data, $request->user());

        return $this->backToPeriod($client, $month, 'Tarifa versionada guardada.');
    }

    public function addExtra(Request $request): RedirectResponse
    {
        [$client, $month] = $this->selection($request);
        $data = $request->validate([
            'service_id' => ['required', 'integer', 'min:1'],
            'performed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'operation_key' => ['required', 'uuid'], 'quantity' => ['required', 'string', 'max:12'],
            'reference' => ['required', 'string', 'max:160'], 'evidence' => ['required', 'string', 'max:1000'],
            'daily_line_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $service = DB::table('billing_services')->where('id', $data['service_id'])->where('source', 'extra')->firstOrFail();
        $this->billing->addExtra($client, $service, $data, $request->user());

        return $this->backToPeriod($client, Carbon::parse($data['performed_on'])->format('Y-m'), 'Servicio adicional registrado.');
    }

    public function correctDraft(Request $request): RedirectResponse
    {
        [$client, $month] = $this->selection($request);
        $data = $request->validate([
            'operation_id' => ['required', 'integer', 'min:1'], 'operation_key' => ['required', 'uuid'],
            'quantity' => ['required', 'string', 'max:12'], 'expected_quantity' => ['required', 'string', 'max:12'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $this->billing->correctDraft($client, $month.'-01', $data, $request->user());

        return $this->backToPeriod($client, $month, 'Cargo manual corregido con auditoría.');
    }

    public function adjust(Request $request, BillingAdjustments $adjustments): RedirectResponse
    {
        [$client, $month] = $this->selection($request);
        $data = $request->validate([
            'operation_id' => ['required', 'integer', 'min:1'], 'operation_key' => ['required', 'uuid'],
            'quantity' => ['required', 'string', 'max:12'], 'expected_amount' => ['required', 'string', 'max:12'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $data['expected_cents'] = BillingAmounts::parse($data['expected_amount'], 2, 'expected_amount');
        $adjustments->register($client, $month.'-01', $data, $request->user());

        return $this->backToPeriod($client, $month, 'Ajuste registrado. Se conserva el período original.');
    }

    public function external(Request $request, BillingDocuments $documents): RedirectResponse
    {
        [$client, $month] = $this->selection($request);
        $data = $request->validate([
            'issuer' => ['required', 'string', 'max:90'], 'external_key' => ['required', 'string', 'max:100'],
            'series' => ['required', 'string', 'max:32'], 'number' => ['required', 'string', 'max:48'],
            'issued_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:issued_on'],
            'rectifies' => ['nullable', 'uuid'], 'pdf' => ['required', 'file', 'mimetypes:application/pdf', 'max:2048'],
            ...array_fill_keys(['net', 'tax', 'total', 'paid'], ['required', 'string', 'max:12']),
        ]);
        foreach (['net', 'tax', 'total', 'paid'] as $field) {
            $value = $data[$field];
            $negative = $field !== 'paid' && str_starts_with($value, '-');
            $data[$field.'_cents'] = BillingAmounts::parse($negative ? substr($value, 1) : $value, 2, $field) * ($negative ? -1 : 1);
        }
        $documents->register($client, $month.'-01', $data, $request->file('pdf')->get(), $request->user());

        return $this->backToPeriod($client, $month, 'Documento externo conciliado.');
    }

    public function share(Request $request, BillingDocuments $documents): RedirectResponse
    {
        [$client, $month] = $this->selection($request);
        $data = $request->validate(['document' => ['required', Rule::in(['period', 'invoice'])], 'visible' => ['required', 'boolean']]);
        $documents->share($client, $month.'-01', $data['document'] === 'invoice', $request->boolean('visible'), $request->user());

        return $this->backToPeriod($client, $month, 'Visibilidad de portal actualizada.');
    }

    public function createWork(Request $request, BillingWork $work): RedirectResponse
    {
        [$client, $month] = $this->selection($request);
        $data = $request->validate([
            'service_id' => ['required', 'integer', 'min:1'], 'warehouse_id' => ['required', 'integer', 'min:1'],
            'operation_key' => ['required', 'uuid'], 'reference' => ['required', 'string', 'max:160'],
            'instruction' => ['required', 'string', 'max:240'],
        ]);
        $work->create($client, $data, $request->user());

        return $this->backToPeriod($client, $month, 'Tarea creada en el panel operativo.');
    }

    public function approveWork(Request $request, int $id, BillingWork $work): RedirectResponse
    {
        [$client, $month] = $this->selection($request);
        $data = $request->validate([
            'quantity' => ['required', 'string', 'max:12'], 'evidence' => ['required', 'string', 'max:1000'],
            'return_to_incidents' => ['sometimes', 'boolean'],
        ]);
        $work->approve($client, $id, $data, $request->user());

        if ($request->boolean('return_to_incidents')) {
            return to_route('logistics-billing.incidents', ['client_id' => $client->id, 'month' => $month, 'kind' => 'work_review'])
                ->with('status', 'Ejecución revisada y registrada para facturación.');
        }

        return $this->backToPeriod($client, $month, 'Ejecución revisada y registrada para facturación.');
    }

    public function simulate(Request $request, BillingEstimate $estimate): RedirectResponse
    {
        [$client, $month] = $this->selection($request);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'], 'service_code' => ['required', 'regex:/\A[A-Z0-9_-]{2,32}\z/'],
            'unit' => ['required', Rule::in(array_keys(BillingSources::UNITS))], 'quantity' => ['required', 'string', 'max:12'],
        ]);
        $quote = $estimate->calculate($client, $data['date'], [[
            'service_code' => $data['service_code'], 'unit' => $data['unit'],
            'quantity_milli' => BillingAmounts::parse($data['quantity'], 3, 'quantity'),
        ]]);

        return to_route('logistics-billing.index', ['client_id' => $client->id, 'month' => $month])
            ->withFragment('simular-tarifa')
            ->with('billing_simulation', [
                'client' => $client->id, 'month' => $month, 'quantity' => $data['quantity'], 'quote' => $quote,
            ]);
    }

    public function exchange(Request $request, BillingExchange $exchange): StreamedResponse
    {
        [$client, $month] = $this->selection($request);

        return $this->downloadExchange($exchange->export($client, $month.'-01'), "intercambio-{$client->id}-{$month}.json");
    }

    public function exchangeStatus(Request $request, BillingExchange $exchange): StreamedResponse
    {
        [$client, $month] = $this->selection($request);

        return $this->downloadExchange($exchange->status($client, $month.'-01'), "conciliacion-{$client->id}-{$month}.json");
    }

    public function importPayment(Request $request, BillingExchange $exchange): RedirectResponse
    {
        [$client, $month] = $this->selection($request);
        $request->validate(['response' => ['required', 'file', 'max:64']]);
        $exchange->importPayment($client, $month.'-01', $request->file('response')->get(), $request->user());

        return $this->backToPeriod($client, $month, 'Cobro acumulado del emisor conciliado.');
    }

    public function importExchange(Request $request, BillingExchange $exchange): RedirectResponse
    {
        [$client, $month] = $this->selection($request);
        $request->validate([
            'response' => ['required', 'file', 'max:64'],
            'pdf' => ['required', 'file', 'mimetypes:application/pdf', 'max:2048'],
        ]);
        $exchange->import($client, $month.'-01', $request->file('response')->get(), $request->file('pdf')->get(), $request->user());

        return $this->backToPeriod($client, $month, 'Respuesta externa conciliada.');
    }

    private function downloadExchange(array $payload, string $filename): StreamedResponse
    {
        return response()->streamDownload(static function () use ($payload): void {
            echo json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        }, $filename, ['Content-Type' => 'application/json', 'Cache-Control' => 'private, no-store']);
    }

    public function export(Request $request): StreamedResponse
    {
        [$client, $month] = $this->selection($request);
        $period = $this->billing->preview($client, $month.'-01');
        abort_unless($period['closed'], 409, 'Consolida la preliquidación antes de exportarla.');

        return response()->streamDownload(function () use ($client, $month, $period): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Cliente ID', 'Período', 'Fecha', 'Servicio', 'Origen', 'Referencia', 'Unidad', 'Cantidad medida',
                'Cantidad facturable', 'Tarifa EUR', 'Recargo %', 'Importe EUR'], ';', '"', '');
            foreach ($period['rows'] as $row) {
                fputcsv($out, [$client->id, $month, $row['date'], $this->csvText($row['service']),
                    $row['source'], $this->csvText($row['reference']), BillingSources::UNITS[$row['unit']],
                    $row['measured'] === null ? '' : BillingAmounts::format($row['measured'], 3), $row['quantity'] === null ? '' : BillingAmounts::format($row['quantity'], 3),
                    $row['price'] === null ? '' : BillingAmounts::format($row['price'], 4), $row['surcharge'] === null ? '' : BillingAmounts::format($row['surcharge'], 2),
                    BillingAmounts::format($row['cents'], 2)], ';', '"', '');
            }
            fputcsv($out, [$client->id, $month, '', 'Total preliquidación', '', '', '', '', '', '', '', BillingAmounts::format($period['total'], 2)], ';', '"', '');
            fclose($out);
        }, "preliquidacion-{$client->id}-{$month}.csv", ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function clients(Request $request)
    {
        return Client::query()->when($request->user()->client_id !== null, fn ($query) => $query->whereKey($request->user()->client_id));
    }

    private function screenScope(Request $request, array $filter): array
    {
        $clients = $this->clients($request)->where(fn ($query) => $query->where('active', true)
            ->orWhereIn('id', DB::table('billing_periods')->select('client_id')))->orderBy('name')->get();
        $client = isset($filter['client_id']) ? $this->clients($request)->findOrFail($filter['client_id']) : $clients->first();

        return [$clients, $client, $filter['month'] ?? today()->subMonthNoOverflow()->format('Y-m')];
    }

    private function selection(Request $request): array
    {
        $data = $request->validate(['client_id' => ['required', 'integer', 'min:1'], 'month' => ['required', 'date_format:Y-m']]);

        return [$this->clients($request)->findOrFail($data['client_id']), $data['month']];
    }

    private function backToPeriod(Client $client, string $month, string $message): RedirectResponse
    {
        return to_route('logistics-billing.index', ['client_id' => $client->id, 'month' => $month])->with('status', $message);
    }

    private function csvText(string $value): string
    {
        return preg_match('/\A[\s\x00-\x1f]*[=+@-]/', $value) || preg_match('/\A[\t\r\n]/', $value) ? "'".$value : $value;
    }
}
