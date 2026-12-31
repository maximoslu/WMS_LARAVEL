<?php

namespace App\Http\Controllers\Mobile;

use App\Services\ClientExperience\PortalExperience;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PortalExperienceRecognitionController
{
    public function __invoke(Request $request, PortalExperience $portal): JsonResponse
    {
        $actor = $request->user();
        abort_unless($portal->availableFor($actor), 403);
        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'required', Rule::in(['all', 'earned', 'available'])],
        ]);
        $page = (int) ($input['page'] ?? 1);
        $limit = (int) ($input['limit'] ?? 25);
        $progress = $portal->recognition($actor);
        $enabled = $progress['enabled'] ?? false;
        $achievements = collect($enabled ? $progress['achievements'] : []);
        $filtered = match ($input['status'] ?? 'all') {
            'earned' => $achievements->where('earned', true),
            'available' => $achievements->where('earned', false)->where('available', true),
            default => $achievements,
        };
        $slice = $filtered->slice(($page - 1) * $limit, $limit + 1);

        return response()->json([
            'state' => $enabled ? 'available' : ($progress === [] ? 'unavailable' : 'disabled'),
            'points' => $enabled ? $progress['points'] : null,
            'level' => $enabled ? $this->level($progress['level']) : null,
            'nextLevel' => $enabled ? $this->level($progress['next']) : null,
            'items' => $slice->take($limit)->values()->map(static fn (array $achievement): array => [
                'key' => $achievement['key'],
                'label' => $achievement['label'],
                'description' => $achievement['description'],
                'criterion' => $achievement['criterion'],
                'earned' => $achievement['earned'],
                'available' => $achievement['available'],
                'earnedAt' => $achievement['earned_at'] === null ? null
                    : CarbonImmutable::parse($achievement['earned_at'])->utc()->format('Y-m-d\TH:i:s\Z'),
                'points' => $achievement['points'],
            ])->all(),
            'page' => $page,
            'nextPage' => $page < 1000 && $slice->count() > $limit ? $page + 1 : null,
        ]);
    }

    private function level(?array $level): ?array
    {
        return $level === null ? null : [
            'key' => $level['key'],
            'label' => $level['label'],
            'minimumPoints' => $level['minimum'],
        ];
    }
}
