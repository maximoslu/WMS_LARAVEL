<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTaskScope;
use App\Models\ReceiptQuarantineCase;
use App\Models\ReturnCase;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\GoodsReceipts\ReceiptQuarantine;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobileReceiptQuarantineFixture;
use Tests\TestCase;

final class MobileReceiptQuarantineReaderTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1/receipts/quarantines';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
        config(['mobile.variant' => 'grouped', 'mobile.receipt_quarantine_read' => true]);
    }

    public function test_totals_separate_pending_damage_from_held_stock_across_pages_and_hide_resolved_cases(): void
    {
        [$client, $warehouse, $location, $item] = $this->pair();
        $operator = $this->actor(Role::ALMACEN, $client);
        $admin = $this->actor(Role::ADMINISTRACION, $client);
        $this->grant($operator, $client, $warehouse);
        $this->grant($admin, $client, $warehouse);
        [$booked, $bookedLine, $held] = $this->case($operator, $client, $location, $item, 5);
        app(GoodsReceiptConfirmationService::class)->confirm($booked, $operator);
        [$recorded, $recordedLine, $pending] = $this->case($operator, $client, $location, $item, 3);

        [$releasedReceipt, , $released] = $this->case($operator, $client, $location, $item, 2);
        app(GoodsReceiptConfirmationService::class)->confirm($releasedReceipt, $operator);
        app(ReceiptQuarantine::class)->release($admin, $releasedReceipt, $released, 'Revisión sintética', (string) Str::uuid());
        [$cancelledReceipt] = $this->case($operator, $client, $location, $item, 7);
        app(ReceiptQuarantine::class)->cancelPending($admin, $cancelledReceipt);

        $heldRow = $held->fresh();
        $stock = StockPallet::query()->whereKey($heldRow->stock_pallet_id)->firstOrFail()->getRawOriginal();
        $ledger = InventoryMovement::query()->count();
        $files = Storage::disk('local')->allFiles();
        $headers = $this->headers($operator);
        $auditCount = AuditLog::query()->count();
        $totals = ['pendingCases' => 1, 'pendingUnits' => 3, 'heldCases' => 1, 'heldUnits' => 5];
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()
            ->assertJsonFragment(['key' => 'receipts.quarantine.read'])
            ->assertJsonFragment(['clientId' => (string) $client->id, 'warehouseId' => (string) $warehouse->id]);
        $this->getJson($this->url($client, $warehouse, ['limit' => 1]), $headers)->assertOk()
            ->assertJsonPath('totals', $totals)->assertJsonPath('page', 1)->assertJsonPath('nextPage', 2)
            ->assertJsonPath('clientId', (string) $client->id)->assertJsonPath('warehouseId', (string) $warehouse->id)
            ->assertJsonPath('items.0.id', (string) $pending->id)
            ->assertJsonPath('items.0.receiptId', 'entrada-'.$recorded->id)
            ->assertJsonPath('items.0.receiptReference', $recorded->receipt_number)
            ->assertJsonPath('items.0.lineId', (string) $recordedLine->id)->assertJsonPath('items.0.units', 3)
            ->assertJsonPath('items.0.location', $location->code)->assertJsonPath('items.0.state', 'pending')->assertJsonPath('items.0.heldAt', null)
            ->assertJsonMissingPath('items.0.reason')->assertJsonMissingPath('items.0.evidence_path')
            ->assertJsonMissingPath('items.0.recorded_by')->assertJsonMissingPath('items.0.stock_pallet_id');
        $this->getJson($this->url($client, $warehouse, ['limit' => 1, 'page' => 2]), $headers)->assertOk()
            ->assertJsonPath('totals', $totals)->assertJsonPath('page', 2)->assertJsonPath('nextPage', null)
            ->assertJsonPath('items.0.id', (string) $held->id)->assertJsonPath('items.0.receiptId', 'entrada-'.$booked->id)
            ->assertJsonPath('items.0.lineId', (string) $bookedLine->id)->assertJsonPath('items.0.sku', $item->sku)
            ->assertJsonPath('items.0.lot', 'LOTE-LAB')->assertJsonPath('items.0.units', 5)
            ->assertJsonPath('items.0.state', 'held')->assertJsonPath('items.0.heldAt', $heldRow->held_at->utc()->toIso8601ZuluString());
        $this->getJson($this->url($client, $warehouse, ['limit' => 1, 'page' => 3]), $headers)->assertOk()
            ->assertJsonPath('totals', $totals)->assertJsonCount(0, 'items');
        $this->assertSame($stock, StockPallet::query()->findOrFail($heldRow->stock_pallet_id)->getRawOriginal());
        $this->assertDatabaseCount('inventory_movements', $ledger);
        $this->assertDatabaseCount('audit_logs', $auditCount);
        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertSame($files, Storage::disk('local')->allFiles());
    }

    public function test_reader_uses_the_exact_pair_and_existing_receipt_visibility(): void
    {
        [$client, $warehouse, $location, $item] = $this->pair();
        $shared = Warehouse::factory()->create(['active' => true, 'client_id' => null]);
        [$otherClient] = $this->pair();
        $operator = $this->actor(Role::ALMACEN);
        $other = $this->actor(Role::ALMACEN);
        $executive = $this->actor(Role::SUPERADMIN);
        $owner = $this->actor(Role::CLIENTE, $client);
        $this->grant($operator, $client, $warehouse);
        $this->grant($operator, $otherClient, $shared);
        $this->grant($other, $client, $shared);
        [$receipt] = $this->case($operator, $client, $location, $item, 4);
        $headers = $this->headers($operator);
        $this->getJson($this->url($client, $warehouse), $headers)->assertOk()->assertJsonCount(1, 'items');
        $this->getJson($this->url($client, $shared), $headers)->assertNotFound();
        $this->getJson($this->url($client, $warehouse), $this->headers($other))->assertNotFound();
        $this->getJson($this->url($client, $warehouse), $this->headers($owner))->assertForbidden();
        $executiveHeaders = $this->headers($executive);
        $this->getJson($this->url($client, $warehouse), $executiveHeaders)->assertOk()->assertJsonCount(1, 'items');
        $this->getJson($this->url($client, $warehouse, ['limit' => 51]), $headers)->assertUnprocessable();
        $this->getJson(self::API, $headers)->assertUnprocessable();

        $otherLocation = Location::factory()->for($shared)->create();
        GoodsReceiptLine::factory()->for($receipt)->for($item)->for($otherLocation)->create();
        $this->getJson($this->url($client, $warehouse), $headers)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($this->url($client, $warehouse), $executiveHeaders)->assertOk()->assertJsonCount(1, 'items');

        OperationalTaskScope::query()->where('user_id', $operator->id)->where('client_id', $client->id)
            ->where('warehouse_id', $warehouse->id)->update(['enabled' => false]);
        $this->getJson($this->url($client, $warehouse), $headers)->assertNotFound();
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonMissing(['key' => 'receipts.quarantine.read']);
        $warehouse->update(['active' => false]);
        $this->getJson($this->url($client, $warehouse), $executiveHeaders)->assertNotFound();

        config(['mobile.receipt_quarantine_read' => false]);
        $this->getJson($this->url($otherClient, $shared), $headers)->assertNotFound();
    }

    public function test_linked_unlocated_hold_is_visible_while_returns_and_inconsistent_batches_are_excluded(): void
    {
        [$client, $warehouse, $location, $item] = $this->pair();
        $operator = $this->actor(Role::ALMACEN, $client);
        $admin = $this->actor(Role::ADMINISTRACION, $client);
        $this->grant($operator, $client, $warehouse);
        $this->grant($admin, $client, $warehouse);
        $notice = app(InboundNotices::class)->create($admin, [
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id,
            'lines' => [['item_id' => $item->id, 'expected_units' => 6]],
        ]);
        [$receipt, , $case] = $this->case($operator, $client, $location, $item, 6, $notice->id);
        app(GoodsReceiptConfirmationService::class)->confirm($receipt, $operator);
        [$returns] = $this->case($operator, $client, $location, $item, 5);
        $returned = ReturnCase::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'public_id' => (string) Str::uuid(),
            'creation_hash' => str_repeat('a', 64), 'kind' => 'client', 'state' => 'inspection', 'reason' => 'Devolución sintética',
        ]);
        $returned->lines()->create([
            'goods_receipt_id' => $returns->id, 'operation_key' => (string) Str::uuid(),
            'creation_hash' => str_repeat('b', 64), 'description' => 'Línea de control excluida',
        ]);

        $headers = $this->headers($operator);
        $url = $this->url($client, $warehouse);
        $this->getJson($url, $headers)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', (string) $case->id)->assertJsonPath('items.0.state', 'held')
            ->assertJsonPath('items.0.location', null)
            ->assertJsonPath('totals', ['pendingCases' => 0, 'pendingUnits' => 0, 'heldCases' => 1, 'heldUnits' => 6]);

        DB::table('stock_pallets')->where('id', $case->fresh()->stock_pallet_id)
            ->update(['blocked_reason' => ReceiptQuarantineCase::BATCH_MARKER.($case->id + 1)]);
        $before = InventoryMovement::query()->count();
        $this->getJson($url, $headers)->assertOk()->assertJsonCount(0, 'items')
            ->assertJsonPath('totals', ['pendingCases' => 0, 'pendingUnits' => 0, 'heldCases' => 0, 'heldUnits' => 0]);
        $this->assertDatabaseCount('inventory_movements', $before);
        $this->assertSame(ReceiptQuarantineCase::HELD, $case->fresh()->status);
    }

    public function test_window_fixture_reconciles_three_cases_and_archives_their_scope_without_releasing_stock(): void
    {
        $admin = $this->actor(Role::ADMINISTRACION);
        $operator = $this->actor(Role::ALMACEN);
        $control = $this->actor(Role::ALMACEN);
        foreach (['administracion' => $admin, 'almacen' => $operator, 'almacen2' => $control] as $actorName => $user) {
            $user->update(['email' => $actorName.'@mobile-lab.test']);
        }
        $fixture = new MobileReceiptQuarantineFixture('RL30DEC32F7');
        $manifest = $fixture->seed();
        $linked = GoodsReceipt::query()->whereIn('receipt_number', [
            $manifest['quarantinePendingReference'], $manifest['quarantineHeldReference'], $manifest['quarantineOtherReference'],
        ])->whereNotNull('inbound_notice_id')->pluck('inbound_notice_id');
        $this->assertCount(3, $linked);
        $this->assertCount(2, $linked->unique());
        $client = Client::query()->findOrFail($manifest['quarantineClientId']);
        $warehouse = Warehouse::query()->findOrFail($manifest['quarantineWarehouseId']);
        $otherClient = Client::query()->findOrFail($manifest['quarantineOtherClientId']);
        $otherWarehouse = Warehouse::query()->findOrFail($manifest['quarantineOtherWarehouseId']);
        $headers = $this->headers($operator);
        $controlHeaders = $this->headers($control);

        $this->getJson($this->url($client, $warehouse), $headers)->assertOk()->assertJsonCount(2, 'items')
            ->assertJsonPath('totals', ['pendingCases' => 1, 'pendingUnits' => 4, 'heldCases' => 1, 'heldUnits' => 6]);
        $this->getJson($this->url($otherClient, $otherWarehouse), $headers)->assertNotFound();
        $this->getJson($this->url($otherClient, $otherWarehouse), $controlHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.receiptReference', $manifest['quarantineOtherReference']);
        $this->assertSame([
            'quarantineReadPendingCases' => 2, 'quarantineReadHeldCases' => 1, 'quarantineReadTrackedUnits' => 13, 'quarantineReadWrites' => 0,
        ], $fixture->audit($manifest['quarantineAuditSha256']));
        $case = ReceiptQuarantineCase::query()->where('status', ReceiptQuarantineCase::HELD)->sole();
        $row = DB::table('receipt_quarantine_cases')->where('id', $case->id);
        $row->update(['reason' => 'Cambio sintético para comprobar el auditor.']);
        try {
            $fixture->audit($manifest['quarantineAuditSha256']);
            $this->fail('El auditor aceptó una modificación.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('La consulta modificó retenciones', $exception->getMessage());
        }
        $row->update(['reason' => $case->reason]);
        $this->assertSame(['quarantineReadScopesRetired' => 4, 'quarantineReadClientsArchived' => 2], $fixture->close());
        $this->assertSame(ReceiptQuarantineCase::HELD, $case->fresh()->status);
        $this->assertSame(StockPallet::STATUS_BLOCKED, StockPallet::query()->sole()->status);
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    private function pair(): array
    {
        $client = Client::factory()->create(['active' => true, 'stock_reservations_enabled_at' => now()]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);

        return [$client, $warehouse, Location::factory()->for($warehouse)->create(), Item::factory()->for($client)->create(['units_per_pallet' => 100])];
    }

    private function actor(string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
            'active' => true, 'client_id' => $client?->id,
        ]);
    }

    private function grant(User $actor, Client $client, Warehouse $warehouse): void
    {
        OperationalTaskScope::query()->create([
            'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
    }

    private function case(User $actor, Client $client, Location $location, Item $item, int $units, ?int $notice = null): array
    {
        $receipt = GoodsReceipt::factory()->for($client)->create(['notify_on_confirmation' => false, 'inbound_notice_id' => $notice]);
        $line = GoodsReceiptLine::factory()->for($receipt)->for($item)->create([
            'location_id' => $notice === null ? $location->id : null,
            'unlocated_warehouse_id' => $notice === null ? null : $location->warehouse_id,
            'sku' => $item->sku, 'quantity_units' => $units, 'units_per_pallet' => 100,
            'pallet_count' => 0, 'pico_units' => $units, 'lot' => 'LOTE-LAB',
        ]);
        $case = app(ReceiptQuarantine::class)->record(
            $actor, $receipt, $line, $units, 'Motivo sintético privado',
            UploadedFile::fake()->createWithContent('prueba.pdf', "%PDF-1.4\n% Evidencia ficticia\n"), (string) Str::uuid(),
        );

        return [$receipt, $line, $case];
    }

    private function url(Client $client, Warehouse $warehouse, array $query = []): string
    {
        return self::API.'?'.http_build_query(['clientId' => $client->id, 'warehouseId' => $warehouse->id] + $query);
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
