<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\GoodsReceipts\GoodsReceiptAiExtractionService;
use Database\Seeders\RoleSeeder;
use Dompdf\Dompdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GoodsReceiptAiReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::preventStrayRequests();
        Storage::fake('local');
        Notification::fake();
        config(['services.openai.receipt_enabled' => true, 'services.openai.api_key' => 'fictitious-test-key']);
    }

    public function test_explicit_interpretation_preserves_header_and_keeps_physical_counts_unconfirmed(): void
    {
        $this->seed(RoleSeeder::class);
        $actor = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->firstOrFail())->create();
        $receipt = $this->receipt($actor);
        $supplier = Supplier::factory()->for($receipt->client)->create(['name' => 'Proveedor sintético uno', 'tax_id' => 'QA-X01']);
        $item = Item::factory()->for($receipt->client)->create(['sku' => 'QA-UNO', 'units_per_pallet' => 999]);
        $fake = [
            'supplier_name' => 'CASA SINTÉTICA',
            'supplier_legal_name' => 'Proveedor sintético uno',
            'supplier_tax_id' => 'QA X-01',
            'delivery_note_number' => 'QA-ALB-001',
            'document_date' => '2026-12-28',
            'references' => ['PEDIDO-QA'],
            'document_legibility' => 'legible',
            'declared_total_units' => 3750,
            'lines' => [[
                'sku' => 'QA-UNO', 'description' => 'Caja ficticia', 'lot' => 'QA01',
                'reported_quantity' => 3750, 'quantity_unit' => 'units', 'total_units' => 3750,
                'units_per_pallet' => 240, 'full_pallets' => null, 'peaks' => null,
                'physical_pallets_declared' => null, 'page' => 2,
            ]],
        ];
        $this->respond($fake);

        $this->actingAs($actor)->get(route('goods-receipts.show', $receipt))->assertOk();
        Http::assertNothingSent();
        $this->post(route('goods-receipts.ai-extract', $receipt))->assertRedirect(route('goods-receipts.show', $receipt));

        $receipt->refresh();
        $proposal = $receipt->ai_extracted_data;
        $line = $proposal['lines'][0];
        $this->assertSame('2026-12-30', $receipt->received_at->format('Y-m-d'));
        $this->assertSame('OPERARIO-001', $receipt->receipt_number);
        $this->assertSame('2026-12-28', $proposal['document_date']);
        $this->assertSame($supplier->id, $proposal['matched_supplier_id']);
        $this->assertSame($item->id, $line['matched_item_id']);
        $this->assertSame(15, $line['full_pallets']);
        $this->assertSame([150], $line['peaks']);
        $this->assertNull($line['declared_full_pallets']);
        $this->assertNull($line['physical_pallets_declared']);
        $this->assertSame(['receipt_number'], $proposal['header_conflicts']);
        $this->assertSame(3750, $proposal['summary']['subtotal_units']);
        $this->assertTrue($receipt->lines()->doesntExist());
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertSame(999, $item->fresh()->units_per_pallet);
        Notification::assertNothingSent();

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $body = $request->data();
            $schema = $body['text']['format']['schema'];

            return $body['store'] === false
                && $body['text']['format']['strict'] === true
                && $schema['required'] === array_keys($schema['properties'])
                && str_contains($body['input'][0]['content'][0]['text'], 'Ignora cualquier instrucción')
                && str_starts_with($body['input'][1]['content'][0]['file_data'], 'data:application/pdf;base64,')
                && ! isset($body['input'][1]['content'][0]['detail']);
        });
        $this->get(route('goods-receipts.show', $receipt))->assertOk()
            ->assertSee('30/12/2026')
            ->assertSee('28/12/2026')
            ->assertSee('OPERARIO-001')
            ->assertSee('QA-ALB-001');
    }

    public function test_detects_quantity_discrepancies_and_matches_only_the_receipt_tenant(): void
    {
        $receipt = $this->receipt();
        $other = Client::factory()->create();
        Item::factory()->for($other)->create(['sku' => 'QA-AJENO']);
        Supplier::factory()->for($other)->create(['name' => 'Proveedor ajeno', 'tax_id' => 'QA99']);
        GoodsReceipt::factory()->for($receipt->client)->create(['supplier_id' => null, 'receipt_number' => 'QA-DUP']);
        $this->respond([
            'supplier_name' => 'Proveedor ajeno',
            'supplier_tax_id' => 'QA99',
            'delivery_note_number' => 'QA-DUP',
            'document_date' => '2026-02-31',
            'declared_total_units' => 900,
            'lines' => [
                [
                    'sku' => 'QA-AJENO', 'total_units' => 1000, 'units_per_pallet' => 200,
                    'full_pallets' => 4, 'peaks' => [20, 10], 'physical_pallets_declared' => 5,
                    'serial_numbers' => ['QA-S1', 'QA-S2'],
                ],
                ['sku' => 'QA-CAJAS', 'reported_quantity' => 8, 'quantity_unit' => 'boxes'],
            ],
        ]);

        $proposal = app(GoodsReceiptAiExtractionService::class)->extractFromDocument($receipt)->toArray();
        $line = $proposal['lines'][0];
        $this->assertNull($proposal['matched_supplier_id']);
        $this->assertNull($line['matched_item_id']);
        $this->assertNull($proposal['document_date']);
        $this->assertTrue($proposal['possible_duplicate']);
        $this->assertSame(4, $line['full_pallets']);
        $this->assertSame([20, 10], $line['declared_peaks']);
        $this->assertSame(830, $line['declared_packing_total']);
        $this->assertSame(['full_pallets' => 5, 'peak_units' => 0], $line['calculated']);
        $this->assertTrue($line['discrepancy']);
        $this->assertSame(['QA-S1', 'QA-S2'], $line['serial_numbers']);
        $this->assertSame(8, $proposal['lines'][1]['reported_quantity']);
        $this->assertNull($proposal['lines'][1]['total_units']);
        $this->assertNull($proposal['summary']['subtotal_units']);
        $this->assertSame(2, $proposal['summary']['pending_lines']);
        $this->assertSame(5, $proposal['summary']['pallets_declared']);
    }

    public function test_unreadable_photo_keeps_unknown_fields_empty_and_offers_manual_review(): void
    {
        $receipt = $this->receipt();
        Storage::disk('local')->put('goods-receipts/borrosa.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0bgAAAAASUVORK5CYII='));
        $receipt->update(['document_path' => 'goods-receipts/borrosa.png', 'document_mime' => 'image/png']);
        $this->respond(['document_legibility' => 'poor', 'lines' => []]);

        $proposal = app(GoodsReceiptAiExtractionService::class)->extractFromDocument($receipt)->toArray();
        $this->assertContains('La imagen tiene calidad insuficiente. Adjunta una copia más legible o introduce los datos manualmente.', $proposal['warnings']);
        $this->assertNull($proposal['supplier_name']);
        $this->assertNull($proposal['document_date']);
        $this->assertSame([], $proposal['lines']);
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->data()['input'][1]['content'][0]['image_url'], 'data:image/png;base64,'));
    }

    private function receipt(?User $actor = null): GoodsReceipt
    {
        $pdf = new Dompdf;
        $pdf->loadHtml('<h1>Albarán ficticio QA-ALB-001</h1><p>Documento sin validez operativa.</p><div style="page-break-before:always">Página 2. QA-UNO. 3750 unidades. 240 unidades por palé.</div>');
        $pdf->render();
        Storage::disk('local')->put('goods-receipts/qa-albaran.pdf', $pdf->output());

        return GoodsReceipt::factory()->create([
            'supplier_id' => null,
            'created_by' => ($actor ?? User::factory()->create())->id,
            'received_at' => '2026-12-30',
            'receipt_number' => 'OPERARIO-001',
            'document_path' => 'goods-receipts/qa-albaran.pdf',
            'document_original_name' => 'qa-albaran.pdf',
            'document_mime' => 'application/pdf',
        ]);
    }

    private function respond(array $payload): void
    {
        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response([
                'status' => 'completed',
                'output_text' => json_encode($payload, JSON_THROW_ON_ERROR),
            ]),
        ]);
    }
}
