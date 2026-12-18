<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\ReceiptQuarantineCase;
use App\Models\ReturnCase;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\Returns\ClientReturns;
use App\Services\Returns\ReturnWorkflow;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\ReturnFixture as Fixture;
use Tests\TestCase;

class ReturnWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_announced_return_reconciles_expected_actual_and_posts_only_after_decision(): void
    {
        $f = Fixture::make();
        $this->actingAs($f['admin'])->get(route('returns.create'))->assertOk()->assertSee('Abrir expediente');
        $payload = Fixture::creation($f) + ['requires_client_decision' => true];
        $this->post(route('returns.store'), $payload)->assertRedirect();
        $case = ReturnCase::query()->sole();
        $this->post(route('returns.store'), $payload)->assertRedirect(route('returns.show', $case));
        $this->assertSame(1, ReturnCase::count());
        $this->get(route('returns.index'))->assertOk()->assertSee('PARTE-FICTICIO-07');
        $this->action($case, 'authorize', $f['admin']);
        $this->action($case, 'add_line', $f['operator'], ['movement_id' => $f['original']->id, 'expected' => 4]);
        $line = $case->lines()->sole();
        $fields = ['line_id' => $line->id];
        $this->action($case, 'arrive', $f['operator']);
        $this->action($case, 'receive', $f['operator'], $fields + ['received' => 3]);
        $this->actingAs($f['operator'])->get(route('returns.quality'))->assertOk()->assertSee('DEV-'.$case->id);
        $approval = $fields + ['outcome' => 'accept', 'location_id' => $f['destination']->id];
        $this->actingAs($f['admin'])->post(route('returns.act', [$case, 'decide']), Fixture::key() + $approval + ['reason' => 'Captura previa'])->assertConflict();
        $this->action($case, 'inspect', $f['operator'], $fields + ['classification' => 'conforming', 'lot' => 'LOTE-DEV']);
        $this->assertSame(4, (int) StockPallet::sum('quantity_units'));
        $this->assertSame(0, GoodsReceipt::count());
        $this->actingAs($f['operator'])->post(route('returns.act', [$case, 'decide']), Fixture::key() + $approval + ['reason' => 'Sin firma'])->assertForbidden();
        $this->actingAs($f['admin'])->post(route('returns.act', [$case, 'decide']), Fixture::key() + $approval + ['reason' => 'Falta conformidad'])->assertSessionHasErrors('return');
        $this->action($case, 'client_decision', $f['admin'], ['outcome' => 'approved', 'reason' => 'Conformidad del titular, correo ficticio']);
        $key = Fixture::key();
        $this->action($case, 'decide', $f['admin'], $key + $approval);
        $this->action($case, 'decide', $f['admin'], $key + $approval);
        $this->assertSame(1, GoodsReceipt::count());
        $this->assertSame(7, (int) StockPallet::sum('quantity_units'));
        $this->assertSame(3, InventoryMovement::query()->where('movement_type', InventoryMovement::RECEIPT)->sole()->units_delta);
        $this->assertSame('accepted', $line->fresh()->state);
        $this->action($case, 'communicate', $f['admin'], ['visibility' => 'internal', 'reason' => 'Nota reservada']);
        $this->action($case, 'close', $f['admin']);
        $this->get(route('returns.show', $case))->assertOk()->assertSee('Resuelta')->assertSee('-1');
        $this->get(route('goods-receipts.show', $line->fresh()->goods_receipt_id))->assertOk();
        $this->get(route('goods-receipts.edit', $line->fresh()->goods_receipt_id))->assertConflict();

        $portal = app(ClientReturns::class);
        $this->assertSame(1, $portal->list($f['customer'])->total());
        $public = $portal->detail($f['customer'], $case->public_id);
        $this->assertSame('closed', $public['state']);
        $this->assertSame(3, $public['lines'][0]['received_units']);
        $this->assertSame(1, count($public['communications']));
        $this->assertStringNotContainsString('reservada', json_encode($public));
        $other = User::factory()->withRole(Role::query()->where('slug', Role::CLIENTE)->sole())
            ->create(['client_id' => Client::factory()->create()->id, 'active' => true]);
        $this->expectException(ModelNotFoundException::class);
        $portal->detail($other, $case->public_id);
    }

    public function test_unannounced_unknown_owner_is_received_without_stock_and_rejected_with_private_evidence(): void
    {
        Storage::fake('local');
        $f = Fixture::make();
        $warehouse = Warehouse::factory()->create(['client_id' => null, 'active' => true]);
        $this->actingAs($f['admin'])->post(route('returns.store'), Fixture::key() + [
            'kind' => 'unannounced', 'warehouse_id' => $warehouse->id, 'reason' => 'Bulto sin identificación',
        ])->assertRedirect();
        $case = ReturnCase::query()->sole();
        $this->assertNotNull($case->arrived_at);
        $this->action($case, 'add_line', $f['admin'], ['description' => 'Caja sin etiqueta', 'expected' => 0]);
        $line = $case->lines()->sole();
        $fields = ['line_id' => $line->id];
        $this->action($case, 'receive', $f['admin'], $fields + ['received' => 2]);
        $this->action($case, 'inspect', $f['admin'], $fields + [
            'classification' => 'unidentified',
            'evidence' => UploadedFile::fake()->createWithContent('parte.pdf', "%PDF-1.4\n% Evidencia de laboratorio"),
        ]);
        $download = route('returns.evidence', [$case, $line]);
        $line->refresh();
        Storage::disk('local')->assertExists($line->evidence_path);
        $this->get($download)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($f['customer'])->get($download)->assertForbidden();
        $this->actingAs($f['operator'])->get($download)->assertNotFound();
        $this->action($case, 'decide', $f['admin'], $fields + ['outcome' => 'reject']);
        $this->action($case, 'close', $f['admin']);
        $this->assertSame('closed', $case->fresh()->state);
        $this->assertSame(4, (int) StockPallet::sum('quantity_units'));
        $this->assertSame(0, GoodsReceipt::count());
    }

    public function test_damaged_return_uses_native_quarantine_and_reprocessing_release_preserves_serial_and_units(): void
    {
        Storage::fake('local');
        $f = Fixture::make(serial: true);
        $workflow = app(ReturnWorkflow::class);
        $case = $workflow->create($f['admin'], Fixture::creation($f));
        $this->action($case, 'authorize', $f['admin']);
        $this->action($case, 'arrive', $f['operator']);
        $this->action($case, 'add_line', $f['operator'], ['movement_id' => $f['original']->id, 'expected' => 1]);
        $line = $case->lines()->sole();
        $fields = ['line_id' => $line->id];
        $observed = $fields + ['lot' => 'LOTE-DEV', 'serials' => 'SER-1', 'expiry_date' => today()->addYear()->toDateString()];
        $this->action($case, 'receive', $f['operator'], $fields + ['received' => 1]);
        $this->action($case, 'inspect', $f['operator'], $observed + [
            'classification' => 'reprocess', 'evidence' => UploadedFile::fake()->createWithContent('inspeccion.pdf', "%PDF-1.4\n% inspección"),
        ]);
        $this->action($case, 'decide', $f['admin'], $fields + ['outcome' => 'hold', 'location_id' => $f['location']->id]);
        $hold = ReceiptQuarantineCase::query()->sole();
        $this->assertSame(ReceiptQuarantineCase::HELD, $hold->status);
        $batch = StockPallet::query()->findOrFail($hold->stock_pallet_id);
        $this->assertSame(StockPallet::STATUS_BLOCKED, $batch->status);
        $this->assertSame(['SER-1'], $batch->serialNumbers());
        $this->actingAs($f['admin'])->patch(route('goods-receipts.quarantine.release', [$hold->goods_receipt_id, $hold->id]), Fixture::key() + ['reason' => 'Vía ajena'])->assertConflict();
        $this->action($case, 'inspect', $f['operator'], $observed + ['classification' => 'conforming']);
        $this->action($case, 'decide', $f['admin'], $fields + ['outcome' => 'accept', 'location_id' => $f['destination']->id]);
        $this->assertSame('accepted', $line->fresh()->state);
        $this->assertSame(ReceiptQuarantineCase::RELEASED, $hold->fresh()->status);
        $this->assertSame(StockPallet::STATUS_AVAILABLE, $batch->fresh()->status);
        $this->assertSame($f['destination']->id, $batch->fresh()->location_id);
        $this->assertSame(1, (int) StockPallet::sum('quantity_units'));
        $this->assertSame(['SER-1'], $batch->fresh()->serialNumbers());
        $this->assertSame(1, InventoryMovement::query()->where('movement_type', InventoryMovement::RECEIPT)->count());
        $this->assertSame(0, (int) InventoryMovement::query()->whereIn('movement_type', [InventoryMovement::UNBLOCK, InventoryMovement::TRANSFER])->sum('units_delta'));
    }

    public function test_rejecting_held_stock_records_one_removal_and_retains_the_inspection(): void
    {
        Storage::fake('local');
        $f = Fixture::make();
        [$case, $line] = Fixture::inspected($f, 2);
        $fields = ['line_id' => $line->id];
        $this->action($case, 'inspect', $f['operator'], $fields + [
            'lot' => 'LOTE-DEV', 'classification' => 'discard',
            'evidence' => UploadedFile::fake()->createWithContent('merma.pdf', "%PDF-1.4\n% inspección"),
        ]);
        $this->action($case, 'decide', $f['admin'], $fields + ['outcome' => 'hold', 'location_id' => $f['location']->id]);
        $this->assertSame(6, (int) StockPallet::sum('quantity_units'));
        $key = Fixture::key();
        $this->action($case, 'decide', $f['admin'], $key + $fields + ['outcome' => 'reject']);
        $this->action($case, 'decide', $f['admin'], $key + $fields + ['outcome' => 'reject']);
        $this->assertSame(4, (int) StockPallet::sum('quantity_units'));
        $this->assertSame('rejected', $line->fresh()->state);
        $this->assertSame(ReceiptQuarantineCase::REJECTED, ReceiptQuarantineCase::query()->sole()->status);
        $this->assertSame(-2, InventoryMovement::where('source', 'return_quarantine_rejection')->sole()->units_delta);
        $this->get(route('goods-receipts.show', $line->fresh()->goods_receipt_id))->assertOk()->assertSee('Rechazada y retirada');
    }

    public function test_a_second_return_cannot_exceed_the_shipped_quantity(): void
    {
        $f = Fixture::make();
        [$first, $part] = Fixture::inspected($f, 6);
        [$second, $over] = Fixture::inspected($f, 3, expected: 2);
        $fields = ['outcome' => 'accept', 'location_id' => $f['destination']->id, 'reason' => 'Conciliación'];
        $this->action($first, 'decide', $f['admin'], $fields + ['line_id' => $part->id]);
        $this->actingAs($f['admin'])->post(route('returns.act', [$second, 'decide']), Fixture::key() + $fields + ['line_id' => $over->id])
            ->assertSessionHasErrors('return');
        $this->assertSame(1, GoodsReceipt::count());
        $this->assertSame('inspected', $over->fresh()->state);
        $this->assertSame(10, (int) StockPallet::sum('quantity_units'));
        $superadmin = User::factory()->withRole(Role::query()->where('slug', Role::SUPERADMIN)->sole())->create();
        try {
            app(GoodsDispatchWorkflowService::class)->confirmLoading($f['dispatch'], [], $superadmin);
            $this->fail('La rectificación posterior permitiría devolver dos veces el mismo stock.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('devoluciones contabilizadas', $exception->validator->errors()->first());
        }
        $this->assertSame(10, (int) StockPallet::sum('quantity_units'));
    }

    private function action(ReturnCase $case, string $action, User $actor, array $data = []): void
    {
        $this->actingAs($actor)->post(route('returns.act', [$case, $action]), $data + Fixture::key() + ['reason' => 'Acción de laboratorio'])
            ->assertRedirect(route('returns.show', $case))->assertSessionHas('status');
    }
}
