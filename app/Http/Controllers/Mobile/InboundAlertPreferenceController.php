<?php

namespace App\Http\Controllers\Mobile;

use App\Models\MobileSession;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use stdClass;

final class InboundAlertPreferenceController
{
    public function __invoke(Request $request, MobileAccess $access, MobileSessionService $sessions): JsonResponse
    {
        abort_unless($access->inboundAlertPreferencesEnabled(), 404);
        abort_unless($request->query() === [], 422);

        $change = null;
        if ($request->isMethod('POST')) {
            $input = json_decode($request->getContent());
            abort_unless($input instanceof stdClass && array_keys((array) $input) === ['consent'] && is_bool($input->consent), 422);
            $change = $input->consent;
        }

        $preference = $sessions->withLockedAccess($request, function (User $actor, MobileSession $session) use ($access, $change): array {
            $inScope = $access->hasOperationalScope($actor);
            $consent = $session->lab_inbound_alert_consent === true;

            // Una cuenta que perdió su ámbito puede consultar y retirar su consentimiento vigente.
            abort_unless($inScope || ($consent && $change !== true), 403);
            if ($change !== null && $change !== $consent) {
                $session->forceFill(['lab_inbound_alert_consent' => $change])->save();
                $consent = $change;
            }

            return ['mode' => 'laboratory', 'consent' => $consent, 'eligible' => $consent && $inScope];
        });

        return response()->json($preference);
    }
}
