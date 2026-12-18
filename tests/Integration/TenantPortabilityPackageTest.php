<?php

namespace Tests\Integration;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\PortalCase;
use App\Models\ReturnCase;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ClientPortal\PortalReports;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\TenantPortabilityPackage;
use Tests\TestCase;
use ZipArchive;

final class TenantPortabilityPackageTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = config('database.default');
        $settings = config("database.connections.$connection");
        $sqlite = $connection === 'sqlite' && ($settings['database'] ?? null) === ':memory:';
        $mysql = $connection === 'mysql' && ($settings['host'] ?? null) === '127.0.0.1'
            && (string) ($settings['port'] ?? '') === '33774' && ($settings['database'] ?? null) === 'wms_om004_hilo4';
        if (! app()->environment('testing') || filled($settings['url'] ?? null) || (! $sqlite && ! $mysql)) {
            $this->fail('Se requiere SQLite en memoria o el MySQL aislado de OM-004.');
        }

        if ($sqlite) {
            $this->artisan('migrate')->assertSuccessful();
        }
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(static fn () => DB::rollBack());
        Storage::fake('local');
        Storage::fake('public');
        $this->path = Storage::disk('local')->path('tenant-portability.zip');
    }

    public function test_a_verified_package_recovers_only_the_tenants_rows_and_documents(): void
    {
        $owner = $this->owner('LAB-UNO');
        $other = $this->owner('LAB-DOS');
        $own = $this->businessRecords($owner, 24);
        $foreign = $this->businessRecords($other, 97);
        $colleague = $this->ownerUser($owner->client);
        $colleagueReport = $this->report($colleague);

        $service = new TenantPortabilityPackage;
        $hash = $service->create($owner, $this->path);
        $package = $service->read($this->path, $hash, 'LAB-UNO');
        $this->assertSame('LAB-UNO', $package['manifest']['client_code']);
        $this->assertSame(1, $package['manifest']['entries']['data/stock.json']['rows']);
        $this->assertSame(4, count($package['documents']));
        $this->assertSame('LAB-UNO recepción', $package['documents']['documents/receipts/'.$own['receipt']->id]);
        $this->assertSame('LAB-UNO conversación', $package['documents']['documents/case_messages/'.$own['message']->id]);
        $this->assertStringStartsWith("PK\x03\x04", $package['documents']['documents/reports/'.$own['reportId']]);
        $this->assertStringStartsWith('%PDF-', $package['documents']['documents/dispatches/'.$own['dispatch']->id]);
        $this->assertArrayNotHasKey('documents/receipts/'.$foreign['receipt']->id, $package['documents']);
        $this->assertArrayNotHasKey('documents/reports/'.$colleagueReport, $package['documents']);
        $this->assertNotContains('evidencia no compartida', $package['documents']);
        $metadata = json_encode([$package['manifest'], $package['data']], JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('LAB-DOS', $metadata);
        $this->assertStringNotContainsString('portal-private', $metadata);
        $this->assertStringNotContainsString('password', $metadata);
        $this->assertCount(1, $package['data']['return_lines']);
        $this->assertSame(['LAB-UNO devolución visible'], array_column($package['data']['return_events'], 'message'));
        $this->assertStringNotContainsString('nota de inspección interna', $metadata);

        $restored = $this->restoreInSeparateDatabase($package);
        $this->assertSame(24, (int) $restored->query("SELECT SUM(json_extract(payload, '$.quantity_units')) FROM records WHERE kind = 'stock'")->fetchColumn());
        $this->assertSame(9, (int) $restored->query("SELECT SUM(json_extract(payload, '$.remaining_units')) FROM records WHERE kind = 'reservations'")->fetchColumn());
        $this->assertSame(24, (int) $restored->query("SELECT SUM(json_extract(payload, '$.units_delta')) FROM records WHERE kind = 'movements'")->fetchColumn());
        $recoveredItem = $restored->query(
            "SELECT json_extract(s.payload, '$.lot'), json_extract(s.payload, '$.pallet_code'), json_extract(i.payload, '$.sku')
             FROM records s JOIN records i ON i.kind = 'items' AND i.id = json_extract(s.payload, '$.item_id') WHERE s.kind = 'stock'"
        )->fetch(PDO::FETCH_NUM);
        $this->assertSame(['LAB-UNO-LOTE', 'LAB-UNO-PALET', 'LAB-UNO-SKU'], $recoveredItem);
        $this->assertSame('LAB-UNO-SERIE', $restored->query("SELECT json_extract(payload, '$.number') FROM records WHERE kind = 'serials'")->fetchColumn());
        $this->assertSame('LAB-UNO-MAT', $restored->query("SELECT json_extract(payload, '$.code') FROM records WHERE kind = 'units'")->fetchColumn());
        $this->assertSame($own['order']->id, (int) $restored->query("SELECT json_extract(payload, '$.merchandise_request_id') FROM records WHERE kind = 'dispatches'")->fetchColumn());
        $this->assertSame(4, (int) $restored->query('SELECT COUNT(*) FROM documents')->fetchColumn());
        $this->assertSame($package['manifest']['entries']['documents/receipts/'.$own['receipt']->id]['sha256'],
            hash('sha256', $restored->query("SELECT contents FROM documents WHERE name LIKE 'documents/receipts/%'")->fetchColumn()));
        $this->assertDatabaseHas('stock_pallets', ['id' => $foreign['stock']->id, 'quantity_units' => 97]);
        $this->assertDatabaseHas('stock_pallets', ['id' => $own['stock']->id, 'quantity_units' => 24]);
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_fresh_identity_rejects_delegation_revocation_and_non_client_roles(): void
    {
        $owner = $this->owner('LAB-UNO');
        $delegate = $this->ownerUser($owner->client, ['portal_permissions' => ['reports']]);
        $inactive = $this->ownerUser($owner->client);
        User::query()->whereKey($inactive->id)->update(['active' => false]);
        $staff = User::factory()->create(['client_id' => $owner->client_id, 'role_id' => Role::query()->firstOrCreate(
            ['slug' => Role::ADMINISTRACION], ['name' => 'Administración', 'level' => 30],
        )->id]);

        foreach ([$delegate, $inactive, $staff] as $actor) {
            try {
                (new TenantPortabilityPackage)->create($actor, $this->path);
                $this->fail('El actor no titular pudo exportar.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
        $this->assertFileDoesNotExist($this->path);
    }

    public function test_a_cross_tenant_reference_prevents_a_partial_export(): void
    {
        $owner = $this->owner('LAB-UNO');
        $own = $this->businessRecords($owner, 24);
        $foreign = $this->businessRecords($this->owner('LAB-DOS'), 97);
        DB::table('goods_receipt_lines')->where('id', $own['line']->id)->update(['item_id' => $foreign['item']->id]);

        $this->expectExceptionMessage('El origen contiene una referencia ausente o fuera del titular.');
        (new TenantPortabilityPackage)->create($owner, $this->path);
    }

    public function test_an_ambiguous_document_reference_is_rejected(): void
    {
        $owner = $this->owner('LAB-UNO');
        $own = $this->businessRecords($owner, 24);
        $foreign = $this->businessRecords($this->owner('LAB-DOS'), 97);
        $foreign['receipt']->update(['document_path' => strtoupper($own['receipt']->document_path)]);

        $this->expectExceptionMessage('El origen del documento no es inequívoco para el titular.');
        (new TenantPortabilityPackage)->create($owner, $this->path);
    }

    public function test_a_missing_document_is_rejected(): void
    {
        $owner = $this->owner('LAB-UNO');
        $own = $this->businessRecords($owner, 24);
        Storage::disk('public')->delete($own['receipt']->document_path);

        $this->expectExceptionMessage('Falta un documento del titular.');
        (new TenantPortabilityPackage)->create($owner, $this->path);
    }

    public function test_recovery_rejects_a_package_for_another_tenant(): void
    {
        $owner = $this->owner('LAB-UNO');
        $service = new TenantPortabilityPackage;
        $hash = $service->create($owner, $this->path);

        $this->expectExceptionMessage('El formato, el ámbito o el inventario del paquete no coincide.');
        $service->read($this->path, $hash, 'LAB-DOS');
    }

    public function test_recovery_rejects_a_document_whose_integrity_differs_from_the_manifest(): void
    {
        $owner = $this->owner('LAB-UNO');
        $own = $this->businessRecords($owner, 24);
        $service = new TenantPortabilityPackage;
        $service->create($owner, $this->path);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($this->path));
        $this->assertTrue($zip->addFromString('documents/receipts/'.$own['receipt']->id, 'LAB-UNO RECEPCIÓN'));
        $this->assertTrue($zip->close());

        $this->expectExceptionMessage('La integridad de una entrada del paquete no coincide.');
        $service->read($this->path, hash_file('sha256', $this->path), 'LAB-UNO');
    }

    private function owner(string $code): User
    {
        return $this->ownerUser(Client::factory()->create(['code' => $code, 'name' => $code, 'active' => true]));
    }

    private function ownerUser(Client $client, array $attributes = []): User
    {
        $role = Role::query()->firstOrCreate(['slug' => Role::CLIENTE], ['name' => 'Cliente', 'level' => 10]);

        return User::factory()->create($attributes + [
            'client_id' => $client->id, 'role_id' => $role->id, 'portal_permissions' => null, 'active' => true,
        ]);
    }

    private function businessRecords(User $owner, int $quantity): array
    {
        $code = $owner->client->code;
        $item = Item::factory()->create(['client_id' => $owner->client_id, 'sku' => $code.'-SKU']);
        $receiptPath = 'goods-receipts/'.$code.'.txt';
        Storage::disk('public')->put($receiptPath, $code.' recepción');
        $receipt = GoodsReceipt::factory()->create([
            'client_id' => $owner->client_id, 'document_path' => $receiptPath, 'document_original_name' => 'recepcion.txt',
        ]);
        $line = GoodsReceiptLine::factory()->create([
            'goods_receipt_id' => $receipt->id, 'item_id' => $item->id, 'sku' => $item->sku,
            'lot' => $code.'-LOTE', 'quantity_units' => $quantity,
        ]);
        $stock = StockPallet::factory()->for($item)->create([
            'client_id' => $owner->client_id, 'goods_receipt_id' => $receipt->id, 'lot' => $code.'-LOTE',
            'pallet_code' => $code.'-PALET', 'quantity_units' => $quantity, 'units_per_pallet' => $quantity,
            'full_pallets' => 1, 'peaks_count' => 0, 'peak_1' => 0,
        ]);
        DB::table('stock_serials')->insert([
            'stock_pallet_id' => $stock->id, 'item_id' => $item->id, 'goods_receipt_line_id' => $line->id,
            'number' => $code.'-SERIE', 'number_key' => hash('sha256', $code.'-SERIE'),
        ]);
        $unit = LogisticUnit::query()->create([
            'client_id' => $owner->client_id, 'stock_pallet_id' => $stock->id, 'code' => $code.'-MAT',
            'status' => 'active', 'kind' => 'pallet', 'contents' => [], 'operation_key' => (string) Str::uuid(),
            'operation_fingerprint' => hash('sha256', $code),
        ]);
        $order = MerchandiseRequest::factory()->create(['client_id' => $owner->client_id, 'requested_by' => $owner->id, 'portal_reference' => $code.'-PEDIDO']);
        $orderLine = MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $order->id, 'item_id' => $item->id, 'stock_pallet_id' => $stock->id, 'requested_units' => 9,
        ]);
        StockReservation::query()->create([
            'client_id' => $owner->client_id, 'merchandise_request_id' => $order->id,
            'merchandise_request_line_id' => $orderLine->id, 'stock_pallet_id' => $stock->id,
            'logistic_unit_id' => $unit->id, 'remaining_units' => 9,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $owner->client_id, 'merchandise_request_id' => $order->id, 'type' => GoodsDispatch::TYPE_REQUEST,
            'status' => GoodsDispatch::STATUS_SENT, 'sent_at' => now(),
        ]);
        GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id, 'item_id' => $item->id, 'source_request_line_id' => $orderLine->id,
            'stock_pallet_id' => $stock->id, 'sku' => $item->sku, 'description' => $item->description,
            'lot' => $stock->lot, 'confirmed_at' => now(), 'loaded_pallets' => 1, 'units_per_pallet' => $quantity,
        ]);
        InventoryMovement::query()->create([
            'client_id' => $owner->client_id, 'item_id' => $item->id, 'stock_pallet_id' => $stock->id, 'sku' => $item->sku,
            'lot' => $stock->lot, 'units_before' => 0, 'units_delta' => $quantity, 'units_after' => $quantity,
            'movement_type' => InventoryMovement::RECEIPT, 'uuid' => (string) Str::uuid(), 'correlation_id' => (string) Str::uuid(),
            'idempotency_key' => $code.'-recepcion', 'effective_at' => now(), 'recorded_at' => now(),
        ]);
        $this->returnRecords($owner, $dispatch);
        $case = PortalCase::query()->create([
            'client_id' => $owner->client_id, 'opened_by' => $owner->id, 'public_id' => (string) Str::uuid(),
            'subject' => $code.' consulta', 'category' => 'question',
        ]);
        $attachmentPath = 'portal-private/attachments/'.$code.'.txt';
        Storage::disk('local')->put($attachmentPath, $code.' conversación');
        $message = $case->messages()->create([
            'author_id' => $owner->id, 'from_staff' => false, 'body' => $code.' caso',
            'attachment_path' => $attachmentPath, 'attachment_name' => 'consulta.txt',
        ]);
        $reportId = $this->report($owner);

        return compact('item', 'receipt', 'line', 'stock', 'order', 'dispatch', 'message', 'reportId');
    }

    private function returnRecords(User $owner, GoodsDispatch $dispatch): void
    {
        $code = $owner->client->code;
        $warehouse = Warehouse::factory()->create(['client_id' => $owner->client_id]);
        $return = ReturnCase::query()->create([
            'client_id' => $owner->client_id, 'warehouse_id' => $warehouse->id, 'goods_dispatch_id' => $dispatch->id,
            'public_id' => (string) Str::uuid(), 'kind' => 'return', 'state' => 'inspection',
            'external_reference' => $code.'-DEV', 'creation_hash' => hash('sha256', $code), 'reason' => 'Caso sintético',
        ]);
        $evidence = "quarantine/$code.txt";
        Storage::disk('local')->put($evidence, 'evidencia no compartida');
        $return->lines()->create([
            'description' => $code.' devolución', 'expected_units' => 1, 'received_units' => 1, 'state' => 'inspected',
            'operation_key' => (string) Str::uuid(), 'creation_hash' => hash('sha256', $code), 'evidence_path' => $evidence,
        ]);
        foreach (['client' => $code.' devolución visible', 'internal' => 'nota de inspección interna'] as $visibility => $message) {
            $return->events()->create([
                'operation_key' => (string) Str::uuid(), 'fingerprint' => hash('sha256', $visibility),
                'action' => 'inspection', 'message' => $message, 'visibility' => $visibility,
            ]);
        }
    }

    private function report(User $owner): int
    {
        $report = app(PortalReports::class)->generate($owner, ['stock']);

        return (int) DB::table('portal_report_runs')->where('public_id', $report)->value('id');
    }

    private function restoreInSeparateDatabase(array $package): PDO
    {
        $target = new PDO('sqlite::memory:');
        $target->exec('CREATE TABLE records (kind TEXT, id INTEGER, payload TEXT NOT NULL, PRIMARY KEY (kind, id))');
        $target->exec('CREATE TABLE documents (name TEXT PRIMARY KEY, contents BLOB NOT NULL)');
        $record = $target->prepare('INSERT INTO records VALUES (?, ?, ?)');
        $document = $target->prepare('INSERT INTO documents VALUES (?, ?)');

        $target->beginTransaction();
        foreach ($package['data'] as $name => $rows) {
            foreach ($rows as $row) {
                if (! $record->execute([$name, $row['id'], json_encode($row, JSON_THROW_ON_ERROR)])) {
                    throw new RuntimeException('Fallo al recuperar un registro en el recinto.');
                }
            }
        }
        foreach ($package['documents'] as $name => $contents) {
            $document->bindValue(1, $name);
            $document->bindValue(2, $contents, PDO::PARAM_LOB);
            $document->execute();
        }
        $target->commit();

        return $target;
    }
}
