<?php

namespace App\Services\MerchandiseRequests;

use App\Models\AuditLog;
use App\Models\MerchandiseRequest;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Stock\GuidedPicking;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MerchandiseRequestCreationService
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function create(
        int $clientId,
        User $actor,
        array $attributes,
        array $lines,
        bool $draft = false,
        array $auditContext = [],
        string $auditSource = 'web',
        ?string $auditCorrelationId = null,
    ): MerchandiseRequest {
        return DB::transaction(function () use ($clientId, $actor, $attributes, $lines, $draft, $auditContext, $auditSource, $auditCorrelationId): MerchandiseRequest {
            $order = MerchandiseRequest::query()->create([
                'client_id' => $clientId,
                'requested_by' => $actor->id,
                'status' => $draft ? MerchandiseRequest::STATUS_DRAFT : MerchandiseRequest::STATUS_PENDING,
                'service_level' => $attributes['service_level'] ?? null,
                'requested_date' => now()->toDateString(),
                ...(isset($attributes['requested_delivery_date'])
                    ? ['requested_delivery_date' => $attributes['requested_delivery_date']]
                    : []),
                'portal_reference' => $attributes['portal_reference'] ?? null,
                'delivery_reference' => $attributes['delivery_reference'] ?? null,
                'camion_propio' => $attributes['camion_propio'] ?? false,
                'delivery_address_override' => $attributes['delivery_address_override'] ?? false,
                'delivery_address_text' => $attributes['delivery_address_text'] ?? null,
                'notes' => $attributes['notes'] ?? null,
            ]);

            $this->persistLines($order, $lines);

            $this->audit->record(
                event: $draft ? 'merchandise_request_draft_saved' : 'merchandise_request_created',
                module: 'merchandise_requests',
                description: $draft ? 'Borrador de pedido guardado.' : 'Pedido de mercancia creado.',
                auditable: $order,
                user: $actor,
                clientId: $clientId,
                newValues: [
                    ...$auditContext,
                    'status' => $order->status,
                    'service_level' => $order->service_level?->value,
                    'service_level_label' => $order->serviceLevelLabel(),
                    'line_count' => count($lines),
                    'requested_pallets' => collect($lines)->sum('requested_pallets'),
                    'requested_peaks' => collect($lines)->sum('requested_peaks'),
                    'requested_units' => collect($lines)->sum('requested_units'),
                    'has_notes' => filled($order->notes),
                ],
                correlationId: $auditCorrelationId,
                source: $auditSource,
            );

            return $order;
        });
    }

    /** The caller must lock the draft for the complete transaction. */
    public function replaceDraft(
        MerchandiseRequest $draft,
        User $actor,
        array $attributes,
        array $lines,
        bool $submit = false,
        string $auditSource = 'web',
        ?string $auditCorrelationId = null,
    ): AuditLog {
        if (! $draft->isDraft()) {
            throw ValidationException::withMessages(['order_state' => 'El pedido ya no es un borrador.']);
        }

        $draft->update([
            'status' => $submit ? MerchandiseRequest::STATUS_PENDING : MerchandiseRequest::STATUS_DRAFT,
            'service_level' => $attributes['service_level'],
            'requested_date' => $submit ? now()->toDateString() : $draft->requested_date,
            'camion_propio' => $attributes['camion_propio'],
            'delivery_address_override' => $attributes['delivery_address_override'],
            'delivery_address_text' => $attributes['delivery_address_text'],
            'notes' => $attributes['notes'],
        ]);
        $draft->lines()->delete();
        $this->persistLines($draft, $lines);

        return $this->audit->record(
            event: $submit ? 'merchandise_request_draft_submitted' : 'merchandise_request_draft_saved',
            module: 'merchandise_requests',
            description: $submit ? 'Borrador de pedido enviado como pedido definitivo.' : 'Borrador de pedido actualizado.',
            auditable: $draft,
            user: $actor,
            clientId: $draft->client_id,
            newValues: [
                'status' => $draft->status,
                'service_level' => $draft->service_level?->value,
                'service_level_label' => $draft->serviceLevelLabel(),
                'line_count' => count($lines),
                'requested_pallets' => collect($lines)->sum('requested_pallets'),
                'requested_peaks' => collect($lines)->sum('requested_peaks'),
                'requested_units' => collect($lines)->sum('requested_units'),
                'has_notes' => filled($draft->notes),
            ],
            correlationId: $auditCorrelationId,
            source: $auditSource,
        );
    }

    public function replacePending(MerchandiseRequest $order, User $actor, array $attributes, array $lines): void
    {
        DB::transaction(function () use ($order, $actor, $attributes, $lines): void {
            $locked = MerchandiseRequest::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status !== MerchandiseRequest::STATUS_PENDING || $locked->goodsDispatches()->exists()
                || GuidedPicking::activeForOrder($locked->id)
                || StockReservation::query()->where('merchandise_request_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['order_state' => 'El pedido ya tiene preparación o reservas.']);
            }

            $locked->lines()->delete();
            $this->persistLines($locked, $lines);
            $locked->update(['service_level' => $attributes['service_level'], 'notes' => $attributes['notes']]);
            $locked->touch();
            $this->audit->record(
                event: 'merchandise_request_external_change', module: 'merchandise_requests',
                description: 'Pedido actualizado por la tienda antes de su preparación.', auditable: $locked,
                user: $actor, clientId: $locked->client_id, newValues: ['line_count' => count($lines)], source: 'integration',
            );
        }, 3);
    }

    private function persistLines(MerchandiseRequest $order, array $lines): void
    {
        foreach ($lines as $line) {
            $order->lines()->create([
                'item_id' => $line['item_id'],
                'stock_pallet_id' => $line['stock_pallet_id'],
                'line_type' => $line['line_type'],
                'box_package' => $line['box_package'] ?? null,
                'stock_peak_index' => $line['stock_peak_index'],
                'lot' => $line['lot'],
                'destination_location' => $line['destination_location'] ?? null,
                'units_per_pallet' => $line['units_per_pallet'],
                'units_per_peak' => $line['units_per_peak'],
                'requested_pallets' => $line['requested_pallets'],
                'requested_peaks' => $line['requested_peaks'],
                'requested_units' => $line['requested_units'],
                'required_units' => $line['required_units'] ?? null,
                'fill_truck' => $line['fill_truck'] ?? false,
            ]);
        }
    }
}
