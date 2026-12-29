<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Models\GoodsReceipt;
use App\Models\InboundNotice;
use App\Models\Item;
use App\Services\GoodsReceipts\InboundNotices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class ClientPortalInboundController extends Controller
{
    private const ARRIVAL_FILTERS = [
        '' => 'Todos los avisos',
        'none' => 'Sin llegadas registradas',
        GoodsReceipt::STATUS_PENDING_REVIEW => 'Con llegadas en revisión',
        GoodsReceipt::STATUS_CONFIRMED => 'Con llegadas confirmadas',
    ];

    public function index(Request $request): View
    {
        $clientId = $request->user()->client_id;
        $arrival = $request->query('arrival', '');
        $arrival = is_string($arrival) && array_key_exists($arrival, self::ARRIVAL_FILTERS) ? $arrival : '';
        $ownLines = fn ($lines) => $lines->whereRelation('item', 'client_id', $clientId);
        $recordedReceipts = fn ($receipts) => $receipts->where('client_id', $clientId)
            ->whereIn('status', [GoodsReceipt::STATUS_PENDING_REVIEW, GoodsReceipt::STATUS_CONFIRMED]);
        $notices = InboundNotice::query()
            ->where('client_id', $clientId)
            ->select(['id', 'expected_on'])
            ->with(['lines' => fn ($lines) => $ownLines($lines)->with('item:id,sku')])
            ->withSum(['lines' => $ownLines], 'expected_units')
            ->with(['receipts' => fn ($receipts) => $recordedReceipts($receipts)
                ->select('id', 'inbound_notice_id', 'receipt_number', 'received_at', 'status')
                ->selectRaw("CASE WHEN document_path IS NOT NULL AND document_path <> '' THEN 1 ELSE 0 END AS has_document")
                ->withSum(['lines as recorded_units' => $ownLines], 'quantity_units')
                ->orderBy('received_at')->orderBy('id')]);

        if ($arrival === 'none') {
            $notices->whereDoesntHave('receipts', $recordedReceipts);
        } elseif ($arrival !== '') {
            $notices->whereHas('receipts', fn ($receipts) => $recordedReceipts($receipts)->where('status', $arrival));
        }

        return view('client.portal.inbound', [
            'notices' => $notices->latest('id')->paginate(15)->appends($arrival === '' ? [] : ['arrival' => $arrival]),
            'arrival' => $arrival,
            'arrivalFilters' => self::ARRIVAL_FILTERS,
            'showEntryGuidance' => EnsureClientPortalSelfService::pilotMode(),
        ]);
    }

    public function create(Request $request, InboundNotices $notices): View
    {
        $actor = $request->user();

        return view('client.portal.inbound-create', [
            'bookings' => $notices->portalBookings($actor)->orderBy('scheduled_date')->orderBy('scheduled_time_from')->get(),
            'items' => Item::query()->where('client_id', $actor->client_id)->where('active', true)
                ->orderBy('sku')->get(['id', 'sku', 'description']),
        ]);
    }

    public function store(Request $request, InboundNotices $notices): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validate([
            'booking_id' => ['required', 'integer', 'min:1'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*' => ['required', 'array:item_id,expected_units'],
            'lines.*.item_id' => ['required', 'integer', 'distinct', Rule::exists('items', 'id')
                ->where('client_id', $actor->client_id)->where('active', true)],
            'lines.*.expected_units' => ['required', 'integer', 'between:1,2147483647'],
        ]);
        $notice = $notices->createFromPortal($actor, (int) $data['booking_id'], $data['lines']);

        return to_route('client-portal.inbound.index')->with('status', 'Aviso '.$notice->referenceCode().' registrado.');
    }
}
