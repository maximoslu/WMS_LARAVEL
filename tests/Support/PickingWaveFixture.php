<?php

namespace Tests\Support;

use App\Models\Client;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Stock\StockReservations;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Str;

final class PickingWaveFixture
{
    public static function make(): array
    {
        (new RoleSeeder)->run();
        $client = Client::factory()->create(['name' => 'Cliente laboratorio oleadas', 'stock_reservations_enabled_at' => now(), 'stock_rotation_policy' => 'fefo']);
        $warehouse = Warehouse::factory()->for($client)->create(['name' => 'Nave laboratorio']);
        $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id];
        $admin = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->firstOrFail())->create(['name' => 'Administración laboratorio']);
        $operator = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->firstOrFail())->create(['name' => 'Operaria de oleadas']);
        foreach ([$admin, $operator] as $actor) {
            OperationalTaskScope::query()->create($scope + ['user_id' => $actor->id, 'enabled' => true]);
        }
        $first = Location::factory()->for($warehouse)->create(['code' => 'U11-A1', 'name' => 'Estante A1', 'zone' => 'Zona A', 'active' => true]);
        $next = Location::factory()->for($warehouse)->create(['code' => 'U11-B1', 'name' => 'Estante B1', 'zone' => 'Zona B', 'active' => true]);
        $station = Location::factory()->for($warehouse)->create(['code' => 'U11-C1', 'name' => 'Mesa 1', 'zone' => 'Consolidación', 'active' => true]);
        $item = $client->items()->create(['sku' => 'UNI-U11', 'description' => 'Artículo ficticio', 'units_per_pallet' => 0, 'active' => true, 'merchandise_management_mode' => 'units']);
        $stock = [];
        foreach ([[$first, 'L-A', 7], [$next, 'L-B', 12]] as [$location, $lot, $expiry]) {
            $stock[] = StockPallet::factory()->for($item)->for($location)->create([
                'lot' => $lot, 'units_per_pallet' => 0, 'full_pallets' => 0, 'quantity_units' => 30,
                'peaks_count' => 0, 'peak_1' => 0, 'warehouse_pallets' => null, 'received_at' => today()->subDays(2),
                'shelf_life' => ['expiry' => today()->addDays($expiry)->toDateString()],
            ]);
        }
        $orders = [];
        foreach ([[14, 7, 5], [6, 6, 0]] as [$requested, $firstHold, $secondHold]) {
            $order = MerchandiseRequest::factory()->for($client)->create(['requested_date' => today()]);
            $line = $order->lines()->create([
                'item_id' => $item->id, 'sku' => $item->sku, 'description' => $item->description, 'line_type' => 'unit',
                'requested_units' => $requested, 'requested_pallets' => 0, 'requested_peaks' => 0, 'units_per_pallet' => 0,
            ]);
            foreach ([$firstHold, $secondHold] as $index => $hold) {
                if ($hold > 0) {
                    app(StockReservations::class)->revise($order, $line->id, $stock[$index]->id, $hold, (string) Str::uuid(), $admin);
                }
            }
            $orders[] = $order;
        }

        $parameters = $scope + [
            'order_ids' => array_column($orders, 'id'), 'operator_id' => $operator->id, 'capacity' => 2,
            'cart' => 'CARRO-11', 'starting_zone' => $first->zone, 'cutoff_date' => today()->toDateString(),
            'consolidation_location_id' => $station->id, 'operation_key' => (string) Str::uuid(),
        ];

        return compact('client', 'warehouse', 'scope', 'admin', 'operator', 'orders', 'first', 'next', 'station', 'stock', 'parameters');
    }
}
