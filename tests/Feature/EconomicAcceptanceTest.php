<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\PdaDevice;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\DailyOperations\BillingAdjustments;
use App\Services\DailyOperations\LogisticsBilling;
use App\Services\GoodsDispatches\DispatchManifestWorkflow;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\Returns\ReturnWorkflow;
use App\Services\Traceability\StockForecastService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\GuidedPickingFixture;
use Tests\Support\LogisticsBillingFixture;
use Tests\TestCase;

final class EconomicAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_operations_reconcile_from_signed_dispatch_to_return_and_external_document(): void
    {
        $this->withoutVite();
        $f = LogisticsBillingFixture::make($this->depart(...));
        ['client' => $client, 'admin' => $admin, 'operator' => $operator, 'warehouse' => $warehouse, 'dispatch' => $dispatch] = $f;
        $this->travelTo(now()->setDate(2026, 12, 3));
        $this->assertSame(800, (int) InventoryMovement::query()->where('movement_type', InventoryMovement::RECEIPT)->sum('units_delta'));
        $this->assertSame(-126, (int) InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->sum('units_delta'));
        $this->assertSame(3, (int) StockReservation::query()->sum('remaining_units'));
        $item = $f['records']['LOTE-NUEVO']['stock']->item;
        $forecast = app(StockForecastService::class)->forecast($item);
        $this->assertSame(9, $forecast['pending_demand_units']);
        $this->assertSame(3, $forecast['reserved_for_pending_units']);

        $billing = app(LogisticsBilling::class);
        $defaults = ['valid_from' => '2026-11-01', 'round_step' => '1', 'minimum' => '0', 'surcharge' => '0'];
        DB::table('billing_services')->insert(['code' => 'REETIQUETADO', 'name' => 'Reetiquetado', 'source' => 'extra', 'unit' => 'hour']);
        foreach (LogisticsBillingFixture::rates() as $code => $rate) {
            $billing->addRate($client, DB::table('billing_services')->where('code', $code)->sole(), $rate + $defaults, $admin);
        }
        $billing->refresh($client, '2026-11-01', $admin);
        $this->assertSame(0, DB::table('billing_operations')->where('source_key', 'like', 'packing:%')->count());
        $pack = DB::table('billing_services')->where('code', 'PACKING')->sole();
        $billing->addRate($client, $pack, ['valid_from' => '2026-11-19', 'unit' => 'parcel', 'price' => '2'] + $defaults, $admin);
        $billing->refresh($client, '2026-11-01', $admin);
        $this->assertSame(0, DB::table('billing_operations')->where('source_key', 'like', 'packing:%')->count());
        $billing->addRate($client, $pack, ['unit' => 'parcel', 'price' => '1,25', 'minimum' => '3', 'surcharge' => '10'] + $defaults, $admin);
        $extra = DB::table('billing_services')->where('code', 'REETIQUETADO')->sole();
        $work = ['operation_key' => (string) Str::uuid(), 'performed_on' => '2026-11-18', 'quantity' => '1,25',
            'reference' => 'PARTE-U11-LAB', 'evidence' => 'Ejecución ficticia revisada por Administración.'];
        $billing->addExtra($client, $extra, $work, $admin);
        $billing->addExtra($client, $extra, $work, $admin);
        $billing->refresh($client, '2026-11-01', $admin);
        $billing->refresh($client, '2026-11-01', $admin);
        $snapshot = $billing->preview($client, '2026-11-01');
        $this->assertSame(0, $snapshot['issues']);
        $this->assertSame([], $snapshot['missing_days']);
        $this->assertSame(413, collect($snapshot['rows'])->firstWhere('service', 'Embalaje')['cents']);
        $this->assertSame(3094, collect($snapshot['rows'])->firstWhere('source', 'extra:'.$work['operation_key'])['cents']);
        $this->assertSame(1, DB::table('billing_operations')->where('source_key', 'like', 'packing:%')->count());
        $this->assertSame(1, DB::table('billing_operations')->where('source_key', 'dispatch:'.$dispatch)->count());
        $this->assertSame(35, count($snapshot['rows']));
        $billing->close($client, '2026-11-01', $snapshot['review_key'], 'Cierre ficticio U15', $admin);

        $filter = ['client_id' => $client->id, 'month' => '2026-11'];
        $url = route('logistics-billing.exchange', $filter);
        $this->actingAs($operator)->get($url)->assertForbidden();
        $tenantAdmin = User::factory()->for(Client::factory())->withRole($admin->role)->create();
        $this->actingAs($tenantAdmin)->get($url)->assertNotFound();
        $export = json_decode($this->actingAs($admin)->get($url)->assertOk()->streamedContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($snapshot['total'], $export['net_cents']);
        $this->assertSame($export['net_cents'], array_sum(array_column($export['lines'], 'net_cents')));
        $this->assertStringNotContainsString('Ejecución ficticia revisada', json_encode($export));
        $response = [
            'format' => $export['response_format'], 'exchange_id' => $export['exchange_id'], 'currency' => 'EUR',
            'issuer' => 'Emisor de laboratorio', 'external_key' => 'U15-01', 'series' => 'LAB', 'number' => '01',
            'issued_on' => '2026-12-02', 'net_cents' => $export['net_cents'], 'tax_cents' => 0,
            'total_cents' => $export['net_cents'], 'paid_cents' => 0,
        ];
        $upload = fn (array $body) => $filter + [
            'response' => UploadedFile::fake()->createWithContent('respuesta.json', json_encode($body, JSON_THROW_ON_ERROR)),
            'pdf' => UploadedFile::fake()->createWithContent('ficticio.pdf', "%PDF-1.4\n%%EOF"),
        ];
        $import = route('logistics-billing.exchange.import');
        $this->post($import, $upload(['exchange_id' => str_repeat('0', 64)] + $response))->assertSessionHasErrors('exchange_id');
        $this->post($import, $upload(['net_cents' => $response['net_cents'] + 1] + $response))->assertSessionHasErrors('net_cents');
        $this->post($import, $upload($response))->assertRedirect()->assertSessionHasNoErrors();
        $this->post($import, $upload($response))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('billing_external_documents', 1);
        $this->assertNull(DB::table('billing_external_documents')->sole()->shared_at);

        $item->update(['catalog' => ['shelf_life' => ['expiry' => 'optional']]]);
        $returns = app(ReturnWorkflow::class);
        $case = $returns->create($admin, ['operation_key' => (string) Str::uuid(), 'kind' => 'announced',
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'dispatch_id' => $dispatch, 'reason' => 'Devolución ficticia']);
        $command = fn (User $actor, string $action, array $data = []) => $returns->execute($actor, $case, $action, $data + ['operation_key' => (string) Str::uuid()]);
        $original = InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->where('lot', 'LOTE-NUEVO')->sole();
        $command($admin, 'authorize');
        $command($operator, 'arrive');
        $command($operator, 'add_line', ['movement_id' => $original->id, 'expected' => 1]);
        $line = $case->lines()->sole();
        $command($operator, 'receive', ['line_id' => $line->id, 'received' => 1]);
        $command($operator, 'inspect', ['line_id' => $line->id, 'classification' => 'conforming', 'lot' => $original->lot,
            'expiry_date' => $original->metadata['shelf_life']['expiry'] ?? null]);
        $decision = ['line_id' => $line->id, 'outcome' => 'accept', 'location_id' => $f['records']['LOTE-NUEVO']['location']->id, 'operation_key' => (string) Str::uuid(), 'reason' => 'Reintegración aprobada en laboratorio'];
        $command($admin, 'decide', $decision);
        $command($admin, 'decide', $decision);
        $command($admin, 'close');
        $this->assertNotNull($line->fresh()->goods_receipt_id);
        $this->assertSame(801, (int) InventoryMovement::query()->where('movement_type', InventoryMovement::RECEIPT)->sum('units_delta'));
        $billing->refresh($client, '2026-12-01', $admin);
        $this->assertDatabaseMissing('billing_operations', ['source_key' => 'receipt:'.$line->fresh()->goods_receipt_id]);
        $dispatchCharge = collect($snapshot['rows'])->firstWhere('source', 'dispatch:'.$dispatch);
        $adjustment = ['operation_key' => (string) Str::uuid(), 'operation_id' => $dispatchCharge['id'],
            'expected_cents' => $dispatchCharge['cents'], 'quantity' => '1', 'reason' => 'Acuerdo de laboratorio: abono de un bulto devuelto'];
        app(BillingAdjustments::class)->register($client, '2026-12-01', $adjustment, $admin);
        app(BillingAdjustments::class)->register($client, '2026-12-01', $adjustment, $admin);
        $this->assertSame(-340, $billing->preview($client, '2026-12-01')['total']);
        $this->assertDatabaseCount('billing_adjustments', 1);
        $this->assertSame($export['net_cents'], $billing->preview($client, '2026-11-01')['total']);
    }

    public function test_replenishment_counts_reservations_once_and_excludes_reversed_history(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 18));
        $f = GuidedPickingFixture::make();
        $item = $f['records']['LOTE-PRIMERO']['stock']->item;
        $add = function (int $days, int $delta, ?int $reversalOf = null) use ($f, $item): int {
            return DB::table('inventory_movements')->insertGetId([
                'uuid' => (string) Str::uuid(), 'correlation_id' => (string) Str::uuid(), 'idempotency_key' => (string) Str::uuid(),
                'client_id' => $f['client']->id, 'warehouse_id' => $f['warehouse']->id, 'item_id' => $item->id,
                'movement_type' => $reversalOf === null ? InventoryMovement::DISPATCH : InventoryMovement::REVERSAL,
                'units_delta' => $delta, 'reversal_of_id' => $reversalOf,
                'effective_at' => now()->subDays($days), 'recorded_at' => now(),
            ]);
        };
        foreach (range(0, 30) as $day) {
            $add($day, -1);
        }
        $add(0, 1000, $add(1, -1000));
        $forecast = app(StockForecastService::class)->forecast($item, leadTimeDays: 10, safetyStockUnits: 2);
        $this->assertSame(20, $forecast['pending_demand_units']);
        $this->assertSame(14, $forecast['reserved_for_pending_units']);
        $this->assertSame(6, $forecast['uncovered_demand_units']);
        $this->assertSame(1.0, $forecast['average_daily_7']);
        $this->assertSame(17, $forecast['suggested_replenishment_units']);
    }

    private function depart(array $fixture, GoodsDispatch $dispatch): void
    {
        ['scope' => $scope, 'admin' => $admin, 'operator' => $operator] = $fixture;
        $service = DispatchTransportService::query()->create($scope + [
            'mode' => 'subcontracted', 'carrier_name' => 'Agencia ficticia', 'carrier_tax_id' => 'LAB-ID',
            'service' => 'Regional', 'zone' => 'Muelle de ensayo', 'timezone' => 'Europe/Madrid',
            'cutoff_time' => '16:00', 'working_days' => [1, 2, 3, 4, 5], 'holidays' => [],
        ]);
        $manifest = DispatchManifest::query()->create($scope + [
            'transport_service_id' => $service->id, 'departure_date' => '2026-11-18',
            'cutoff_at' => $service->cutoffFor('2026-11-18'), 'vehicle_type' => 'rigid',
            'vehicle_plate' => 'LAB-ECONOMIA', 'created_by' => $admin->id,
        ]);
        $device = PdaDevice::query()->create($scope + [
            'registered_by' => $admin->id, 'label' => 'Lector ficticio', 'device_hash' => hash('sha256', (string) Str::uuid()),
        ]);
        $workflow = app(DispatchManifestWorkflow::class);
        $before = (int) StockPallet::query()->sum('quantity_units');
        $workflow->assign($manifest, $dispatch->id, $admin);
        foreach ($manifest->units()->get() as $package) {
            $workflow->scan($manifest, $package->code, $operator, $device);
        }
        $workflow->sign($manifest, 'Firma ficticia', $operator, 'pda');
        $this->assertSame($before, (int) StockPallet::query()->sum('quantity_units'));
        $dispatches = app(GoodsDispatchWorkflowService::class);
        $dispatches->changeStatus($dispatch, GoodsDispatch::STATUS_SENT, $admin, 'leave_pending', manifestId: $manifest->id);
        $dispatches->changeStatus($dispatch, GoodsDispatch::STATUS_SENT, $admin, 'leave_pending', manifestId: $manifest->id);
        $this->assertSame($before - 126, (int) StockPallet::query()->sum('quantity_units'));
    }
}
