<?php

namespace App\Http\Controllers;

use App\Models\IntegrationConnection;
use App\Services\Integrations\ClientIntegrationCatalog;
use App\Services\Integrations\IntegrationReadModels;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class IntegrationCatalogController extends Controller
{
    public function receipts(Request $request, IntegrationReadModels $reads): JsonResponse
    {
        return $this->records('receipts', $request, $reads);
    }

    public function returns(Request $request, IntegrationReadModels $reads): JsonResponse
    {
        return $this->records('returns', $request, $reads);
    }

    public function connections(Request $request, ClientIntegrationCatalog $catalog): JsonResponse
    {
        return response()->json(['data' => $catalog->connections($this->connection($request)->client_id)]);
    }

    public function changes(Request $request): JsonResponse
    {
        $connection = $this->connection($request);
        $topics = collect(IntegrationReadModels::SCOPES)->filter($connection->permits(...))->keys();
        [$after, $limit] = $this->pagination($request);
        $requestedThrough = $request->validate(['through_id' => ['sometimes', 'required', 'integer', 'min:0']])['through_id'] ?? null;
        $visible = $connection->changes()->whereIn('topic', $topics)->where('id', '>', $after);
        $through = $requestedThrough === null ? max($after, (int) (clone $visible)->max('id')) : (int) $requestedThrough;

        if ($requestedThrough !== null && ($through < $after || ($through > $after && ! (clone $visible)->whereKey($through)->exists()))) {
            throw ValidationException::withMessages(['through_id' => 'Usa un límite de cambios de esta conexión y alcance.']);
        }

        $changes = $visible->where('id', '<=', $through)->orderBy('id')->limit($limit + 1)->get();
        $page = $changes->take($limit);

        return response()->json([
            'data' => $page->map(fn ($change): array => [
                'id' => $change->id, 'topic' => $change->topic, 'entity_id' => $change->entity_id,
                'observed_at' => $change->observed_at->toISOString(), 'data' => $change->payload,
            ])->values(),
            'next_after_id' => $page->last()?->id ?? $after,
            'through_id' => $through,
            'has_more' => $changes->count() > $limit,
        ], headers: ['Cache-Control' => 'private, no-store']);
    }

    private function records(string $topic, Request $request, IntegrationReadModels $reads): JsonResponse
    {
        [$after, $limit] = $this->pagination($request);
        $records = $reads->query($topic, $this->connection($request)->client_id)->where('id', '>', $after)
            ->orderBy('id')->limit($limit + 1)->get();
        $page = $records->take($limit);

        return response()->json(['data' => $page->map(fn ($record): array => $reads->record($topic, $record))->values(),
            'next_after_id' => $records->count() > $limit ? $page->last()->id : null]);
    }

    private function connection(Request $request): IntegrationConnection
    {
        return $request->attributes->get(IntegrationConnection::class);
    }

    private function pagination(Request $request): array
    {
        $data = $request->validate(['after_id' => ['sometimes', 'integer', 'min:0'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return [(int) ($data['after_id'] ?? 0), (int) ($data['limit'] ?? 50)];
    }
}
