<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Activity\OperatorActivity;
use App\Services\Audit\AuditLogService;
use App\Services\Inventory\InventoryMovementService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperatorActivityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The module can be tested independently before wiring it into the authenticated web group.
        if (! Route::has('operators.activity.index')) {
            Route::middleware(['web', 'auth'])->group(base_path('routes/operators-activity.php'));
            Route::getRoutes()->refreshNameLookups();
        }

        $this->seed(RoleSeeder::class);
        $this->withoutVite();
    }

    public function test_period_report_uses_recorded_actor_and_counted_operations_even_after_deactivation(): void
    {
        $admin = $this->makeUserWithRole(Role::ADMINISTRACION);
        $operator = $this->makeUserWithRole(Role::ALMACEN);
        $operator->update(['name' => 'Operaria histórica']);
        $secondWorker = $this->makeUserWithRole(Role::ALMACEN);
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create(['name' => 'Nave control']);
        $anotherWarehouse = Warehouse::factory()->for($client)->create();
        $receipt = GoodsReceipt::factory()->for($client)->create(['receipt_number' => 'INC010-ENT-01']);
        $audit = app(AuditLogService::class);
        $snapshot = ['warehouse_ids' => [$warehouse->id, $anotherWarehouse->id], 'quantity_units' => 80];
        $created = $audit->record('goods_receipt_created', 'goods_receipts', 'Entrada documental ficticia.',
            auditable: $receipt, user: $operator, clientId: $client->id, metadata: $snapshot);
        $audit->record('goods_receipt_confirmed', 'goods_receipts', 'Entrada confirmada ficticia.',
            auditable: $receipt, user: $operator, clientId: $client->id, metadata: $snapshot);
        $audit->record('operational_task_assign', 'operational_tasks', 'Tarea simplemente asignada.',
            auditable: $receipt, user: $secondWorker, clientId: $client->id);
        $audit->record('operator_deactivated', 'warehouse_operators', 'Cuenta desactivada por Administración.',
            auditable: $operator, user: $admin, newValues: ['active' => false, 'password' => 'valor-privado-de-prueba']);
        $operator->update(['name' => 'Operaria actual', 'active' => false]);

        $result = $this->actingAs($admin)->get(route('operators.activity.index', [
            'worker_id' => $operator->id, 'warehouse_id' => $warehouse->id, 'document' => 'INC010-ENT',
        ]))->assertOk()->assertSee('Control de actividad de operarios')->assertSee('Operaria histórica')
            ->assertSee('Operaria actual (inactivo)')->assertSee('80 uds.')->assertDontSee('Tarea simplemente asignada');
        $result->assertViewHas('summary', fn ($summary) => $summary->count() === 1 && (int) $summary->first()->receipts === 1);
        $this->get(route('operators.activity.index', ['worker_id' => $operator->id]))
            ->assertOk()->assertSee('Cuenta desactivada por Administración.');
        $this->get(route('operators.activity.show', ['audit', $created->id]))
            ->assertOk()->assertSee('Nave control')->assertSee('80')->assertDontSee('valor-privado-de-prueba');
    }

    public function test_relocation_keeps_from_and_to_warehouse_and_actual_pallet_count(): void
    {
        $operator = $this->makeUserWithRole(Role::ALMACEN);
        $client = Client::factory()->create();
        $from = Warehouse::factory()->for($client)->create(['name' => 'Origen exacto']);
        $to = Warehouse::factory()->for($client)->create(['name' => 'Destino exacto']);
        $before = ['client_id' => $client->id, 'warehouse_id' => $from->id, 'units' => 300, 'full_pallets' => 3, 'sku' => 'SKU-REUBICADO'];
        $move = app(InventoryMovementService::class)->record(
            $before, array_replace($before, ['warehouse_id' => $to->id]), InventoryMovement::TRANSFER,
            'inc010-transfer-fixture', (string) Str::uuid(), user: $operator,
        );
        $activity = app(OperatorActivity::class);
        $query = $activity->query(['warehouse_id' => $from->id, 'reference' => 'SKU-REUBICADO']);
        $row = $query->sole();
        $this->assertSame($operator->id, (int) $row->actor_id);
        $this->assertSame(300, (int) $row->units);
        $this->assertSame(3, (int) $activity->summary($query)->sole()->pallets);
        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))->get(route('operators.activity.show', ['movement', $move->id]))
            ->assertOk()->assertSee('Origen exacto')->assertSee('Destino exacto');
    }

    public function test_operators_are_denied_and_client_scoped_administration_cannot_see_other_clients(): void
    {
        $worker = $this->makeUserWithRole(Role::ALMACEN);
        $client = Client::factory()->create();
        $otherClient = Client::factory()->create();
        $admin = $this->makeUserWithRole(Role::ADMINISTRACION);
        $admin->update(['client_id' => $client->id]);
        $audit = app(AuditLogService::class);
        $allowed = $audit->record('stock_count_read', 'stock_inventory', 'Recuento autorizado de prueba.', user: $worker, clientId: $client->id);
        $hidden = $audit->record('stock_count_read', 'stock_inventory', 'Recuento ajeno de prueba.', user: $worker, clientId: $otherClient->id);
        $this->actingAs($worker)->get(route('operators.activity.index'))->assertForbidden();
        $this->get(route('operators.activity.show', ['audit', $allowed->id]))->assertForbidden();
        $this->actingAs($admin)->get(route('operators.activity.index'))->assertOk()
            ->assertSee('Recuento autorizado de prueba.')->assertDontSee('Recuento ajeno de prueba.');
        $this->get(route('operators.activity.show', ['audit', $hidden->id]))->assertNotFound();
    }

    private function makeUserWithRole(string $slug): User
    {
        return User::factory()->for(Role::query()->where('slug', $slug)->firstOrFail())->create();
    }
}
