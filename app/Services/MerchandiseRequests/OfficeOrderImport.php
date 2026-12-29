<?php

namespace App\Services\MerchandiseRequests;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\MerchandiseRequest;
use App\Models\User;
use App\Services\ClientPortal\OrderWorkbook;
use Illuminate\Support\Facades\DB;

final class OfficeOrderImport
{
    public function __construct(
        private readonly OrderWorkbook $workbook,
        private readonly MerchandiseRequestCreationService $creation,
    ) {}

    public function inspect(Client $client, array $rows): array
    {
        $normalized = [];
        foreach ($rows as $number => $row) {
            $normalized[$number] = [
                ...$row,
                'reference' => mb_strtoupper($row['reference']),
                'type' => mb_strtolower($row['type']),
                'formatError' => collect($row)->contains(fn ($value) => str_starts_with($value, '='))
                    ? 'Sustituye la fórmula por el valor correspondiente.'
                    : null,
            ];
        }

        $preview = $this->workbook->inspect($client->id, $normalized, matchAlternateCodes: true, includeBoxes: true);
        $recipients = $client->deliveryRecipients()->get()->groupBy(fn ($recipient) => mb_strtoupper(trim($recipient->name)));
        $groups = collect($normalized)->groupBy('reference', preserveKeys: true);
        $metadata = [];
        $warnings = [];

        foreach ($groups as $reference => $group) {
            $recipientNames = $group->pluck('recipient')->filter(fn ($value) => $value !== '')
                ->map(fn ($value) => mb_strtoupper($value))->unique()->values();
            $dates = $group->pluck('date')->filter(fn ($value) => $value !== '')->unique()->values();
            $matchingRecipients = $recipients->get($recipientNames->first(), collect());
            $recipient = $matchingRecipients->count() === 1 ? $matchingRecipients->first() : null;
            $date = $dates->first();

            foreach ($group as $number => $row) {
                if ($recipientNames->count() > 1 || $dates->count() > 1) {
                    $preview['errors'][$number][] = 'Todas las líneas del pedido deben coincidir en destinatario y fecha.';
                }
                if ($row['recipient'] !== '' && $recipient === null) {
                    $preview['errors'][$number][] = 'Usa el nombre exacto de un destinatario único de este cliente.';
                }
                if ($row['date'] !== '' && ! $this->isDate($row['date'])) {
                    $preview['errors'][$number][] = 'Indica la fecha solicitada en formato AAAA-MM-DD.';
                }
                if ($row['date'] !== '' && ! isset($preview['errors'][$number])) {
                    $warnings[$number][] = 'La fecha solicitada queda registrada para revisión del pedido.';
                }
                if (isset($preview['boxes'][$number]) && ! isset($preview['errors'][$number])) {
                    $factor = $preview['boxes'][$number]['units_per_box'];
                    $warnings[$number][] = (int) $row['quantity'].' cajas × '.$factor.' uds = '.((int) $row['quantity'] * $factor).' uds.';
                }
            }

            $metadata[$reference] = [
                'delivery_address_override' => $recipient !== null,
                'delivery_address_text' => $recipient?->deliveryAddress(),
                'requested_delivery_date' => $date,
            ];
        }

        $boxReview = $preview['boxes'] === [] ? null : hash('sha256', json_encode($preview['boxes'], JSON_THROW_ON_ERROR));

        return [...$preview, 'rows' => $rows, 'metadata' => $metadata, 'warnings' => $warnings, 'box_review' => $boxReview];
    }

    public function confirm(Client $client, User $actor, array $rows, string $batch, ?string $boxReview = null): array
    {
        return DB::transaction(function () use ($client, $actor, $rows, $batch, $boxReview): array {
            $locked = Client::query()->where('active', true)->lockForUpdate()->findOrFail($client->id);
            $previous = AuditLog::query()->where('correlation_id', $batch)
                ->where('client_id', $locked->id)->where('user_id', $actor->id)
                ->where('event', 'merchandise_request_draft_saved')
                ->where('auditable_type', (new MerchandiseRequest)->getMorphClass())
                ->orderBy('auditable_id')->pluck('auditable_id')->all();
            if ($previous !== []) {
                return ['created' => $previous, 'preview' => null];
            }

            $preview = $this->inspect($locked, $rows);
            if ($preview['errors'] !== [] || $preview['box_review'] !== $boxReview) {
                return ['created' => [], 'preview' => $preview];
            }

            $created = [];
            foreach ($preview['orders'] as $reference => $lines) {
                $order = $this->creation->create(
                    $locked->id,
                    $actor,
                    [
                        ...$preview['metadata'][$reference],
                        'portal_reference' => (string) $reference,
                        'delivery_reference' => (string) $reference,
                    ],
                    $lines,
                    draft: true,
                    auditContext: [
                        'import_reference' => (string) $reference,
                        'import_channel' => 'office',
                        'requested_delivery_date' => $preview['metadata'][$reference]['requested_delivery_date'],
                    ],
                    auditCorrelationId: $batch,
                );
                $created[] = $order->id;
            }

            return ['created' => $created, 'preview' => null];
        }, 3);
    }

    private function isDate(string $value): bool
    {
        if (! preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts)) {
            return false;
        }

        return (int) $parts[1] >= 1000 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
