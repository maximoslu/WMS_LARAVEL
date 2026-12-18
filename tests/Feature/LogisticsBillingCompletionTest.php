<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DailyOperations\ClientBilling;
use App\Services\DailyOperations\LogisticsBilling;
use App\Services\OperationalTasks\TaskCommands;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class LogisticsBillingCompletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_audited_adjustment_and_external_pdf_are_private_until_shared(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->travelTo(now()->setDate(2027, 1, 3));
        $client = Client::factory()->create();
        $other = Client::factory()->create();
        $admin = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())->create();
        $role = Role::query()->where('slug', Role::CLIENTE)->sole();
        $owner = User::factory()->for($client)->withRole($role)->create();
        $stranger = User::factory()->for($other)->withRole($role)->create();
        $service = $this->extraService();
        $bill = app(LogisticsBilling::class);
        $rate = ['unit' => 'hour', 'valid_from' => '2026-11-01', 'price' => '18,75', 'minimum' => '1,5', 'round_step' => '0,5', 'surcharge' => '10'];
        $bill->addRate($client, $service, $rate, $admin);
        $bill->addRate($client, $service, ['valid_from' => '2026-12-01', 'price' => '20,00'] + $rate, $admin);
        $bill->addExtra($client, $service, [
            'performed_on' => '2026-11-20', 'operation_key' => (string) Str::uuid(), 'reference' => 'PARTE-CP-01', 'quantity' => '1,25',
            'evidence' => 'Evidencia interna del operario.',
        ], $admin);
        $raw = $bill->preview($client, '2026-11-01');
        $this->assertSame(3094, $raw['total']);
        $bill->close($client, '2026-11-01', $raw['review_key'], 'Cierre de noviembre', $admin);

        $filter = ['client_id' => $client->id, 'month' => '2026-12'];
        $this->actingAs($admin);
        $adjust = $filter + ['operation_id' => $raw['rows'][0]['id'], 'operation_key' => (string) Str::uuid(),
            'expected_amount' => '30,94', 'quantity' => '2', 'reason' => 'Conciliación de tiempo'];
        $this->post(route('logistics-billing.adjustments'), $adjust)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('logistics-billing.adjustments'), $adjust)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson(route('logistics-billing.adjustments'), ['operation_key' => (string) Str::uuid()] + $adjust)->assertConflict();
        $this->postJson(route('logistics-billing.adjustments'), ['client_id' => $other->id] + $adjust)->assertNotFound();
        $this->assertSame(1, DB::table('billing_adjustments')->count());
        $this->assertSame(3094, $bill->preview($client, '2026-11-01')['total']);
        $changed = $bill->preview($client, '2026-12-01');
        $this->assertSame(1031, $changed['total']);
        $bill->close($client, '2026-12-01', $changed['review_key'], 'Cierre de diciembre', $admin);
        $this->assertStringContainsString('10,31', $this->get(route('logistics-billing.export', $filter))->assertOk()->streamedContent());

        $file = UploadedFile::fake()->createWithContent('factura-ensayo.pdf', "%PDF-1.4\n%%EOF");
        $payload = $filter + [
            'issuer' => 'EMISOR-FICTICIO', 'external_key' => 'EXT-2026-01', 'series' => 'LAB', 'number' => '001',
            'issued_on' => '2027-01-02', 'due_on' => '2027-01-31', 'net' => '10,31', 'tax' => '2,17',
            'total' => '12,48', 'paid' => '0', 'pdf' => $file,
        ];
        $this->post(route('logistics-billing.external'), ['net' => '11,00'] + $payload)->assertSessionHasErrors('net_cents');
        $this->post(route('logistics-billing.external'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('logistics-billing.external'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $invoice = DB::table('billing_external_documents')->sole();

        $portal = route('client-portal.billing.index');
        $pdf = route('client-portal.billing.pdf', $invoice->public_id);
        $this->actingAs($owner)->get($portal)->assertForbidden();
        config(['wms.client_billing_enabled' => true]);
        $this->get($pdf)->assertNotFound();
        $this->get(route('client-portal.billing.liquidation', '2026-12'))->assertNotFound();

        $this->actingAs($admin)->post(route('logistics-billing.share'), $filter + ['document' => 'invoice', 'visible' => true])->assertRedirect();
        $this->post(route('logistics-billing.share'), $filter + ['document' => 'period', 'visible' => true])->assertRedirect();
        $this->actingAs($owner)->get($portal)->assertOk()->assertSee('LAB/001')->assertSee('10,31')->assertDontSee('Evidencia interna');
        $response = $this->get($pdf)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->streamedContent());
        $details = app(ClientBilling::class)->liquidation($owner, '2026-12');
        $this->assertSame(1031, $details['rows'][0]['cents']);
        $this->assertArrayNotHasKey('evidence', $details['rows'][0]);

        $quote = ['date' => '2026-11-16', 'items' => [['service_code' => $service->code, 'unit' => 'hour', 'quantity' => '1,25']]];
        $this->post(route('client-portal.billing.estimate'), $quote)->assertOk()->assertSee('30,94');
        $this->post(route('client-portal.billing.estimate'), ['date' => '2026-12-16'] + $quote)->assertOk()->assertSee('33,00');
        $this->post(route('client-portal.billing.estimate'), ['date' => '2026-10-16'] + $quote)->assertOk()->assertSee('Sin tarifa vigente');
        $this->actingAs($stranger)->get($pdf)->assertNotFound();
        $this->get(route('client-portal.billing.liquidation', '2026-12'))->assertNotFound();
        $this->post(route('client-portal.billing.estimate'), $quote)->assertOk()->assertSee('Sin tarifa vigente');
        $this->assertDatabaseCount('billing_operations', 1);
    }

    public function test_existing_operational_task_flow_records_extra_once_after_review(): void
    {
        $this->seed(RoleSeeder::class);
        $this->travelTo(now()->setDate(2026, 11, 18));
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create(['code' => 'SERVICIO-LAB']);
        $admin = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())->create();
        $operator = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->sole())->create();
        foreach ([$admin, $operator] as $user) {
            OperationalTaskScope::query()->create(['user_id' => $user->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true]);
        }
        $service = $this->extraService();
        $filter = ['client_id' => $client->id, 'month' => '2026-11'];
        $payload = $filter + [
            'service_id' => $service->id, 'warehouse_id' => $warehouse->id, 'operation_key' => (string) Str::uuid(),
            'reference' => 'PACK-LAB-01', 'instruction' => 'Preparar packs acreditados en el parte de trabajo.',
        ];
        $this->actingAs($admin)->post(route('logistics-billing.work.create'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('logistics-billing.work.create'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $task = OperationalTask::query()->sole();
        $approval = route('logistics-billing.work.approve', $task->source_id);
        $review = $filter + ['quantity' => '1,25', 'evidence' => 'Parte privado de una hora y cuarto.'];
        $this->postJson($approval, $review)->assertConflict();

        $commands = app(TaskCommands::class);
        $key = fn () => (string) Str::uuid();
        $session = hash('sha256', 'pda-laboratorio-billing');
        $assignment = $commands->acquire($operator, $task->id, ['operation_key' => $key(), 'version' => $task->version], $session)['assignment']['id'];
        foreach (['start', 'confirm_step', 'close'] as $action) {
            $commands->execute($operator, $task->id, [
                'operation_key' => $key(), 'version' => $task->fresh()->version,
                'action' => $action, 'assignment_id' => $assignment, 'step_id' => $action === 'confirm_step' ? $task->steps()->sole()->id : null,
            ], $session);
        }
        $this->assertDatabaseCount('billing_operations', 0);
        $this->post($approval, $review)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($approval, $review)->assertRedirect()->assertSessionHasNoErrors();
        app(LogisticsBilling::class)->refresh($client, '2026-11-01', $admin);
        $this->assertDatabaseHas('billing_operations', ['source_key' => 'work:'.$task->source_id, 'superseded_at' => null]);
        $this->assertDatabaseCount('billing_operations', 1);
        $source = DB::table('billing_operations')->sole();
        $correction = $filter + ['operation_id' => $source->id, 'operation_key' => $key(),
            'expected_quantity' => '1,25', 'quantity' => '0,75', 'reason' => 'Conciliación con el parte'];
        $this->post(route('logistics-billing.correct'), $correction)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('logistics-billing.correct'), $correction)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson(route('logistics-billing.correct'), ['operation_key' => $key()] + $correction)->assertConflict();
        $cancel = ['operation_key' => $key(), 'expected_quantity' => '0,75', 'quantity' => '0'] + $correction;
        $this->post(route('logistics-billing.correct'), $cancel)->assertRedirect()->assertSessionHasNoErrors();
        app(LogisticsBilling::class)->refresh($client, '2026-11-01', $admin);
        $this->assertNotNull(DB::table('billing_operations')->find($source->id)->superseded_at);
        $this->assertSame(2, DB::table('audit_logs')->where('event', 'billing.draft_corrected')->count());
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    private function extraService(): object
    {
        $id = DB::table('billing_services')->insertGetId(['code' => 'PACKSERV', 'name' => 'Preparación de packs', 'source' => 'extra', 'unit' => 'hour']);

        return DB::table('billing_services')->find($id);
    }
}
