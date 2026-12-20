<?php

namespace Tests\Feature;

use App\Models\BillingServiceWork;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DailyOperations\BillingWork;
use App\Services\DailyOperations\LogisticsBilling;
use App\Services\OperationalTasks\TaskCommands;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class BillingIncidentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->travelTo(now()->setDate(2026, 11, 20));
    }

    public function test_billing_incidents_keep_draft_amounts_separate_and_export_only_the_authorized_filter(): void
    {
        $client = Client::factory()->create(['name' => 'Cliente ODM de laboratorio']);
        $other = Client::factory()->create(['name' => 'Otro cliente de laboratorio']);
        $admin = $this->actor(Role::ADMINISTRACION, $client);
        $otherAdmin = $this->actor(Role::ADMINISTRACION, $other);
        $warehouseUser = $this->actor(Role::ALMACEN, $client);
        $billing = app(LogisticsBilling::class);
        $receipt = $this->receipt($client, 'REC-OM004');
        $this->receipt($other, 'REC-OTRO-AMBITO');
        $dispatch = GoodsDispatch::factory()->for($client)->create([
            'created_by' => $admin->id, 'status' => GoodsDispatch::STATUS_SENT, 'sent_at' => '2026-11-18 10:00:00',
        ]);
        $extra = $this->service();
        $this->rate($client, $admin, DB::table('billing_services')->where('code', 'DISPATCH')->sole(), 'parcel', '3');
        $this->rate($client, $admin, DB::table('billing_services')->where('source', 'storage')->sole(), 'pallet_day', '1');
        $this->rate($client, $admin, $extra, 'hour', '6,25');
        $billing->addExtra($client, $extra, [
            'performed_on' => '2026-11-18', 'operation_key' => (string) Str::uuid(), 'quantity' => '2,5',
            'reference' => '=Referencia-CSV', 'evidence' => 'Evidencia interna del laboratorio',
        ], $admin);
        $billing->refresh($client, '2026-11-01', $admin);
        $billing->refresh($other, '2026-11-01', $otherAdmin);
        $operations = DB::table('billing_operations')->count();
        $scope = ['client_id' => $client->id, 'month' => '2026-11'];
        $url = route('logistics-billing.incidents', $scope);
        $export = route('logistics-billing.incidents', $scope + ['kind' => 'period_review', 'format' => 'csv']);

        $this->actingAs($warehouseUser)->get($url)->assertForbidden();
        $this->get($export)->assertForbidden();
        $this->actingAs($otherAdmin)->get($url)->assertNotFound();
        $this->get($export)->assertNotFound();
        $this->actingAs($admin)->get(route('logistics-billing.index', $scope))->assertOk()->assertSee($url);

        $page = $this->get($url)->assertOk()->assertSee('Incidencias de preliquidación')->assertSee(route('goods-receipts.show', $receipt))
            ->assertSee(route('dispatches.show', $dispatch))->assertSee('Unidad pendiente de acreditar')
            ->assertSee('Día sin medición acreditada.')->assertSee('15,63 €')
            ->assertSee(route('logistics-billing.index', $scope).'#simular-tarifa')
            ->assertDontSee('REC-OTRO-AMBITO')->assertDontSee('Otro cliente de laboratorio')
            ->assertDontSee('Evidencia interna del laboratorio');
        $this->assertSame(['measurement' => 3, 'period_review' => 1, 'rate' => 1], $page->viewData('counts')->sortKeys()->all());
        $this->get(route('logistics-billing.incidents', $scope + ['kind' => 'rate']))->assertOk()
            ->assertSee('REC-OM004')->assertDontSee('=Referencia-CSV')->assertDontSee('Día sin medición acreditada.');
        $this->get(route('logistics-billing.incidents', ['month' => '2026-10'] + $scope))
            ->assertOk()->assertDontSee('REC-OM004')->assertSee('No hay incidencias');

        $download = $this->get($export)->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('Cache-Control', 'no-store, private');
        $csv = $download->streamedContent();
        $this->assertStringContainsString("'=Referencia-CSV", $csv);
        $this->assertStringContainsString('15,63', $csv);
        $this->assertStringNotContainsString('REC-OM004', $csv);
        $this->assertStringNotContainsString('Evidencia interna', $csv);
        $this->assertStringNotContainsString('Estimación', $csv);
        $this->assertDatabaseCount('billing_operations', $operations);
        $this->assertDatabaseCount('billing_external_documents', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_scoped_closed_work_can_be_reviewed_from_the_queue_once_and_consolidated_rows_leave_the_queue(): void
    {
        $client = Client::factory()->create();
        $admin = $this->actor(Role::ADMINISTRACION, $client);
        $operator = $this->actor(Role::ALMACEN, $client);
        $otherAdmin = $this->actor(Role::SUPERADMIN);
        $warehouse = Warehouse::factory()->for($client)->create(['code' => 'OM004-VISIBLE', 'name' => 'Nave de ensayo habilitada']);
        $otherWarehouse = Warehouse::factory()->for($client)->create(['code' => 'OM004-RESERVADA', 'name' => 'Nave de ensayo reservada']);
        foreach ([$admin, $operator] as $actor) {
            OperationalTaskScope::query()->create([
                'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
            ]);
        }
        OperationalTaskScope::query()->create([
            'user_id' => $operator->id, 'client_id' => $client->id, 'warehouse_id' => $otherWarehouse->id, 'enabled' => true,
        ]);
        $service = $this->service();
        $work = $this->closedWork($client, $warehouse, $admin, $operator, $service, 'Servicio cerrado visible');
        $inaccessible = $this->closedWork($client, $otherWarehouse, $otherAdmin, $operator, $service, 'Servicio cerrado ajeno a la nave');
        $scope = ['client_id' => $client->id, 'month' => '2026-11'];
        $url = route('logistics-billing.incidents', $scope + ['kind' => 'work_review']);
        $approval = route('logistics-billing.work.approve', $work->source_id);
        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Servicio cerrado visible')
            ->assertSee(route('operational-tasks.show', $work))->assertSee($approval)
            ->assertDontSee(route('operational-tasks.show', $inaccessible))
            ->assertDontSee('Servicio cerrado ajeno a la nave');
        $this->get(route('operational-tasks.show', $work))->assertOk();
        $this->get(route('operational-tasks.show', $inaccessible))->assertNotFound();
        $csv = $this->get($url.'&format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Servicio cerrado visible', $csv);
        $this->assertStringNotContainsString('Servicio cerrado ajeno a la nave', $csv);

        $review = $scope + ['quantity' => '2', 'evidence' => 'Parte ficticio revisado', 'return_to_incidents' => '1'];
        $this->post($approval, $review)->assertRedirect($url)->assertSessionHasNoErrors();
        $this->post($approval, $review)->assertRedirect($url)->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertDontSee('Servicio cerrado visible');
        $this->get(route('logistics-billing.incidents', $scope + ['kind' => 'rate']))->assertOk()
            ->assertSee('Servicio cerrado visible')->assertSee('Sin tarifa vigente');
        $this->assertSame(1, DB::table('billing_operations')->where('source_key', 'work:'.$work->source_id)->count());

        $this->rate($client, $admin, $service, 'hour', '5,10');
        $period = app(LogisticsBilling::class)->preview($client, '2026-11-01');
        $this->assertSame(1020, $period['total']);
        $this->travelTo(now()->setDate(2026, 12, 3));
        $this->post(route('logistics-billing.close'), $scope + [
            'review_key' => $period['review_key'], 'review_note' => 'Cierre ficticio OM-004',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('logistics-billing.incidents', $scope))->assertOk()->assertSee('El período está consolidado')
            ->assertDontSee('Servicio cerrado visible')->assertDontSee('10,20 €');
        $this->actingAs($otherAdmin)->get($url)->assertOk()->assertSee('Servicio cerrado ajeno a la nave')
            ->assertDontSee(route('logistics-billing.work.approve', $inaccessible->source_id));
        $this->assertSame(0, InventoryMovement::query()->count());
    }

    private function actor(string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create(['client_id' => $client?->id]);
    }

    private function receipt(Client $client, string $number): GoodsReceipt
    {
        return GoodsReceipt::factory()->for($client)->create([
            'receipt_number' => $number, 'status' => GoodsReceipt::STATUS_CONFIRMED, 'received_at' => '2026-11-18',
        ]);
    }

    private function service(): object
    {
        DB::table('billing_services')->insert([
            'code' => 'OM004-SERVICIO', 'name' => 'Servicio ficticio OM-004', 'source' => 'extra', 'unit' => 'hour',
        ]);

        return DB::table('billing_services')->where('code', 'OM004-SERVICIO')->sole();
    }

    private function rate(Client $client, User $admin, object $service, string $unit, string $price): void
    {
        app(LogisticsBilling::class)->addRate($client, $service, [
            'valid_from' => '2026-11-18', 'unit' => $unit, 'price' => $price, 'minimum' => '0',
            'round_step' => '0,5', 'surcharge' => '0',
        ], $admin);
    }

    private function closedWork(Client $client, Warehouse $warehouse, User $admin, User $operator, object $service, string $reference): OperationalTask
    {
        app(BillingWork::class)->create($client, [
            'service_id' => $service->id, 'warehouse_id' => $warehouse->id, 'operation_key' => (string) Str::uuid(),
            'reference' => $reference, 'instruction' => 'Ejecutar servicio ficticio',
        ], $admin);
        $work = BillingServiceWork::query()->where('reference', $reference)->sole();
        $task = OperationalTask::query()->where('source_type', BillingServiceWork::SOURCE)->where('source_id', $work->id)->sole();
        $commands = app(TaskCommands::class);
        $session = hash('sha256', 'pda-laboratorio-om004');
        $assignment = $commands->acquire($operator, $task->id, [
            'operation_key' => (string) Str::uuid(), 'version' => $task->version,
        ], $session)['assignment']['id'];
        foreach (['start', 'confirm_step', 'close'] as $action) {
            $commands->execute($operator, $task->id, [
                'operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version,
                'action' => $action, 'assignment_id' => $assignment, 'step_id' => $action === 'confirm_step' ? $task->steps()->sole()->id : null,
            ], $session);
        }

        return $task->fresh();
    }
}
