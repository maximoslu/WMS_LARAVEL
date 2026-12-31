<?php

namespace App\Services\Stock;

use App\Models\Item;
use App\Models\Location;
use App\Models\Role;
use App\Models\StockInventorySchedule;
use App\Models\StockInventorySession;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class PickingShortageCounts
{
    public function __construct(private readonly BlindStockCount $counts, private readonly AuditLogService $audit) {}

    public function generate(?string $reference = null): int
    {
        if (! Schema::hasTable('guided_picking_shortages')) {
            return 0;
        }

        $created = 0;
        DB::table('guided_picking_shortages as shortage')->select('shortage.*')
            ->when($reference !== null, fn ($query) => $query->where('shortage.reference', $reference))
            ->whereNotNull('shortage.location_id')->whereNotNull('shortage.item_id')->where('shortage.missing_units', '>', 0)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('inventory_shortage_cursors')
                ->whereColumn('reference', 'shortage.reference'))
            ->eachById(function (object $shortage) use (&$created): void {
                try {
                    if (($shortage->reconciled_at ?? null) === null) {
                        $created += (int) $this->create($shortage);
                    }
                } catch (ValidationException) {
                    // A valid active assignment and countable stock are prerequisites. Leave the source available for retry.
                }
            }, column: 'shortage.id', alias: 'id');

        return $created;
    }

    public function reconcile(User $actor, StockInventorySession $session, string $reason, ?string $correlationId = null, string $sourceChannel = 'web'): void
    {
        abort_unless(Schema::hasColumn('guided_picking_shortages', 'reconciled_at') && $actor->active
            && $actor->canAccessRole(Role::ADMINISTRACION)
            && ($actor->client_id === null || $actor->client_id === $session->client_id), 404);
        DB::transaction(function () use ($actor, $session, $reason, $correlationId, $sourceChannel): void {
            $session = StockInventorySession::query()->where('mode', StockInventorySession::MODE_BLIND)->lockForUpdate()->findOrFail($session->id);
            $cursor = DB::table('inventory_shortage_cursors')->where('stock_inventory_session_id', $session->id)->lockForUpdate()->first();
            abort_unless($cursor && $cursor->reference === ($session->scope_filters['shortage_reference'] ?? null), 404);

            $query = $this->source($session, $cursor->reference);
            $source = (clone $query)->first();
            abort_unless($source, 404);
            if ($source->reconciled_at !== null) {
                return;
            }

            $this->counts->assertShortageCountCurrent($session);
            $at = now();
            $changed = $query->whereNull('reconciled_at')->update(['reconciled_at' => $at]);
            if ($changed === 1) {
                DB::table('inventory_shortage_cursors')->where('id', $cursor->id)->update(['result' => 'reconciled', 'updated_at' => now()]);
                $this->audit->record('picking_shortage_count_reconciled', 'stock_inventory', 'Administración concilió el faltante de picking.',
                    auditable: $session, user: $actor, clientId: $session->client_id,
                    newValues: ['reference' => $cursor->reference, 'reason' => $reason],
                    metadata: $sourceChannel === 'mobile' ? [
                        'warehouse_id' => (int) $source->warehouse_id, 'shortage_id' => (int) $source->id,
                        'count_id' => $session->uuid, 'count_closed_at' => $session->completed_at?->utc()->toIso8601ZuluString(),
                        'reconciled_at' => $at->utc()->toIso8601ZuluString(),
                    ] : [],
                    correlationId: $correlationId, source: $sourceChannel);
            }
        }, 5);
    }

    public function repeat(User $actor, StockInventorySession $session, string $reason, ?string $correlationId = null, string $sourceChannel = 'web'): StockInventorySession
    {
        abort_unless(Schema::hasColumn('guided_picking_shortages', 'reconciled_at') && $actor->active
            && $actor->canAccessRole(Role::ADMINISTRACION)
            && ($actor->client_id === null || $actor->client_id === $session->client_id), 404);

        return DB::transaction(function () use ($actor, $session, $reason, $correlationId, $sourceChannel): StockInventorySession {
            $session = StockInventorySession::query()->where('mode', StockInventorySession::MODE_BLIND)->lockForUpdate()->findOrFail($session->id);
            $reference = $session->scope_filters['shortage_reference'] ?? null;
            abort_unless(is_string($reference) && ! $session->isInProgress(), 404);
            $cursor = DB::table('inventory_shortage_cursors')->where('reference', $reference)->lockForUpdate()->first();
            abort_unless($cursor, 404);
            if ($cursor->stock_inventory_session_id !== $session->id) {
                $active = StockInventorySession::query()->findOrFail($cursor->stock_inventory_session_id);
                abort_unless(($active->scope_filters['shortage_replaces'] ?? null) === $session->id, 409);

                return $active;
            }
            $source = $this->source($session, $reference)->first();
            abort_unless($source && $source->reconciled_at === null && $cursor->result === 'created', 409, 'El faltante ya se concilió o cambió de alcance.');
            $replacement = $this->counts->start($actor, [
                ...$session->scope_filters,
                'counter_id' => $session->counter_id, 'recounter_id' => $session->recounter_id,
                'shortage_replaces' => $session->id,
            ], 'shortage');
            if ($replacement === null) {
                throw ValidationException::withMessages(['count' => 'No hay una partida activa para repetir en esta ubicación. Concilia primero su trazabilidad.']);
            }
            DB::table('inventory_shortage_cursors')->where('id', $cursor->id)->update([
                'stock_inventory_session_id' => $replacement->id, 'updated_at' => now(),
            ]);
            $this->audit->record('picking_shortage_count_repeated', 'stock_inventory', 'Nuevo recuento de un faltante cerrado.',
                auditable: $replacement, user: $actor, clientId: $session->client_id,
                newValues: ['reference' => $reference, 'previous_session_id' => $session->id, 'reason' => $reason],
                metadata: $sourceChannel === 'mobile' ? [
                    'warehouse_id' => (int) $source->warehouse_id, 'shortage_id' => (int) $source->id,
                    'previous_count_id' => $session->uuid, 'previous_count_closed_at' => $session->completed_at?->utc()->toIso8601ZuluString(),
                    'count_id' => $replacement->uuid, 'count_started_at' => $replacement->started_at->utc()->toIso8601ZuluString(),
                ] : [],
                correlationId: $correlationId, source: $sourceChannel);

            return $replacement;
        }, 5);
    }

    public function reviewState(object $shortage): string
    {
        if ($shortage->reconciled_at !== null) {
            return 'reconciled';
        }

        $sessionId = DB::table('inventory_shortage_cursors')->where('reference', $shortage->reference)
            ->where('result', 'created')->value('stock_inventory_session_id');
        $session = $sessionId === null ? null : StockInventorySession::query()
            ->where('mode', StockInventorySession::MODE_BLIND)->find($sessionId);
        $scope = $session?->scope_filters;
        if ($session === null || ($scope['shortage_reference'] ?? null) !== $shortage->reference
            || ! isset($scope['warehouse_id'], $scope['shortage_location_id'], $scope['shortage_item_id'])
            || ! $this->source($session, $shortage->reference)->exists()) {
            return 'reported';
        }

        return match ($session->status) {
            StockInventorySession::STATUS_IN_PROGRESS => 'counting',
            StockInventorySession::STATUS_COMPLETED => 'count_closed',
            default => 'reported',
        };
    }

    private function source(StockInventorySession $session, string $reference): Builder
    {
        return DB::table('guided_picking_shortages')->where('reference', $reference)
            ->where('client_id', $session->client_id)->where('warehouse_id', $session->scope_filters['warehouse_id'])
            ->where('location_id', $session->scope_filters['shortage_location_id'])
            ->where('item_id', $session->scope_filters['shortage_item_id'])
            ->where('stock_pallet_id', $session->scope_filters['shortage_stock_pallet_id'] ?? null);
    }

    private function create(object $shortage): bool
    {
        $location = Location::query()->where('warehouse_id', $shortage->warehouse_id)->where('active', true)->find($shortage->location_id);
        $item = Item::query()->where('client_id', $shortage->client_id)->find($shortage->item_id);
        if (! $location || blank($location->zone) || ! $item) {
            return false;
        }

        $schedules = StockInventorySchedule::query()->where('active', true)
            ->where('scope->client_id', (int) $shortage->client_id)->where('scope->warehouse_id', (int) $shortage->warehouse_id)
            ->where('scope->zone', $location->zone)->orderBy('id')->get();
        $assignments = $schedules->unique(fn ($schedule) => implode(':', [
            $schedule->scope['counter_id'], $schedule->scope['recounter_id'],
        ]));
        if ($assignments->count() !== 1) {
            return false;
        }
        $schedule = $assignments->first();
        $actor = User::query()->with('role')->find($schedule->created_by);
        if (! $actor?->active || ! $actor->canAccessRole(Role::ADMINISTRACION)
            || ($actor->client_id !== null && $actor->client_id !== (int) $shortage->client_id)) {
            return false;
        }

        return DB::transaction(function () use ($shortage, $schedule, $actor, $location, $item): bool {
            $cursors = DB::table('inventory_shortage_cursors');
            $inserted = $cursors->insertOrIgnore(['reference' => $shortage->reference, 'result' => 'running', 'created_at' => now(), 'updated_at' => now()]);
            if ($inserted === 0) {
                return false;
            }

            $session = $this->counts->start($actor, [
                ...collect($schedule->scope)->except('abc')->all(),
                'location_code' => $location->code, 'sku' => $item->sku,
                'shortage_location_id' => $location->id, 'shortage_item_id' => $item->id,
                'shortage_stock_pallet_id' => $shortage->stock_pallet_id,
                'shortage_reference' => $shortage->reference, 'missing_units' => (int) $shortage->missing_units,
            ], 'shortage');

            if (! $session) {
                $cursors->where('reference', $shortage->reference)->delete();

                return false;
            }
            $cursors->where('reference', $shortage->reference)->update([
                'stock_inventory_session_id' => $session->id, 'result' => 'created', 'updated_at' => now(),
            ]);

            return true;
        }, 5);
    }
}
