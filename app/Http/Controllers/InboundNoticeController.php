<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\InboundNotice;
use App\Models\Item;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\InboundNotices;
use App\Support\WmsNavigation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InboundNoticeController extends Controller
{
    public function __construct(private readonly InboundNotices $notices) {}

    public function index(Request $request): View
    {
        $clientId = $request->integer('client_id');
        $notices = $this->notices->visible($request->user())
            ->with(['client', 'warehouse', 'supplier', 'booking'])->withCount('receipts')
            ->when($clientId > 0, fn (Builder $query) => $query->where('client_id', $clientId))
            ->latest('id')->paginate(25)->withQueryString();

        return view('inbound-notices.index', [
            'notices' => $notices,
            'clients' => $this->clients($request->user())->get(['id', 'name']),
            'clientId' => $clientId,
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->readForm($request, creation: true);
        $notice = $this->notices->create($request->user(), $data);

        return redirect()->route('inbound-notices.show', $notice)->with('status',
            $notice->wasRecentlyCreated ? 'Aviso previo creado.' : 'El aviso ya estaba registrado.');
    }

    public function show(Request $request, InboundNotice $inboundNotice): View
    {
        $notice = $this->visibleNotice($request, $inboundNotice)->load(['client', 'warehouse', 'booking', 'supplier']);
        $summary = $this->notices->summary($notice);
        $search = trim((string) $request->string('albaran'));
        $receipts = $notice->receipts()->latest('id')->paginate(20, pageName: 'entradas')->withQueryString();

        $candidates = GoodsReceipt::query()->where('client_id', $notice->client_id)->whereNull('inbound_notice_id')
            ->whereIn('status', [GoodsReceipt::STATUS_DRAFT, GoodsReceipt::STATUS_PENDING_REVIEW])
            ->whereNull('stock_applied_at')->whereHas('lines')
            ->whereDoesntHave('lines.location', fn (Builder $location) => $location->where('warehouse_id', '<>', $notice->warehouse_id))
            ->when($notice->supplier_id !== null, fn (Builder $query) => $query->where(fn (Builder $supplier) => $supplier
                ->whereNull('supplier_id')->orWhere('supplier_id', $notice->supplier_id)))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('receipt_number', 'like', '%'.$search.'%')->orWhere('external_document_number', 'like', '%'.$search.'%')
                ->when(ctype_digit($search), fn (Builder $id) => $id->orWhere('id', (int) $search))))
            ->latest('id')->limit(100)->get(['id', 'receipt_number', 'external_document_number', 'received_at']);

        return view('inbound-notices.show', [
            'notice' => $notice, 'summary' => $summary, 'receipts' => $receipts, 'candidates' => $candidates, 'search' => $search,
            'items' => Item::query()->where('client_id', $notice->client_id)->whereKey($summary->pluck('item_id')->all())
                ->get(['id', 'sku', 'description'])->keyBy('id'),
            'history' => $notice->history()->latest('id')->paginate(15, pageName: 'historial')->withQueryString(),
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function edit(Request $request, InboundNotice $inboundNotice): View
    {
        $notice = $this->visibleNotice($request, $inboundNotice);
        abort_if($notice->receipts()->exists(), 409, 'El aviso ya tiene llegadas registradas. Consulta su historial.');

        return $this->form($request, $notice);
    }

    public function update(Request $request, InboundNotice $inboundNotice): RedirectResponse
    {
        $notice = $this->visibleNotice($request, $inboundNotice);
        $this->notices->update($request->user(), $notice, $this->readForm($request, creation: false));

        return redirect()->route('inbound-notices.show', $notice)->with('status', 'Aviso previo actualizado.');
    }

    public function link(Request $request, InboundNotice $inboundNotice): RedirectResponse
    {
        $notice = $this->visibleNotice($request, $inboundNotice);
        $data = $request->validate(['goods_receipt_id' => ['required', 'integer', 'min:1']]);
        $receipt = GoodsReceipt::query()->where('client_id', $notice->client_id)->findOrFail($data['goods_receipt_id']);
        $this->notices->link($request->user(), $notice, $receipt);

        return redirect()->route('inbound-notices.show', $notice)->with('status', 'Albarán vinculado. Llegada registrada.');
    }

    private function visibleNotice(Request $request, InboundNotice $notice): InboundNotice
    {
        return $this->notices->findFor($request->user(), $notice->client_id, $notice->warehouse_id, $notice->id);
    }

    private function form(Request $request, ?InboundNotice $notice = null): View
    {
        $actor = $request->user();
        $clients = $this->clients($actor)->get(['id', 'name']);
        $clientId = (int) ($notice?->client_id ?? $request->integer('client_id', $clients->first()?->id ?? 0));
        abort_if($clientId > 0 && ! $clients->contains('id', $clientId), 404);
        $warehouses = Warehouse::query()->where('active', true)
            ->where(fn (Builder $query) => $query->whereNull('client_id')->orWhere('client_id', $clientId))
            ->when(! $actor->isSuperAdmin(), fn (Builder $query) => $query->whereExists(fn ($scopes) => $scopes
                ->selectRaw('1')->from('operational_task_scopes')->where('user_id', $actor->id)->where('enabled', true)
                ->where('client_id', $clientId)->whereColumn('warehouse_id', 'warehouses.id')))
            ->orderBy('code')->get(['id', 'code', 'name']);

        return view('inbound-notices.form', [
            'notice' => $notice, 'clients' => $clients, 'clientId' => $clientId, 'warehouses' => $warehouses,
            'items' => Item::query()->where('client_id', $clientId)->orderBy('sku')->get(['id', 'sku', 'description']),
            'suppliers' => Supplier::query()->where('active', true)
                ->where(fn (Builder $query) => $query->whereNull('client_id')->orWhere('client_id', $clientId))
                ->orderBy('name')->get(['id', 'name']),
            'bookings' => Booking::query()->where('client_id', $clientId)->whereIn('warehouse_id', $warehouses->pluck('id'))
                ->whereIn('type', [Booking::TYPE_ENTRY, Booking::TYPE_MIXED])
                ->where(fn (Builder $query) => $query->whereNotIn('status', [Booking::STATUS_CANCELLED, Booking::STATUS_REJECTED])
                    ->when($notice?->booking_id !== null, fn (Builder $current) => $current->orWhere('id', $notice->booking_id)))
                ->with('warehouse:id,code')->latest('scheduled_date')->limit(150)->get(),
            'lines' => $notice?->lines()->get(['item_id', 'expected_units'])->toArray() ?? [],
            'navigationSections' => WmsNavigation::sectionsForUser($actor),
        ]);
    }

    private function clients(User $actor): Builder
    {
        return Client::query()->where('active', true)->orderBy('name')
            ->when($actor->client_id !== null, fn (Builder $query) => $query->whereKey($actor->client_id))
            ->when(! $actor->isSuperAdmin(), fn (Builder $query) => $query->whereExists(fn ($scopes) => $scopes
                ->selectRaw('1')->from('operational_task_scopes')->join('warehouses', 'warehouses.id', '=', 'operational_task_scopes.warehouse_id')
                ->where('user_id', $actor->id)->where('enabled', true)->where('warehouses.active', true)
                ->whereColumn('operational_task_scopes.client_id', 'clients.id')
                ->where(fn ($warehouse) => $warehouse->whereNull('warehouses.client_id')->orWhereColumn('warehouses.client_id', 'clients.id'))));
    }

    private function readForm(Request $request, bool $creation): array
    {
        return $request->validate([
            ...($creation ? [
                'client_id' => ['required', 'integer', 'min:1'],
                'warehouse_id' => ['required', 'integer', 'min:1'],
                'external_source' => ['nullable', 'required_with:external_id', 'string', 'max:80', 'regex:/\A[A-Za-z0-9._-]+\z/'],
                'external_id' => ['nullable', 'required_with:external_source', 'string', 'max:160'],
            ] : []),
            'booking_id' => ['nullable', 'integer', 'min:1'],
            'supplier_id' => ['nullable', 'integer', 'min:1'],
            'expected_on' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*' => ['required', 'array:item_id,expected_units'],
            'lines.*.item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'lines.*.expected_units' => ['required', 'integer', 'min:1', 'max:2147483647'],
        ], [
            'external_source.regex' => 'El origen externo admite letras, números, puntos, guiones y guiones bajos, sin espacios.',
        ]);
    }
}
