<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\GoodsReceipts\ReceiptQuarantine;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\LogisticUnits;
use App\Services\Stock\StockAvailability;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\PutawayFixture;
use Tests\TestCase;

class StockPutawayQuarantineTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admitted_unit_moves_in_receipt_of_105_with_five_held(): void
    {
        config(['wms.putaway_laboratory' => true]);
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create();
        $origin = Location::factory()->for($warehouse)->create(['code' => 'ORIGEN']);
        $destination = Location::factory()->for($warehouse)->create(['code' => '7']);
        PutawayFixture::capacity($destination, 60);
        $quarantine = Location::factory()->for($warehouse)->create(['code' => 'CUARENTENA']);
        PutawayFixture::capacity($quarantine, 5, 'quarantine');
        $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id];
        $admin = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->firstOrFail())->create();
        $operator = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->firstOrFail())->create();
        foreach ([$admin, $operator] as $actor) {
            OperationalTaskScope::query()->create($scope + ['user_id' => $actor->id, 'enabled' => true]);
        }
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 60]);
        $notices = app(InboundNotices::class);
        $notice = $notices->create($admin, $scope + ['external_source' => 'putaway', 'external_id' => '100',
            'lines' => [['item_id' => $item->id, 'expected_units' => 100]]]);
        foreach ([[60], [40, 5]] as $quantities) {
            $receipt = GoodsReceipt::factory()->for($client)->create(['supplier_id' => null]);
            foreach ($quantities as $quantity) {
                GoodsReceiptLine::factory()->for($receipt)->for($item)->for($quantity === 5 ? $quarantine : $origin)->create([
                    'sku' => $item->sku, 'quantity_units' => $quantity, 'lot' => '00'.$quantity,
                    'units_per_pallet' => 60, 'pallet_count' => 0, 'pico_units' => null,
                ]);
            }
            $notices->link($admin, $notice, $receipt);
            if (count($quantities) === 2) {
                $damaged = $receipt->lines()->where('quantity_units', 5)->sole();
                app(ReceiptQuarantine::class)->record($admin, $receipt, $damaged, 5, 'Daño ficticio',
                    UploadedFile::fake()->createWithContent('dano.pdf', "%PDF-1.4\n% Lab\n"), (string) Str::uuid());
            }
            app(GoodsReceiptConfirmationService::class)->confirm($receipt->fresh(), $admin, 'Exceso sintético autorizado');
        }

        $move = InventoryMovement::query()->where('client_id', $client->id)->where('units_delta', 60)->sole();
        $batch = StockPallet::query()->findOrFail($move->stock_pallet_id);
        $unit = app(LogisticUnits::class)->issue($batch, 0, [], (string) Str::uuid(), $admin);
        PutawayFixture::protect($origin, $destination);
        $create = ['operation_key' => (string) Str::uuid(), 'movement_id' => $move->id, 'unit_id' => $unit->id];
        $this->actingAs($operator)->postJson(route('operational-tasks.putaway'), $create)->assertForbidden();
        config(['wms.putaway_laboratory' => false]);
        $this->actingAs($admin)->postJson(route('operational-tasks.putaway'), $create)->assertNotFound();
        config(['wms.putaway_laboratory' => true]);
        $taskId = $this->actingAs($admin)->postJson(route('operational-tasks.putaway'), $create)->assertCreated()->json('task_id');
        $this->postJson(route('operational-tasks.putaway'), $create)->assertCreated()->assertJsonPath('task_id', $taskId);
        $held = InventoryMovement::query()->where('client_id', $client->id)->where('units_delta', 5)->sole();
        $this->assertSame($quarantine->id, $held->location_id);
        $damageCase = $receipt->quarantineCases()->sole();
        $this->patch(route('goods-receipts.quarantine.release', [$receipt, $damageCase]), [
            'reason' => 'Ensayo de zona segregada', 'operation_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('reason');
        $this->postJson(route('operational-tasks.putaway'), array_replace($create, [
            'operation_key' => (string) Str::uuid(), 'movement_id' => $held->id,
        ]))->assertNotFound();
        $task = OperationalTask::query()->findOrFail($taskId);
        $commands = app(TaskCommands::class);
        $newKey = fn () => ['operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version];
        $acquired = $commands->acquire($operator, $taskId, $newKey(), 'lab')['assignment']['id'];
        $common = ['assignment_id' => $acquired, 'step_id' => $task->steps()->sole()->id];
        $commands->execute($operator, $taskId, $newKey() + $common + ['action' => 'start'], 'lab');
        $physical = ['unit' => $unit->code, 'destination_id' => $destination->id];
        $commands->execute($operator, $taskId, $newKey() + $common + ['action' => 'start_step', 'putaway' => $physical], 'lab');
        $commands->execute($operator, $taskId, $newKey() + $common + ['action' => 'confirm_step', 'putaway' => $physical + ['location' => $destination->code]], 'lab');

        $summary = $notices->summary($notice)->sole();
        $batches = StockPallet::query()->where('client_id', $client->id)->get();
        $this->assertSame([105, 100, 5], [$summary['received_units'], $summary['admitted_units'], $summary['retained_units']]);
        $this->assertSame(105, (int) $batches->sum('quantity_units'));
        $this->assertSame(100, $batches->sum(fn ($row) => app(StockAvailability::class)->eligibleUnits($row)));
        $this->assertSame(3, InventoryMovement::query()->where('movement_type', InventoryMovement::RECEIPT)->count());
        $this->assertSame(0, InventoryMovement::query()->where('movement_type', InventoryMovement::TRANSFER)->sole()->units_delta);
    }
}
