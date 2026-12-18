<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehousePlanRevision;
use App\Services\WarehouseVisual\PlanGeometry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

final class CapacityPlanningDemoSeeder extends Seeder
{
    public function run(): void
    {
        $database = DB::connection()->getDatabaseName();
        if (! app()->environment(['local', 'testing']) || ($database !== 'wms_u13_demo' && basename($database) !== 'wms_u13_demo.sqlite')) {
            throw new RuntimeException('Este ejemplo exige una base de laboratorio wms_u13_demo independiente.');
        }
        $password = getenv('WMS_U13_DEMO_PASSWORD');
        if (! $password || strlen($password) < 12 || Warehouse::query()->exists() || User::query()->exists()) {
            throw new RuntimeException('El laboratorio debe estar vacío y la contraseña de ensayo debe tener al menos 12 caracteres.');
        }

        DB::transaction(function () use ($password): void {
            $role = Role::query()->firstOrCreate(['slug' => Role::SUPERADMIN], ['name' => 'Superadmin', 'level' => 40]);
            $actor = User::factory()->withRole($role)->create([
                'name' => 'Administración demo', 'email' => 'capacidad-demo@example.test', 'password' => Hash::make($password),
            ]);
            $client = Client::factory()->create(['code' => 'U13-FIC', 'name' => 'Atlas · Histórico ficticio', 'active' => true]);
            $item = Item::factory()->for($client)->create(['sku' => 'FIC-120', 'description' => 'Palé ficticio', 'units_per_pallet' => 120, 'active' => true]);
            $this->createSite($actor, $item, 'U13-NORTE', 'Demo U13 · Nave Norte', 2);
            $this->createSite($actor, $item, 'U13-SUR', 'Demo U13 · Nave Sur', 1);
        });
    }

    private function createSite(User $actor, Item $item, string $code, string $name, int $levels): void
    {
        $site = Warehouse::query()->create(['code' => $code, 'name' => $name, 'active' => true]);
        $features = [
            $this->shape('zone', 'Reserva', 1300, 1000, 25400, 7500),
            $this->shape('zone', 'Preparación', 1300, 8900, 25400, 7900),
            $this->shape('dock', 'Muelle', 27000, 4000, 1300, 10200),
        ];
        for ($row = 0; $row < 5; $row++) {
            $y = 1900 + $row * 2980;
            $rack = chr(65 + $row);
            $features[] = $this->shape('rack', 'Estantería '.$rack, 2100, $y - 100, 24200, 1950, ($levels - 1) * 2300 + 1850);
            $features[] = $this->shape('aisle', 'Calle '.($row + 1), 2100, $y + 1880, 24200, 900);

            for ($column = 0; $column < 8; $column++) {
                for ($level = 0; $level < $levels; $level++) {
                    $slot = sprintf('%s-%02d-%02d', $rack, $column + 1, $level + 1);
                    $lowCeiling = $levels === 1 && $row < 2;
                    $height = $lowCeiling ? 1100 : 1750;
                    $location = Location::factory()->for($site)->create([
                        'code' => $slot, 'name' => $slot, 'zone' => $row < 2 ? 'Reserva' : 'Preparación',
                        'aisle' => (string) ($row + 1), 'rack' => $rack, 'level' => (string) ($level + 1),
                        'position' => (string) ($column + 1),
                    ]);
                    $features[] = array_replace($this->shape('slot', $slot, 2200 + $column * 3010, $y, 2500, 1800, $height), [
                        'z' => $level * 2300, 'location_id' => $location->id,
                    ]);
                    $use = $levels === 2 && $row === 4 ? match ($column) {
                        4, 5 => 'blocked',
                        6, 7 => 'quarantine',
                        default => 'available',
                    } : 'available';
                    $this->accredit($location, $actor, $height, $use);
                    if ($levels === 2 && $row === 0 && $level === 0 && $column < 4) {
                        StockPallet::factory()->for($item->client)->for($item)->for($location)->create([
                            'quantity_units' => 120, 'units_per_pallet' => 120, 'peak_1' => 0, 'lot' => 'U13-FIC-01',
                        ]);
                    }
                }
            }
        }

        $geometry = [
            'width' => 29000, 'depth' => 18000, 'height' => 5300,
            'source' => 'Nave ficticia U13 · levantamiento de demostración',
            'features' => $features,
        ];
        $this->savePlan($site, $actor, '', $geometry);
        if ($levels === 2) {
            $alternative = $geometry;
            $alternative['source'] = 'Supuesto de redistribución · media calle A convertida en pulmón';
            $alternative['features'] = array_values(array_filter($geometry['features'], fn ($element) => $element['type'] !== 'slot' || ! preg_match('/^A-0[1-4]-/', $element['label'])));
            $alternative['features'][] = $this->shape('zone', 'Pulmón propuesto', 2100, 1850, 12000, 1800);
            $this->savePlan($site, $actor, 'Pulmón de recepción', $alternative);
        }
    }

    private function savePlan(Warehouse $site, User $actor, string $scenario, array $geometry): void
    {
        WarehousePlanRevision::query()->create([
            'warehouse_id' => $site->id, 'scenario' => $scenario, 'version' => 1, 'created_by' => $actor->id,
            'geometry' => app(PlanGeometry::class)->validate($geometry, $site->locations()->pluck('id')->all()),
        ]);
    }

    private function shape(string $type, string $label, int $x, int $y, int $width, int $depth, int $height = 0): array
    {
        return compact('type', 'label', 'x', 'y', 'width', 'depth', 'height') + ['z' => 0, 'location_id' => null];
    }

    private function accredit(Location $location, User $actor, int $height, string $use): void
    {
        $fact = fn ($value) => ['status' => 'accredited', 'value' => $value, 'accredited_by' => $actor->id, 'accredited_name' => $actor->name];
        LocationCapacitySetting::query()->create(['location_id' => $location->id, 'version' => 1, 'facts' => [
            'logistic_units' => $fact(4), 'product_units' => $fact(600),
            'weight_g' => $fact(1900000), 'volume_cm3' => $fact(7600000),
            'use' => $fact($use), 'type' => $fact('rack'), 'families' => $fact(['*']),
            'dimensions' => $fact(['length_mm' => 2500, 'width_mm' => 1800, 'height_mm' => $height, 'orientation' => 'upright']),
        ]]);
    }
}
