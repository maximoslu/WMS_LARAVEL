<?php

namespace App\Services\DailyOperations;

use App\Models\AuditLog;
use App\Models\DailyOperationDay;
use App\Models\DailyOperationLine;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\OperationalTask;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class BillingSources
{
    public const UNITS = [
        'pallet' => 'Palé', 'unit' => 'Unidad', 'parcel' => 'Bulto', 'movement' => 'Movimiento',
        'pallet_day' => 'Palé · día', 'hour' => 'Hora', 'service' => 'Servicio',
    ];

    public const SOURCE_UNITS = [
        'receipt' => ['pallet', 'unit', 'movement'],
        'storage' => ['pallet_day'],
        'picking' => ['unit', 'movement'],
        'packing' => ['parcel', 'movement'],
        'dispatch' => ['movement', 'pallet', 'unit', 'parcel'],
    ];

    private const DOCUMENT_BATCH_SIZE = 100;

    public function __construct(private readonly DailyOperationTotalsService $daily) {}

    /** Read finalized operating documents. For storage, reuse the materialized daily measurement. */
    public function operations(int $client, string $month, ?string $packingFrom = null): iterable
    {
        $end = Carbon::parse($month)->addMonth()->toDateString();
        $receipts = GoodsReceipt::query()->where('client_id', $client)->where('status', GoodsReceipt::STATUS_CONFIRMED)
            ->whereNotExists(fn ($line) => $line->selectRaw('1')->from('return_lines')->whereColumn('goods_receipt_id', 'goods_receipts.id'))
            ->where('received_at', '>=', $month)->where('received_at', '<', $end)->with('lines');
        foreach ($receipts->lazyById(self::DOCUMENT_BATCH_SIZE)->chunk(self::DOCUMENT_BATCH_SIZE) as $batch) {
            $movements = $this->movements(
                $client, (new GoodsReceipt)->getMorphClass(), (new GoodsReceiptLine)->getMorphClass(), InventoryMovement::RECEIPT, $batch->pluck('id')->all(),
            );
            foreach ($batch as $receipt) {
                yield ['receipt', 'receipt:'.$receipt->id, $receipt->received_at->toDateString(), $receipt->receipt_number, [
                    'pallet' => $this->daily->receiptLogisticUnits($receipt, $movements->get($receipt->id, collect())),
                    'unit' => (int) $receipt->lines->sum('quantity_units'), 'movement' => 1,
                ]];
            }
        }

        $days = DailyOperationDay::query()->where('client_id', $client)->where('operation_date', '>=', $month)->where('operation_date', '<', $end)
            ->with(['lines' => fn ($query) => $query->where('source_type', DailyOperationLine::SOURCE_STOCK_SNAPSHOT)
                ->where('section', DailyOperationLine::SECTION_ALMACENAJE)])->get();
        $recalculated = AuditLog::query()->where('client_id', $client)->where('event', 'daily_operation_recalculated')
            ->where('auditable_type', (new DailyOperationDay)->getMorphClass())->whereIn('auditable_id', $days->modelKeys())
            ->pluck('auditable_id')->mapWithKeys(fn ($id) => [(int) $id => true]);
        foreach ($days as $day) {
            if ($day->lines->isNotEmpty() || ($recalculated->has($day->id) && (int) $day->stored_pallets_today === 0)) {
                $date = $day->operation_date->toDateString();
                yield ['storage', 'storage:'.$day->id, $date, 'Operaciones diarias #'.$day->id, ['pallet_day' => (int) $day->lines->sum('pallets')]];
            }
        }

        foreach (GuidedPickingRun::query()->whereHas('task', fn ($query) => $query->where('client_id', $client)
            ->where('status', OperationalTask::CLOSED))->whereNull('cancelled_at')->where('handed_off_at', '>=', $month)
            ->where('handed_off_at', '<', $end)->lazyById() as $run) {
            $count = array_sum($run->handoff['quantities'] ?? []);
            if ($count > 0) {
                yield ['picking', 'picking:'.$run->id, $run->handed_off_at->toDateString(), 'Preparación '.$run->preparation_uuid, [
                    'unit' => $count, 'movement' => 1,
                ]];
            }
        }

        if ($packingFrom !== null) {
            yield from $this->packing($client, max($month, $packingFrom), $end);
        }

        $parcelCount = DB::table('packing_parcels as p')->join('packing_jobs as j', 'j.id', '=', 'p.packing_job_id')
            ->whereColumn('j.goods_dispatch_id', 'goods_dispatches.id')->where('j.client_id', $client)
            ->whereColumn('j.merchandise_request_id', 'goods_dispatches.merchandise_request_id')
            ->where('j.state', 'handed')->whereNull('p.voided_at')->selectRaw('count(*)');
        $dispatches = GoodsDispatch::query()->where('client_id', $client)->whereIn('status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED])
            ->whereRaw('COALESCE(sent_at, completed_at) >= ? AND COALESCE(sent_at, completed_at) < ?', [$month, $end])
            ->with('lines.allocations')->addSelect(['operating_parcel_count' => $parcelCount]);
        foreach ($dispatches->lazyById(self::DOCUMENT_BATCH_SIZE)->chunk(self::DOCUMENT_BATCH_SIZE) as $batch) {
            $movements = $this->movements(
                $client, (new GoodsDispatch)->getMorphClass(), (new GoodsDispatchLine)->getMorphClass(), InventoryMovement::DISPATCH, $batch->pluck('id')->all(),
            );
            foreach ($batch as $dispatch) {
                $measures = [
                    'movement' => 1,
                    'pallet' => $this->daily->dispatchLogisticUnits($dispatch, $movements->get($dispatch->id, collect())),
                    'unit' => $dispatch->loadedUnitsCount(),
                ];
                if ((int) $dispatch->operating_parcel_count > 0) {
                    $measures['parcel'] = (int) $dispatch->operating_parcel_count;
                }
                yield ['dispatch', 'dispatch:'.$dispatch->id, ($dispatch->sent_at ?? $dispatch->completed_at)->toDateString(), $dispatch->dispatchNumber(), $measures];
            }
        }
    }

    private function movements(int $client, string $source, string $lineType, string $type, array $ids): Collection
    {
        return InventoryMovement::query()->where('client_id', $client)->where('source_type', $source)->where('movement_type', $type)
            ->whereIn('source_id', $ids)->latest('recorded_at')->latest('id')
            ->select('source_id', 'source_line_id', 'warehouse_pallets_delta')
            ->selectRaw('case when source_line_type = ? then ? end as source_line_type', [$lineType, $lineType])
            ->get()
            ->groupBy('source_id');
    }

    private function packing(int $client, string $from, string $until): iterable
    {
        $jobs = DB::table('packing_jobs as j')
            ->join('merchandise_requests as o', fn ($join) => $join->on('o.id', '=', 'j.merchandise_request_id')->on('o.client_id', '=', 'j.client_id'))
            ->where('j.client_id', $client)->where('j.state', 'handed')->whereNotNull('j.packed_by')->whereNotNull('j.handed_by')
            ->where('j.handed_at', '>=', $from)->where('j.handed_at', '<', $until)
            ->select(['j.id', 'j.preparation_key', 'j.handed_at'])
            ->selectSub(DB::table('packing_parcels as p')->whereColumn('p.packing_job_id', 'j.id')
                ->whereNull('p.voided_at')->selectRaw('count(*)'), 'parcel_count');
        foreach ($jobs->lazyById(column: 'j.id', alias: 'id') as $job) {
            if ($job->parcel_count > 0) {
                yield ['packing', 'packing:'.$job->id, substr($job->handed_at, 0, 10), 'Embalaje '.$job->preparation_key, [
                    'parcel' => (int) $job->parcel_count, 'movement' => 1,
                ]];
            }
        }
    }
}
