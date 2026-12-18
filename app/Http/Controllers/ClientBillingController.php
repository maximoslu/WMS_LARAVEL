<?php

namespace App\Http\Controllers;

use App\Services\DailyOperations\BillingAmounts;
use App\Services\DailyOperations\BillingSources;
use App\Services\DailyOperations\ClientBilling;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ClientBillingController extends Controller
{
    public function __construct(private readonly ClientBilling $billing) {}

    public function index(Request $request)
    {
        return $this->screen($request);
    }

    public function liquidation(Request $request, string $month)
    {
        validator(['month' => $month], ['month' => ['date_format:Y-m']])->validate();

        return $this->screen($request, $this->billing->liquidation($request->user(), $month));
    }

    public function estimate(Request $request)
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*' => ['array:service_code,unit,quantity'],
            'items.*.service_code' => ['nullable', 'required_with:items.*.quantity', 'regex:/\A[A-Z0-9_-]{2,32}\z/'],
            'items.*.unit' => ['required_with:items.*.service_code', Rule::in(array_keys(BillingSources::UNITS))],
            'items.*.quantity' => ['nullable', 'required_with:items.*.service_code', 'string', 'max:12'],
        ]);
        $items = array_values(array_map(fn ($item) => [
            'service_code' => $item['service_code'], 'unit' => $item['unit'],
            'quantity_milli' => BillingAmounts::parse($item['quantity'], 3, 'items'),
        ], array_filter($data['items'], fn ($item) => ! empty($item['service_code']))));

        return $this->screen($request, quote: $this->billing->estimate($request->user(), $data['date'], $items));
    }

    public function pdf(Request $request, string $publicId): StreamedResponse
    {
        return $this->billing->invoicePdf($request->user(), $publicId);
    }

    private function screen(Request $request, ?array $selected = null, ?array $quote = null)
    {
        $actor = $request->user();

        return response()->view('client.portal.billing', [
            'liquidations' => $this->billing->liquidations($actor), 'invoices' => $this->billing->invoices($actor),
            'services' => $this->billing->services($actor), 'units' => BillingSources::UNITS, 'selected' => $selected, 'quote' => $quote,
        ])->header('Cache-Control', 'private, no-store');
    }
}
