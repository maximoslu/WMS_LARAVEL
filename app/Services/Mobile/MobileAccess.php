<?php

namespace App\Services\Mobile;

use App\Http\Middleware\EnsureClientPortalAccess;
use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Http\Middleware\RestrictPortalDelegates;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\Stock\PutawayPilot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class MobileAccess
{
    public function __construct(
        private readonly InboundNotices $notices,
        private readonly PutawayPilot $putaway,
        private readonly MobilePickingPlanning $picking,
        private readonly MobileInventoryMovementHistory $inventoryMovements,
        private readonly MobileCountDiscrepancies $countDiscrepancies,
        private readonly MobileCountDiscrepancyApproval $countDiscrepancyApproval,
        private readonly MobileBlindInventoryStart $blindInventoryStart,
        private readonly MobilePickingShortageReader $pickingShortages,
        private readonly MobileReceiptQuarantineReader $receiptQuarantines,
        private readonly MobileLocationCapacity $locationCapacity,
        private readonly MobileGuidedReceiptExecution $guidedReceipts,
    ) {}

    public function capabilities(User $user): array
    {
        if (! $this->canReadDocuments($user)) {
            return [];
        }

        $capability = ['key' => 'documents.read'];
        if ($user->hasRole(Role::CLIENTE)) {
            $capability['clientIds'] = [(string) $user->client_id];
        } elseif (! $this->globalExecutive($user)) {
            $scopes = $this->documentScopes($user)->limit(1000)->get(['client_id', 'warehouse_id']);
            $capability['clientIds'] = $scopes->pluck('client_id')->unique()->map(fn ($id) => (string) $id)->values()->all();
            $capability['warehouseIds'] = $scopes->pluck('warehouse_id')->unique()->map(fn ($id) => (string) $id)->values()->all();
        }

        $keys = match (true) {
            $this->portalOwner($user) => [
                'portal.overview', 'stock.read', 'orders.read', 'orders.detail', 'receipts.read',
                'shipments.read', 'shipments.detail', 'incidents.read', 'experience.read', 'experience.recognition',
            ],
            $this->globalExecutive($user) => [
                'executive.read', 'stock.read', 'orders.read', 'orders.detail', 'receipts.read',
                'shipments.read', 'shipments.detail', 'incidents.read', 'alerts.read', 'receipts.confirm', 'receipts.history',
                'tasks.read', 'placements.read',
            ],
            default => [
                'stock.read', 'receipts.read', 'incidents.read', 'alerts.read', 'receipts.confirm',
                'receipts.history', 'tasks.read', 'placements.read',
            ],
        };
        $keys[] = 'incidents.detail';
        if ($this->canReadReceiptDetail($user)) {
            $keys[] = 'receipts.detail';
        }
        if (! $this->globalExecutive($user) && $this->canReadExecutive($user)) {
            $keys[] = 'executive.read';
        }
        if ($this->dailyOperationsEnabled() && $this->globalExecutive($user)) {
            $keys[] = 'executive.daily-operations.read';
        }
        if ($this->canReadClientDirectory($user)) {
            $keys[] = 'executive.clients.read';
        }
        if ($this->canReadBookings($user)) {
            $keys[] = 'bookings.read';
        }
        if ($this->canReadPacking($user)) {
            $keys[] = 'packing.read';
            if (config('mobile.packing_labels_read') === true) {
                $keys[] = 'packing.labels.read';
                if ($this->packingBarcodePreviewEnabled()) {
                    $keys[] = 'packing.barcode.preview';
                }
            }
            if ($user->canAccessRole(Role::ADMINISTRACION)) {
                if (config('mobile.packing_audit_read') === true) {
                    $keys[] = 'packing.audit.read';
                }
                if (config('mobile.packing_reopen') === true) {
                    $keys[] = 'packing.reopen';
                }
            }
        }
        if ($user->hasRole(Role::ALMACEN) && $this->hasOperationalScope($user)) {
            $keys[] = 'tasks.acquire';
            if (config('mobile.blind_counts') === true) {
                $keys[] = 'blind-counts.read';
                if (config('mobile.blind_capture') === true) {
                    $keys[] = 'blind-counts.capture';
                }
            }
        }
        if ($this->canRelocateStock($user)) {
            $keys[] = 'stock.relocate';
        }
        $scope = array_diff_key($capability, ['key' => true]);
        $capabilities = [$capability, ...array_map(fn (string $key): array => ['key' => $key] + $scope, $keys)];
        if ($this->adminPortalCaseReadingEnabled() && $this->canReadAdminPortalCases($user)) {
            $caseClients = $this->adminPortalCaseClients($user)->orderBy('id')->limit(1000)
                ->pluck('id')->map(static fn ($id): string => (string) $id)->all();
            if ($caseClients !== []) {
                $capabilities[] = ['key' => MobilePortalCaseReading::ADMIN_CAPABILITY, 'clientIds' => $caseClients];
                if (config('mobile.admin_portal_case_reply') === true) {
                    $capabilities[] = ['key' => MobileAdminPortalCaseReply::CAPABILITY, 'clientIds' => $caseClients];
                }
            }
        }
        if ($this->canSubmitPortalBookings($user)) {
            $capabilities[] = ['key' => MobilePortalBookingSubmission::OPERATION, 'clientIds' => [(string) $user->client_id]];
        }
        if ($this->canCancelPortalBookings($user)) {
            $capabilities[] = ['key' => MobilePortalBookingCancellation::OPERATION, 'clientIds' => [(string) $user->client_id]];
        }
        if ($this->canCancelPortalOrders($user)) {
            $capabilities[] = ['key' => MobilePortalOrderCancellation::CAPABILITY, 'clientIds' => [(string) $user->client_id]];
        }
        if ($this->canRecordPortalReturnDecision($user)) {
            $capabilities[] = ['key' => MobilePortalReturnDecision::OPERATION] + $scope;
        }
        if ($this->canApproveBookings($user) && ($bookingScopes = $this->exactScopePairs($this->bookingApprovalScopes($user))) !== []) {
            $capabilities[] = ['key' => MobileBookingApproval::OPERATION, 'scopes' => $bookingScopes] + $scope;
        }
        if ($this->canPlanBookings($user) && ($planningScopes = $this->exactScopePairs($this->bookingApprovalScopes($user))) !== []) {
            $capabilities[] = ['key' => MobileBookingPlanning::OPERATION, 'scopes' => $planningScopes] + $scope;
        }
        if ($this->canRejectBookings($user) && ($bookingScopes = $this->exactScopePairs($this->bookingApprovalScopes($user))) !== []) {
            $capabilities[] = ['key' => MobileBookingApproval::REJECTION, 'scopes' => $bookingScopes] + $scope;
        }
        if ($this->canOperateBookings($user) && ($operationScopes = $this->exactScopePairs($this->documentScopes($user))) !== []) {
            $capabilities[] = ['key' => MobileBookingOperations::OPERATION, 'scopes' => $operationScopes] + $scope;
        }
        if ($this->canReadShiftBoard($user) && ($shiftScopes = $this->exactScopePairs($this->documentScopes($user))) !== []) {
            $capabilities[] = ['key' => 'executive.shift-board.read', 'scopes' => $shiftScopes] + $scope;
        }
        if (config('mobile.variant') === 'grouped' && config('mobile.location_capacity') === true && $user->client_id === null
            && $this->canReadExecutive($user) && ($locationScopes = $this->locationCapacity->scopes($user)) !== []) {
            $capabilities[] = ['key' => 'location-capacity.read', 'scopes' => $locationScopes] + $scope;
        }
        if ($this->canReadShiftBoardProposals($user) && ($proposalScopes = $this->exactScopePairs($this->documentScopes($user))) !== []) {
            $capabilities[] = ['key' => 'executive.shift-board.proposals.read', 'scopes' => $proposalScopes];
        }
        if (config('mobile.variant') === 'grouped' && config('mobile.inventory_movement_history') === true && $this->canReadExecutive($user)
            && ($movementScopes = $this->inventoryMovements->scopes($user)) !== []) {
            $capabilities[] = ['key' => 'inventory-movements.read', 'scopes' => $movementScopes] + $scope;
        }
        if (($discrepancyScopes = $this->countDiscrepancies->scopes($user)) !== []) {
            $capabilities[] = ['key' => 'inventory-count-discrepancies.read', 'scopes' => $discrepancyScopes] + $scope;
        }
        if (($approvalScopes = $this->countDiscrepancyApproval->scopes($user)) !== []) {
            $capabilities[] = ['key' => 'inventory-count-discrepancies.approve', 'scopes' => $approvalScopes] + $scope;
        }
        if (($countStartScopes = $this->blindInventoryStart->scopes($user)) !== []) {
            $capabilities[] = ['key' => 'blind-counts.start', 'scopes' => $countStartScopes] + $scope;
        }
        if (config('mobile.variant') === 'grouped' && config('mobile.dispatch_loading_read') === true && $user->hasRole(Role::ALMACEN)
            && ($loadingScopes = $this->exactScopePairs($this->documentScopes($user))) !== []) {
            $capabilities[] = ['key' => 'dispatch-loading.read', 'scopes' => $loadingScopes] + $scope;
        }
        if (MobileDispatchDeparture::enabled() && MobileDispatchDeparture::allowsRole($user)
            && ($departureScopes = $this->exactScopePairs($this->documentScopes($user))) !== []) {
            $capabilities[] = ['key' => MobileDispatchDeparture::OPERATION, 'scopes' => $departureScopes] + $scope;
        }
        if (MobileDispatchDeliveryNote::enabled() && MobileDispatchDeliveryNote::allowsActor($user)
            && ($dispatchScopes = $this->exactScopePairs($this->documentScopes($user))) !== []) {
            $capabilities[] = ['key' => MobileDispatchDeliveryNote::CAPABILITY, 'scopes' => $dispatchScopes] + $scope;
        }
        if ($this->guidedReceipts->enabled() && $user->hasRole(Role::ALMACEN) && $this->hasOperationalScope($user)
            && ($guidedReceiptScopes = $this->exactScopePairs($this->documentScopes($user))) !== []) {
            $capabilities[] = ['key' => 'receipts.guided.execute', 'scopes' => $guidedReceiptScopes] + $scope;
            if ($this->guidedReceipts->enabled(pallets: true)) {
                $capabilities[] = ['key' => 'receipts.guided.pallets', 'scopes' => $guidedReceiptScopes] + $scope;
            }
        }
        if ($this->receiptQuarantines->enabled() && $this->hasOperationalScope($user)
            && ($quarantineScopes = $this->receiptQuarantines->scopes($user, $this->visibleReceipts($user))) !== []) {
            $capabilities[] = ['key' => 'receipts.quarantine.read', 'scopes' => $quarantineScopes] + $scope;
        }
        if ($this->canReleaseReceiptQuarantine($user) && ($releaseScopes = $this->quarantineReleaseScopes($user)) !== []) {
            $capabilities[] = ['key' => MobileReceiptQuarantineRelease::OPERATION, 'scopes' => $releaseScopes] + $scope;
        }
        if ($user->hasRole(Role::ALMACEN) && in_array('packing.read', $keys, true)) {
            foreach ([
                'packing.parcel.create' => ['mobile.packing_parcel', null],
                'packing.parcel.void' => ['mobile.packing_parcel_void', MobilePackingParcelVoids::OPERATION],
                'packing.confirm' => ['mobile.packing_confirm', MobilePackingConfirmation::OPERATION],
                'packing.handoff' => ['mobile.packing_handoff', MobilePackingHandoff::OPERATION],
            ] as $name => [$flag, $receiptOperation]) {
                if (config($flag) === true && ($pairs = $this->packingWriteScopes($user, $receiptOperation)) !== []) {
                    $capabilities[] = ['key' => $name, 'scopes' => $pairs] + $scope;
                    if ($name === 'packing.parcel.create' && config('mobile.packing_parcel_mixed') === true) {
                        $capabilities[] = ['key' => 'packing.parcel.mixed', 'scopes' => $pairs] + $scope;
                    }
                }
            }
        }
        if (($this->canAssignReceiptTasks($user) || $this->canReassignReceiptTasks($user))
            && ($assignmentScopes = $this->exactScopePairs($this->documentScopes($user))) !== []) {
            if ($this->canAssignReceiptTasks($user)) {
                $capabilities[] = ['key' => MobileReceiptTaskAssignment::PERMISSION, 'scopes' => $assignmentScopes] + $scope;
            }
            if ($this->canReassignReceiptTasks($user)) {
                $capabilities[] = ['key' => MobileReceiptTaskAssignment::REASSIGN_PERMISSION, 'scopes' => $assignmentScopes] + $scope;
            }
        }
        if ($this->canCreateReceiptTasks($user) && ($creationScopes = $this->exactScopePairs($this->documentScopes($user))) !== []) {
            $capabilities[] = ['key' => MobileReceiptTaskCreation::PERMISSION, 'scopes' => $creationScopes] + $scope;
        }
        if (MobileReceiptCheckIncidentResolution::allowsActor($user) && MobileReceiptCheckIncidentResolution::enabled()
            && ($resolutionScopes = $this->exactScopePairs($this->documentScopes($user))) !== []) {
            $capabilities[] = ['key' => MobileReceiptCheckIncidentResolution::CAPABILITY, 'scopes' => $resolutionScopes] + $scope;
        }
        if (MobileReceiptCheckHistory::enabled() && MobileReceiptCheckHistory::allowsActor($user) && $this->hasOperationalScope($user)
            && ($historyScopes = $this->exactScopePairs($this->documentScopes($user))) !== []) {
            $capabilities[] = ['key' => MobileReceiptCheckHistory::CAPABILITY, 'scopes' => $historyScopes] + $scope;
        }
        if ((MobileReceiptCheckCompletion::enabled() || MobileReceiptCheckRelease::enabled()
            || MobileReceiptCheckDocument::enabled() || MobileReceiptCheckIncident::enabled() || MobileReceiptCheckResume::enabled())
            && $user->hasRole(Role::ALMACEN) && $this->hasOperationalScope($user)
            && ($documentaryScopes = $this->exactScopePairs($this->documentScopes($user))) !== []) {
            if (MobileReceiptCheckCompletion::enabled()) {
                $capabilities[] = ['key' => MobileReceiptCheckCompletion::CAPABILITY, 'scopes' => $documentaryScopes] + $scope;
            }
            if (MobileReceiptCheckRelease::enabled() && $user->portal_permissions === null) {
                $capabilities[] = ['key' => MobileReceiptCheckRelease::CAPABILITY, 'scopes' => $documentaryScopes] + $scope;
            }
            if (MobileReceiptCheckDocument::enabled() && $user->portal_permissions === null) {
                $capabilities[] = ['key' => MobileReceiptCheckDocument::CAPABILITY, 'scopes' => $documentaryScopes] + $scope;
            }
            if (MobileReceiptCheckIncident::enabled() && $user->portal_permissions === null) {
                $capabilities[] = ['key' => MobileReceiptCheckIncident::CAPABILITY, 'scopes' => $documentaryScopes] + $scope;
            }
            if (MobileReceiptCheckResume::enabled() && $user->portal_permissions === null) {
                $capabilities[] = ['key' => MobileReceiptCheckResume::CAPABILITY, 'scopes' => $documentaryScopes] + $scope;
            }
        }
        if ($this->canAuthorizeReturns($user) && ($returnScopes = $this->exactScopePairs($this->portalReturnIntakeScopes($user))) !== []) {
            $capabilities[] = ['key' => MobilePortalReturnIntake::OPERATION, 'scopes' => $returnScopes] + $scope;
        }
        if ($this->canDeclineReturns($user) && ($declineScopes = $this->exactScopePairs($this->portalReturnIntakeScopes($user))) !== []) {
            $capabilities[] = ['key' => MobilePortalReturnIntake::DECLINE, 'scopes' => $declineScopes] + $scope;
        }
        if ($this->canRecordPortalReturnArrival($user) && ($arrivalScopes = $this->exactScopePairs($this->portalReturnIntakeScopes($user))) !== []) {
            $capabilities[] = ['key' => MobilePortalReturnIntake::ARRIVAL, 'scopes' => $arrivalScopes] + $scope;
        }
        if ($this->canRecordPortalReturnReceiving($user) && ($receivingScopes = $this->exactScopePairs($this->portalReturnIntakeScopes($user))) !== []) {
            $capabilities[] = ['key' => MobilePortalReturnReceiving::OPERATION, 'scopes' => $receivingScopes] + $scope;
        }
        $canInspect = $this->canRecordPortalReturnInspection($user);
        $canInspectWithEvidence = $this->canRecordPortalReturnInspectionEvidence($user);
        if (($canInspect || $canInspectWithEvidence) && ($inspectionScopes = $this->exactScopePairs($this->portalReturnIntakeScopes($user))) !== []) {
            if ($canInspect) {
                $capabilities[] = ['key' => MobilePortalReturnReceiving::INSPECT, 'scopes' => $inspectionScopes] + $scope;
            }
            if ($canInspectWithEvidence) {
                $capabilities[] = ['key' => MobilePortalReturnReceiving::INSPECT_EVIDENCE, 'scopes' => $inspectionScopes] + $scope;
            }
        }
        if ($this->canReinspectHeldReturns($user) && ($reinspectionScopes = $this->exactScopePairs($this->portalReturnIntakeScopes($user))) !== []) {
            $capabilities[] = ['key' => MobileReturnReinspection::OPERATION, 'scopes' => $reinspectionScopes] + $scope;
        }
        if ($this->canReadReturnEvidence($user) && ($evidenceScopes = $this->exactScopePairs($this->portalReturnIntakeScopes($user))) !== []) {
            $capabilities[] = ['key' => MobileReturnEvidence::CAPABILITY, 'scopes' => $evidenceScopes] + $scope;
        }
        if ($this->canReleasePortalReturnHold($user) && ($releaseScopes = $this->exactScopePairs($this->portalReturnIntakeScopes($user))) !== []) {
            $capabilities[] = ['key' => MobilePortalReturnHeldRelease::OPERATION, 'scopes' => $releaseScopes] + $scope;
        }
        $returnDispositions = array_filter(MobileReturnDisposition::cases(), fn (MobileReturnDisposition $mode): bool => $mode->enabled());
        if ($returnDispositions !== [] && $this->canManagePortalReturnDispositions($user)
            && ($dispositionScopes = $this->exactScopePairs($this->portalReturnIntakeScopes($user))) !== []) {
            foreach ($returnDispositions as $mode) {
                $capabilities[] = ['key' => $mode->capability(), 'scopes' => $dispositionScopes] + $scope;
            }
        }
        if ($this->canClosePortalReturns($user) && ($closureScopes = $this->exactScopePairs($this->portalReturnIntakeScopes($user))) !== []) {
            $capabilities[] = ['key' => MobilePortalReturnClosure::OPERATION, 'scopes' => $closureScopes] + $scope;
        }
        if (in_array('tasks.read', $keys, true)) {
            if (config('mobile.inbound_inbox') === true) {
                $capabilities[] = ['key' => 'notifications.inbound'] + $scope;
                if ($this->inboundAlertPreferencesEnabled()) {
                    $capabilities[] = ['key' => 'notifications.inbound.preferences'];
                }
            }
            $pickingPairs = $this->picking->enabled() ? $this->picking->scopes($user) : [];
            if ($pickingPairs !== []) {
                $capabilities[] = ['key' => 'picking.read', 'scopes' => $pickingPairs] + $scope;
                if ($this->picking->detailEnabled()) {
                    $capabilities[] = ['key' => 'picking.detail', 'scopes' => $pickingPairs] + $scope;
                }
            }
            if (config('mobile.picking_confirm') === true && $user->hasRole(Role::ALMACEN) && $this->picking->detailEnabled()) {
                $executionScopes = collect([...$this->picking->receiptScopes($user), ...$pickingPairs])
                    ->unique(fn (array $pair): string => $pair['clientId'].':'.$pair['warehouseId'])->take(100)->values()->all();
                if ($executionScopes !== []) {
                    $capabilities[] = ['key' => 'picking.execute', 'scopes' => $executionScopes] + $scope;
                    if (config('mobile.picking_shortage') === true) {
                        $capabilities[] = ['key' => 'picking.shortage', 'scopes' => $executionScopes] + $scope;
                    }
                    if ($this->picking->releaseEnabled()) {
                        $capabilities[] = ['key' => MobilePickingExecution::RELEASE_CAPABILITY, 'scopes' => $executionScopes] + $scope;
                    }
                }
            }
            if ($user->hasRole(Role::ALMACEN) && $this->picking->multiExecutionEnabled()) {
                $multiScopes = collect([...$this->picking->receiptScopes($user, multi: true), ...$this->picking->scopes($user, multi: true)])
                    ->unique(fn (array $pair): string => $pair['clientId'].':'.$pair['warehouseId'])->take(100)->values()->all();
                if ($multiScopes !== []) {
                    $capabilities[] = ['key' => 'picking.execute.multi', 'scopes' => $multiScopes] + $scope;
                }
            }
            if (($shortagePairs = $this->pickingShortages->scopes($user)) !== []) {
                $capabilities[] = ['key' => 'picking.shortages.read', 'scopes' => $shortagePairs] + $scope;
                if (MobilePickingShortageReconciliation::enabled() && MobilePickingShortageReconciliation::allowsRole($user)) {
                    $capabilities[] = ['key' => MobilePickingShortageReconciliation::CAPABILITY, 'scopes' => $shortagePairs] + $scope;
                }
                if (MobilePickingShortageReconciliation::enabled(repeat: true) && MobilePickingShortageReconciliation::allowsRole($user)) {
                    $capabilities[] = ['key' => MobilePickingShortageReconciliation::REPEAT_CAPABILITY, 'scopes' => $shortagePairs] + $scope;
                }
            }
            if ($this->putaway->enabled() && ($pairs = $this->putawayReadingScopes($user)) !== []) {
                $capabilities[] = ['key' => 'putaway.read', 'scopes' => $pairs] + $scope;
                if (config('mobile.putaway_confirm') === true && $user->hasRole(Role::ALMACEN)) {
                    $capabilities[] = ['key' => 'putaway.confirm', 'scopes' => $pairs] + $scope;
                }
            }
        }

        return $capabilities;
    }

    private function packingWriteScopes(User $actor, ?string $receiptOperation): array
    {
        return $this->exactScopePairs($this->documentScopes($actor)->where(fn (Builder $scopes) => $scopes
            ->whereExists(fn ($profile) => $profile->selectRaw('1')->from('packing_profiles')->where('enabled', true)
                ->whereColumn('client_id', 'operational_task_scopes.client_id')
                ->whereColumn('warehouse_id', 'operational_task_scopes.warehouse_id'))
            ->orWhereExists($receiptOperation !== null
                ? fn ($history) => $history->selectRaw('1')->from('mobile_operation_receipts as receipt')
                    ->whereColumn('receipt.client_id', 'operational_task_scopes.client_id')
                    ->whereColumn('receipt.warehouse_id', 'operational_task_scopes.warehouse_id')
                    ->where('receipt.actor_id', $actor->id)->where('receipt.operation', $receiptOperation)
                    ->whereNotNull('receipt.completed_at')
                : fn ($history) => $history->selectRaw('1')->from('packing_jobs as packing')
                    ->join('packing_parcels as parcel', 'parcel.packing_job_id', '=', 'packing.id')
                    ->join('audit_logs as receipt', 'receipt.correlation_id', '=', 'parcel.operation_key')
                    ->whereColumn('packing.client_id', 'operational_task_scopes.client_id')
                    ->whereColumn('packing.warehouse_id', 'operational_task_scopes.warehouse_id')
                    ->where('parcel.user_id', $actor->id)->where('receipt.user_id', $actor->id)
                    ->where('receipt.event', MobilePackingParcels::EVENT)->where('receipt.source', 'mobile'))));
    }

    private function quarantineReleaseScopes(User $actor): array
    {
        $held = $this->receiptQuarantines->heldCases($actor, $this->visibleReceipts($actor))
            ->whereColumn('holds.client_id', 'operational_task_scopes.client_id')
            ->whereColumn('holds.warehouse_id', 'operational_task_scopes.warehouse_id');

        return $this->exactScopePairs($this->documentScopes($actor)->where(fn (Builder $pairs) => $pairs
            ->whereExists($held)
            ->orWhereExists(fn ($proof) => $proof->selectRaw('1')->from('mobile_operation_receipts as proof')
                ->whereColumn('proof.client_id', 'operational_task_scopes.client_id')
                ->whereColumn('proof.warehouse_id', 'operational_task_scopes.warehouse_id')
                ->where('proof.actor_id', $actor->id)->where('proof.operation', MobileReceiptQuarantineRelease::OPERATION)
                ->whereNotNull('proof.completed_at')->whereNotNull('proof.inventory_movement_id'))));
    }

    private function exactScopePairs(Builder $scopes): array
    {
        return $scopes
            ->select(['client_id', 'warehouse_id'])
            ->addSelect([
                'client_name' => Client::query()->select('name')->whereColumn('id', 'operational_task_scopes.client_id'),
                'warehouse_name' => Warehouse::query()->select('name')->whereColumn('id', 'operational_task_scopes.warehouse_id'),
            ])->orderBy('client_id')->orderBy('warehouse_id')->limit(100)->get()
            ->map(fn (OperationalTaskScope $scope): array => [
                'clientId' => (string) $scope->client_id, 'clientName' => $scope->client_name,
                'warehouseId' => (string) $scope->warehouse_id, 'warehouseName' => $scope->warehouse_name,
            ])->all();
    }

    private function putawayReadingScopes(User $actor): array
    {
        return $this->putaway->openWarehouses()->whereHas('client', fn (Builder $clients) => $clients->where('active', true))
            ->when(! $this->globalExecutive($actor), fn (Builder $warehouses) => $warehouses->whereIn('warehouses.id',
                $this->documentScopes($actor)->whereColumn('operational_task_scopes.client_id', 'warehouses.client_id')
                    ->select('warehouse_id')))
            ->with('client:id,name')->orderBy('warehouses.client_id')->orderBy('warehouses.id')
            ->limit(100)->get(['warehouses.id', 'warehouses.client_id', 'warehouses.name'])
            ->map(fn (Warehouse $warehouse): array => [
                'clientId' => (string) $warehouse->client_id,
                'clientName' => $warehouse->client->name,
                'warehouseId' => (string) $warehouse->id,
                'warehouseName' => $warehouse->name,
            ])->all();
    }

    public function canReadDocuments(User $user): bool
    {
        if (! $user->active || $user->portal_permissions !== null) {
            return false;
        }

        return $this->portalOwner($user) || $this->hasOperationalScope($user);
    }

    public function portalOwner(User $user): bool
    {
        return $user->active && $user->hasRole(Role::CLIENTE) && $user->portal_permissions === null
            && $user->client?->active === true;
    }

    public function portalOrderCancellationEnabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.portal_order_cancellation') === true;
    }

    public function canCancelPortalOrders(User $user): bool
    {
        return $this->portalOrderCancellationEnabled() && $this->portalOwner($user)
            && RestrictPortalDelegates::allowsRoute($user, 'merchandise-requests.cancel');
    }

    public function globalExecutive(User $user): bool
    {
        return $user->active && $user->isSuperAdmin() && $user->client_id === null && $user->portal_permissions === null;
    }

    public function canReadExecutive(User $user): bool
    {
        return $this->globalExecutive($user)
            || ($user->canAccessRole(Role::ADMINISTRACION) && $this->hasOperationalScope($user));
    }

    public function shiftBoardEnabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.executive_shift_board') === true;
    }

    public function canReadShiftBoard(User $user): bool
    {
        return $this->shiftBoardEnabled() && $this->canAccessShiftBoard($user);
    }

    public function shiftBoardProposalsEnabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.executive_shift_board_proposals') === true;
    }

    public function canReadShiftBoardProposals(User $user): bool
    {
        return $this->shiftBoardProposalsEnabled() && $this->canAccessShiftBoard($user);
    }

    private function canAccessShiftBoard(User $user): bool
    {
        return $user->active && $user->portal_permissions === null && $user->canAccessRole(Role::ADMINISTRACION);
    }

    public function allowsShiftBoardPair(User $user, int $clientId, int $warehouseId): bool
    {
        return $this->documentScopes($user)->where('client_id', $clientId)->where('warehouse_id', $warehouseId)
            ->sharedLock()->first(['id']) !== null;
    }

    public function dailyOperationsEnabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.executive_daily_operations') === true;
    }

    public function canReadClientDirectory(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.executive_client_directory') === true
            && $this->canReadExecutive($user);
    }

    /** @return Builder<Client> */
    public function clientDirectory(User $user): Builder
    {
        abort_unless($this->canReadClientDirectory($user), 403);

        return Client::query()->where('clients.active', true)
            ->when(! $this->globalExecutive($user), fn (Builder $clients) => $clients
                ->whereIn('clients.id', $this->documentScopes($user)->select('operational_task_scopes.client_id')));
    }

    public function canReadPortalCaseAttachments(User $user): bool
    {
        return config('mobile.portal_case_attachments_read') === true && $this->canReadPortalCases($user);
    }

    public function canReadPortalCaseNotices(User $user): bool
    {
        return config('mobile.portal_case_notices_read') === true && $this->canReadPortalCases($user);
    }

    public function canReadPortalCases(User $user): bool
    {
        return config('mobile.portal_cases_read') === true
            && EnsureClientPortalAccess::allows($user)
            && EnsureClientPortalSelfService::allowsClient($user->client)
            && RestrictPortalDelegates::allowsRoute($user, 'client-portal.cases.index')
            && RestrictPortalDelegates::allowsRoute($user, 'client-portal.cases.show');
    }

    public function adminPortalCaseReadingEnabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.admin_portal_cases_read') === true
            && EnsureClientPortalSelfService::enabled();
    }

    public function canReadAdminPortalCases(User $user): bool
    {
        return $user->active && $user->hasRole(Role::ADMINISTRACION) && $user->portal_permissions === null;
    }

    /** @return Builder<Client> */
    public function adminPortalCaseClients(User $user): Builder
    {
        return Client::query()
            ->whereIn('id', $this->documentScopes($user)->select('client_id'))
            ->when(EnsureClientPortalSelfService::pilotMode(), fn (Builder $clients) => $clients
                ->where('portal_self_service_pilot_enabled', true));
    }

    /** The caller already locks the actor. Hold the matching client and one live scope until commit. */
    public function lockAdminPortalCaseClient(User $user, string $clientId): Client
    {
        $client = $this->adminPortalCaseClients($user)->sharedLock()->findOrFail($clientId, ['id']);
        abort_unless((string) $client->id === $clientId, 404);
        $scope = $this->documentScopes($user)->where('client_id', $client->id)->orderBy('id')
            ->sharedLock()->firstOrFail(['warehouse_id']);
        Warehouse::query()->whereKey($scope->warehouse_id)->where('active', true)
            ->where(fn (Builder $query) => $query->whereNull('client_id')->orWhere('client_id', $client->id))
            ->sharedLock()->firstOrFail(['id']);

        return $client;
    }

    public function canReplyToPortalCases(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.portal_case_reply') === true
            && EnsureClientPortalAccess::allows($user)
            && EnsureClientPortalSelfService::allowsClient($user->client)
            && RestrictPortalDelegates::allowsRoute($user, 'client-portal.cases.reply');
    }

    public function canOpenPortalIncidentCase(User $user): bool
    {
        return config('mobile.portal_incident_cases') === true
            && EnsureClientPortalAccess::allows($user)
            && EnsureClientPortalSelfService::allowsClient($user->client)
            && RestrictPortalDelegates::allowsRoute($user, 'client-portal.cases.store');
    }

    public function portalCaseOpeningEnabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.portal_case_opening') === true
            && config('mobile.portal_cases_read') === true;
    }

    public function canOpenPortalGeneralCase(User $user): bool
    {
        return $this->portalCaseOpeningEnabled() && $this->canReadPortalCases($user)
            && RestrictPortalDelegates::allowsRoute($user, 'client-portal.cases.store');
    }

    public function hasPortalReturnsPermission(User $user): bool
    {
        return EnsureClientPortalAccess::allows($user)
            && RestrictPortalDelegates::allowsRoute($user, 'client-portal.returns.index');
    }

    public function hasPortalReturnDetailPermission(User $user): bool
    {
        return EnsureClientPortalAccess::allows($user)
            && RestrictPortalDelegates::allowsRoute($user, 'client-portal.returns.show');
    }

    public function portalReturnRequestsEnabled(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.portal_return_requests') === true
            && EnsureClientPortalSelfService::allowsReturns($user->client);
    }

    public function canReadReceiptDetail(User $user): bool
    {
        return $this->portalOwner($user) || $this->canReadExecutive($user);
    }

    public function portalBookingNoticesEnabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.portal_booking_notices_read') === true;
    }

    public function canReadPortalBookingNotices(User $user): bool
    {
        return $this->portalBookingNoticesEnabled() && $this->portalOwner($user) && $this->canReadBookings($user);
    }

    public function canReadBookings(User $user): bool
    {
        return $this->portalOwner($user) || $this->canReadExecutive($user);
    }

    public function packingBarcodePreviewEnabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.packing_read') === true
            && config('mobile.packing_labels_read') === true && config('mobile.packing_barcode_preview') === true;
    }

    public function canReadPacking(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.packing_read') === true
            && $this->hasOperationalScope($user);
    }

    public function hasOperationalScope(User $user): bool
    {
        return $user->active && $user->portal_permissions === null && $user->canAccessRole(Role::ALMACEN)
            && ($this->globalExecutive($user) || $this->documentScopes($user)->exists());
    }

    public function canReleaseReceiptQuarantine(User $user): bool
    {
        return $this->receiptQuarantines->enabled() && config('mobile.receipt_quarantine_release') === true
            && $user->hasRole(Role::ADMINISTRACION) && $this->hasOperationalScope($user);
    }

    public function canAssignReceiptTasks(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.task_supervisor_assignment') === true
            && $user->canAccessRole(Role::ADMINISTRACION) && $this->hasOperationalScope($user);
    }

    public function canCreateReceiptTasks(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.task_supervisor_creation') === true
            && $user->canAccessRole(Role::ADMINISTRACION) && $this->hasOperationalScope($user);
    }

    public function canSubmitPortalBookings(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.portal_booking_submission') === true
            && $this->portalOwner($user);
    }

    public function canCancelPortalBookings(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.portal_booking_cancellation') === true
            && $this->portalOwner($user);
    }

    public function canApproveBookings(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.booking_approval') === true
            && $user->canAccessRole(Role::ADMINISTRACION) && $this->hasOperationalScope($user) && $this->canReadBookings($user);
    }

    public function canPlanBookings(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.booking_planning') === true
            && $user->canAccessRole(Role::ADMINISTRACION) && $this->hasOperationalScope($user) && $this->canReadBookings($user);
    }

    public function canRejectBookings(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.booking_rejection') === true
            && $user->canAccessRole(Role::ADMINISTRACION) && $this->hasOperationalScope($user) && $this->canReadBookings($user);
    }

    public function canOperateBookings(User $user): bool
    {
        return MobileBookingOperations::enabled() && $user->active && $user->portal_permissions === null && $user->hasRole(Role::ALMACEN);
    }

    /** @return Builder<OperationalTaskScope> */
    public function bookingApprovalScopes(User $user): Builder
    {
        return $this->documentScopes($user);
    }

    public function canReassignReceiptTasks(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.task_supervisor_reassignment') === true
            && $user->canAccessRole(Role::ADMINISTRACION) && $this->hasOperationalScope($user);
    }

    public function canAuthorizeReturns(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.return_authorization') === true
            && $user->canAccessRole(Role::ADMINISTRACION) && $this->hasOperationalScope($user);
    }

    public function canDeclineReturns(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.return_decline') === true
            && $user->canAccessRole(Role::ADMINISTRACION) && $this->hasOperationalScope($user);
    }

    public function canRecordPortalReturnArrival(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.return_arrival') === true
            && $user->hasRole(Role::ALMACEN) && $this->hasOperationalScope($user);
    }

    public function canRecordPortalReturnDecision(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.portal_return_decision') === true
            && $this->portalOwner($user) && $this->hasPortalReturnDetailPermission($user)
            && EnsureClientPortalSelfService::allowsReturns($user->client);
    }

    public function canRecordPortalReturnReceiving(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.return_receiving') === true
            && $user->hasRole(Role::ALMACEN) && $this->hasOperationalScope($user);
    }

    public function canRecordPortalReturnInspection(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.return_inspection') === true
            && $user->hasRole(Role::ALMACEN) && $this->hasOperationalScope($user);
    }

    public function canRecordPortalReturnInspectionEvidence(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.return_inspection_evidence') === true
            && $user->hasRole(Role::ALMACEN) && $this->hasOperationalScope($user);
    }

    public function canReinspectHeldReturns(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.return_reinspection') === true
            && $user->hasRole(Role::ALMACEN) && $this->hasOperationalScope($user);
    }

    public function canReadReturnEvidence(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.return_evidence_read') === true
            && $this->hasOperationalScope($user);
    }

    public function canReleasePortalReturnHold(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.return_held_release') === true
            && $this->canManagePortalReturnDispositions($user);
    }

    public function canManagePortalReturnDispositions(User $user): bool
    {
        return $user->canAccessRole(Role::ADMINISTRACION) && $this->hasOperationalScope($user);
    }

    public function canClosePortalReturns(User $user): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.return_closure') === true
            && $user->canAccessRole(Role::ADMINISTRACION) && $this->hasOperationalScope($user);
    }

    /** @return Builder<OperationalTaskScope> */
    public function portalReturnIntakeScopes(User $user): Builder
    {
        return $this->documentScopes($user);
    }

    public function allowsReceiptTaskScope(User $user, int $clientId, int $warehouseId, bool $lock = false): bool
    {
        return $this->documentScopes($user)->where('client_id', $clientId)->where('warehouse_id', $warehouseId)
            ->when($lock, fn (Builder $scope) => $scope->lockForUpdate())->first(['id']) !== null;
    }

    public function inboundAlertPreferencesEnabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.inbound_alert_preferences') === true
            && config('mobile.inbound_inbox') === true;
    }

    public function canRelocateStock(User $user): bool
    {
        return app()->environment('local', 'testing') && config('mobile.relocations_enabled') === true
            && $this->hasOperationalScope($user);
    }

    public function canReadBlindCounts(User $user): bool
    {
        return config('mobile.blind_counts') === true && $user->hasRole(Role::ALMACEN)
            && $this->hasOperationalScope($user);
    }

    public function canCaptureBlindCounts(User $user): bool
    {
        return config('mobile.blind_capture') === true && $this->canReadBlindCounts($user);
    }

    public function firstOperationalScope(User $user): ?OperationalTaskScope
    {
        return $this->documentScopes($user)->orderBy('client_id')->orderBy('warehouse_id')->first();
    }

    public function visibleReceiptDocuments(User $user): Builder
    {
        return $this->visibleReceipts($user)->whereNotNull('document_path')
            ->whereIn('document_mime', ['application/pdf', 'text/plain']);
    }

    public function visibleReceipts(User $user): Builder
    {
        if ($user->hasRole(Role::CLIENTE)) {
            $query = GoodsReceipt::query()->where('client_id', $user->client_id)->whereNotNull('document_path')->where('document_path', '<>', '');
        } else {
            // Conserva la política de avisos de entrada. Las entradas heredadas de un
            // operario requieren que todas sus líneas correspondan a una nave autorizada.
            $query = $this->notices->visibleReceipts($user);
            if ($user->client_id !== null) {
                $query->where('client_id', $user->client_id);
            }
            if (! $this->globalExecutive($user)) {
                $warehouses = $this->documentScopes($user)->select('warehouse_id')
                    ->whereColumn('operational_task_scopes.client_id', 'goods_receipts.client_id');
                $query->whereIn('client_id', $this->documentScopes($user)->select('client_id'))
                    ->where(fn (Builder $receipts) => $receipts->whereNotNull('inbound_notice_id')
                        ->orWhere(fn (Builder $legacy) => $legacy->whereHas('lines')
                            ->whereDoesntHave('lines', fn (Builder $lines) => $lines
                                ->whereDoesntHave('location', fn (Builder $locations) => $locations->whereIn('warehouse_id', $warehouses)))));
            }
        }

        return $query->whereHas('client', fn (Builder $client) => $client->where('active', true))
            ->where(fn (Builder $receipts) => $receipts->whereNull('inbound_notice_id')
                ->orWhereHas('inboundNotice', fn (Builder $notice) => $notice
                    ->whereColumn('inbound_notices.client_id', 'goods_receipts.client_id')));
    }

    public function visibleReceiptLines(User $user, GoodsReceipt $receipt): HasMany
    {
        $clientId = $receipt->client_id;
        $warehouses = Warehouse::query()->select('warehouses.id')
            ->where(fn (Builder $warehouse) => $warehouse->whereNull('client_id')->orWhere('client_id', $clientId));
        if (! $this->portalOwner($user) && ! $this->globalExecutive($user)) {
            $warehouses->whereIn('warehouses.id', $this->documentScopes($user)->where('client_id', $clientId)->select('warehouse_id'));
        }

        return $receipt->lines()->with(['item' => fn (BelongsTo $item) => $item->where('client_id', $clientId)->select('id', 'sku', 'description')])
            ->where(fn (Builder $line) => $line->whereNull('item_id')
                ->orWhereHas('item', fn (Builder $item) => $item->where('client_id', $clientId)))
            ->where(fn (Builder $line) => $line->whereNull('location_id')
                ->orWhereHas('location', fn (Builder $location) => $location->whereIn('warehouse_id', $warehouses)))
            ->where(fn (Builder $line) => $line->whereNull('unlocated_warehouse_id')->orWhereIn('unlocated_warehouse_id', $warehouses));
    }

    private function documentScopes(User $user): Builder
    {
        return OperationalTaskScope::query()->where('user_id', $user->id)->where('enabled', true)
            ->when($user->client_id !== null, fn (Builder $scope) => $scope->where('client_id', $user->client_id))
            ->whereExists(fn ($clients) => $clients->selectRaw('1')->from('clients')->where('active', true)
                ->whereColumn('id', 'operational_task_scopes.client_id'))
            ->whereExists(fn ($warehouses) => $warehouses->selectRaw('1')->from('warehouses')->where('active', true)
                ->whereColumn('id', 'operational_task_scopes.warehouse_id')
                ->where(fn ($allowed) => $allowed->whereNull('client_id')
                    ->orWhereColumn('client_id', 'operational_task_scopes.client_id')));
    }
}
