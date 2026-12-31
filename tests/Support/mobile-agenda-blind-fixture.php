<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Support\Mobile\MobileLabBoundary;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\MobileAgendaBlindFixture;
use Tests\Support\MobileBookingApprovalAuditException;
use Tests\Support\MobileBookingApprovalFixture;
use Tests\Support\MobileBookingPlanningAuditException;
use Tests\Support\MobileBookingPlanningFixture;
use Tests\Support\MobileBookingSubmissionAuditException;
use Tests\Support\MobileBookingSubmissionFixture;
use Tests\Support\MobileCountDiscrepancyLabFixture;
use Tests\Support\MobileDispatchLoadingLabFixture;
use Tests\Support\MobileGuidedReceiptAuditException;
use Tests\Support\MobileGuidedReceiptFixture;
use Tests\Support\MobileInventoryMovementHistoryLabFixture;
use Tests\Support\MobilePackingAuditFixture;
use Tests\Support\MobilePackingAuditFixtureException;
use Tests\Support\MobilePackingFromPickingFixture;
use Tests\Support\MobilePackingHandoffAuditException;
use Tests\Support\MobilePackingHandoffFixture;
use Tests\Support\MobilePackingLabelsAuditException;
use Tests\Support\MobilePackingLabelsFixture;
use Tests\Support\MobilePackingLabFixture;
use Tests\Support\MobilePackingMixedAuditException;
use Tests\Support\MobilePackingReopenAuditException;
use Tests\Support\MobilePackingReopenFixture;
use Tests\Support\MobilePackingVoidAuditException;
use Tests\Support\MobilePackingVoidFixture;
use Tests\Support\MobilePickingLabFixture;
use Tests\Support\MobilePickingShortageReviewFixture;
use Tests\Support\MobilePutawayWindowFixture;
use Tests\Support\MobileReceiptQuarantineFixture;
use Tests\Support\MobileReceiptQuarantineReleaseAuditException;
use Tests\Support\MobileReceiptQuarantineReleaseFixture;
use Tests\Support\MobileReturnClosureFixture;
use Tests\Support\MobileReturnEvidenceReadFixture;
use Tests\Support\MobileReturnHoldFixture;
use Tests\Support\MobileReturnHeldReleaseFixture;
use Tests\Support\MobileReturnReinspectionFixture;
use Tests\Support\MobileReturnReintegrationStockFixture;
use Tests\Support\MobileReturnRejectionFixture;
use Tests\Support\MobileSupervisorReturnAuthorizationAuditException;
use Tests\Support\MobileSupervisorReturnAuthorizationFixture;
use Tests\Support\MobileReceiptCheckCompletionFixture;
use Tests\Support\MobileReceiptCheckIncidentResolutionFixture;
use Tests\Support\MobileReceiptCheckLifecycleFixture;
use Tests\Support\MobileReceiptCheckResumeFixture;
use Tests\Support\MobileReceiptTaskCreationAuditException;
use Tests\Support\MobileReceiptTaskCreationFixture;
use Tests\Support\MobileSupervisorTaskAssignmentAuditException;
use Tests\Support\MobileSupervisorTaskAssignmentFixture;

$repository = getenv('WMS_MOBILE_BACKEND');
$cohort = getenv('WMS_MOBILE_GROUP_COHORT');
$server = getenv('WMS_MOBILE_GROUP_ISOLATED_UUID');
$action = $argv[1] ?? '';
if (! is_string($repository) || ! is_string($cohort) || ! preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort)
    || ! is_string($server) || ! preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $server)
    || ! in_array($action, ['seed', 'audit', 'close', 'deliver-booking-approval', 'deliver-booking-rejection', 'deliver-booking-cancellation'], true)
    || getenv('MAIL_MAILER') !== 'array' || getenv('BREVO_ENABLED') !== 'false'
    || getenv('GOOGLE_CALENDAR_ENABLED') !== 'false' || getenv('OPENAI_API_KEY') !== '') {
    exit(64);
}

try {
    require $repository.'/vendor/autoload.php';
    $app = require $repository.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    if (config('mobile.variant') !== 'grouped' || config('google-calendar.enabled') !== false || ! MobileLabBoundary::hasMarkedSchema()
        || ! hash_equals(strtolower($server), strtolower((string) DB::scalar('SELECT @@server_uuid')))) {
        exit(65);
    }

    $fixture = new MobileAgendaBlindFixture($cohort);
    $bookingPlanning = getenv('WMS_MOBILE_GROUP_BOOKING_PLANNING') === 'true' ? new MobileBookingPlanningFixture($cohort) : null;
    $browserBookingPlanning = $bookingPlanning !== null && getenv('WMS_MOBILE_GROUP_BOOKING_PLANNING_BROWSER') === 'true';
    $bookingSubmission = getenv('WMS_MOBILE_GROUP_BOOKING_SUBMISSION') === 'true' ? new MobileBookingSubmissionFixture($cohort) : null;
    $browserBookingSubmission = $bookingSubmission !== null && getenv('WMS_MOBILE_GROUP_BOOKING_SUBMISSION_BROWSER') === 'true';
    $bookingModes = array_keys(array_filter([
        'approval' => getenv('WMS_MOBILE_GROUP_BOOKING_APPROVAL') === 'true',
        'rejection' => getenv('WMS_MOBILE_GROUP_BOOKING_REJECTION') === 'true',
        'cancellation' => getenv('WMS_MOBILE_GROUP_BOOKING_CANCELLATION') === 'true',
    ]));
    if (count($bookingModes) > 1 || ($bookingSubmission !== null && ($bookingModes !== []
        || config('mobile.portal_booking_submission') !== true || ! $bookingSubmission->usesDedicatedQueue()))
        || ($bookingPlanning !== null && ($bookingModes !== [] || $bookingSubmission !== null
            || config('mobile.booking_planning') !== true || ! $bookingPlanning->usesDedicatedQueue()))) {
        exit(65);
    }
    $bookingDecision = $bookingModes[0] ?? null;
    $bookingApproval = $bookingDecision === null ? null : new MobileBookingApprovalFixture($cohort, $bookingDecision);
    $browserBookingApproval = $bookingApproval !== null && getenv('WMS_MOBILE_GROUP_BOOKING_APPROVAL_BROWSER') === 'true';
    if ($bookingApproval !== null) {
        $flag = $bookingDecision === 'cancellation' ? 'mobile.portal_booking_cancellation' : 'mobile.booking_'.$bookingDecision;
        if (config($flag) !== true || ! $bookingApproval->usesDedicatedQueue()) {
            exit(65);
        }
    }
    if (str_starts_with($action, 'deliver-booking-')) {
        if (! $browserBookingApproval || $action !== 'deliver-booking-'.$bookingDecision) {
            exit(65);
        }
        echo json_encode($bookingApproval->deliverDecision(), JSON_THROW_ON_ERROR), PHP_EOL;
        exit;
    }
    $supervisorReturnRequested = getenv('WMS_MOBILE_GROUP_SUPERVISOR_RETURN_AUTHORIZATION') === 'true';
    $returnDeclineRequested = getenv('WMS_MOBILE_GROUP_RETURN_DECLINE') === 'true';
    $returnArrivalRequested = getenv('WMS_MOBILE_GROUP_RETURN_ARRIVAL') === 'true';
    $returnReceivingRequested = getenv('WMS_MOBILE_GROUP_RETURN_RECEIVING') === 'true';
    $returnInspectionRequested = getenv('WMS_MOBILE_GROUP_RETURN_INSPECTION') === 'true';
    $returnInspectionEvidenceRequested = getenv('WMS_MOBILE_GROUP_RETURN_INSPECTION_EVIDENCE') === 'true';
    $returnReintegrationRequested = getenv('WMS_MOBILE_GROUP_RETURN_REINTEGRATION') === 'true';
    $returnClosureRequested = getenv('WMS_MOBILE_GROUP_RETURN_CLOSURE') === 'true';
    $returnRejectionRequested = getenv('WMS_MOBILE_GROUP_RETURN_REJECTION') === 'true';
    $returnHoldRequested = getenv('WMS_MOBILE_GROUP_RETURN_HOLD') === 'true';
    $returnHeldReleaseRequested = getenv('WMS_MOBILE_GROUP_RETURN_HELD_RELEASE') === 'true';
    $returnEvidenceReadRequested = getenv('WMS_MOBILE_GROUP_RETURN_EVIDENCE_READ') === 'true';
    $returnReinspectionRequested = getenv('WMS_MOBILE_GROUP_RETURN_REINSPECTION') === 'true';
    $portalDecisionRequested = getenv('WMS_MOBILE_GROUP_PORTAL_RETURN_DECISION') === 'true';
    $returnModes = array_filter([
        'authorize' => $supervisorReturnRequested, 'arrive' => $returnArrivalRequested, 'decline' => $returnDeclineRequested,
        'receive' => $returnReceivingRequested, 'inspect' => $returnInspectionRequested,
        'inspect_evidence' => $returnInspectionEvidenceRequested,
        'client_decision' => $portalDecisionRequested, 'decide' => $returnReintegrationRequested, 'close' => $returnClosureRequested,
        'reject' => $returnRejectionRequested, 'hold' => $returnHoldRequested, 'evidence_read' => $returnEvidenceReadRequested,
        'reinspect' => $returnReinspectionRequested, 'release_hold' => $returnHeldReleaseRequested,
    ]);
    if (count($returnModes) > 1 || ($supervisorReturnRequested && config('mobile.return_authorization') !== true)
        || ($returnDeclineRequested && config('mobile.return_decline') !== true)
        || ($returnArrivalRequested && config('mobile.return_arrival') !== true) || ($returnReceivingRequested && config('mobile.return_receiving') !== true)
        || ($returnInspectionRequested && config('mobile.return_inspection') !== true)
        || ($returnInspectionEvidenceRequested && config('mobile.return_inspection_evidence') !== true)
        || ($returnReintegrationRequested && (config('mobile.return_reintegration') !== true || ! (new MobileReturnReintegrationStockFixture($cohort))->usesDedicatedQueue()))
        || ($returnClosureRequested && config('mobile.return_closure') !== true)
        || ($returnRejectionRequested && config('mobile.return_rejection') !== true)
        || ($returnHoldRequested && (config('mobile.return_hold') !== true || ! (new MobileReturnReintegrationStockFixture($cohort, hold: true))->usesDedicatedQueue()))
        || ($returnHeldReleaseRequested && (config('mobile.return_held_release') !== true || ! (new MobileReturnHeldReleaseFixture($cohort))->usesDedicatedQueue()))
        || ($returnEvidenceReadRequested && (config('mobile.return_evidence_read') !== true || config('mobile.return_hold') !== true))
        || ($returnReinspectionRequested && (config('mobile.return_reinspection') !== true || config('mobile.return_evidence_read') !== true
            || ! (new MobileReturnReinspectionFixture($cohort))->usesDedicatedQueue()))
        || ($portalDecisionRequested && config('mobile.portal_return_decision') !== true)
        || ($returnModes !== [] && (! EnsureClientPortalSelfService::enabled() || EnsureClientPortalSelfService::pilotMode()))) {
        exit(65);
    }
    $returnAction = array_key_first($returnModes);
    $supervisorReturn = match ($returnAction) {
        'close' => new MobileReturnClosureFixture($cohort),
        'reject' => new MobileReturnRejectionFixture($cohort),
        'hold' => new MobileReturnHoldFixture($cohort),
        'evidence_read' => new MobileReturnEvidenceReadFixture($cohort),
        'reinspect' => new MobileReturnReinspectionFixture($cohort),
        'release_hold' => new MobileReturnHeldReleaseFixture($cohort),
        null => null,
        default => new MobileSupervisorReturnAuthorizationFixture($cohort, action: $returnAction),
    };
    $browserSupervisorReturn = $supervisorReturn !== null && getenv('WMS_MOBILE_GROUP_SUPERVISOR_RETURN_AUTHORIZATION_BROWSER') === 'true';
    $countDiscrepancies = config('mobile.inventory_count_discrepancies') === true ? new MobileCountDiscrepancyLabFixture($cohort) : null;
    $countDiscrepancySnapshot = (string) getenv('WMS_MOBILE_GROUP_COUNT_DISCREPANCY_SNAPSHOT');
    $guidedReceipt = config('mobile.guided_receipts') === true && config('wms.pda_guided_receipts') === true
        && getenv('WMS_MOBILE_GROUP_GUIDED_RECEIPT') === 'true' ? new MobileGuidedReceiptFixture($cohort) : null;
    $browserGuidedReceipt = $guidedReceipt !== null && getenv('WMS_MOBILE_GROUP_GUIDED_RECEIPT_BROWSER') === 'true';
    $guidedPalletReceipt = config('mobile.guided_receipts') === true && config('wms.pda_guided_receipts') === true
        && config('mobile.guided_receipt_pallets') === true && getenv('WMS_MOBILE_GROUP_GUIDED_PALLET_RECEIPT') === 'true'
        ? new MobileGuidedReceiptFixture($cohort, pallets: true) : null;
    $browserGuidedPalletReceipt = $guidedPalletReceipt !== null && getenv('WMS_MOBILE_GROUP_GUIDED_PALLET_RECEIPT_BROWSER') === 'true';
    $receiptTaskCreationRequested = getenv('WMS_MOBILE_GROUP_RECEIPT_TASK_CREATION') === 'true';
    if ($receiptTaskCreationRequested && (config('mobile.task_supervisor_creation') !== true || $guidedReceipt !== null || $guidedPalletReceipt !== null)) {
        exit(65);
    }
    $receiptTaskCreation = $receiptTaskCreationRequested ? new MobileReceiptTaskCreationFixture($cohort) : null;
    $browserReceiptTaskCreation = $receiptTaskCreation !== null && getenv('WMS_MOBILE_GROUP_RECEIPT_TASK_CREATION_BROWSER') === 'true';
    $receiptCheckCompletionRequested = getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_COMPLETION') === 'true';
    if ($receiptCheckCompletionRequested && (config('mobile.receipt_check_completion') !== true || $receiptTaskCreationRequested || $guidedReceipt !== null || $guidedPalletReceipt !== null)) {
        exit(65);
    }
    $receiptCheckCompletion = $receiptCheckCompletionRequested ? new MobileReceiptCheckCompletionFixture($cohort) : null;
    $browserReceiptCheckCompletion = $receiptCheckCompletion !== null && getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_COMPLETION_BROWSER') === 'true';
    $receiptCheckReleaseRequested = getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_RELEASE') === 'true';
    if ($receiptCheckReleaseRequested && (config('mobile.receipt_check_release') !== true || $receiptCheckCompletionRequested
        || $receiptTaskCreationRequested || $guidedReceipt !== null || $guidedPalletReceipt !== null)) {
        exit(65);
    }
    $receiptCheckRelease = $receiptCheckReleaseRequested ? new MobileReceiptCheckCompletionFixture($cohort, release: true) : null;
    $browserReceiptCheckRelease = $receiptCheckRelease !== null && getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_RELEASE_BROWSER') === 'true';
    $receiptCheckIncidentRequested = getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_INCIDENT') === 'true';
    $receiptCheckDocumentRequested = getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_DOCUMENT') === 'true';
    if ($receiptCheckIncidentRequested && (config('mobile.receipt_check_incident') !== true || $receiptCheckCompletionRequested
        || $receiptCheckReleaseRequested || $receiptTaskCreationRequested || $guidedReceipt !== null || $guidedPalletReceipt !== null
        || $receiptCheckDocumentRequested)) {
        exit(65);
    }
    $receiptCheckIncident = $receiptCheckIncidentRequested ? new MobileReceiptCheckCompletionFixture($cohort, incident: true) : null;
    $browserReceiptCheckIncident = $receiptCheckIncident !== null && getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_INCIDENT_BROWSER') === 'true';
    if ($receiptCheckDocumentRequested && (config('mobile.receipt_check_document') !== true || config('mobile.receipt_check_completion') !== true
        || $receiptCheckCompletionRequested || $receiptCheckReleaseRequested || $receiptTaskCreationRequested || $guidedReceipt !== null || $guidedPalletReceipt !== null)) {
        exit(65);
    }
    $receiptCheckDocument = $receiptCheckDocumentRequested ? new MobileReceiptCheckCompletionFixture($cohort, document: true) : null;
    $browserReceiptCheckDocument = $receiptCheckDocument !== null && getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_DOCUMENT_BROWSER') === 'true';
    $receiptCheckResolutionRequested = getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_INCIDENT_RESOLUTION') === 'true';
    if ($receiptCheckResolutionRequested && (config('mobile.receipt_check_incident_resolution') !== true
        || $receiptCheckIncidentRequested || $receiptCheckDocumentRequested || $receiptCheckCompletionRequested
        || $receiptCheckReleaseRequested || $receiptTaskCreationRequested || $guidedReceipt !== null || $guidedPalletReceipt !== null)) {
        exit(65);
    }
    $receiptCheckResolution = $receiptCheckResolutionRequested ? new MobileReceiptCheckIncidentResolutionFixture($cohort) : null;
    $browserReceiptCheckResolution = $receiptCheckResolution !== null && getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_INCIDENT_RESOLUTION_BROWSER') === 'true';
    $receiptCheckResumeRequested = getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_RESUME') === 'true';
    if ($receiptCheckResumeRequested && (config('mobile.receipt_check_resume') !== true
        || $receiptCheckResolutionRequested || $receiptCheckIncidentRequested || $receiptCheckDocumentRequested || $receiptCheckCompletionRequested
        || $receiptCheckReleaseRequested || $receiptTaskCreationRequested || $guidedReceipt !== null || $guidedPalletReceipt !== null)) {
        exit(65);
    }
    $receiptCheckResume = $receiptCheckResumeRequested ? new MobileReceiptCheckResumeFixture($cohort) : null;
    $browserReceiptCheckResume = $receiptCheckResume !== null && getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_RESUME_BROWSER') === 'true';
    $receiptCheckLifecycleRequested = getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_LIFECYCLE') === 'true';
    if ($receiptCheckLifecycleRequested && (config('mobile.task_supervisor_creation') !== true || config('mobile.receipt_check_resume') !== true
        || config('mobile.receipt_check_incident') !== true || config('mobile.receipt_check_incident_resolution') !== true
        || config('mobile.receipt_check_document') !== true || config('mobile.receipt_check_completion') !== true
        || $receiptCheckResolutionRequested || $receiptCheckIncidentRequested || $receiptCheckDocumentRequested || $receiptCheckCompletionRequested
        || $receiptCheckResumeRequested || $receiptCheckReleaseRequested || $receiptTaskCreationRequested
        || $guidedReceipt !== null || $guidedPalletReceipt !== null)) {
        exit(65);
    }
    $receiptCheckLifecycle = $receiptCheckLifecycleRequested ? new MobileReceiptCheckLifecycleFixture($cohort) : null;
    $browserReceiptCheckLifecycle = $receiptCheckLifecycle !== null && getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_LIFECYCLE_BROWSER') === 'true';
    $supervisorAssignmentRequested = getenv('WMS_MOBILE_GROUP_SUPERVISOR_TASK_ASSIGNMENT') === 'true';
    $supervisorReassignmentRequested = getenv('WMS_MOBILE_GROUP_SUPERVISOR_TASK_REASSIGNMENT') === 'true';
    if (($supervisorAssignmentRequested && config('mobile.task_supervisor_assignment') !== true)
        || ($supervisorReassignmentRequested && (config('mobile.task_supervisor_reassignment') !== true || $supervisorAssignmentRequested))
        || (($supervisorAssignmentRequested || $supervisorReassignmentRequested) && ($guidedReceipt !== null || $guidedPalletReceipt !== null))) {
        exit(65);
    }
    $supervisorAssignment = $supervisorAssignmentRequested || $supervisorReassignmentRequested
        ? new MobileSupervisorTaskAssignmentFixture($cohort, reassignment: $supervisorReassignmentRequested) : null;
    $browserSupervisorAssignment = $supervisorAssignment !== null && getenv('WMS_MOBILE_GROUP_SUPERVISOR_TASK_ASSIGNMENT_BROWSER') === 'true';
    $quarantineReleaseRequested = getenv('WMS_MOBILE_GROUP_RECEIPT_QUARANTINE_RELEASE') === 'true';
    if ($quarantineReleaseRequested && (config('mobile.receipt_quarantine_read') !== true || config('mobile.receipt_quarantine_release') !== true)) {
        exit(65);
    }
    $quarantineRelease = $quarantineReleaseRequested ? new MobileReceiptQuarantineReleaseFixture($cohort) : null;
    $browserQuarantineRelease = $quarantineReleaseRequested && getenv('WMS_MOBILE_GROUP_RECEIPT_QUARANTINE_RELEASE_BROWSER') === 'true';
    $receiptQuarantine = ! $quarantineReleaseRequested && config('mobile.receipt_quarantine_read') === true
        ? new MobileReceiptQuarantineFixture($cohort) : null;
    $receiptQuarantineSnapshot = (string) getenv('WMS_MOBILE_GROUP_RECEIPT_QUARANTINE_SNAPSHOT');
    $dispatchLoading = config('mobile.dispatch_loading_read') === true ? new MobileDispatchLoadingLabFixture($cohort) : null;
    $inventoryHistory = config('mobile.inventory_movement_history') === true ? new MobileInventoryMovementHistoryLabFixture($cohort) : null;
    $picking = getenv('WMS_MOBILE_GROUP_PICKING') === 'true' ? new MobilePickingLabFixture($cohort) : null;
    $execution = config('mobile.picking_confirm') === true && getenv('WMS_MOBILE_GROUP_PICKING_EXECUTE') !== 'false'
        ? new MobilePickingLabFixture($cohort, execute: true) : null;
    $multi = config('mobile.picking_multi') === true && config('mobile.picking_confirm') === true
        && getenv('WMS_MOBILE_GROUP_PICKING_MULTI') === 'true' ? new MobilePickingLabFixture($cohort, multi: true) : null;
    $multiSnapshot = (string) getenv('WMS_MOBILE_GROUP_PICKING_MULTI_SNAPSHOT');
    $browserMulti = $multi !== null && getenv('WMS_MOBILE_GROUP_PICKING_MULTI_BROWSER') === 'true';
    $shortage = config('mobile.picking_shortage') === true ? new MobilePickingLabFixture($cohort, shortage: true) : null;
    $shortageReview = config('mobile.picking_shortage_read') === true ? new MobilePickingShortageReviewFixture($cohort) : null;
    $shortageReviewSnapshot = (string) getenv('WMS_MOBILE_GROUP_PICKING_SHORTAGE_REVIEW_SNAPSHOT');
    $shortageSnapshot = (string) getenv('WMS_MOBILE_GROUP_PICKING_SHORTAGE_SNAPSHOT');
    $browserShortage = $shortage !== null && getenv('WMS_MOBILE_GROUP_PICKING_SHORTAGE_BROWSER') === 'true';
    $packingConfirm = config('mobile.packing_confirm') === true;
    $packingHandoff = config('mobile.packing_handoff') === true ? new MobilePackingHandoffFixture($cohort) : null;
    $packingHandoffBaseline = json_decode((string) getenv('WMS_MOBILE_GROUP_PACKING_HANDOFF_BASELINE'), true);
    $browserPackingHandoff = $packingHandoff !== null && getenv('WMS_MOBILE_GROUP_PACKING_HANDOFF_BROWSER') === 'true';
    $packingMixed = getenv('WMS_MOBILE_GROUP_PACKING_MIXED') === 'true';
    if ($packingMixed && (! $packingConfirm || config('mobile.packing_read') !== true
        || config('mobile.packing_parcel') !== true || config('mobile.packing_parcel_mixed') !== true
        || config('wms.picking_laboratory') !== true)) {
        exit(65);
    }
    $mixedPacking = $packingMixed ? new MobilePackingFromPickingFixture($cohort) : null;
    $browserMixedPacking = $packingMixed && getenv('WMS_MOBILE_GROUP_PACKING_MIXED_BROWSER') === 'true';
    $packingLabels = getenv('WMS_MOBILE_GROUP_PACKING_LABELS') === 'true';
    if ($packingLabels && ($packingMixed || $packingConfirm || config('mobile.packing_parcel') === true
        || config('mobile.packing_parcel_mixed') === true || config('mobile.packing_read') !== true
        || config('mobile.packing_labels_read') !== true || config('wms.picking_laboratory') !== true)) {
        exit(65);
    }
    $labelPacking = $packingLabels ? new MobilePackingLabelsFixture($cohort) : null;
    $packingReopen = getenv('WMS_MOBILE_GROUP_PACKING_REOPEN') === 'true';
    if ($packingReopen && ($packingMixed || $packingLabels || $packingConfirm || $packingHandoff !== null
        || config('mobile.packing_parcel') === true || config('mobile.packing_parcel_mixed') === true
        || config('mobile.packing_parcel_void') === true || config('mobile.packing_read') !== true
        || config('mobile.packing_reopen') !== true || config('wms.picking_laboratory') !== true)) {
        exit(65);
    }
    $reopenPacking = $packingReopen ? new MobilePackingReopenFixture($cohort) : null;
    $browserReopenPacking = $packingReopen && getenv('WMS_MOBILE_GROUP_PACKING_REOPEN_BROWSER') === 'true';
    $packingAudit = getenv('WMS_MOBILE_GROUP_PACKING_AUDIT') === 'true';
    if ($packingAudit && ($packingMixed || $packingLabels || $packingConfirm || config('mobile.packing_parcel') === true
        || config('mobile.packing_parcel_mixed') === true || config('mobile.packing_handoff') === true
        || config('mobile.packing_read') !== true || config('mobile.packing_audit_read') !== true
        || config('wms.picking_laboratory') !== true)) {
        exit(65);
    }
    $auditPackingFixture = $packingAudit ? new MobilePackingAuditFixture($cohort) : null;
    $packingVoid = getenv('WMS_MOBILE_GROUP_PACKING_VOID') === 'true';
    if ($packingVoid && ($packingMixed || $packingLabels || $packingConfirm || config('mobile.packing_parcel') === true
        || config('mobile.packing_parcel_mixed') === true || config('mobile.packing_handoff') === true
        || config('mobile.packing_read') !== true || config('mobile.packing_parcel_void') !== true
        || config('wms.picking_laboratory') !== true)) {
        exit(65);
    }
    $voidPacking = $packingVoid ? new MobilePackingVoidFixture($cohort) : null;
    $browserVoidPacking = $packingVoid && getenv('WMS_MOBILE_GROUP_PACKING_VOID_BROWSER') === 'true';
    $packing = ! $packingMixed && ! $packingLabels && ! $packingHandoff && ! $packingAudit && ! $packingVoid && ! $packingReopen && config('mobile.packing_read') === true
        ? new MobilePackingLabFixture($cohort, confirmation: $packingConfirm) : null;
    $packingSnapshot = (string) getenv('WMS_MOBILE_GROUP_PACKING_SNAPSHOT');
    $browserPackingParcel = config('mobile.packing_parcel') === true && getenv('WMS_MOBILE_GROUP_PACKING_PARCEL_BROWSER') === 'true';
    $browserPackingConfirm = $packingConfirm && getenv('WMS_MOBILE_GROUP_PACKING_CONFIRM_BROWSER') === 'true';
    if (($picking !== null || $execution !== null || $multi !== null || $shortage !== null || $shortageReview !== null
        || $packingHandoff !== null) && config('wms.picking_laboratory') !== true) {
        exit(65);
    }
    if ($action === 'audit') {
        DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    }

    $capture = config('mobile.blind_capture') === true;
    $browserCapture = $capture && getenv('WMS_MOBILE_GROUP_CAPTURE_BROWSER') === 'true';
    $putaway = config('mobile.putaway_confirm') === true ? new MobilePutawayWindowFixture($cohort) : null;
    $browserPutaway = $putaway !== null && getenv('WMS_MOBILE_GROUP_PUTAWAY_BROWSER') === 'true';
    if ($action === 'close') {
        $close = [
            $fixture->close(...),
            fn (): array => $bookingApproval?->close() ?? [],
            fn (): array => $bookingSubmission?->close() ?? [],
            fn (): array => $bookingPlanning?->close() ?? [],
            fn (): array => $countDiscrepancies?->close() ?? [],
            fn (): array => $guidedReceipt?->close() ?? [],
            fn (): array => $guidedPalletReceipt?->close() ?? [],
            fn (): array => $receiptTaskCreation?->close() ?? [],
            fn (): array => $receiptCheckCompletion?->close() ?? [],
            fn (): array => $receiptCheckRelease?->close() ?? [],
            fn (): array => $receiptCheckIncident?->close() ?? [],
            fn (): array => $receiptCheckResolution?->close() ?? [],
            fn (): array => $receiptCheckResume?->close() ?? [],
            fn (): array => $receiptCheckLifecycle?->close() ?? [],
            fn (): array => $receiptCheckDocument?->close() ?? [],
            fn (): array => $supervisorAssignment?->close() ?? [],
            fn (): array => $supervisorReturn?->close() ?? [],
            fn (): array => $receiptQuarantine?->close() ?? [],
            fn (): array => $quarantineRelease?->close() ?? [],
            fn (): array => $picking?->close() ?? [],
            fn (): array => $execution?->close() ?? [],
            fn (): array => $multi?->close() ?? [],
            fn (): array => $shortage?->close() ?? [],
            fn (): array => $shortageReview?->close() ?? [],
            fn (): array => $packing?->close($packingSnapshot) ?? [],
            fn (): array => $mixedPacking?->close() ?? [],
            fn (): array => $labelPacking?->close() ?? [],
            fn (): array => $reopenPacking?->close() ?? [],
            fn (): array => $packingHandoff?->close() ?? [],
            fn (): array => $auditPackingFixture?->close() ?? [],
            fn (): array => $voidPacking?->close() ?? [],
            fn (): array => $dispatchLoading?->close() ?? [],
            fn (): array => $inventoryHistory?->close() ?? [],
            fn (): array => $putaway?->close() ?? [],
        ];
        $result = [];
        $failure = null;
        foreach ($close as $complete) {
            try {
                $result += $complete();
            } catch (Throwable $exception) {
                $failure ??= $exception;
            }
        }
        if ($failure !== null) {
            throw $failure;
        }
    } elseif ($action === 'audit') {
        $auditPacking = fn (): array => match (true) {
            $auditPackingFixture !== null => $auditPackingFixture->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_PACKING_AUDIT_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
            ),
            $voidPacking !== null => $voidPacking->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_PACKING_VOID_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
                $browserVoidPacking,
            ),
            $reopenPacking !== null => $reopenPacking->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_PACKING_REOPEN_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
                $browserReopenPacking,
            ),
            $labelPacking !== null => $labelPacking->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_PACKING_LABELS_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
            ),
            $mixedPacking !== null => $mixedPacking->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_PACKING_MIXED_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
                $browserMixedPacking,
            ),
            $packing === null => [],
            $browserPackingConfirm => $packing->auditConfirmation($packingSnapshot, (string) getenv('WMS_MOBILE_GROUP_PACKING_UPDATED_AT')),
            $browserPackingParcel => $packing->auditParcel($packingSnapshot),
            default => $packing->audit($packingSnapshot),
        };
        $result = DB::transaction(fn (): array => $fixture->audit($capture, $browserCapture)
            + ($bookingPlanning?->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_BOOKING_PLANNING_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
                $browserBookingPlanning,
            ) ?? [])
            + ($bookingSubmission?->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_BOOKING_SUBMISSION_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
                (string) getenv('WMS_MOBILE_GROUP_BOOKING_SUBMISSION_DATE'),
                $browserBookingSubmission,
            ) ?? [])
            + ($bookingApproval?->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_BOOKING_APPROVAL_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
                $browserBookingApproval,
            ) ?? [])
            + ($countDiscrepancies?->audit($countDiscrepancySnapshot) ?? [])
            + ($supervisorReturn?->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_SUPERVISOR_RETURN_AUTHORIZATION_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
                $browserSupervisorReturn,
            ) ?? [])
            + ($guidedReceipt?->audit($browserGuidedReceipt) ?? [])
            + ($guidedPalletReceipt?->audit($browserGuidedPalletReceipt) ?? [])
            + ($receiptTaskCreation?->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_RECEIPT_TASK_CREATION_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
                $browserReceiptTaskCreation,
            ) ?? [])
            + ($receiptCheckCompletion?->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_COMPLETION_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
                $browserReceiptCheckCompletion,
            ) ?? [])
            + ($receiptCheckRelease?->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_RELEASE_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
                $browserReceiptCheckRelease,
            ) ?? [])
            + ($receiptCheckIncident?->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_INCIDENT_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
                $browserReceiptCheckIncident,
            ) ?? [])
            + ($receiptCheckResolution?->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_INCIDENT_RESOLUTION_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
                $browserReceiptCheckResolution,
            ) ?? [])
            + ($receiptCheckResume?->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_RESUME_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
                $browserReceiptCheckResume,
            ) ?? [])
            + ($receiptCheckLifecycle?->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_LIFECYCLE_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
                $browserReceiptCheckLifecycle,
            ) ?? [])
            + ($receiptCheckDocument?->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_DOCUMENT_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
                $browserReceiptCheckDocument,
            ) ?? [])
            + ($supervisorAssignment?->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_SUPERVISOR_TASK_ASSIGNMENT_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
                $browserSupervisorAssignment,
            ) ?? [])
            + ($receiptQuarantine?->audit($receiptQuarantineSnapshot) ?? [])
            + ($quarantineRelease?->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_RECEIPT_QUARANTINE_RELEASE_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
                $browserQuarantineRelease,
            ) ?? [])
            + ($picking?->audit() ?? []) + $auditPacking()
            + ($packingHandoff?->audit(is_array($packingHandoffBaseline) ? $packingHandoffBaseline : [], $browserPackingHandoff) ?? [])
            + ($dispatchLoading?->audit((string) getenv('WMS_MOBILE_GROUP_DISPATCH_LOADING_SNAPSHOT')) ?? [])
            + ($inventoryHistory?->audit((string) getenv('WMS_MOBILE_GROUP_INVENTORY_HISTORY_SNAPSHOT')) ?? [])
            + ($putaway?->audit($browserPutaway) ?? []) + ($execution?->auditExecution() ?? [])
            + ($multi?->auditMulti($multiSnapshot, $browserMulti) ?? [])
            + ($shortage?->auditShortage($shortageSnapshot, $browserShortage) ?? [])
            + ($shortageReview?->audit($shortageReviewSnapshot) ?? []));
    } elseif ($bookingPlanning !== null) {
        $result = $bookingPlanning->seedWithAgenda($fixture);
    } elseif ($bookingSubmission !== null) {
        $result = $bookingSubmission->seedWithAgenda($fixture);
    } elseif ($bookingApproval !== null) {
        $result = $bookingApproval->seedWithAgenda($fixture);
    } else {
        if ($supervisorReturn !== null) {
            Queue::fake();
        }
        $receiptCheckOperatorPassword = '';
        if ($receiptCheckResolution !== null || $receiptCheckResume !== null) {
            $credentialFile = getenv($receiptCheckResume !== null ? 'WMS_MOBILE_GROUP_RECEIPT_CHECK_RESUME_FIXTURE_FILE'
                : 'WMS_MOBILE_GROUP_RECEIPT_CHECK_INCIDENT_RESOLUTION_FIXTURE_FILE');
            if (! is_string($credentialFile) || basename($credentialFile) !== 'fixture-password.txt' || ! is_file($credentialFile) || is_link($credentialFile)) {
                exit(65);
            }
            $fixtureCredential = file_get_contents($credentialFile, length: 1025);
            if ($fixtureCredential === false || strlen($fixtureCredential) > 1024 || trim($fixtureCredential) === '') {
                exit(65);
            }
            $receiptCheckOperatorPassword = trim($fixtureCredential);
            unset($fixtureCredential);
        }
        $result = DB::transaction(fn (): array => $fixture->seed() + ($picking?->seed() ?? [])
            + ($countDiscrepancies === null ? [] : ['countDiscrepancies' => $countDiscrepancies->seed()])
            + ($guidedReceipt === null ? [] : ['guidedReceipt' => $guidedReceipt->seed()])
            + ($guidedPalletReceipt === null ? [] : ['guidedPalletReceipt' => $guidedPalletReceipt->seed()])
            + ($receiptTaskCreation === null ? [] : ['receiptTaskCreation' => $receiptTaskCreation->seed()])
            + ($receiptCheckCompletion === null ? [] : ['receiptCheckCompletion' => $receiptCheckCompletion->seed()])
            + ($receiptCheckRelease === null ? [] : ['receiptCheckRelease' => $receiptCheckRelease->seed()])
            + ($receiptCheckIncident === null ? [] : ['receiptCheckIncident' => $receiptCheckIncident->seed()])
            + ($receiptCheckResolution === null ? [] : ['receiptCheckIncidentResolution' => $receiptCheckResolution->seed($receiptCheckOperatorPassword)])
            + ($receiptCheckResume === null ? [] : ['receiptCheckResume' => $receiptCheckResume->seed($receiptCheckOperatorPassword)])
            + ($receiptCheckLifecycle === null ? [] : ['receiptCheckLifecycle' => $receiptCheckLifecycle->seed()])
            + ($receiptCheckDocument === null ? [] : ['receiptCheckDocument' => $receiptCheckDocument->seed()])
            + ($supervisorAssignment === null ? [] : ['supervisorAssignment' => $supervisorAssignment->seed()])
            + ($supervisorReturn === null ? [] : ['supervisorReturn' => $supervisorReturn->seed()])
            + ($receiptQuarantine === null ? [] : ['receiptQuarantine' => $receiptQuarantine->seed()])
            + ($quarantineRelease === null ? [] : ['quarantineRelease' => $quarantineRelease->seed()])
            + ($mixedPacking === null ? [] : ['packingMixed' => $mixedPacking->seed()])
            + ($labelPacking === null ? [] : ['packingLabels' => $labelPacking->seed()])
            + ($reopenPacking === null ? [] : ['packingReopen' => $reopenPacking->seed()])
            + ($packingHandoff === null ? [] : ['packingHandoff' => $packingHandoff->seed()])
            + ($auditPackingFixture === null ? [] : ['packingAudit' => $auditPackingFixture->seed()])
            + ($voidPacking === null ? [] : ['packingVoid' => $voidPacking->seed()])
            + ($packing?->seed() ?? []) + ($putaway?->seed() ?? []) + ($dispatchLoading?->seed() ?? [])
            + ($inventoryHistory?->seed() ?? [])
            + ($execution === null ? [] : ['pickingExecution' => $execution->seed()])
            + ($multi === null ? [] : ['pickingMulti' => $multi->seed()])
            + ($shortage === null ? [] : ['pickingShortage' => $shortage->seed()])
            + ($shortageReview === null ? [] : ['pickingShortageReview' => $shortageReview->seed()]), 3);
    }
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (MobileBookingPlanningAuditException|MobileBookingSubmissionAuditException|MobileBookingApprovalAuditException|MobilePackingMixedAuditException|MobilePackingLabelsAuditException|MobileGuidedReceiptAuditException|MobilePackingAuditFixtureException|MobilePackingVoidAuditException|MobilePackingReopenAuditException|MobileReceiptQuarantineReleaseAuditException|MobileReceiptTaskCreationAuditException|MobileSupervisorTaskAssignmentAuditException|MobileSupervisorReturnAuthorizationAuditException $exception) {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
} catch (QueryException $exception) {
    $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
    $driverCode = $exception->errorInfo[1] ?? null;
    $sqlState = preg_match('/\A[0-9A-Z]{5}\z/', $sqlState) === 1 ? $sqlState : 'desconocido';
    $driverCode = is_int($driverCode) && $driverCode >= 0 ? (string) $driverCode : 'desconocido';
    preg_match('/\A\s*(select|insert|update|delete)\b/i', $exception->getSql(), $verb);
    fwrite(STDERR, sprintf(
        'Falló la cohorte Agenda e inventario en fase %s (SQLSTATE=%s, motor=%s, operación=%s).%s',
        $action, $sqlState, $driverCode, strtoupper($verb[1] ?? 'omitida'), PHP_EOL,
    ));
    exit(1);
} catch (Throwable $exception) {
    if ($exception instanceof MobilePackingHandoffAuditException) {
        fwrite(STDERR, $exception->getMessage().PHP_EOL);
    }
    fwrite(STDERR, 'Falló la cohorte Agenda e inventario ['.get_class($exception).'] en fase '.$action.PHP_EOL);
    exit(1);
}
