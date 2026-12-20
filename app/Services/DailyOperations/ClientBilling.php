<?php

namespace App\Services\DailyOperations;

use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ClientBilling
{
    public function __construct(private readonly BillingEstimate $estimate) {}

    public static function allows(User $actor): bool
    {
        return (! EnsureClientPortalSelfService::pilotMode() || EnsureClientPortalSelfService::allowsClient($actor->client))
            && (bool) config('wms.client_billing_enabled') && $actor->active && $actor->hasRole(Role::CLIENTE)
            && (bool) $actor->client?->active
            && ($actor->portal_permissions === null || in_array('billing', (array) $actor->portal_permissions, true));
    }

    public function liquidations(User $actor): array
    {
        $client = $this->client($actor);

        return DB::table('billing_periods')->where('client_id', $client->id)->whereNotNull('shared_at')->whereNotNull('reviewed_at')
            ->orderByDesc('month')->limit(36)->get(['month', 'reviewed_at', 'snapshot'])
            ->map(fn ($period) => $this->periodSummary($period))->all();
    }

    public function liquidation(User $actor, string $month): array
    {
        $client = $this->client($actor);
        $period = DB::table('billing_periods')->where('client_id', $client->id)->where('month', $month.'-01')
            ->whereNotNull('shared_at')->whereNotNull('reviewed_at')->firstOrFail();

        return $this->periodSummary($period) + ['rows' => collect($this->snapshot($period)['rows'])->map(fn ($row) => [
            'date' => $row['date'], 'service' => $row['service'], 'unit' => $row['unit'],
            'quantity_milli' => $row['quantity'], 'cents' => $row['cents'],
        ])->all()];
    }

    public function invoices(User $actor): array
    {
        return DB::table('billing_external_documents as d')->join('billing_periods as p', 'p.id', '=', 'd.billing_period_id')
            ->leftJoin('billing_external_documents as parent', 'parent.id', '=', 'd.rectifies_id')
            ->where('d.client_id', $this->client($actor)->id)->whereNotNull('d.shared_at')->orderByDesc('d.issued_on')->orderByDesc('d.id')
            ->limit(100)->get(['d.public_id', 'p.month', 'd.series', 'd.number', 'd.issued_on', 'd.net_cents', 'd.tax_cents',
                'd.total_cents', 'd.paid_cents', 'd.due_on', 'parent.series as parent_series', 'parent.number as parent_number'])
            ->map(function ($row): array {
                $result = (array) $row;
                unset($result['parent_series'], $result['parent_number']);

                return array_replace($result, ['month' => substr($row->month, 0, 7), 'currency' => 'EUR',
                    'rectifies' => $row->parent_number === null ? null : $row->parent_series.'/'.$row->parent_number]);
            })->all();
    }

    public function invoicePdf(User $actor, string $publicId): StreamedResponse
    {
        $invoice = DB::table('billing_external_documents')->where('client_id', $this->client($actor)->id)
            ->where('public_id', $publicId)->whereNotNull('shared_at')->firstOrFail(['public_id', 'pdf']);

        return response()->streamDownload(static function () use ($invoice): void {
            echo base64_decode($invoice->pdf, true);
        }, 'factura-'.$invoice->public_id.'.pdf', ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function estimate(User $actor, string $date, array $items): array
    {
        return $this->estimate->calculate($this->client($actor), $date, $items);
    }

    public function services(User $actor): array
    {
        return $this->estimate->services($this->client($actor));
    }

    private function client(User $actor): Client
    {
        abort_unless(self::allows($actor), 403);

        return $actor->client;
    }

    private function periodSummary(object $period): array
    {
        return ['month' => substr($period->month, 0, 7), 'total_cents' => $this->snapshot($period)['total'],
            'currency' => 'EUR', 'reviewed_at' => $period->reviewed_at];
    }

    private function snapshot(object $period): array
    {
        return json_decode($period->snapshot, true, flags: JSON_THROW_ON_ERROR);
    }
}
