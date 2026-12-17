<?php

namespace Tests\Support;

use App\Enums\MerchandiseManagementMode;
use App\Models\Client;
use App\Models\Item;
use App\Models\Location;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;

final class BlindInventoryFixture
{
    public static function make(): array
    {
        (new RoleSeeder)->run();
        $roles = Role::query()->get()->keyBy('slug');
        $admin = User::factory()->withRole($roles[Role::ADMINISTRACION])->create(['active' => true]);
        $counter = User::factory()->withRole($roles[Role::ALMACEN])->create(['active' => true]);
        $recounter = User::factory()->withRole($roles[Role::ALMACEN])->create(['active' => true]);
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true, 'code' => 'REC-5']);
        $location = Location::factory()->for($warehouse)->create(['active' => true, 'code' => 'A-01', 'zone' => 'Pasillo A']);
        $item = Item::factory()->for($client)->create([
            'sku' => 'DEMO-CT-01', 'merchandise_management_mode' => MerchandiseManagementMode::Units,
        ]);
        $item->codes()->create(['client_id' => $client->id, 'value' => '00123000', 'kind' => 'barcode']);
        $batch = StockPallet::query()->create([
            'client_id' => $client->id, 'item_id' => $item->id, 'location_id' => $location->id,
            'lot' => 'U07-LOTE', 'pallet_code' => 'LAB-MAT-001', 'quantity_units' => 137,
            'units_per_pallet' => 0, 'active' => true,
        ]);
        $scope = [
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'zone' => $location->zone,
            'counter_id' => $counter->id, 'recounter_id' => $recounter->id,
        ];

        return compact('admin', 'counter', 'recounter', 'client', 'warehouse', 'location', 'item', 'batch', 'scope');
    }

    public static function reading(int $round, int $physical = 129, int $version = 1): array
    {
        return [
            'version' => $version, 'round' => $round,
            'location' => 'A-01', 'item' => '00123000', 'label' => 'LAB-MAT-001', 'physical' => $physical,
        ];
    }

    public static function approval(): array
    {
        return ['decision' => 'approve', 'version' => 1, 'reason' => 'Diferencia cotejada en el laboratorio'];
    }
}
