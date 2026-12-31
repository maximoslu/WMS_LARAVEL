<?php

namespace Tests\Support;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\LogisticUnits;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PutawayFixture
{
    public static function make(string $domain = 'u055.test'): array
    {
        (new RoleSeeder)->run();
        $client = Client::factory()->create(['name' => 'Cliente laboratorio']);
        $warehouse = Warehouse::factory()->for($client)->create(['name' => 'Nicaragua 8']);
        $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id];
        $actors = [];
        foreach ([Role::ADMINISTRACION => 'admin', Role::ALMACEN => 'operario'] as $role => $name) {
            $actor = User::factory()->withRole(Role::query()->where('slug', $role)->firstOrFail())->create(['email' => "$name@$domain"]);
            OperationalTaskScope::query()->create($scope + ['user_id' => $actor->id, 'enabled' => true]);
            $actors[] = $actor;
        }
        [$admin, $operator] = $actors;
        $origin = Location::factory()->for($warehouse)->create(['code' => 'ORIGEN']);
        $destination = Location::factory()->for($warehouse)->create(['code' => '7']);
        $unknown = Location::factory()->for($warehouse)->create(['code' => '8']);
        self::capacity($destination, 2);
        $scenarios = [];
        $sources = [];
        foreach (['01', '02'] as $lot) {
            $source = $lot === '01' ? $origin : Location::factory()->for($warehouse)->create(['code' => 'ORIGEN-B']);
            $sources[] = $source;
            $serials = [$lot.'001', $lot.'002'];
            $item = Item::factory()->for($client)->create([
                'sku' => 'PUTAWAY-'.$lot,
                'units_per_pallet' => 2, 'catalog' => ['shelf_life' => ['serial' => 'required']],
            ]);
            $receipt = GoodsReceipt::factory()->for($client)->create(['supplier_id' => null]);
            $line = GoodsReceiptLine::factory()->for($receipt)->for($item)->for($source)->create([
                'sku' => $item->sku, 'quantity_units' => 2, 'units_per_pallet' => 2,
                'pallet_count' => 1, 'pico_units' => null, 'lot' => $lot, 'serial_numbers' => $serials,
            ]);
            app(GoodsReceiptConfirmationService::class)->confirm($receipt, $admin);
            $movement = InventoryMovement::query()->where('source_line_id', $line->id)
                ->where('movement_type', InventoryMovement::RECEIPT)->sole();
            $batch = StockPallet::query()->findOrFail($movement->stock_pallet_id);
            $unit = app(LogisticUnits::class)->issue($batch, 0, $serials, (string) Str::uuid(), $admin);
            $creation = $scope + [
                'operation_key' => (string) Str::uuid(), 'kind' => 'ubicacion', 'source_type' => 'putaway',
                'source_id' => $receipt->id, 'occurrence' => 'recepcion-'.$movement->id, 'priority' => 'normal',
                'steps' => [['instruction' => 'Ubica la unidad', 'kind' => 'physical', 'required' => true, 'source_ref' => $line->id]],
                'putaway' => ['movement_id' => $movement->id, 'unit_id' => $unit->id],
            ];
            $taskId = app(TaskCommands::class)->create($admin, $creation)['task_id'];
            $scenarios[] = [
                'task' => OperationalTask::query()->findOrFail($taskId), 'batch' => $batch, 'unit' => $unit,
                'intent' => ['destination_id' => $destination->id, 'unit' => $unit->code, 'serials' => $serials],
                'creation' => $creation,
            ];
        }

        self::protect($destination, ...$sources);

        return [$admin, $operator, $origin, $destination, $unknown, ...$scenarios];
    }

    public static function protect(Location ...$locations): void
    {
        foreach ($locations as $location) {
            DB::table('pilot_protected_locations')->insert([
                'location_id' => $location->id,
                'warehouse_id' => $location->warehouse_id,
                'client_id' => $location->warehouse->client_id,
                'product_units_reconciled' => true,
            ]);
        }
    }

    public static function capacity(Location $location, int $units, string $use = 'available'): void
    {
        $facts = ['type' => 'estanteria', 'use' => $use, 'product_units' => $units, 'families' => ['*']];
        $facts = array_map(fn ($value) => ['status' => 'accredited', 'value' => $value], $facts);
        foreach (['dimensions', 'logistic_units', 'volume_cm3', 'weight_g'] as $axis) {
            $facts[$axis] = ['status' => 'not_applicable'];
        }
        LocationCapacitySetting::query()->updateOrCreate(['location_id' => $location->id], ['version' => 1, 'facts' => $facts]);
    }
}
