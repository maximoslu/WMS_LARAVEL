<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Client;
use App\Services\Mobile\MobileAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ExecutiveClientDirectoryController
{
    public function __invoke(Request $request, MobileAccess $mobile): JsonResponse
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.executive_client_directory') === true, 404);
        $clients = $mobile->clientDirectory($request->user());
        abort_unless(array_diff(array_keys($request->query()), ['query', 'page', 'limit']) === [], 422);
        $input = $request->validate([
            'query' => ['sometimes', 'required', 'string', 'max:80'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        if (isset($input['query'])) {
            $literal = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($input['query'])).'%';
            $clients->where(function (Builder $visible) use ($literal): void {
                $visible->whereRaw("LOWER(clients.name) LIKE ? ESCAPE '!'", [$literal])
                    ->orWhereRaw("LOWER(clients.code) LIKE ? ESCAPE '!'", [$literal])
                    ->orWhereRaw("LOWER(clients.delivery_city) LIKE ? ESCAPE '!'", [$literal])
                    ->orWhereRaw("LOWER(clients.delivery_country) LIKE ? ESCAPE '!'", [$literal]);
            });
        }
        $page = (int) ($input['page'] ?? 1);
        $records = $clients->orderBy('clients.name')->orderBy('clients.id')->simplePaginate(
            (int) ($input['limit'] ?? 25),
            ['clients.id', 'clients.name', 'clients.code', 'clients.delivery_city', 'clients.delivery_country'],
            page: $page,
        );

        return response()->json([
            'items' => $records->getCollection()->map(fn (Client $client): array => [
                'clientId' => (string) $client->id,
                'name' => $client->name,
                'code' => $client->code,
                'city' => $client->delivery_city,
                'country' => $client->delivery_country,
            ])->all(),
            'page' => $page,
            'nextPage' => $page < 1000 && $records->hasMorePages() ? $page + 1 : null,
        ]);
    }
}
