<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\ReceiptQuarantineCase;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehousePlanRevision;
use App\Services\WarehouseVisual\PlanGeometry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

final class WarehouseVisualDemoSeeder extends Seeder
{
    public function run(): void
    {
        $database = DB::connection()->getDatabaseName();
        if (! app()->environment(['local', 'testing']) || ($database !== 'wms_u12_demo' && basename($database) !== 'wms_u12_demo.sqlite')) {
            throw new RuntimeException('Este ejemplo exige una base de laboratorio wms_u12_demo independiente.');
        }
        $password = getenv('WMS_U12_DEMO_PASSWORD');
        if (! $password || strlen($password) < 12 || Warehouse::query()->exists() || User::query()->exists()) {
            throw new RuntimeException('Usa un laboratorio vacío y define una contraseña temporal de al menos 12 caracteres.');
        }

        DB::transaction(function () use ($password): void {
            $this->seedWarehouse($password);
        });
    }

    private function seedWarehouse(string $password): void
    {
        $role = Role::query()->firstOrCreate(['slug' => Role::SUPERADMIN], ['name' => 'Superadmin', 'level' => 40]);
        $actor = User::factory()->withRole($role)->create([
            'name' => 'Administración demo', 'email' => 'visual-demo@example.test', 'password' => Hash::make($password),
        ]);
        $warehouse = Warehouse::query()->create(['code' => 'DEMO-U12', 'name' => 'Demostración U12 · Nave Central', 'active' => true]);
        Warehouse::query()->create(['code' => 'DEMO-ANEXO', 'name' => 'Demostración U12 · Nave Anexa', 'active' => true]);

        $clients = collect([
            ['code' => 'DEMO-ATLAS', 'name' => 'Atlas · Ficticio'],
            ['code' => 'DEMO-LITORAL', 'name' => 'Litoral · Ficticio'],
            ['code' => 'DEMO-NORTE', 'name' => 'Norte · Ficticio'],
        ])->map(fn (array $data) => Client::factory()->create(['active' => true, ...$data]));

        $items = $clients->map(function (Client $client, int $index): Item {
            $item = Item::factory()->for($client)->create([
                'sku' => ['AT-042', 'LI-108', 'NO-226'][$index],
                'description' => ['Recambio Atlas 42', 'Embalaje Litoral 108', 'Componente Norte 226'][$index],
                'lot' => null, 'active' => true,
            ]);
            $item->forceFill(['inventory_abc' => ['A', 'B', 'C'][$index]])->save();

            return $item;
        });

        $features = [
            $this->shape('zone', 'Reserva norte', 3300, 900, 24200, 1750),
            $this->shape('zone', 'Preparación y control', 3300, 16400, 24200, 1700),
            $this->shape('dock', 'Muelle 01', 900, 3900, 2200, 3100),
            $this->shape('dock', 'Muelle 02', 900, 8200, 2200, 3100),
            $this->shape('dock', 'Muelle 03', 900, 12500, 2200, 3100),
            $this->shape('zone', 'Calidad', 28000, 12000, 3050, 6100),
        ];

        $first = null;
        $destination = null;
        for ($row = 0; $row < 5; $row++) {
            $y = 3500 + $row * 2550;
            $rack = chr(65 + $row);
            $features[] = $this->shape('rack', 'Estantería '.$rack, 3950, $y - 100, 23550, 1650, 4600);
            $features[] = $this->shape('aisle', 'Calle '.($row + 1), 3950, $y + 1510, 23550, 940);

            for ($column = 0; $column < 8; $column++) {
                for ($level = 0; $level < 2; $level++) {
                    $code = sprintf('%s-%02d-%02d', $rack, $column + 1, $level + 1);
                    $location = Location::factory()->for($warehouse)->create([
                        'code' => $code, 'name' => 'Estantería '.$rack.' · hueco '.($column + 1),
                        'zone' => $row >= 3 ? 'Preparación' : 'Reserva', 'aisle' => (string) ($row + 1),
                        'rack' => $rack, 'level' => (string) ($level + 1), 'position' => (string) ($column + 1),
                    ]);
                    $features[] = [
                        ...$this->shape('slot', $code, 4100 + $column * 2900, $y, 2500, 1450, 1650),
                        'z' => $level * 2200, 'location_id' => $location->id,
                    ];
                    $t = ($column + $row * 3 + $level) % 9;
                    $use = $t === 6 ? 'blocked' : ($t === 7 ? 'quarantine' : 'available');
                    $this->limits($location, $use, $actor);
                    if (in_array($t, [0, 4, 6, 8], true)) {
                        continue;
                    }
                    $item = $items[($column + $row + $level + 1) % 3];
                    $amount = $code === 'A-03-01' ? 120 : 36 + $t * 12 + $level * 18;
                    $batch = StockPallet::factory()->for($item->client)->for($item)->for($location)->create([
                        'lot' => $code === 'A-03-01' ? 'AT-DIC-042' : 'DEMO-'.($row + 1).($column + 1),
                        'quantity_units' => $amount, 'units_per_pallet' => $code === 'A-03-01' ? 120 : 0, 'peak_1' => 0, 'active' => true,
                        'status' => $t === 7 ? StockPallet::STATUS_BLOCKED : StockPallet::STATUS_AVAILABLE,
                        'blocked_reason' => $t === 7 ? ReceiptQuarantineCase::BATCH_MARKER.'DEMO' : null,
                    ]);
                    $this->movement($batch, $location, $actor, $amount, now()->subHours(6 + $column)->subMinutes($row * 9 + $level));
                    if ($code === 'A-03-01') {
                        $first = $batch;
                        LogisticUnit::query()->create([
                            'client_id' => $batch->client_id, 'stock_pallet_id' => $batch->id, 'status' => LogisticUnit::ACTIVE,
                            'code' => 'WMS-12000000000000000042', 'kind' => 'pallet', 'contents' => [
                                'batch_id' => $batch->id, 'item_id' => $item->id, 'sku' => $item->sku,
                                'lot' => $batch->lot, 'shelf_life' => null, 'pieces' => [['slot' => 0, 'quantity' => 120, 'serials' => []]],
                            ],
                            'operation_key' => Str::uuid(), 'operation_fingerprint' => hash('sha256', $code),
                        ]);
                    }
                    if ($t === 2 || $t === 5) {
                        $this->reserve($batch, $code === 'A-03-01' ? 36 : 24);
                    }
                    if ($code === 'A-06-01') {
                        $destination = $batch;
                    }
                }
            }
        }

        if ($first && $destination && $first->item_id === $destination->item_id) {
            $this->movement($destination, Location::query()->findOrFail($destination->location_id), $actor, 0, now()->subHours(2),
                InventoryMovement::TRANSFER, $first->location_id);
        }

        $geometry = app(PlanGeometry::class)->validate([
            'width' => 32000, 'depth' => 19000, 'height' => 5600,
            'source' => 'Nave ficticia de demostración · medidas y existencias de laboratorio',
            'features' => $features,
        ], $warehouse->locations()->pluck('id')->all());

        WarehousePlanRevision::query()->create([
            'warehouse_id' => $warehouse->id, 'version' => 1,
            'created_by' => $actor->id, 'geometry' => $geometry,
        ]);
    }

    private function shape(string $type, string $label, int $x, int $y, int $width, int $depth, int $height = 0): array
    {
        return compact('type', 'label', 'x', 'y', 'width', 'depth', 'height') + ['z' => 0, 'location_id' => null];
    }

    private function limits(Location $location, string $use, User $actor): void
    {
        $fact = fn ($value) => ['status' => 'accredited', 'value' => $value, 'accredited_by' => $actor->id, 'accredited_name' => $actor->name];
        LocationCapacitySetting::query()->create(['location_id' => $location->id, 'version' => 1, 'facts' => [
            'product_units' => $fact(200),
            'use' => $fact($use),
            'dimensions' => $fact(['length_mm' => 2500, 'width_mm' => 1450, 'height_mm' => 1650, 'orientation' => 'upright']),
        ]]);
    }

    private function reserve(StockPallet $batch, int $quantity): void
    {
        $order = MerchandiseRequest::factory()->create(['client_id' => $batch->client_id]);
        $line = $order->lines()->create([
            'item_id' => $batch->item_id, 'stock_pallet_id' => $batch->id, 'line_type' => 'unit',
            'lot' => $batch->lot, 'units_per_pallet' => 0, 'requested_units' => $quantity, 'requested_pallets' => 0,
        ]);
        $batch->reservations()->create(['client_id' => $batch->client_id, 'merchandise_request_id' => $order->id,
            'merchandise_request_line_id' => $line->id, 'remaining_units' => $quantity]);
    }

    private function movement(StockPallet $batch, Location $location, User $actor, int $quantity, mixed $time, string $type = InventoryMovement::RECEIPT, ?int $from = null): void
    {
        InventoryMovement::query()->create([
            'uuid' => Str::uuid(), 'correlation_id' => Str::uuid(), 'idempotency_key' => Str::uuid(),
            'client_id' => $batch->client_id, 'item_id' => $batch->item_id, 'sku' => $batch->item->sku, 'lot' => $batch->lot,
            'stock_pallet_id' => $batch->id, 'user_id' => $actor->id, 'user_name' => $actor->name,
            'warehouse_id' => $location->warehouse_id, 'location_id' => $location->id, 'from_location_id' => $from,
            'from_warehouse_id' => $from ? $location->warehouse_id : null, 'to_location_id' => $location->id,
            'to_warehouse_id' => $location->warehouse_id, 'units_delta' => $quantity, 'movement_type' => $type,
            'effective_at' => $time, 'recorded_at' => $time,
        ]);
    }
}
