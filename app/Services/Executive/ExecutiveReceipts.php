<?php

namespace App\Services\Executive;

use App\Models\GoodsReceipt;
use App\Models\InboundNotice;
use App\Models\User;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\OperationalTasks\TaskAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ExecutiveReceipts
{
    public const STATES = [
        GoodsReceipt::STATUS_DRAFT => 'Borrador',
        GoodsReceipt::STATUS_PENDING_REVIEW => 'Pendiente de revisión',
        GoodsReceipt::STATUS_CONFIRMED => 'Confirmada',
        GoodsReceipt::STATUS_CANCELLED => 'Cancelada',
    ];

    public function __construct(private readonly InboundNotices $notices, private readonly TaskAccess $access) {}

    public function summary(ExecutiveScope $scope): array
    {
        $empty = array_fill_keys(array_keys(self::STATES), 0);
        $counts = $empty;
        $clients = [];
        $notices = 0;
        $unattributed = 0;
        $rows = $this->receiptRows($scope)->unionAll($this->noticeRows($scope));
        $groups = DB::query()->fromSub($rows, 'intake')->select('source', 'state', 'client_id', 'client_name', 'warehouse_id')
            ->selectRaw('COUNT(*) AS total')->groupBy('source', 'state', 'client_id', 'client_name', 'warehouse_id')
            ->orderBy('client_name')->orderBy('client_id')->get();

        foreach ($groups as $group) {
            $count = (int) $group->total;
            if ($group->source === 'receipt' && $group->warehouse_id === null) {
                $unattributed += $count;
            }
            if ($scope->warehouseId !== null && (int) $group->warehouse_id !== $scope->warehouseId) {
                continue;
            }

            $clientId = (int) $group->client_id;
            $clients[$clientId] ??= ['id' => $clientId, 'name' => $group->client_name, 'receipts' => $empty, 'receipt_total' => 0, 'notices' => 0];
            if ($group->source === 'notice') {
                $clients[$clientId]['notices'] += $count;
                $notices += $count;

                continue;
            }

            $clients[$clientId]['receipts'][$group->state] += $count;
            $clients[$clientId]['receipt_total'] += $count;
            $counts[$group->state] += $count;
        }

        $total = array_sum($counts);
        $available = $scope->warehouseId === null || $total > 0;

        return [
            'at' => CarbonImmutable::now(ExecutiveScope::TIMEZONE),
            'states' => self::STATES,
            'counts' => $available ? $counts : null,
            'total' => $available ? $total : null,
            'unattributed' => $unattributed,
            'notices' => $notices,
            'clients' => array_values($clients),
        ];
    }

    public function detail(ExecutiveScope $scope, User $actor, string $source, ?string $state, bool $unattributed): LengthAwarePaginator
    {
        $isNotice = $source === 'notice';
        $query = $isNotice ? $this->noticeRows($scope) : $this->receiptRows($scope);
        $page = DB::query()->fromSub($query, 'intake')
            ->when($scope->warehouseId !== null, fn (Builder $rows) => $rows->where('warehouse_id', $scope->warehouseId))
            ->when($state !== null, fn (Builder $rows) => $rows->where('state', $state))
            ->when($unattributed, fn (Builder $rows) => $rows->whereNull('warehouse_id'))
            ->orderByRaw('CASE WHEN document_date IS NULL THEN 1 ELSE 0 END')->orderByDesc('document_date')->orderByDesc('id')
            ->paginate(40, pageName: 'receipts_page')->withQueryString()->fragment('detalle');
        $ids = $page->getCollection()->pluck('id')->all();
        $visible = $ids === [] ? collect() : ($isNotice
            ? $this->notices->visible($actor)->whereKey($ids)->pluck('id')
            : $this->visibleReceipts($actor, $ids));

        return $page->through(fn ($row) => (object) [
            'date' => $row->document_date === null ? '—' : CarbonImmutable::parse($row->document_date)->format('d/m/Y'),
            'type' => $isNotice ? 'Con unidades pendientes' : self::STATES[$row->state],
            'concept' => $row->client_name,
            'measure' => $row->warehouse_name ?? 'Sin nave única acreditada',
            'reference' => $isNotice ? (new InboundNotice)->forceFill(['id' => $row->id])->referenceCode() : $row->reference,
            'href' => $visible->contains((int) $row->id) ? route($isNotice ? 'inbound-notices.show' : 'goods-receipts.show', $row->id) : null,
        ]);
    }

    private function noticeRows(ExecutiveScope $scope): Builder
    {
        return $this->notices->withPending()
            ->join('clients as c', 'c.id', '=', 'inbound_notices.client_id')
            ->join('warehouses as w', 'w.id', '=', 'inbound_notices.warehouse_id')
            ->when($scope->clientId !== null, fn ($rows) => $rows->where('inbound_notices.client_id', $scope->clientId))
            ->when($scope->warehouseId !== null, fn ($rows) => $rows->where('w.id', $scope->warehouseId))
            ->select('inbound_notices.id', 'inbound_notices.client_id', 'c.name as client_name',
                'w.id as warehouse_id', 'w.name as warehouse_name', 'inbound_notices.expected_on as document_date')
            ->selectRaw("NULL AS reference, 'notice' AS source, 'pending' AS state")->toBase();
    }

    private function receiptRows(ExecutiveScope $scope): Builder
    {
        $locationEvidence = $scope->client(DB::table('goods_receipt_lines as line')
            ->join('goods_receipts as owner', 'owner.id', '=', 'line.goods_receipt_id'), 'owner.client_id')
            ->leftJoin('locations as location', 'location.id', '=', 'line.location_id')
            ->leftJoin('warehouses as site', fn (JoinClause $join) => $join
                ->on('site.id', '=', 'location.warehouse_id')
                ->where(fn (JoinClause $compatible) => $compatible->whereNull('site.client_id')->orWhereColumn('site.client_id', 'owner.client_id')))
            ->groupBy('line.goods_receipt_id')->select('line.goods_receipt_id')
            ->selectRaw('MIN(site.id) AS warehouse_id')
            ->havingRaw('COUNT(site.id) = COUNT(*) AND COUNT(DISTINCT site.id) = 1');

        return $scope->client(DB::table('goods_receipts as r'), 'r.client_id')
            ->join('clients as c', 'c.id', '=', 'r.client_id')
            ->leftJoinSub($locationEvidence, 'location_evidence', 'location_evidence.goods_receipt_id', '=', 'r.id')
            ->leftJoin('warehouses as w', 'w.id', '=', 'location_evidence.warehouse_id')
            ->whereIn('r.status', array_keys(self::STATES))
            ->select('r.id', 'r.client_id', 'c.name as client_name', 'w.id as warehouse_id', 'w.name as warehouse_name',
                'r.received_at as document_date', 'r.receipt_number as reference')
            ->selectRaw("'receipt' AS source, r.status AS state");
    }

    private function visibleReceipts(User $actor, array $ids): Collection
    {
        $visibleNotices = $this->notices->visible($actor)->select('inbound_notices.id');
        $caseScopes = DB::table('receipt_quarantine_cases as quarantine')
            ->join('goods_receipts as receipt', 'receipt.id', '=', 'quarantine.goods_receipt_id')
            ->whereIn('receipt.id', $ids)->select('receipt.id as receipt_id', 'receipt.client_id', 'quarantine.warehouse_id')
            ->union(DB::table('return_lines as line')
                ->join('return_cases as returns_case', 'returns_case.id', '=', 'line.return_case_id')
                ->join('goods_receipts as receipt', 'receipt.id', '=', 'line.goods_receipt_id')
                ->whereIn('receipt.id', $ids)->select('receipt.id as receipt_id', 'receipt.client_id', 'returns_case.warehouse_id'));
        $allowed = $this->access->withinScopes(DB::query()->fromSub(clone $caseScopes, 'assigned'), $actor, 'assigned')
            ->select('assigned.receipt_id', 'assigned.warehouse_id');
        $blocked = DB::query()->fromSub($caseScopes, 'required')
            ->leftJoinSub($allowed, 'allowed', fn (JoinClause $join) => $join
                ->on('allowed.receipt_id', '=', 'required.receipt_id')->on('allowed.warehouse_id', '=', 'required.warehouse_id'))
            ->whereNull('allowed.receipt_id')->select('required.receipt_id');

        return GoodsReceipt::query()->whereKey($ids)
            ->where(fn ($receipt) => $receipt->whereNull('inbound_notice_id')->orWhereHas('inboundNotice', fn ($notice) => $notice
                ->whereColumn('inbound_notices.client_id', 'goods_receipts.client_id')->whereIn('inbound_notices.id', $visibleNotices)))
            ->whereNotIn('goods_receipts.id', $blocked)->pluck('id');
    }
}
