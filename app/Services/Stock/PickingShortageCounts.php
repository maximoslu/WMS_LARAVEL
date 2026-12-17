<?php

namespace App\Services\Stock;

use App\Models\Item;
use App\Models\Location;
use App\Models\Role;
use App\Models\StockInventorySchedule;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class PickingShortageCounts
{
    public function __construct(private readonly BlindStockCount $counts) {}

    public function generate(): int
    {
        if (! Schema::hasTable('guided_picking_shortages')) {
            return 0;
        }

        $created = 0;
        DB::table('guided_picking_shortages as shortage')->select('shortage.*')
            ->whereNotNull('shortage.location_id')->whereNotNull('shortage.item_id')->where('shortage.missing_units', '>', 0)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('inventory_shortage_cursors')
                ->whereColumn('reference', 'shortage.reference'))
            ->eachById(function (object $shortage) use (&$created): void {
                try {
                    $created += (int) $this->create($shortage);
                } catch (ValidationException) {
                    // A valid active assignment and countable stock are prerequisites. Leave the source available for retry.
                }
            }, column: 'shortage.id', alias: 'id');

        return $created;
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
