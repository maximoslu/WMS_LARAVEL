<?php

namespace App\Http\Controllers;

use App\Services\Returns\ClientReturns;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ClientPortalReturnsController extends Controller
{
    public function index(Request $request): View
    {
        $returns = class_exists(ClientReturns::class) ? app(ClientReturns::class)->list($request->user()) : null;

        return view('client.portal.returns', compact('returns'));
    }

    public function show(Request $request, string $publicId): View
    {
        abort_unless(class_exists(ClientReturns::class), 404);

        return view('client.portal.return-detail', [
            'case' => app(ClientReturns::class)->detail($request->user(), $publicId),
        ]);
    }
}
