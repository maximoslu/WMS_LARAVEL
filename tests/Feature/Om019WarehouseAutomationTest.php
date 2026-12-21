<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockInventoryLocation;
use App\Models\StockInventorySession;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\OperationalTasks\WarehouseTaskAutomation;
use App\Services\Pda\PdaIdentity;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\PickingWaveFixture;
use Tests\TestCase;

final class Om019WarehouseAutomationTest extends TestCase
{
    use RefreshDatabase;

    public function test_operario_is_pda_only_and_account_management_is_limited_to_authorized_staff(): void
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $admin = $this->user(Role::ADMINISTRACION, 'Administración ficticia');
        $lead = $this->user(Role::ALMACEN, 'Encargado ficticio');
        $this->actingAs($lead)->get(route('shift-board.index'))->assertOk();
        $this->get(route('merchandise-requests.create'))->assertOk()->assertSee('Cliente del pedido');
        $this->getJson(route('warehouse-operators.index'))->assertForbidden();

        $this->actingAs($admin)->post(route('warehouse-operators.store'), [
            'name' => 'Juan prueba', 'email' => 'om019-juan@example.test', 'role_id' => $admin->role_id, 'client_id' => 9,
        ])->assertRedirect(route('warehouse-operators.index'))->assertSessionHasNoErrors();
        $juan = User::query()->where('email', 'om019-juan@example.test')->sole();
        $this->assertTrue($juan->hasRole(Role::OPERARIO));
        $this->assertNull($juan->client_id);
        $this->actingAs($juan)->get(route('dashboard'))->assertRedirect(route('pda.terminal'));
        foreach (['warehouse-operators.index', 'shift-board.index', 'stock.index', 'merchandise-requests.create'] as $name) {
            $this->getJson(route($name))->assertForbidden();
        }
        $this->postJson(route('merchandise-requests.store'), [])->assertForbidden();
        $this->get(route('pda.terminal'))->assertOk()->assertSee('Mis tareas');

        $this->actingAs($admin)->patch(route('warehouse-operators.update', $lead), [
            'name' => $lead->name, 'email' => $lead->email,
        ])->assertNotFound();
        $this->patch(route('warehouse-operators.update', $juan), [
            'name' => 'Juan actualizado', 'email' => $juan->email,
        ])->assertRedirect();
        $this->assertFalse($juan->fresh()->active);
    }

    public function test_classic_and_portal_orders_generate_unique_scoped_tasks_and_native_cancellation_is_reflected(): void
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        Bus::fake();
        $admin = $this->user(Role::ADMINISTRACION, 'Administración ficticia');
        $lead = $this->user(Role::ALMACEN, 'Encargado ficticio');
        $juan = $this->user(Role::OPERARIO, 'Juan ficticio');
        $pepe = $this->user(Role::OPERARIO, 'Pepe ficticio');
        [$first, $firstLocation, $firstItem, $firstStock] = $this->site('NORTE', $admin, $lead, $juan, $pepe);
        [$second, $secondLocation, $secondItem, $secondStock] = $this->site('SUR', $admin, $juan);
        $portal = $this->user(Role::CLIENTE, 'Portal ficticio', $second);
        foreach ([[$lead, $first, $firstItem, $firstStock], [$portal, $second, $secondItem, $secondStock]] as [$actor, $client, $item, $batch]) {
            $this->actingAs($actor)->post(route('merchandise-requests.store'), [
                'service_level' => 'standard_24h', 'client_id' => $client->id,
                'lines' => [['item_id' => $item->id, 'stock_pallet_id' => $batch->id, 'line_type' => 'pallet', 'quantity' => 1]],
            ])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('merchandise_requests', 2);
        $automation = app(WarehouseTaskAutomation::class);
        $this->assertSame(0, $automation->run()['created']);
        $this->enableSites($admin, [[$first, $firstLocation], [$second, $secondLocation]]);
        $this->assertSame(2, $automation->run()['created']);
        $this->assertSame(0, $automation->run()['created']);
        $task = OperationalTask::query()->where('client_id', $first->id)->sole();
        $this->assertDatabaseCount('inventory_movements', 0);

        $manager = fn (array $command) => $this->actingAs($lead)->postJson(route('shift-board.assign', $task), $command + [
            'operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version,
        ]);
        $manager(['action' => 'prioritize', 'priority' => 'urgent', 'reason' => 'Prioridad ficticia'])->assertOk()->assertJsonPath('priority', 1);
        $manager(['action' => 'assign', 'assignee_id' => $juan->id])->assertOk()->assertJsonPath('assignee_id', $juan->id);
        $commands = app(TaskCommands::class);
        $commands->acquire($juan, $task->id, ['version' => $task->fresh()->version, 'operation_key' => (string) Str::uuid()], 'synthetic-juan');
        try {
            $commands->acquire($pepe, $task->id, ['version' => $task->fresh()->version, 'operation_key' => (string) Str::uuid()], 'synthetic-pepe');
            $this->fail('Se admitió un segundo responsable para la misma tarea.');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
        $other = OperationalTask::query()->where('client_id', $second->id)->sole();
        $this->actingAs($lead)->getJson(route('shift-board.assignment', $other))->assertNotFound();
        $this->actingAs($portal)->getJson(route('shift-board.assignment', $other))->assertForbidden();

        $order = MerchandiseRequest::query()->where('client_id', $second->id)->sole();
        $hold = StockReservation::query()->create([
            'client_id' => $second->id, 'stock_pallet_id' => $secondStock->id,
            'merchandise_request_id' => $order->id, 'merchandise_request_line_id' => $order->lines()->sole()->id,
            'remaining_units' => 50, 'expires_at' => now()->addHour(),
        ]);
        $this->actingAs($portal)->patch(route('merchandise-requests.cancel', $order))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(MerchandiseRequest::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertSame(0, $hold->fresh()->remaining_units);
        $this->assertSame(1, $automation->run()['cancelled']);
        $this->assertSame(OperationalTask::CANCELLED, $other->fresh()->status);
        $this->assertSame(0, $automation->run()['cancelled']);
        $this->assertSame(100, (int) $firstStock->fresh()->quantity_units);
        $this->assertSame(100, (int) $secondStock->fresh()->quantity_units);
        $this->assertDatabaseCount('inventory_movements', 0);

        $original = MerchandiseRequest::query()->where('client_id', $first->id)->sole();
        $incomplete = $original->replicate(['request_number', 'submission_key']);
        $incomplete->save();
        $originalLine = $original->lines()->sole();
        $incomplete->lines()->save($originalLine->replicate());
        $incomplete->lines()->save($originalLine->replicate()->forceFill(['stock_pallet_id' => null]));
        $this->assertSame(['created' => 0, 'cancelled' => 0, 'review' => 1], $automation->run());
        $this->assertDatabaseMissing('operational_tasks', ['source_type' => 'order_review', 'source_id' => $incomplete->id]);
    }

    public function test_pda_inventory_rejects_wrong_location_records_differences_and_replays_without_adjusting_stock(): void
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $admin = $this->user(Role::ADMINISTRACION, 'Administración ficticia');
        $juan = $this->user(Role::OPERARIO, 'Juan ficticio');
        [$client, $location, , $stock] = $this->site('CONTEO', $admin, $juan);
        $warehouse = $location->warehouse;
        $inventory = StockInventorySession::query()->create([
            'client_id' => $client->id, 'uuid' => (string) Str::uuid(), 'mode' => StockInventorySession::MODE_VERIFICATION,
            'status' => StockInventorySession::STATUS_IN_PROGRESS, 'started_by' => $admin->id, 'started_at' => now(),
            'scope_filters' => ['client_id' => $client->id, 'warehouse_id' => $warehouse->id],
        ]);
        $row = $inventory->locations()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'location_id' => $location->id,
            'scope_key' => 'location:'.$location->id, 'location_code' => $location->code,
            'location_label' => $location->fullDisplayLabel(), 'check_state' => StockInventoryLocation::STATUS_PENDING,
        ]);
        $this->enableSites($admin, [[$client, $location]]);
        $this->assertSame(1, app(WarehouseTaskAutomation::class)->run()['created']);
        $task = OperationalTask::query()->sole();
        $this->startPda($admin, $juan, ['client_id' => $client->id, 'warehouse_id' => $warehouse->id]);
        $this->getJson(route('pda.tasks.index', ['queue' => 'mine']))->assertJsonCount(0, 'data');
        $this->getJson(route('pda.tasks.index', ['queue' => 'available']))->assertJsonPath('data.0.id', $task->id);
        $lease = $this->postJson(route('pda.tasks.acquire', $task), [
            'operation_key' => (string) Str::uuid(), 'version' => $task->version,
        ])->assertOk()->json('assignment.id');
        $url = route('pda.tasks.command', $task);
        $command = fn (array $input) => $input + ['assignment_id' => $lease, 'version' => $task->fresh()->version, 'operation_key' => (string) Str::uuid()];
        $this->postJson($url, $command(['action' => 'start']))->assertOk();
        $this->postJson($url, $command(['action' => 'pause', 'reason' => 'Pausa ficticia']))->assertOk();
        $this->postJson($url, $command(['action' => 'resume']))->assertOk();
        $detail = $this->getJson(route('pda.tasks.show', $task))->assertOk()->assertJsonPath('step.inventory.rows.0.expected', 100)->json('step');
        $capture = $command(['action' => 'confirm_step', 'step_id' => $detail['id'], 'code' => $location->code, 'observations' => [
            'inventory' => ['signature' => $detail['inventory']['signature'], 'counted' => [$stock->id => 99], 'notes' => 'Una unidad menos'],
        ]]);
        $this->postJson($url, array_replace($capture, ['code' => 'OTRA-NAVE']))->assertUnprocessable();
        $ack = $this->postJson($url, $capture)->assertOk()->assertJsonPath('status', OperationalTask::INCIDENT)
            ->assertJsonPath('confirmation.inventory_difference', true)->json();
        $this->postJson($url, $capture)->assertOk()->assertExactJson($ack);
        $this->getJson(route('pda.tasks.receipt', [$task, $capture['operation_key']]))->assertOk()->assertExactJson(['receipt' => $ack]);
        $this->assertSame(StockInventoryLocation::STATUS_NEEDS_REVIEW, $row->fresh()->check_state);
        $this->assertSame(-1, $row->fresh()->checked_snapshot[0]['delta_units']);
        $this->assertSame(100, (int) $stock->fresh()->quantity_units);
        $this->assertSame(0, DB::table('inventory_movements')->count());
    }

    public function test_receipt_label_and_loading_tasks_use_the_document_and_never_repeat_stock(): void
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        Bus::fake();
        $admin = $this->user(Role::ADMINISTRACION, 'Administración ficticia');
        $juan = $this->user(Role::OPERARIO, 'Juan ficticio');
        [$client, $location, $item] = $this->site('MUELLE', $admin, $juan);
        $scope = ['client_id' => $client->id, 'warehouse_id' => $location->warehouse_id];
        $supplier = Supplier::factory()->for($client)->create();
        $this->actingAs($admin)->post(route('goods-receipts.store'), [
            'client_id' => $client->id, 'supplier_id' => $supplier->id, 'receipt_number' => 'OM019-ENTRADA',
            'received_at' => today()->toDateString(), 'notify_on_confirmation' => '0',
            'submission_token' => (string) Str::uuid(),
            'lines' => [['item_id' => $item->id, 'sku' => $item->sku, 'lot' => 'OM019-LOTE', 'quantity_units' => 100, 'location_id' => $location->id]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $receipt = GoodsReceipt::query()->sole();
        $this->enableSites($admin, [[$client, $location]]);
        $automation = app(WarehouseTaskAutomation::class);
        $this->assertSame(1, $automation->run()['created']);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->patch(route('goods-receipts.confirm', $receipt))->assertRedirect()->assertSessionHasNoErrors();
        $move = InventoryMovement::query()->sole();
        $label = LogisticUnit::query()->create([
            'client_id' => $client->id, 'stock_pallet_id' => $move->stock_pallet_id, 'status' => LogisticUnit::ACTIVE,
            'code' => 'WMS-'.str_repeat('A', 20), 'kind' => 'pallet',
            'operation_key' => (string) Str::uuid(), 'operation_index' => 1,
            'operation_fingerprint' => hash('sha256', 'OM019-label-fixture'),
            'contents' => ['sku' => $item->sku, 'lot' => 'OM019-LOTE', 'shelf_life' => [], 'pieces' => [['quantity' => 100]]],
        ]);
        $transport = DispatchTransportService::query()->create($scope + [
            'mode' => 'subcontracted', 'carrier_name' => 'Transporte ficticio', 'carrier_tax_id' => 'OM019-ID',
            'service' => 'Laboratorio', 'zone' => 'Muelle', 'timezone' => 'Europe/Madrid', 'cutoff_time' => '16:00',
            'working_days' => [1, 2, 3, 4, 5], 'holidays' => [],
        ]);
        $manifest = DispatchManifest::query()->create($scope + [
            'transport_service_id' => $transport->id, 'departure_date' => today(), 'cutoff_at' => now()->addHour(),
            'vehicle_type' => 'rigid', 'vehicle_plate' => 'LAB019', 'created_by' => $admin->id,
        ]);
        $dispatch = GoodsDispatch::factory()->for($client)->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        $parcel = $manifest->shipments()->create(['goods_dispatch_id' => $dispatch->id, 'assigned_by' => $admin->id, 'previous_transport' => []])
            ->units()->create(['code' => $label->code, 'kind' => 'logistic_unit', 'source_reference' => 'LAB-OM019', 'quantity_units' => 100]);

        $this->assertSame(2, $automation->run()['created']);
        $this->assertSame(0, $automation->run()['created']);
        $this->startPda($admin, $juan, $scope);
        foreach (['receipt_labels', 'manifest_load'] as $source) {
            $task = OperationalTask::query()->where('source_type', $source)->sole();
            $lease = $this->postJson(route('pda.tasks.acquire', $task), [
                'operation_key' => (string) Str::uuid(), 'version' => $task->version,
            ])->assertOk()->json('assignment.id');
            $url = route('pda.tasks.command', $task);
            $command = fn (array $input) => $input + ['assignment_id' => $lease, 'version' => $task->fresh()->version, 'operation_key' => (string) Str::uuid()];
            $this->postJson($url, $command(['action' => 'start']))->assertOk();
            $step = $task->steps()->sole();
            if ($source === 'receipt_labels') {
                $this->get(route('pda.tasks.label', [$task, $step]))->assertOk()->assertSee($label->code)->assertSee('Matrícula interna');
            }
            $capture = $command(['action' => 'confirm_step', 'step_id' => $step->id, 'code' => $label->code]);
            $this->postJson($url, array_replace($capture, ['code' => 'OTRO-BULTO']))->assertUnprocessable();
            $ack = $this->postJson($url, $capture)->assertOk()->json();
            $this->postJson($url, $capture)->assertOk()->assertExactJson($ack);
            $this->postJson($url, $command(['action' => 'close']))->assertOk();
        }
        $this->getJson(route('pda.tasks.index', ['queue' => 'completed']))->assertJsonCount(2, 'data');
        $this->assertSame($juan->id, $parcel->fresh()->verified_by);
        $this->assertNull($manifest->fresh()->signed_at);
        $this->assertNull($dispatch->fresh()->sent_at);
        $this->assertSame(1, InventoryMovement::query()->count());
        $this->assertSame(200, (int) StockPallet::query()->sum('quantity_units'));
    }

    public function test_scoped_picking_creates_an_unassigned_partial_task_and_hands_off_only_confirmed_units(): void
    {
        $this->withoutVite();
        ['admin' => $admin, 'client' => $client, 'warehouse' => $warehouse, 'first' => $location, 'stock' => $stock, 'orders' => $orders, 'scope' => $scope] = PickingWaveFixture::make();
        $juan = $this->user(Role::OPERARIO, 'Juan ficticio');
        OperationalTaskScope::query()->create($scope + ['user_id' => $juan->id, 'enabled' => true]);
        $this->actingAs($admin)->post(route('packing.configure', $warehouse), ['enabled' => true])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->enableSites($admin, [[$client, $location]]);
        config(['warehouse_tasks.scopes.0.guided_picking' => true]);
        $automation = app(WarehouseTaskAutomation::class);
        $this->assertSame(2, $automation->run()['created']);
        $this->assertSame(0, $automation->run()['created']);
        $run = GuidedPickingRun::query()->where('merchandise_request_id', $orders[1]->id)->sole();
        $this->assertSame($orders[1]->id, $run->merchandise_request_id);
        $task = $run->task;
        $this->assertNull($task->assignee_id);
        $plan = $run->lines()->sole();
        $this->assertSame(6, $plan->planned_units);
        $this->startPda($admin, $juan, $scope);
        $lease = $this->postJson(route('pda.tasks.acquire', $task), [
            'operation_key' => (string) Str::uuid(), 'version' => $task->version,
        ])->assertOk()->json('assignment.id');
        $url = route('pda.tasks.command', $task);
        $command = fn (array $input) => $input + ['assignment_id' => $lease, 'version' => $task->fresh()->version, 'operation_key' => (string) Str::uuid()];
        $this->postJson($url, $command(['action' => 'start']))->assertOk();
        $this->postJson($url, $command(['action' => 'start_step', 'step_id' => $plan->operational_task_step_id]))->assertOk();
        $capture = $command(['action' => 'confirm_step', 'step_id' => $plan->operational_task_step_id, 'observations' => [
            'article' => $plan->plan['sku'], 'location' => $location->code, 'lot' => $plan->plan['lot'],
            'quantity_units' => 4, 'shortage' => 'Dos unidades quedan pendientes en el ensayo.',
        ]]);
        $this->postJson($url, $capture)->assertOk()->assertJsonPath('confirmation.quantity_units', 4);
        $this->postJson($url, $capture)->assertOk();
        $this->postJson($url, $command(['action' => 'close']))->assertOk();
        $this->assertSame(4, array_sum($run->fresh()->handoff['quantities']));
        $this->assertSame(2, array_sum($run->fresh()->handoff['pending']));
        $this->assertDatabaseCount('packing_jobs', 1);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertSame(30, (int) $stock[0]->fresh()->quantity_units);
        $this->assertSame(6, (int) StockReservation::query()->where('merchandise_request_id', $orders[1]->id)->sum('remaining_units'));
    }

    private function user(string $role, string $name, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())
            ->create(['name' => $name, 'client_id' => $client?->id, 'active' => true]);
    }

    private function site(string $code, User ...$users): array
    {
        $client = Client::factory()->create(['code' => 'OM019-'.$code, 'name' => 'Cliente ficticio '.$code]);
        $warehouse = Warehouse::factory()->for($client)->create(['name' => 'Nave ficticia '.$code]);
        $location = Location::factory()->for($warehouse)->create(['code' => 'OM-'.$code]);
        $item = Item::factory()->for($client)->create(['sku' => 'SKU-'.$code, 'units_per_pallet' => 50]);
        $stock = StockPallet::factory()->for($item)->for($location)->create([
            'client_id' => $client->id, 'units_per_pallet' => 50, 'quantity_units' => 100,
            'full_pallets' => 2, 'peaks_count' => 0, 'peak_1' => 0, 'peak_2' => 0, 'peak_3' => 0,
            'peak_4' => 0, 'peak_5' => 0, 'peak_6' => 0, 'peak_7' => 0,
        ]);
        foreach ($users as $user) {
            OperationalTaskScope::query()->create(['client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'user_id' => $user->id, 'enabled' => true]);
        }

        return [$client, $location, $item, $stock];
    }

    private function enableSites(User $admin, array $sites): void
    {
        config(['warehouse_tasks.scopes' => collect($sites)->map(fn (array $site) => [
            'client_id' => $site[0]->id, 'warehouse_id' => $site[1]->warehouse_id, 'enabled' => true,
            'since' => now()->subMinute()->toIso8601String(), 'supervisor_id' => $admin->id,
        ])->all()]);
    }

    private function startPda(User $admin, User $operator, array $scope): void
    {
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $device = $this->actingAs($admin)->postJson(route('pda.devices.store'), $scope + ['label' => 'PDA ficticia OM-019'])
            ->assertOk()->getCookie(PdaIdentity::DEVICE_COOKIE)->getValue();
        $this->postJson(route('pda.pins.store'), $scope + ['user_id' => $operator->id, 'pin' => '654321', 'pin_confirmation' => '654321'])->assertOk();
        $this->app['auth']->forgetGuards();
        $session = $this->withCookie(PdaIdentity::DEVICE_COOKIE, $device)
            ->postJson(route('pda.login'), ['email' => $operator->email, 'pin' => '654321'])
            ->assertOk()->getCookie(PdaIdentity::SESSION_COOKIE)->getValue();
        $this->withCookie(PdaIdentity::SESSION_COOKIE, $session);
    }
}
