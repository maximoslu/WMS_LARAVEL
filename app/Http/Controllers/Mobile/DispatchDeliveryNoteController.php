<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileDispatchDeliveryNote;
use App\Services\Mobile\MobileSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

final class DispatchDeliveryNoteController
{
    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileDispatchDeliveryNote $deliveryNotes,
    ) {}

    public function context(Request $request): JsonResponse
    {
        $input = $this->input($request, ['reference' => ['required', 'string', 'regex:'.MobileDispatchDeliveryNote::REFERENCE_PATTERN]]);
        $result = $this->sessions->withLockedActor($request, fn (User $actor): array => $this->deliveryNotes->context(
            $actor, (int) $input['clientId'], (int) $input['warehouseId'], $input['reference'],
        ));

        return response()->json($result);
    }

    public function content(Request $request, string $shipmentId): Response
    {
        $input = $this->input($request);
        $dispatchId = filter_var(substr($shipmentId, strlen('expedicion-')), FILTER_VALIDATE_INT);
        abort_if($dispatchId === false, 404);
        $bytes = $this->sessions->withLockedActor($request, fn (User $actor): string => $this->deliveryNotes->download(
            $actor, (int) $input['clientId'], (int) $input['warehouseId'], $dispatchId, $request,
        ));

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Length' => strlen($bytes),
            'Content-Disposition' => 'attachment; filename="albaran-salida.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function input(Request $request, array $extra = []): array
    {
        abort_unless(MobileDispatchDeliveryNote::enabled(), 404);
        abort_unless($request->isMethod('GET'), 405, headers: ['Allow' => 'GET']);
        $id = ['required', 'string', 'regex:/\A[1-9][0-9]{0,18}\z/', 'integer', 'min:1'];
        $rules = ['clientId' => $id, 'warehouseId' => $id] + $extra;
        abort_if(array_diff_key($request->query(), $rules) !== [], 422);

        return Validator::make($request->query(), $rules)->validate();
    }
}
