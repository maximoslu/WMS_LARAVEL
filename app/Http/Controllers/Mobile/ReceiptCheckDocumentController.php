<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileReceiptCheckDocument;
use App\Services\Mobile\MobileSessionService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ReceiptCheckDocumentController
{
    public function __invoke(Request $request, int $task, MobileSessionService $sessions, MobileReceiptCheckDocument $documents): Response
    {
        abort_unless(MobileReceiptCheckDocument::enabled(), 404);
        abort_unless($request->isMethod('GET'), 405, headers: ['Allow' => 'GET']);
        abort_unless($request->query() === [], 422);
        $bytes = $sessions->withLockedAssignmentContext(
            $request, fn (User $actor, string $family): string => $documents->download($actor, $task, $family, $request),
        );

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Length' => strlen($bytes),
            'Content-Disposition' => 'attachment; filename="albaran.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
