<?php

namespace Database\Seeders;

use App\Enums\MerchandiseRequestServiceLevel;
use App\Models\Client;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockInventorySession;
use App\Models\StockPallet;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Auth\AccountTwoFactor;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\Stock\StockInventorySessionService;
use App\Support\Mobile\MobileLabBoundary;
use App\Support\TransportMode;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class MobileLabSeeder extends Seeder
{
    private const RECEIPT_DATE = '2026-12-30';

    public function run(
        AccountTwoFactor $twoFactor,
        GoodsReceiptConfirmationService $receipts,
        StockInventorySessionService $inventory,
    ): void {
        if (! MobileLabBoundary::allowsDatabase()) {
            throw new RuntimeException('Este seeder solo admite la conexión MySQL exclusiva del laboratorio móvil.');
        }

        $boundary = DB::selectOne(
            'SELECT lab_id, server_uuid = @@server_uuid AS valid_server FROM mobile_lab_boundary WHERE id = 1',
        );
        if ($boundary?->lab_id !== 'wms-mobile-lab' || (int) $boundary->valid_server !== 1) {
            throw new RuntimeException('La instancia o la marca del esquema móvil no es válida.');
        }

        $password = getenv('WMS_MOBILE_FIXTURE_PASSWORD');
        if (! is_string($password) || strlen($password) < 20) {
            throw new RuntimeException('El iniciador debe proporcionar la credencial sintética del recinto.');
        }

        $cohort = getenv('WMS_MOBILE_RECEIPT_COHORT');
        if ($cohort !== false && preg_match('/\A[A-Z0-9]{6,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('El nombre de la cohorte sintética no es válido.');
        }

        DB::transaction(function () use ($password, $twoFactor, $receipts, $inventory, $cohort): void {
            $this->call(RoleSeeder::class);
            $roles = Role::query()->pluck('id', 'slug');

            $this->actor('direccion', 'Dirección de Laboratorio', $roles[Role::SUPERADMIN], $password);
            $administration = $this->actor('administracion', 'Administración de Laboratorio', $roles[Role::ADMINISTRACION], $password);
            $operator = $this->actor('almacen', 'Almacén de Laboratorio Aurora', $roles[Role::ALMACEN], $password);
            $secondOperator = $this->actor('almacen2', 'Segundo operario Aurora', $roles[Role::ALMACEN], $password);
            $this->actor('inactivo', 'Cuenta sintética deshabilitada', $roles[Role::ALMACEN], $password, active: false);

            foreach ([
                'aurora' => ['Aurora Norte Ficticia', 'N90101', 125],
                'brisa' => ['Brisa Atlántica Ficticia', 'N90102', 222],
            ] as $key => [$name, $warehouseCode, $quantity]) {
                $code = 'MOB-'.strtoupper($key);
                $client = Client::query()->firstOrCreate(['code' => $code], [
                    'name' => $name,
                    'active' => true,
                    'show_storage_occupancy_to_client' => true,
                    'show_stock_total_to_client' => true,
                ]);

                $owner = $this->actor($key, "Titular {$name}", $roles[Role::CLIENTE], $password, $client);
                if ($key === 'aurora') {
                    $this->actor('delegada', 'Delegada de informes', $roles[Role::CLIENTE], $password, $client, ['reports']);
                    $actorMfa = $this->actor('mfa', 'Titular sintético con MFA', $roles[Role::CLIENTE], $password, $client);
                    if ($actorMfa->wasRecentlyCreated) {
                        $actorMfa->forceFill([
                            'two_factor_secret' => $twoFactor->newSecret(),
                            'two_factor_version' => 1,
                        ])->save();
                    }
                }

                $warehouse = Warehouse::query()->firstOrCreate(['code' => $warehouseCode], [
                    'name' => 'Nave de prueba '.$warehouseCode,
                    'client_id' => $client->id,
                    'active' => true,
                ]);
                $staff = $key === 'aurora' ? [$administration, $operator, $secondOperator] : [$administration];
                foreach ($staff as $actor) {
                    OperationalTaskScope::query()->firstOrCreate([
                        'user_id' => $actor->id,
                        'client_id' => $client->id,
                        'warehouse_id' => $warehouse->id,
                    ], ['enabled' => true]);
                }
                $location = Location::query()->firstOrCreate(['warehouse_id' => $warehouse->id, 'code' => 'A', 'catalog_version' => 0], [
                    'name' => 'Calle A de laboratorio',
                    'active' => true,
                ]);
                $item = Item::query()->firstOrCreate(['client_id' => $client->id, 'sku' => $code.'-001', 'lot_key' => ''], [
                    'description' => 'Referencia de laboratorio '.$name,
                    'units_per_pallet' => 100,
                    'default_location_id' => $location->id,
                    'status' => Item::STATUS_ACTIVE,
                    'active' => true,
                ]);
                $supplier = Supplier::query()->firstOrCreate(['client_id' => $client->id, 'name' => 'Proveedor sintético '.$name], [
                    'active' => true,
                ]);

                $receiver = $key === 'aurora' ? $operator : $administration;
                $this->receipt($receipts, $receiver, $client, $supplier, $item, $location, $code, $key, $quantity);
                $pendingCode = $cohort === false ? $code : $code.'-'.$cohort;
                if ($cohort !== false && GoodsReceipt::query()->where('client_id', $client->id)
                    ->whereIn('receipt_number', array_map(fn (int $sequence) => $pendingCode.'-ENT-0'.$sequence, [2, 3, 4]))
                    ->where('status', GoodsReceipt::STATUS_CONFIRMED)->exists()) {
                    throw new RuntimeException('Esta cohorte ya contiene una confirmación. Usa una cohorte nueva.');
                }
                for ($sequence = 2; $sequence <= 4; $sequence++) {
                    $this->pendingReceipt($receiver, $client, $supplier, $item, $location, $pendingCode, $sequence, 20 + $sequence * 5);
                }
                $this->blockedOpeningBalance($client, $item, $location, $code);
                $this->drafts($owner, $administration, $client, $item, $code);

                if (! StockInventorySession::query()->where('client_id', $client->id)->exists()) {
                    $inventory->start($administration, ['client_id' => $client->id]);
                }

                DispatchTransportService::query()->firstOrCreate([
                    'client_id' => $client->id,
                    'warehouse_id' => $warehouse->id,
                    'service' => 'LAB '.$code,
                ], [
                    'mode' => TransportMode::AGENCY,
                    'carrier_name' => 'Transportista ficticio '.$name,
                    'zone' => 'Zona de laboratorio',
                    'timezone' => 'Europe/Madrid',
                    'cutoff_time' => '14:00:00',
                    'working_days' => [1, 2, 3, 4, 5],
                    'holidays' => [],
                ]);
            }
        });
    }

    private function actor(
        string $login,
        string $name,
        int $role,
        #[\SensitiveParameter] string $password,
        ?Client $client = null,
        ?array $permissions = null,
        bool $active = true,
    ): User {
        return User::query()->firstOrCreate(['email' => $login.'@mobile-lab.test'], [
            'name' => $name,
            'role_id' => $role,
            'client_id' => $client?->id,
            'portal_permissions' => $permissions,
            'active' => $active,
            'password' => $password,
        ]);
    }

    private function receipt(
        GoodsReceiptConfirmationService $receipts,
        User $operator,
        Client $client,
        Supplier $supplier,
        Item $item,
        Location $location,
        string $code,
        string $key,
        int $quantity,
    ): void {
        $path = "goods-receipts/mobile-lab/{$key}.txt";
        $disk = Storage::disk('local');
        if (! $disk->exists($path) && ! $disk->put($path, "Albarán ficticio de laboratorio {$code}. Sin validez operativa.\n")) {
            throw new RuntimeException('No se pudo preparar el documento sintético en el disco local.');
        }

        $receipt = GoodsReceipt::query()->firstOrCreate(['receipt_number' => $code.'-ENT-01'], [
            'client_id' => $client->id,
            'supplier_id' => $supplier->id,
            'created_by' => $operator->id,
            'status' => GoodsReceipt::STATUS_DRAFT,
            'received_at' => self::RECEIPT_DATE,
            'external_document_number' => $code.'-ALB-01',
            'notify_on_confirmation' => false,
            'has_incident' => $key === 'brisa',
            'incident_notes' => $key === 'brisa' ? 'Incidencia ficticia para pruebas de consulta.' : null,
            'document_path' => $path,
            'document_original_name' => "{$key}-recepcion.txt",
            'document_mime' => 'text/plain',
        ]);

        if ($receipt->wasRecentlyCreated) {
            $receipt->lines()->create([
                'item_id' => $item->id,
                'sku' => $item->sku,
                'description' => $item->description,
                'location_id' => $location->id,
                'lot' => $code.'-LOT-01',
                'quantity_units' => $quantity,
                'units_per_pallet' => $item->units_per_pallet,
                'pallet_count' => intdiv($quantity, $item->units_per_pallet),
                'pico_units' => $quantity % $item->units_per_pallet,
            ]);
            $receipts->confirm($receipt, $operator);
        }
    }

    private function pendingReceipt(User $operator, Client $client, Supplier $supplier, Item $item, Location $location, string $code, int $sequence, int $units): void
    {
        $receipt = GoodsReceipt::query()->firstOrCreate([
            'client_id' => $client->id,
            'receipt_number' => $code.'-ENT-0'.$sequence,
        ], [
            'supplier_id' => $supplier->id,
            'created_by' => $operator->id,
            'status' => GoodsReceipt::STATUS_DRAFT,
            'received_at' => self::RECEIPT_DATE,
            'external_document_number' => $code.'-ALB-0'.$sequence,
            'notify_on_confirmation' => false,
        ]);

        if ($receipt->wasRecentlyCreated) {
            $receipt->lines()->create([
                'item_id' => $item->id,
                'sku' => $item->sku,
                'description' => $item->description,
                'location_id' => $location->id,
                'lot' => $code.'-LOT-0'.$sequence,
                'quantity_units' => $units,
                'units_per_pallet' => $item->units_per_pallet,
                'pallet_count' => 0,
                'pico_units' => $units,
            ]);
        }
    }

    private function blockedOpeningBalance(Client $client, Item $item, Location $location, string $code): void
    {
        StockPallet::query()->firstOrCreate(['client_id' => $client->id, 'pallet_code' => $code.'-BLOQUEADO'], [
            'item_id' => $item->id,
            'location_id' => $location->id,
            'lot' => $code.'-LOT-BLOQUEADO',
            'quantity_units' => 20,
            'units_per_pallet' => 100,
            'full_pallets' => 0,
            'peaks_count' => 1,
            'peak_1' => 20,
            'received_at' => self::RECEIPT_DATE,
            'status' => StockPallet::STATUS_BLOCKED,
            'blocked_reason' => 'Saldo inicial ficticio bloqueado para las pruebas de permisos.',
            'active' => true,
        ]);
    }

    private function drafts(User $owner, User $administration, Client $client, Item $item, string $code): void
    {
        $order = MerchandiseRequest::query()->firstOrCreate(['client_id' => $client->id, 'portal_reference' => $code.'-PED-01'], [
            'requested_by' => $owner->id,
            'status' => MerchandiseRequest::STATUS_DRAFT,
            'requested_date' => self::RECEIPT_DATE,
            'delivery_reference' => 'Destino ficticio',
        ]);
        if ($order->wasRecentlyCreated) {
            $order->lines()->create([
                'item_id' => $item->id,
                'lot' => $code.'-LOT-01',
                'units_per_pallet' => $item->units_per_pallet,
                'requested_pallets' => 1,
                'requested_units' => $item->units_per_pallet,
            ]);
        }

        $pending = MerchandiseRequest::query()->firstOrCreate([
            'client_id' => $client->id,
            'portal_reference' => $code.'-PED-02',
        ], [
            'requested_by' => $owner->id,
            'status' => MerchandiseRequest::STATUS_PENDING,
            'service_level' => MerchandiseRequestServiceLevel::STANDARD_24H,
            'requested_date' => self::RECEIPT_DATE,
            'delivery_reference' => $code.'-DESTINO-02',
        ]);
        if ($pending->wasRecentlyCreated) {
            $pending->lines()->create([
                'item_id' => $item->id,
                'lot' => $code.'-LOT-01',
                'units_per_pallet' => $item->units_per_pallet,
                'requested_pallets' => 1,
                'requested_units' => $item->units_per_pallet,
            ]);
        }

        GoodsDispatch::query()->firstOrCreate(['client_id' => $client->id, 'dispatch_number' => $code.'-SAL-01'], [
            'merchandise_request_id' => $order->id,
            'created_by' => $administration->id,
            'type' => GoodsDispatch::TYPE_MANUAL,
            'status' => GoodsDispatch::STATUS_DRAFT,
            'camion_propio' => false,
        ]);
    }
}
