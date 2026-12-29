<?php

namespace App\Http\Middleware;

use App\Services\ClientExperience\ExperienceOrderTiming;
use App\Services\ClientExperience\ExperienceStatistics;
use App\Services\ClientExperience\PortalExperience;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class RecordClientExperienceOperation
{
    public const RESULT = 'client-experience-operation-result';

    private const ORDER_TIMING = 'client-experience-order-timing';

    public function handle(Request $request, Closure $next): Response
    {
        $start = hrtime(true);
        $response = $next($request);
        $metric = $request->attributes->get(self::RESULT);
        if (! $metric && $request->routeIs('merchandise-requests.store', 'merchandise-requests.draft.update')
            && $request->input('submit_action') !== 'draft' && ($response->exception ?? null) instanceof ValidationException) {
            $metric = ExperienceStatistics::ORDER_VALIDATION;
        }

        if ($metric) {
            $request->attributes->set(self::RESULT, [$metric, (int) round((hrtime(true) - $start) / 1_000_000)]);
        }
        if ($metric === ExperienceStatistics::ORDER_SUBMITTED) {
            $request->attributes->set(self::ORDER_TIMING, rescue(fn () => app(ExperienceOrderTiming::class)->finish($request), report: false));
        }

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        $result = $request->attributes->get(self::RESULT);
        try {
            if (is_array($result) && app(PortalExperience::class)->availableFor($request->user())) {
                $statistics = app(ExperienceStatistics::class);
                $statistics->record($result[0], $result[1]);
                $timing = $request->attributes->get(self::ORDER_TIMING);
                if ($timing !== null) {
                    app(ExperienceOrderTiming::class)->record($timing, $statistics);
                }
            }
        } catch (Throwable $exception) {
            rescue(static fn () => report($exception), report: false);
        }
    }
}
