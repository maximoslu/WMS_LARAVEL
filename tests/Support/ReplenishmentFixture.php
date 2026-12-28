<?php

namespace Tests\Support;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\Stock\LogisticUnits;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ReplenishmentFixture
{
    public static function make(bool $initialAtOrigin = true): array
    {
        app(RoleSeeder::class)->run();
        $client = Client::factory()->create(['name' => 'Cliente ficticio de reposición']);
        $warehouse = Warehouse::factory()->for($client)->create(['name' => 'Nave de laboratorio']);
        $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id];
        $actors = [];
        foreach ([Role::ADMINISTRACION, Role::ALMACEN, Role::ALMACEN] as $role) {
            $actor = User::factory()->withRole(Role::query()->where('slug', $role)->firstOrFail())->create();
            OperationalTaskScope::query()->create($scope + ['user_id' => $actor->id, 'enabled' => true]);
            $actors[] = $actor;
        }
        [$admin, $operator, $second] = $actors;

        $waiting = Location::factory()->for($warehouse)->create(['code' => 'LAB-ES', 'name' => 'Espera']);
        $origin = Location::factory()->for($warehouse)->create(['code' => 'LAB-O', 'name' => 'Origen de ubicación']);
        $destinations = collect(range(1, 5))->map(fn (int $number) => Location::factory()->for($warehouse)
            ->create(['code' => "LAB-D$number", 'name' => "Destino $number"]));
        foreach ([$waiting, $origin, ...$destinations] as $location) {
            $slots = $location->is($waiting) ? 6 : ($location->is($origin) && $initialAtOrigin ? 2 : 1);
            PutawayFixture::capacity($location, $slots * 10);
        }

        $units = [];
        foreach (range('A', 'F') as $index => $tag) {
            $location = $initialAtOrigin && $index < 2 ? $origin : $waiting;
            $serials = array_map(fn (int $serial): string => sprintf('0%s%02d', $tag, $serial), range(1, 10));
            $item = Item::factory()->for($client)->create([
                'sku' => 'LAB-REPOSICION-'.$tag, 'units_per_pallet' => 10,
                'catalog' => ['shelf_life' => ['serial' => 'required']],
            ]);
            $receipt = GoodsReceipt::factory()->for($client)->create(['supplier_id' => null]);
            $line = GoodsReceiptLine::factory()->for($receipt)->for($item)->for($location)->create([
                'sku' => $item->sku, 'quantity_units' => 10, 'units_per_pallet' => 10,
                'pallet_count' => 1, 'pico_units' => null, 'lot' => '0'.$tag, 'serial_numbers' => $serials,
            ]);
            app(GoodsReceiptConfirmationService::class)->confirm($receipt, $admin);
            $movement = InventoryMovement::query()->where('source_line_id', $line->id)
                ->where('movement_type', InventoryMovement::RECEIPT)->sole();
            $batch = StockPallet::query()->findOrFail($movement->stock_pallet_id);
            $unit = app(LogisticUnits::class)->issue($batch, 0, $serials, (string) Str::uuid(), $admin);
            $units[$tag] = compact('movement', 'batch', 'unit', 'serials');
        }

        // Accredit physical places after the opening stock has received its labels.
        // Draft receipt arithmetic does not establish how many places a load occupies.
        foreach ([$waiting, $origin, ...$destinations] as $location) {
            $setting = LocationCapacitySetting::query()->findOrFail($location->id);
            $facts = $setting->facts;
            $facts['logistic_units'] = ['status' => 'accredited', 'value' => intdiv($facts['product_units']['value'], 10)];
            $setting->update(['facts' => $facts]);
        }

        PutawayFixture::protect($origin, ...$destinations);
        DB::table('pilot_replenishment_routes')->insert([
            'waiting_location_id' => $waiting->id, 'destination_location_id' => $origin->id,
        ]);

        return compact('admin', 'operator', 'second', 'scope', 'waiting', 'origin', 'destinations', 'units');
    }

    public static function creation(array $entry, array $scope, array $route): array
    {
        $key = (string) Str::uuid();
        $receipt = $entry['movement'];

        return $scope + [
            'operation_key' => $key, 'kind' => 'reposicion', 'source_type' => 'putaway', 'source_id' => $receipt->source_id,
            'occurrence' => 'reponer-'.$key, 'priority' => 'normal',
            'steps' => [['instruction' => 'Repón el origen', 'kind' => 'physical', 'required' => true, 'source_ref' => $receipt->source_line_id]],
            'putaway' => ['movement_id' => $receipt->id, 'unit_id' => $entry['unit']->id] + $route,
        ];
    }

    public static function intent(array $entry, Location $destination): array
    {
        return ['destination_id' => $destination->id, 'unit' => $entry['unit']->code,
            'serials' => $entry['serials'], 'location' => $destination->code];
    }
}
