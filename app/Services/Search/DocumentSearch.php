<?php

namespace App\Services\Search;

use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\MerchandiseRequest;
use App\Services\GoodsReceipts\GoodsReceiptDocumentStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class DocumentSearch
{
    public function __construct(private readonly GoodsReceiptDocumentStorage $storage) {}

    public function results(string $term, ?int $clientId): array
    {
        return $this->receipts($term, $clientId)
            ->concat($this->dispatches($term, $clientId))
            ->sortBy([['rank', 'asc'], ['label', 'asc'], ['url', 'asc']])
            ->take(SearchTerm::LIMIT)
            ->map(fn (array $candidate): array => [
                'label' => $candidate['label'],
                'subtitle' => $candidate['subtitle'],
                'url' => $candidate['url'],
            ])
            ->values()
            ->all();
    }

    private function receipts(string $term, ?int $clientId): Collection
    {
        $query = GoodsReceipt::query()
            ->select(['id', 'receipt_number', 'external_document_number', 'document_path'])
            ->whereNotNull('document_path')
            ->where('document_path', '<>', '')
            ->when($clientId !== null, fn (Builder $query) => $query->where('client_id', $clientId));

        return SearchTerm::rank($query, $term, ['external_document_number', 'receipt_number'])
            ->orderByRaw("COALESCE(NULLIF(external_document_number, ''), receipt_number)")
            ->orderBy('id')
            ->limit(SearchTerm::LIMIT)
            ->get()
            ->filter(fn (GoodsReceipt $receipt): bool => $this->storage->resolveDisk($receipt->document_path) !== null)
            ->map(fn (GoodsReceipt $receipt): array => [
                'rank' => (int) $receipt->match_rank,
                'label' => $receipt->external_document_number ?: $receipt->receipt_number,
                'subtitle' => 'Albarán de entrada',
                'url' => route(
                    $clientId === null ? 'goods-receipts.show' : 'client-goods-receipts.download',
                    $receipt,
                    absolute: false,
                ),
            ]);
    }

    private function dispatches(string $term, ?int $clientId): Collection
    {
        $query = GoodsDispatch::query()
            ->select(['goods_dispatches.id', 'goods_dispatches.dispatch_number'])
            ->leftJoinSub(
                MerchandiseRequest::query()->select(['id', 'client_id', 'delivery_reference']),
                'source_order',
                fn ($join) => $join->on('source_order.id', '=', 'goods_dispatches.merchandise_request_id')
                    ->on('source_order.client_id', '=', 'goods_dispatches.client_id'),
            )
            ->where(function (Builder $query): void {
                $query->whereNull('goods_dispatches.merchandise_request_id')->orWhereNotNull('source_order.id');
            })
            ->whereIn('goods_dispatches.status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED])
            ->has('lines')
            ->whereDoesntHave('lines', fn (Builder $lines) => $lines->whereNull('confirmed_at'))
            ->when($clientId !== null, fn (Builder $query) => $query->where('goods_dispatches.client_id', $clientId))
            ->with(['lines.allocations.stockPallet']);

        return SearchTerm::rank($query, $term, ['goods_dispatches.dispatch_number', 'source_order.delivery_reference'])
            ->orderBy('goods_dispatches.dispatch_number')
            ->orderBy('goods_dispatches.id')
            ->limit(SearchTerm::LIMIT)
            ->get()
            ->filter(fn (GoodsDispatch $dispatch): bool => $dispatch->hasDeliveredLine())
            ->map(fn (GoodsDispatch $dispatch): array => [
                'rank' => (int) $dispatch->match_rank,
                'label' => $dispatch->dispatchNumber(),
                'subtitle' => 'Albarán de salida',
                'url' => route(
                    $clientId === null ? 'dispatches.show' : 'client-goods-receipts.dispatches.download',
                    $dispatch,
                    absolute: false,
                ),
            ]);
    }
}
