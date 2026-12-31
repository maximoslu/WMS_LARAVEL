<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileReturnEvidence;
use App\Services\Mobile\MobileSessionService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ReturnEvidenceContentController
{
    public function __invoke(
        Request $request,
        string $case,
        string $line,
        MobileSessionService $sessions,
        MobileReturnEvidence $evidence,
    ): Response {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.return_evidence_read') === true, 404);
        abort_unless(strtolower($case) === $case, 404);

        $file = $sessions->withLockedActor($request, fn (User $actor): array => $evidence->content($actor, $case, $line));

        return response($file['bytes'], 200, [
            'Content-Type' => $file['mime'],
            'Content-Length' => strlen($file['bytes']),
            'Content-Disposition' => 'attachment; filename="evidencia.'.$file['extension'].'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
