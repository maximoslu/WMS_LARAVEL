<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\InventoryMovement;
use App\Models\OperationalTask;
use App\Models\ReceiptQuarantineCase;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\DailyOperations\LogisticsBilling;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Returns\ReturnWorkflow;
use App\Services\Stock\StockAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ReturnFixture;
use Tests\TestCase;

final class ReturnServiceSettlementTest extends TestCase
{
    use RefreshDatabase;

    public function test_retained_return_settles_only_explicit_reviewed_services_without_changing_custody(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 18));
        Storage::fake('local');
        $fixture = ReturnFixture::make();
        ['admin' => $admin, 'client' => $client, 'operator' => $operator, 'location' => $location, 'warehouse' => $warehouse, 'dispatch' => $dispatch] = $fixture;
        [$case, $line] = ReturnFixture::inspected($fixture, 2);
        $workflow = app(ReturnWorkflow::class);
        $workflow->execute($operator, $case, 'inspect', ReturnFixture::key() + [
            'line_id' => $line->id, 'classification' => 'reprocess', 'lot' => 'LOTE-DEV', 'reason' => 'Embalaje deteriorado en ensayo',
        ], UploadedFile::fake()->createWithContent('inspeccion.pdf', "%PDF-1.4\n%%EOF"));
        $workflow->execute($admin, $case, 'decide', ReturnFixture::key() + [
            'line_id' => $line->id, 'outcome' => 'hold', 'location_id' => $location->id, 'reason' => 'Custodia de laboratorio',
        ]);
        $receiptId = $line->fresh()->goods_receipt_id;
        $hold = ReceiptQuarantineCase::query()->where('goods_receipt_id', $receiptId)->sole();
        $available = fn () => app(StockAvailability::class)->forBatches(StockPallet::query()->where('client_id', $client->id)->get())->sum('available');
        $ledger = InventoryMovement::query()->where('client_id', $client->id)->count();
        $this->assertSame(4, $available());

        foreach ([
            ['code' => 'LAB-MANIPULACION', 'name' => 'Manipulación acordada en laboratorio', 'source' => 'extra', 'unit' => 'hour'],
            ['code' => 'LAB-CUSTODIA', 'name' => 'Custodia acordada en laboratorio', 'source' => 'extra', 'unit' => 'unit'],
        ] as $service) {
            DB::table('billing_services')->insert($service);
        }
        $billing = app(LogisticsBilling::class);
        $rate = ['valid_from' => '2026-11-18', 'minimum' => '0', 'round_step' => '1', 'surcharge' => '0'];
        $this->actingAs($admin);
        $filter = ['client_id' => $client->id, 'month' => '2026-11'];
        $this->post(route('logistics-billing.rates'), $filter + [
            'service_id' => DB::table('billing_services')->where('code', 'DISPATCH')->value('id'), 'unit' => 'movement', 'price' => '3',
        ] + $rate)->assertRedirect()->assertSessionHasNoErrors();

        $reference = 'Retorno ficticio '.$case->public_id.' · línea '.$line->id;
        $work = $filter + [
            'service_id' => DB::table('billing_services')->where('code', 'LAB-MANIPULACION')->value('id'),
            'warehouse_id' => $warehouse->id, 'operation_key' => (string) Str::uuid(),
            'reference' => $reference, 'instruction' => 'Acreditar el tiempo de manipulación del retorno retenido.',
        ];
        $this->post(route('logistics-billing.work.create'), $work)->assertRedirect()->assertSessionHasNoErrors();
        $task = OperationalTask::query()->where('kind', 'servicio-logistico')->sole();
        $approval = route('logistics-billing.work.approve', $task->source_id);
        $review = $filter + ['quantity' => '1,25', 'evidence' => $reference.' · parte de una hora y cuarto'];
        $this->postJson($approval, $review)->assertConflict();
        $this->completeServiceWork($operator, $task);
        $this->actingAs($operator)->postJson($approval, $review)->assertForbidden();
        $this->actingAs($admin)->post($approval, $review)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($approval, $review)->assertRedirect()->assertSessionHasNoErrors();

        $custody = $filter + [
            'service_id' => DB::table('billing_services')->where('code', 'LAB-CUSTODIA')->value('id'),
            'operation_key' => (string) Str::uuid(), 'performed_on' => '2026-11-18', 'quantity' => '2',
            'reference' => $reference, 'evidence' => $reference.' · custodia de dos unidades acreditada en la inspección',
        ];
        $this->post(route('logistics-billing.extras'), $custody)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('logistics-billing.extras'), $custody)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson(route('logistics-billing.extras'), ['quantity' => '3'] + $custody)->assertConflict();
        $billing->refresh($client, '2026-11-01', $admin);

        $draft = $billing->preview($client, '2026-11-01');
        $this->assertSame(300, $draft['total']);
        $this->assertSame(2, $draft['issues']);
        $this->assertDatabaseMissing('billing_operations', ['client_id' => $client->id, 'source_key' => 'receipt:'.$receiptId]);
        $this->assertCount(3, $draft['rows']);

        $this->travelTo(now()->setDate(2026, 12, 3));
        $close = $filter + ['review_note' => 'Liquidación de laboratorio con evidencia de custodia y manipulación'];
        $this->postJson(route('logistics-billing.close'), $close + ['review_key' => $draft['review_key']])->assertUnprocessable();
        $this->assertNull(DB::table('billing_periods')->where('client_id', $client->id)->sole()->reviewed_at);
        $this->post(route('logistics-billing.rates'), $filter + [
            'service_id' => $work['service_id'], 'unit' => 'hour', 'price' => '12,50', 'minimum' => '1,5', 'round_step' => '0,5', 'surcharge' => '10',
        ] + $rate)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('logistics-billing.rates'), $filter + [
            'service_id' => $custody['service_id'], 'unit' => 'unit', 'price' => '2,50',
        ] + $rate)->assertRedirect()->assertSessionHasNoErrors();

        $priced = $billing->preview($client, '2026-11-01');
        $this->assertSame(0, $priced['issues']);
        $this->assertSame(2863, $priced['total']);
        $indexed = array_column($priced['rows'], 'cents', 'source');
        $this->assertSame(2063, $indexed['work:'.$task->source_id]);
        $this->assertSame(500, $indexed['extra:'.$custody['operation_key']]);
        $this->assertSame(300, $indexed['dispatch:'.$dispatch->id]);
        $request = $close + ['review_key' => $priced['review_key']];
        $this->post(route('logistics-billing.close'), $request)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('logistics-billing.close'), $request)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, AuditLog::query()->where('event', 'billing.period_closed')->where('client_id', $client->id)->count());
        $this->assertSame(2, AuditLog::query()->where('event', 'billing.extra_added')->where('client_id', $client->id)->count());
        $this->assertSame(2863, $billing->preview($client, '2026-11-01')['total']);
        $this->assertSame(4, $available());
        $this->assertSame(2, (int) $hold->fresh()->quantity_units);
        $this->assertSame(ReceiptQuarantineCase::HELD, $hold->fresh()->status);
        $this->assertSame($ledger, InventoryMovement::query()->where('client_id', $client->id)->count());
        $this->assertDatabaseCount('billing_external_documents', 0);
    }

    private function completeServiceWork(User $operator, OperationalTask $task): void
    {
        $commands = app(TaskCommands::class);
        $session = hash('sha256', 'pda-laboratorio-om002');
        $assignment = $commands->acquire($operator, $task->id, [
            'operation_key' => (string) Str::uuid(), 'version' => $task->version,
        ], $session)['assignment']['id'];
        foreach (['start', 'confirm_step', 'close'] as $action) {
            $commands->execute($operator, $task->id, [
                'operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version,
                'action' => $action, 'assignment_id' => $assignment, 'step_id' => $action === 'confirm_step' ? $task->steps()->sole()->id : null,
            ], $session);
        }
    }
}
