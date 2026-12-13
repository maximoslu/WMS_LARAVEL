<?php

namespace App\Http\Controllers;

use App\Http\Requests\GlobalSearchRequest;
use App\Models\Role;
use App\Services\Search\GlobalSearch;
use Illuminate\Http\JsonResponse;

class GlobalSearchController extends Controller
{
    public function __invoke(GlobalSearchRequest $request, GlobalSearch $search): JsonResponse
    {
        $user = $request->user();
        $term = trim($request->validated('q') ?? '');
        $clientId = $user->hasRole(Role::CLIENTE) ? (int) $user->client_id : null;

        return response()->json([
            'groups' => mb_strlen($term) < 2 ? [] : $search->groups($term, $clientId),
        ], headers: ['Cache-Control' => 'private, no-store']);
    }
}
