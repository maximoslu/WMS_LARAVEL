<?php

namespace Tests\Feature;

use App\Models\OperationalTaskScope;
use App\Models\ReceiptQuarantineCase;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\ExecutiveReceiptStatusFixture;
use Tests\TestCase;

final class ExecutiveReceiptStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_current_receipts_and_pending_notices_have_separate_coherent_totals_and_details(): void
    {
        $this->withoutVite();
        ['atlas' => $atlas, 'litoral' => $litoral, 'office' => $office, 'partial' => $partial, 'undated' => $undated,
            'served' => $served, 'foreignNotice' => $foreignNotice, 'pending' => $pending] = ExecutiveReceiptStatusFixture::make();
        $filters = ['client_id' => $atlas->id, 'from' => '2026-11', 'to' => '2026-11'];
        $this->actingAs($office)->get(route('executive.index', $filters))->assertOk()
            ->assertViewHas('receipts', fn (array $data): bool => $data['counts'] === ['draft' => 3, 'pending_review' => 2, 'confirmed' => 2, 'cancelled' => 1]
                && $data['total'] === 8 && $data['notices'] === 2 && $data['unattributed'] === 4);
        $this->get(route('executive.index', $filters + ['detail' => 'receipts', 'receipt_source' => 'notice']))
            ->assertOk()->assertViewHas('detailRows', fn ($page): bool => $page->total() === 2
                && $page->getCollection()->pluck('reference')->all() === [$partial->referenceCode(), $undated->referenceCode()])
            ->assertSee(route('inbound-notices.show', $partial), false)
            ->assertDontSee($served->referenceCode())->assertDontSee($foreignNotice->referenceCode());
        $this->get(route('executive.index', $filters + ['detail' => 'receipts', 'receipt_state' => 'pending_review']))
            ->assertOk()->assertViewHas('detailRows', fn ($page): bool => $page->total() === 2)
            ->assertSee(route('goods-receipts.show', $pending), false)->assertDontSee('H1-RECEPCION-LITORAL');
        $this->get(route('executive.index', ['client_id' => $litoral->id]))->assertNotFound();

        $csv = $this->csv($filters);
        $this->assertContains(['Total recepciones del ámbito', '3', '2', '2', '1', '8'], $csv);
        $this->assertContains(['Recepciones sin nave única acreditada en el ámbito de clientes', '4'], $csv);
        $this->assertContains(['Total avisos pendientes del ámbito', '2'], $csv);
        $this->assertDatabaseCount('inbound_notices', 4);
        $this->assertDatabaseCount('goods_receipts', 9);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_warehouse_totals_only_use_complete_compatible_receipt_line_evidence(): void
    {
        $this->withoutVite();
        ['atlas' => $atlas, 'north' => $north, 'south' => $south, 'empty' => $empty, 'office' => $office,
            'director' => $director, 'pending' => $pending, 'southReceipt' => $southReceipt] = ExecutiveReceiptStatusFixture::make();
        $scope = ['client_id' => $atlas->id, 'from' => '2026-11', 'to' => '2026-11'];
        $northFilters = $scope + ['warehouse_id' => $north->id];
        $this->actingAs($office)->get(route('executive.index', $northFilters))->assertOk()
            ->assertViewHas('receipts', fn (array $row): bool => $row['counts'] === ['draft' => 0, 'pending_review' => 1, 'confirmed' => 1, 'cancelled' => 1]
                && $row['total'] === 3 && $row['unattributed'] === 4 && $row['notices'] === 2);
        $this->get(route('executive.index', $northFilters + ['detail' => 'receipts', 'receipt_state' => 'pending_review']))
            ->assertOk()->assertViewHas('detailRows', fn ($page): bool => $page->total() === 1)
            ->assertSee($pending->receipt_number)->assertDontSee($southReceipt->receipt_number);
        $this->get(route('executive.index', $scope + ['detail' => 'receipts', 'receipt_attribution' => 'unattributed']))
            ->assertOk()->assertViewHas('detailRows', fn ($page): bool => $page->total() === 4)
            ->assertSee('H1-BORRADOR')->assertSee('H1-MULTINAVE')->assertSee('H1-NAVE-AJENA')->assertSee('H1-SIN-LINEAS');
        $this->get(route('executive.index', $scope + ['warehouse_id' => $south->id]))
            ->assertOk()->assertViewHas('receipts', fn (array $row): bool => $row['total'] === 1 && $row['notices'] === 0);
        $this->assertContains(['Total recepciones del ámbito', '0', '1', '1', '1', '3'], $this->csv($northFilters));
        $this->assertContains(['Recepciones atribuidas a la nave', 'No disponible'], $this->csv($scope + ['warehouse_id' => $empty->id]));
        $this->actingAs($director)->get(route('executive.index', ['warehouse_id' => $north->id]))->assertOk()
            ->assertViewHas('receipts', fn (array $row): bool => $row['total'] === 4 && $row['notices'] === 3);
    }

    public function test_operating_links_respect_notice_and_quarantine_scope(): void
    {
        $this->withoutVite();
        ['atlas' => $atlas, 'north' => $north, 'south' => $south, 'office' => $office, 'director' => $director,
            'partial' => $partial, 'pending' => $pending] = ExecutiveReceiptStatusFixture::make();
        $scope = ['client_id' => $atlas->id, 'detail' => 'receipts'];
        $receiptLink = route('goods-receipts.show', $pending);
        $noticeLink = route('inbound-notices.show', $partial);
        $this->actingAs($office)->get(route('executive.index', $scope))->assertOk()->assertSee($receiptLink, false);

        ReceiptQuarantineCase::query()->forceCreate([
            'goods_receipt_id' => $pending->id, 'goods_receipt_line_id' => $pending->lines()->firstOrFail()->id,
            'warehouse_id' => $south->id, 'quantity_units' => 1, 'status' => ReceiptQuarantineCase::PENDING,
            'reason' => 'Ficticia', 'evidence_path' => 'ensayo.jpg', 'evidence_mime' => 'image/jpeg',
            'evidence_hash' => hash('sha256', 'ficticio'), 'operation_key' => (string) Str::uuid(),
        ]);
        $this->get(route('executive.index', $scope))->assertOk()->assertSee($pending->receipt_number)->assertDontSee($receiptLink, false);
        $this->get($receiptLink)->assertNotFound();
        $this->actingAs($director)->get(route('executive.index', $scope))->assertOk()->assertSee($receiptLink, false);

        OperationalTaskScope::query()->where('user_id', $office->id)->where('warehouse_id', $north->id)->update(['enabled' => false]);
        $this->actingAs($office)->get(route('executive.index', $scope + ['receipt_source' => 'notice']))
            ->assertOk()->assertSee($partial->referenceCode())->assertDontSee($noticeLink, false);
        $this->get($noticeLink)->assertNotFound();
        $operator = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->sole())->create();
        $this->actingAs($operator)->get(route('executive.index', $scope))->assertForbidden();
    }

    private function csv(array $filters): array
    {
        $csv = $this->get(route('executive.export', $filters))->assertOk()->streamedContent();

        return array_map(fn ($line) => str_getcsv($line, ';', '"', ''), explode("\n", trim($csv)));
    }
}
