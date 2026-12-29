<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\InboundNotice;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptDocumentArchive;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

final class DeliveryNoteArchiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_admin_previews_and_downloads_original_receipts_as_a_zip(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $admin = $this->actor(Role::ADMINISTRACION);
        $supplier = Supplier::factory()->for($client)->create(['name' => 'Proveedor común']);
        $first = $this->receipt($client, 'ENT-PRUEBA-A', 'contenido original A', 'local', $supplier);
        $second = $this->receipt($client, 'ENT-PRUEBA-B', 'contenido original B', 'public', $supplier);
        $this->actingAs($admin);

        $this->get(route('delivery-notes.management.index', ['client_id' => $client->id]))
            ->assertOk()->assertSee('Revisar descarga en ZIP')->assertSee('Seleccionar ENT-PRUEBA-A');

        $this->preview($client, [$second->id, $first->id])->assertRedirect($this->route('review'));
        $review = $this->get($this->route('review'))->assertOk()
            ->assertSee($client->name)->assertSee('2 archivos')->assertSee('ENT-PRUEBA-A')->assertSee('ENT-PRUEBA-B');
        $this->assertDatabaseMissing('audit_logs', ['event' => 'goods_receipt_documents_archive_prepared']);

        $selection = $review->viewData('selection');
        $this->assertArrayNotHasKey('path', $selection['documents'][$first->id]);
        $this->assertNotSame($selection['documents'][$first->id]['filename'], $selection['documents'][$second->id]['filename']);
        $response = $this->post($this->route('download'), ['token' => $selection['token']])
            ->assertOk()->assertDownload('albaranes-entrada-'.now()->format('Ymd').'.zip');
        $this->assertSame('application/zip', $response->headers->get('Content-Type'));
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        try {
            $this->assertTrue($zip->open($path));
            $this->assertSame(2, $zip->numFiles);
            $this->assertSame('contenido original A', $zip->getFromName($selection['documents'][$first->id]['filename']));
            $this->assertSame('contenido original B', $zip->getFromName($selection['documents'][$second->id]['filename']));
        } finally {
            $zip->close();
            unlink($path);
        }

        $event = AuditLog::query()->where('event', 'goods_receipt_documents_archive_prepared')->sole();
        $this->assertSame($client->id, $event->client_id);
        $this->assertSame($admin->id, $event->user_id);
        $this->assertSame([$second->id, $first->id], $event->new_values['receipt_ids']);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_reservations', 0);
    }

    public function test_archive_enforces_roles_client_scope_and_session_ownership(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $other = Client::factory()->create(['active' => true]);
        $one = $this->receipt($client, 'ENT-PROPIA', 'original');
        $foreign = $this->receipt($other, 'ENT-AJENA', 'ajeno');

        $this->get($this->route('review'))->assertRedirect(route('login'));
        foreach ([Role::ALMACEN, Role::CLIENTE] as $role) {
            $this->actingAs($this->actor($role, $client));
            $this->preview($client, [$one->id])->assertForbidden();
            $this->get($this->route('review'))->assertForbidden();
            $this->post($this->route('download'))->assertForbidden();
        }

        $this->actingAs($this->actor(Role::ADMINISTRACION, $client));
        $this->preview($other, [$foreign->id])->assertForbidden();

        $admin = $this->actor(Role::ADMINISTRACION);
        $this->actingAs($admin);
        $this->preview($client, [$one->id, $foreign->id])->assertSessionHasErrors('receipts');
        $this->get($this->route('review'))->assertRedirect(route('delivery-notes.management.index'));
        $this->preview($client, [$one->id])->assertRedirect($this->route('review'));
        $selection = $this->get($this->route('review'))->assertOk()->assertDontSee('ENT-AJENA')->viewData('selection');

        $this->actingAs($this->actor(Role::ADMINISTRACION));
        $this->post($this->route('download'), ['token' => $selection['token']])->assertConflict();
        $this->get($this->route('review'))->assertRedirect(route('delivery-notes.management.index'));

        $this->actingAs($admin);
        $this->travel(16)->minutes();
        $this->post($this->route('download'), ['token' => $selection['token']])->assertConflict();
        $this->assertDatabaseMissing('audit_logs', ['event' => 'goods_receipt_documents_archive_prepared']);
    }

    public function test_notice_scope_is_rechecked_before_creating_the_zip(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $admin = $this->actor(Role::ADMINISTRACION);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $receipt = $this->receipt($client, 'ENT-AVISO', 'contenido');
        $notice = InboundNotice::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'created_by' => $admin->id,
            'expected_on' => '2026-12-29',
        ]);
        $receipt->forceFill(['inbound_notice_id' => $notice->id])->save();
        $this->actingAs($admin);

        $this->preview($client, [$receipt->id])->assertSessionHasErrors('receipts');
        $scope = OperationalTaskScope::query()->create([
            'client_id' => $client->id,
            'warehouse_id' => $warehouse->id,
            'user_id' => $admin->id,
            'enabled' => true,
        ]);
        $this->preview($client, [$receipt->id])->assertRedirect($this->route('review'));
        $selection = $this->get($this->route('review'))->assertOk()->viewData('selection');
        $scope->update(['enabled' => false]);

        $this->post($this->route('download'), ['token' => $selection['token']])
            ->assertRedirect($this->route('review'))->assertSessionHasErrors('receipts');
        $this->get($this->route('review'))->assertRedirect(route('delivery-notes.management.index'))->assertSessionHasErrors('receipts');
        $this->post($this->route('download'), ['token' => $selection['token']])->assertConflict();
        $this->assertDatabaseMissing('audit_logs', ['event' => 'goods_receipt_documents_archive_prepared']);
    }

    public function test_changed_or_missing_attachment_denies_the_entire_zip(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $this->actingAs($this->actor(Role::ADMINISTRACION));
        $first = $this->receipt($client, 'ENT-A', 'AAAA');
        $second = $this->receipt($client, 'ENT-B', 'BBBB');

        $this->preview($client, [$first->id, $second->id])->assertRedirect($this->route('review'));
        $selection = $this->get($this->route('review'))->assertOk()->viewData('selection');
        Storage::disk('local')->put($second->document_path, 'CCCC');
        $this->post($this->route('download'), ['token' => $selection['token']])
            ->assertRedirect($this->route('review'))->assertSessionHasErrors('receipts');
        $this->get($this->route('review'))->assertOk()->assertSee('Ha cambiado un albarán');

        Storage::disk('local')->delete($second->document_path);
        $this->post($this->route('download'), ['token' => $selection['token']])
            ->assertRedirect($this->route('review'))->assertSessionHasErrors('receipts');
        $this->get($this->route('review'))->assertOk()->assertSee('El archivo adjunto de ENT-B no está disponible.');
        $this->assertDatabaseMissing('audit_logs', ['event' => 'goods_receipt_documents_archive_prepared']);
    }

    public function test_selection_count_duplicate_and_total_size_limits_are_checked(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $this->actingAs($this->actor(Role::ADMINISTRACION));
        $first = $this->receipt($client, 'ENT-A', 'documento');
        $second = $this->receipt($client, 'ENT-B', 'documento');

        $this->preview($client, [])->assertSessionHasErrors('receipt_ids');
        $this->preview($client, [$first->id, $first->id])->assertSessionHasErrors('receipt_ids.0');
        $this->preview($client, range(1, GoodsReceiptDocumentArchive::MAX_DOCUMENTS + 1))->assertSessionHasErrors('receipt_ids');

        $stream = fopen(Storage::disk('local')->path($second->document_path), 'r+b');
        try {
            $this->assertTrue(ftruncate($stream, GoodsReceiptDocumentArchive::MAX_BYTES));
        } finally {
            fclose($stream);
        }
        $this->preview($client, [$first->id, $second->id])->assertSessionHasErrors('receipts');
        $this->assertDatabaseMissing('audit_logs', ['event' => 'goods_receipt_documents_archive_prepared']);
    }

    private function route(string $action): string
    {
        return route('delivery-notes.archive.'.$action);
    }

    private function preview(Client $client, array $receiptIds)
    {
        return $this->from(route('delivery-notes.management.index', ['client_id' => $client->id]))
            ->post($this->route('preview'), ['client_id' => $client->id, 'receipt_ids' => $receiptIds]);
    }

    private function actor(string $roleSlug, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $roleSlug)->sole())
            ->create(['active' => true, 'client_id' => $client?->id]);
    }

    private function receipt(Client $client, string $number, string $contents, string $disk = 'local', ?Supplier $supplier = null): GoodsReceipt
    {
        $path = 'goods-receipts/'.$number.'.pdf';
        Storage::disk($disk)->put($path, $contents);

        return GoodsReceipt::factory()->for($client)->create([
            'supplier_id' => $supplier?->id,
            'receipt_number' => $number,
            'received_at' => '2026-12-29',
            'document_path' => $path,
            'document_original_name' => $number.'.pdf',
            'document_mime' => 'application/pdf',
        ]);
    }
}
