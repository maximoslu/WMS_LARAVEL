<?php

namespace App\Services\ClientExperience;

use App\Models\MerchandiseRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class ExperienceOrderTiming
{
    public const FIELD = 'experience_form';

    private const SESSION = 'client_experience_order_forms';

    private const LIFETIME_SECONDS = 1800;

    private const MAX_OPEN_FORMS = 8;

    public function __construct(private readonly PortalExperience $portal) {}

    public function start(Request $request, ?MerchandiseRequest $draft): ?string
    {
        if (! $this->portal->availableFor($request->user())) {
            return null;
        }

        $session = $request->session();
        $now = now()->timestamp;
        $scope = $this->scope($request, $draft);
        $forms = array_filter($session->get(self::SESSION, []), static fn (array $form): bool => $form['started'] >= $now - self::LIFETIME_SECONDS);
        $previous = $session->getOldInput(self::FIELD);
        if (is_string($previous) && ($forms[$previous]['scope'] ?? null) === $scope) {
            return $previous;
        }

        $token = (string) Str::uuid();
        $forms = array_slice($forms, -(self::MAX_OPEN_FORMS - 1), preserve_keys: true);
        $forms[$token] = ['scope' => $scope, 'started' => $now];
        $session->put(self::SESSION, $forms);

        return $token;
    }

    public function finish(Request $request): ?array
    {
        $token = $request->input(self::FIELD);
        if (! is_string($token) || ! Str::isUuid($token) || ! $request->hasSession()) {
            return null;
        }

        $session = $request->session();
        $forms = $session->get(self::SESSION, []);
        $draft = $request->route('merchandiseRequest');
        $scope = $this->scope($request, $draft instanceof MerchandiseRequest ? $draft : null);
        if (($forms[$token]['scope'] ?? null) !== $scope) {
            return null;
        }

        $elapsed = now()->timestamp - $forms[$token]['started'];
        unset($forms[$token]);
        $session->put(self::SESSION, $forms);

        return $elapsed > 0 && $elapsed <= self::LIFETIME_SECONDS ? [$token, $elapsed * 1000] : null;
    }

    public function record(array $sample, ExperienceStatistics $statistics): void
    {
        [$token, $milliseconds] = $sample;
        if (Cache::add('g2:order-duration:'.$token, true, self::LIFETIME_SECONDS)) {
            $statistics->record(ExperienceStatistics::ORDER_FORM_DURATION, $milliseconds);
        }
    }

    private function scope(Request $request, ?MerchandiseRequest $draft): array
    {
        $actor = $request->user();

        return [$actor?->getKey(), $actor?->client_id, $draft?->getKey()];
    }
}
