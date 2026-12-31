<?php

namespace Tests\Support;

use App\Enums\MerchandiseManagementMode;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\ReturnCase;
use App\Models\ReturnLine;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryMovementService;
use App\Services\Returns\ReturnWorkflow;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Str;

final class ReturnFixture
{
    public static function make(bool $serial = false, ?string $label = null): array
    {
        (new RoleSeeder)->run();
        $roles = Role::query()->get()->keyBy('slug');
        $client = Client::factory()->create(['active' => true, 'name' => 'Cliente Ficticio Retorno']);
        $admin = User::factory()->withRole($roles[Role::ADMINISTRACION])->create(['active' => true, 'name' => 'Administración de laboratorio']);
        $operator = User::factory()->withRole($roles[Role::ALMACEN])->create(['active' => true, 'name' => 'Operaria de inspección']);
        $customer = User::factory()->withRole($roles[Role::CLIENTE])->create(['active' => true, 'client_id' => $client->id]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true, 'name' => 'Nave de Pruebas']);
        $location = Location::factory()->for($warehouse)->create(['active' => true, 'code' => 'DEV-01', 'zone' => 'Retornos']);
        $destination = Location::factory()->for($warehouse)->create(['active' => true, 'code' => 'DIS-01', 'zone' => 'Disponible']);
        foreach ([$admin, $operator] as $actor) {
            OperationalTaskScope::query()->create(['user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true]);
        }
        $item = Item::factory()->for($client)->create([
            'sku' => 'RET-DEMO-01', 'active' => true, 'stock_category' => Item::CATEGORY_IN_USE,
            'merchandise_management_mode' => MerchandiseManagementMode::Units,
            'catalog' => $serial ? ['shelf_life' => ['serial' => 'required', 'expiry' => 'required']] : null,
        ]);
        $order = MerchandiseRequest::factory()->for($client)->create(['requested_by' => $customer->id]);
        $dispatch = GoodsDispatch::factory()->for($client)->create([
            'created_by' => $admin->id, 'merchandise_request_id' => $order->id, 'status' => GoodsDispatch::STATUS_SENT,
            'stock_applied_at' => now(), 'sent_at' => now(),
        ]);
        $stock = StockPallet::query()->create([
            'client_id' => $client->id, 'item_id' => $item->id, 'location_id' => $location->id,
            'quantity_units' => $serial ? 0 : 4, 'lot' => 'LOTE-DEV', 'units_per_pallet' => 0, 'active' => true,
            'serial_tracked' => $serial, 'shelf_life' => $serial ? ['expiry' => today()->addYear()->toDateString()] : null,
        ]);
        if ($label !== null) {
            LogisticUnit::query()->create([
                'code' => $label, 'client_id' => $client->id, 'stock_pallet_id' => $stock->id, 'status' => LogisticUnit::DISPATCHED,
                'kind' => 'bundle', 'contents' => ['pieces' => [['slot' => 1, 'quantity' => 3, 'serials' => []], ['slot' => 2, 'quantity' => 5, 'serials' => []]]],
                'operation_key' => (string) Str::uuid(), 'operation_index' => 0, 'operation_fingerprint' => str_repeat('f', 64),
            ]);
        }
        $ledger = app(InventoryMovementService::class);
        $after = $ledger->snapshot($stock);
        $original = $ledger->record(
            before: array_replace($after, ['units' => $after['units'] + 8]), after: $after, movementType: InventoryMovement::DISPATCH,
            idempotencyKey: (string) Str::uuid(), correlationId: (string) Str::uuid(), source: $dispatch, user: $admin,
            metadata: [
                ...($serial ? ['stock_serials' => array_map(fn ($i) => ['number' => 'SER-'.$i, 'goods_receipt_line_id' => 1], range(1, 8))] : []),
                ...($label ? ['logistic_unit_codes' => [$label]] : []),
            ],
        );

        return compact('client', 'admin', 'operator', 'customer', 'warehouse', 'location', 'destination', 'item', 'order', 'dispatch', 'stock', 'original');
    }

    public static function creation(array $fixture): array
    {
        return self::key() + [
            'kind' => 'announced', 'client_id' => $fixture['client']->id, 'warehouse_id' => $fixture['warehouse']->id,
            'dispatch_id' => $fixture['dispatch']->id, 'external_reference' => 'PARTE-FICTICIO-07', 'reason' => 'Devolución parcial de laboratorio',
        ];
    }

    public static function key(): array
    {
        return ['operation_key' => (string) Str::uuid()];
    }

    public static function inspectTwoReturnedUnits(array $fixture, ReturnCase $case, bool $requiresClientDecision = false): ReturnLine
    {
        $workflow = app(ReturnWorkflow::class);
        $line = $case->lines()->sole();
        $operator = $fixture['operator'];
        $workflow->execute($fixture['admin'], $case, 'authorize', self::key() + [
            'reason' => 'Autorización previa', 'requires_client_decision' => $requiresClientDecision,
        ]);
        $workflow->execute($operator, $case, 'arrive', self::key() + ['reason' => 'Llegada previa']);
        $workflow->execute($operator, $case, 'receive', self::key() + [
            'reason' => 'Captura previa', 'line_id' => $line->id, 'received' => 2,
        ]);
        $workflow->execute($operator, $case, 'inspect', self::key() + [
            'reason' => 'Inspección previa conforme', 'line_id' => $line->id, 'classification' => 'conforming',
            'lot' => $fixture['original']->lot, 'units_per_pallet' => 10, 'pallet_count' => 0, 'peak_quantities' => '2',
        ]);

        return $line->refresh();
    }

    public static function inspected(array $fixture, int $units, ?int $expected = null): array
    {
        $workflow = app(ReturnWorkflow::class);
        $admin = $fixture['admin'];
        $case = $workflow->create($admin, self::creation($fixture));
        $reason = ['reason' => 'Comprobación de laboratorio'];
        $workflow->execute($admin, $case, 'authorize', self::key() + $reason);
        $workflow->execute($fixture['operator'], $case, 'arrive', self::key() + $reason);
        $workflow->execute($fixture['operator'], $case, 'add_line', self::key() + ['movement_id' => $fixture['original']->id, 'expected' => $expected ?? $units]);
        $line = $case->lines()->sole();
        $workflow->execute($fixture['operator'], $case, 'receive', self::key() + $reason + ['line_id' => $line->id, 'received' => $units]);
        $workflow->execute($fixture['operator'], $case, 'inspect', self::key() + $reason + ['line_id' => $line->id, 'classification' => 'conforming', 'lot' => 'LOTE-DEV']);

        return [$case, $line->refresh()];
    }
}
