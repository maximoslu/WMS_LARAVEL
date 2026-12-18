<?php

namespace App\Services\DailyOperations;

use App\Models\Client;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class BillingDocuments
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function register(Client $client, string $month, array $reference, string $pdf, User $actor): void
    {
        if (! str_starts_with($pdf, '%PDF-') || strlen($pdf) > 2 * 1024 * 1024) {
            throw ValidationException::withMessages(['pdf' => 'Adjunta el PDF externo original de hasta 2 MB.']);
        }
        try {
            DB::transaction(function () use ($client, $month, $reference, $pdf, $actor): void {
                Client::query()->lockForUpdate()->findOrFail($client->id);
                $period = $this->closedPeriod($client, $month);
                $snapshot = json_decode($period->snapshot, true, flags: JSON_THROW_ON_ERROR);
                $net = (int) $reference['net_cents'];
                $tax = (int) $reference['tax_cents'];
                $gross = (int) $reference['total_cents'];
                $paid = (int) $reference['paid_cents'];
                if ($net !== $snapshot['total'] || $net + $tax !== $gross || ($net >= 0 ? $tax < 0 : $tax > 0) || $paid > max(0, $gross)) {
                    throw ValidationException::withMessages(['net_cents' => 'La base debe cuadrar con la preliquidación. Revisa también impuestos, total y cobros.']);
                }
                $rectifies = ! empty($reference['rectifies'])
                    ? DB::table('billing_external_documents')->where('client_id', $client->id)->where('issued_on', '<=', $reference['issued_on'])
                        ->where('public_id', $reference['rectifies'])->firstOrFail()
                    : null;
                if ($net < 0 && $rectifies === null) {
                    throw ValidationException::withMessages(['rectifies' => 'Indica el documento original de esta rectificación.']);
                }
                $fields = [
                    'issuer' => $reference['issuer'], 'external_key' => $reference['external_key'],
                    'series' => $reference['series'], 'number' => $reference['number'], 'issued_on' => $reference['issued_on'],
                    'due_on' => $reference['due_on'] ?? null, 'net_cents' => $net, 'tax_cents' => $tax, 'total_cents' => $gross,
                    'paid_cents' => $paid, 'rectifies_id' => $rectifies?->id, 'pdf_hash' => hash('sha256', $pdf),
                ];
                $existing = DB::table('billing_external_documents')->where('billing_period_id', $period->id)->first(array_keys($fields));
                if ($existing) {
                    foreach ($fields as $field => $value) {
                        abort_unless((string) $existing->$field === (string) $value, 409, 'El período ya tiene otro documento conciliado.');
                    }

                    return;
                }
                $id = DB::table('billing_external_documents')->insertGetId($fields + [
                    'public_id' => (string) Str::uuid(), 'billing_period_id' => $period->id, 'client_id' => $client->id,
                    'pdf' => base64_encode($pdf), 'created_by' => $actor->id, 'created_at' => now(),
                ]);
                $this->audit->record('billing.external_reconciled', 'daily_operations', 'Documento del emisor externo conciliado.',
                    auditable: $client, user: $actor, clientId: $client->id,
                    metadata: ['document_id' => $id, 'period_id' => $period->id, 'external_key' => $reference['external_key']]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'El documento externo ya está conciliado.');
        }
    }

    public function share(Client $client, string $month, bool $isInvoice, bool $visible, User $actor): void
    {
        DB::transaction(function () use ($client, $month, $isInvoice, $visible, $actor): void {
            Client::query()->lockForUpdate()->findOrFail($client->id);
            $period = $this->closedPeriod($client, $month);
            $query = $isInvoice ? DB::table('billing_external_documents')->where('billing_period_id', $period->id)
                : DB::table('billing_periods')->where('id', $period->id);
            $row = $query->firstOrFail(['id', 'shared_at']);
            if (($row->shared_at !== null) === $visible) {
                return;
            }
            $query->update(['shared_at' => $visible ? now() : null]);
            $this->audit->record('billing.portal_visibility', 'daily_operations', 'Visibilidad de documento de facturación actualizada.',
                auditable: $client, user: $actor, clientId: $client->id,
                metadata: ['period_id' => $period->id, 'record_id' => $row->id, 'invoice' => $isInvoice, 'visible' => $visible]);
        }, 3);
    }

    public function closedPeriod(Client $client, string $month): object
    {
        return DB::table('billing_periods')->where('client_id', $client->id)->where('month', $month)
            ->whereNotNull('reviewed_at')->firstOrFail();
    }
}
