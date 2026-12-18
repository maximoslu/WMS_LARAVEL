<?php

namespace Tests\Support;

use App\Models\DailyOperationDay;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\Item;
use App\Models\OperationalTask;
use App\Services\DailyOperations\DailyOperationRecalculationService;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\Stock\GuidedDispatchPreparation;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\PackingStation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class LogisticsBillingFixture
{
    public const MONTH = '2026-11';

    public static function make(?callable $depart = null): array
    {
        config(['wms.picking_laboratory' => true]);
        $data = Carbon::withTestNow('2026-11-18 10:00:00', function () use ($depart): array {
            $data = GuidedPickingFixture::make();
            ['client' => $client, 'admin' => $admin, 'order' => $order, 'warehouse' => $warehouse, 'operator' => $operator,
                'scope' => $scope, 'records' => $records] = $data;
            $client->update(['name' => 'Atlas 3PL · Laboratorio']);
            $picking = app(GuidedPicking::class);
            $run = $picking->create($admin, $order->id, $warehouse->id, $operator->id, (string) Str::uuid());
            $task = $run->task;
            $steps = $task->steps()->get()->keyBy('id');
            foreach ($run->lines()->orderBy('id')->get() as $line) {
                $plan = $line->plan;
                $qty = match ($plan['lot'] ?? null) {
                    'LOTE-NUEVO' => 5, null => 0, default => $line->planned_units,
                };
                $picking->confirm($task, $steps->get($line->operational_task_step_id), array_filter([
                    'article' => $plan['sku'], 'location' => $plan['location'] ?? null, 'lot' => $plan['lot'] ?? null,
                    'logistic_unit' => $plan['logistic_unit'] ?? null,
                ]) + ['quantity_units' => $qty, 'shortage' => $qty < $line->planned_units ? 'Faltante de ensayo' : null], $operator);
            }
            $handoff = $picking->finish($task, (string) Str::uuid());
            $task->update(['status' => OperationalTask::CLOSED, 'closed_at' => now(), 'closed_by' => $operator->id]);
            DB::table('packing_profiles')->insert($scope + ['enabled' => true]);
            $job = app(GuidedDispatchPreparation::class)->open($run, $admin);
            $packing = app(PackingStation::class);
            $measures = ['packaging' => 'box', 'weight_g' => 1350, 'length_mm' => 300, 'width_mm' => 180, 'height_mm' => 170];
            $quantities = $handoff['quantities'];
            $first = $records['LOTE-P']['line']->id;
            $packing->add($operator, $job, $measures, [$first => 60], (string) Str::uuid(), null);
            $quantities[$first] -= 60;
            $packing->add($operator, $job, $measures, $quantities, (string) Str::uuid(), null);
            $packing->advance($operator, $job, 'confirm');
            $packing->advance($operator, $job, 'handoff');
            $dispatch = $run->fresh()->goods_dispatch_id;
            if ($depart !== null) {
                $depart($data, GoodsDispatch::query()->findOrFail($dispatch));
            } else {
                // Preserve the original Atlas billing fixture and its historical daily measures.
                DB::table('goods_dispatches')->where('id', $dispatch)->update(['status' => 'sent', 'sent_at' => '2026-11-30 15:00:00']);
            }

            return $data + compact('run', 'dispatch');
        });

        ['client' => $client, 'admin' => $admin, 'records' => $records] = $data;
        $item = Item::factory()->for($client)->create(['sku' => 'ALM-ENSAYO', 'units_per_pallet' => 100]);
        $receipt = GoodsReceipt::factory()->for($client)->create([
            'receipt_number' => 'ENT-ATLAS-001', 'received_at' => '2026-11-01', 'created_by' => $admin->id,
        ]);
        GoodsReceiptLine::factory()->for($receipt)->for($item)->create([
            'sku' => $item->sku, 'lot' => 'ENTRADA-ENSAYO', 'quantity_units' => 800,
            'units_per_pallet' => 100, 'pallet_count' => 8, 'pico_units' => 0, 'location_id' => $records['LOTE-P']['location']->id,
        ]);
        app(GoodsReceiptConfirmationService::class)->confirm($receipt, $admin);
        DailyOperationDay::query()->create([
            'client_id' => $client->id, 'operation_date' => '2026-11-01', 'opening_pallets' => 0,
            'created_by' => $admin->id, 'updated_by' => $admin->id,
        ]);
        foreach (range(1, 30) as $day) {
            app(DailyOperationRecalculationService::class)->rebuildForDateAndClient(sprintf('2026-11-%02d', $day), $client->id, $admin->id);
        }

        return $data + compact('receipt');
    }

    public static function rates(): array
    {
        return [
            'RECEPTION' => ['unit' => 'pallet', 'price' => '2,5'],
            'STORAGE' => ['unit' => 'pallet_day', 'price' => '0,2750'],
            'PICKING' => ['unit' => 'unit', 'price' => '0,125'],
            'DISPATCH' => ['unit' => 'parcel', 'price' => '3,40'],
            'REETIQUETADO' => ['unit' => 'hour', 'price' => '18,75', 'minimum' => '1,5', 'round_step' => '0,5', 'surcharge' => '10'],
        ];
    }
}
