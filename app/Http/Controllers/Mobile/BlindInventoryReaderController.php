<?php

namespace App\Http\Controllers\Mobile;

use App\Models\StockInventoryCountLine;
use App\Models\StockInventorySession;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileAccess;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\BlindStockCount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;

final class BlindInventoryReaderController
{
    public function __construct(
        private readonly BlindStockCount $counts,
        private readonly MobileAccess $mobile,
        private readonly TaskAccess $access,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $input = $this->paging($request);
        $sessions = $this->visible($actor)->orderByDesc('id')
            ->simplePaginate($input['limit'], page: $input['page']);

        return response()->json($this->page($sessions, $sessions->getCollection()->map($this->summary(...))->all()));
    }

    public function show(Request $request, string $count): JsonResponse
    {
        $actor = $this->actor($request);
        $input = $this->paging($request);
        $record = $this->visible($actor)->findOrFail($count);
        $lines = $this->counts->pendingFor($record->countLines()->getQuery(), $actor->id)->orderBy('id')
            ->simplePaginate($input['limit'], columns: ['id', 'identity', 'state'], page: $input['page']);

        return response()->json(['count' => $this->summary($record)] + $this->page(
            $lines, $lines->getCollection()->map($this->line(...))->all(),
        ));
    }

    private function actor(Request $request): User
    {
        abort_unless(config('mobile.blind_counts') === true, 404);
        $actor = $request->user();
        abort_unless($this->mobile->canReadBlindCounts($actor), 403);

        return $actor;
    }

    private function visible(User $actor): Builder
    {
        return $this->access->withinScopes(
            $this->counts->assignedSessions($actor),
            $actor,
            'stock_inventory_sessions',
            'scope_filters->warehouse_id',
        )->where('status', StockInventorySession::STATUS_IN_PROGRESS)
            ->select(['id', 'client_id', 'scope_filters'])
            ->addSelect(['warehouse_name' => Warehouse::query()->select('name')
                ->whereColumn('id', 'stock_inventory_sessions.scope_filters->warehouse_id')])
            ->with('client:id,name')
            ->withCount(['countLines as pending_count' => fn (Builder $lines) => $this->counts->pendingFor($lines, $actor->id)]);
    }

    private function summary(StockInventorySession $count): array
    {
        return [
            'id' => (string) $count->id,
            'clientId' => (string) $count->client_id,
            'clientName' => $count->client->name,
            'warehouseId' => (string) $count->scope_filters['warehouse_id'],
            'warehouseName' => $count->warehouse_name,
            'pendingLines' => (int) $count->pending_count,
        ];
    }

    private function line(StockInventoryCountLine $line): array
    {
        return [
            'id' => (string) $line->id,
            'location' => $line->identity['location_code'],
            'sku' => $line->identity['sku'],
            'lot' => $line->identity['lot'] ?? null,
            'logisticUnit' => $line->identity['label'] ?? null,
            'round' => $line->state === 'second' ? 2 : 1,
            'requiresSerials' => $line->capturesSerials(),
        ];
    }

    private function paging(Request $request): array
    {
        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        return ['page' => (int) ($input['page'] ?? 1), 'limit' => (int) ($input['limit'] ?? 20)];
    }

    private function page(Paginator $page, array $items): array
    {
        return [
            'items' => $items,
            'page' => $page->currentPage(),
            'nextPage' => $page->hasMorePages() && $page->currentPage() < 1000 ? $page->currentPage() + 1 : null,
        ];
    }
}
