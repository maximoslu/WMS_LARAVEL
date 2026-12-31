<?php

namespace App\Services\Mobile;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\LogisticUnit;
use App\Models\StockInventoryCountLine;
use App\Models\StockInventorySession;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\BlindStockCount;
use App\Support\Mobile\MobileProblem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use stdClass;

final class MobileCountDiscrepancyApproval
{
    private const TABLE = 'mobile_operation_receipts';

    private const OPERATION = 'inventory-count-discrepancy.approve';

    public function __construct(
        private readonly BlindStockCount $counts,
        private readonly MobileCountDiscrepancies $history,
        private readonly TaskAccess $access,
    ) {}

    public function enabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.count_discrepancy_approval') === true;
    }

    public function allowsRole(User $actor): bool
    {
        return $this->history->allowsRole($actor);
    }

    public function scopes(User $actor): array
    {
        if (! $this->enabled() || ! $this->allowsRole($actor)) {
            return [];
        }

        return $this->countsInScope(StockInventorySession::query(), $actor)
            ->join('clients as company', 'company.id', '=', 'stock_inventory_sessions.client_id')
            ->join('warehouses as site', 'site.id', '=', 'stock_inventory_sessions.scope_filters->warehouse_id')
            ->where(fn (Builder $counts) => $counts
                ->where(fn (Builder $open) => $open->where('stock_inventory_sessions.status', StockInventorySession::STATUS_IN_PROGRESS)
                    ->whereHas('countLines', $this->pendingLines(...)))
                ->orWhereExists(fn (Query $receipts) => $receipts->selectRaw('1')->from(self::TABLE.' as receipt')
                    ->join('stock_inventory_count_lines as line', 'line.id', '=', 'receipt.subject_id')
                    ->whereColumn('line.stock_inventory_session_id', 'stock_inventory_sessions.id')
                    ->whereColumn('receipt.client_id', 'company.id')->whereColumn('receipt.warehouse_id', 'site.id')
                    ->where('receipt.actor_id', $actor->id)->where('receipt.operation', self::OPERATION)->whereNotNull('receipt.completed_at')))
            ->select(['company.id as client_id', 'company.name as client_name', 'site.id as warehouse_id', 'site.name as warehouse_name'])
            ->distinct()->orderBy('company.id')->orderBy('site.id')->limit(100)->get()
            ->map(static fn (StockInventorySession $count): array => [
                'clientId' => (string) $count->client_id, 'clientName' => $count->client_name,
                'warehouseId' => (string) $count->warehouse_id, 'warehouseName' => $count->warehouse_name,
            ])->all();
    }

    public function pending(User $actor, int $clientId, int $warehouseId, int $page, int $limit): array
    {
        $this->authorizePair($actor, $clientId, $warehouseId);
        $lines = StockInventoryCountLine::query()->join('stock_inventory_sessions', 'stock_inventory_sessions.id', '=', 'stock_inventory_count_lines.stock_inventory_session_id');
        $records = $this->pendingLines($this->countsInScope($lines, $actor))
            ->where('stock_inventory_sessions.client_id', $clientId)->where('stock_inventory_sessions.scope_filters->warehouse_id', $warehouseId)
            ->where('stock_inventory_sessions.status', StockInventorySession::STATUS_IN_PROGRESS)
            ->orderBy('stock_inventory_count_lines.id')->simplePaginate($limit, ['stock_inventory_count_lines.*'], page: $page);

        return [
            'items' => $records->getCollection()->map($this->candidate(...))->all(),
            'page' => $page, 'nextPage' => $page < 1000 && $records->hasMorePages() ? $page + 1 : null,
        ];
    }

    public function context(User $actor, int $clientId, int $warehouseId, string $countId, string $lineId): array
    {
        return DB::transaction(function () use ($actor, $clientId, $warehouseId, $countId, $lineId): array {
            $this->authorizePair($actor, $clientId, $warehouseId, lock: true);
            $count = $this->count($clientId, $warehouseId, $countId);
            $line = $this->line($count, $warehouseId, $lineId);
            $this->assertInitialLooseLine($line);
            abort_unless($count->isInProgress() && in_array($line->state, ['review', 'stale'], true), 404);
            $difference = $this->difference($line, 404);
            $stock = $this->counts->looseApprovalStockState($line);
            abort_if($stock === 'ineligible', 404);
            $ready = $line->state === 'review' && $stock === 'current';

            return $this->candidate($line) + [
                'clientId' => (string) $clientId, 'warehouseId' => (string) $warehouseId,
                'expectedUnits' => (int) $line->expected_units, 'countedUnits' => (int) $difference['second']->physical_units,
                'deltaUnits' => $difference['delta'], 'state' => $ready ? 'ready' : 'review_required',
                'precondition' => $ready ? $this->precondition($actor, $count, $line, $difference) : null,
            ];
        }, 3);
    }

    /** The caller locks the actor and session until the decision, event and proof commit. */
    public function approve(User $actor, int $clientId, int $warehouseId, string $countId, string $lineId, array $input, string $key): array
    {
        $this->authorizePair($actor, $clientId, $warehouseId, lock: true);
        $count = $this->count($clientId, $warehouseId, $countId);
        $line = $this->line($count, $warehouseId, $lineId);
        $fingerprint = $this->digest([self::OPERATION, $countId, $lineId, $input['version'], $input['precondition'], $input['reason']]);
        $receipts = DB::table(self::TABLE)->where('operation_key', $key);
        try {
            DB::table(self::TABLE)->insert([
                'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $clientId, 'warehouse_id' => $warehouseId,
                'operation' => self::OPERATION, 'subject_id' => $line->id, 'fingerprint' => $fingerprint, 'correlation_id' => $key,
            ]);
        } catch (UniqueConstraintViolationException) {
            $receipt = (clone $receipts)->sharedLock()->firstOrFail();
            abort_unless((int) $receipt->actor_id === $actor->id && (int) $receipt->client_id === $clientId
                && (int) $receipt->warehouse_id === $warehouseId, 404);
            if ($receipt->operation !== self::OPERATION || (int) $receipt->subject_id !== $line->id
                || ! hash_equals($receipt->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->proof($receipt, $count, $line);
        }

        $this->assertInitialLooseLine($line);
        abort_unless($count->isInProgress() && $line->state === 'review' && (int) $line->version === $input['version'], 409);
        $difference = $this->difference($line, 409);
        abort_unless(hash_equals($this->precondition($actor, $count, $line, $difference), $input['precondition']), 409);
        abort_if($this->counts->looseApprovalStockState($line) === 'ineligible', 409);
        $this->counts->decide($actor, $count, $line, [
            'decision' => 'approve', 'version' => $input['version'], 'reason' => $input['reason'],
        ], correlationId: $key);
        $receipts->update(['completed_at' => now()->utc()->format('Y-m-d H:i:s')]);

        return $this->proof($receipts->sharedLock()->firstOrFail(), $count, $line);
    }

    public function operation(User $actor, int $clientId, int $warehouseId, string $key): array
    {
        $this->authorizePair($actor, $clientId, $warehouseId, lock: true);
        $receipt = DB::table(self::TABLE)->where('operation_key', $key)->where('operation', self::OPERATION)
            ->where('actor_id', $actor->id)->where('client_id', $clientId)->where('warehouse_id', $warehouseId)->firstOrFail();
        $line = StockInventoryCountLine::query()->findOrFail($receipt->subject_id);
        $count = $this->count($clientId, $warehouseId, (string) $line->stock_inventory_session_id);
        $line = $this->line($count, $warehouseId, (string) $line->id);

        return $this->proof($receipt, $count, $line);
    }

    private function authorizePair(User $actor, int $clientId, int $warehouseId, bool $lock = false): void
    {
        abort_unless($this->enabled(), 404);
        abort_unless($this->allowsRole($actor), 403);
        abort_unless($this->access->allows($actor, $clientId, $warehouseId, lock: $lock), 404);
        if ($lock) {
            $client = Client::query()->whereKey($clientId)->where('active', true)->sharedLock()->first(['id']);
            $warehouse = Warehouse::query()->whereKey($warehouseId)->where('active', true)
                ->where(fn (Builder $site) => $site->whereNull('client_id')->orWhere('client_id', $clientId))
                ->sharedLock()->first(['id']);
            abort_unless($client !== null && $warehouse !== null, 404);
        }
    }

    private function countsInScope(Builder $records, User $actor): Builder
    {
        return $this->access->withinScopes($this->manualCounts($records), $actor, 'stock_inventory_sessions', 'scope_filters->warehouse_id');
    }

    private function manualCounts(Builder $records): Builder
    {
        return $records->where('stock_inventory_sessions.mode', StockInventorySession::MODE_BLIND)
            ->where('stock_inventory_sessions.scope_filters->origin', 'manual')
            ->whereNull('stock_inventory_sessions.scope_filters->shortage_reference')
            ->whereNull('stock_inventory_sessions.scope_filters->shortage_replaces');
    }

    private function count(int $clientId, int $warehouseId, string $countId): StockInventorySession
    {
        return $this->manualCounts(StockInventorySession::query())->where('client_id', $clientId)
            ->where('scope_filters->warehouse_id', $warehouseId)->lockForUpdate()->findOrFail($countId);
    }

    private function line(StockInventorySession $count, int $warehouseId, string $lineId): StockInventoryCountLine
    {
        $line = $count->countLines()->lockForUpdate()->findOrFail($lineId);
        $location = $line->inventoryLocation()->where('stock_inventory_session_id', $count->id)
            ->where('client_id', $count->client_id)->where('warehouse_id', $warehouseId)->sharedLock()->firstOrFail();
        abort_if($location->location_id !== null && (int) $location->location_id !== (int) ($line->identity['location_id'] ?? 0), 404);

        return $line;
    }

    private function assertInitialLooseLine(StockInventoryCountLine $line): void
    {
        abort_unless((int) $line->version === 1 && ! $line->capturesSerials() && ($line->identity['unit_id'] ?? null) === null, 404);
    }

    private function pendingLines(Builder $lines): Builder
    {
        return $lines->where('stock_inventory_count_lines.state', 'review')->where('stock_inventory_count_lines.version', 1)
            ->whereNull('stock_inventory_count_lines.identity->expected_serials')->whereNull('stock_inventory_count_lines.identity->unit_id')
            ->whereExists(fn (Query $locations) => $locations->selectRaw('1')->from('stock_inventory_locations as captured')
                ->whereColumn('captured.id', 'stock_inventory_count_lines.stock_inventory_location_id')
                ->whereColumn('captured.stock_inventory_session_id', 'stock_inventory_sessions.id')
                ->whereColumn('captured.client_id', 'stock_inventory_sessions.client_id')
                ->whereColumn('captured.warehouse_id', 'stock_inventory_sessions.scope_filters->warehouse_id'))
            ->whereExists(fn (Query $stock) => $stock->selectRaw('1')->from('stock_pallets as batch')
                ->whereColumn('batch.id', 'stock_inventory_count_lines.stock_pallet_id')
                ->whereColumn('batch.client_id', 'stock_inventory_sessions.client_id')->where('batch.serial_tracked', false)
                ->where('batch.units_per_pallet', 0)->where('batch.full_pallets', 0)->where('batch.peaks_count', 0)->where('batch.warehouse_pallets', 0)
                ->where('batch.status', StockPallet::STATUS_AVAILABLE)
                ->whereNotExists(fn (Query $labels) => $labels->selectRaw('1')->from('logistic_units')
                    ->whereColumn('stock_pallet_id', 'batch.id')->where('status', LogisticUnit::ACTIVE)))
            ->whereExists(fn (Query $readings) => $readings->selectRaw('1')->from('stock_inventory_readings as first_pass')
                ->join('stock_inventory_readings as second_pass', fn ($join) => $join
                    ->on('second_pass.stock_inventory_count_line_id', '=', 'first_pass.stock_inventory_count_line_id')
                    ->on('second_pass.version', '=', 'first_pass.version'))
                ->whereColumn('first_pass.stock_inventory_count_line_id', 'stock_inventory_count_lines.id')
                ->whereColumn('first_pass.version', 'stock_inventory_count_lines.version')->where('first_pass.round', 1)->where('second_pass.round', 2)
                ->whereColumn('first_pass.user_id', '<>', 'second_pass.user_id')
                ->whereColumn('first_pass.physical_units', 'second_pass.physical_units')
                ->whereColumn('second_pass.physical_units', '<>', 'stock_inventory_count_lines.expected_units'));
    }

    private function candidate(StockInventoryCountLine $line): array
    {
        return [
            'countId' => (string) $line->stock_inventory_session_id, 'lineId' => (string) $line->id, 'version' => (int) $line->version,
            'location' => $line->identity['location_code'], 'sku' => $line->identity['sku'], 'lot' => $line->identity['lot'] ?? null,
        ];
    }

    private function difference(StockInventoryCountLine $line, int $status): array
    {
        $line->setRelation('readings', $line->readings()->where('version', $line->version)->lockForUpdate()->get());
        $review = $line->comparison();
        ['first' => $first, 'second' => $second, 'delta' => $delta] = $review;
        abort_unless($first !== null && $second !== null && $first->user_id !== null && $second->user_id !== null
            && (int) $first->user_id !== (int) $second->user_id && $first->physical_units === $second->physical_units && $delta !== 0, $status);

        return $review;
    }

    private function precondition(User $actor, StockInventorySession $count, StockInventoryCountLine $line, array $difference): string
    {
        return $this->digest([
            'count-discrepancy-approval-v1', $actor->id, $count->id, $count->client_id, $count->scope_filters['warehouse_id'],
            $line->id, $line->version, $line->stock_signature, $line->expected_units,
            $difference['first']->id, $difference['second']->id, $difference['second']->physical_units,
        ]);
    }

    private function digest(array $values): string
    {
        return hash_hmac('sha256', json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), (string) config('app.key'));
    }

    private function proof(stdClass $receipt, StockInventorySession $count, StockInventoryCountLine $line): array
    {
        abort_if($receipt->completed_at === null, 404);
        $event = AuditLog::query()->where('correlation_id', $receipt->correlation_id)->where('source', 'mobile')
            ->whereIn('event', ['stock_count_adjusted', 'stock_count_stale'])->where('auditable_type', $count->getMorphClass())
            ->where('auditable_id', $count->id)->where('client_id', $receipt->client_id)->where('user_id', $receipt->actor_id)
            ->where('new_values->line_id', $line->id)->where('new_values->version', 1)->firstOrFail();
        $adjusted = $event->event === 'stock_count_adjusted';
        $movement = $adjusted ? InventoryMovement::query()->where('client_id', $receipt->client_id)->where('warehouse_id', $receipt->warehouse_id)
            ->where('source_type', $count->getMorphClass())->where('source_id', $count->id)
            ->where('source_line_type', $line->getMorphClass())->where('source_line_id', $line->id)
            ->where('user_id', $receipt->actor_id)->where('idempotency_key', "inventory-count:{$line->id}:1")
            ->where('source', 'approved_inventory_count')->where('movement_type', InventoryMovement::MANUAL_ADJUSTMENT)
            ->findOrFail($event->new_values['movement_id']) : null;

        return [
            'operationKey' => $receipt->operation_key, 'clientId' => (string) $receipt->client_id, 'warehouseId' => (string) $receipt->warehouse_id,
            'countId' => (string) $count->id, 'lineId' => (string) $line->id, 'version' => (int) $event->new_values['version'],
            'state' => $adjusted ? 'adjusted' : 'review_required',
            'deltaUnits' => $movement === null ? null : (int) $movement->units_delta,
            'movementId' => $movement === null ? null : (string) $movement->id,
            'correlationId' => $receipt->correlation_id, 'recordedAt' => CarbonImmutable::parse($receipt->completed_at, 'UTC')->toIso8601ZuluString(),
        ];
    }
}
