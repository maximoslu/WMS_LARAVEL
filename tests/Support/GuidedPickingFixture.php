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
use App\Services\Stock\LogisticUnits;
use App\Services\Stock\StockReservations;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Str;

final class GuidedPickingFixture
{
    public static function alternatives(StockPallet $original): array
    {
        $batches = [];
        foreach ([['ALT-TARDIO', 'C-02', 8, 24], ['ALT-PREFERENTE', 'C-01', 4, 9]] as [$lot, $code, $quantity, $expiry]) {
            $location = Location::factory()->for($original->location->warehouse)->create(['code' => $code, 'name' => 'Calle '.$code, 'active' => true]);
            $batches[] = StockPallet::factory()->for($original->item)->for($location)->create([
                'lot' => $lot, 'units_per_pallet' => 0, 'full_pallets' => 0, 'quantity_units' => $quantity,
                'peaks_count' => 0, 'peak_1' => 0, 'warehouse_pallets' => null, 'received_at' => today()->subDays(2),
                'shelf_life' => ['expiry' => today()->addDays($expiry)->toDateString()],
            ]);
        }

        return $batches;
    }

    public static function make(): array
    {
        (new RoleSeeder)->run();
        $client = Client::factory()->create(['name' => 'Cliente de ensayo', 'stock_reservations_enabled_at' => now(), 'stock_rotation_policy' => 'fefo']);
        $warehouse = Warehouse::factory()->for($client)->create(['name' => 'Nave de ensayo']);
        $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id];
        $admin = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->firstOrFail())->create(['name' => 'Administración de ensayo']);
        $operator = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->firstOrFail())->create(['name' => 'Operaria de ensayo']);
        foreach ([$admin, $operator] as $actor) {
            OperationalTaskScope::query()->create($scope + ['user_id' => $actor->id, 'enabled' => true]);
        }

        $order = MerchandiseRequest::factory()->for($client)->create(['notes' => 'Pedido ficticio de preparación']);
        $records = [];
        foreach ([
            ['PAL-ENSAYO', 'Pallet completo', 'pallet', 100, 'LOTE-P', 100, 1, 0, 'A-01', 100, 8],
            ['PIC-ENSAYO', 'Pico de almacén', 'peak', 15, 'LOTE-K', 100, 0, 15, 'A-02', 15, 9],
            ['UNI-ENSAYO', 'Unidades sueltas', 'unit', 20, 'LOTE-NUEVO', 0, 0, 0, 'B-02', 8, 24],
            ['UNI-ENSAYO', 'Unidades sueltas', 'unit', 20, 'LOTE-PRIMERO', 0, 0, 0, 'B-01', 6, 12],
        ] as [$sku, $description, $mode, $demand, $lot, $size, $pallets, $peak, $code, $held, $expiry]) {
            $item = $client->items()->firstOrCreate(['sku' => $sku], [
                'description' => $description, 'units_per_pallet' => $size, 'active' => true,
                'merchandise_management_mode' => $size > 0 ? 'pallets' : 'units',
            ]);
            $location = Location::factory()->for($warehouse)->create([
                'code' => $code, 'active' => true, 'zone' => 'ZONA-'.$code[0], 'aisle' => $code[0],
                'rack' => '01', 'level' => '01', 'position' => substr($code, -2),
            ]);
            $stock = StockPallet::factory()->for($item)->for($location)->create([
                'lot' => $lot, 'units_per_pallet' => $size, 'full_pallets' => $pallets,
                'quantity_units' => $held, 'peaks_count' => $peak > 0 ? 1 : 0, 'peak_1' => $peak, 'warehouse_pallets' => $size > 0 ? 1 : null,
                'received_at' => today()->subDays(2), 'shelf_life' => ['expiry' => today()->addDays($expiry)->toDateString()],
            ]);
            $line = $order->lines()->firstOrCreate(['item_id' => $item->id], [
                'sku' => $sku, 'description' => $description, 'line_type' => $mode,
                'lot' => $mode === 'unit' ? null : $lot, 'units_per_pallet' => $size,
                'units_per_peak' => $peak ?: null, 'requested_units' => $demand,
                'requested_pallets' => $mode === 'pallet' ? 1 : 0, 'requested_peaks' => $mode === 'peak' ? 1 : 0,
            ]);
            $unit = $mode === 'pallet' ? app(LogisticUnits::class)->issue($stock, 0, [], (string) Str::uuid(), $admin) : null;
            app(StockReservations::class)->revise($order, $line->id, $stock->id, $held, (string) Str::uuid(), $admin,
                logisticUnitId: $unit?->id, expiresAt: now()->addHour());
            $records[$lot] = compact('stock', 'line', 'unit', 'location');
        }

        return compact('client', 'warehouse', 'scope', 'admin', 'operator', 'order', 'records');
    }
}
