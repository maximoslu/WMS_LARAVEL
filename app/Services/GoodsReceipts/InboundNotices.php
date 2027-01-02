<?php

namespace App\Services\GoodsReceipts;

use App\Models\Booking;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InboundNotice;
use App\Models\Item;
use App\Models\ReceiptQuarantineCase;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\OperatorAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InboundNotices
{
    public function __construct(private readonly TaskAccess $access, private readonly AuditLogService $audit) {}

    public function visible(User $actor): Builder
    {
        $actor = $this->access->actor($actor);

        return InboundNotice::query()
            ->when($actor->isWarehouseOperator(), fn (Builder $query) => $query
                ->whereIn('inbound_notices.warehouse_id', OperatorAccess::warehouses($actor)))
            ->when($actor->client_id !== null, fn (Builder $query) => $query->where('inbound_notices.client_id', $actor->client_id))
            ->whereHas('client', fn (Builder $client) => $client->where('active', true))
            ->whereHas('warehouse', fn (Builder $warehouse) => $warehouse->where('active', true)
                ->where(fn (Builder $client) => $client->whereNull('warehouses.client_id')
                    ->orWhereColumn('warehouses.client_id', 'inbound_notices.client_id')))
            ->when(! $actor->isSuperAdmin(), fn (Builder $query) => $query->whereExists(fn ($scopes) => $scopes
                ->selectRaw('1')->from('operational_task_scopes')->where('user_id', $actor->id)->where('enabled', true)
                ->whereColumn('client_id', 'inbound_notices.client_id')->whereColumn('warehouse_id', 'inbound_notices.warehouse_id')));
    }

    public function visibleReceipts(User $actor): Builder
    {
        $ids = $this->visible($actor)->select('inbound_notices.id');

        return GoodsReceipt::query()->where(fn (Builder $query) => $query->whereNull('inbound_notice_id')->orWhereIn('inbound_notice_id', $ids))
            ->when($actor->isWarehouseOperator(), fn (Builder $receipts) => OperatorAccess::receipts($receipts, $actor));
    }

    public function findFor(User $actor, int $clientId, int $warehouseId, int $noticeId): InboundNotice
    {
        return $this->visible($actor)->where('client_id', $clientId)->where('warehouse_id', $warehouseId)->findOrFail($noticeId);
    }

    public function create(User $actor, array $data): InboundNotice
    {
        return DB::transaction(function () use ($actor, $data): InboundNotice {
            $actor = $this->administrator($actor);
            $clientId = (int) $data['client_id'];
            $warehouseId = (int) $data['warehouse_id'];
            $this->authorizeScope($actor, $clientId, $warehouseId, lock: true);
            [$attributes, $lines] = $this->details($data);

            $source = isset($data['external_source']) ? strtolower(trim($data['external_source'])) : null;
            $identifier = isset($data['external_id']) ? trim($data['external_id']) : null;
            $attributes += [
                'client_id' => $clientId, 'warehouse_id' => $warehouseId, 'created_by' => $actor->id,
                'external_source' => $source, 'external_id' => $identifier,
            ];

            if (filled($source) !== filled($identifier)) {
                $this->invalid('external_id', 'La identidad externa requiere origen e identificador.');
            }

            if (filled($source)) {
                $fingerprint = $this->hash([array_diff_key($attributes, ['created_by' => true]), $lines]);
                $identity = ['client_id' => $clientId, 'external_key' => $this->hash([$source, $identifier])];
                $existing = InboundNotice::query()->where($identity)->lockForUpdate()->first();
                if ($existing) {
                    return $this->replay($actor, $existing, $fingerprint);
                }

                $this->validateDetails($attributes, $lines, $clientId, $warehouseId);
                try {
                    $notice = InboundNotice::query()->create($identity + $attributes + ['external_fingerprint' => $fingerprint]);
                } catch (UniqueConstraintViolationException $exception) {
                    $existing = InboundNotice::query()->where($identity)->lockForUpdate()->first();
                    if ($existing === null) {
                        throw $exception;
                    }

                    return $this->replay($actor, $existing, $fingerprint);
                }
            } else {
                $this->validateDetails($attributes, $lines, $clientId, $warehouseId);
                $notice = InboundNotice::query()->create($attributes);
            }

            $this->recordCreation($actor, $notice, $attributes, $lines);

            return $notice;
        }, 3);
    }

    public function portalBookings(User $actor): Builder
    {
        abort_unless($actor->active && $actor->hasRole(Role::CLIENTE) && $actor->client?->active, 403);

        return Booking::query()->where('client_id', $actor->client_id)
            ->whereIn('type', [Booking::TYPE_ENTRY, Booking::TYPE_MIXED])
            ->whereIn('status', [Booking::STATUS_APPROVED, Booking::STATUS_PLANNED])
            ->where('scheduled_date', '>=', now('Europe/Madrid')->toDateString())
            ->whereHas('warehouse', fn (Builder $warehouse) => $warehouse->where('active', true)
                ->where(fn (Builder $scope) => $scope->whereNull('client_id')->orWhere('client_id', $actor->client_id)));
    }

    public function createFromPortal(User $actor, int $bookingId, array $lines): InboundNotice
    {
        return DB::transaction(function () use ($actor, $bookingId, $lines): InboundNotice {
            $booking = $this->portalBookings($actor)->lockForUpdate()->findOrFail($bookingId);
            Warehouse::query()->where('active', true)
                ->where(fn (Builder $scope) => $scope->whereNull('client_id')->orWhere('client_id', $actor->client_id))
                ->lockForUpdate()->findOrFail($booking->warehouse_id);

            [$attributes, $lines] = $this->details([
                'booking_id' => $booking->id, 'expected_on' => $booking->scheduled_date->toDateString(), 'lines' => $lines,
            ]);
            $source = 'client_portal';
            $identifier = (string) $booking->id;
            $identity = ['client_id' => $actor->client_id, 'external_key' => $this->hash([$source, $identifier])];
            $fingerprint = $this->hash([$booking->warehouse_id, $attributes, $lines]);
            $existing = InboundNotice::query()->where($identity)->lockForUpdate()->first();
            if ($existing) {
                abort_unless(hash_equals($existing->external_fingerprint, $fingerprint), 409, 'El aviso de esta cita ya se registró con otras líneas. Contacta con MAXIMO.');

                return $existing;
            }

            abort_if(InboundNotice::query()->where('client_id', $actor->client_id)->where('booking_id', $booking->id)->exists(),
                409, 'Ya hay un aviso registrado para esta cita. Consulta tus avisos de entrada.');
            $this->validateDetails($attributes, $lines, $actor->client_id, $booking->warehouse_id, activeItemsOnly: true);
            $attributes += $identity + [
                'warehouse_id' => $booking->warehouse_id, 'created_by' => $actor->id,
                'external_source' => $source, 'external_id' => $identifier, 'external_fingerprint' => $fingerprint,
            ];
            $notice = InboundNotice::query()->create($attributes);
            $this->recordCreation($actor, $notice, $attributes, $lines);

            return $notice;
        }, 3);
    }

    private function recordCreation(User $actor, InboundNotice $notice, array $attributes, array $lines): void
    {
        $notice->lines()->createMany($lines);
        $this->audit->record('inbound_notice_created', 'inbound_notices', 'Aviso previo de entrada creado.',
            auditable: $notice, user: $actor, newValues: $attributes + ['lines' => $lines]);
    }

    public function update(User $actor, InboundNotice $notice, array $data): void
    {
        DB::transaction(function () use ($actor, $notice, $data): void {
            $actor = $this->administrator($actor);
            $notice = InboundNotice::query()->lockForUpdate()->findOrFail($notice->id);
            $this->authorizeScope($actor, $notice->client_id, $notice->warehouse_id, lock: true);
            abort_if($notice->receipts()->lockForUpdate()->first(['id']) !== null, 409, 'El aviso ya tiene llegadas registradas. Consulta su historial.');
            [$attributes, $lines] = $this->details($data);
            $this->validateDetails($attributes, $lines, $notice->client_id, $notice->warehouse_id);
            $before = $notice->only(array_keys($attributes)) + ['lines' => $notice->lines()->get(['item_id', 'expected_units'])->toArray()];
            $notice->update($attributes);
            $notice->lines()->delete();
            $notice->lines()->createMany($lines);
            $this->audit->record('inbound_notice_updated', 'inbound_notices', 'Aviso previo de entrada actualizado.',
                auditable: $notice, user: $actor, oldValues: $before, newValues: $attributes + ['lines' => $lines]);
        }, 3);
    }

    public function link(User $actor, InboundNotice $notice, GoodsReceipt $receipt): GoodsReceipt
    {
        return DB::transaction(function () use ($actor, $notice, $receipt): GoodsReceipt {
            $actor = $this->access->actor($actor);
            $receipt = GoodsReceipt::query()->lockForUpdate()->findOrFail($receipt->id);
            $notice = InboundNotice::query()->lockForUpdate()->findOrFail($notice->id);
            $this->authorizeScope($actor, $notice->client_id, $notice->warehouse_id, lock: true);
            abort_unless((int) $receipt->client_id === (int) $notice->client_id, 404);
            if ((int) $receipt->inbound_notice_id === (int) $notice->id) {
                return $receipt;
            }
            abort_if($receipt->inbound_notice_id !== null, 409, 'El albarán ya está vinculado a otro aviso.');
            abort_unless(in_array($receipt->status, [GoodsReceipt::STATUS_DRAFT, GoodsReceipt::STATUS_PENDING_REVIEW], true)
                && ! $receipt->hasStockApplied(), 409, 'El albarán debe estar pendiente de aplicar stock.');
            $this->validateReceipt($notice, $receipt);
            $oldStatus = $receipt->status;
            $receipt->forceFill(['inbound_notice_id' => $notice->id, 'status' => GoodsReceipt::STATUS_PENDING_REVIEW])->save();
            $this->audit->record('inbound_notice_receipt_linked', 'inbound_notices', 'Llegada registrada y albarán vinculado.',
                auditable: $notice, subject: $receipt, user: $actor,
                oldValues: ['status' => $oldStatus], newValues: ['status' => $receipt->status, 'receipt_id' => $receipt->id]);

            return $receipt;
        }, 3);
    }

    public function withPendingOnOrBefore(string $day): Builder
    {
        return $this->withPending()->whereDate('expected_on', '<=', $day);
    }

    public function withPending(): Builder
    {
        $receivedUnits = $this->receivedLines()
            ->whereColumn('receipt.inbound_notice_id', 'inbound_notices.id')
            ->whereColumn('receipt.client_id', 'inbound_notices.client_id')
            ->whereColumn('line.item_id', 'inbound_notice_lines.item_id')
            ->selectRaw('COALESCE(SUM(line.quantity_units), 0)');

        return InboundNotice::query()
            ->whereHas('client', fn (Builder $client) => $client->where('active', true))
            ->whereHas('warehouse', fn (Builder $warehouse) => $warehouse->where('active', true)
                ->where(fn (Builder $client) => $client->whereNull('warehouses.client_id')
                    ->orWhereColumn('warehouses.client_id', 'inbound_notices.client_id')))
            ->whereHas('lines', fn (Builder $lines) => $lines->where('expected_units', '>', $receivedUnits));
    }

    private function receivedLines(): Query
    {
        return DB::table('goods_receipt_lines as line')->join('goods_receipts as receipt', 'receipt.id', '=', 'line.goods_receipt_id')
            ->whereIn('receipt.status', [GoodsReceipt::STATUS_PENDING_REVIEW, GoodsReceipt::STATUS_CONFIRMED])
            ->whereNotNull('line.item_id');
    }

    public function summary(InboundNotice $notice): Collection
    {
        $expected = $notice->lines()->pluck('expected_units', 'item_id');
        $totals = $this->receivedLines()
            ->leftJoin('receipt_quarantine_cases as quarantine', 'quarantine.goods_receipt_line_id', '=', 'line.id')
            ->where('receipt.inbound_notice_id', $notice->id)->where('receipt.client_id', $notice->client_id)
            ->selectRaw('line.item_id, SUM(line.quantity_units) as received_units,
                SUM(CASE WHEN receipt.stock_applied_at IS NOT NULL AND receipt.status = ? THEN line.quantity_units ELSE 0 END) as applied_units,
                SUM(CASE WHEN quarantine.status = ? THEN quarantine.quantity_units ELSE 0 END) as retained_units,
                SUM(CASE WHEN quarantine.status = ? THEN quarantine.quantity_units ELSE 0 END) as pending_retention_units',
                [GoodsReceipt::STATUS_CONFIRMED, ReceiptQuarantineCase::HELD, ReceiptQuarantineCase::PENDING])
            ->groupBy('line.item_id')->get()->keyBy('item_id');

        return $expected->keys()->merge($totals->keys())->unique()->sort()->values()->map(function ($itemId) use ($expected, $totals): array {
            $quantity = (int) $expected->get($itemId, 0);
            $received = (int) ($totals->get($itemId)->received_units ?? 0);
            $retained = (int) ($totals->get($itemId)->retained_units ?? 0);

            return [
                'item_id' => (int) $itemId,
                'expected_units' => $quantity,
                'received_units' => $received,
                'pending_units' => max(0, $quantity - $received),
                'excess_units' => max(0, $received - $quantity),
                'admitted_units' => (int) ($totals->get($itemId)->applied_units ?? 0) - $retained,
                'retained_units' => $retained,
                'pending_retention_units' => (int) ($totals->get($itemId)->pending_retention_units ?? 0),
            ];
        });
    }

    public function authorizeReceipt(User $actor, GoodsReceipt $receipt): void
    {
        OperatorAccess::authorizeReceipt($actor, $receipt);
        abort_if($actor->client_id !== null && (int) $actor->client_id !== (int) $receipt->client_id, 404);
        if ($receipt->inbound_notice_id !== null) {
            $notice = $receipt->inboundNotice;
            abort_unless($notice && (int) $notice->client_id === (int) $receipt->client_id, 404);
            $this->authorizeScope($this->access->actor($actor), $notice->client_id, $notice->warehouse_id);
        }
    }

    public function validateLinkedReceipt(User $actor, GoodsReceipt $receipt): void
    {
        $this->authorizeReceipt($actor, $receipt);
        if ($receipt->inbound_notice_id !== null) {
            $this->validateReceipt($receipt->inboundNotice, $receipt);
        }
    }

    /** Called inside the stock transaction after locking the receipt. */
    public function authorizeAdmission(User $actor, GoodsReceipt $receipt, ?string $reason, string $correlationId): void
    {
        if ($receipt->inbound_notice_id === null) {
            return;
        }

        $actor = $this->access->actor($actor);
        $notice = InboundNotice::query()->lockForUpdate()->findOrFail($receipt->inbound_notice_id);
        $this->authorizeScope($actor, $notice->client_id, $notice->warehouse_id, lock: true);
        $this->validateReceipt($notice, $receipt);

        $expected = $notice->lines()->lockForUpdate()->get(['item_id', 'expected_units'])->pluck('expected_units', 'item_id');
        // A locking read sees the winner of any previous admission, even under MySQL REPEATABLE READ.
        $admitted = DB::table('goods_receipt_lines as line')->join('goods_receipts as receipt', 'receipt.id', '=', 'line.goods_receipt_id')
            ->where('receipt.inbound_notice_id', $notice->id)->where('receipt.id', '<>', $receipt->id)
            ->where('receipt.status', GoodsReceipt::STATUS_CONFIRMED)->whereNotNull('receipt.stock_applied_at')
            ->lockForUpdate()->get(['line.item_id', 'line.quantity_units'])->groupBy('item_id')
            ->map(fn (Collection $rows): int => (int) $rows->sum('quantity_units'));
        $excess = $receipt->lines->groupBy('item_id')->map(function (Collection $rows, int $itemId) use ($expected, $admitted): int {
            $remaining = max(0, (int) $expected->get($itemId, 0) - (int) $admitted->get($itemId, 0));

            return max(0, (int) $rows->sum('quantity_units') - $remaining);
        })->filter();

        if ($excess->isEmpty()) {
            return;
        }

        if (! $actor->canAccessRole(Role::ADMINISTRACION) || blank($reason) || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['excess_reason' => 'El exceso sigue pendiente. Administración debe autorizarlo e indicar el motivo.']);
        }

        $this->audit->record('inbound_notice_excess_authorized', 'inbound_notices', 'Administración autorizó la admisión del exceso.',
            auditable: $notice, subject: $receipt, user: $actor, newValues: ['reason' => $reason, 'excess_units_by_item' => $excess->all()],
            correlationId: $correlationId);
    }

    private function details(array $data): array
    {
        $lines = collect($data['lines'])->map(fn (array $line): array => [
            'item_id' => (int) $line['item_id'], 'expected_units' => (int) $line['expected_units'],
        ])->sortBy('item_id')->values()->all();

        return [[
            'supplier_id' => isset($data['supplier_id']) ? (int) $data['supplier_id'] : null,
            'booking_id' => isset($data['booking_id']) ? (int) $data['booking_id'] : null,
            'expected_on' => $data['expected_on'] ?? null, 'notes' => $data['notes'] ?? null,
        ], $lines];
    }

    private function validateDetails(array $attributes, array $lines, int $clientId, int $warehouseId, bool $activeItemsOnly = false): void
    {
        ['supplier_id' => $supplierId, 'booking_id' => $bookingId] = $attributes;
        if ($supplierId !== null && ! Supplier::query()->where('active', true)
            ->where(fn (Builder $supplier) => $supplier->whereNull('client_id')->orWhere('client_id', $clientId))->whereKey($supplierId)->exists()) {
            $this->invalid('supplier_id', 'El proveedor no está disponible para este cliente.');
        }
        if ($bookingId !== null && ! Booking::query()->where('client_id', $clientId)->where('warehouse_id', $warehouseId)
            ->whereIn('type', [Booking::TYPE_ENTRY, Booking::TYPE_MIXED])->whereNotIn('status', [Booking::STATUS_CANCELLED, Booking::STATUS_REJECTED])
            ->whereKey($bookingId)->exists()) {
            $this->invalid('booking_id', 'El booking debe ser una cita de entrada vigente del mismo cliente y nave.');
        }
        $itemIds = array_column($lines, 'item_id');
        if (Item::query()->where('client_id', $clientId)
            ->when($activeItemsOnly, fn (Builder $items) => $items->where('active', true))
            ->whereKey($itemIds)->count() !== count($itemIds)) {
            $this->invalid('lines', 'Selecciona artículos distintos del catálogo del cliente.');
        }
    }

    private function validateReceipt(InboundNotice $notice, GoodsReceipt $receipt): void
    {
        abort_unless((int) $receipt->client_id === (int) $notice->client_id, 404);
        if ($notice->supplier_id !== null && $receipt->supplier_id !== null && (int) $notice->supplier_id !== (int) $receipt->supplier_id) {
            $this->invalid('goods_receipt', 'El proveedor del albarán no coincide con el aviso.');
        }
        $receipt->load(['lines.item', 'lines.location']);
        if ($receipt->lines->isEmpty() || $receipt->lines->contains(fn (GoodsReceiptLine $line) => (int) $line->item?->client_id !== (int) $notice->client_id
            || $line->quantity_units < 1 || ($line->location_id !== null && (int) $line->location?->warehouse_id !== (int) $notice->warehouse_id)
            || ($line->unlocated_warehouse_id !== null && (int) $line->unlocated_warehouse_id !== (int) $notice->warehouse_id))) {
            $this->invalid('goods_receipt', 'El albarán debe tener artículos del cliente, unidades positivas y ubicaciones de la nave del aviso.');
        }
    }

    private function authorizeScope(User $actor, int $clientId, int $warehouseId, bool $lock = false): void
    {
        abort_unless($this->access->allows($actor, $clientId, $warehouseId, $lock), 404);
    }

    private function administrator(User $actor): User
    {
        $actor = $this->access->actor($actor);
        abort_unless($actor->canAccessRole(Role::ADMINISTRACION), 403);

        return $actor;
    }

    private function replay(User $actor, InboundNotice $notice, string $fingerprint): InboundNotice
    {
        $this->authorizeScope($actor, $notice->client_id, $notice->warehouse_id, lock: true);
        abort_unless(hash_equals($notice->external_fingerprint, $fingerprint), 409, 'El identificador externo ya corresponde a otro contenido.');

        return $notice;
    }

    private function hash(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
