<?php

namespace App\Services\MerchandiseRequests;

use App\Models\MerchandiseRequest;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;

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
    ): MerchandiseRequest {
        return DB::transaction(function () use ($clientId, $actor, $attributes, $lines, $draft, $auditContext, $auditSource): MerchandiseRequest {
            $order = MerchandiseRequest::query()->create([
                'client_id' => $clientId,
                'requested_by' => $actor->id,
                'status' => $draft ? MerchandiseRequest::STATUS_DRAFT : MerchandiseRequest::STATUS_PENDING,
                'service_level' => $attributes['service_level'] ?? null,
                'requested_date' => now()->toDateString(),
                'camion_propio' => $attributes['camion_propio'] ?? false,
                'delivery_address_override' => $attributes['delivery_address_override'] ?? false,
                'delivery_address_text' => $attributes['delivery_address_text'] ?? null,
                'notes' => $attributes['notes'] ?? null,
            ]);

            foreach ($lines as $line) {
                $order->lines()->create([
                    'item_id' => $line['item_id'],
                    'stock_pallet_id' => $line['stock_pallet_id'],
                    'line_type' => $line['line_type'],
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
                source: $auditSource,
            );

            return $order;
        });
    }
}
