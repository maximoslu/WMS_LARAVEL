<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\MerchandiseRequests\MerchandiseRequestFulfillmentService;
use App\Services\OperationalTasks\TaskAccess;
use Illuminate\Support\Collection;

class MerchandiseRequestDetail
{
    public function __construct(
        private MerchandiseRequestFulfillmentService $fulfillment,
        private MerchandiseRequestProgress $progress,
        private TaskAccess $transportAccess,
    ) {}

    public function build(MerchandiseRequest $order, User $viewer): array
    {
        $internal = $viewer->canAccessRole(Role::ALMACEN);
        $order->load(['goodsDispatches' => fn ($query) => $query->where('client_id', $order->client_id),
            'goodsDispatches.lines.item',
            'goodsDispatches.lines.allocations.stockPallet.location.warehouse',
            'goodsDispatches.lines.stockPallet.location.warehouse', 'goodsDispatches.lines.sourceRequestLine',
            'goodsDispatches.decaDocument', 'remainderClosedBy',
        ]);
        $fulfillment = $this->fulfillment->summary($order);
        $progress = $this->progress->forOrders([$order])->get($order->id);
        $shipments = $order->goodsDispatches->map(function (GoodsDispatch $dispatch) use ($internal, $viewer): array {
            $sent = MerchandiseRequestProgress::isSent($dispatch);
            $actual = $sent ? $dispatch->lines : MerchandiseRequestProgress::preparedLines($dispatch);
            $manifest = $internal ? $dispatch->manifestShipment?->manifest : null;

            return [
                'dispatch' => $dispatch,
                'sent' => $sent,
                'delivered_at' => $sent ? MerchandiseRequestProgress::deliveredAt($dispatch) : null,
                'transport_url' => $manifest !== null && $manifest->client_id === $dispatch->client_id
                    && $this->transportAccess->allows($viewer, (int) $manifest->client_id, (int) $manifest->warehouse_id)
                    ? route('dispatch-manifests.show', $manifest) : null,
                'actual' => $actual,
                'units' => $actual->isEmpty() ? null : $actual->sum(fn (GoodsDispatchLine $line) => $line->loadedUnitsTotal()),
                'delivery_note' => $sent && $dispatch->hasConfirmedLoading() && $dispatch->hasDeliveredLine(),
            ];
        });
        $prepared = $shipments->where('sent', false)->flatMap(fn ($shipment) => $shipment['actual']);
        $sent = $shipments->where('sent', true)->flatMap(fn ($shipment) => $shipment['actual']);
        $loadedByRequestLine = $prepared->whereNotNull('source_request_line_id')->groupBy('source_request_line_id');
        $shippedByRequestLine = $sent->whereNotNull('source_request_line_id')->groupBy('source_request_line_id');

        return [
            'progress' => $progress,
            'requested_units' => $progress['requested_units'],
            'prepared' => $this->composition($prepared),
            'sent' => $this->composition($sent),
            'pending_units' => $fulfillment['pending_units'],
            'shipments' => $shipments,
            'lines' => $fulfillment['lines']->map(function (array $row) use ($loadedByRequestLine, $shippedByRequestLine, $internal): array {
                $line = $row['request_line'];
                $loaded = $loadedByRequestLine->get($line->id, collect());
                $shipped = $shippedByRequestLine->get($line->id, collect());
                $row['actual_lots'] = $loaded->concat($shipped)->flatMap(
                    fn (GoodsDispatchLine $dispatchLine) => $dispatchLine->hasLoadingAllocations()
                        ? $dispatchLine->allocations->pluck('lot')
                        : [$dispatchLine->lot],
                )->filter()->unique()->values();
                $row['requested_location'] = $internal
                    ? ($line->isPeakLine() ? ($line->peak_origin['location'] ?? null) : $line->stockPallet?->fullLocationLabel())
                    : null;
                $row['locations'] = $internal ? $row['served_picking_locations']
                    ->concat($loaded->flatMap(fn (GoodsDispatchLine $line) => $line->pickingLocationSummaries(fullLocation: true)))
                    ->unique(fn (array $location) => [$location['location'], $location['lot'] ?? null])->values() : collect();

                return $row;
            }),
            'timeline' => $this->timeline($order, $shipments, $internal),
        ];
    }

    private function composition(Collection $lines): array
    {
        return [
            'units' => $lines->isEmpty() ? null : $lines->sum(fn (GoodsDispatchLine $line) => $line->loadedUnitsTotal()),
            'pallets' => $lines->sum(fn (GoodsDispatchLine $line) => $line->loadedPallets()),
            'peak_units' => $lines->sum(fn (GoodsDispatchLine $line) => $line->loadedPartialUnits()),
        ];
    }

    private function timeline(MerchandiseRequest $order, Collection $shipments, bool $internal): Collection
    {
        $events = collect();
        $add = function (?string $label, $date, ?string $actor = null, ?string $reference = null) use ($events, $internal): void {
            if ($date !== null && $label !== null) {
                $events->push(['label' => $label, 'date' => $date, 'actor' => $internal ? $actor : null, 'reference' => $reference]);
            }
        };
        $actors = $internal ? User::query()->whereIn('id', $order->goodsDispatches
            ->flatMap(fn ($dispatch) => $dispatch->lines->pluck('confirmed_by'))
            ->concat([$order->prepared_by, $order->shipped_by])->filter()->unique()->values())
            ->pluck('name', 'id') : collect();
        $add('Pedido creado', $order->created_at, $order->requestedBy?->name);
        $add('Preparación del pedido registrada', $order->prepared_at, $actors->get($order->prepared_by));
        $add('Pedido completado', $order->completed_at);
        $add('Pedido cancelado', $order->cancelled_at);
        $add('Cierre con unidades sin servir', $order->remainder_closed_at, $order->remainderClosedBy?->name);

        foreach ($shipments as $shipment) {
            $dispatch = $shipment['dispatch'];
            $confirmation = $dispatch->lines->whereNotNull('confirmed_at')->sortByDesc('confirmed_at')->first();
            $add('Confirmación de carga registrada', $confirmation?->confirmed_at, $actors->get($confirmation?->confirmed_by), $dispatch->dispatchNumber());
            $add('Expedición registrada', $dispatch->sent_at, null, $dispatch->dispatchNumber());
        }
        if ($order->shipped_at && $order->goodsDispatches->whereNotNull('sent_at')->isEmpty()) {
            $add('Expedición del pedido registrada', $order->shipped_at, $actors->get($order->shipped_by));
        }

        $audits = AuditLog::query()->where('client_id', $order->client_id)
            ->where(function ($query) use ($order): void {
                $query->where(fn ($query) => $query->where('auditable_type', $order->getMorphClass())->where('auditable_id', $order->id))
                    ->orWhere(fn ($query) => $query->where('auditable_type', (new GoodsDispatch)->getMorphClass())
                        ->whereIn('auditable_id', $order->goodsDispatches->modelKeys()));
            })
            ->whereIn('event', [
                'merchandise_request_draft_submitted', 'merchandise_request_status_changed',
                'goods_dispatch_status_changed', 'goods_dispatch_corrected_after_sent',
            ])->orderBy('id')->get();

        $dispatches = $order->goodsDispatches->keyBy('id');
        foreach ($audits as $audit) {
            $status = $audit->new_values['status'] ?? null;
            $changed = $status !== null && $status !== ($audit->old_values['status'] ?? null);
            $dispatch = $audit->auditable_type === $order->getMorphClass() ? null : $dispatches->get($audit->auditable_id);
            $label = match ($audit->event) {
                'merchandise_request_draft_submitted' => 'Pedido enviado para tramitación',
                'merchandise_request_status_changed' => $changed ? 'Estado del pedido · '.WmsStatus::merchandiseRequestLabel($status) : null,
                'goods_dispatch_status_changed' => $changed && $dispatch ? 'Estado de la salida · '.WmsStatus::goodsDispatchLabel($status) : null,
                'goods_dispatch_corrected_after_sent' => $internal ? 'Carga corregida tras la expedición' : null,
            };
            $add($label, $audit->occurred_at, $audit->user_name, $dispatch?->dispatchNumber());
        }

        return $events->sortByDesc('date')->values();
    }
}
