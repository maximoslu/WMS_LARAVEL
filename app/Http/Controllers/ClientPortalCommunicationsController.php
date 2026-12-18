<?php

namespace App\Http\Controllers;

use App\Support\ClientPortalActivity;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ClientPortalCommunicationsController extends Controller
{
    public function __invoke(Request $request): View
    {
        $actor = $request->user();

        return view('client.portal.communications', [
            'incidents' => ClientPortalActivity::incidents($actor->client_id)
                ->latest('received_at')->latest('id')->paginate(15, ['id', 'receipt_number', 'incident_notes', 'received_at']),
            'notices' => $actor->notifications()->latest()->limit(5)->get(),
            'unread' => $actor->unreadNotifications()->count(),
        ]);
    }
}
