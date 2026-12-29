<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\TrainingImportPreview;
use App\Models\TrainingWorkspace;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Training\TrainingMetrics;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TrainingLabTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        config(['training.enabled' => true]);
        $this->travelTo(now()->setDate(2026, 12, 18)->setTime(8, 0));
    }

    public function test_profile_permissions_and_module_switches_hold_across_clients_and_scopes(): void
    {
        $pallets = $this->workspace('LAB-Palés', 'pallets', ['picking', 'packing']);
        $units = $this->workspace('LAB-Unidades', 'units', ['picking', 'packing']);
        $worker = $this->person(Role::ALMACEN, $pallets);
        $unitWorker = $this->person(Role::ALMACEN, $units);
        $holder = $this->person(Role::CLIENTE, $pallets, scoped: false);
        $this->enablePacking($units);

        config(['training.enabled' => false]);
        $this->actingAs($worker)->get(route('training.index'))->assertNotFound();
        config(['training.enabled' => true]);

        $this->get(route('training.index'))->assertOk()->assertSeeText('Picking de palés completos')
            ->assertDontSeeText('Picking por unidades')->assertDontSeeText('LAB-Unidades')->assertDontSeeText('Packing y etiquetado de palés');
        $this->get(route('training.lesson', [$pallets, 'picking-units']))->assertNotFound();
        $this->post(route('training.respond', [$pallets, 'picking-units']), ['revision' => 0, 'answer' => 'sixteen'])->assertNotFound();
        $this->get(route('training.lesson', [$units, 'picking-units']))->assertNotFound();
        $this->get(route('training.supervise', $pallets))->assertForbidden();
        $this->get(route('training.setup'))->assertForbidden();
        $this->get(route('training.index', ['workspace' => $units->id]))->assertNotFound();

        $this->actingAs($unitWorker)->get(route('training.index'))->assertOk()->assertSeeText('Picking por unidades')
            ->assertSeeText('Packing de pedidos unitarios')->assertDontSeeText('Picking de palés completos');
        $units->update(['modules' => ['picking']]);
        $this->get(route('training.lesson', [$units, 'packing-units']))->assertNotFound();

        Item::factory()->for($pallets->client)->create(['merchandise_management_mode' => 'units']);
        $this->actingAs($worker)->get(route('training.index'))->assertOk()->assertSeeText('Picking de palés completos')
            ->assertSeeText('Picking por unidades');
        $this->actingAs($holder)->get(route('training.index'))->assertOk()->assertSeeText('Seguimiento de pedidos en el portal')
            ->assertDontSeeText('Mi actividad verificada')->assertDontSeeText('LAB-Unidades');
        $this->get(route('training.lesson', [$pallets, 'picking-pallets']))->assertNotFound();
        $unbound = User::factory()->withRole(Role::query()->where('slug', Role::CLIENTE)->firstOrFail())->create();
        $this->actingAs($unbound)->get(route('training.index'))->assertForbidden();
        $this->assertDatabaseCount('training_progress', 0);
    }

    public function test_training_preview_and_guided_completion_never_apply_operational_stock(): void
    {
        $workspace = $this->workspace('LAB-Arranque', 'pallets');
        $this->enablePacking($workspace);
        $manager = $this->person(Role::ADMINISTRACION, $workspace);
        $learner = $this->person(Role::ALMACEN, $workspace);
        $scope = ['scope' => $workspace->client_id.':'.$workspace->warehouse_id, 'lab_name' => 'LAB-Escuela', 'device_label' => 'LAB-PDA-03',
            'modules' => ['recepcion', 'ubicacion', 'picking', 'packing', 'expedicion']];
        $this->actingAs($manager)->post(route('training.setup.store'), $scope)->assertRedirect(route('training.setup', ['workspace' => $workspace->id]));
        $setup = route('training.setup', ['workspace' => $workspace->id]);
        $previewRoute = route('training.preview', $workspace);
        $apply = route('training.apply', $workspace);
        $header = "referencia;codigo;ubicacion;unidades\n";
        $valid = "LAB-CAJA;LAB-EAN-01;LAB-A01;24\n";
        $this->post($previewRoute, ['csv' => $header.$valid."REAL-CAJA;LAB-EAN-02;LAB-A02;12\nLAB-CAJA;LAB-DUP;LAB-A03;5"])
            ->assertRedirect();
        $invalid = TrainingImportPreview::query()->latest('id')->firstOrFail();
        $this->get($setup.'&preview='.$invalid->public_id)->assertOk()->assertSeeText('Fila 3')->assertSeeText('Fila 4');
        $this->from($setup)->post($apply, ['preview' => $invalid->public_id])->assertSessionHasErrors('csv');
        $this->assertNull($workspace->fresh()->scenario_items);
        $this->post($previewRoute, ['csv' => $header.$valid])->assertRedirect();
        $preview = TrainingImportPreview::query()->latest('id')->firstOrFail();
        $this->actingAs($learner)->post($apply, ['preview' => $preview->public_id])->assertForbidden();
        $this->actingAs($manager)->post($apply, ['preview' => $preview->public_id])->assertSessionHas('status');
        $revision = $workspace->fresh()->revision;
        $this->post($apply, ['preview' => $preview->public_id])->assertSessionHas('status');
        $this->assertSame($revision, $workspace->fresh()->revision);
        $this->assertSame(24, $workspace->fresh()->scenario_items[0]['units']);

        $this->post($previewRoute, ['csv' => $header.$valid])->assertRedirect();
        $stale = TrainingImportPreview::query()->latest('id')->firstOrFail();
        $this->post(route('training.setup.store'), $scope)->assertRedirect();
        $this->from($setup)->post($apply, ['preview' => $stale->public_id])->assertSessionHasErrors('csv');

        $this->actingAs($learner)->get(route('training.lesson', [$workspace, 'recepcion']))->assertOk()->assertSeeText('LAB-EAN-01');
        $answer = route('training.respond', [$workspace, 'recepcion']);
        $this->post($answer, ['revision' => 0, 'answer' => 'admit'])->assertSessionHas('training_status', 'retry');
        $this->post($answer, ['revision' => 0, 'answer' => 'admit'])->assertSessionHas('training_status', 'unchanged');
        $this->post($answer, ['revision' => 1, 'answer' => 'hold'])->assertSessionHas('training_status', 'completed');
        $this->post($answer, ['revision' => 1, 'answer' => 'hold'])->assertSessionHas('training_status', 'completed');
        $this->post(route('training.respond', [$workspace, 'ubicacion']), ['revision' => 0, 'answer' => 'change'])->assertSessionHas('training_status', 'completed');
        $this->post(route('training.respond', [$workspace, 'picking-pallets']), ['revision' => 0, 'answer' => 'one'])->assertSessionHas('training_status', 'completed');
        $this->post(route('training.respond', [$workspace, 'expedicion']), ['revision' => 0, 'answer' => 'reject'])->assertSessionHas('training_status', 'completed');
        $this->post(route('training.respond', [$workspace, 'packing-pallets']), ['revision' => 0, 'answer' => 'stop'])->assertSessionHas('training_status', 'completed');
        $this->get(route('training.index'))->assertSeeText('5 de 7 prácticas completadas');
        $this->assertDatabaseCount('training_progress', 5);
        $this->assertDatabaseHas('training_progress', ['lesson' => 'recepcion', 'revision' => 2, 'corrections' => 1]);
        foreach (['items', 'stock_pallets', 'inventory_movements', 'goods_receipts', 'packing_jobs', 'goods_dispatches'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_partial_dispatch_practice_checks_ordered_steps_and_restarts_only_the_current_attempt(): void
    {
        $workspace = $this->workspace('LAB-Parcial', 'units', ['expedicion']);
        $worker = $this->person(Role::ALMACEN, $workspace);
        $peer = $this->person(Role::ALMACEN, $workspace);
        $key = 'expedicion-parcial-almacen';
        $lesson = route('training.lesson', [$workspace, $key]);
        $respond = route('training.respond', [$workspace, $key]);
        $restart = route('training.restart', [$workspace, $key]);

        $this->actingAs($peer)->post($respond, ['revision' => 0, 'answer' => 'isolate'])->assertSessionHas('training_status', 'advance');
        $this->actingAs($worker)->get($lesson)->assertOk()->assertSeeText('Paso 1 de 2')->assertSeeText('LAB-PED-010');
        $this->post($restart, ['revision' => 0])->assertSessionHas('training_status', 'unchanged');
        $this->from($lesson)->post($respond, ['revision' => 0, 'answer' => 'actual'])->assertSessionHasErrors('answer');
        $this->assertDatabaseCount('training_progress', 1);
        $this->post($respond, ['revision' => 0, 'answer' => 'substitute'])->assertSessionHas('training_status', 'retry');
        $this->get($lesson)->assertSeeText('Inténtalo de nuevo')->assertSeeText('Paso 1 de 2');
        $this->post($respond, ['revision' => 1, 'answer' => 'isolate'])->assertSessionHas('training_status', 'advance');
        $this->get($lesson)->assertSeeText('Paso 2 de 2');
        $this->post($respond, ['revision' => 1, 'answer' => 'isolate'])->assertSessionHas('training_status', 'unchanged');
        $this->post($respond, ['revision' => 2, 'answer' => 'planned'])->assertSessionHas('training_status', 'retry');
        $this->get($lesson)->assertSeeText('Paso 2 de 2')->assertSeeText('unidades realmente cargadas');
        $this->post($respond, ['revision' => 3, 'answer' => 'actual'])->assertSessionHas('training_status', 'completed');
        $this->get($lesson)->assertSeeText('10 unidades solicitadas, 7 expedidas y 3 pendientes')->assertSeeText('Correcciones de práctica · 2');
        $this->post($restart, ['revision' => 3])->assertSessionHas('training_status', 'unchanged');
        $this->post($restart, ['revision' => 4])->assertSessionHas('training_status', 'restarted');
        $this->get($lesson)->assertSeeText('Práctica reiniciada')->assertSeeText('Paso 1 de 2')->assertDontSeeText('Práctica completada');
        $this->post($respond, ['revision' => 4, 'answer' => 'isolate'])->assertSessionHas('training_status', 'unchanged');
        $this->post($restart, ['revision' => 4])->assertSessionHas('training_status', 'unchanged');
        $this->assertDatabaseHas('training_progress', ['user_id' => $worker->id, 'lesson' => $key, 'step' => 0, 'revision' => 5, 'corrections' => 0, 'completed_at' => null]);
        $this->assertDatabaseHas('training_progress', ['user_id' => $peer->id, 'lesson' => $key, 'step' => 1, 'revision' => 1]);
        foreach (['merchandise_requests', 'goods_dispatches', 'inventory_movements', 'stock_pallets', 'packing_jobs'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_partial_dispatch_practice_requires_the_current_role_active_scope_and_lab_flag(): void
    {
        $workspace = $this->workspace('LAB-Roles', 'units', ['expedicion']);
        $foreign = $this->workspace('LAB-Ajeno', 'units', ['expedicion']);
        $manager = $this->person(Role::ADMINISTRACION, $workspace);
        $holder = $this->person(Role::CLIENTE, $workspace, scoped: false);
        $delegated = $this->person(Role::CLIENTE, $workspace, scoped: false);
        $delegated->forceFill(['portal_permissions' => ['reports']])->save();
        $office = 'expedicion-parcial-administracion';
        $client = 'expedicion-parcial-cliente';
        $restart = route('training.restart', [$workspace, $client]);

        $this->actingAs($manager)->get(route('training.index'))->assertOk()->assertSeeText('Expedición parcial · Administración')
            ->assertDontSeeText('Expedición parcial · Almacén')->assertDontSeeText('Expedición parcial · Cliente');
        $this->post(route('training.respond', [$workspace, $office]), ['revision' => 0, 'answer' => 'partial'])->assertSessionHas('training_status', 'advance');
        $this->post(route('training.respond', [$workspace, $office]), ['revision' => 1, 'answer' => 'pending'])->assertSessionHas('training_status', 'completed');
        $this->post(route('training.restart', [$workspace, 'expedicion']), ['revision' => 0])->assertNotFound();
        $this->post($restart, ['revision' => 0])->assertNotFound();
        $this->actingAs($holder)->get(route('training.index'))->assertOk()->assertSeeText('Expedición parcial · Cliente')
            ->assertDontSeeText('Expedición parcial · Administración');
        $this->get(route('training.lesson', [$foreign, $client]))->assertNotFound();
        $this->post(route('training.restart', [$foreign, $client]), ['revision' => 0])->assertNotFound();
        $this->post(route('training.respond', [$workspace, $client]), ['revision' => 0, 'answer' => 'shipped'])->assertSessionHas('training_status', 'advance');
        $this->post(route('training.respond', [$workspace, $client]), ['revision' => 1, 'answer' => 'three'])->assertSessionHas('training_status', 'completed');
        $this->actingAs($delegated)->post($restart, ['revision' => 2])->assertForbidden();

        $this->actingAs($holder);
        config(['training.enabled' => false]);
        $this->post($restart, ['revision' => 2])->assertNotFound();
        config(['training.enabled' => true]);
        $this->app->detectEnvironment(fn () => 'production');
        $token = Str::random(40);
        $this->withSession(['_token' => $token])->post($restart, ['revision' => 2, '_token' => $token])->assertNotFound();
        $this->post(route('training.respond', [$workspace, $client]), ['revision' => 2, 'answer' => 'three', '_token' => $token])->assertNotFound();
        $this->assertDatabaseHas('training_progress', ['user_id' => $holder->id, 'lesson' => $client, 'step' => 2, 'revision' => 2]);
        $this->assertDatabaseCount('training_progress', 2);
    }

    public function test_goals_and_indicators_require_authorized_unique_closures_and_evidence(): void
    {
        $workspace = $this->workspace('LAB-Turno', 'pallets', ['recepcion', 'packing']);
        $other = $this->workspace('LAB-Ajena', 'units', ['recepcion']);
        $this->enablePacking($workspace);
        $manager = $this->person(Role::ADMINISTRACION, $workspace);
        $worker = $this->person(Role::ALMACEN, $workspace);
        $colleague = $this->person(Role::ALMACEN, $workspace);
        $verified = $this->task($workspace, $worker, 1, OperationalTask::CLOSED);
        $verified->steps()->create(['position' => 1, 'kind' => 'physical', 'instruction' => 'Verifica lote de ensayo',
            'required' => true, 'status' => 'confirmed', 'evidence_type' => 'inventory_movement', 'evidence_id' => 1]);
        $this->event($verified, $worker, 'close');
        $this->event($verified, $worker, 'close');
        $this->event($verified, $worker, 'reconcile_step');
        $unverified = $this->task($workspace, $worker, 2, OperationalTask::CLOSED);
        $this->event($unverified, $worker, 'close');
        $uncorroborated = $this->task($workspace, $worker, 3, OperationalTask::CLOSED);
        $this->event($uncorroborated, $colleague, 'close');
        $theirTask = $this->task($workspace, $colleague, 4, OperationalTask::CLOSED);
        $this->event($theirTask, $colleague, 'close');
        $foreign = $this->task($other, $worker, 5, OperationalTask::CLOSED);
        $this->event($foreign, $worker, 'close');
        $incident = $this->task($workspace, $worker, 6, OperationalTask::INCIDENT);
        $this->event($incident, $worker, 'incident');
        $this->event($incident, $worker, 'incident');
        $this->event($this->task($workspace, $colleague, 7, OperationalTask::INCIDENT), $colleague, 'incident');

        $this->packingJob($workspace, $worker);
        $metrics = app(TrainingMetrics::class);
        $mine = $metrics->read($worker, $workspace);
        $this->assertSame(['completed' => 2, 'verified' => 1, 'corrected' => 1], $mine['counts']['recepcion']);
        $this->assertSame(['completed' => 1, 'verified' => 1, 'corrected' => 1], $mine['counts']['packing']);
        $this->assertSame([], $mine['recognitions']);
        $this->assertCount(1, $mine['incidents']);
        $this->assertTrue($mine['incidents'][0]['open']);
        $this->assertCount(2, $metrics->read($manager, $workspace, supervisor: true)['incidents']);

        $goal = route('training.goal', $workspace);
        $this->actingAs($worker)->post($goal, ['activity' => 'recepcion', 'target' => 1])->assertForbidden();
        $this->actingAs($manager)->post($goal, ['activity' => 'recepcion', 'target' => 1])->assertConflict();
        $workspace->update(['recognitions_enabled' => true]);
        $this->post($goal, ['activity' => 'recepcion', 'target' => 1])->assertSessionHas('status');
        $this->post($goal, ['activity' => 'packing', 'target' => 2])->assertSessionHas('status');
        $team = $metrics->read($manager, $workspace->fresh(), supervisor: true);
        $this->assertSame(3, $team['counts']['recepcion']['completed']);
        $this->assertTrue($team['recognitions']['recepcion']['achieved']);
        $this->assertFalse($team['recognitions']['packing']['achieved']);
        $this->get(route('training.supervise', $workspace))->assertOk()->assertSeeText('Cumplido')->assertDontSeeText($worker->name);
        $workspace->update(['recognitions_enabled' => false]);
        $this->assertSame([], $metrics->read($manager, $workspace->fresh(), supervisor: true)['recognitions']);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_inventory_practice_is_opt_in_and_keeps_each_role_on_its_own_checks(): void
    {
        $workspace = $this->workspace('LAB-Recuento', 'units', ['ubicacion']);
        $manager = $this->person(Role::ADMINISTRACION, $workspace);
        $worker = $this->person(Role::ALMACEN, $workspace);
        $holder = $this->person(Role::CLIENTE, $workspace, scoped: false);
        $office = 'recuento-ciego-administracion';
        $floor = 'recuento-ciego-almacen';
        $officeUrl = route('training.lesson', [$workspace, $office]);
        $floorUrl = route('training.lesson', [$workspace, $floor]);
        $officeAnswer = route('training.respond', [$workspace, $office]);
        $floorAnswer = route('training.respond', [$workspace, $floor]);

        $this->actingAs($manager)->get(route('training.index'))->assertOk()->assertDontSeeText('Recuento ciego');
        $this->get($officeUrl)->assertNotFound();
        $this->get(route('training.setup', ['workspace' => $workspace->id]))->assertOk()->assertSeeText('Inventario');
        $modules = ['recepcion', 'ubicacion', 'picking', 'packing', 'expedicion', 'inventario'];
        $this->post(route('training.setup.store'), ['scope' => $workspace->client_id.':'.$workspace->warehouse_id,
            'lab_name' => $workspace->lab_name, 'device_label' => $workspace->device_label, 'modules' => $modules, 'recognitions_enabled' => true])
            ->assertRedirect(route('training.setup', ['workspace' => $workspace->id]));
        $this->assertSame($modules, $workspace->fresh()->modules);
        $this->assertArrayNotHasKey('inventario', app(TrainingMetrics::class)->read($manager, $workspace->fresh(), supervisor: true)['counts']);
        $this->post(route('training.goal', $workspace), ['activity' => 'inventario', 'target' => 1])->assertSessionHasErrors('activity');

        $this->get($officeUrl)->assertOk()->assertSeeText('Paso 1 de 3')->assertSeeText('137 unidades')->assertSeeText('130 unidades');
        $this->get($floorUrl)->assertNotFound();
        $this->post($officeAnswer, ['revision' => 0, 'answer' => 'difference'])->assertSessionHas('training_status', 'advance');
        $this->post($officeAnswer, ['revision' => 1, 'answer' => 'approve'])->assertSessionHas('training_status', 'retry');
        $this->get($officeUrl)->assertSeeText('Paso 2 de 3')->assertSeeText('El ajuste dejaría una unidad reservada sin existencias');
        $this->post($officeAnswer, ['revision' => 2, 'answer' => 'hold'])->assertSessionHas('training_status', 'advance');
        $this->post($officeAnswer, ['revision' => 3, 'answer' => 'reason'])->assertSessionHas('training_status', 'completed');
        $this->get($officeUrl)->assertSeeText('129 unidades físicas, 120 reservadas y 9 disponibles');

        $this->actingAs($worker)->get($floorUrl)->assertOk()->assertSeeText('129 unidades')->assertSeeText('Paso 1 de 2')
            ->assertDontSeeText('137 unidades')->assertDontSeeText('130 unidades');
        $this->get($officeUrl)->assertNotFound();
        $this->post($officeAnswer, ['revision' => 0, 'answer' => 'difference'])->assertNotFound();
        $this->post($floorAnswer, ['revision' => 0, 'answer' => 'observed'])->assertSessionHas('training_status', 'advance');
        $this->post($floorAnswer, ['revision' => 1, 'answer' => 'independent'])->assertSessionHas('training_status', 'completed');
        $this->post(route('training.restart', [$workspace, $floor]), ['revision' => 2])->assertSessionHas('training_status', 'restarted');
        $this->post($floorAnswer, ['revision' => 1, 'answer' => 'independent'])->assertSessionHas('training_status', 'unchanged');
        $this->get($floorUrl)->assertSeeText('Paso 1 de 2');
        $this->actingAs($holder)->get(route('training.index'))->assertOk()->assertDontSeeText('Recuento ciego');
        $this->get($floorUrl)->assertNotFound();

        $this->assertDatabaseHas('training_progress', ['user_id' => $manager->id, 'lesson' => $office, 'step' => 3, 'revision' => 4]);
        $this->assertDatabaseHas('training_progress', ['user_id' => $worker->id, 'lesson' => $floor, 'step' => 0, 'revision' => 3, 'completed_at' => null]);
        foreach (['stock_inventory_sessions', 'stock_inventory_readings', 'stock_reservations', 'inventory_movements', 'stock_pallets'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_relocation_practice_checks_identity_capacity_and_balance_without_operational_changes(): void
    {
        $workspace = $this->workspace('LAB-Reubicación', 'units', ['ubicacion']);
        $foreign = $this->workspace('LAB-Nave ajena', 'units', ['ubicacion']);
        $worker = $this->person(Role::ALMACEN, $workspace);
        $office = $this->person(Role::ADMINISTRACION, $workspace);
        $holder = $this->person(Role::CLIENTE, $workspace, scoped: false);
        $slug = 'reubicacion-partida';
        $lesson = route('training.lesson', [$workspace, $slug]);
        $respond = route('training.respond', [$workspace, $slug]);
        $restart = route('training.restart', [$workspace, $slug]);

        $this->actingAs($worker)->get(route('training.index'))->assertOk()->assertSeeText('Ubicación y capacidad')->assertSeeText('Reubicación de una partida');
        $this->get($lesson)->assertOk()->assertSeeText('Trasladar la partida completa a un hueco apto')->assertSeeText('Paso 1 de 3')->assertSeeText('LAB-MAT-01');
        $this->get(route('training.lesson', [$foreign, $slug]))->assertNotFound();
        $this->post($respond, ['revision' => 0, 'answer' => 'match-origin'])->assertSessionHas('training_status', 'advance');
        $this->post($respond, ['revision' => 1, 'answer' => 'use-suggestion'])->assertSessionHas('training_status', 'retry');
        $this->get($lesson)->assertSeeText('Paso 2 de 3')->assertSeeText('Un hueco libre puede ser insuficiente en altura')
            ->assertSeeText('Respuestas comprobadas · 2. Correcciones de práctica · 1.');
        $this->post($respond, ['revision' => 2, 'answer' => 'reject-height'])->assertSessionHas('training_status', 'advance');
        $this->post($respond, ['revision' => 3, 'answer' => 'reconcile'])->assertSessionHas('training_status', 'completed');
        $this->get($lesson)->assertSeeText('La partida pasa de LAB-A01 a LAB-C03 y conserva las 80 unidades')
            ->assertSeeText('Respuestas comprobadas · 4. Correcciones de práctica · 1.');

        $this->actingAs($office)->get($lesson)->assertOk()->assertSeeText('Paso 1 de 3')->assertDontSeeText('Práctica completada');
        $this->actingAs($holder)->get(route('training.index'))->assertOk()->assertDontSeeText('Reubicación de una partida');
        $this->get($lesson)->assertNotFound();
        $this->post($respond, ['revision' => 0, 'answer' => 'match-origin'])->assertNotFound();

        $this->actingAs($worker)->post($restart, ['revision' => 4])->assertSessionHas('training_status', 'restarted');
        $this->get($lesson)->assertSeeText('Paso 1 de 3')->assertSeeText('Respuestas comprobadas · 0. Correcciones de práctica · 0.');
        $this->post($respond, ['revision' => 3, 'answer' => 'reconcile'])->assertSessionHas('training_status', 'unchanged');
        $this->assertDatabaseHas('training_progress', ['user_id' => $worker->id, 'lesson' => $slug, 'step' => 0, 'revision' => 5, 'completed_at' => null]);

        $workspace->update(['modules' => ['recepcion']]);
        $this->get($lesson)->assertNotFound();
        $this->post($restart, ['revision' => 5])->assertNotFound();
        foreach (['stock_pallets', 'inventory_movements', 'operational_tasks', 'merchandise_requests', 'jobs', 'notification_deliveries'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    private function workspace(string $label, string $mode, array $modules = ['recepcion', 'picking']): TrainingWorkspace
    {
        $client = Client::factory()->create(['merchandise_management_mode' => $mode]);
        $warehouse = Warehouse::factory()->for($client)->create();

        return TrainingWorkspace::query()->create(['client_id' => $client->id, 'warehouse_id' => $warehouse->id,
            'lab_name' => $label, 'device_label' => 'LAB-PDA-01', 'modules' => $modules]);
    }

    private function enablePacking(TrainingWorkspace $workspace): void
    {
        DB::table('packing_profiles')->insert(['client_id' => $workspace->client_id, 'warehouse_id' => $workspace->warehouse_id, 'enabled' => true]);
    }

    private function person(string $role, TrainingWorkspace $workspace, bool $scoped = true): User
    {
        $user = User::factory()->withRole(Role::query()->where('slug', $role)->firstOrFail())
            ->create(['client_id' => $role === Role::CLIENTE ? $workspace->client_id : null]);
        if ($scoped) {
            OperationalTaskScope::query()->create(['user_id' => $user->id, 'client_id' => $workspace->client_id,
                'warehouse_id' => $workspace->warehouse_id, 'enabled' => true]);
        }

        return $user;
    }

    private function task(TrainingWorkspace $scope, User $actor, int $origin, string $state): OperationalTask
    {
        return OperationalTask::query()->create([
            'client_id' => $scope->client_id, 'warehouse_id' => $scope->warehouse_id, 'created_by' => $actor->id, 'assignee_id' => $actor->id,
            'source_type' => 'receipt', 'source_id' => $origin, 'kind' => 'recepcion', 'occurrence' => 'initial', 'priority' => 3,
            'creation_key' => (string) Str::uuid(), 'version' => 1, 'status' => $state,
            'closed_by' => $state === OperationalTask::CLOSED ? $actor->id : null,
            'closed_at' => $state === OperationalTask::CLOSED ? now() : null,
        ]);
    }

    private function event(OperationalTask $task, User $actor, string $action): void
    {
        $task->events()->create(['actor_id' => $actor->id, 'action' => $action, 'new_status' => $task->status,
            'operation_key' => (string) Str::uuid(), 'correlation_id' => (string) Str::uuid(),
            'fingerprint' => str_repeat('0', 64), 'result' => []]);
    }

    private function packingJob(TrainingWorkspace $space, User $actor): void
    {
        $order = MerchandiseRequest::query()->create(['client_id' => $space->client_id, 'requested_by' => $actor->id,
            'status' => MerchandiseRequest::STATUS_PREPARING, 'requested_date' => today()->toDateString()]);
        $job = DB::table('packing_jobs')->insertGetId([
            'merchandise_request_id' => $order->id, 'client_id' => $space->client_id, 'warehouse_id' => $space->warehouse_id,
            'preparation_key' => (string) Str::uuid(), 'lines' => json_encode([['line_id' => 101, 'quantity' => 12]], JSON_THROW_ON_ERROR),
            'state' => 'handed', 'packed_by' => $actor->id, 'packed_at' => now(), 'handed_by' => $actor->id, 'handed_at' => now(),
        ]);
        foreach ([true, false] as $voided) {
            DB::table('packing_parcels')->insert([
                'packing_job_id' => $job, 'user_id' => $actor->id, 'operation_key' => (string) Str::uuid(), 'fingerprint' => str_repeat('a', 64),
                'code' => 'PKG-'.strtoupper(bin2hex(random_bytes(16))), 'packaging' => 'box', 'contents' => '{"101":12}',
                'weight_g' => 1000, 'length_mm' => 100, 'width_mm' => 100, 'height_mm' => 100, 'voided_at' => $voided ? now() : null,
                'created_at' => now(),
            ]);
        }
    }
}
