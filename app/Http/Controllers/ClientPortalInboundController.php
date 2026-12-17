<?php

namespace App\Http\Controllers;

use App\Models\GoodsReceipt;
use App\Models\InboundNotice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ClientPortalInboundController extends Controller
{
    public function __invoke(Request $request): View
    {
        $clientId = $request->user()->client_id;
        $notices = InboundNotice::query()
            ->where('client_id', $clientId)
            ->select(['id', 'expected_on'])
            ->withSum('lines', 'expected_units')
            ->withCount(['receipts as recorded_receipts_count' => fn (Builder $receipts) => $receipts
                ->where('client_id', $clientId)
                ->whereIn('status', [GoodsReceipt::STATUS_PENDING_REVIEW, GoodsReceipt::STATUS_CONFIRMED])])
            ->latest('id')->paginate(15);

        return view('client.portal.inbound', ['notices' => $notices]);
    }
}
