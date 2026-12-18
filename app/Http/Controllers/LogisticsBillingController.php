<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Services\DailyOperations\BillingAmounts;
use App\Services\DailyOperations\BillingSources;
use App\Services\DailyOperations\LogisticsBilling;
use App\Support\WmsNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class LogisticsBillingController extends Controller
{
    public function __construct(private readonly LogisticsBilling $billing) {}

    public function index(Request $request)
    {
        $filter = $request->validate(['client_id' => ['nullable', 'integer', 'min:1'], 'month' => ['nullable', 'date_format:Y-m']]);
        $clients = $this->clients($request)->where(fn ($query) => $query->where('active', true)
            ->orWhereIn('id', DB::table('billing_periods')->select('client_id')))->orderBy('name')->get();
        $client = isset($filter['client_id']) ? $this->clients($request)->findOrFail($filter['client_id']) : $clients->first();
        $month = $filter['month'] ?? today()->subMonthNoOverflow()->format('Y-m');
        $services = DB::table('billing_services')->orderBy('id')->get();

        return response()->view('daily-operations.billing', [
            'clients' => $clients, 'client' => $client, 'month' => $month, 'units' => BillingSources::UNITS, 'services' => $services,
            'rateUnits' => BillingSources::SOURCE_UNITS,
            'catalogAdmin' => $request->user()->client_id === null,
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
            'period' => $client ? $this->billing->preview($client, $month.'-01') : null,
            'rates' => $client ? DB::table('billing_rates')->where('client_id', $client->id)
                ->orderBy('billing_service_id')->orderByDesc('valid_from')->get()->groupBy('billing_service_id') : collect(),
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
                    BillingAmounts::format($row['measured'], 3), BillingAmounts::format($row['quantity'], 3),
                    BillingAmounts::format($row['price'], 4), BillingAmounts::format($row['surcharge'], 2),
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
