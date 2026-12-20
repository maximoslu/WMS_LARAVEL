<?php

namespace Tests\Feature;

use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\IntegrationCarrierLabel;
use App\Models\IntegrationConnection;
use App\Models\OperationalTaskScope;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\PickingWaveFixture;
use Tests\TestCase;

final class DispatchSimulationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        Queue::fake();
        Http::fake();
    }

    public function test_preview_for_one_scope_is_read_only_and_respects_contacts_and_recorded_milestones(): void
    {
        ['admin' => $admin, 'operator' => $operator, 'client' => $client, 'scope' => $scope] = PickingWaveFixture::make();
        $manifest = $this->manifest($scope, $admin->id);
        $dispatch = GoodsDispatch::factory()->for($client)->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        $shipment = $manifest->shipments()->create(['goods_dispatch_id' => $dispatch->id, 'previous_transport' => [], 'assigned_by' => $admin->id]);
        $show = route('dispatch-manifests.simulation', [$manifest, $dispatch]);
        $download = route('dispatch-manifests.simulation.label', [$manifest, $dispatch]);
        config(['integrations.lab_enabled' => true]);
        $connection = IntegrationConnection::query()->create(['client_id' => $client->id, 'actor_id' => $admin->id,
            'name' => 'Transporte ficticio', 'provider' => 'carrier_lab', 'scopes' => ['transport.write'],
            'token_hash' => hash('sha256', (string) Str::uuid()), 'expires_at' => now()->addDay()]);
        $label = IntegrationCarrierLabel::query()->create(['goods_dispatch_id' => $dispatch->id, 'target_key' => 'outbound',
            'connection_id' => $connection->id, 'tracking' => 'LAB-OM005-01']);
        $this->actingAs($admin)->get(route('dispatch-manifests.show', $manifest))->assertOk()->assertDontSee('Ver simulación');
        $this->get($show)->assertNotFound();
        $this->get($download)->assertNotFound();

        $contact = $client->dispatchEmailRecipients()->create(['email' => 'permitido@example.test', 'name' => 'Contacto ficticio habilitado']);
        $client->dispatchEmailRecipients()->create(['email' => 'sin-permiso@example.test', 'name' => 'Contacto ficticio no habilitado']);
        ['client' => $otherClient] = PickingWaveFixture::make();
        $foreign = $otherClient->dispatchEmailRecipients()->create(['email' => 'externo@example.test', 'name' => 'Otro cliente']);
        config(['transport.dispatch_simulations' => [
            $scope['client_id'].'-'.$scope['warehouse_id'] => [
                'carrier_label' => true, 'notice_events' => ['departed', 'delivered'], 'notice_contact_ids' => [$contact->id, $foreign->id],
            ],
        ]]);
        $this->get(route('dispatch-manifests.show', $manifest))->assertOk()->assertSee($show);
        $this->get($show)->assertOk()->assertSee('No válida para transporte')->assertSee($label->tracking)
            ->assertSee($contact->email)->assertDontSee('sin-permiso@example.test')->assertDontSee($foreign->email)
            ->assertSee('Todavía no se ha registrado un hito')->assertDontSee('Expedición registrada')->assertDontSee('Entrega registrada');
        $this->get($download)->assertOk()->assertHeader('content-type', 'text/plain; charset=UTF-8')
            ->assertHeader('content-disposition', 'attachment; filename="etiqueta-lab-'.$dispatch->id.'.txt"')
            ->assertSeeText('SIMULACIÓN · NO VÁLIDA PARA TRANSPORTE')->assertSeeText($label->tracking);
        $dispatch->update(['status' => GoodsDispatch::STATUS_SENT, 'sent_at' => now(), 'stock_applied_at' => now()]);
        $this->get($show)->assertOk()->assertSee('Expedición registrada')->assertDontSee('Entrega registrada');
        $shipment->update(['delivered_at' => now(), 'delivered_to' => 'Receptor ficticio', 'delivered_by' => $admin->id]);
        $this->get($show)->assertOk()->assertSee('Entrega registrada');
        $this->actingAs($operator)->get($show)->assertForbidden();
        $this->get($download)->assertForbidden();
        $this->actingAs($admin);

        $otherWarehouse = Warehouse::factory()->for($client)->create(['code' => 'LAB-OM005-B']);
        $otherScope = ['client_id' => $client->id, 'warehouse_id' => $otherWarehouse->id];
        OperationalTaskScope::query()->create($otherScope + ['user_id' => $admin->id, 'enabled' => true]);
        $otherManifest = $this->manifest($otherScope, $admin->id, 'LAB-OM005-B');
        $otherDispatch = GoodsDispatch::factory()->for($client)->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        $otherManifest->shipments()->create(['goods_dispatch_id' => $otherDispatch->id, 'previous_transport' => [], 'assigned_by' => $admin->id]);
        $this->get(route('dispatch-manifests.simulation', [$otherManifest, $otherDispatch]))->assertNotFound();
        $this->get(route('dispatch-manifests.simulation', [$manifest, $otherDispatch]))->assertNotFound();
        config(['transport.dispatch_simulations.'.$scope['client_id'].'-'.$scope['warehouse_id'].'.notice_contact_ids' => [$foreign->id]]);
        $this->get($show)->assertOk()->assertSee('No hay contactos de expedición autorizados')->assertDontSee($contact->email);
        $connection->update(['revoked_at' => now()]);
        $this->get($download)->assertNotFound();
        $connection->update(['revoked_at' => null]);
        $label->update(['cancelled_at' => now()]);
        $this->get($download)->assertNotFound();
        $this->get($show)->assertOk()->assertDontSee($label->tracking);

        $this->assertDatabaseCount('integration_carrier_labels', 1);
        $this->assertDatabaseCount('integration_operations', 0);
        $this->assertDatabaseCount('notification_deliveries', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertNull($dispatch->fresh()->delivery_note_sent_at);
        Mail::assertNothingSent();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_cutoff_counts_only_current_dispatches_with_an_assigned_cutoff_in_scope(): void
    {
        ['admin' => $admin, 'client' => $client, 'scope' => $scope] = PickingWaveFixture::make();
        ['client' => $foreign] = PickingWaveFixture::make();
        $this->freezeTime();
        $manifest = $this->manifest($scope, $admin->id);
        $manifest->update(['cutoff_at' => now()->addMinutes(30)]);
        $pending = GoodsDispatch::factory()->for($client)->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        $cancelled = GoodsDispatch::factory()->for($client)->create(['status' => GoodsDispatch::STATUS_CANCELLED]);
        $wrongClient = GoodsDispatch::factory()->for($foreign)->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        GoodsDispatch::factory()->for($client)->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        foreach ([$pending, $cancelled, $wrongClient] as $attached) {
            $manifest->shipments()->create(['goods_dispatch_id' => $attached->id, 'previous_transport' => [], 'assigned_by' => $admin->id]);
        }

        $this->actingAs($admin)->get(route('dispatch-manifests.index', ['scope' => $scope['client_id'].'-'.$scope['warehouse_id']]))
            ->assertOk()->assertSee('30 min para el corte')
            ->assertViewHas('cutoffs', fn ($stats) => $stats['risk_count'] === 1 && $stats['delayed_count'] === 0
                && $stats['rows']->pluck('dispatch_number')->all() === [$pending->dispatch_number])
            ->assertViewHas('manifests', fn ($manifests) => (int) $manifests->first()->pending_departure_count === 1);
    }

    private function manifest(array $scope, int $adminId, string $plate = 'LAB-OM005-A'): DispatchManifest
    {
        $service = DispatchTransportService::query()->create($scope + [
            'mode' => 'subcontracted', 'carrier_name' => 'Agencia ficticia', 'carrier_tax_id' => 'LAB-ID',
            'service' => 'Regional', 'zone' => 'Muelle', 'timezone' => 'Europe/Madrid', 'cutoff_time' => '16:00',
            'working_days' => [1, 2, 3, 4, 5], 'holidays' => [],
        ]);

        return DispatchManifest::query()->create($scope + [
            'transport_service_id' => $service->id, 'departure_date' => '2026-12-28', 'cutoff_at' => $service->cutoffFor('2026-12-28'),
            'vehicle_type' => 'rigid', 'vehicle_plate' => $plate, 'created_by' => $adminId,
        ]);
    }
}
