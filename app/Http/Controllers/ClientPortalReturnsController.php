<?php

namespace App\Http\Controllers;

use App\Services\Returns\ClientReturns;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ClientPortalReturnsController extends Controller
{
    public function index(Request $request, ClientReturns $returns): View
    {
        return view('client.portal.returns', [
            'returns' => $returns->list($request->user()),
        ]);
    }

    public function show(Request $request, ClientReturns $returns, string $publicId): View
    {
        return view('client.portal.return-detail', [
            'case' => $returns->detail($request->user(), $publicId),
        ]);
    }
}
