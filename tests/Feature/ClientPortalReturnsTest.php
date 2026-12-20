<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\PortalCase;
use App\Models\ReturnCase;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Returns\ReturnWorkflow;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ReturnFixture;
use Tests\TestCase;

final class ClientPortalReturnsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['wms.client_portal_self_service_enabled' => true]);
    }

    public function test_returns_use_the_public_projection_and_keep_two_clients_separate(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $role = Role::whereSlug(Role::CLIENTE)->firstOrFail();
        $warehouse = Warehouse::factory()->create();
        $atlas = User::factory()->withRole($role)->for(Client::factory())->create();
        $litoral = User::factory()->withRole($role)->for(Client::factory())->create();
        $own = $this->returned($atlas->client_id, $warehouse->id, 'DEV-ATLAS');
        $other = $this->returned($litoral->client_id, $warehouse->id, 'DEV-LITORAL');
        $unknown = $this->returned(null, $warehouse->id, 'DEV-INTERNA');
        $own->lines()->create([
            'operation_key' => (string) Str::uuid(), 'creation_hash' => str_repeat('a', 64),
            'description' => 'Identificador interno', 'expected_units' => 46, 'state' => 'expected',
            'evidence_path' => 'private/u082.pdf',
        ]);
        foreach (['client' => 'Comunicada al cliente', 'internal' => 'Nota privada de calidad'] as $visibility => $message) {
            $own->events()->create([
                'operation_key' => (string) Str::uuid(), 'fingerprint' => str_repeat('b', 64),
                'action' => 'recorded', 'visibility' => $visibility, 'message' => $message,
            ]);
        }

        $this->actingAs($atlas)->get(route('client-portal.returns.index', ['client_id' => $litoral->client_id]))
            ->assertOk()->assertSee('DEV-ATLAS')->assertDontSee('DEV-LITORAL')->assertDontSee('DEV-INTERNA');
        $this->get(route('client-portal.returns.show', $own->public_id))->assertOk()
            ->assertSee('En inspección')->assertSee('46 ud. previstas')->assertSee('Comunicada al cliente')
            ->assertDontSee('Nota privada de calidad')->assertDontSee('private/u082.pdf')->assertDontSee('Identificador interno');
        $this->get(route('client-portal.returns.show', $other->public_id))->assertNotFound();
        $this->get(route('client-portal.returns.show', $unknown->public_id))->assertNotFound();
        $this->get(route('client-portal.returns.show', 'no-es-un-uuid'))->assertNotFound();
        $this->actingAs($litoral)->get(route('client-portal.returns.index'))->assertOk()
            ->assertSee('DEV-LITORAL')->assertDontSee('DEV-ATLAS');
        $this->get(route('client-portal.returns.show', $own->public_id))->assertNotFound();
    }

    public function test_customer_requests_a_return_through_the_hilo5_contract_and_sees_the_staff_decision(): void
    {
        $this->withoutVite();
        $fixture = ReturnFixture::make();
        $other = User::factory()->withRole(Role::whereSlug(Role::CLIENTE)->firstOrFail())->for(Client::factory())->create();
        $dispatch = $fixture['dispatch']->id;
        $picker = route('client-portal.return-request.create', ['dispatch_id' => $dispatch]);
        $this->actingAs($other)->get($picker)->assertNotFound();
        $this->actingAs($fixture['customer'])->get($picker)->assertOk()->assertSee('RET-DEMO-01');
        $data = ReturnFixture::key() + [
            'dispatch_id' => $dispatch, 'reason' => 'Embalaje deteriorado', 'external_reference' => 'PORTAL-DEV-082',
            'lines' => [['movement_id' => $fixture['original']->id, 'quantity' => 3]],
        ];
        $this->post(route('client-portal.return-request.store'), $data)->assertRedirect();
        $case = ReturnCase::query()->sole();
        $detail = route('client-portal.returns.show', $case->public_id);
        $this->post(route('client-portal.return-request.store'), $data)->assertRedirect($detail);
        $this->post(route('client-portal.return-request.store'), array_replace($data, ['reason' => 'Otra descripción']))->assertConflict();
        $this->assertSame('requested', $case->state);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->get($detail)->assertOk()->assertSee('Solicitada')->assertSee('Embalaje deteriorado');
        $workflow = app(ReturnWorkflow::class);
        $workflow->execute($fixture['admin'], $case, 'authorize', ReturnFixture::key() + [
            'reason' => 'Inspección autorizada', 'requires_client_decision' => true,
        ]);
        $this->get($detail)->assertOk()->assertSee('Autorizada')->assertDontSee('Comunicar conformidad');

        $part = $case->lines()->sole();
        $operator = $fixture['operator'];
        $reason = ['reason' => 'Recepción ficticia'];
        $workflow->execute($operator, $case, 'arrive', ReturnFixture::key() + $reason);
        $workflow->execute($operator, $case, 'receive', ReturnFixture::key() + $reason + ['line_id' => $part->id, 'received' => 3]);
        $workflow->execute($operator, $case, 'inspect', ReturnFixture::key() + $reason + [
            'line_id' => $part->id, 'classification' => 'conforming', 'lot' => 'LOTE-DEV',
        ]);

        $decision = route('client-portal.return-request.respond', $case->public_id);
        $response = ReturnFixture::key() + ['outcome' => 'approved', 'reason' => 'Conforme tras inspección'];
        $delegate = User::factory()->withRole(Role::whereSlug(Role::CLIENTE)->firstOrFail())->create([
            'client_id' => $fixture['customer']->client_id, 'portal_permissions' => ['returns'],
        ]);
        $this->actingAs($other)->get($detail)->assertNotFound();
        $this->post($decision, $response)->assertNotFound();
        $this->actingAs($delegate)->get($detail)->assertOk()->assertDontSee('Comunicar conformidad');
        $this->post($decision, $response)->assertForbidden();

        $this->actingAs($fixture['customer'])->get($detail)->assertOk()->assertSee('Comunicar conformidad');
        $this->post($decision, $response)->assertRedirect($detail);
        $this->post($decision, $response)->assertRedirect($detail);
        $this->assertSame(1, $case->events()->where('action', 'client_decision')->count());
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->get($detail)->assertOk()->assertSee('Conforme tras inspección')->assertSee('Decisión del cliente: conforme');
        $workflow->execute($fixture['admin'], $case, 'decide', ReturnFixture::key() + $reason + [
            'line_id' => $part->id, 'outcome' => 'accept', 'location_id' => $fixture['destination']->id,
        ]);
        $this->get($detail)->assertOk()->assertDontSee('Comunicar conformidad')
            ->assertSee('Conversación y adjuntos de esta devolución');

        Storage::fake('local');
        $linked = route('client-portal.cases.index', ['return_public_id' => $case->public_id]);
        $conversation = [
            'category' => 'question', 'subject' => 'Evidencia compartida del embalaje',
            'body' => 'Solicito una copia de la evidencia que se puede compartir.',
            'return_public_id' => $case->public_id,
        ];
        $this->actingAs($other)->get($linked)->assertNotFound();
        $this->post(route('client-portal.cases.store'), $conversation)->assertNotFound();
        $this->actingAs($fixture['customer'])->get($linked)->assertOk()->assertSee('Nueva conversación sobre esta devolución');
        $this->post(route('client-portal.cases.store'), $conversation)->assertRedirect();
        $ticket = PortalCase::query()->sole();
        $this->assertSame($case->public_id, $ticket->return_public_id);

        $this->actingAs($fixture['admin'])->post(route('portal-admin.cases.reply', $ticket->public_id), [
            'body' => 'Adjuntamos la evidencia revisada para el titular.',
            'attachment' => UploadedFile::fake()->createWithContent('evidencia-autorizada.pdf', "%PDF-1.4\nFicticio\n"),
        ])->assertRedirect();
        $message = $ticket->messages()->where('from_staff', true)->sole();
        $download = route('client-portal.cases.download', [$ticket->public_id, $message->id]);
        $this->actingAs($fixture['customer'])->get($download)->assertOk()->assertDownload('evidencia-autorizada.pdf');
        $this->get($linked)->assertOk()->assertSee($ticket->subject);
        $this->actingAs($other)->get($download)->assertNotFound();

        $delegate->forceFill(['portal_permissions' => ['cases', 'returns']])->save();
        $this->actingAs($delegate->fresh())->get($linked)->assertForbidden();
        $this->get($download)->assertNotFound();
    }

    public function test_pilot_keeps_returns_out_of_portal_and_preserves_entradas_and_legacy_grants(): void
    {
        $this->withoutVite();
        $fixture = ReturnFixture::make();
        $fixture['client']->forceFill(['portal_self_service_pilot_enabled' => true])->save();
        $owner = $fixture['customer'];
        $owner->forceFill(['portal_team_manager' => true])->save();
        $case = $this->returned($owner->client_id, $fixture['warehouse']->id, 'DEV-HISTORICA');
        $linked = PortalCase::query()->create([
            'client_id' => $owner->client_id, 'opened_by' => $owner->id, 'public_id' => (string) Str::uuid(),
            'subject' => 'Conversación histórica', 'category' => 'question', 'status' => 'open',
            'return_public_id' => $case->public_id,
        ]);
        $delegate = User::factory()->withRole($owner->role)->create([
            'client_id' => $owner->client_id, 'portal_permissions' => ['returns'],
        ]);
        $returnIndex = route('client-portal.returns.index');
        $inbound = route('client-portal.inbound.index');
        config(['wms.client_portal_self_service_pilot_only' => true]);

        $this->actingAs($owner)->get(route('dashboard'))->assertOk()
            ->assertSee($inbound)->assertDontSee($returnIndex);
        $this->get($returnIndex)->assertNotFound();
        $this->get(route('client-portal.returns.show', $case->public_id))->assertNotFound();
        $this->get(route('client-portal.return-request.create'))->assertNotFound();
        $this->post(route('client-portal.return-request.store'), [])->assertNotFound();
        $this->post(route('client-portal.return-request.respond', $case->public_id), [])->assertNotFound();
        $this->get(route('client-portal.cases.index'))->assertOk()->assertDontSee($linked->subject);
        $this->get(route('client-portal.cases.index', ['return_public_id' => $case->public_id]))->assertNotFound();
        $this->post(route('client-portal.cases.store'), [
            'category' => 'question', 'subject' => 'Caso vinculado', 'body' => 'Caso ficticio',
            'return_public_id' => $case->public_id,
        ])->assertNotFound();
        $this->get(route('client-portal.cases.show', $linked->public_id))->assertNotFound();
        $this->post(route('client-portal.cases.reply', $linked->public_id), ['body' => 'Respuesta ficticia'])->assertNotFound();
        $this->get(route('client-portal.cases.download', [$linked->public_id, 1]))->assertNotFound();
        $this->get($inbound)->assertOk()->assertSee('solicita una cita de entrada')
            ->assertSee(route('bookings.create'))->assertSee(route('client-portal.inbound.create'));
        $this->get(route('client-goods-receipts.index'))->assertOk();
        $this->assertDatabaseCount('return_cases', 1);
        $this->assertDatabaseCount('portal_cases', 1);
        $this->assertDatabaseCount('inventory_movements', 1);

        $this->get(route('client-portal.team.index'))->assertOk()->assertDontSee('value="returns"', false);
        $this->put(route('client-portal.team.update', $delegate), [
            'operation' => 'permissions', 'current_password' => 'password', 'actions' => ['returns'],
        ])->assertSessionHasErrors('actions.0');
        $this->put(route('client-portal.team.update', $delegate), [
            'operation' => 'permissions', 'current_password' => 'password', 'actions' => ['cases'],
        ])->assertRedirect();
        $this->assertSame(['cases', 'returns'], $delegate->fresh()->portal_permissions);
        $this->actingAs($delegate->fresh())->get(route('client-portal.delegate'))->assertOk()->assertDontSee($returnIndex);
        $this->get($returnIndex)->assertNotFound();

        $this->actingAs($fixture['admin'])->get(route('returns.index'))->assertOk();
        config(['wms.client_portal_self_service_pilot_only' => false]);
        $this->actingAs($owner)->get($returnIndex)->assertOk()->assertSee('DEV-HISTORICA');
        $this->get(route('client-portal.cases.show', $linked->public_id))->assertOk()->assertSee($linked->subject);
        $this->actingAs($delegate->fresh())->get($returnIndex)->assertOk();
    }

    private function returned(?int $client, int $warehouse, string $reference): ReturnCase
    {
        return ReturnCase::query()->create([
            'public_id' => (string) Str::uuid(), 'creation_hash' => str_repeat('c', 64),
            'client_id' => $client, 'warehouse_id' => $warehouse, 'external_reference' => $reference,
            'kind' => 'unannounced', 'state' => 'inspection', 'reason' => 'Motivo interno',
        ]);
    }
}
