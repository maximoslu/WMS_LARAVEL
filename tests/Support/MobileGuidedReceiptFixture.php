<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\MerchandiseManagementMode;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTaskScope;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\OperationalTasks\TaskCommands;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class MobileGuidedReceiptFixture
{
    private readonly string $prefix;

    public function __construct(string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética de recepción inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.'-GUIDED-REC';
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            if (Client::query()->where('code', $this->prefix)->exists()) {
                throw new RuntimeException('Usa una cohorte nueva para el ensayo de recepción guiada.');
            }
            $client = new Client;
            $client->forceFill(['name' => 'Cliente sintético de recepción guiada', 'code' => $this->prefix, 'active' => true])->save();
            $warehouse = Warehouse::query()->create([
                'client_id' => $client->id, 'name' => 'Nave de recepción '.$this->prefix, 'code' => $this->prefix, 'active' => true,
            ]);
            $location = Location::query()->create([
                'warehouse_id' => $warehouse->id, 'code' => $this->prefix.'-A', 'name' => 'Recepción sintética', 'active' => true,
            ]);
            $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id];
            $admin = User::query()->where('email', 'administracion@mobile-lab.test')->where('active', true)->sole();
            foreach ([$admin, User::query()->where('email', 'almacen@mobile-lab.test')->where('active', true)->sole()] as $user) {
                OperationalTaskScope::query()->create($scope + ['user_id' => $user->id, 'enabled' => true]);
            }
            $item = Item::query()->create([
                'client_id' => $client->id, 'sku' => $this->prefix, 'description' => 'Artículo sintético de recepción',
                'units_per_pallet' => 0, 'merchandise_management_mode' => MerchandiseManagementMode::Units,
                'active' => true, 'status' => Item::STATUS_ACTIVE, 'default_location_id' => $location->id,
            ]);
            $notice = app(InboundNotices::class)->create($admin, $scope + [
                'lines' => [['item_id' => $item->id, 'expected_units' => 9]],
            ]);
            $receipt = GoodsReceipt::query()->create([
                'client_id' => $client->id, 'receipt_number' => $this->prefix, 'status' => GoodsReceipt::STATUS_DRAFT,
                'created_by' => $admin->id, 'received_at' => today()->toDateString(),
                'notify_on_confirmation' => false,
            ]);
            $line = $receipt->lines()->create([
                'item_id' => $item->id, 'sku' => $item->sku, 'description' => $item->description, 'location_id' => $location->id,
                'lot' => $this->prefix, 'quantity_units' => 9, 'pallet_count' => 0, 'units_per_pallet' => 0,
            ]);
            app(InboundNotices::class)->link($admin, $notice, $receipt);
            $task = app(TaskCommands::class)->create($admin, $scope + [
                'operation_key' => (string) Str::uuid(), 'source_type' => 'receipt', 'source_id' => $receipt->id,
                'kind' => 'recepcion', 'occurrence' => 'mobile-guided', 'priority' => 'normal', 'steps' => [
                    ['instruction' => 'Comprueba la mercancía y recibe el albarán', 'kind' => 'physical', 'required' => true, 'source_ref' => $line->id],
                ],
            ]);

            return [
                'guidedReceiptTaskId' => (string) $task['task_id'], 'guidedReceiptId' => (string) $receipt->id,
                'guidedReceiptClientId' => (string) $client->id, 'guidedReceiptWarehouseId' => (string) $warehouse->id,
                'guidedReceiptReference' => $receipt->receipt_number, 'guidedReceiptNotice' => $notice->referenceCode(),
                'guidedReceiptArticle' => $item->sku, 'guidedReceiptLocation' => $location->code, 'guidedReceiptLot' => $line->lot,
                'guidedReceiptDeclaredUnits' => 9, 'guidedReceiptAcceptedUnits' => 6,
            ];
        }, 3);
    }
}
