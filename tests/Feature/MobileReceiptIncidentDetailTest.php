<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InboundNotice;
use App\Models\Location;
use App\Models\OperationalTaskScope;
use App\Models\PortalCase;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use App\Support\ClientPortalActivity;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

final class MobileReceiptIncidentDetailTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1';

    private const INCIDENTS = self::API.'/incidents';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
    }

    public function test_holder_reads_only_incidents_in_the_existing_list_and_the_observation_shared_by_the_web_portal(): void
    {
        $aurora = Client::factory()->create(['active' => true]);
        $brisa = Client::factory()->create(['active' => true]);
        $owner = $this->actor(Role::CLIENTE, $aurora);
        $other = $this->actor(Role::CLIENTE, $brisa);
        $delegate = $this->actor(Role::CLIENTE, $aurora, ['cases']);
        $outsideWarehouse = Warehouse::factory()->for($brisa)->create(['active' => true]);
        $crossedNotice = InboundNotice::query()->create(['client_id' => $brisa->id, 'warehouse_id' => $outsideWarehouse->id]);
        $document = ['document_path' => 'private/referencia-interna.pdf', 'document_mime' => 'application/pdf'];
        $published = GoodsReceipt::factory()->for($aurora)->create($document + [
            'has_incident' => true, 'incident_notes' => 'Embalaje exterior dañado en una unidad.',
            'receipt_number' => 'INC-AURORA', 'external_document_number' => 'ALTERNO-INTERNO',
            'notes' => 'NOTA-INTERNA-CABECERA', 'document_original_name' => 'adjunto-interno.pdf',
            'status' => GoodsReceipt::STATUS_CONFIRMED, 'created_at' => '2026-12-30 12:00:00',
            'received_at' => '2026-12-30', 'confirmed_at' => '2026-12-30 12:15:00',
        ]);
        $pending = GoodsReceipt::factory()->for($aurora)->create($document + [
            'has_incident' => true, 'incident_notes' => null, 'status' => GoodsReceipt::STATUS_PENDING_REVIEW,
        ]);
        $unpublished = GoodsReceipt::factory()->for($aurora)->create([
            'has_incident' => true, 'incident_notes' => 'NOTA-INTERNA-SIN-ALBARAN',
        ]);
        $cancelled = GoodsReceipt::factory()->for($aurora)->create($document + [
            'has_incident' => true, 'status' => GoodsReceipt::STATUS_CANCELLED,
        ]);
        $ordinary = GoodsReceipt::factory()->for($aurora)->create($document + ['has_incident' => false]);
        $crossed = GoodsReceipt::factory()->for($aurora)->create($document + [
            'has_incident' => true, 'inbound_notice_id' => $crossedNotice->id,
        ]);
        $foreign = GoodsReceipt::factory()->for($brisa)->create($document + [
            'has_incident' => true, 'incident_notes' => 'OBSERVACION-AJENA',
        ]);

        $ownerHeaders = $this->headers($owner);
        $this->getJson(self::API.'/me', $ownerHeaders)->assertOk()
            ->assertJsonFragment(['key' => 'incidents.detail', 'clientIds' => [(string) $aurora->id]]);
        $this->getJson(self::INCIDENTS, $ownerHeaders)->assertOk()->assertJsonCount(2, 'items')
            ->assertJsonFragment(['id' => 'entrada-'.$published->id])->assertJsonFragment(['id' => 'entrada-'.$pending->id]);

        $webObservation = ClientPortalActivity::incidents($aurora->id)->whereKey($published->id)->value('incident_notes');
        $this->assertSame('Embalaje exterior dañado en una unidad.', $webObservation);
        $this->getJson($this->detail($published), $ownerHeaders)->assertOk()->assertExactJson([
            'id' => 'entrada-'.$published->id, 'reference' => 'INC-AURORA',
            'status' => GoodsReceipt::STATUS_CONFIRMED, 'statusLabel' => 'Confirmada',
            'createdAt' => '2026-12-30T12:00:00Z', 'hasIncident' => true,
            'receivedOn' => '2026-12-30', 'confirmedAt' => '2026-12-30T12:15:00Z',
            'communication' => $webObservation,
        ]);
        $this->getJson($this->detail($pending), $ownerHeaders)->assertOk()
            ->assertJsonPath('status', GoodsReceipt::STATUS_PENDING_REVIEW)
            ->assertJsonPath('communication', null)->assertJsonPath('confirmedAt', null);
        foreach ([$foreign, $unpublished, $cancelled, $ordinary, $crossed] as $hidden) {
            $this->getJson($this->detail($hidden), $ownerHeaders)->assertNotFound();
        }

        $this->getJson($this->detail($published), $this->headers($other))->assertNotFound();
        $delegateHeaders = $this->headers($delegate);
        $this->getJson($this->detail($published), $delegateHeaders)->assertForbidden();
        $this->getJson(self::API.'/me', $delegateHeaders)->assertOk()->assertJsonMissing(['key' => 'incidents.detail']);
        $this->postJson($this->detail($published), [], $ownerHeaders)->assertStatus(405);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('portal_cases', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseMissing('audit_logs', ['auditable_type' => $published->getMorphClass(), 'auditable_id' => $published->id]);
    }

    public function test_operator_reads_scoped_incidents_with_no_internal_observation_or_lines_and_loses_access_on_revocation(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $otherWarehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $inside = Location::factory()->for($warehouse)->create();
        $outside = Location::factory()->for($otherWarehouse)->create();
        $operator = $this->actor(Role::ALMACEN);
        $scope = OperationalTaskScope::query()->create([
            'user_id' => $operator->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
        $data = ['has_incident' => true, 'incident_notes' => 'NOTA-INTERNA-SIN-ALBARAN', 'status' => GoodsReceipt::STATUS_PENDING_REVIEW];
        $allowed = GoodsReceipt::factory()->for($client)->create($data);
        $hidden = GoodsReceipt::factory()->for($client)->create($data);
        GoodsReceiptLine::factory()->for($allowed)->create(['location_id' => $inside->id, 'notes' => 'NOTA-INTERNA-LINEA']);
        GoodsReceiptLine::factory()->for($hidden)->create(['location_id' => $outside->id]);

        $operatorHeaders = $this->headers($operator);
        $this->getJson(self::API.'/me', $operatorHeaders)->assertOk()
            ->assertJsonFragment(['key' => 'incidents.detail', 'clientIds' => [(string) $client->id], 'warehouseIds' => [(string) $warehouse->id]])
            ->assertJsonMissing(['key' => 'receipts.detail']);
        $this->getJson(self::INCIDENTS, $operatorHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', 'entrada-'.$allowed->id);
        $this->getJson($this->detail($allowed), $operatorHeaders)->assertOk()
            ->assertJsonPath('communication', null)->assertJsonPath('status', GoodsReceipt::STATUS_PENDING_REVIEW)
            ->assertJsonMissingPath('items')->assertJsonMissingPath('documentPath')->assertDontSee('NOTA-INTERNA');
        $this->getJson($this->detail($hidden), $operatorHeaders)->assertNotFound();

        $scope->update(['enabled' => false]);
        $this->getJson(self::INCIDENTS, $operatorHeaders)->assertForbidden();
        $this->getJson($this->detail($allowed), $operatorHeaders)->assertForbidden();
        $this->getJson(self::API.'/me', $operatorHeaders)->assertOk()->assertJsonMissing(['key' => 'incidents.detail']);
    }

    public function test_existing_web_command_opens_an_incident_case_without_changing_the_receipt(): void
    {
        config(['wms.client_portal_self_service_enabled' => true]);
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->actor(Role::CLIENTE, $client);
        $receipt = GoodsReceipt::factory()->for($client)->create(['has_incident' => false]);

        $this->actingAs($owner)->post(route('client-portal.cases.store'), [
            'category' => 'incident',
            'subject' => 'Incidencia sintética del portal',
            'body' => 'El titular solicita revisar el embalaje.',
        ])->assertRedirect();

        $case = PortalCase::query()->sole();
        $this->assertSame('incident', $case->category);
        $this->assertSame('open', $case->status);
        $this->assertSame($client->id, $case->client_id);
        $this->assertSame($owner->id, $case->opened_by);
        $this->assertSame('El titular solicita revisar el embalaje.', $case->messages()->sole()->body);
        $this->assertFalse($receipt->fresh()->hasIncident());
        $this->assertDatabaseCount('notifications', 0);
    }

    private function detail(GoodsReceipt $receipt): string
    {
        return self::INCIDENTS.'/entrada-'.$receipt->id;
    }

    private function actor(string $role, ?Client $client = null, ?array $permissions = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
            'client_id' => $client?->id, 'active' => true, 'portal_permissions' => $permissions,
        ]);
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
