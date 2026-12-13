<?php

namespace App\Http\Controllers;

use App\Http\Requests\GlobalSearchRequest;
use App\Services\Search\GlobalSearch;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class GlobalSearchController extends Controller
{
    public function __invoke(GlobalSearchRequest $request, GlobalSearch $search): JsonResponse
    {
        $user = $request->user();
        $term = trim($request->validated('q') ?? '');

        $headers = ['Cache-Control' => 'private, no-store'];

        try {
            $groups = mb_strlen($term) < 2 ? [] : $search->groups($term, $user);
        } catch (QueryException) {
            // Database exception messages can include the bound search term.
            Log::warning('Global search database query failed.');

            return response()->json(['message' => 'No se pudo completar la búsqueda.'], 503, $headers);
        }

        return response()->json(['groups' => $groups], headers: $headers);
    }
}
