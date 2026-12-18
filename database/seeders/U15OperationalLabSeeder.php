<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\PdaDevice;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehousePlanRevision;
use App\Services\GoodsReceipts\GoodsReceiptStockApplicationService;
use App\Services\Stock\LogisticUnits;
use App\Services\Stock\StockReservations;
use App\Services\WarehouseVisual\PlanGeometry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

final class U15OperationalLabSeeder extends Seeder
{
    public static function requireLaboratory(): void
    {
        $database = DB::connection();
        if (! app()->environment(['local', 'testing']) || $database->getDriverName() !== 'mysql'
            || $database->getConfig('host') !== '127.0.0.1' || $database->getDatabaseName() !== 'wms_u15_demo'
            || config('mail.default') !== 'array' || config('deca.dispatch.enabled')) {
            throw new RuntimeException('Usa MySQL local aislado en wms_u15_demo, correo en memoria y DECA desactivado.');
        }
    }

    public function run(): void
    {
        self::requireLaboratory();
        $password = getenv('WMS_U15_DEMO_PASSWORD');
        if (! $password || strlen($password) < 16 || Warehouse::query()->exists() || User::query()->exists()
            || Client::query()->exists() || InventoryMovement::query()->exists()) {
            throw new RuntimeException('Usa un laboratorio vacío y una contraseña de ensayo de al menos 16 caracteres.');
        }

        DB::transaction(function () use ($password): void {
            $this->call(RoleSeeder::class);
            $hash = Hash::make($password);
            $admin = $this->actor(Role::SUPERADMIN, 'Administración U15', 'admin', $hash);
            $morning = $this->actor(Role::ALMACEN, 'Operaria U15 · Mañana', 'manana', $hash);
            $afternoon = $this->actor(Role::ALMACEN, 'Operario U15 · Tarde', 'tarde', $hash);
            $supplier = Supplier::factory()->create(['name' => 'Proveedor ficticio U15', 'client_id' => null, 'tax_id' => 'LAB-U15', 'email' => null, 'phone' => null, 'contact_name' => null, 'notes' => null]);
            $this->site($admin, $morning, $afternoon, $supplier, $hash, 'NORTE', 'NIMBO', 0, 3);
            $this->site($admin, $morning, $afternoon, $supplier, $hash, 'SUR', 'DELTA', 120, 2);
        });
    }

    private function actor(string $role, string $name, string $handle, string $hash, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
            'name' => $name, 'email' => $handle.'-u15@example.test', 'client_id' => $client?->id,
            'active' => true, 'password' => $hash,
        ]);
    }

    private function site(User $admin, User $morning, User $afternoon, Supplier $supplier, string $hash, string $name, string $code, int $pack, int $levels): void
    {
        $client = Client::factory()->create([
            'name' => 'U15 ficticio · '.$code, 'code' => 'U15-'.$code,
            'stock_reservations_enabled_at' => now(), 'stock_rotation_policy' => 'fefo',
            'allow_order_line_required_units' => $pack === 0,
        ]);
        $portal = $this->actor(Role::CLIENTE, 'Portal ficticio '.$code, strtolower($code), $hash, $client);
        $warehouse = Warehouse::query()->create([
            'name' => 'U15 ficticia · Nave '.$name, 'code' => 'U15-'.$name, 'client_id' => $client->id, 'active' => true,
        ]);
        foreach ([$morning, $afternoon] as $operator) {
            OperationalTaskScope::query()->create([
                'user_id' => $operator->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
            ]);
        }
        PdaDevice::query()->create([
            'warehouse_id' => $warehouse->id, 'client_id' => $client->id, 'registered_by' => $admin->id,
            'label' => 'PDA ficticia '.$name, 'device_hash' => hash('sha256', Str::random(64)),
        ]);

        $locations = $this->buildPlan($warehouse, $admin, $levels);
        $item = $client->items()->create([
            'sku' => 'U15-'.$code.'-01', 'description' => $pack === 0 ? 'Unidades ficticias por lote' : 'Palé ficticio de 120 unidades',
            'active' => true, 'units_per_pallet' => $pack, 'merchandise_management_mode' => $pack === 0 ? 'units' : 'pallets',
            'stock_category' => Item::CATEGORY_IN_USE, 'inventory_abc' => 'A',
            'catalog' => ['shelf_life' => ['expiry' => 'required', 'expiry_min_days' => 7]],
        ]);
        $receipt = GoodsReceipt::factory()->for($client)->for($supplier)->create([
            'receipt_number' => 'LAB-U15-ENT-'.$code, 'external_document_number' => 'LAB-ALB-'.$code,
            'received_at' => today(), 'status' => GoodsReceipt::STATUS_CONFIRMED, 'created_by' => $admin->id,
            'confirmed_by' => $admin->id, 'confirmed_at' => now(), 'notes' => 'Recepción ficticia reproducible U15',
        ]);
        foreach (['A-01-01', 'A-02-01', 'B-01-01', 'B-02-01'] as $index => $locationCode) {
            $receipt->lines()->create([
                'item_id' => $item->id, 'location_id' => $locations[$locationCode]->id, 'sku' => $item->sku,
                'description' => $item->description, 'lot' => 'LAB-'.$code.'-'.($index + 1),
                'quantity_units' => $pack === 0 ? [100, 30, 20, 12][$index] : $pack,
                'units_per_pallet' => $pack, 'pallet_count' => $pack === 0 ? 0 : 1, 'pico_units' => 0,
                'shelf_life' => ['expiry' => today()->addDays(60 + 15 * $index)->toDateString()],
            ]);
        }
        app(GoodsReceiptStockApplicationService::class)->apply($receipt, $admin, Str::uuid()->toString());
        $receipt->update(['stock_applied_at' => now(), 'stock_applied_by' => $admin->id]);
        $stock = StockPallet::query()->where('item_id', $item->id)->get()->keyBy('location_id');
        $batch = $stock->get($locations['A-01-01']->id);
        $label = $pack === 0 ? null : app(LogisticUnits::class)->issue($batch, 0, [], Str::uuid()->toString(), $admin);
        $order = MerchandiseRequest::factory()->for($client)->create([
            'requested_by' => $portal->id, 'delivery_reference' => 'LAB-U15-PED-'.$code, 'notes' => 'Pedido ficticio pendiente',
        ]);
        $quantity = $pack === 0 ? 24 : $pack;
        $line = $order->lines()->create([
            'item_id' => $item->id, 'lot' => $batch->lot,
            'line_type' => $pack === 0 ? 'unit' : 'pallet', 'units_per_pallet' => $pack,
            'requested_units' => $quantity, 'requested_pallets' => $pack === 0 ? 0 : 1, 'requested_peaks' => 0,
        ]);
        app(StockReservations::class)->revise($order, $line->id, $batch->id, $quantity, Str::uuid()->toString(), $admin, logisticUnitId: $label?->id);
    }

    /** @return array<string, Location> */
    private function buildPlan(Warehouse $warehouse, User $actor, int $levels): array
    {
        $height = $levels * 2100;
        $features = [
            $this->shape('zone', 'Reserva', 500, 500, 11400, 3800),
            $this->shape('zone', 'Preparación y control', 500, 5000, 11400, 4000),
            $this->shape('dock', 'Muelle ficticio', 12300, 700, 1600, 7100),
        ];
        $locations = [];
        foreach (['A' => 'Reserva', 'B' => 'Preparación'] as $rack => $zone) {
            $y = $rack === 'A' ? 1000 : 5600;
            $features[] = $this->shape('rack', 'Estantería '.$rack, 900, $y, 10600, 1600, $height);
            $features[] = $this->shape('aisle', 'Calle '.$rack, 900, $y + 1900, 10600, 1000);
            for ($position = 1; $position <= 6; $position++) {
                for ($level = 1; $level <= $levels; $level++) {
                    $code = sprintf('%s-%02d-%02d', $rack, $position, $level);
                    [$use, $section] = match ([$rack, $position]) {
                        ['B', 5] => ['blocked', 'Bloqueo'],
                        ['B', 6] => ['quarantine', 'Cuarentena'],
                        default => ['available', $zone],
                    };
                    $location = $warehouse->locations()->create([
                        'code' => $code, 'name' => $code, 'zone' => $section, 'aisle' => $rack,
                        'rack' => $rack, 'level' => (string) $level, 'position' => (string) $position, 'active' => true,
                    ]);
                    $clearance = $levels === 2 ? 1100 : 1750;
                    $features[] = [
                        ...$this->shape('slot', $code, 1000 + ($position - 1) * 1700, $y + 50, 1500, 1300, $clearance),
                        'z' => ($level - 1) * 2100, 'location_id' => $location->id,
                    ];
                    $fact = fn (mixed $value) => ['status' => 'accredited', 'value' => $value, 'accredited_by' => $actor->id, 'accredited_name' => $actor->name];
                    LocationCapacitySetting::query()->create(['location_id' => $location->id, 'version' => 1, 'facts' => [
                        'use' => $fact($use), 'type' => $fact('rack'), 'families' => $fact(['*']),
                        'clients' => $fact([$warehouse->client_id]), 'logistic_units' => $fact(1), 'product_units' => $fact(180),
                        'weight_g' => $fact(800000), 'volume_cm3' => $fact(2500000),
                        'dimensions' => $fact(['length_mm' => 1500, 'width_mm' => 1300, 'height_mm' => $clearance, 'orientation' => 'upright']),
                    ]]);
                    $locations[$code] = $location;
                }
            }
        }

        $geometry = [
            'width' => 14500, 'depth' => 9400, 'height' => $height + 300,
            'source' => 'Geometría ficticia U15. Medidas de ensayo, sin valor de inspección física.',
            'features' => $features,
        ];
        WarehousePlanRevision::query()->create([
            'warehouse_id' => $warehouse->id, 'scenario' => '', 'version' => 1, 'created_by' => $actor->id,
            'geometry' => app(PlanGeometry::class)->validate($geometry, $warehouse->locations()->pluck('id')->all()),
        ]);

        return $locations;
    }

    private function shape(string $type, string $label, int $x, int $y, int $width, int $depth, int $height = 0): array
    {
        return compact('type', 'label', 'x', 'y', 'width', 'depth', 'height') + ['z' => 0, 'location_id' => null];
    }
}
