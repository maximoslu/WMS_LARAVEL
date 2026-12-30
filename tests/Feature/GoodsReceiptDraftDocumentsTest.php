<?php

namespace Tests\Feature;

use App\Jobs\ProcessGoodsReceiptDocumentNotificationsJob;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptDocumentCapture;
use App\Models\Role;
use App\Models\User;
use App\Services\GoodsReceipts\GoodsReceiptDraftDocuments;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class GoodsReceiptDraftDocumentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->withoutVite();
        Storage::fake('local');
        Storage::fake('public');
        Bus::fake([ProcessGoodsReceiptDocumentNotificationsJob::class]);
        Http::preventStrayRequests();
    }

    public function test_capture_only_accepts_the_account_that_issued_it_and_retries_the_same_bytes(): void
    {
        [$receipt, $actor] = $this->draft();
        $capture = $this->start($receipt, $actor);
        $token = parse_url($capture['url'], PHP_URL_FRAGMENT);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $token);
        $this->assertSame(hash('sha256', $token), GoodsReceiptDocumentCapture::query()->sole()->token_hash);
        $this->assertStringNotContainsString('?', $capture['url']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $capture['qr']);

        $sameClient = $this->operator($receipt->client_id);
        $this->actingAs($sameClient)->postJson(route('goods-receipts.capture.inspect'), [], ['X-Receipt-Capture' => $token])->assertNotFound();
        $this->actingAs($sameClient)->getJson($capture['status_url'])->assertNotFound();
        $otherClient = $this->operator(Client::factory()->create()->id);
        $this->actingAs($otherClient)->postJson(route('goods-receipts.capture.start', $receipt), [
            'revision' => GoodsReceiptDraftDocuments::revision($receipt),
        ])->assertNotFound();

        $this->actingAs($actor)->postJson(route('goods-receipts.capture.inspect'), [], ['X-Receipt-Capture' => $token])
            ->assertOk()->assertJsonPath('status', 'pending')->assertJsonMissingPath('document');
        $this->mobileUpload($token, $this->pdf('primera'))->assertOk()->assertExactJson(['status' => 'received']);
        $path = $receipt->fresh()->document_path;
        $this->assertNotNull($path);
        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
        $this->mobileUpload($token, $this->pdf('primera'))->assertOk();
        $this->mobileUpload($token, $this->pdf('distinta'))->assertConflict();
        $this->assertSame([$path], Storage::disk('local')->allFiles('goods-receipts'));
        $this->getJson($capture['status_url'])->assertOk()->assertJsonPath('status', 'received')->assertJsonPath('document.name', 'simulado.pdf');
        $this->assertSame($path, $receipt->fresh()->document_path);
        $this->assertDraftHasNoOperationalEffects($receipt);
    }

    public function test_capture_expires_can_be_revoked_and_is_bound_to_the_exact_document_revision(): void
    {
        [$receipt, $actor] = $this->draft();
        $initial = $this->start($receipt, $actor);
        $initialToken = parse_url($initial['url'], PHP_URL_FRAGMENT);
        $this->travel(11)->minutes();
        $this->getJson($initial['status_url'])->assertOk()->assertJsonPath('status', 'expired');
        $this->mobileUpload($initialToken, $this->pdf())->assertGone();

        $second = $this->start($receipt, $actor);
        $secondToken = parse_url($second['url'], PHP_URL_FRAGMENT);
        $this->mobileUpload($initialToken, $this->pdf())->assertNotFound();
        $this->deleteJson($second['revoke_url'])->assertOk()->assertJsonPath('status', 'revoked');
        $this->mobileUpload($secondToken, $this->pdf())->assertGone();

        $third = $this->start($receipt, $actor);
        $thirdToken = parse_url($third['url'], PHP_URL_FRAGMENT);
        $this->post(route('goods-receipts.documents.attach', $receipt), [
            'revision' => GoodsReceiptDraftDocuments::revision($receipt),
            'documents' => [$this->pdf('escritorio')],
        ], ['Accept' => 'application/json'])->assertOk();
        $this->getJson($third['status_url'])->assertOk()->assertJsonPath('status', 'revoked');
        $this->mobileUpload($thirdToken, $this->pdf('movil'))->assertGone();
        $this->assertStringContainsString('escritorio', Storage::disk('local')->get($receipt->fresh()->document_path));
        $this->assertDraftHasNoOperationalEffects($receipt);
    }

    public function test_draft_persists_multiple_photos_as_one_private_document_and_clears_stale_ocr_on_removal(): void
    {
        [$receipt, $actor] = $this->draft();
        $revision = GoodsReceiptDraftDocuments::revision($receipt);
        $preview = route('goods-receipts.documents.preview', $receipt);
        $attach = route('goods-receipts.documents.attach', $receipt);
        $this->actingAs($actor)->post($attach, [
            'revision' => $revision,
            'documents' => [UploadedFile::fake()->image('pagina-1.png', 250, 350), UploadedFile::fake()->image('pagina-2.jpg', 360, 240)],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('document.url', $preview);
        $receipt->refresh();
        $this->assertSame('application/pdf', $receipt->document_mime);
        $this->assertSame('Albaran-fotografias.pdf', $receipt->document_original_name);
        $firstPath = $receipt->document_path;
        $contents = Storage::disk('local')->get($firstPath);
        $this->assertStringStartsWith('%PDF-', $contents);
        $this->assertSame(2, preg_match_all('/\/Type\s*\/Page(?=[\s\/])/', $contents));
        $this->get($preview)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->operator(Client::factory()->create()->id))->get($preview)->assertNotFound();

        $receipt->update(['ai_status' => GoodsReceipt::AI_STATUS_COMPLETED, 'ai_extracted_data' => ['old' => true], 'document_processed_at' => now()]);
        $this->actingAs($actor)->post($attach, ['revision' => $revision, 'documents' => [$this->pdf()]], ['Accept' => 'application/json'])
            ->assertConflict();
        $this->assertSame($firstPath, $receipt->fresh()->document_path);

        $this->deleteJson(route('goods-receipts.documents.remove', $receipt), ['revision' => GoodsReceiptDraftDocuments::revision($receipt)])
            ->assertOk()->assertJsonPath('document', null);
        $this->get($preview)->assertNotFound();
        $this->assertNull($receipt->fresh()->document_path);
        $this->assertNull($receipt->fresh()->ai_extracted_data);
        $this->assertNull($receipt->fresh()->document_processed_at);
        Storage::disk('local')->assertMissing($firstPath);
        $this->assertDraftHasNoOperationalEffects($receipt);
    }

    public function test_role_authentication_file_validation_and_closed_receipts(): void
    {
        [$receipt, $actor] = $this->draft();
        $this->get(route('goods-receipts.capture.landing'))->assertOk()->assertSee('Iniciar sesión')->assertDontSee('Enviar al borrador');
        $this->postJson(route('goods-receipts.capture.inspect'))->assertUnauthorized();
        $this->actingAs($actor)->get(route('goods-receipts.capture.landing'))->assertOk()->assertSee('Enviar al borrador');
        $data = ['revision' => GoodsReceiptDraftDocuments::revision($receipt)];
        $attach = route('goods-receipts.documents.attach', $receipt);
        Storage::disk('local')->put('documento-de-prueba.txt', '<html>Documento inválido</html>');
        $invalid = new UploadedFile(Storage::disk('local')->path('documento-de-prueba.txt'), 'albaran.pdf', test: true);
        $this->post($attach, $data + ['documents' => [$invalid]],
            ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('documents.0');
        $this->post($attach, $data + ['documents' => [UploadedFile::fake()->create('grande.pdf', 51201, 'application/pdf')]],
            ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('documents.0');
        $this->post($attach, $data + ['documents' => [$this->pdf(), $this->pdf()]], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('documents');
        $photo = UploadedFile::fake()->image('foto.png', 240, 240);
        $this->post($attach, $data + ['documents' => [$photo, $photo]], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('documents');

        $capture = $this->start($receipt, $actor);
        $receipt->update(['status' => GoodsReceipt::STATUS_CONFIRMED]);
        $this->mobileUpload(parse_url($capture['url'], PHP_URL_FRAGMENT), $this->pdf())->assertConflict();
        $this->post($attach, $data + ['documents' => [$this->pdf()]], ['Accept' => 'application/json'])->assertConflict();
        $this->assertSame([], Storage::disk('local')->allFiles('goods-receipts'));
    }

    private function operator(int $clientId): User
    {
        return User::factory()->create([
            'role_id' => Role::query()->where('slug', Role::ALMACEN)->value('id'),
            'client_id' => $clientId,
            'active' => true,
        ]);
    }

    private function draft(): array
    {
        $client = Client::factory()->create();
        $actor = $this->operator($client->id);
        $receipt = GoodsReceipt::factory()->for($client)->create([
            'created_by' => $actor->id, 'status' => GoodsReceipt::STATUS_DRAFT, 'notify_on_confirmation' => true,
        ]);

        return [$receipt, $actor];
    }

    private function start(GoodsReceipt $receipt, User $actor): array
    {
        return $this->actingAs($actor)->postJson(route('goods-receipts.capture.start', $receipt), [
            'revision' => GoodsReceiptDraftDocuments::revision($receipt),
        ])->assertCreated()->json();
    }

    private function mobileUpload(string $token, UploadedFile $file): TestResponse
    {
        return $this->post(route('goods-receipts.capture.receive'), ['documents' => [$file]], [
            'Accept' => 'application/json', 'X-Receipt-Capture' => $token,
        ]);
    }

    private function pdf(string $marker = 'sintético'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('simulado.pdf', "%PDF-1.4\n% $marker\n%%EOF");
    }

    private function assertDraftHasNoOperationalEffects(GoodsReceipt $receipt): void
    {
        $this->assertSame(GoodsReceipt::STATUS_DRAFT, $receipt->fresh()->status);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertDatabaseCount('goods_receipt_lines', 0);
        Bus::assertNotDispatched(ProcessGoodsReceiptDocumentNotificationsJob::class);
    }
}
