<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\Warehouse;
use App\Support\Mobile\MobileLabBoundary;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class MobilePlacementLabSeeder extends Seeder
{
    public function run(): void
    {
        if (! MobileLabBoundary::allowsDatabase()) {
            throw new RuntimeException('Este seeder solo admite la conexión MySQL exclusiva del laboratorio móvil.');
        }

        $boundary = DB::selectOne(
            'SELECT lab_id, server_uuid = @@server_uuid AS valid_server FROM mobile_lab_boundary WHERE id = 1',
        );
        if ($boundary?->lab_id !== 'wms-mobile-lab' || (int) $boundary->valid_server !== 1) {
            throw new RuntimeException('La instancia o la marca del esquema móvil no es válida.');
        }

        DB::transaction(function (): void {
            $warehouse = Warehouse::query()->where('code', 'N90101')->where('active', true)
                ->whereHas('client', fn ($client) => $client->where('code', 'MOB-AURORA')->where('active', true))->sole();
            $label = 'Destino MOB Fase III sin capacidad acreditada';
            $location = Location::query()->firstOrCreate([
                'warehouse_id' => $warehouse->id, 'code' => 'MOB-F3-PLACEMENT', 'catalog_version' => 0,
            ], ['name' => $label, 'active' => true]);
            if ($location->name !== $label || ! $location->active || $location->stockPallets()->exists()
                || LocationCapacitySetting::query()->where('location_id', $location->id)->exists()) {
                throw new RuntimeException('La ubicación sintética existente no conserva la configuración de ensayo.');
            }
        });
    }
}
