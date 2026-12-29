<?php

namespace App\Services\ClientExperience;

use App\Models\PortalCase;
use App\Models\Role;
use App\Models\User;
use App\Models\UserActivitySession;
use App\Models\UserSectionMetric;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ExperienceStatistics
{
    public const ORDER_SUBMITTED = 'order_submitted';

    public const ORDER_FORM_DURATION = 'order_form_duration';

    public const ORDER_VALIDATION = 'order_validation';

    public const IMPORT_CONFIRMED = 'import_confirmed';

    public const SATISFACTION = 'satisfaction';

    public function record(string $metric, int $value = 0): bool
    {
        $day = CarbonImmutable::now('Europe/Madrid')->toDateString();
        $identity = ['day' => $day, 'metric' => $metric];

        try {
            DB::table('client_experience_daily_metrics')->insertOrIgnore($identity);
            DB::table('client_experience_daily_metrics')->where($identity)
                ->incrementEach(['samples' => 1, 'total' => $value]);

            return true;
        } catch (Throwable $exception) {
            rescue(static fn () => report($exception), report: false);

            return false;
        }
    }

    public function survey(User $user, int $rating): string
    {
        $day = CarbonImmutable::now('Europe/Madrid');
        $key = 'g2:survey:'.$day->toDateString().':'.$user->getKey();

        try {
            if (! Cache::add($key, true, $day->addDay()->startOfDay())) {
                return 'Ya has respondido a la encuesta de hoy.';
            }

            if ($this->record(self::SATISFACTION, $rating)) {
                return 'Gracias por valorar tu experiencia.';
            }

            Cache::forget($key);
        } catch (Throwable $exception) {
            rescue(static fn () => report($exception), report: false);
        }

        return 'Esta vez no se pudo guardar tu valoración. Puedes seguir utilizando el portal.';
    }

    public function summary(): array
    {
        $end = CarbonImmutable::now('Europe/Madrid');
        $start = $end->startOfDay()->subDays(29);
        $dates = [$start->toDateString(), $end->toDateString()];
        $applicationZone = config('app.timezone');
        $since = $start->setTimezone($applicationZone);
        $activityEnd = $end->setTimezone($applicationZone);
        $activityStart = $activityEnd->startOfDay()->subDays(29);

        $counters = DB::table('client_experience_daily_metrics')->whereBetween('day', $dates)
            ->selectRaw('metric, SUM(samples) AS samples, SUM(total) AS total')->groupBy('metric')->get()->keyBy('metric');
        $ownerIds = User::query()->select('users.id')->where('active', true)->whereNull('portal_permissions')
            ->whereHas('role', fn ($query) => $query->where('slug', Role::CLIENTE))
            ->whereHas('client', fn ($query) => $query->where('active', true));
        $visits = UserSectionMetric::query()->whereIn('user_id', $ownerIds)
            ->whereBetween('metric_date', [$activityStart->toDateString(), $activityEnd->toDateString()])
            ->whereIn('section', ['dashboard', 'client-portal', 'albaranes-cliente', 'pedidos', 'stock'])
            ->selectRaw('section, SUM(visits) AS visits')->groupBy('section')->pluck('visits', 'section');
        $adoption = UserActivitySession::query()->where('user_role', Role::CLIENTE)->where('started_at', '>=', $since)
            ->whereIn('user_id', $ownerIds)->selectRaw('COUNT(DISTINCT user_id) AS accounts, COUNT(DISTINCT client_id) AS companies')->first();
        $portalQueries = PortalCase::query()->where('category', 'question')->whereIn('opened_by', $ownerIds);
        $queries = (clone $portalQueries)->where('created_at', '>=', $since)->count();
        $previousQueries = $portalQueries->where('created_at', '>=', $start->subDays(30)->setTimezone($applicationZone))
            ->where('created_at', '<', $since)->count();
        $training = DB::table('client_academy_attempts')->where('assessment_passed_at', '>=', $since)
            ->whereIn('user_id', $ownerIds)->count();

        return [
            'start' => $start, 'end' => $end, 'counters' => $counters, 'adoption' => $adoption,
            'visits' => $visits, 'activity_start' => $activityStart, 'activity_end' => $activityEnd,
            'questions' => $queries, 'previous_questions' => $previousQueries, 'training' => $training,
        ];
    }
}
