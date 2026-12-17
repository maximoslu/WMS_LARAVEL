<?php

namespace App\Services\Returns;

use App\Models\ReturnCase;
use App\Models\ReturnLine;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

final class ClientReturns
{
    /** @return LengthAwarePaginator<int, array> */
    public function list(User $actor, int $perPage = 20): LengthAwarePaginator
    {
        return $this->query($actor)->with(['dispatch.merchandiseRequest'])->withCount('lines')
            ->latest('id')->paginate(max(1, min(50, $perPage)))->through(fn (ReturnCase $case) => $this->summary($case));
    }

    public function detail(User $actor, string $publicId): array
    {
        $query = $this->query($actor);
        abort_unless(Str::isUuid($publicId), 404);
        $case = $query->where('public_id', $publicId)->with([
            'dispatch.merchandiseRequest', 'lines.movement',
            'events' => fn ($events) => $events->where('visibility', 'client'),
        ])->firstOrFail();

        return $this->summary($case) + [
            'lines' => $case->lines->map(fn (ReturnLine $line) => [
                'description' => $line->movement?->sku ?? 'Mercancía por identificar',
                'expected_units' => $line->expected_units,
                'received_units' => $line->received_units,
                'state' => $line->state, 'state_label' => ReturnLine::STATES[$line->state],
            ])->all(),
            'communications' => $case->events->map(fn ($event) => [
                'kind' => $event->action, 'message' => $event->message,
                'outcome' => $event->details['outcome'] ?? null,
                'created_at' => $event->created_at->toISOString(),
            ])->all(),
        ];
    }

    private function query(User $actor): Builder
    {
        $user = User::query()->with(['role', 'client'])->find($actor->id);
        abort_unless($user?->active && $user->hasRole(Role::CLIENTE) && $user->client?->active, 403);

        return ReturnCase::query()->where('client_id', $user->client_id);
    }

    private function summary(ReturnCase $case): array
    {
        $dispatch = $case->dispatch;

        return [
            'public_id' => $case->public_id,
            'reference' => $case->external_reference ?? 'DEV-'.str_pad((string) $case->id, 6, '0', STR_PAD_LEFT),
            'state' => $case->state, 'state_label' => ReturnCase::STATES[$case->state],
            'kind' => $case->kind,
            'expedition' => $dispatch?->dispatchNumber(),
            'order' => $dispatch?->merchandiseRequest?->referenceCode(),
            'lines_count' => $case->lines_count ?? $case->lines->count(),
            'created_at' => $case->created_at->toISOString(),
            'arrived_at' => $case->arrived_at?->toISOString(),
            'closed_at' => $case->closed_at?->toISOString(),
        ];
    }
}
