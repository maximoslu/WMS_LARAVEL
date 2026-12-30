<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InboundNotice;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

final class MobileReceiptDetailTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1';

    private const DETAIL = self::API.'/receipts/entrada-';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
    }

    public function test_customer_detail_preserves_receipt_scope_and_exposes_only_paged_recorded_quantities(): void
    {
        $aurora = Client::factory()->create(['active' => true]);
        $brisa = Client::factory()->create(['active' => true]);
        $owner = $this->actor(Role::CLIENTE, $aurora);
        $outside = $this->actor(Role::CLIENTE, $brisa);
        $delegate = $this->actor(Role::CLIENTE, $aurora, ['sections' => ['reports']]);
        $outsideWarehouse = Warehouse::factory()->for($brisa)->create(['active' => true]);
        $outsideLocation = Location::factory()->for($outsideWarehouse)->create();
        $ownItem = Item::factory()->for($aurora)->create(['sku' => 'A-RECEPCION']);
        $outsideItem = Item::factory()->for($brisa)->create(['sku' => 'INTERNO-OTRO-CLIENTE']);

        $document = ['document_path' => 'private/internal-albaran.bin', 'document_mime' => 'application/octet-stream'];
        $receipt = GoodsReceipt::factory()->for($aurora)->create($document + [
            'receipt_number' => 'ENT-PRUEBA-A',
            'external_document_number' => 'INTERNO-NUMERO-ALBARAN',
            'document_original_name' => 'INTERNO-FICHERO.bin',
            'status' => GoodsReceipt::STATUS_CONFIRMED,
            'has_incident' => true,
            'incident_notes' => 'INTERNO-INCIDENCIA',
            'notes' => 'INTERNO-CABECERA',
            'created_at' => '2026-12-30 12:00:00',
            'received_at' => '2026-12-30',
            'confirmed_at' => '2026-12-30 12:15:00',
        ]);
        $pending = GoodsReceipt::factory()->for($aurora)->create($document + ['status' => GoodsReceipt::STATUS_PENDING_REVIEW]);
        $withoutDocument = GoodsReceipt::factory()->for($aurora)->create();
        $foreign = GoodsReceipt::factory()->for($brisa)->create($document);
        $crossedNotice = InboundNotice::query()->create(['client_id' => $brisa->id, 'warehouse_id' => $outsideWarehouse->id]);
        $crossedReceipt = GoodsReceipt::factory()->for($aurora)->create($document + ['inbound_notice_id' => $crossedNotice->id]);

        $first = GoodsReceiptLine::factory()->for($receipt)->for($ownItem)->create([
            'sku' => 'SKU-ANTIGUO', 'description' => 'Mercancía registrada', 'lot' => 'LOTE-A',
            'location_id' => null, 'quantity_units' => 28, 'units_per_pallet' => 12, 'pallet_count' => 2,
            'pico_units' => 99, 'peak_1' => 3, 'peak_2' => 1,
            'serial_numbers' => ['INTERNO-SERIE'], 'notes' => 'INTERNO-LINEA',
        ]);
        $legacy = GoodsReceiptLine::factory()->for($receipt)->create([
            'item_id' => null, 'location_id' => null, 'sku' => 'LEGADO-07', 'description' => null, 'lot' => null,
            'quantity_units' => 7, 'units_per_pallet' => null, 'pallet_count' => 0, 'pico_units' => 7,
        ]);
        GoodsReceiptLine::factory()->for($receipt)->for($outsideItem)->create([
            'sku' => 'INTERNO-ITEM-CRUZADO', 'location_id' => null,
        ]);
        GoodsReceiptLine::factory()->for($receipt)->for($ownItem)->create([
            'description' => 'INTERNO-UBICACION-CRUZADA', 'location_id' => $outsideLocation->id,
        ]);

        $ownerHeaders = $this->headers($owner);
        $detail = self::DETAIL.$receipt->id;
        $this->getJson(self::API.'/me', $ownerHeaders)->assertOk()
            ->assertJsonFragment(['key' => 'receipts.detail', 'clientIds' => [(string) $aurora->id]]);
        $this->getJson(self::API.'/receipts', $ownerHeaders)->assertOk()->assertJsonCount(2, 'items')
            ->assertJsonFragment(['id' => 'entrada-'.$receipt->id])->assertJsonFragment(['id' => 'entrada-'.$pending->id]);

        $this->getJson($detail.'?limit=1', $ownerHeaders)->assertOk()->assertExactJson([
            'receipt' => [
                'id' => 'entrada-'.$receipt->id, 'reference' => 'ENT-PRUEBA-A', 'status' => GoodsReceipt::STATUS_CONFIRMED,
                'statusLabel' => 'Confirmada', 'createdAt' => '2026-12-30T12:00:00Z', 'hasIncident' => true,
                'receivedOn' => '2026-12-30', 'confirmedAt' => '2026-12-30T12:15:00Z',
            ],
            'items' => [[
                'id' => (string) $first->id, 'sku' => 'A-RECEPCION', 'description' => 'Mercancía registrada', 'lot' => 'LOTE-A',
                'recordedUnits' => 28, 'unitsPerPallet' => 12, 'palletCount' => 2, 'peakUnits' => [3, 1],
            ]],
            'page' => 1, 'nextPage' => 2,
        ]);
        $this->getJson($detail.'?limit=1&page=2', $ownerHeaders)->assertOk()
            ->assertJsonPath('items', [[
                'id' => (string) $legacy->id, 'sku' => 'LEGADO-07', 'description' => null, 'lot' => 'NO LOTE',
                'recordedUnits' => 7, 'unitsPerPallet' => null, 'palletCount' => 0, 'peakUnits' => [7],
            ]])->assertJsonPath('nextPage', null);
        $this->getJson(self::DETAIL.$pending->id, $ownerHeaders)->assertOk()
            ->assertJsonPath('receipt.confirmedAt', null)->assertJsonCount(0, 'items');
        $this->getJson($detail.'?limit=101', $ownerHeaders)->assertUnprocessable();
        $this->getJson($detail.'?page=1001', $ownerHeaders)->assertUnprocessable();
        $this->getJson(self::DETAIL.'0', $ownerHeaders)->assertNotFound();
        $this->getJson(self::API.'/documents', $ownerHeaders)->assertOk()->assertJsonCount(0, 'items');

        foreach ([$foreign, $withoutDocument, $crossedReceipt] as $hidden) {
            $this->getJson(self::DETAIL.$hidden->id, $ownerHeaders)->assertNotFound();
        }
        $this->getJson($detail, $this->headers($outside))->assertNotFound();
        $delegateHeaders = $this->headers($delegate);
        $this->getJson($detail, $delegateHeaders)->assertForbidden();
        $this->getJson(self::API.'/me', $delegateHeaders)->assertOk()->assertJsonMissing(['key' => 'receipts.detail']);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseMissing('audit_logs', ['auditable_type' => $receipt->getMorphClass(), 'auditable_id' => $receipt->id]);
    }

    public function test_administration_keeps_exact_warehouse_scope_and_direction_reads_authorized_receipts(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $otherClient = Client::factory()->create(['active' => true]);
        $allowed = Warehouse::factory()->for($client)->create(['active' => true]);
        $excluded = Warehouse::factory()->for($client)->create(['active' => true]);
        $otherWarehouse = Warehouse::factory()->for($otherClient)->create(['active' => true]);
        $allowedLocation = Location::factory()->for($allowed)->create();
        $excludedLocation = Location::factory()->for($excluded)->create();
        $item = Item::factory()->for($client)->create();
        $admin = $this->actor(Role::ADMINISTRACION);
        $direction = $this->actor(Role::SUPERADMIN);
        $operator = $this->actor(Role::ALMACEN);
        $this->scope($operator, $client, $allowed);
        $scope = $this->scope($admin, $client, $allowed);
        $this->scope($admin, $otherClient, $otherWarehouse);
        $allowedNotice = InboundNotice::query()->create(['client_id' => $client->id, 'warehouse_id' => $allowed->id]);
        $excludedNotice = InboundNotice::query()->create(['client_id' => $client->id, 'warehouse_id' => $excluded->id]);

        $legacy = GoodsReceipt::factory()->for($client)->create();
        GoodsReceiptLine::factory()->for($legacy)->for($item)->create(['location_id' => $allowedLocation->id]);
        $legacyOutside = GoodsReceipt::factory()->for($client)->create();
        GoodsReceiptLine::factory()->for($legacyOutside)->for($item)->create(['location_id' => $excludedLocation->id]);
        $linkedOutside = GoodsReceipt::factory()->for($client)->create(['inbound_notice_id' => $excludedNotice->id]);
        $linked = GoodsReceipt::factory()->for($client)->create(['inbound_notice_id' => $allowedNotice->id]);
        $visibleLine = GoodsReceiptLine::factory()->for($linked)->for($item)->create(['location_id' => $allowedLocation->id]);
        $unlocatedLine = GoodsReceiptLine::factory()->for($linked)->for($item)->create([
            'location_id' => null, 'unlocated_warehouse_id' => $allowed->id,
        ]);
        GoodsReceiptLine::factory()->for($linked)->for($item)->create(['location_id' => $excludedLocation->id]);
        GoodsReceiptLine::factory()->for($linked)->for($item)->create([
            'location_id' => null, 'unlocated_warehouse_id' => $excluded->id,
        ]);

        $adminHeaders = $this->headers($admin);
        $this->getJson(self::API.'/me', $adminHeaders)->assertOk()->assertJsonFragment(['key' => 'receipts.detail']);
        $this->getJson(self::API.'/receipts', $adminHeaders)->assertOk()->assertJsonCount(2, 'items')
            ->assertJsonFragment(['id' => 'entrada-'.$legacy->id])->assertJsonFragment(['id' => 'entrada-'.$linked->id]);
        $this->getJson(self::DETAIL.$legacy->id, $adminHeaders)->assertOk()->assertJsonCount(1, 'items');
        $this->getJson(self::DETAIL.$linked->id, $adminHeaders)->assertOk()->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.id', (string) $visibleLine->id)->assertJsonPath('items.1.id', (string) $unlocatedLine->id);
        $this->getJson(self::DETAIL.$legacyOutside->id, $adminHeaders)->assertNotFound();
        $this->getJson(self::DETAIL.$linkedOutside->id, $adminHeaders)->assertNotFound();

        $operatorHeaders = $this->headers($operator);
        $this->getJson(self::API.'/receipts', $operatorHeaders)->assertOk()->assertJsonCount(2, 'items');
        $this->getJson(self::API.'/me', $operatorHeaders)->assertOk()->assertJsonMissing(['key' => 'receipts.detail']);
        $this->getJson(self::DETAIL.$linked->id, $operatorHeaders)->assertForbidden();

        $directionHeaders = $this->headers($direction);
        $this->getJson(self::API.'/me', $directionHeaders)->assertOk()->assertJsonFragment(['key' => 'receipts.detail']);
        $this->getJson(self::API.'/receipts', $directionHeaders)->assertOk()->assertJsonCount(4, 'items');
        $this->getJson(self::DETAIL.$linked->id, $directionHeaders)->assertOk()->assertJsonCount(4, 'items');
        $this->getJson(self::DETAIL.$linkedOutside->id, $directionHeaders)->assertOk()->assertJsonCount(0, 'items');

        $scope->update(['enabled' => false]);
        $this->getJson(self::API.'/receipts', $adminHeaders)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson(self::DETAIL.$linked->id, $adminHeaders)->assertNotFound();
        $this->getJson(self::DETAIL.$legacy->id, $adminHeaders)->assertNotFound();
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

    private function scope(User $actor, Client $client, Warehouse $warehouse): OperationalTaskScope
    {
        return OperationalTaskScope::query()->create([
            'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
    }
}
