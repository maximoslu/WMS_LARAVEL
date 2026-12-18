<?php

namespace App\Services\DailyOperations;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class BillingDocuments
{
    private const PAYMENT_EVENT = 'billing.external_payment_reconciled';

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
                $existing = DB::table('billing_external_documents')->where('billing_period_id', $period->id)->first(['id', ...array_keys($fields)]);
                if ($existing) {
                    $firstPayment = $this->paymentEvents($client, (int) $existing->id)->oldest('id')->first(['old_values']);
                    $existing->paid_cents = $firstPayment?->old_values['paid_cents'] ?? $existing->paid_cents;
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

    public function reconciliationState(Client $client, object $period): ?array
    {
        return DB::transaction(function () use ($client, $period): ?array {
            $document = DB::table('billing_external_documents')->where('billing_period_id', $period->id)
                ->where('client_id', $client->id)->first([
                    'id', 'public_id', 'issuer', 'external_key', 'series', 'number', 'issued_on',
                    'net_cents', 'tax_cents', 'total_cents', 'paid_cents', 'pdf_hash',
                ]);
            if ($document === null) {
                return null;
            }

            return [
                'document_id' => $document->public_id, 'issuer' => $document->issuer, 'external_key' => $document->external_key,
                'series' => $document->series, 'number' => $document->number, 'issued_on' => $document->issued_on,
                'net_cents' => (int) $document->net_cents, 'tax_cents' => (int) $document->tax_cents,
                'total_cents' => (int) $document->total_cents, 'paid_cents' => (int) $document->paid_cents, 'pdf_sha256' => $document->pdf_hash,
                'payment_revision' => $this->paymentEvents($client, (int) $document->id)->latest('id')->value('correlation_id'),
            ];
        });
    }

    public function recordPayment(Client $client, object $period, array $update, User $actor): void
    {
        DB::transaction(function () use ($client, $period, $update, $actor): void {
            Client::query()->lockForUpdate()->findOrFail($client->id);
            $document = DB::table('billing_external_documents')->where('billing_period_id', $period->id)
                ->where('client_id', $client->id)->where('public_id', $update['document_id'])
                ->firstOrFail(['id', 'issued_on', 'net_cents', 'tax_cents', 'total_cents', 'paid_cents']);
            $net = json_decode($period->snapshot, true, flags: JSON_THROW_ON_ERROR)['total'];
            abort_unless((int) $document->net_cents === $net && $net + (int) $document->tax_cents === (int) $document->total_cents,
                409, 'El documento tiene diferencias pendientes de conciliación.');
            $metadata = [
                'document_id' => (int) $document->id, 'previous_operation_id' => $update['previous_operation_id'],
                'reference' => $update['reference'], 'observed_on' => $update['observed_on'],
            ];
            $key = strtolower($update['operation_id']);
            $old = ['paid_cents' => $update['expected_paid_cents']];
            $new = ['paid_cents' => $update['paid_cents']];
            $previous = AuditLog::query()->where('client_id', $client->id)->where('event', self::PAYMENT_EVENT)
                ->where('correlation_id', $key)->first();
            if ($previous) {
                $storedMetadata = $previous->metadata ?? [];
                ksort($storedMetadata);
                ksort($metadata);
                abort_unless($storedMetadata === $metadata && $previous->old_values === $old && $previous->new_values === $new,
                    409, 'Este UUID ya identifica otra actualización de cobro.');

                return;
            }

            $latest = $this->paymentEvents($client, (int) $document->id)->latest('id')->first(['correlation_id', 'metadata']);
            abort_unless($latest?->correlation_id === $update['previous_operation_id'] && (int) $document->paid_cents === $old['paid_cents'],
                409, 'El cobro informado cambió. Descarga el estado actualizado antes de reenviar.');
            if ($new['paid_cents'] > max(0, (int) $document->total_cents) || $new['paid_cents'] === $old['paid_cents']) {
                throw ValidationException::withMessages(['paid_cents' => 'Indica un acumulado distinto al actual y comprendido entre cero y el total del documento.']);
            }
            if ($update['observed_on'] < ($latest?->metadata['observed_on'] ?? $document->issued_on)) {
                throw ValidationException::withMessages(['observed_on' => 'La fecha no puede ser anterior a la emisión o a la última observación registrada.']);
            }

            DB::table('billing_external_documents')->where('id', $document->id)->update($new);
            $this->audit->record(self::PAYMENT_EVENT, 'daily_operations', 'Actualizado el cobro acumulado informado por el emisor externo.',
                auditable: $client, user: $actor, clientId: $client->id, oldValues: $old, newValues: $new,
                metadata: $metadata, correlationId: $key);
        }, 3);
    }

    private function paymentEvents(Client $client, int $documentId): Builder
    {
        return AuditLog::query()->where('client_id', $client->id)->where('event', self::PAYMENT_EVENT)
            ->where('metadata->document_id', $documentId);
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
