<?php

namespace App\Services\Mobile;

use App\Models\GoodsDispatch;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\GoodsDispatches\GoodsDispatchDeliveryNote;
use App\Services\GoodsDispatches\TransportDispatchLookup;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\Mobile\MobileApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class MobileDispatchDeliveryNote
{
    public const CAPABILITY = 'shipments.delivery-note.read';

    public const REFERENCE_PATTERN = '/\A[A-Za-z0-9][A-Za-z0-9._\/-]{0,29}\z/';

    private const MAX_BYTES = 5 * 1024 * 1024;

    public function __construct(
        private readonly TaskAccess $scopes,
        private readonly TransportDispatchLookup $dispatches,
        private readonly GoodsDispatchDeliveryNote $deliveryNote,
        private readonly AuditLogService $audit,
    ) {}

    public static function enabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.dispatch_delivery_note') === true;
    }

    public static function allowsActor(User $actor): bool
    {
        return $actor->active && $actor->portal_permissions === null
            && ($actor->hasRole(Role::ALMACEN) || $actor->hasRole(Role::ADMINISTRACION));
    }

    public function context(User $actor, int $clientId, int $warehouseId, string $reference): array
    {
        $this->authorize($actor, $clientId, $warehouseId);
        $dispatch = $this->dispatches->issuedByReference($clientId, $warehouseId, $reference);
        $this->prepare($dispatch);

        return [
            'shipmentId' => 'expedicion-'.$dispatch->id,
            'clientId' => (string) $clientId,
            'warehouseId' => (string) $warehouseId,
            'reference' => $dispatch->dispatchNumber(),
            'status' => $dispatch->status,
        ];
    }

    public function download(User $actor, int $clientId, int $warehouseId, int $dispatchId, Request $request): string
    {
        $this->authorize($actor, $clientId, $warehouseId);
        $dispatch = $this->dispatches->issued($clientId, $warehouseId, $dispatchId);
        $this->prepare($dispatch);
        $bytes = $this->deliveryNote->render($dispatch)->output();
        abort_unless(strlen($bytes) <= self::MAX_BYTES && str_starts_with($bytes, '%PDF-'), 404);

        $this->audit->record(
            'dispatch_delivery_note_generated', 'dispatches', 'Albaran de salida generado.',
            auditable: $dispatch, user: $actor, clientId: $clientId,
            metadata: ['warehouse_id' => $warehouseId], correlationId: MobileApiResponse::correlation($request),
            source: 'mobile_lab', request: $request,
        );

        return $bytes;
    }

    private function authorize(User $actor, int $clientId, int $warehouseId): void
    {
        abort_unless(self::allowsActor($actor) && $actor->canAccessRole(Role::ALMACEN), 403);
        abort_unless($this->scopes->compatibleWarehouse($clientId, $warehouseId, lock: true)
            && $this->scopes->allows($actor, $clientId, $warehouseId, lock: true), 404);
    }

    private function prepare(GoodsDispatch $dispatch): void
    {
        $this->dispatches->prepareDeliveryNoteRelations($dispatch);

        try {
            $this->deliveryNote->prepare($dispatch);
        } catch (ValidationException) {
            abort(404);
        }
    }
}
