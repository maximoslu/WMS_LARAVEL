#Requires -Version 7.4

[CmdletBinding()]
param(
    [ValidateSet('Plan', 'Window')]
    [string]$Mode = 'Plan',

    [Parameter(Mandatory)]
    [ValidatePattern('\A(?-i:[0-9a-f]{40})\z')]
    [string]$GroupCommit,

    [ValidatePattern('\A(?-i:RL[0-9A-F]{8,12})\z')]
    [string]$GroupCohort,

    [string]$ConsumerScript,

    [switch]$AgendaBlind,
    [switch]$BookingApproval,
    [switch]$BookingRejection,
    [switch]$BookingCancellation,
    [switch]$BookingSubmission,
    [switch]$BookingPlanning,

    [switch]$PickingPlanning,

    [switch]$PackingRead,

    [switch]$PackingParcel,

    [switch]$PackingConfirm,
    [switch]$PackingMixed,
    [switch]$PackingLabels,
    [switch]$PackingBarcodePreview,
    [switch]$DispatchDeliveryNote,
    [switch]$PackingAudit,

    [switch]$PackingHandoff,
    [switch]$PackingVoid,
    [switch]$PackingReopen,

    [switch]$BlindCapture,

    [switch]$BlindCaptureConsumer,

    [switch]$PutawayConfirm,

    [switch]$PutawayConfirmConsumer,

    [switch]$ShipmentDetail,

    [switch]$DispatchLoadingRead,
    [switch]$DispatchDeparture,

    [switch]$InventoryMovementHistory,

    [switch]$DraftEdit,

    [switch]$DraftEditConsumer,

    [switch]$PickingExecute,

    [switch]$PickingExecuteConsumer,

    [switch]$PickingMulti,

    [switch]$PickingShortage,
    [switch]$PickingRelease,

    [switch]$PickingShortageReview,
    [switch]$PickingShortageReconciliation,
    [switch]$PickingShortageRecountRepeat,

    [switch]$ReceiptQuarantineRead,
    [switch]$ReceiptQuarantineRelease,

    [switch]$GuidedReceipt,
    [switch]$ReceiptTaskCreation,
    [switch]$ReceiptCheckCompletion,
    [switch]$ReceiptCheckRelease,
    [switch]$ReceiptCheckDocument,
    [switch]$ReceiptCheckIncident,
    [switch]$ReceiptCheckIncidentResolution,
    [switch]$ReceiptCheckResume,
    [switch]$ReceiptCheckLifecycle,
    [switch]$ReceiptCheckHistory,
    [switch]$SupervisorTaskAssignment,
    [switch]$SupervisorTaskReassignment,
    [switch]$SupervisorReturnAuthorization,
    [switch]$ReturnDecline,
    [switch]$ReturnArrival,
    [switch]$ReturnReceiving,
    [switch]$ReturnInspection,
    [switch]$ReturnInspectionEvidence,
    [switch]$ReturnReintegration,
    [switch]$ReturnClose,
    [switch]$ReturnRejection,
    [switch]$ReturnHold,
    [switch]$ReturnEvidenceRead,
    [switch]$ReturnReinspection,
    [switch]$ReturnHeldRelease,
    [switch]$PortalReturnDecision,

    [switch]$GuidedPalletReceipt,
    [switch]$BlindCountStart,

    [switch]$CountDiscrepancies,

    [switch]$CountDiscrepancyApproval,

    [switch]$DraftSubmit,

    [switch]$DraftSubmitConsumer,

    [switch]$PortalIncidentCases,

    [switch]$PortalIncidentCasesConsumer,

    [switch]$PortalIncidentCaseRead,

    [switch]$PortalIncidentCaseAttachmentRead,

    [switch]$PortalCaseReply,

    [switch]$AdminCaseRead,

    [switch]$AdminCaseReply,

    [switch]$PortalCaseNoticeRead,

    [switch]$PortalCaseOpening,

    [switch]$PortalOrderCancellation,
    [switch]$PortalBookingNotices,

    [switch]$ExperienceRecognition,

    [switch]$InboundAlertPreferences,

    [switch]$PortalReturnRequest,

    [switch]$PortalReturnRequestRace,

    [switch]$PortalReturns,

    [switch]$PortalReturnsPilot,

    [switch]$ExecutiveClientDirectory,
    [switch]$ExecutiveClientCapacity,
    [switch]$ExecutiveShiftBoardProposals,
    [switch]$ExecutiveDailyOperations,
    [switch]$BookingOperation,
    [switch]$BookingLifecycle,
    [switch]$ExecutiveShiftBoard,
    [switch]$LocationCapacity
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
$groupTree = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '../..')).ProviderPath
$groupBaseline = '21264e7da0dcd149e3afb2d9623d67fba8480d25'
$groupBranch = 'codex/mobile-fase3/backend-agrupado-window-' + $GroupCommit.Substring(0, 8)
$standaloneConsumer = ($ExperienceRecognition -or $InboundAlertPreferences) -and !$ShipmentDetail -and !$DraftEdit -and !$DraftSubmit
$returnModes = @($PortalReturnRequest, $PortalReturnRequestRace, $PortalReturns, $PortalReturnsPilot).Where({ $_.IsPresent })
$runPortalReturns = $returnModes.Count -gt 0
$runPortalCaseReading = $PortalIncidentCaseRead -or $PortalIncidentCaseAttachmentRead
$runPortalCaseWindow = $PortalIncidentCases -or $runPortalCaseReading -or $PortalCaseReply -or $AdminCaseRead -or $AdminCaseReply -or $PortalCaseNoticeRead -or $PortalCaseOpening
$runBookingDecision = $BookingApproval -or $BookingRejection -or $BookingCancellation
$runBookingWindow = $runBookingDecision -or $BookingSubmission -or $BookingPlanning
$bookingAction = if ($BookingPlanning) { 'planning' } elseif ($BookingSubmission) { 'submission' } elseif ($BookingCancellation) { 'cancellation' } elseif ($BookingRejection) { 'rejection' } else { 'approval' }
$runGroupedReturn = $SupervisorReturnAuthorization -or $ReturnDecline -or $ReturnEvidenceRead -or $ReturnHeldRelease -or $ReturnArrival -or $ReturnReceiving -or $ReturnInspection -or $ReturnInspectionEvidence -or $PortalReturnDecision -or $ReturnReintegration -or $ReturnClose -or $ReturnRejection -or $ReturnHold -or $ReturnReinspection
if ($returnModes.Count -gt 1) {
    throw 'Elige un único modo de devoluciones.'
}
if ($PortalReturnRequest -and (!$GroupCohort -or !$ConsumerScript)) {
    throw 'La solicitud de devolución requiere una cohorte sintética nueva y su guion de consumidor.'
}
if ($PortalReturnRequestRace -and (!$GroupCohort -or $ConsumerScript)) {
    throw 'El ensayo MySQL de devoluciones requiere cohorte propia y se ejecuta sin guion de consumidor.'
}
if ($runPortalReturns -and ($AgendaBlind -or $runPortalCaseWindow -or $ExperienceRecognition -or $InboundAlertPreferences)) {
    throw 'La auditoría de devoluciones requiere su propia ventana sin otros ejercicios.'
}
if ($LocationCapacity -and ($AgendaBlind -or $DraftEdit -or $DraftSubmit -or $ShipmentDetail -or
    $runPortalCaseWindow -or $ExperienceRecognition -or $InboundAlertPreferences -or $runPortalReturns)) {
    throw 'La auditoría de capacidad requiere una ventana autónoma.'
}
if ($LocationCapacity -and (!$GroupCohort -or !$ConsumerScript)) {
    throw 'Capacidad requiere una cohorte sintética nueva y su guion de consumidor.'
}
if ($CountDiscrepancyApproval -and ($AgendaBlind -or $DraftEdit -or $DraftSubmit -or $ShipmentDetail -or
    $runPortalCaseWindow -or $ExperienceRecognition -or $InboundAlertPreferences -or $runPortalReturns -or $LocationCapacity)) {
    throw 'La aprobación de discrepancia requiere una ventana autónoma.'
}
if ($CountDiscrepancyApproval -and (!$GroupCohort -or !$ConsumerScript)) {
    throw 'La aprobación de discrepancia requiere una cohorte sintética nueva y su guion de consumidor.'
}
if ($BlindCountStart -and ($AgendaBlind -or $DraftEdit -or $DraftSubmit -or $ShipmentDetail -or
    $runPortalCaseWindow -or $ExperienceRecognition -or $InboundAlertPreferences -or $runPortalReturns -or $LocationCapacity -or $CountDiscrepancyApproval)) {
    throw 'El alta de recuento requiere una ventana autónoma.'
}
if ($BlindCountStart -and (!$GroupCohort -or !$ConsumerScript)) {
    throw 'El alta de recuento requiere una cohorte sintética nueva y su guion de consumidor.'
}
$runExecutiveDirectory = $ExecutiveClientDirectory -or $ExecutiveClientCapacity
$runPickingShortageCount = $PickingShortageReconciliation -or $PickingShortageRecountRepeat
$runGenericScenario = !$runPortalCaseWindow -and !$PortalOrderCancellation -and !$standaloneConsumer -and !$runPortalReturns -and !$LocationCapacity -and !$CountDiscrepancyApproval -and !$BlindCountStart -and !$runExecutiveDirectory -and !$ReceiptCheckHistory -and !$PortalBookingNotices -and !$BookingOperation -and !$BookingLifecycle -and !$ExecutiveShiftBoardProposals -and !$ExecutiveShiftBoard -and !$ExecutiveDailyOperations -and !$PackingBarcodePreview -and !$DispatchDeliveryNote -and !$PickingRelease -and !$runPickingShortageCount -and !$DispatchDeparture
$groupMigrations = @(
    'database/migrations/2026_12_30_120000_add_location_prefix_to_warehouses.php'
    'database/migrations/2026_12_30_120000_attach_mobile_relocation_movement.php'
    'database/migrations/2026_12_30_120000_create_mobile_portal_draft_receipts.php'
    'database/migrations/2026_12_30_120100_add_document_date_and_receipt_destinations.php'
    'database/migrations/2026_12_30_120100_create_location_code_aliases.php'
    'database/migrations/2026_12_30_120100_create_mobile_inbound_alert_reads.php'
    'database/migrations/2026_12_30_120510_create_goods_receipt_document_captures.php'
)

if ((& git -C $groupTree rev-parse HEAD) -ne $GroupCommit -or (& git -C $groupTree status --porcelain)) {
    throw 'El worktree debe estar limpio en el commit agrupado aprobado.'
}
$candidateMigrations = & git -C $groupTree diff --name-status $groupBaseline $GroupCommit -- database/migrations
$captureMigration = 'database/migrations/2026_12_30_161000_create_mobile_blind_reading_receipts.php'
$draftEditMigration = 'database/migrations/2026_12_30_230500_create_mobile_portal_draft_edit_receipts.php'
$draftSubmitMigration = 'database/migrations/2026_12_30_233000_create_mobile_portal_draft_submit_receipts.php'
$portalIncidentCaseMigration = 'database/migrations/2026_12_30_235000_create_mobile_portal_incident_case_receipts.php'
$inboundAlertPreferenceMigration = 'database/migrations/2026_12_31_010000_add_lab_inbound_alert_consent_to_mobile_sessions.php'
$bookingCancellationMigration = 'database/migrations/2026_12_31_020000_create_mobile_portal_booking_cancellation_receipts.php'
$bookingSubmissionMigration = 'database/migrations/2026_12_31_030000_create_mobile_portal_booking_submission_receipts.php'
$portalCaseReplyMigration = 'database/migrations/2026_12_31_040000_create_mobile_portal_case_reply_receipts.php'
$adminPortalCaseReplyMigration = 'database/migrations/2026_12_31_041000_create_mobile_admin_portal_case_reply_receipts.php'
$portalCaseOpeningMigration = 'database/migrations/2026_12_31_043000_create_mobile_portal_case_opening_receipts.php'
$portalOrderCancellationMigration = 'database/migrations/2026_12_31_045000_create_mobile_portal_order_cancellation_receipts.php'
$expectedMigrations = ($groupMigrations + $captureMigration + $draftEditMigration + $draftSubmitMigration + $portalIncidentCaseMigration + $inboundAlertPreferenceMigration + $bookingCancellationMigration + $bookingSubmissionMigration + $portalCaseReplyMigration + $adminPortalCaseReplyMigration + $portalCaseOpeningMigration + $portalOrderCancellationMigration) | ForEach-Object { "A" + [char]9 + $_ }
if ($LASTEXITCODE -ne 0 -or (Compare-Object @($expectedMigrations) @($candidateMigrations))) {
    throw 'El delta de migraciones requiere revisión. Solo se admite la lista aditiva verificada.'
}
if ($BlindCapture -and !$AgendaBlind) { throw 'La captura ciega requiere la ventana AgendaBlind.' }
if ($runBookingWindow) {
    $bookingSwitch = "Booking$($bookingAction.Substring(0, 1).ToUpperInvariant())$($bookingAction.Substring(1))"
    $bookingWindowParameters = @('Mode', 'GroupCommit', 'GroupCohort', 'ConsumerScript', 'AgendaBlind', $bookingSwitch)
    $otherCircuits = @($PSBoundParameters.Keys | Where-Object { $PSBoundParameters[$_] -is [switch] -and $PSBoundParameters[$_].IsPresent -and $_ -notin $bookingWindowParameters })
    if (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $otherCircuits.Count) {
        throw "$bookingSwitch exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con su cola SQL exclusiva."
    }
}
if ($BlindCaptureConsumer -and (!$BlindCapture -or !$ConsumerScript)) {
    throw 'La auditoría del consumidor de captura requiere BlindCapture y ConsumerScript.'
}
if ($PutawayConfirm -and !$AgendaBlind) { throw 'La confirmación de ubicación requiere la ventana AgendaBlind.' }
if ($PutawayConfirmConsumer -and (!$PutawayConfirm -or !$ConsumerScript)) {
    throw 'La auditoría del consumidor de ubicación requiere PutawayConfirm y ConsumerScript.'
}
if ($DraftEdit -and !$AgendaBlind) { throw 'La edición de borrador requiere la ventana AgendaBlind.' }
if ($DraftSubmit -and !$AgendaBlind) { throw 'El envío de borrador requiere la ventana AgendaBlind.' }
if ($DraftSubmitConsumer -and (!$DraftSubmit -or !$ConsumerScript)) {
    throw 'La auditoría del consumidor de envío requiere DraftSubmit y ConsumerScript.'
}
if ($DraftEditConsumer -and (!$DraftEdit -or !$ConsumerScript)) {
    throw 'La auditoría del consumidor de edición requiere DraftEdit y ConsumerScript.'
}
if ($PortalIncidentCases -and !$GroupCohort) { throw 'El ensayo de casos requiere una cohorte sintética nueva.' }
if ($PortalIncidentCasesConsumer -and (!$PortalIncidentCases -or !$ConsumerScript)) {
    throw 'La auditoría del consumidor de casos requiere PortalIncidentCases y ConsumerScript.'
}
if ($PortalIncidentCaseRead -and (!$GroupCohort -or !$ConsumerScript -or $AgendaBlind -or $PortalIncidentCases -or $ExperienceRecognition -or $InboundAlertPreferences -or $DraftEdit -or $DraftSubmit -or $ShipmentDetail)) {
    throw 'PortalIncidentCaseRead requiere una cohorte sintética nueva, autónoma y su guion de consumidor.'
}
if ($PortalIncidentCaseAttachmentRead -or $AdminCaseRead -or $AdminCaseReply -or $PortalCaseNoticeRead -or $PortalCaseOpening -or $PortalOrderCancellation -or $runExecutiveDirectory -or $ReceiptCheckHistory -or $PortalBookingNotices -or $BookingOperation -or $BookingLifecycle -or $ExecutiveShiftBoard -or $ExecutiveShiftBoardProposals -or $ExecutiveDailyOperations -or $PackingBarcodePreview -or $DispatchDeliveryNote -or $PickingRelease -or $runPickingShortageCount -or $DispatchDeparture) {
    $standaloneSwitch = if ($ExecutiveShiftBoard) { 'ExecutiveShiftBoard' }
        elseif ($PortalBookingNotices) { 'PortalBookingNotices' }
        elseif ($BookingOperation) { 'BookingOperation' }
        elseif ($BookingLifecycle) { 'BookingLifecycle' }
        elseif ($ExecutiveShiftBoardProposals) { 'ExecutiveShiftBoardProposals' }
        elseif ($ExecutiveDailyOperations) { 'ExecutiveDailyOperations' }
        elseif ($PickingRelease) { 'PickingRelease' }
        elseif ($PickingShortageReconciliation) { 'PickingShortageReconciliation' }
        elseif ($PickingShortageRecountRepeat) { 'PickingShortageRecountRepeat' }
        elseif ($DispatchDeparture) { 'DispatchDeparture' }
        elseif ($PackingBarcodePreview) { 'PackingBarcodePreview' }
        elseif ($DispatchDeliveryNote) { 'DispatchDeliveryNote' }
        elseif ($ReceiptCheckHistory) { 'ReceiptCheckHistory' }
        elseif ($ExecutiveClientCapacity) { 'ExecutiveClientCapacity' }
        elseif ($ExecutiveClientDirectory) { 'ExecutiveClientDirectory' }
        elseif ($PortalOrderCancellation) { 'PortalOrderCancellation' }
        elseif ($PortalCaseOpening) { 'PortalCaseOpening' }
        elseif ($PortalCaseNoticeRead) { 'PortalCaseNoticeRead' }
        elseif ($AdminCaseReply) { 'AdminCaseReply' } elseif ($AdminCaseRead) { 'AdminCaseRead' }
        else { 'PortalIncidentCaseAttachmentRead' }
    $otherCircuits = @($PSBoundParameters.Keys | Where-Object {
        $_ -ne $standaloneSwitch -and $PSBoundParameters[$_] -is [switch] -and $PSBoundParameters[$_].IsPresent
    })
    if (!$GroupCohort -or !$ConsumerScript -or $otherCircuits.Count -ne 0) {
        throw "$standaloneSwitch requiere una cohorte sintética nueva, autónoma y su guion de consumidor."
    }
}
if ($PortalCaseReply -and (!$GroupCohort -or !$ConsumerScript -or $AgendaBlind -or $PortalIncidentCases -or $PortalIncidentCaseRead -or $ExperienceRecognition -or $InboundAlertPreferences -or $DraftEdit -or $DraftSubmit -or $ShipmentDetail)) {
    throw 'PortalCaseReply requiere una cohorte sintética nueva, autónoma y su guion de consumidor.'
}
if ($BlindCapture) { $groupMigrations += $captureMigration }
if ($DraftEdit) { $groupMigrations += $draftEditMigration }
if ($DraftSubmit) { $groupMigrations += $draftSubmitMigration }
if ($PortalIncidentCases) { $groupMigrations += $portalIncidentCaseMigration }
if ($PortalCaseReply) { $groupMigrations += $portalCaseReplyMigration }
if ($AdminCaseReply) { $groupMigrations += $adminPortalCaseReplyMigration }
if ($PortalCaseOpening) { $groupMigrations += $portalCaseOpeningMigration }
if ($PortalOrderCancellation) { $groupMigrations += $portalOrderCancellationMigration }
if ($InboundAlertPreferences) { $groupMigrations += $inboundAlertPreferenceMigration }
if ($BookingCancellation) { $groupMigrations += $bookingCancellationMigration }
if ($BookingSubmission -or $BookingLifecycle) { $groupMigrations += $bookingSubmissionMigration }
Write-Output "Candidata $GroupCommit. Retorno $groupBaseline."
$groupMigrations | Write-Output
if (($PickingPlanning -or $PickingExecute) -and !$AgendaBlind) { throw 'El ensayo de picking requiere la ventana AgendaBlind.' }
if ($PickingExecuteConsumer -and (!$PickingExecute -or !$ConsumerScript)) {
    throw 'La auditoría del consumidor de picking requiere PickingExecute y ConsumerScript.'
}
if ($PickingMulti -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript)) {
    throw 'El picking sucesivo exige AgendaBlind, una cohorte sintética nueva y ConsumerScript.'
}
if ($PickingShortage -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript)) {
    throw 'El faltante de picking requiere AgendaBlind, una cohorte sintética nueva y ConsumerScript.'
}
if ($PickingShortageReview -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript)) {
    throw 'La lectura de conciliación de faltante requiere AgendaBlind, una cohorte sintética nueva y ConsumerScript.'
}
if ($ReceiptQuarantineRelease -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $ReceiptQuarantineRead)) {
    throw 'ReceiptQuarantineRelease exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con la cohorte de lectura desactivada.'
}
if ($ReceiptQuarantineRead -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript)) {
    throw 'La lectura de retenciones exige AgendaBlind, una cohorte sintética nueva y ConsumerScript.'
}
if ($SupervisorReturnAuthorization -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $runPortalReturns)) {
    throw 'SupervisorReturnAuthorization exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con las demás cohortes de devolución desactivadas.'
}
if ($ReturnArrival -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $runPortalReturns -or $SupervisorReturnAuthorization)) {
    throw 'ReturnArrival exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con las demás cohortes de devolución desactivadas.'
}
if ($ReturnReceiving -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $runPortalReturns -or $SupervisorReturnAuthorization -or $ReturnArrival)) {
    throw 'ReturnReceiving exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con las demás cohortes de devolución desactivadas.'
}
if ($ReturnInspection -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $runPortalReturns -or $SupervisorReturnAuthorization -or $ReturnArrival -or $ReturnReceiving -or $PortalReturnDecision)) {
    throw 'ReturnInspection exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con las demás cohortes de devolución desactivadas.'
}
if ($ReturnInspectionEvidence -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $runPortalReturns -or $SupervisorReturnAuthorization -or $ReturnArrival -or $ReturnReceiving -or $ReturnInspection -or $PortalReturnDecision -or $ReturnReintegration -or $ReturnClose)) {
    throw 'ReturnInspectionEvidence exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con las demás cohortes de devolución desactivadas.'
}
if ($ReturnReintegration) {
    $otherCircuits = @($PSBoundParameters.Keys | Where-Object { $PSBoundParameters[$_] -is [switch] -and $PSBoundParameters[$_].IsPresent -and $_ -notin @('AgendaBlind', 'ReturnReintegration') })
    if (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $otherCircuits.Count) {
        throw 'ReturnReintegration exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con su cola SQL exclusiva.'
    }
}
if ($ReturnClose -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $runPortalReturns -or $SupervisorReturnAuthorization -or $ReturnArrival -or $ReturnReceiving -or $ReturnInspection -or $PortalReturnDecision -or $ReturnReintegration)) {
    throw 'ReturnClose exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con las demás cohortes de devolución desactivadas.'
}
if ($ReturnRejection -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $runPortalReturns -or $SupervisorReturnAuthorization -or $ReturnArrival -or $ReturnReceiving -or $ReturnInspection -or $ReturnInspectionEvidence -or $PortalReturnDecision -or $ReturnReintegration -or $ReturnClose)) {
    throw 'ReturnRejection exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con las demás cohortes de devolución desactivadas.'
}
if ($ReturnHold -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $runPortalReturns -or $SupervisorReturnAuthorization -or $ReturnArrival -or $ReturnReceiving -or $ReturnInspection -or $ReturnInspectionEvidence -or $PortalReturnDecision -or $ReturnReintegration -or $ReturnClose -or $ReturnRejection)) {
    throw 'ReturnHold exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con las demás cohortes de devolución desactivadas.'
}
if ($ReturnDecline -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $runPortalReturns -or $SupervisorReturnAuthorization -or $ReturnArrival -or $ReturnReceiving -or $ReturnInspection -or $ReturnInspectionEvidence -or $PortalReturnDecision -or $ReturnReintegration -or $ReturnClose -or $ReturnRejection -or $ReturnHold)) {
    throw 'ReturnDecline exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con las demás cohortes de devolución desactivadas.'
}
if ($ReturnEvidenceRead -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $runPortalReturns -or $SupervisorReturnAuthorization -or $ReturnDecline -or $ReturnArrival -or $ReturnReceiving -or $ReturnInspection -or $ReturnInspectionEvidence -or $PortalReturnDecision -or $ReturnReintegration -or $ReturnClose -or $ReturnRejection -or $ReturnHold)) {
    throw 'ReturnEvidenceRead exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con las demás cohortes de devolución desactivadas.'
}
if ($ReturnReinspection -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $runPortalReturns -or $SupervisorReturnAuthorization -or $ReturnDecline -or $ReturnArrival -or $ReturnReceiving -or $ReturnInspection -or $ReturnInspectionEvidence -or $PortalReturnDecision -or $ReturnReintegration -or $ReturnClose -or $ReturnRejection -or $ReturnHold -or $ReturnEvidenceRead)) {
    throw 'ReturnReinspection exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con las demás cohortes de devolución desactivadas.'
}
if ($ReturnHeldRelease -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $runPortalReturns -or $SupervisorReturnAuthorization -or $ReturnDecline -or $ReturnEvidenceRead -or $ReturnArrival -or $ReturnReceiving -or $ReturnInspection -or $ReturnInspectionEvidence -or $PortalReturnDecision -or $ReturnReintegration -or $ReturnClose -or $ReturnRejection -or $ReturnHold -or $ReturnReinspection)) {
    throw 'ReturnHeldRelease exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con las demás cohortes de devolución desactivadas.'
}
if ($PortalReturnDecision -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $runPortalReturns -or $SupervisorReturnAuthorization -or $ReturnArrival -or $ReturnReceiving)) {
    throw 'PortalReturnDecision exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con las demás cohortes de devolución desactivadas.'
}
if ($ReceiptTaskCreation -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $SupervisorTaskAssignment -or $SupervisorTaskReassignment -or $GuidedReceipt -or $GuidedPalletReceipt -or $runBookingWindow)) {
    throw 'ReceiptTaskCreation exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, sin otros circuitos de recepción, tareas o citas.'
}
if ($ReceiptCheckCompletion -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $ReceiptTaskCreation -or $SupervisorTaskAssignment -or $SupervisorTaskReassignment -or $GuidedReceipt -or $GuidedPalletReceipt -or $runBookingWindow -or $PickingExecute -or $PickingMulti)) {
    throw 'ReceiptCheckCompletion exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, sin circuitos de recepción, tareas o citas en paralelo.'
}
if ($ReceiptCheckRelease -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $ReceiptTaskCreation -or $ReceiptCheckCompletion -or $SupervisorTaskAssignment -or $SupervisorTaskReassignment -or $GuidedReceipt -or $GuidedPalletReceipt -or $runBookingWindow -or $PickingExecute -or $PickingMulti)) {
    throw 'ReceiptCheckRelease exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, sin circuitos de recepción, tareas o citas en paralelo.'
}
if ($ReceiptCheckLifecycle -or $ReceiptCheckResume -or $ReceiptCheckIncidentResolution -or $ReceiptCheckIncident -or $ReceiptCheckDocument) {
    $documentarySwitch = if ($ReceiptCheckLifecycle) { 'ReceiptCheckLifecycle' }
        elseif ($ReceiptCheckResume) { 'ReceiptCheckResume' }
        elseif ($ReceiptCheckIncidentResolution) { 'ReceiptCheckIncidentResolution' }
        elseif ($ReceiptCheckIncident) { 'ReceiptCheckIncident' } else { 'ReceiptCheckDocument' }
    $otherCircuits = @($PSBoundParameters.Keys | Where-Object {
        $_ -notin @('AgendaBlind', $documentarySwitch) -and $PSBoundParameters[$_] -is [switch] -and $PSBoundParameters[$_].IsPresent
    })
    if (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $otherCircuits.Count -ne 0) {
        throw "$documentarySwitch exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, sin otros circuitos optativos."
    }
}
if ($SupervisorTaskAssignment -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $GuidedReceipt -or $GuidedPalletReceipt)) {
    throw 'SupervisorTaskAssignment exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con las admisiones guiadas desactivadas.'
}
if ($SupervisorTaskReassignment -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $SupervisorTaskAssignment -or $GuidedReceipt -or $GuidedPalletReceipt -or $PickingExecute -or $PickingMulti)) {
    throw 'SupervisorTaskReassignment exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con asignación inicial, admisiones guiadas y picking de TTL reducido desactivados.'
}
if ($GuidedReceipt -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript)) {
    throw 'La recepción guiada exige AgendaBlind, una cohorte sintética nueva y ConsumerScript.'
}
if ($GuidedPalletReceipt -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript)) {
    throw 'La recepción de palés y pico exige AgendaBlind, una cohorte sintética nueva y ConsumerScript.'
}
if ($CountDiscrepancies -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript)) {
    throw 'La consulta de discrepancias exige AgendaBlind, una cohorte sintética nueva y ConsumerScript.'
}
if ($PackingRead -and !$AgendaBlind) { throw 'El ensayo de packing requiere la ventana AgendaBlind.' }
if ($PackingMixed -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $PackingRead -or $PackingParcel -or $PackingConfirm)) {
    throw 'PackingMixed exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con las demás opciones de Packing desactivadas.'
}
if ($PackingLabels -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $PackingRead -or $PackingParcel -or $PackingConfirm -or $PackingMixed)) {
    throw 'PackingLabels exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con las demás opciones de Packing desactivadas.'
}
if ($PackingAudit -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $PackingRead -or $PackingParcel -or
    $PackingConfirm -or $PackingMixed -or $PackingLabels -or $PackingHandoff)) {
    throw 'PackingAudit exige AgendaBlind, una cohorte sintética nueva y ConsumerScript. Usa una ventana independiente de Packing.'
}
if ($PackingVoid -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $PackingRead -or $PackingParcel -or $PackingConfirm -or $PackingMixed -or $PackingLabels -or $PackingHandoff -or $PackingAudit)) {
    throw 'PackingVoid exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con las demás opciones de Packing desactivadas.'
}
if ($PackingParcel -and (!$PackingRead -or !$ConsumerScript)) {
    throw 'El alta de bulto de Packing requiere PackingRead y ConsumerScript.'
}
if ($PackingConfirm -and (!$PackingRead -or !$ConsumerScript -or $PackingParcel)) {
    throw 'La confirmación de Packing requiere PackingRead, ConsumerScript y la cohorte con sus bultos ya registrados.'
}
if ($PackingReopen -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript -or $PackingRead -or $PackingParcel -or $PackingConfirm -or $PackingMixed -or $PackingLabels -or $PackingHandoff -or $PackingAudit -or $PackingVoid)) {
    throw 'PackingReopen exige AgendaBlind, una cohorte sintética nueva y ConsumerScript, con las demás opciones de Packing desactivadas.'
}
if ($PackingHandoff -and (!$AgendaBlind -or !$GroupCohort -or !$ConsumerScript)) {
    throw 'La entrega de Packing exige AgendaBlind, una cohorte sintética nueva y ConsumerScript.'
}
if ($AgendaBlind) { Write-Output 'Recorrido de Agenda y recuentos ciegos.' }
if ($BlindCapture) { Write-Output 'Opt-in adicional: captura de inventario ciego.' }
if ($PickingPlanning) { Write-Output 'Opt-in adicional: planificación de picking.' }
if ($PickingExecute) { Write-Output 'Opt-in adicional: ejecución de una preparación de picking.' }
if ($PickingMulti) { Write-Output 'Opt-in adicional: picking sucesivo de dos líneas y entrega única a Packing.' }
if ($PickingShortage) { Write-Output 'Opt-in adicional: faltante unitario de picking con escritura exclusiva del consumidor.' }
if ($PickingRelease) { Write-Output 'Liberación de picking sencillo: toma y liberación una vez, reserva íntegra, paso pendiente y comprobante recuperable.' }
if ($PickingShortageReview) { Write-Output 'Opt-in adicional: consulta de un faltante conciliado y otro de control.' }
if ($PickingShortageReconciliation) { Write-Output 'Conciliación de un faltante de picking con recuento ciego vigente y acuse propio, sin cambios de inventario.' }
if ($PickingShortageRecountRepeat) { Write-Output 'Repetición de un recuento ciego cerrado de picking con acuse propio y preservación de stock y reserva.' }
if ($ReceiptQuarantineRead) { Write-Output 'Opt-in adicional: lectura de retenciones de entrada por pareja.' }
if ($ReceiptQuarantineRelease) { Write-Output 'Opt-in adicional: liberación supervisora de retención ordinaria, UNBLOCK con delta cero y dos casos de control.' }
if ($GuidedReceipt) { Write-Output 'Opt-in adicional: admisión parcial guiada. El consumidor es el único escritor.' }
if ($ReceiptTaskCreation) { Write-Output 'Opt-in adicional: alta supervisora de una comprobación documental urgente, sin toma ni stock.' }
if ($ReceiptCheckCompletion) { Write-Output 'Comprobación documental: una toma Mobile y un cierre, control Web vigente y conservación del albarán y stock.' }
if ($ReceiptCheckRelease) { Write-Output 'Comprobación documental: una liberación Mobile, una nueva toma de otro operario y conservación del albarán.' }
if ($ReceiptCheckDocument) { Write-Output 'Comprobación documental: una toma Mobile y una descarga privada auditada del albarán, con tarea pendiente y stock intacto.' }
if ($ReceiptCheckIncident) { Write-Output 'Comprobación documental: una toma Mobile y una incidencia con los eventos de inicio y registro, paso intacto y comprobante recuperado.' }
if ($ReceiptCheckIncidentResolution) { Write-Output 'Comprobación documental: una resolución de Administración con toma y paso pendientes intactos, comprobante recuperado y cero stock.' }
if ($ReceiptCheckResume) { Write-Output 'Comprobación documental: una nueva toma y una reanudación tras la resolución supervisora. Paso pendiente y comprobante recuperable.' }
if ($ReceiptCheckLifecycle) { Write-Output 'Ciclo documental: alta, toma, incidencia, resolución, reanudación, PDF privado y cierre sobre el mismo albarán.' }
if ($ReceiptCheckHistory) { Write-Output 'Historial documental: ocho eventos WMS de una tarea cerrada, consulta por responsable y Administración, paginación y conservación de datos.' }
if ($PortalBookingNotices) { Write-Output 'Avisos de Agenda: dos avisos database WMS ya emitidos, un primer marcado personal y lectura de la cita sin cambiar su estado.' }
if ($SupervisorTaskAssignment) { Write-Output 'Opt-in adicional: asignación inicial por Administración, dos operarios elegibles y tarea sin lease.' }
if ($SupervisorTaskReassignment) { Write-Output 'Opt-in adicional: reasignación supervisora de una tarea de recepción pendiente con toma vigente.' }
if ($SupervisorReturnAuthorization) { Write-Output 'Opt-in adicional: autorización supervisora de devolución de tres unidades, acuse recuperable y lectura por el titular.' }
if ($BookingApproval) { Write-Output 'Opt-in adicional: aprobación de Agenda, una entrega interna en cola SQL exclusiva y lectura por el titular.' }
if ($BookingRejection) { Write-Output 'Opt-in adicional: rechazo de Agenda, motivo de auditoría y entrega interna en cola SQL exclusiva.' }
if ($BookingCancellation) { Write-Output 'Opt-in adicional: cancelación de cita solicitada sin nave por el titular, acuse y entrega interna en cola SQL exclusiva.' }
if ($BookingSubmission) { Write-Output 'Opt-in adicional: alta de solicitud de Agenda por el titular, acuse y un trabajo interno sin reservar en cola exclusiva.' }
if ($BookingPlanning) { Write-Output 'Opt-in adicional: planificación de una cita solicitada con nave acreditada, franja, muelle y palés, con auditoría.' }
if ($ReturnArrival) { Write-Output 'Opt-in adicional: llegada de devolución autorizada de tres unidades, inspección y acuse recuperable.' }
if ($ReturnReceiving) { Write-Output 'Opt-in adicional: cotejo de dos de tres unidades en una devolución en inspección, acuse por línea y lectura del titular.' }
if ($ReturnInspection) { Write-Output 'Opt-in adicional: inspección conforme de dos unidades con lote y pico, acuse por línea y lectura del titular.' }
if ($ReturnInspectionEvidence) { Write-Output 'Opt-in adicional: inspección dañada de dos unidades con evidencia PDF privada, acuse recuperable y lectura segura del titular.' }
if ($ReturnReintegration) { Write-Output 'Opt-in adicional: reincorporación de dos unidades conformes al destino acreditado, con entrada, movimiento y acuse conciliados.' }
if ($ReturnClose) { Write-Output 'Opt-in adicional: cierre de devolución resuelta con rechazo y faltante, acuse recuperable y lectura por el titular.' }
if ($ReturnRejection) { Write-Output 'Opt-in adicional: rechazo administrativo de la línea dañada con evidencia previa, acuse y retención de control preservada.' }
if ($ReturnHold) { Write-Output 'Opt-in adicional: retención de dos unidades con evidencia previa en cuarentena acreditada, entrada y movimiento bloqueados.' }
if ($ReturnDecline) { Write-Output 'Opt-in adicional: denegación de una solicitud de tres unidades antes de autorizar o registrar llegada.' }
if ($ReturnEvidenceRead) { Write-Output 'Opt-in adicional: descarga de evidencia PDF con integridad, pareja vigente y una cola de revisión sin destino de cuarentena.' }
if ($ReturnReinspection) { Write-Output 'Opt-in adicional: reinspección de dos unidades con expediente cerrado, acuse recuperable y conservación del PDF y la cuarentena.' }
if ($ReturnHeldRelease) { Write-Output 'Opt-in adicional: liberación de dos unidades retenidas con conformidad y evidencia previas, traslado y desbloqueo en destino acreditado.' }
if ($PortalReturnDecision) { Write-Output 'Opt-in adicional: conformidad del titular tras inspección de la devolución, comunicación visible y acuse recuperable.' }
if ($GuidedPalletReceipt) { Write-Output 'Opt-in adicional: recepción intacta de palés completos y pico. El consumidor es el único escritor.' }
if ($BlindCountStart) { Write-Output 'Alta ciega: una zona, dos operarios, recibo recuperado, lectura de las tareas y retirada.' }
if ($CountDiscrepancies) { Write-Output 'Opt-in adicional: discrepancias de recuentos cerrados con auditoría de solo lectura.' }
if ($CountDiscrepancyApproval) { Write-Output 'Aprobación de discrepancia: 24 a 18 unidades, comprobante, ajuste único y retirada.' }
if ($PackingRead) { Write-Output 'Opt-in adicional: lectura de packing.' }
if ($PackingParcel) { Write-Output 'Opt-in adicional: alta de un bulto y recuperación desde el consumidor.' }
if ($PackingConfirm) { Write-Output 'Opt-in adicional: confirmación de Packing y recuperación desde el consumidor.' }
if ($PackingMixed) { Write-Output 'Opt-in adicional: Picking entregado a Packing, bulto mixto de 3+4 y ordinario de 6, cierre y recuperación desde el consumidor.' }
if ($PackingLabels) { Write-Output 'Opt-in adicional: lectura de etiquetas internas paginada, exclusión de anulados y control de otra pareja.' }
if ($PackingBarcodePreview) { Write-Output 'Packing: geometría Code 39 de un bulto activo ya embalado, control anulado y pareja ajena; consulta de solo lectura.' }
if ($DispatchDeliveryNote) { Write-Output 'Expediciones: un albarán PDF del WMS, pareja ajena denegada, una auditoría de descarga y cero movimientos nuevos.' }
if ($PackingReopen) { Write-Output 'Opt-in adicional: reapertura supervisora, dos bultos conservados y comprobante en otra sesión.' }
if ($PackingHandoff) {
    Write-Output 'Entrega de Packing: dos bultos ya embalados, 13 unidades, una salida en preparación y comprobante recuperado. Sin manifiesto ni envío.'
}
if ($PackingAudit) { Write-Output 'Auditoría de Packing: lectura supervisora de cuatro eventos canónicos, denegación de rol y pareja ajena, huellas intactas y retirada.' }
if ($PackingVoid) { Write-Output 'Opt-in adicional: anulación de un bulto, acuse en otra sesión, saldo de 7 unidades y preservación del otro bulto.' }
if ($PutawayConfirm) { Write-Output 'Opt-in adicional: confirmación de ubicación guiada.' }
if ($ShipmentDetail -and !$AgendaBlind) { throw 'El detalle de expedición requiere la ventana AgendaBlind.' }
if ($ShipmentDetail) { Write-Output 'Opt-in adicional: detalle de expedición.' }
if ($DispatchLoadingRead -and !$AgendaBlind) { throw 'El ensayo de carga de vehículos requiere la ventana AgendaBlind.' }
if ($DispatchLoadingRead) { Write-Output 'Opt-in adicional: lectura y cotejo de carga de vehículos.' }
if ($DispatchDeparture) { Write-Output 'Expedición de un manifiesto ya firmado, 10 unidades descontadas y comprobante recuperado. La cola de esta cohorte se comprueba y retira sin ejecutar trabajos.' }
if ($InventoryMovementHistory -and !$AgendaBlind) { throw 'El ensayo del histórico de inventario requiere la ventana AgendaBlind.' }
if ($InventoryMovementHistory) { Write-Output 'Opt-in adicional: histórico de movimientos de inventario.' }
if ($DraftEdit) { Write-Output 'Opt-in adicional: edición de borrador del titular.' }
if ($DraftSubmit) { Write-Output 'Opt-in adicional: envío de borrador del titular.' }
if ($PortalIncidentCases) { Write-Output 'Opt-in adicional: casos de incidencia para clientes acreditados en el piloto de autoservicio.' }
if ($PortalIncidentCaseRead) { Write-Output 'Atención: lectura de casos generales e hilo paginado, delegación, ámbito y preservación de adjunto privado.' }
if ($AdminCaseRead) { Write-Output 'Atención Administración: lectura por cliente con pareja vigente, hilo paginado y preservación de datos privados.' }
if ($ExecutiveDailyOperations) { Write-Output 'Operaciones diarias: Dirección lee dos clientes activos por fecha; día ausente, cero registrado, ámbitos y conservación del WMS.' }
if ($ExecutiveShiftBoardProposals) { Write-Output 'Propuestas de turno: Dirección y Administración leen tres propuestas de la pareja acreditada; otro par y Almacén quedan excluidos.' }
if ($ExecutiveClientDirectory) { Write-Output 'Directorio ejecutivo: dos clientes activos de Administración, tres activos de Dirección, paginación y preservación de contactos y datos.' }
if ($ExecutiveClientCapacity) { Write-Output 'Clientes a capacidad: dos parejas vigentes con ubicaciones acreditadas y una pareja activa fuera de ámbito.' }
if ($BookingOperation) { Write-Output 'Citas de Almacén: inicio y cierre de una cita interna, dos acuses y aviso final solo en base de datos en cola privada.' }
if ($BookingLifecycle) { Write-Output 'Ciclo de Agenda: solicitud, planificación y aprobación de una cita, entrega privada de aprobación y lectura por el titular. El trabajo general de alta queda aislado.' }
if ($ExecutiveShiftBoard) { Write-Output 'Panel de turno: tres tareas de una pareja expresa, incidencia y toma vencida, filtros y conservación de datos.' }
if ($AdminCaseReply) { Write-Output 'Atención Administración: una respuesta, cambio a En atención, asignación, acuse y aviso interno a la titular.' }
if ($PortalCaseNoticeRead) { Write-Output 'Atención: listado de avisos personales, un marcado y repetición con la misma fecha.' }
if ($PortalCaseOpening) { Write-Output 'Atención: una delegada abre un caso general de servicio, recupera su acuse y su titular relee el caso.' }
if ($PortalOrderCancellation) { Write-Output 'Pedidos: una cancelación del titular, comprobante recuperado, controles ajenos e inventario intacto.' }
if ($PortalIncidentCaseAttachmentRead) { Write-Output 'Atención: descarga privada por titular y delegada, controles de autorización, bytes y cierre de la cohorte.' }
if ($PortalCaseReply) { Write-Output 'Atención: una respuesta de la delegada, comprobante recuperado y caso Resuelto de control conservado.' }
if ($ExperienceRecognition) { Write-Output 'Opt-in adicional: lectura y auditoría de reconocimientos de Experience.' }
if ($InboundAlertPreferences) { Write-Output 'Opt-in adicional: consentimiento de avisos de recepción LAB por sesión.' }
if ($PortalReturnRequest) { Write-Output 'Devoluciones: solicitud recuperable de una unidad, comprobante, auditoría de existencias y retirada.' }
if ($PortalReturnRequestRace) { Write-Output 'Devoluciones: dos conexiones MySQL, 6 + 3 contra 8, un alta, saldo 2 y retirada de la cohorte.' }
if ($PortalReturns) { Write-Output 'Devoluciones: consulta en autoservicio general sintético.' }
if ($PortalReturnsPilot) { Write-Output 'Devoluciones: verificación del cierre en piloto sintético.' }
if ($LocationCapacity) {
    Write-Output 'Capacidad: dos calles sintéticas, filtro/página, denegación compartida y por perfil, auditoría y retirada de ámbitos.'
}
if ($Mode -eq 'Plan') { return }
if ($AgendaBlind -and !$GroupCohort) { throw 'Agenda e inventario requieren una cohorte sintética nueva.' }
if ($ExperienceRecognition -and !$GroupCohort) { throw 'Experience requiere una cohorte sintética nueva.' }
if ($runPortalReturns -and !$GroupCohort) { throw 'Devoluciones requiere una cohorte sintética nueva.' }

$worktreesDirectory = Split-Path -Parent $groupTree
$centralDirectory = Split-Path -Parent $worktreesDirectory
if ((Split-Path -Leaf $worktreesDirectory) -ne 'WORKTREES' -or
    (Split-Path -Leaf $centralDirectory) -ne 'SERVIDOR MAXIMO WMS') {
    throw 'La ventana solo funciona desde un worktree del servidor central.'
}
if ($ConsumerScript) {
    if (!$GroupCohort) { throw 'El recorrido del consumidor requiere una cohorte sintética nueva.' }
    $consumer = (Resolve-Path -LiteralPath $ConsumerScript).ProviderPath
    $worktreesPrefix = $worktreesDirectory + [IO.Path]::DirectorySeparatorChar
    if (!$consumer.StartsWith($worktreesPrefix, [StringComparison]::OrdinalIgnoreCase) -or
        [IO.Path]::GetExtension($consumer) -ne '.ps1' -or
        (Get-Item -LiteralPath $consumer).Attributes.HasFlag([IO.FileAttributes]::ReparsePoint)) {
        throw 'El guion de consumidor debe ser un .ps1 local de WORKTREES.'
    }
}

$groupMutex = [Threading.Mutex]::new($false, 'MAXIMO_WMS_MOBILE_GROUPED_WINDOW')
$groupWindowLocked = $false
try {
    $groupWindowLocked = $groupMutex.WaitOne(0)
    if (!$groupWindowLocked) { throw 'Ya hay una ventana agrupada en ejecución.' }

    $runner = Join-Path $centralDirectory 'LAB/WMS-MOBILE/lab.ps1'
    . $runner -Action Status
    Assert-LabHttpTestReady
    if ((& git -C $repo rev-parse HEAD) -ne $groupBaseline -or (& git -C $repo status --porcelain)) {
        throw 'El clon activo debe estar limpio en el corte de retorno.'
    }
    $workerBefore = (Read-ManagedProcess 'mysql').Id
    $uuidBefore = Assert-DatabaseIdentity -PassThru
    $index = Join-Path $web 'index.html'
    $indexBefore = (Get-FileHash -LiteralPath $index -Algorithm SHA256).Hash

    $branchName = & git -C $repo branch --list $groupBranch
    if (!$branchName) {
        & git -C $repo branch $groupBranch $GroupCommit
        if ($LASTEXITCODE -ne 0) { throw 'No se pudo preparar la referencia local de la ventana.' }
    }
    if ((& git -C $repo rev-parse $groupBranch) -ne $GroupCommit) {
        throw 'La rama de ventana ya existe en otro commit.'
    }

    $script:mobileGroupedExistingEnvironment = (Get-Command Get-WmsEnvironment -CommandType Function).ScriptBlock
    $script:mobileGroupedEnabled = $false
    $script:mobileGroupedPicking = $PickingPlanning.IsPresent
    $script:mobileGroupedPickingExecute = $PickingExecute.IsPresent
    $script:mobileGroupedPickingMulti = $PickingMulti.IsPresent
    $script:mobileGroupedPickingShortage = $PickingShortage.IsPresent
    $script:mobileGroupedPickingRelease = $PickingRelease.IsPresent
    $script:mobileGroupedPickingShortageReview = $PickingShortageReview.IsPresent
    $script:mobileGroupedPickingShortageReconciliation = $PickingShortageReconciliation.IsPresent
    $script:mobileGroupedPickingShortageRepeat = $PickingShortageRecountRepeat.IsPresent
    $script:mobileGroupedDispatchDeparture = $DispatchDeparture.IsPresent
    $script:mobileGroupedReceiptQuarantineRead = $ReceiptQuarantineRead.IsPresent
    $script:mobileGroupedReceiptQuarantineRelease = $ReceiptQuarantineRelease.IsPresent
    $script:mobileGroupedGuidedReceipt = $GuidedReceipt.IsPresent
    $script:mobileGroupedReceiptTaskCreation = $ReceiptTaskCreation.IsPresent
    $script:mobileGroupedReceiptCheckCompletion = $ReceiptCheckCompletion.IsPresent
    $script:mobileGroupedReceiptCheckRelease = $ReceiptCheckRelease.IsPresent
    $script:mobileGroupedReceiptCheckDocument = $ReceiptCheckDocument.IsPresent
    $script:mobileGroupedReceiptCheckIncident = $ReceiptCheckIncident.IsPresent
    $script:mobileGroupedReceiptCheckIncidentResolution = $ReceiptCheckIncidentResolution.IsPresent
    $script:mobileGroupedReceiptCheckResume = $ReceiptCheckResume.IsPresent
    $script:mobileGroupedReceiptCheckLifecycle = $ReceiptCheckLifecycle.IsPresent
    $script:mobileGroupedReceiptCheckHistory = $ReceiptCheckHistory.IsPresent
    $script:mobileGroupedSupervisorTaskAssignment = $SupervisorTaskAssignment.IsPresent
    $script:mobileGroupedSupervisorTaskReassignment = $SupervisorTaskReassignment.IsPresent
    $script:mobileGroupedSupervisorReturnAuthorization = $SupervisorReturnAuthorization.IsPresent
    $script:mobileGroupedBookingApproval = $BookingApproval.IsPresent
    $script:mobileGroupedBookingRejection = $BookingRejection.IsPresent
    $script:mobileGroupedBookingCancellation = $BookingCancellation.IsPresent
    $script:mobileGroupedBookingSubmission = $BookingSubmission.IsPresent
    $script:mobileGroupedBookingPlanning = $BookingPlanning.IsPresent
    $script:mobileGroupedReturnArrival = $ReturnArrival.IsPresent
    $script:mobileGroupedReturnReceiving = $ReturnReceiving.IsPresent
    $script:mobileGroupedReturnInspection = $ReturnInspection.IsPresent
    $script:mobileGroupedReturnInspectionEvidence = $ReturnInspectionEvidence.IsPresent
    $script:mobileGroupedReturnReintegration = $ReturnReintegration.IsPresent
    $script:mobileGroupedReturnClosure = $ReturnClose.IsPresent
    $script:mobileGroupedReturnRejection = $ReturnRejection.IsPresent
    $script:mobileGroupedReturnHold = $ReturnHold.IsPresent
    $script:mobileGroupedReturnEvidenceRead = $ReturnEvidenceRead.IsPresent
    $script:mobileGroupedReturnReinspection = $ReturnReinspection.IsPresent
    $script:mobileGroupedReturnHeldRelease = $ReturnHeldRelease.IsPresent
    $script:mobileGroupedReturnDecline = $ReturnDecline.IsPresent
    $script:mobileGroupedPortalReturnDecision = $PortalReturnDecision.IsPresent
    $script:mobileGroupedGuidedPalletReceipt = $GuidedPalletReceipt.IsPresent
    $script:mobileGroupedCountDiscrepancies = $CountDiscrepancies.IsPresent
    $script:mobileGroupedCountApproval = $CountDiscrepancyApproval.IsPresent
    $script:mobileGroupedBlindCountStart = $BlindCountStart.IsPresent
    $script:mobileGroupedPacking = $PackingRead.IsPresent
    $script:mobileGroupedPackingParcel = $PackingParcel.IsPresent
    $script:mobileGroupedPackingConfirm = $PackingConfirm.IsPresent
    $script:mobileGroupedPackingMixed = $PackingMixed.IsPresent
    $script:mobileGroupedPackingLabels = $PackingLabels.IsPresent
    $script:mobileGroupedPackingBarcodePreview = $PackingBarcodePreview.IsPresent
    $script:mobileGroupedDispatchDeliveryNote = $DispatchDeliveryNote.IsPresent
    $script:mobileGroupedPackingHandoff = $PackingHandoff.IsPresent
    $script:mobileGroupedPackingAudit = $PackingAudit.IsPresent
    $script:mobileGroupedPackingVoid = $PackingVoid.IsPresent
    $script:mobileGroupedPackingReopen = $PackingReopen.IsPresent
    $script:mobileGroupedDispatchLoading = $DispatchLoadingRead.IsPresent
    $script:mobileGroupedInventoryHistory = $InventoryMovementHistory.IsPresent
    $script:mobileGroupedCapture = $BlindCapture.IsPresent
    $script:mobileGroupedPutaway = $PutawayConfirm.IsPresent
    $script:mobileGroupedDraftEdit = $DraftEdit.IsPresent
    $script:mobileGroupedDraftSubmit = $DraftSubmit.IsPresent
    $script:mobileGroupedPortalIncidentCases = $PortalIncidentCases.IsPresent
    $script:mobileGroupedPortalIncidentCaseRead = $runPortalCaseReading
    $script:mobileGroupedAdminCaseRead = $AdminCaseRead.IsPresent
    $script:mobileGroupedAdminCaseReply = $AdminCaseReply.IsPresent
    $script:mobileGroupedPortalCaseNoticeRead = $PortalCaseNoticeRead.IsPresent
    $script:mobileGroupedPortalCaseOpening = $PortalCaseOpening.IsPresent
    $script:mobileGroupedPortalOrderCancellation = $PortalOrderCancellation.IsPresent
    $script:mobileGroupedPortalBookingNotices = $PortalBookingNotices.IsPresent
    $script:mobileGroupedPortalIncidentCaseAttachmentRead = $PortalIncidentCaseAttachmentRead.IsPresent
    $script:mobileGroupedPortalCaseReply = $PortalCaseReply.IsPresent
    $script:mobileGroupedPortalReturnsMode = if ($PortalReturnRequestRace) { 'request-race' } elseif ($PortalReturnRequest) { 'request' } elseif ($PortalReturnsPilot) { 'pilot' } elseif ($PortalReturns) { 'general' } else { '' }
    $script:mobileGroupedInboundAlertPreferences = $InboundAlertPreferences.IsPresent
    $script:mobileGroupedLocationCapacity = $LocationCapacity.IsPresent
    $script:mobileGroupedExecutiveClientDirectory = $ExecutiveClientDirectory.IsPresent
    $script:mobileGroupedExecutiveShiftBoardProposals = $ExecutiveShiftBoardProposals.IsPresent
    $script:mobileGroupedExecutiveDailyOperations = $ExecutiveDailyOperations.IsPresent
    $script:mobileGroupedExecutiveClientCapacity = $ExecutiveClientCapacity.IsPresent
    $script:mobileGroupedBookingOperation = $BookingOperation.IsPresent
    $script:mobileGroupedBookingLifecycle = $BookingLifecycle.IsPresent
    $script:mobileGroupedExecutiveShiftBoard = $ExecutiveShiftBoard.IsPresent
    function Get-WmsEnvironment {
        $environment = & $script:mobileGroupedExistingEnvironment
        if ($script:mobileGroupedEnabled) {
            $environment.WMS_MOBILE_LAB_VARIANT = 'grouped'
            $environment.WMS_PUTAWAY_LABORATORY = 'true'
            $environment.OPENAI_API_KEY = ''
            $environment.GOOGLE_CALENDAR_ENABLED = 'false'
            $environment.WMS_MOBILE_GROUP_BOOKING_APPROVAL = if ($script:mobileGroupedBookingApproval) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_BOOKING_APPROVAL = $environment.WMS_MOBILE_GROUP_BOOKING_APPROVAL
            $environment.WMS_MOBILE_GROUP_BOOKING_REJECTION = if ($script:mobileGroupedBookingRejection) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_BOOKING_REJECTION = $environment.WMS_MOBILE_GROUP_BOOKING_REJECTION
            $environment.WMS_MOBILE_GROUP_BOOKING_CANCELLATION = if ($script:mobileGroupedBookingCancellation) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PORTAL_BOOKING_CANCELLATION = $environment.WMS_MOBILE_GROUP_BOOKING_CANCELLATION
            $environment.WMS_MOBILE_GROUP_BOOKING_SUBMISSION = if ($script:mobileGroupedBookingSubmission) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PORTAL_BOOKING_SUBMISSION = $environment.WMS_MOBILE_GROUP_BOOKING_SUBMISSION
            $environment.WMS_MOBILE_GROUP_BOOKING_PLANNING = if ($script:mobileGroupedBookingPlanning) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_BOOKING_PLANNING = $environment.WMS_MOBILE_GROUP_BOOKING_PLANNING
            $environment.WMS_MOBILE_LAB_BOOKING_OPERATION = if ($script:mobileGroupedBookingOperation) { 'true' } else { 'false' }
            if ($runBookingWindow) {
                $environment.QUEUE_CONNECTION = 'database'
                $environment.DB_QUEUE_CONNECTION = $environment.DB_CONNECTION
                $environment.DB_QUEUE_TABLE = 'jobs'
                $environment.DB_QUEUE = 'mobile-booking-' + $bookingAction + '-' + $GroupCohort.ToLowerInvariant()
            }
            if ($script:mobileGroupedBookingOperation) {
                $environment.QUEUE_CONNECTION = 'database'
                $environment.DB_QUEUE_CONNECTION = $environment.DB_CONNECTION
                $environment.DB_QUEUE_TABLE = 'jobs'
                $environment.DB_QUEUE = 'mobile-booking-operation-' + $GroupCohort.ToLowerInvariant()
            }
            if ($script:mobileGroupedBookingLifecycle) {
                $environment.WMS_MOBILE_GROUP_BOOKING_LIFECYCLE = 'true'
                $environment.WMS_MOBILE_LAB_BOOKING_APPROVAL = 'true'
                $environment.WMS_MOBILE_LAB_PORTAL_BOOKING_SUBMISSION = 'true'
                $environment.WMS_MOBILE_LAB_BOOKING_PLANNING = 'true'
                $environment.QUEUE_CONNECTION = 'database'
                $environment.DB_QUEUE_CONNECTION = $environment.DB_CONNECTION
                $environment.DB_QUEUE_TABLE = 'jobs'
                $environment.DB_QUEUE = 'mobile-booking-lifecycle-' + $GroupCohort.ToLowerInvariant()
            }
            $environment.WMS_MOBILE_LAB_PORTAL_DRAFT_EDIT = if ($script:mobileGroupedDraftEdit) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PORTAL_DRAFT_SUBMIT = if ($script:mobileGroupedDraftSubmit) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PORTAL_INCIDENT_CASES = if ($script:mobileGroupedPortalIncidentCases) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PORTAL_CASES_READ = if ($script:mobileGroupedPortalIncidentCaseRead -or $script:mobileGroupedPortalCaseReply -or $script:mobileGroupedAdminCaseReply -or $script:mobileGroupedPortalCaseNoticeRead -or $script:mobileGroupedPortalCaseOpening) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PORTAL_CASE_OPENING = if ($script:mobileGroupedPortalCaseOpening) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PORTAL_ORDER_CANCELLATION = if ($script:mobileGroupedPortalOrderCancellation) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PORTAL_BOOKING_NOTICES_READ = if ($script:mobileGroupedPortalBookingNotices -or $script:mobileGroupedBookingLifecycle) { 'true' } else { 'false' }
            if ($script:mobileGroupedPortalBookingNotices) {
                $environment.QUEUE_CONNECTION = 'database'
                $environment.DB_QUEUE_CONNECTION = $environment.DB_CONNECTION
                $environment.DB_QUEUE_TABLE = 'jobs'
                $environment.DB_QUEUE = 'mobile-portal-booking-notices-' + $GroupCohort.ToLowerInvariant()
            }
            if ($script:mobileGroupedPortalOrderCancellation) {
                $environment.QUEUE_CONNECTION = 'database'
                $environment.DB_QUEUE_CONNECTION = $environment.DB_CONNECTION
                $environment.DB_QUEUE_TABLE = 'jobs'
                $environment.DB_QUEUE = 'mobile-portal-order-cancellation-' + $GroupCohort.ToLowerInvariant()
            }
            $environment.WMS_MOBILE_LAB_PORTAL_CASE_NOTICES_READ = if ($script:mobileGroupedPortalCaseNoticeRead) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_ADMIN_PORTAL_CASES_READ = if ($script:mobileGroupedAdminCaseRead -or $script:mobileGroupedAdminCaseReply) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_ADMIN_PORTAL_CASE_REPLY = if ($script:mobileGroupedAdminCaseReply) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PORTAL_CASE_ATTACHMENTS_READ = if ($script:mobileGroupedPortalIncidentCaseAttachmentRead) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PORTAL_CASE_REPLY = if ($script:mobileGroupedPortalCaseReply) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_INBOUND_ALERT_PREFERENCES = if ($script:mobileGroupedInboundAlertPreferences) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_LOCATION_CAPACITY = if ($script:mobileGroupedLocationCapacity -or $script:mobileGroupedExecutiveClientCapacity) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_EXECUTIVE_SHIFT_BOARD_PROPOSALS = if ($script:mobileGroupedExecutiveShiftBoardProposals) { 'true' } else { 'false' }
            if ($script:mobileGroupedExecutiveShiftBoardProposals) {
                $environment.QUEUE_CONNECTION = 'database'
                $environment.DB_QUEUE_CONNECTION = $environment.DB_CONNECTION
                $environment.DB_QUEUE_TABLE = 'jobs'
                $environment.DB_QUEUE = 'mobile-executive-shift-proposals-' + $GroupCohort.ToLowerInvariant()
                $environment.DECA_DISPATCH_ENABLED = 'false'
            }
            $environment.WMS_MOBILE_LAB_EXECUTIVE_DAILY_OPERATIONS = if ($script:mobileGroupedExecutiveDailyOperations) { 'true' } else { 'false' }
            if ($script:mobileGroupedExecutiveDailyOperations) {
                $environment.QUEUE_CONNECTION = 'database'
                $environment.DB_QUEUE_CONNECTION = $environment.DB_CONNECTION
                $environment.DB_QUEUE_TABLE = 'jobs'
                $environment.DB_QUEUE = 'mobile-executive-daily-operations-' + $GroupCohort.ToLowerInvariant()
            }
            $environment.WMS_MOBILE_LAB_EXECUTIVE_CLIENT_DIRECTORY = if ($script:mobileGroupedExecutiveClientDirectory -or $script:mobileGroupedExecutiveClientCapacity -or $script:mobileGroupedExecutiveDailyOperations) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_GROUP_EXECUTIVE_CLIENT_CAPACITY = if ($script:mobileGroupedExecutiveClientCapacity) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_EXECUTIVE_SHIFT_BOARD = if ($script:mobileGroupedExecutiveShiftBoard) { 'true' } else { 'false' }
            if ($script:mobileGroupedExecutiveShiftBoard) {
                $environment.QUEUE_CONNECTION = 'database'
                $environment.DB_QUEUE_CONNECTION = $environment.DB_CONNECTION
                $environment.DB_QUEUE_TABLE = 'jobs'
                $environment.DB_QUEUE = 'mobile-executive-shift-' + $GroupCohort.ToLowerInvariant()
                $environment.WMS_TASK_ASSIGNMENT_TTL_SECONDS = '300'
            }
            if ($script:mobileGroupedExecutiveClientDirectory -or $script:mobileGroupedExecutiveClientCapacity) {
                $environment.QUEUE_CONNECTION = 'database'
                $environment.DB_QUEUE_CONNECTION = $environment.DB_CONNECTION
                $environment.DB_QUEUE_TABLE = 'jobs'
                $environment.DB_QUEUE = 'mobile-executive-clients-' + $GroupCohort.ToLowerInvariant()
            }
            if ($runPortalCaseWindow) {
                $environment.WMS_CLIENT_PORTAL_SELF_SERVICE_ENABLED = 'true'
                $environment.WMS_CLIENT_PORTAL_SELF_SERVICE_PILOT_ONLY = 'true'
            }
            if ($runPortalCaseWindow -and !$script:mobileGroupedPortalIncidentCases) {
                $environment.QUEUE_CONNECTION = 'database'
                $environment.DB_QUEUE_CONNECTION = $environment.DB_CONNECTION
                $environment.DB_QUEUE_TABLE = 'jobs'
                $caseAction = if ($script:mobileGroupedPortalCaseOpening) { 'opening' }
                    elseif ($script:mobileGroupedPortalCaseNoticeRead) { 'notices' }
                    elseif ($script:mobileGroupedAdminCaseReply) { 'admin-reply' }
                    elseif ($script:mobileGroupedAdminCaseRead) { 'admin-read' }
                    elseif ($script:mobileGroupedPortalCaseReply) { 'reply' } else { 'read' }
                $environment.DB_QUEUE = 'mobile-portal-cases-' + $caseAction + '-' + $GroupCohort.ToLowerInvariant()
            }
            $environment.WMS_MOBILE_GROUP_SUPERVISOR_RETURN_AUTHORIZATION = if ($script:mobileGroupedSupervisorReturnAuthorization) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RETURN_AUTHORIZATION = $environment.WMS_MOBILE_GROUP_SUPERVISOR_RETURN_AUTHORIZATION
            $environment.WMS_MOBILE_GROUP_RETURN_ARRIVAL = if ($script:mobileGroupedReturnArrival) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RETURN_ARRIVAL = $environment.WMS_MOBILE_GROUP_RETURN_ARRIVAL
            $environment.WMS_MOBILE_GROUP_RETURN_RECEIVING = if ($script:mobileGroupedReturnReceiving) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RETURN_RECEIVING = $environment.WMS_MOBILE_GROUP_RETURN_RECEIVING
            $environment.WMS_MOBILE_GROUP_RETURN_INSPECTION = if ($script:mobileGroupedReturnInspection) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RETURN_INSPECTION = $environment.WMS_MOBILE_GROUP_RETURN_INSPECTION
            $environment.WMS_MOBILE_GROUP_RETURN_INSPECTION_EVIDENCE = if ($script:mobileGroupedReturnInspectionEvidence) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RETURN_INSPECTION_EVIDENCE = $environment.WMS_MOBILE_GROUP_RETURN_INSPECTION_EVIDENCE
            $environment.WMS_MOBILE_GROUP_RETURN_REINTEGRATION = if ($script:mobileGroupedReturnReintegration) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RETURN_REINTEGRATION = $environment.WMS_MOBILE_GROUP_RETURN_REINTEGRATION
            $environment.WMS_MOBILE_GROUP_RETURN_CLOSURE = if ($script:mobileGroupedReturnClosure) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RETURN_CLOSURE = $environment.WMS_MOBILE_GROUP_RETURN_CLOSURE
            $environment.WMS_MOBILE_GROUP_RETURN_REJECTION = if ($script:mobileGroupedReturnRejection) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RETURN_REJECTION = $environment.WMS_MOBILE_GROUP_RETURN_REJECTION
            $environment.WMS_MOBILE_GROUP_RETURN_HOLD = if ($script:mobileGroupedReturnHold) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RETURN_HOLD = if ($script:mobileGroupedReturnHold -or $script:mobileGroupedReturnEvidenceRead) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_GROUP_RETURN_EVIDENCE_READ = if ($script:mobileGroupedReturnEvidenceRead) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RETURN_EVIDENCE_READ = if ($script:mobileGroupedReturnEvidenceRead -or $script:mobileGroupedReturnReinspection) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_GROUP_RETURN_REINSPECTION = if ($script:mobileGroupedReturnReinspection) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RETURN_REINSPECTION = $environment.WMS_MOBILE_GROUP_RETURN_REINSPECTION
            $environment.WMS_MOBILE_GROUP_RETURN_HELD_RELEASE = if ($script:mobileGroupedReturnHeldRelease) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RETURN_HELD_RELEASE = $environment.WMS_MOBILE_GROUP_RETURN_HELD_RELEASE
            $environment.WMS_MOBILE_GROUP_RETURN_DECLINE = if ($script:mobileGroupedReturnDecline) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RETURN_DECLINE = $environment.WMS_MOBILE_GROUP_RETURN_DECLINE
            if ($script:mobileGroupedReturnReintegration -or $script:mobileGroupedReturnHold -or $script:mobileGroupedReturnReinspection -or $script:mobileGroupedReturnHeldRelease) {
                $environment.QUEUE_CONNECTION = 'database'
                $environment.DB_QUEUE_CONNECTION = $environment.DB_CONNECTION
                $environment.DB_QUEUE_TABLE = 'jobs'
                $returnStockAction = if ($script:mobileGroupedReturnHeldRelease) { 'held-release' }
                    elseif ($script:mobileGroupedReturnReinspection) { 'reinspection' }
                    elseif ($script:mobileGroupedReturnHold) { 'hold' } else { 'reintegration' }
                $environment.DB_QUEUE = 'mobile-return-' + $returnStockAction + '-' + $GroupCohort.ToLowerInvariant()
            }
            $environment.WMS_MOBILE_GROUP_PORTAL_RETURN_DECISION = if ($script:mobileGroupedPortalReturnDecision) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PORTAL_RETURN_DECISION = $environment.WMS_MOBILE_GROUP_PORTAL_RETURN_DECISION
            if ($runGroupedReturn) {
                $environment.WMS_CLIENT_PORTAL_SELF_SERVICE_ENABLED = 'true'
                $environment.WMS_CLIENT_PORTAL_SELF_SERVICE_PILOT_ONLY = 'false'
            }
            $environment.WMS_MOBILE_LAB_PORTAL_RETURN_REQUESTS = if ($script:mobileGroupedPortalReturnsMode -in @('request', 'request-race')) { 'true' } else { 'false' }
            if ($script:mobileGroupedPortalReturnsMode) {
                $environment.WMS_CLIENT_PORTAL_SELF_SERVICE_ENABLED = 'true'
                $environment.WMS_CLIENT_PORTAL_SELF_SERVICE_PILOT_ONLY = if ($script:mobileGroupedPortalReturnsMode -eq 'pilot') { 'true' } else { 'false' }
            }
            $environment.WMS_MOBILE_LAB_PACKING_READ = if ($script:mobileGroupedPacking -or $script:mobileGroupedPackingMixed -or
                $script:mobileGroupedPackingLabels -or $script:mobileGroupedPackingHandoff -or $script:mobileGroupedPackingBarcodePreview -or $script:mobileGroupedPackingAudit -or $script:mobileGroupedPackingVoid -or $script:mobileGroupedPackingReopen) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PACKING_PARCEL = if ($script:mobileGroupedPackingParcel -or $script:mobileGroupedPackingMixed) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PACKING_CONFIRM = if ($script:mobileGroupedPackingConfirm -or $script:mobileGroupedPackingMixed) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_GROUP_PACKING_MIXED = if ($script:mobileGroupedPackingMixed) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PACKING_PARCEL_MIXED = $environment.WMS_MOBILE_GROUP_PACKING_MIXED
            $environment.WMS_MOBILE_GROUP_PACKING_LABELS = if ($script:mobileGroupedPackingLabels) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PACKING_LABELS_READ = if ($script:mobileGroupedPackingLabels -or $script:mobileGroupedPackingBarcodePreview) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_DISPATCH_DELIVERY_NOTE = if ($script:mobileGroupedDispatchDeliveryNote) { 'true' } else { 'false' }
            if ($script:mobileGroupedDispatchDeliveryNote) {
                $environment.QUEUE_CONNECTION = 'database'
                $environment.DB_QUEUE_CONNECTION = $environment.DB_CONNECTION
                $environment.DB_QUEUE_TABLE = 'jobs'
                $environment.DB_QUEUE = 'mobile-dispatch-delivery-note-' + $GroupCohort.ToLowerInvariant()
            }
            $environment.WMS_MOBILE_LAB_PACKING_BARCODE_PREVIEW = if ($script:mobileGroupedPackingBarcodePreview) { 'true' } else { 'false' }
            if ($script:mobileGroupedPackingBarcodePreview) {
                $environment.WMS_PICKING_LABORATORY = 'true'
                $environment.DECA_DISPATCH_ENABLED = 'false'
                $environment.QUEUE_CONNECTION = 'database'
                $environment.DB_QUEUE_CONNECTION = $environment.DB_CONNECTION
                $environment.DB_QUEUE_TABLE = 'jobs'
                $environment.DB_QUEUE = 'mobile-packing-barcode-preview-' + $GroupCohort.ToLowerInvariant()
            }
            $environment.WMS_MOBILE_GROUP_PACKING_REOPEN = if ($script:mobileGroupedPackingReopen) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PACKING_REOPEN = $environment.WMS_MOBILE_GROUP_PACKING_REOPEN
            if ($script:mobileGroupedPackingMixed -or $script:mobileGroupedPackingLabels -or $script:mobileGroupedPackingReopen) { $environment.WMS_PICKING_LABORATORY = 'true' }
            $environment.WMS_MOBILE_GROUP_PACKING = if ($script:mobileGroupedPacking) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PACKING_HANDOFF = if ($script:mobileGroupedPackingHandoff) { 'true' } else { 'false' }
            if ($script:mobileGroupedPackingHandoff) {
                $environment.WMS_PICKING_LABORATORY = 'true'
                $environment.DECA_DISPATCH_ENABLED = 'false'
            }
            $environment.WMS_MOBILE_GROUP_PACKING_AUDIT = if ($script:mobileGroupedPackingAudit) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PACKING_AUDIT_READ = $environment.WMS_MOBILE_GROUP_PACKING_AUDIT
            if ($script:mobileGroupedPackingMixed -or $script:mobileGroupedPackingLabels -or $script:mobileGroupedPackingAudit -or $script:mobileGroupedPackingVoid) {
                $environment.WMS_PICKING_LABORATORY = 'true'
            }
            $environment.WMS_MOBILE_GROUP_PACKING_VOID = if ($script:mobileGroupedPackingVoid) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PACKING_PARCEL_VOID = $environment.WMS_MOBILE_GROUP_PACKING_VOID
            $environment.WMS_MOBILE_LAB_DISPATCH_LOADING_READ = if ($script:mobileGroupedDispatchLoading) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_DISPATCH_DEPARTURE = if ($script:mobileGroupedDispatchDeparture) { 'true' } else { 'false' }
            if ($script:mobileGroupedDispatchDeparture) {
                $environment.DECA_DISPATCH_ENABLED = 'false'
                $environment.WMS_INTEGRATIONS_LAB_ENABLED = 'false'
                $environment.MAIL_MAILER = 'array'
                $environment.BREVO_ENABLED = 'false'
                $environment.GOOGLE_CALENDAR_ENABLED = 'false'
                $environment.OPENAI_API_KEY = ''
                $environment.QUEUE_CONNECTION = 'database'
                $environment.DB_QUEUE_CONNECTION = $environment.DB_CONNECTION
                $environment.DB_QUEUE_TABLE = 'jobs'
                $environment.DB_QUEUE = 'mobile-dispatch-departure-' + $GroupCohort.ToLowerInvariant()
            }
            if ($script:mobileGroupedDispatchLoading) { $environment.DECA_DISPATCH_ENABLED = 'false' }
            $environment.WMS_MOBILE_LAB_INVENTORY_MOVEMENT_HISTORY = if ($script:mobileGroupedInventoryHistory) { 'true' } else { 'false' }
            if ($script:mobileGroupedPutaway) {
                $environment.WMS_MOBILE_LAB_PUTAWAY_CONFIRM = 'true'
            }
            if ($script:mobileGroupedCapture) {
                $environment.WMS_MOBILE_LAB_BLIND_CAPTURE = 'true'
            }
            $environment.WMS_MOBILE_GROUP_PICKING_EXECUTE = if ($script:mobileGroupedPickingExecute) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_GROUP_PICKING_MULTI = if ($script:mobileGroupedPickingMulti) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PICKING_MULTI = $environment.WMS_MOBILE_GROUP_PICKING_MULTI
            $environment.WMS_MOBILE_LAB_PICKING_SHORTAGE = if ($script:mobileGroupedPickingShortage) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PICKING_RELEASE = if ($script:mobileGroupedPickingRelease) { 'true' } else { 'false' }
            if ($script:mobileGroupedPickingRelease) {
                $environment.WMS_PICKING_LABORATORY = 'true'
                $environment.WMS_MOBILE_LAB_PICKING_CONFIRM = 'true'
                $environment.WMS_TASK_ASSIGNMENT_TTL_SECONDS = '300'
                $environment.QUEUE_CONNECTION = 'database'
                $environment.DB_QUEUE_CONNECTION = $environment.DB_CONNECTION
                $environment.DB_QUEUE_TABLE = 'jobs'
                $environment.DB_QUEUE = 'mobile-picking-release-' + $GroupCohort.ToLowerInvariant()
            }
            $environment.WMS_MOBILE_LAB_PICKING_SHORTAGE_READ = if ($script:mobileGroupedPickingShortageReview -or $script:mobileGroupedPickingShortageReconciliation -or $script:mobileGroupedPickingShortageRepeat) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PICKING_SHORTAGE_RECONCILE = if ($script:mobileGroupedPickingShortageReconciliation) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_PICKING_SHORTAGE_REPEAT = if ($script:mobileGroupedPickingShortageRepeat) { 'true' } else { 'false' }
            if ($script:mobileGroupedPickingShortageReconciliation -or $script:mobileGroupedPickingShortageRepeat) {
                $environment.WMS_PICKING_LABORATORY = 'true'
                $environment.QUEUE_CONNECTION = 'database'
                $environment.DB_QUEUE_CONNECTION = $environment.DB_CONNECTION
                $environment.DB_QUEUE_TABLE = 'jobs'
                $queuePrefix = if ($script:mobileGroupedPickingShortageRepeat) { 'mobile-picking-shortage-recount-repeat-' } else { 'mobile-picking-shortage-reconciliation-' }
                $environment.DB_QUEUE = $queuePrefix + $GroupCohort.ToLowerInvariant()
            }
            $environment.WMS_MOBILE_LAB_RECEIPT_QUARANTINE_READ = if ($script:mobileGroupedReceiptQuarantineRead -or $script:mobileGroupedReceiptQuarantineRelease) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_GROUP_RECEIPT_QUARANTINE_RELEASE = if ($script:mobileGroupedReceiptQuarantineRelease) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RECEIPT_QUARANTINE_RELEASE = $environment.WMS_MOBILE_GROUP_RECEIPT_QUARANTINE_RELEASE
            $environment.WMS_MOBILE_GROUP_RECEIPT_TASK_CREATION = if ($script:mobileGroupedReceiptTaskCreation) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_TASK_SUPERVISOR_CREATION = if ($script:mobileGroupedReceiptTaskCreation -or $script:mobileGroupedReceiptCheckLifecycle) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_GROUP_RECEIPT_CHECK_COMPLETION = if ($script:mobileGroupedReceiptCheckCompletion) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RECEIPT_CHECK_COMPLETION = if ($script:mobileGroupedReceiptCheckCompletion -or $script:mobileGroupedReceiptCheckDocument -or $script:mobileGroupedReceiptCheckLifecycle) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_GROUP_RECEIPT_CHECK_DOCUMENT = if ($script:mobileGroupedReceiptCheckDocument) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RECEIPT_CHECK_DOCUMENT = if ($script:mobileGroupedReceiptCheckDocument -or $script:mobileGroupedReceiptCheckLifecycle) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_GROUP_RECEIPT_CHECK_RELEASE = if ($script:mobileGroupedReceiptCheckRelease) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RECEIPT_CHECK_RELEASE = $environment.WMS_MOBILE_GROUP_RECEIPT_CHECK_RELEASE
            $environment.WMS_MOBILE_GROUP_RECEIPT_CHECK_INCIDENT = if ($script:mobileGroupedReceiptCheckIncident) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RECEIPT_CHECK_INCIDENT = if ($script:mobileGroupedReceiptCheckIncident -or $script:mobileGroupedReceiptCheckLifecycle) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_GROUP_RECEIPT_CHECK_INCIDENT_RESOLUTION = if ($script:mobileGroupedReceiptCheckIncidentResolution) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RECEIPT_CHECK_INCIDENT_RESOLUTION = if ($script:mobileGroupedReceiptCheckIncidentResolution -or $script:mobileGroupedReceiptCheckLifecycle) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_GROUP_RECEIPT_CHECK_RESUME = if ($script:mobileGroupedReceiptCheckResume) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RECEIPT_CHECK_RESUME = if ($script:mobileGroupedReceiptCheckResume -or $script:mobileGroupedReceiptCheckLifecycle) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_GROUP_RECEIPT_CHECK_LIFECYCLE = if ($script:mobileGroupedReceiptCheckLifecycle) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_RECEIPT_CHECK_HISTORY = if ($script:mobileGroupedReceiptCheckHistory) { 'true' } else { 'false' }
            if ($script:mobileGroupedReceiptCheckHistory) {
                $environment.QUEUE_CONNECTION = 'database'
                $environment.DB_QUEUE_CONNECTION = $environment.DB_CONNECTION
                $environment.DB_QUEUE_TABLE = 'jobs'
                $environment.DB_QUEUE = 'mobile-receipt-check-history-' + $GroupCohort.ToLowerInvariant()
            }
            if ($script:mobileGroupedReceiptCheckIncidentResolution -or $script:mobileGroupedReceiptCheckResume -or $script:mobileGroupedReceiptCheckLifecycle) { $environment.WMS_TASK_ASSIGNMENT_TTL_SECONDS = '300' }
            $environment.WMS_MOBILE_GROUP_SUPERVISOR_TASK_ASSIGNMENT = if ($script:mobileGroupedSupervisorTaskAssignment) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_TASK_SUPERVISOR_ASSIGNMENT = $environment.WMS_MOBILE_GROUP_SUPERVISOR_TASK_ASSIGNMENT
            $environment.WMS_MOBILE_GROUP_SUPERVISOR_TASK_REASSIGNMENT = if ($script:mobileGroupedSupervisorTaskReassignment) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_TASK_SUPERVISOR_REASSIGNMENT = $environment.WMS_MOBILE_GROUP_SUPERVISOR_TASK_REASSIGNMENT
            if ($script:mobileGroupedSupervisorTaskReassignment) { $environment.WMS_TASK_ASSIGNMENT_TTL_SECONDS = '300' }
            $environment.WMS_MOBILE_LAB_GUIDED_RECEIPTS = if ($script:mobileGroupedGuidedReceipt -or $script:mobileGroupedGuidedPalletReceipt) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_GUIDED_RECEIPT_PALLETS = if ($script:mobileGroupedGuidedPalletReceipt) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_GROUP_GUIDED_PALLET_RECEIPT = $environment.WMS_MOBILE_LAB_GUIDED_RECEIPT_PALLETS
            $environment.WMS_MOBILE_LAB_COUNT_DISCREPANCIES_READ = if ($script:mobileGroupedCountDiscrepancies) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_COUNT_DISCREPANCY_APPROVAL = if ($script:mobileGroupedCountApproval) { 'true' } else { 'false' }
            $environment.WMS_MOBILE_LAB_BLIND_COUNT_START = if ($script:mobileGroupedBlindCountStart) { 'true' } else { 'false' }
            if ($script:mobileGroupedGuidedReceipt -or $script:mobileGroupedGuidedPalletReceipt) {
                $environment.WMS_PDA_GUIDED_RECEIPTS = 'true'
                $environment.WMS_MOBILE_GROUP_GUIDED_RECEIPT = if ($script:mobileGroupedGuidedReceipt) { 'true' } else { 'false' }
                $environment.WMS_TASK_ASSIGNMENT_TTL_SECONDS = '30'
                $environment.WMS_TASK_HEARTBEAT_SECONDS = '5'
            }
            if ($script:mobileGroupedPickingShortageReview) {
                $environment.WMS_PICKING_LABORATORY = 'true'
            }
            if ($script:mobileGroupedPickingExecute -or $script:mobileGroupedPickingShortage -or $script:mobileGroupedPickingMulti) {
                $environment.WMS_PICKING_LABORATORY = 'true'
                $environment.WMS_MOBILE_LAB_PICKING_CONFIRM = 'true'
                $environment.WMS_TASK_ASSIGNMENT_TTL_SECONDS = '30'
                $environment.WMS_TASK_HEARTBEAT_SECONDS = '5'
            }
            if ($script:mobileGroupedPicking) {
                $environment.WMS_PICKING_LABORATORY = 'true'
                $environment.WMS_MOBILE_GROUP_PICKING = 'true'
            }
        }
        return $environment
    }

    $inboxBranch = $groupBranch
    $InboxCommit = $GroupCommit
    $groupFixtureSeeded = $false
    $groupConsumerStarted = $false
    $groupShipmentSeeded = $false
    $portalIncidentCasesSeeded = $false
    $portalOrderCancellationSeeded = $false
    $executiveClientDirectorySeeded = $false
    $receiptCheckHistorySeeded = $false
    $shiftBoardProposalsSeeded = $false
    $dailyOperationsSeeded = $false
    $packingBarcodePreviewSeeded = $false
    $dispatchDeliveryNoteSeeded = $false
    $portalBookingNoticesSeeded = $false
    $bookingOperationSeeded = $false
    $pickingReleaseSeeded = $false
    $pickingReconciliationSeeded = $false
    $dispatchDepartureSeeded = $false
    $bookingLifecycleSeeded = $false
    $bookingLifecycleReadPassed = $false
    $executiveShiftBoardSeeded = $false
    $groupExperienceSeeded = $false
    $portalReturnsSeeded = $false
    $portalReturnRaceStarted = $false
    $locationCapacitySeeded = $false
    $countApprovalSeeded = $false
    $countStartSeeded = $false
    $countStartAudited = $false
    $locationCapacitySmoked = $false
    $groupDraftFixtures = [ordered]@{}
    $groupDraftOperations = [ordered]@{
        edit = @{ Enabled = $DraftEdit.IsPresent; AuditProperty = 'draftEditAuditSha256' }
        submit = @{ Enabled = $DraftSubmit.IsPresent; AuditProperty = 'draftSubmitAuditSha256' }
    }
    try {
        Stop-LabApplication
        & git -C $repo switch $groupBranch
        if ($LASTEXITCODE -ne 0) { throw 'No se pudo montar la variante agrupada.' }
        $script:inboxOptIn = $true
        $script:mobileGroupedEnabled = $true
        Assert-WmsClone
        Assert-DatabaseIdentity

        $arguments = @('migrate', '--isolated=75', '--no-interaction')
        foreach ($migration in $groupMigrations) { $arguments += "--path=$migration" }
        Invoke-LabArtisan $arguments
        if ($GroupCohort) {
            $groupFixtureEnvironment = Get-WmsEnvironment
            $groupFixtureEnvironment.WMS_MOBILE_GROUP_COHORT = $GroupCohort
            $groupFixtureEnvironment.WMS_MOBILE_GROUP_ISOLATED_UUID = $uuidBefore
        }
        if ($GroupCohort -and ($AgendaBlind -or $runGenericScenario)) {
            if ($AgendaBlind) {
                $groupFixtureScript = Join-Path $repo 'tests/Support/mobile-agenda-blind-fixture.php'
            } else {
                Invoke-LabArtisan @('db:seed','--class=Database\Seeders\MobileRelocationLabSeeder','--no-interaction') -FixtureVariables @{
                    WMS_MOBILE_RELOCATION_COHORT = $GroupCohort
                    WMS_MOBILE_RELOCATION_ISOLATED_UUID = $uuidBefore
                }
                $groupFixtureScript = Join-Path $repo 'tests/Support/mobile-grouped-fixture.php'
            }
            $seedEnvironment = $groupFixtureEnvironment.Clone()
            if ($ReceiptCheckIncidentResolution -or $ReceiptCheckResume) {
                if (!(Test-Path -LiteralPath $fixtureFile -PathType Leaf)) { throw 'Falta la credencial sintética del recinto.' }
                $documentCredential = if ($ReceiptCheckResume) { 'WMS_MOBILE_GROUP_RECEIPT_CHECK_RESUME_FIXTURE_FILE' }
                    else { 'WMS_MOBILE_GROUP_RECEIPT_CHECK_INCIDENT_RESOLUTION_FIXTURE_FILE' }
                $seedEnvironment[$documentCredential] = $fixtureFile
            }
            if ($ReturnReintegration -or $ReturnHold -or $ReturnHeldRelease) { $seedEnvironment.CACHE_STORE = 'array' }
            $fixtureResult = Invoke-CapturedLabProcess $php @($groupFixtureScript,'seed') $seedEnvironment
            Write-LabTestResult $fixtureResult
            $groupFixtureSeeded = $true
            $fixture = $fixtureResult.Stdout | ConvertFrom-Json
            if ($BookingPlanning) {
                $planning = $fixture.bookingPlanning
                $hashes = @($planning.baseline.PSObject.Properties | ForEach-Object Value)
                if (!$planning.baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z') -or
                    $planning.queue -cne $groupFixtureEnvironment.DB_QUEUE) {
                    throw 'Faltan las huellas o la cola aislada de la planificación de Agenda.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_BOOKING_PLANNING_BASELINE = ConvertTo-Json -InputObject $planning.baseline -Compress
            }
            if ($BookingSubmission) {
                $submission = $fixture.bookingSubmission
                $hashes = @($submission.baseline.PSObject.Properties | ForEach-Object Value)
                if (!$submission.baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z') -or
                    $submission.queue -cne $groupFixtureEnvironment.DB_QUEUE -or $submission.scheduledDate -cnotmatch '\A\d{4}-\d{2}-\d{2}\z') {
                    throw 'Faltan las huellas, la fecha o la cola aislada del alta de Agenda.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_BOOKING_SUBMISSION_BASELINE = ConvertTo-Json -InputObject $submission.baseline -Compress
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_BOOKING_SUBMISSION_DATE = $submission.scheduledDate
            }
            if ($runBookingDecision) {
                $baseline = $fixture.bookingApproval.baseline
                $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
                if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z') -or
                    $fixture.bookingApproval.queue -cne $groupFixtureEnvironment.DB_QUEUE) {
                    throw 'Faltan las huellas o la cola aislada de la decisión de Agenda.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_BOOKING_APPROVAL_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            }
            if ($PickingMulti) {
                if ($fixture.pickingMulti.pickingMultiAuditSha256 -cnotmatch '\A[0-9a-f]{64}\z') {
                    throw 'Falta la huella de partida del picking sucesivo.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_PICKING_MULTI_SNAPSHOT = $fixture.pickingMulti.pickingMultiAuditSha256
            }
            if ($PackingHandoff) {
                $handoffBaseline = $fixture.packingHandoff.baseline
                if (!$handoffBaseline -or @($handoffBaseline.PSObject.Properties | Where-Object Value -CNotMatch '\A[0-9a-f]{64}\z').Count) {
                    throw 'Faltan las huellas de partida de la entrega de Packing.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_PACKING_HANDOFF_BASELINE = ConvertTo-Json -InputObject $handoffBaseline -Compress
            }
            if ($PickingShortage) {
                if ($fixture.pickingShortage.pickingShortageAuditSha256 -cnotmatch '\A[0-9a-f]{64}\z') {
                    throw 'Falta la huella de partida del faltante de picking.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_PICKING_SHORTAGE_SNAPSHOT = $fixture.pickingShortage.pickingShortageAuditSha256
            }
            if ($PickingShortageReview) {
                if ($fixture.pickingShortageReview.reviewAuditSha256 -cnotmatch '\A[0-9a-f]{64}\z') {
                    throw 'Falta la huella de partida de la lectura de conciliación.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_PICKING_SHORTAGE_REVIEW_SNAPSHOT = $fixture.pickingShortageReview.reviewAuditSha256
            }
            if ($CountDiscrepancies) {
                if ($fixture.countDiscrepancies.countDiscrepancyAuditSha256 -cnotmatch '\A[0-9a-f]{64}\z') {
                    throw 'Falta la huella de partida de la cohorte de discrepancias.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_COUNT_DISCREPANCY_SNAPSHOT = $fixture.countDiscrepancies.countDiscrepancyAuditSha256
            }
            if ($runGroupedReturn) {
                $baseline = $fixture.supervisorReturn.baseline
                $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
                if ($ReturnReintegration -and $fixture.supervisorReturn.queue -cne $groupFixtureEnvironment.DB_QUEUE) {
                    throw 'La cola de reincorporación no corresponde a la cohorte sintética.'
                }
                if ($ReturnHeldRelease -and $fixture.supervisorReturn.queue -cne $groupFixtureEnvironment.DB_QUEUE) {
                    throw 'La cola de liberación de retención no corresponde a la cohorte sintética.'
                }
                if ($ReturnReinspection -and $fixture.supervisorReturn.queue -cne $groupFixtureEnvironment.DB_QUEUE) {
                    throw 'La cola de reinspección no corresponde a la cohorte sintética.'
                }
                if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z')) {
                    throw 'Faltan las huellas de partida de la devolución de Portal.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_SUPERVISOR_RETURN_AUTHORIZATION_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            }
            if ($ReceiptTaskCreation) {
                $baseline = $fixture.receiptTaskCreation.baseline
                $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
                if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z')) {
                    throw 'Faltan las huellas de partida de la comprobación documental.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_RECEIPT_TASK_CREATION_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            }
            if ($ReceiptCheckCompletion) {
                $baseline = $fixture.receiptCheckCompletion.baseline
                $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
                if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z')) {
                    throw 'Faltan las huellas de partida del cierre documental.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_RECEIPT_CHECK_COMPLETION_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            }
            if ($ReceiptCheckRelease) {
                $baseline = $fixture.receiptCheckRelease.baseline
                $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
                if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z')) {
                    throw 'Faltan las huellas de partida de la liberación documental.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_RECEIPT_CHECK_RELEASE_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            }
            if ($ReceiptCheckIncident) {
                $baseline = $fixture.receiptCheckIncident.baseline
                $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
                if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z')) {
                    throw 'Faltan las huellas de partida de la incidencia documental.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_RECEIPT_CHECK_INCIDENT_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            }
            if ($ReceiptCheckIncidentResolution) {
                $baseline = $fixture.receiptCheckIncidentResolution.baseline
                $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
                if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z')) {
                    throw 'Faltan las huellas de partida de la resolución documental.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_RECEIPT_CHECK_INCIDENT_RESOLUTION_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            }
            if ($ReceiptCheckResume) {
                $baseline = $fixture.receiptCheckResume.baseline
                $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
                if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z')) {
                    throw 'Faltan las huellas de partida de la reanudación documental.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_RECEIPT_CHECK_RESUME_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            }
            if ($ReceiptCheckLifecycle) {
                $baseline = $fixture.receiptCheckLifecycle.baseline
                $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
                if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z')) {
                    throw 'Faltan las huellas de partida del ciclo documental.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_RECEIPT_CHECK_LIFECYCLE_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            }
            if ($ReceiptCheckDocument) {
                $baseline = $fixture.receiptCheckDocument.baseline
                $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
                if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z')) {
                    throw 'Faltan las huellas de partida de la descarga documental.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_RECEIPT_CHECK_DOCUMENT_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            }
            if ($SupervisorTaskAssignment -or $SupervisorTaskReassignment) {
                $baseline = $fixture.supervisorAssignment.baseline
                $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
                if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z')) {
                    throw 'Faltan las huellas de partida de la asignación supervisora.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_SUPERVISOR_TASK_ASSIGNMENT_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            }
            if ($ReceiptQuarantineRelease) {
                $baseline = $fixture.quarantineRelease.baseline
                $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
                if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z')) {
                    throw 'Faltan las huellas de partida de la liberación de retención.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_RECEIPT_QUARANTINE_RELEASE_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            }
            if ($ReceiptQuarantineRead) {
                if ($fixture.receiptQuarantine.quarantineAuditSha256 -cnotmatch '\A[0-9a-f]{64}\z') {
                    throw 'Falta la huella de partida de la cola de retenciones.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_RECEIPT_QUARANTINE_SNAPSHOT = $fixture.receiptQuarantine.quarantineAuditSha256
            }
            if ($PackingMixed) {
                $baseline = $fixture.packingMixed.packingMixedBaseline
                $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
                if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z')) {
                    throw 'Faltan las huellas de partida de Packing mixto.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_PACKING_MIXED_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            }
            if ($PackingLabels) {
                $baseline = $fixture.packingLabels.baseline
                $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
                if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z')) {
                    throw 'Faltan las huellas de partida de las etiquetas internas de Packing.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_PACKING_LABELS_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            }
            if ($PackingAudit) {
                $baseline = $fixture.packingAudit.baseline
                $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
                if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z')) {
                    throw 'Faltan las huellas de partida de la auditoría de Packing.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_PACKING_AUDIT_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            }
            if ($PackingVoid) {
                $baseline = $fixture.packingVoid.baseline
                $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
                if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z')) {
                    throw 'Faltan las huellas de partida de la anulación de bulto.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_PACKING_VOID_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            }
            if ($PackingReopen) {
                $baseline = $fixture.packingReopen.baseline
                $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
                if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z')) {
                    throw 'Faltan las huellas de partida de la reapertura Packing.'
                }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_PACKING_REOPEN_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            }
            if ($PackingRead) {
                if ($fixture.packingAuditSha256 -cnotmatch '\A[0-9a-f]{64}\z') { throw 'Falta la huella de partida de packing.' }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_PACKING_SNAPSHOT = $fixture.packingAuditSha256
                if ($PackingConfirm) {
                    if ($fixture.packingJobUpdatedAt -cnotmatch '\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z') { throw 'Falta la fecha inicial del trabajo de packing.' }
                    $groupFixtureEnvironment.WMS_MOBILE_GROUP_PACKING_UPDATED_AT = $fixture.packingJobUpdatedAt
                }
            }
            if ($DispatchLoadingRead) {
                if ($fixture.dispatchLoadingAuditSha256 -cnotmatch '\A[0-9a-f]{64}\z') { throw 'Falta la huella de partida de carga de vehículos.' }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_DISPATCH_LOADING_SNAPSHOT = $fixture.dispatchLoadingAuditSha256
            }
            if ($InventoryMovementHistory) {
                if ($fixture.inventoryMovementAuditSha256 -cnotmatch '\A[0-9a-f]{64}\z') { throw 'Falta la huella de partida del histórico de inventario.' }
                $groupFixtureEnvironment.WMS_MOBILE_GROUP_INVENTORY_HISTORY_SNAPSHOT = $fixture.inventoryMovementAuditSha256
            }
        }
        if ($ShipmentDetail) {
            $shipmentFixtureScript = Join-Path $repo 'tests/Support/mobile-shipment-detail-fixture.php'
            $shipmentFixtureEnvironment = $groupFixtureEnvironment.Clone()
            $shipmentFixtureEnvironment.WMS_MOBILE_GROUP_SHIPMENT_DETAIL = 'true'
            $shipmentResult = Invoke-CapturedLabProcess $php @($shipmentFixtureScript, 'seed') $shipmentFixtureEnvironment
            Write-LabTestResult $shipmentResult
            $groupShipmentSeeded = $true
            $shipmentFixture = $shipmentResult.Stdout | ConvertFrom-Json
            if ($shipmentFixture.shipmentAuditSha256 -cnotmatch '\A[0-9a-f]{64}\z') { throw 'Falta la huella de partida de expedición.' }
            $shipmentFixtureEnvironment.WMS_MOBILE_GROUP_SHIPMENT_SNAPSHOT = $shipmentFixture.shipmentAuditSha256
        }
        $draftFixtureScript = Join-Path $repo 'tests/Support/mobile-portal-draft-fixture.php'
        foreach ($operation in $groupDraftOperations.Keys) {
            $draftOption = $groupDraftOperations[$operation]
            if (!$draftOption.Enabled) { continue }

            $draftFixtureEnvironment = $groupFixtureEnvironment.Clone()
            $draftFixtureResult = Invoke-CapturedLabProcess $php @($draftFixtureScript, $operation, 'seed') $draftFixtureEnvironment
            Write-LabTestResult $draftFixtureResult
            $groupDraftFixtures[$operation] = @{ Environment = $draftFixtureEnvironment; Manifest = $null }
            $draftManifest = $draftFixtureResult.Stdout | ConvertFrom-Json -AsHashtable
            $snapshot = $draftManifest[$draftOption.AuditProperty]
            if ($snapshot -cnotmatch '\A[0-9a-f]{64}\z') { throw "Falta la huella de partida de borrador ($operation)." }
            $draftFixtureEnvironment.WMS_MOBILE_GROUP_DRAFT_SNAPSHOT = $snapshot
            $groupDraftFixtures[$operation].Manifest = $draftManifest
        }
        if ($PortalOrderCancellation) {
            $orderCancellationScript = Join-Path $repo 'tests/Support/mobile-portal-order-cancellation-fixture.php'
            $orderCancellationEnvironment = $groupFixtureEnvironment.Clone()
            $orderCancellationResult = Invoke-CapturedLabProcess $php @($orderCancellationScript, 'seed') $orderCancellationEnvironment
            Write-LabTestResult $orderCancellationResult
            $portalOrderCancellationSeeded = $true
            $orderCancellation = $orderCancellationResult.Stdout | ConvertFrom-Json
            $baseline = $orderCancellation.baseline
            $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
            if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z') -or
                $orderCancellation.updatedAt -cnotmatch '\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z' -or
                $orderCancellation.queue -cne $orderCancellationEnvironment.DB_QUEUE) {
                throw 'Faltan las huellas, la fecha o la cola aislada de cancelación de pedidos.'
            }
            $orderCancellationEnvironment.WMS_MOBILE_GROUP_ORDER_CANCELLATION_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            $orderCancellationEnvironment.WMS_MOBILE_GROUP_ORDER_CANCELLATION_UPDATED_AT = $orderCancellation.updatedAt
        }
        if ($ExecutiveShiftBoard) {
            $shiftBoardScript = Join-Path $repo 'tests/Support/mobile-executive-shift-board-fixture.php'
            $shiftBoardEnvironment = $groupFixtureEnvironment.Clone()
            $shiftBoardSeed = Invoke-CapturedLabProcess $php @($shiftBoardScript, 'seed') $shiftBoardEnvironment
            Write-LabTestResult $shiftBoardSeed
            $executiveShiftBoardSeeded = $true
            $shiftBoardFixture = $shiftBoardSeed.Stdout | ConvertFrom-Json
            $baseline = $shiftBoardFixture.baseline
            $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
            if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z') -or $shiftBoardFixture.queue -cne $shiftBoardEnvironment.DB_QUEUE) {
                throw 'No se acreditaron las huellas o la cola aislada del Panel de turno.'
            }
            $shiftBoardEnvironment.WMS_MOBILE_GROUP_EXECUTIVE_SHIFT_BOARD_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
        }
        if ($PortalBookingNotices) {
            $bookingNoticesScript = Join-Path $repo 'tests/Support/mobile-portal-booking-notices-fixture.php'
            $bookingNoticesEnvironment = $groupFixtureEnvironment.Clone()
            $bookingNoticesSeed = Invoke-CapturedLabProcess $php @($bookingNoticesScript, 'seed') $bookingNoticesEnvironment
            Write-LabTestResult $bookingNoticesSeed
            $portalBookingNoticesSeeded = $true
            $bookingNotices = $bookingNoticesSeed.Stdout | ConvertFrom-Json
            $baseline = $bookingNotices.baseline
            $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
            if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z') -or $bookingNotices.queue -cne $bookingNoticesEnvironment.DB_QUEUE) {
                throw 'No se acreditaron las huellas o la cola aislada de avisos de Agenda.'
            }
            $bookingNoticesEnvironment.WMS_MOBILE_GROUP_PORTAL_BOOKING_NOTICES_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
        }
        if ($BookingOperation) {
            $bookingOperationScript = Join-Path $repo 'tests/Support/mobile-booking-operation-fixture.php'
            $bookingOperationEnvironment = $groupFixtureEnvironment.Clone()
            $bookingOperationSeed = Invoke-CapturedLabProcess $php @($bookingOperationScript, 'seed') $bookingOperationEnvironment
            Write-LabTestResult $bookingOperationSeed
            $bookingOperationSeeded = $true
            $operationalBooking = $bookingOperationSeed.Stdout | ConvertFrom-Json
            $baseline = $operationalBooking.baseline
            $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
            if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z') -or $operationalBooking.queue -cne $bookingOperationEnvironment.DB_QUEUE) {
                throw 'No se acreditaron las huellas o la cola aislada de citas operativas.'
            }
            $bookingOperationEnvironment.WMS_MOBILE_GROUP_BOOKING_OPERATION_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
        }
        if ($PickingRelease) {
            $pickingReleaseScript = Join-Path $repo 'tests/Support/mobile-picking-release-fixture.php'
            $pickingReleaseEnvironment = $groupFixtureEnvironment.Clone()
            $pickingReleaseSeed = Invoke-CapturedLabProcess $php @($pickingReleaseScript, 'seed') $pickingReleaseEnvironment
            Write-LabTestResult $pickingReleaseSeed
            $pickingReleaseSeeded = $true
            $releasedPicking = $pickingReleaseSeed.Stdout | ConvertFrom-Json
            $baseline = $releasedPicking.baseline
            $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
            if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z') -or $releasedPicking.queue -cne $pickingReleaseEnvironment.DB_QUEUE) {
                throw 'No se acreditaron las huellas o la cola aislada de liberación de picking.'
            }
            $pickingReleaseEnvironment.WMS_MOBILE_GROUP_PICKING_RELEASE_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
        }
        if ($DispatchDeparture) {
            $departureScript = Join-Path $repo 'tests/Support/mobile-dispatch-departure-fixture.php'
            $departureEnvironment = $groupFixtureEnvironment.Clone()
            $departureResult = Invoke-CapturedLabProcess $php @($departureScript, 'seed') $departureEnvironment
            Write-LabTestResult $departureResult
            $dispatchDepartureSeeded = $true
            $departure = $departureResult.Stdout | ConvertFrom-Json
            $signedAt = if ($departure.signedAt -is [datetime] -or $departure.signedAt -is [datetimeoffset]) {
                $departure.signedAt.ToUniversalTime().ToString("yyyy-MM-dd'T'HH:mm:ss'Z'", [Globalization.CultureInfo]::InvariantCulture)
            } else { [string]$departure.signedAt }
            if ($departure.baseline.stable -cnotmatch '\A[0-9a-f]{64}\z' -or $departure.queue -cne $departureEnvironment.DB_QUEUE -or
                $signedAt -cnotmatch '\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z' -or
                $departure.departureDate -cnotmatch '\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z' -or $departure.loadedUnits -ne 10) {
                throw 'No se acreditaron firma, huella y cola aislada de la expedición sintética.'
            }
            $departureEnvironment.WMS_MOBILE_GROUP_DISPATCH_DEPARTURE_BASELINE = ConvertTo-Json -InputObject $departure.baseline -Compress
        }
        if ($runPickingShortageCount) {
            $pickingReconciliationScript = Join-Path $repo 'tests/Support/mobile-picking-shortage-reconciliation-fixture.php'
            $pickingReconciliationEnvironment = $groupFixtureEnvironment.Clone()
            $pickingReconciliationSeed = Invoke-CapturedLabProcess $php @($pickingReconciliationScript, 'seed') $pickingReconciliationEnvironment
            Write-LabTestResult $pickingReconciliationSeed
            $pickingReconciliationSeeded = $true
            $reconciliation = $pickingReconciliationSeed.Stdout | ConvertFrom-Json
            $countClosedAt = if ($reconciliation.countClosedAt -is [datetime] -or $reconciliation.countClosedAt -is [datetimeoffset]) {
                $reconciliation.countClosedAt.ToUniversalTime().ToString("yyyy-MM-dd'T'HH:mm:ss'Z'", [Globalization.CultureInfo]::InvariantCulture)
            } else { [string]$reconciliation.countClosedAt }
            $baseline = $reconciliation.baseline
            $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
            if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z') -or $reconciliation.queue -cne $pickingReconciliationEnvironment.DB_QUEUE -or
                $countClosedAt -cnotmatch '\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z') {
                throw 'No se acreditaron las huellas, la fecha de cierre o la cola aislada del recuento de faltante de picking.'
            }
            $pickingReconciliationEnvironment.WMS_MOBILE_GROUP_PICKING_SHORTAGE_RECONCILIATION_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            if ($PickingShortageRecountRepeat) {
                if ($reconciliation.countId -cnotmatch '\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z') {
                    throw 'No se acreditó el recuento cerrado a repetir.'
                }
                $pickingReconciliationEnvironment.WMS_MOBILE_GROUP_PICKING_SHORTAGE_PREVIOUS_COUNT = $reconciliation.countId
            }
        }
        if ($BookingLifecycle) {
            $bookingLifecycleScript = Join-Path $repo 'tests/Support/mobile-booking-lifecycle-fixture.php'
            $bookingLifecycleEnvironment = $groupFixtureEnvironment.Clone()
            $bookingLifecycleSeed = Invoke-CapturedLabProcess $php @($bookingLifecycleScript, 'seed') $bookingLifecycleEnvironment
            Write-LabTestResult $bookingLifecycleSeed
            $bookingLifecycleSeeded = $true
            $bookingJourney = $bookingLifecycleSeed.Stdout | ConvertFrom-Json
            $baseline = $bookingJourney.baseline
            $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
            if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z') -or $bookingJourney.queue -cne $bookingLifecycleEnvironment.DB_QUEUE) {
                throw 'No se acreditaron las huellas o la cola privada del ciclo de Agenda.'
            }
            $bookingLifecycleEnvironment.WMS_MOBILE_GROUP_BOOKING_LIFECYCLE_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
            $bookingLifecycleEnvironment.WMS_MOBILE_GROUP_BOOKING_LIFECYCLE_DATE = $bookingJourney.scheduledDate
        }
        if ($DispatchDeliveryNote) {
            $deliveryNoteScript = Join-Path $repo 'tests/Support/mobile-dispatch-delivery-note-fixture.php'
            $deliveryNoteEnvironment = $groupFixtureEnvironment.Clone()
            $deliveryNoteSeed = Invoke-CapturedLabProcess $php @($deliveryNoteScript, 'seed') $deliveryNoteEnvironment
            Write-LabTestResult $deliveryNoteSeed
            $dispatchDeliveryNoteSeeded = $true
            $deliveryNoteFixture = $deliveryNoteSeed.Stdout | ConvertFrom-Json
            $baseline = $deliveryNoteFixture.baseline
            $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
            if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z') -or $deliveryNoteFixture.queue -cne $deliveryNoteEnvironment.DB_QUEUE) {
                throw 'No se acreditaron las huellas ni la cola aislada del albarán de salida.'
            }
            $deliveryNoteEnvironment.WMS_MOBILE_GROUP_DISPATCH_DELIVERY_NOTE_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
        }
        if ($PackingBarcodePreview) {
            $barcodeScript = Join-Path $repo 'tests/Support/mobile-packing-barcode-preview-fixture.php'
            $barcodeEnvironment = $groupFixtureEnvironment.Clone()
            $barcodeSeed = Invoke-CapturedLabProcess $php @($barcodeScript, 'seed') $barcodeEnvironment
            Write-LabTestResult $barcodeSeed
            $packingBarcodePreviewSeeded = $true
            $barcode = $barcodeSeed.Stdout | ConvertFrom-Json
            $hashes = @($barcode.baseline.PSObject.Properties | ForEach-Object Value) + @($barcode.previewBaseline.PSObject.Properties | ForEach-Object Value)
            if (!$barcode.baseline -or !$barcode.previewBaseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z') -or $barcode.queue -cne $barcodeEnvironment.DB_QUEUE -or $barcode.width -ne 632 -or @($barcode.bars).Count -ne 190) {
                throw 'No se acreditaron la cola, las huellas o la geometría del bulto de Packing.'
            }
            $barcodeEnvironment.WMS_MOBILE_GROUP_PACKING_BARCODE_LABEL_BASELINE = ConvertTo-Json -InputObject $barcode.baseline -Compress
            $barcodeEnvironment.WMS_MOBILE_GROUP_PACKING_BARCODE_PREVIEW_BASELINE = ConvertTo-Json -InputObject $barcode.previewBaseline -Compress
        }
        if ($ExecutiveDailyOperations) {
            $dailyScript = Join-Path $repo 'tests/Support/mobile-executive-daily-operations-fixture.php'
            $dailyEnvironment = $groupFixtureEnvironment.Clone()
            $dailySeed = Invoke-CapturedLabProcess $php @($dailyScript, 'seed') $dailyEnvironment
            Write-LabTestResult $dailySeed
            $dailyOperationsSeeded = $true
            $operations = $dailySeed.Stdout | ConvertFrom-Json
            $baseline = $operations.baseline
            $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
            if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z') -or $operations.queue -cne $dailyEnvironment.DB_QUEUE -or @($operations.items).Count -ne 6 -or @($operations.otherItems).Count -ne 2) {
                throw 'No se acreditaron las huellas, la cola o los registros de Operaciones diarias.'
            }
            $dailyEnvironment.WMS_MOBILE_GROUP_DAILY_OPERATIONS_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
        }
        if ($ExecutiveShiftBoardProposals) {
            $proposalsScript = Join-Path $repo 'tests/Support/mobile-executive-shift-board-proposals-fixture.php'
            $proposalsEnvironment = $groupFixtureEnvironment.Clone()
            $proposalsSeed = Invoke-CapturedLabProcess $php @($proposalsScript, 'seed') $proposalsEnvironment
            Write-LabTestResult $proposalsSeed
            $shiftBoardProposalsSeeded = $true
            $turnProposals = $proposalsSeed.Stdout | ConvertFrom-Json
            $baseline = $turnProposals.baseline
            $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
            if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z') -or $turnProposals.queue -cne $proposalsEnvironment.DB_QUEUE -or @($turnProposals.proposals).Count -ne 3) {
                throw 'No se acreditaron la cola, las huellas o las fuentes sintéticas de propuestas de turno.'
            }
            $proposalsEnvironment.WMS_MOBILE_GROUP_SHIFT_BOARD_PROPOSALS_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
        }
        if ($ReceiptCheckHistory) {
            if (!(Test-Path -LiteralPath $fixtureFile -PathType Leaf)) { throw 'Falta la credencial sintética del recinto.' }
            $historyScript = Join-Path $repo 'tests/Support/mobile-receipt-check-history-fixture.php'
            $historyEnvironment = $groupFixtureEnvironment.Clone()
            $historySeedEnvironment = $historyEnvironment.Clone()
            $historySeedEnvironment.WMS_MOBILE_GROUP_RECEIPT_CHECK_HISTORY_FIXTURE_FILE = $fixtureFile
            $historySeed = Invoke-CapturedLabProcess $php @($historyScript, 'seed') $historySeedEnvironment
            Write-LabTestResult $historySeed
            $receiptCheckHistorySeeded = $true
            $history = $historySeed.Stdout | ConvertFrom-Json
            $baseline = $history.baseline
            $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
            if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z') -or $history.queue -cne $historyEnvironment.DB_QUEUE) {
                throw 'No se acreditaron las huellas o la cola aislada del historial documental.'
            }
            $historyEnvironment.WMS_MOBILE_GROUP_RECEIPT_CHECK_HISTORY_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
        }
        if ($runExecutiveDirectory) {
            $directoryScript = Join-Path $repo 'tests/Support/mobile-executive-client-directory-fixture.php'
            $directoryEnvironment = $groupFixtureEnvironment.Clone()
            $directorySeed = Invoke-CapturedLabProcess $php @($directoryScript, 'seed') $directoryEnvironment
            Write-LabTestResult $directorySeed
            $executiveClientDirectorySeeded = $true
            $directory = $directorySeed.Stdout | ConvertFrom-Json
            $baseline = $directory.baseline
            $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
            if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z') -or $directory.queue -cne $directoryEnvironment.DB_QUEUE) {
                throw 'No se acreditaron las huellas o la cola aislada del directorio.'
            }
            $directoryEnvironment.WMS_MOBILE_GROUP_EXECUTIVE_CLIENT_DIRECTORY_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
        }
        if ($runPortalCaseWindow) {
            $portalIncidentCaseFixtureScript = Join-Path $repo 'tests/Support/mobile-portal-incident-case-fixture.php'
            $portalIncidentCaseFixtureEnvironment = $groupFixtureEnvironment.Clone()
            $portalIncidentCaseFixtureResult = Invoke-CapturedLabProcess $php @(
                $portalIncidentCaseFixtureScript, 'seed'
            ) $portalIncidentCaseFixtureEnvironment
            Write-LabTestResult $portalIncidentCaseFixtureResult
            $portalIncidentCasesSeeded = $true
            $portalIncidentCaseFixture = $portalIncidentCaseFixtureResult.Stdout | ConvertFrom-Json
            if (!$PortalIncidentCases) {
                $baseline = $portalIncidentCaseFixture.baseline
                $hashes = @($baseline.PSObject.Properties | ForEach-Object Value)
                if (!$baseline -or !$hashes.Count -or ($hashes -cnotmatch '\A[0-9a-f]{64}\z') -or
                    $portalIncidentCaseFixture.queue -cne $portalIncidentCaseFixtureEnvironment.DB_QUEUE) {
                    throw 'Faltan las huellas o la cola aislada de lectura de Atención.'
                }
                $portalIncidentCaseFixtureEnvironment.WMS_MOBILE_GROUP_PORTAL_INCIDENT_CASE_READ_BASELINE = ConvertTo-Json -InputObject $baseline -Compress
                if ($PortalIncidentCaseAttachmentRead -and ($portalIncidentCaseFixture.attachmentId -cnotmatch '\A[1-9][0-9]{0,18}\z' -or
                    $portalIncidentCaseFixture.fileBytes -ne 606 -or $portalIncidentCaseFixture.fileSha256 -cne $baseline.'adjunto.bytes')) {
                    throw 'El manifiesto de descarga no concuerda con la huella del PDF sintético.'
                }
                if ($PortalCaseReply -or $AdminCaseReply) {
                    if ($portalIncidentCaseFixture.updatedAtSql -cnotmatch '\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z') {
                        throw 'Falta la fecha inicial del caso sintético de respuesta.'
                    }
                    $portalIncidentCaseFixtureEnvironment.WMS_MOBILE_GROUP_PORTAL_CASE_REPLY_UPDATED_AT = $portalIncidentCaseFixture.updatedAtSql
                }
                if ($PortalCaseNoticeRead) {
                    if ($portalIncidentCaseFixture.noticeUpdatedAt -cnotmatch '\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z' -or
                        $portalIncidentCaseFixture.noticeId -cnotmatch '\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z') {
                        throw 'Faltan los datos de partida del aviso sintético de Atención.'
                    }
                    $portalIncidentCaseFixtureEnvironment.WMS_MOBILE_GROUP_PORTAL_CASE_NOTICE_ID = $portalIncidentCaseFixture.noticeId
                    $portalIncidentCaseFixtureEnvironment.WMS_MOBILE_GROUP_PORTAL_CASE_NOTICE_UPDATED_AT = $portalIncidentCaseFixture.noticeUpdatedAt
                }
            }
        }
        if ($ExperienceRecognition) {
            $experienceFixtureScript = Join-Path $repo 'tests/Support/mobile-experience-recognition-fixture.php'
            $experienceEnvironment = $groupFixtureEnvironment.Clone()
            $experienceEnvironment.WMS_MOBILE_GROUP_EXPERIENCE_RECOGNITION = 'true'
            $experienceResult = Invoke-CapturedLabProcess $php @($experienceFixtureScript, 'seed') $experienceEnvironment
            Write-LabTestResult $experienceResult
            $groupExperienceSeeded = $true
            $experienceFixture = $experienceResult.Stdout | ConvertFrom-Json
            if ($experienceFixture.sha256 -cnotmatch '\A[0-9a-f]{64}\z') { throw 'Falta la huella de partida de Experience.' }
            $experienceEnvironment.WMS_MOBILE_GROUP_EXPERIENCE_SNAPSHOT = $experienceFixture.sha256
        }
        if ($runPortalReturns) {
            $returnsFixtureScript = Join-Path $repo 'tests/Support/mobile-portal-returns-fixture.php'
            $returnsEnvironment = $groupFixtureEnvironment.Clone()
            $returnsEnvironment.WMS_MOBILE_GROUP_PORTAL_RETURNS_MODE = $script:mobileGroupedPortalReturnsMode
            $returnsResult = Invoke-CapturedLabProcess $php @($returnsFixtureScript, 'seed') $returnsEnvironment
            $portalReturnsSeeded = $returnsResult.ExitCode -eq 0
            Write-LabTestResult $returnsResult
            $returnsFixture = $returnsResult.Stdout | ConvertFrom-Json
            if ($returnsFixture.sha256 -cnotmatch '\A[0-9a-f]{64}\z') { throw 'Falta la huella de partida de devoluciones.' }
            $returnsEnvironment.WMS_MOBILE_GROUP_PORTAL_RETURNS_SNAPSHOT = $returnsFixture.sha256
        }
        if ($LocationCapacity) {
            $capacityFixtureScript = Join-Path $repo 'tests/Support/mobile-location-capacity-fixture.php'
            $capacitySmokeScript = Join-Path $repo 'tests/Support/mobile-location-capacity-smoke.mjs'
            $capacityEnvironment = $groupFixtureEnvironment.Clone()
            $capacityResult = Invoke-CapturedLabProcess $php @($capacityFixtureScript, 'seed') $capacityEnvironment
            $locationCapacitySeeded = $capacityResult.ExitCode -eq 0
            Write-LabTestResult $capacityResult
            $capacityFixture = $capacityResult.Stdout | ConvertFrom-Json
            if ($capacityFixture.sha256 -cnotmatch '\A[0-9a-f]{64}\z') { throw 'Falta la huella de partida de capacidad.' }
            $capacityEnvironment.WMS_MOBILE_GROUP_LOCATION_CAPACITY_SNAPSHOT = $capacityFixture.sha256
        }
        if ($CountDiscrepancyApproval) {
            $countApprovalFixtureScript = Join-Path $repo 'tests/Support/mobile-count-approval-fixture.php'
            $countApprovalEnvironment = $groupFixtureEnvironment.Clone()
            $countApprovalResult = Invoke-CapturedLabProcess $php @($countApprovalFixtureScript, 'seed') $countApprovalEnvironment
            $countApprovalSeeded = $countApprovalResult.ExitCode -eq 0
            Write-LabTestResult $countApprovalResult
            $countApprovalFixture = $countApprovalResult.Stdout | ConvertFrom-Json
            if ($countApprovalFixture.sha256 -cnotmatch '\A[0-9a-f]{64}\z') { throw 'Falta la huella de partida de aprobación de discrepancia.' }
            $countApprovalEnvironment.WMS_MOBILE_GROUP_COUNT_APPROVAL_SHA256 = $countApprovalFixture.sha256
        }
        if ($BlindCountStart) {
            $countStartFixtureScript = Join-Path $repo 'tests/Support/mobile-blind-count-start-fixture.php'
            $countStartSmokeScript = Join-Path $repo 'tests/Support/mobile-blind-count-start-smoke.mjs'
            $countStartEnvironment = $groupFixtureEnvironment.Clone()
            $countStartResult = Invoke-CapturedLabProcess $php @($countStartFixtureScript, 'seed') $countStartEnvironment
            $countStartSeeded = $countStartResult.ExitCode -eq 0
            Write-LabTestResult $countStartResult
            $countStartFixture = $countStartResult.Stdout | ConvertFrom-Json
            if ($countStartFixture.sha256 -cnotmatch '\A[0-9a-f]{64}\z') { throw 'Falta la huella de partida del alta de recuento.' }
            $countStartEnvironment.WMS_MOBILE_GROUP_BLIND_COUNT_START_SHA256 = $countStartFixture.sha256
        }
        Start-LabApplication
        try { Show-LabStatus } catch { Show-LabStatus }
        $scenarioEnvironment = @{}
        if ($DispatchDeparture) {
            $prefix = 'MAXIMO_LAB_DISPATCH_CONFIRMATION_'
            $variables = @{
                E2E = '1'; DISPATCH_ID = $departure.dispatchId; REFERENCE = $departure.reference
                CLIENT_ID = $departure.clientId; WAREHOUSE_ID = $departure.warehouseId; MANIFEST_ID = $departure.manifestId
                LOADED_UNITS = [string]$departure.loadedUnits; DEPARTURE_DATE = $departure.departureDate; SIGNED_AT = $signedAt
                ADMIN_LOGIN = $departure.adminLogin; CONTROL_LOGIN = $departure.controlLogin; OTHER_ADMIN_LOGIN = $departure.otherAdminLogin
                OTHER_DISPATCH_ID = $departure.otherDispatchId; OTHER_REFERENCE = $departure.otherReference
                OTHER_CLIENT_ID = $departure.otherClientId; OTHER_WAREHOUSE_ID = $departure.otherWarehouseId
            }
            foreach ($entry in $variables.GetEnumerator()) { $scenarioEnvironment[$prefix + $entry.Key] = $entry.Value }
        }
        if ($runPickingShortageCount) {
            $prefix = if ($PickingShortageRecountRepeat) { 'MAXIMO_LAB_PICKING_SHORTAGE_RECOUNT_REPEAT_' } else { 'MAXIMO_LAB_PICKING_SHORTAGE_RECONCILIATION_' }
            $variables = @{
                E2E = '1'; REFERENCE = $reconciliation.reference; CLIENT_ID = $reconciliation.clientId; WAREHOUSE_ID = $reconciliation.warehouseId
                REASON = $reconciliation.reason
                ADMIN_LOGIN = $reconciliation.adminLogin; OTHER_ADMIN_LOGIN = $reconciliation.otherAdminLogin; CONTROL_LOGIN = $reconciliation.controlLogin
                OTHER_REFERENCE = $reconciliation.otherReference; OTHER_CLIENT_ID = $reconciliation.otherClientId
                OTHER_WAREHOUSE_ID = $reconciliation.otherWarehouseId
            }
            if ($PickingShortageRecountRepeat) {
                $variables.PREVIOUS_COUNT_ID = $reconciliation.countId
                $variables.PREVIOUS_COUNT_CLOSED_AT = $countClosedAt
            } else {
                $variables.COUNT_ID = $reconciliation.countId
                $variables.COUNT_CLOSED_AT = $countClosedAt
            }
            foreach ($entry in $variables.GetEnumerator()) { $scenarioEnvironment[$prefix + $entry.Key] = $entry.Value }
        }
        if ($PickingRelease) {
            $prefix = 'MAXIMO_LAB_PICKING_RELEASE_'
            $variables = @{
                E2E = '1'; RUN_ID = $releasedPicking.runId; TASK_ID = $releasedPicking.taskId; STEP_ID = $releasedPicking.stepId
                REFERENCE = $releasedPicking.reference; CLIENT_ID = $releasedPicking.clientId; WAREHOUSE_ID = $releasedPicking.warehouseId
                INITIAL_VERSION = $releasedPicking.initialVersion; REASON = $releasedPicking.reason; ACTOR_LOGIN = $releasedPicking.actorLogin
                CONTROL_LOGIN = $releasedPicking.controlLogin; OTHER_RUN_ID = $releasedPicking.otherRunId
                OTHER_CLIENT_ID = $releasedPicking.otherClientId; OTHER_WAREHOUSE_ID = $releasedPicking.otherWarehouseId
            }
            foreach ($entry in $variables.GetEnumerator()) { $scenarioEnvironment[$prefix + $entry.Key] = $entry.Value }
        }
        if ($BookingLifecycle) {
            $prefix = 'MAXIMO_LAB_BOOKING_LIFECYCLE_'
            $variables = @{
                E2E = '1'; PHASE = 'write'; CLIENT_ID = $bookingJourney.clientId; OTHER_CLIENT_ID = $bookingJourney.otherClientId
                WAREHOUSE_ID = $bookingJourney.warehouseId; WAREHOUSE_NAME = $bookingJourney.warehouseName
                UNSCOPED_WAREHOUSE_ID = $bookingJourney.unscopedWarehouseId; OTHER_WAREHOUSE_ID = $bookingJourney.otherWarehouseId
                OWNER_LOGIN = $bookingJourney.ownerLogin; PEER_LOGIN = $bookingJourney.peerLogin
                FOREIGN_LOGIN = $bookingJourney.foreignLogin; ADMIN_LOGIN = $bookingJourney.adminLogin
                SCHEDULED_DATE = $bookingJourney.scheduledDate; CARRIER_NAME = $bookingJourney.carrierName; NOTES = $bookingJourney.notes
                TIME_FROM = $bookingJourney.timeFrom; TIME_TO = $bookingJourney.timeTo; LOADING_DOCK = $bookingJourney.loadingDock
                PALLETS = $bookingJourney.palletsExpected; REASON = $bookingJourney.reason
                OTHER_BOOKING_ID = $bookingJourney.otherBookingId; OTHER_REFERENCE = $bookingJourney.otherReference
                BOOKING_ID = $null; REFERENCE = $null; NOTICE_ID = $null
            }
            foreach ($entry in $variables.GetEnumerator()) { $scenarioEnvironment[$prefix + $entry.Key] = $entry.Value }
        }
        if ($ExecutiveShiftBoard) {
            $prefix = 'MAXIMO_LAB_SHIFT_BOARD_'
            $variables = @{
                E2E = '1'
                CLIENT_ID = $shiftBoardFixture.clientId
                CLIENT_NAME = $shiftBoardFixture.clientName
                WAREHOUSE_ID = $shiftBoardFixture.warehouseId
                WAREHOUSE_NAME = $shiftBoardFixture.warehouseName
                OTHER_CLIENT_ID = $shiftBoardFixture.otherClientId
                OTHER_CLIENT_NAME = $shiftBoardFixture.otherClientName
                OTHER_WAREHOUSE_ID = $shiftBoardFixture.otherWarehouseId
                ADMIN_LOGIN = $shiftBoardFixture.adminLogin
                EXECUTIVE_LOGIN = $shiftBoardFixture.executiveLogin
                OPERATOR_LOGIN = $shiftBoardFixture.operatorLogin
                PENDING_ID = $shiftBoardFixture.pendingId
                BLOCKED_ID = $shiftBoardFixture.blockedId
                EXPIRED_ID = $shiftBoardFixture.expiredId
                OTHER_TASK_ID = $shiftBoardFixture.otherTaskId
            }
            foreach ($entry in $variables.GetEnumerator()) { $scenarioEnvironment[$prefix + $entry.Key] = $entry.Value }
        }
        if ($PortalBookingNotices) {
            $prefix = 'MAXIMO_LAB_PORTAL_BOOKING_NOTICES_'
            $variables = @{
                E2E = '1'
                NOTICE_ID = $bookingNotices.noticeId
                BOOKING_ID = $bookingNotices.bookingId
                REFERENCE = $bookingNotices.reference
                STATUS = $bookingNotices.status
                STATUS_LABEL = $bookingNotices.statusLabel
                OWNER_LOGIN = $bookingNotices.ownerLogin
                PEER_OWNER_LOGIN = $bookingNotices.peerOwnerLogin
                OTHER_OWNER_LOGIN = $bookingNotices.otherOwnerLogin
                OTHER_NOTICE_ID = $bookingNotices.otherNoticeId
                OTHER_BOOKING_ID = $bookingNotices.otherBookingId
                OTHER_REFERENCE = $bookingNotices.otherReference
                DELEGATE_LOGIN = $bookingNotices.delegateLogin
            }
            foreach ($entry in $variables.GetEnumerator()) { $scenarioEnvironment[$prefix + $entry.Key] = $entry.Value }
        }
        if ($BookingOperation) {
            $prefix = 'MAXIMO_LAB_BOOKING_OPERATION_'
            $variables = @{
                E2E = '1'
                BOOKING_ID = $operationalBooking.bookingId
                REFERENCE = $operationalBooking.reference
                CLIENT_ID = $operationalBooking.clientId
                WAREHOUSE_ID = $operationalBooking.warehouseId
                OTHER_BOOKING_ID = $operationalBooking.otherBookingId
                OTHER_REFERENCE = $operationalBooking.otherReference
                OTHER_CLIENT_ID = $operationalBooking.otherClientId
                OTHER_WAREHOUSE_ID = $operationalBooking.otherWarehouseId
                OPERATOR_LOGIN = $operationalBooking.operatorLogin
                ADMIN_LOGIN = $operationalBooking.adminLogin
                OWNER_LOGIN = $operationalBooking.ownerLogin
                SCHEDULED_DATE = $operationalBooking.scheduledDate
                TIME_FROM = $operationalBooking.timeFrom
                TIME_TO = $operationalBooking.timeTo
                LOADING_DOCK = $operationalBooking.loadingDock
                PALLETS = $operationalBooking.pallets
            }
            foreach ($entry in $variables.GetEnumerator()) { $scenarioEnvironment[$prefix + $entry.Key] = $entry.Value }
        }
        if ($DispatchDeliveryNote) {
            $prefix = 'MAXIMO_LAB_DISPATCH_DELIVERY_NOTE_'
            $variables = @{
                E2E = '1'; SHIPMENT_ID = $deliveryNoteFixture.shipmentId; REFERENCE = $deliveryNoteFixture.reference
                CLIENT_ID = $deliveryNoteFixture.clientId; WAREHOUSE_ID = $deliveryNoteFixture.warehouseId
                OTHER_SHIPMENT_ID = $deliveryNoteFixture.otherShipmentId; OTHER_REFERENCE = $deliveryNoteFixture.otherReference
                OTHER_CLIENT_ID = $deliveryNoteFixture.otherClientId; OTHER_WAREHOUSE_ID = $deliveryNoteFixture.otherWarehouseId
                OPERATOR_LOGIN = $deliveryNoteFixture.operatorLogin; ADMIN_LOGIN = $deliveryNoteFixture.adminLogin
                CONTROL_LOGIN = $deliveryNoteFixture.controlLogin
            }
            foreach ($entry in $variables.GetEnumerator()) { $scenarioEnvironment[$prefix + $entry.Key] = $entry.Value }
        }
        if ($PackingBarcodePreview) {
            $prefix = 'MAXIMO_LAB_PACKING_BARCODE_PREVIEW_'
            $variables = @{
                E2E = '1'
                JOB_ID = $barcode.jobId
                PARCEL_ID = $barcode.parcelId
                REFERENCE = $barcode.reference
                CODE = $barcode.code
                CLIENT_ID = $barcode.clientId
                WAREHOUSE_ID = $barcode.warehouseId
                OTHER_JOB_ID = $barcode.otherJobId
                OTHER_PARCEL_ID = $barcode.otherParcelId
                OTHER_REFERENCE = $barcode.otherReference
                VOIDED_PARCEL_ID = $barcode.voidedParcelId
                ACTOR_LOGIN = $barcode.actorLogin
                CONTROL_LOGIN = $barcode.controlLogin
                WIDTH = $barcode.width
                BARS = ConvertTo-Json -InputObject $barcode.bars -Depth 4 -Compress
            }
            foreach ($entry in $variables.GetEnumerator()) { $scenarioEnvironment[$prefix + $entry.Key] = $entry.Value }
        }
        if ($ExecutiveDailyOperations) {
            $prefix = 'MAXIMO_LAB_EXECUTIVE_DAILY_OPERATIONS_'
            $variables = @{
                E2E = '1'
                QUERY = $operations.query
                CLIENT_ID = $operations.clientId
                CLIENT_NAME = $operations.clientName
                OTHER_CLIENT_ID = $operations.otherClientId
                OTHER_CLIENT_NAME = $operations.otherClientName
                INACTIVE_CLIENT_ID = $operations.inactiveClientId
                DATE = $operations.date
                EMPTY_DATE = $operations.emptyDate
                EXECUTIVE_LOGIN = $operations.executiveLogin
                ADMIN_LOGIN = $operations.adminLogin
                CONTROL_LOGIN = $operations.controlLogin
                DAY = ConvertTo-Json -InputObject $operations.day -Depth 4 -Compress
                ITEMS = ConvertTo-Json -InputObject $operations.items -Depth 4 -Compress
                OTHER_DAY = ConvertTo-Json -InputObject $operations.otherDay -Depth 4 -Compress
                OTHER_ITEMS = ConvertTo-Json -InputObject $operations.otherItems -Depth 4 -Compress
            }
            foreach ($entry in $variables.GetEnumerator()) { $scenarioEnvironment[$prefix + $entry.Key] = $entry.Value }
        }
        if ($ExecutiveShiftBoardProposals) {
            $prefix = 'MAXIMO_LAB_SHIFT_BOARD_PROPOSALS_'
            $variables = @{
                E2E = '1'
                CLIENT_ID = $turnProposals.clientId
                WAREHOUSE_ID = $turnProposals.warehouseId
                OTHER_CLIENT_ID = $turnProposals.otherClientId
                OTHER_WAREHOUSE_ID = $turnProposals.otherWarehouseId
                OTHER_REFERENCE = $turnProposals.otherReference
                EXCLUDED_REFERENCE = $turnProposals.excludedReference
                ADMIN_LOGIN = $turnProposals.adminLogin
                EXECUTIVE_LOGIN = $turnProposals.executiveLogin
                CONTROL_LOGIN = $turnProposals.controlLogin
                PROPOSALS = ConvertTo-Json -InputObject $turnProposals.proposals -Compress
            }
            foreach ($entry in $variables.GetEnumerator()) { $scenarioEnvironment[$prefix + $entry.Key] = $entry.Value }
        }
        if ($ReceiptCheckHistory) {
            $prefix = 'MAXIMO_LAB_RECEIPT_CHECK_HISTORY_'
            $variables = @{
                E2E = '1'
                TASK_ID = $history.taskId
                REFERENCE = $history.reference
                CLIENT_ID = $history.clientId
                WAREHOUSE_ID = $history.warehouseId
                OTHER_TASK_ID = $history.otherTaskId
                ADMIN_LOGIN = $history.adminLogin
                OPERATOR_LOGIN = $history.operatorLogin
                OTHER_OPERATOR_LOGIN = $history.otherOperatorLogin
            }
            foreach ($entry in $variables.GetEnumerator()) { $scenarioEnvironment[$prefix + $entry.Key] = $entry.Value }
        }
        if ($ExecutiveClientCapacity) {
            $prefix = 'MAXIMO_LAB_EXECUTIVE_CLIENT_CAPACITY_'
            $variables = @{
                E2E = '1'
                QUERY = $directory.query
                ADMIN_LOGIN = $directory.adminLogin
                CLIENT_A_ID = $directory.clientA.clientId
                CLIENT_A_NAME = $directory.clientA.name
                WAREHOUSE_A_ID = $directory.capacitySites.A.warehouseId
                WAREHOUSE_A_NAME = $directory.capacitySites.A.warehouseName
                LOCATION_A_CODE = $directory.capacitySites.A.locationCode
                LOCATION_A_MAX_PALLETS = $directory.capacitySites.A.maxPallets
                CLIENT_B_ID = $directory.clientB.clientId
                CLIENT_B_NAME = $directory.clientB.name
                WAREHOUSE_B_ID = $directory.capacitySites.B.warehouseId
                WAREHOUSE_B_NAME = $directory.capacitySites.B.warehouseName
                LOCATION_B_CODE = $directory.capacitySites.B.locationCode
                LOCATION_B_MAX_PALLETS = $directory.capacitySites.B.maxPallets
                OTHER_CLIENT_ID = $directory.otherClient.clientId
                OTHER_CLIENT_NAME = $directory.otherClient.name
                OTHER_WAREHOUSE_ID = $directory.capacitySites.C.warehouseId
            }
            foreach ($entry in $variables.GetEnumerator()) { $scenarioEnvironment[$prefix + $entry.Key] = $entry.Value }
        }
        if ($ExecutiveClientDirectory) {
            $prefix = 'MAXIMO_LAB_EXECUTIVE_CLIENT_DIRECTORY_'
            $variables = @{
                E2E = '1'
                QUERY = $directory.query
                CLIENT_A_ID = $directory.clientA.clientId
                CLIENT_A_NAME = $directory.clientA.name
                CLIENT_A_CODE = $directory.clientA.code
                CLIENT_A_CITY = $directory.clientA.city
                CLIENT_A_COUNTRY = $directory.clientA.country
                CLIENT_B_ID = $directory.clientB.clientId
                CLIENT_B_NAME = $directory.clientB.name
                CLIENT_B_CODE = $directory.clientB.code
                OTHER_CLIENT_ID = $directory.otherClient.clientId
                OTHER_CLIENT_NAME = $directory.otherClient.name
                OTHER_CLIENT_CODE = $directory.otherClient.code
                INACTIVE_CLIENT_ID = $directory.inactiveClient.clientId
                INACTIVE_CLIENT_NAME = $directory.inactiveClient.name
                INACTIVE_CLIENT_CODE = $directory.inactiveClient.code
                ADMIN_LOGIN = $directory.adminLogin
                EXECUTIVE_LOGIN = $directory.executiveLogin
                OPERATOR_LOGIN = $directory.operatorLogin
                PORTAL_LOGIN = $directory.portalLogin
            }
            foreach ($entry in $variables.GetEnumerator()) { $scenarioEnvironment[$prefix + $entry.Key] = $entry.Value }
        }
        if ($PortalOrderCancellation) {
            $scenarioEnvironment = @{
                MAXIMO_LAB_PORTAL_ORDER_CANCELLATION_E2E = '1'
                MAXIMO_LAB_PORTAL_ORDER_CANCELLATION_ORDER_ID = $orderCancellation.orderId
                MAXIMO_LAB_PORTAL_ORDER_CANCELLATION_REFERENCE = $orderCancellation.reference
                MAXIMO_LAB_PORTAL_ORDER_CANCELLATION_CLIENT_ID = $orderCancellation.clientId
                MAXIMO_LAB_PORTAL_ORDER_CANCELLATION_OWNER_LOGIN = $orderCancellation.ownerLogin
                MAXIMO_LAB_PORTAL_ORDER_CANCELLATION_DELEGATE_LOGIN = $orderCancellation.delegateLogin
                MAXIMO_LAB_PORTAL_ORDER_CANCELLATION_OTHER_OWNER_LOGIN = $orderCancellation.otherOwnerLogin
                MAXIMO_LAB_PORTAL_ORDER_CANCELLATION_OTHER_CLIENT_ID = $orderCancellation.otherClientId
                MAXIMO_LAB_PORTAL_ORDER_CANCELLATION_OTHER_ORDER_ID = $orderCancellation.otherOrderId
                MAXIMO_LAB_PORTAL_ORDER_CANCELLATION_OTHER_REFERENCE = $orderCancellation.otherReference
                MAXIMO_LAB_PORTAL_ORDER_CANCELLATION_INELIGIBLE_ORDER_ID = $orderCancellation.ineligibleOrderId
                MAXIMO_LAB_PORTAL_ORDER_CANCELLATION_INELIGIBLE_REFERENCE = $orderCancellation.ineligibleReference
            }
        }
        if ($AgendaBlind) {
            $scenarioEnvironment = @{
                MAXIMO_LAB_BOOKING_ID = $fixture.bookingId
                MAXIMO_LAB_BOOKING_REFERENCE = $fixture.bookingReference
                MAXIMO_LAB_BOOKING_OTHER_ID = $fixture.bookingOtherId
                MAXIMO_LAB_BOOKING_OTHER_REFERENCE = $fixture.bookingOtherReference
                MAXIMO_LAB_BOOKING_DATE = $fixture.bookingDate
                MAXIMO_LAB_BLIND_COUNT_ID = $fixture.blindCountId
                MAXIMO_LAB_BLIND_COUNT_OTHER_ID = $fixture.blindCountOtherId
                MAXIMO_LAB_BLIND_COUNT_LINE_ID = $fixture.blindCountLineId
                MAXIMO_LAB_BLIND_COUNT_OTHER_LINE_ID = $fixture.blindCountOtherLineId
                MAXIMO_LAB_BLIND_COUNT_SKU = $fixture.blindCountSku
                MAXIMO_LAB_BLIND_COUNT_LOCATION = $fixture.blindCountLocation
                MAXIMO_LAB_BLIND_COUNT_WAREHOUSE = $fixture.blindCountWarehouse
                MAXIMO_LAB_BLIND_COUNT_LOT = $fixture.blindCountLot
            }
            if ($BlindCapture) { $scenarioEnvironment.MAXIMO_LAB_BLIND_CAPTURE = '1' }
            if ($BlindCaptureConsumer) { $scenarioEnvironment.MAXIMO_LAB_BLIND_CAPTURE_E2E = '1' }
            if ($PickingPlanning) {
                $scenarioEnvironment.MAXIMO_LAB_PICKING_DETAIL_E2E = '1'
                $scenarioEnvironment.MAXIMO_LAB_PICKING_SKU = $fixture.pickingSku
                $scenarioEnvironment.MAXIMO_LAB_PICKING_ID = $fixture.pickingId
                $scenarioEnvironment.MAXIMO_LAB_PICKING_ORDER_REFERENCE = $fixture.pickingOrderReference
                $scenarioEnvironment.MAXIMO_LAB_PICKING_CLIENT_ID = $fixture.pickingClientId
                $scenarioEnvironment.MAXIMO_LAB_PICKING_WAREHOUSE_ID = $fixture.pickingWarehouseId
                $scenarioEnvironment.MAXIMO_LAB_PICKING_WAREHOUSE = $fixture.pickingWarehouse
                $scenarioEnvironment.MAXIMO_LAB_PICKING_LOCATION = $fixture.pickingLocation
                $scenarioEnvironment.MAXIMO_LAB_PICKING_UNITS = [string]$fixture.pickingUnits
            }
            if ($PackingRead) {
                $scenarioEnvironment.MAXIMO_LAB_PACKING_ID = $fixture.packingId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_OTHER_ID = $fixture.packingOtherId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_REFERENCE = $fixture.packingReference
                $scenarioEnvironment.MAXIMO_LAB_PACKING_OTHER_REFERENCE = $fixture.packingOtherReference
                $scenarioEnvironment.MAXIMO_LAB_PACKING_CLIENT_ID = $fixture.packingClientId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_WAREHOUSE_ID = $fixture.packingWarehouseId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_OTHER_WAREHOUSE_ID = $fixture.packingOtherWarehouseId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_PARCELS = [string]$fixture.packingParcels
                $scenarioEnvironment.MAXIMO_LAB_PACKING_REMAINING_UNITS = [string]$fixture.packingRemainingUnits
                $scenarioEnvironment.MAXIMO_LAB_ORDER_ID = $fixture.packingOrderId
                $scenarioEnvironment.MAXIMO_LAB_ORDER_REFERENCE = $fixture.packingReference
            }
            if ($PackingParcel) {
                $scenarioEnvironment.MAXIMO_LAB_PACKING_PARCEL_E2E = '1'
                $scenarioEnvironment.MAXIMO_LAB_PACKING_PARCEL_JOB_ID = $fixture.packingId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_PARCEL_REFERENCE = $fixture.packingReference
                $scenarioEnvironment.MAXIMO_LAB_PACKING_PARCEL_SKU = $fixture.packingSku
                $scenarioEnvironment.MAXIMO_LAB_PACKING_PARCEL_UNITS = [string]$fixture.packingParcelUnits
            }
            if ($PackingMixed) {
                $mixed = $fixture.packingMixed
                $scenarioEnvironment.MAXIMO_LAB_PACKING_MIXED_E2E = '1'
                $scenarioEnvironment.MAXIMO_LAB_PACKING_MIXED_JOB_ID = $mixed.jobId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_MIXED_REFERENCE = $mixed.reference
                $scenarioEnvironment.MAXIMO_LAB_PACKING_MIXED_CLIENT_ID = $mixed.clientId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_MIXED_WAREHOUSE_ID = $mixed.warehouseId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_MIXED_RUN_ID = $mixed.pickingId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_MIXED_PARCELS = ConvertTo-Json -InputObject @($mixed.parcels) -Depth 5 -Compress
            }
            if ($PackingLabels) {
                $labels = $fixture.packingLabels
                $scenarioEnvironment.MAXIMO_LAB_PACKING_LABELS_E2E = '1'
                $scenarioEnvironment.MAXIMO_LAB_PACKING_LABELS_JOB_ID = $labels.jobId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_LABELS_REFERENCE = $labels.reference
                $scenarioEnvironment.MAXIMO_LAB_PACKING_LABELS_CLIENT_ID = $labels.clientId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_LABELS_WAREHOUSE_ID = $labels.warehouseId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_LABELS_OTHER_JOB_ID = $labels.otherJobId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_LABELS_OTHER_REFERENCE = $labels.otherReference
                $scenarioEnvironment.MAXIMO_LAB_PACKING_LABELS_VOIDED_CODE = $labels.voidedCode
                $scenarioEnvironment.MAXIMO_LAB_PACKING_LABELS_LABELS = ConvertTo-Json -InputObject @($labels.labels) -Depth 4 -Compress
            }
            if ($PackingAudit) {
                $audit = $fixture.packingAudit
                $scenarioEnvironment.MAXIMO_LAB_PACKING_AUDIT_E2E = '1'
                $scenarioEnvironment.MAXIMO_LAB_PACKING_AUDIT_JOB_ID = $audit.jobId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_AUDIT_REFERENCE = $audit.reference
                $scenarioEnvironment.MAXIMO_LAB_PACKING_AUDIT_CLIENT_ID = $audit.clientId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_AUDIT_WAREHOUSE_ID = $audit.warehouseId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_AUDIT_OTHER_JOB_ID = $audit.otherJobId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_AUDIT_EVENTS = ConvertTo-Json -InputObject @($audit.events) -Compress
            }
            if ($PackingVoid) {
                $void = $fixture.packingVoid
                $scenarioEnvironment.MAXIMO_LAB_PACKING_VOID_E2E = '1'
                $scenarioEnvironment.MAXIMO_LAB_PACKING_VOID_JOB_ID = $void.jobId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_VOID_REFERENCE = $void.reference
                $scenarioEnvironment.MAXIMO_LAB_PACKING_VOID_CLIENT_ID = $void.clientId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_VOID_WAREHOUSE_ID = $void.warehouseId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_VOID_PARCEL_ID = $void.parcelId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_VOID_LABEL_CODE = $void.labelCode
                $scenarioEnvironment.MAXIMO_LAB_PACKING_VOID_UNITS = [string]$void.units
                $scenarioEnvironment.MAXIMO_LAB_PACKING_VOID_OTHER_PARCEL_ID = $void.otherParcelId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_VOID_OTHER_LABEL_CODE = $void.otherLabelCode
                $scenarioEnvironment.MAXIMO_LAB_PACKING_VOID_OTHER_JOB_ID = $void.otherJobId
            }
            if ($PackingReopen) {
                $reopen = $fixture.packingReopen
                $scenarioEnvironment.MAXIMO_LAB_PACKING_REOPEN_E2E = '1'
                $scenarioEnvironment.MAXIMO_LAB_PACKING_REOPEN_JOB_ID = $reopen.jobId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_REOPEN_REFERENCE = $reopen.reference
                $scenarioEnvironment.MAXIMO_LAB_PACKING_REOPEN_CLIENT_ID = $reopen.clientId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_REOPEN_WAREHOUSE_ID = $reopen.warehouseId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_REOPEN_PARCELS = [string]$reopen.parcels
                $scenarioEnvironment.MAXIMO_LAB_PACKING_REOPEN_OTHER_JOB_ID = $reopen.otherJobId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_REOPEN_REASON = $reopen.reason
            }
            if ($PackingConfirm) {
                $scenarioEnvironment.MAXIMO_LAB_PACKING_CONFIRM_E2E = '1'
                $scenarioEnvironment.MAXIMO_LAB_PACKING_CONFIRM_JOB_ID = $fixture.packingId
                $scenarioEnvironment.MAXIMO_LAB_PACKING_CONFIRM_REFERENCE = $fixture.packingReference
            }
            if ($DispatchLoadingRead) {
                $scenarioEnvironment.MAXIMO_LAB_DISPATCH_LOADING_E2E = '1'
                $scenarioEnvironment.MAXIMO_LAB_DISPATCH_LOADING_ID = $fixture.dispatchLoadingId
                $scenarioEnvironment.MAXIMO_LAB_DISPATCH_LOADING_OTHER_ID = $fixture.dispatchLoadingOtherId
                $scenarioEnvironment.MAXIMO_LAB_DISPATCH_LOADING_CLIENT_ID = $fixture.dispatchLoadingClientId
                $scenarioEnvironment.MAXIMO_LAB_DISPATCH_LOADING_WAREHOUSE_ID = $fixture.dispatchLoadingWarehouseId
                $scenarioEnvironment.MAXIMO_LAB_DISPATCH_LOADING_OTHER_WAREHOUSE_ID = $fixture.dispatchLoadingOtherWarehouseId
                $scenarioEnvironment.MAXIMO_LAB_DISPATCH_LOADING_VEHICLE = $fixture.dispatchLoadingVehicle
                $scenarioEnvironment.MAXIMO_LAB_DISPATCH_LOADING_OTHER_VEHICLE = $fixture.dispatchLoadingOtherVehicle
                $scenarioEnvironment.MAXIMO_LAB_DISPATCH_LOADING_REFERENCE = $fixture.dispatchLoadingReference
                $scenarioEnvironment.MAXIMO_LAB_DISPATCH_LOADING_PENDING_CODE = $fixture.dispatchLoadingPendingCode
                $scenarioEnvironment.MAXIMO_LAB_DISPATCH_LOADING_VERIFIED_CODE = $fixture.dispatchLoadingVerifiedCode
                $scenarioEnvironment.MAXIMO_LAB_DISPATCH_LOADING_OTHER_CODE = $fixture.dispatchLoadingOtherCode
            }
            if ($InventoryMovementHistory) {
                $scenarioEnvironment.MAXIMO_LAB_INVENTORY_MOVEMENTS_E2E = '1'
                $scenarioEnvironment.MAXIMO_LAB_INVENTORY_MOVEMENTS_CLIENT_ID = $fixture.inventoryMovementClientId
                $scenarioEnvironment.MAXIMO_LAB_INVENTORY_MOVEMENTS_WAREHOUSE_ID = $fixture.inventoryMovementWarehouseId
                $scenarioEnvironment.MAXIMO_LAB_INVENTORY_MOVEMENTS_OTHER_WAREHOUSE_ID = $fixture.inventoryMovementOtherWarehouseId
                $scenarioEnvironment.MAXIMO_LAB_INVENTORY_MOVEMENTS_DATE = $fixture.inventoryMovementDate
                $scenarioEnvironment.MAXIMO_LAB_INVENTORY_MOVEMENTS_MOVEMENT_ID = $fixture.inventoryMovementId
                $scenarioEnvironment.MAXIMO_LAB_INVENTORY_MOVEMENTS_OTHER_MOVEMENT_ID = $fixture.inventoryMovementOtherId
                $scenarioEnvironment.MAXIMO_LAB_INVENTORY_MOVEMENTS_TYPE = $fixture.inventoryMovementType
                $scenarioEnvironment.MAXIMO_LAB_INVENTORY_MOVEMENTS_CONFIDENCE = $fixture.inventoryMovementConfidence
                $scenarioEnvironment.MAXIMO_LAB_INVENTORY_MOVEMENTS_DELTA = $fixture.inventoryMovementDelta
                $scenarioEnvironment.MAXIMO_LAB_INVENTORY_MOVEMENTS_OTHER_DELTA = $fixture.inventoryMovementOtherDelta
            }
            if ($fixture.portalDraftReference) {
                $scenarioEnvironment.MAXIMO_LAB_PORTAL_DRAFT_REFERENCE = $fixture.portalDraftReference
            }
            Write-LabTestResult (Invoke-CapturedLabProcess $node @(
                (Join-Path $repo 'tests/Support/mobile-agenda-blind-smoke.mjs')
            ) $scenarioEnvironment)
            if ($ShipmentDetail) {
                $scenarioEnvironment.MAXIMO_LAB_SHIPMENT_ID = $shipmentFixture.shipmentId
                $scenarioEnvironment.MAXIMO_LAB_SHIPMENT_REFERENCE = $shipmentFixture.shipmentReference
                $scenarioEnvironment.MAXIMO_LAB_SHIPMENT_OTHER_ID = $shipmentFixture.shipmentOtherId
                $scenarioEnvironment.MAXIMO_LAB_SHIPMENT_OTHER_REFERENCE = $shipmentFixture.shipmentOtherReference
                $scenarioEnvironment.MAXIMO_LAB_SHIPMENT_SKU = $shipmentFixture.shipmentSku
                Write-LabTestResult (Invoke-CapturedLabProcess $node @(
                    (Join-Path $repo 'tests/Support/mobile-shipment-detail-smoke.mjs')
                ) $scenarioEnvironment)
            }
        } elseif ($runGenericScenario) {
            Write-LabTestResult (Invoke-CapturedLabProcess $node @(
                (Join-Path $repo 'tests/Support/mobile-grouped-smoke.mjs'), 'grouped'
            ) @{})
        }
        if ($BookingPlanning) {
            $planning = $fixture.bookingPlanning
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_BOOKING_ID = $planning.bookingId
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_REFERENCE = $planning.reference
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_CLIENT_ID = $planning.clientId
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_WAREHOUSE_ID = $planning.warehouseId
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_WAREHOUSE_NAME = $planning.warehouseName
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_WAREHOUSE_CODE = $planning.warehouseCode
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_UNSCOPED_WAREHOUSE_ID = $planning.unscopedWarehouseId
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_SCHEDULED_DATE = $planning.scheduledDate
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_TIME_FROM = $planning.timeFrom
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_TIME_TO = $planning.timeTo
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_LOADING_DOCK = $planning.loadingDock
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_PALLETS = [string]$planning.palletsExpected
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_REASON = $planning.reason
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_NOTES = $planning.notes
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_OTHER_BOOKING_ID = $planning.otherBookingId
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_OTHER_REFERENCE = $planning.otherReference
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_OTHER_CLIENT_ID = $planning.otherClientId
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_OWNER_LOGIN = $planning.ownerLogin
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_PLANNING_OTHER_OWNER_LOGIN = $planning.otherOwnerLogin
        }
        if ($BookingSubmission) {
            $submission = $fixture.bookingSubmission
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_SUBMISSION_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_SUBMISSION_CLIENT_ID = $submission.clientId
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_SUBMISSION_OWNER_LOGIN = $submission.ownerLogin
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_SUBMISSION_OTHER_OWNER_LOGIN = $submission.otherOwnerLogin
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_SUBMISSION_DELEGATE_LOGIN = $submission.delegateLogin
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_SUBMISSION_PEER_OWNER_LOGIN = $submission.peerOwnerLogin
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_SUBMISSION_TYPE = $submission.type
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_SUBMISSION_SCHEDULED_DATE = $submission.scheduledDate
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_SUBMISSION_CARRIER_NAME = $submission.carrierName
            $scenarioEnvironment.MAXIMO_LAB_BOOKING_SUBMISSION_NOTES = $submission.notes
        }
        if ($runBookingDecision) {
            $approval = $fixture.bookingApproval
            $bookingPrefix = "MAXIMO_LAB_BOOKING_$($bookingAction.ToUpperInvariant())_"
            $bookingFields = @{
                E2E = '1'
                BOOKING_ID = $approval.bookingId
                REFERENCE = $approval.reference
                CLIENT_ID = $approval.clientId
                WAREHOUSE_ID = [string]$approval.warehouseId
                OTHER_BOOKING_ID = $approval.otherBookingId
                OTHER_REFERENCE = $approval.otherReference
                OWNER_LOGIN = $approval.ownerLogin
                OTHER_OWNER_LOGIN = $approval.otherOwnerLogin
                SCHEDULED_DATE = $approval.scheduledDate
                TIME_FROM = $approval.timeFrom
                TIME_TO = $approval.timeTo
                LOADING_DOCK = $approval.loadingDock
                PALLETS = [string]$approval.pallets
            }
            foreach ($field in $bookingFields.GetEnumerator()) {
                $scenarioEnvironment[$bookingPrefix + $field.Key] = $field.Value
            }
            if ($BookingRejection) { $scenarioEnvironment.MAXIMO_LAB_BOOKING_REJECTION_REASON = $approval.reason }
            if ($BookingCancellation) {
                $scenarioEnvironment.MAXIMO_LAB_BOOKING_CANCELLATION_DELEGATE_LOGIN = $approval.delegateLogin
                $scenarioEnvironment.MAXIMO_LAB_BOOKING_CANCELLATION_PEER_OWNER_LOGIN = $approval.peerOwnerLogin
            }
        }
        if ($BlindCapture) {
            Write-LabTestResult (Invoke-CapturedLabProcess $node @(
                (Join-Path $repo 'tests/Support/mobile-blind-capture-http.mjs')
            ) ($scenarioEnvironment + @{ WMS_MOBILE_BLIND_CAPTURE_HTTP = '1' }))
        }
        if ($PickingExecute) {
            $execution = $fixture.pickingExecution
            $executionHttp = @{
                WMS_MOBILE_PICKING_EXECUTE_HTTP = if ($PickingExecuteConsumer) { 'read' } else { 'write' }
                WMS_MOBILE_PICKING_EXECUTE_FIXTURE = ($execution | ConvertTo-Json -Compress)
            }
            Write-LabTestResult (Invoke-CapturedLabProcess $node @(
                (Join-Path $repo 'tests/Support/mobile-picking-execution-http.mjs')
            ) $executionHttp)
        }
        if ($PickingExecuteConsumer) {
            $scenarioEnvironment.MAXIMO_LAB_PICKING_EXECUTE_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_PICKING_EXECUTE_ID = $execution.pickingId
            $scenarioEnvironment.MAXIMO_LAB_PICKING_EXECUTE_ORDER_REFERENCE = $execution.pickingOrderReference
            $scenarioEnvironment.MAXIMO_LAB_PICKING_EXECUTE_CLIENT_ID = $execution.pickingClientId
            $scenarioEnvironment.MAXIMO_LAB_PICKING_EXECUTE_WAREHOUSE_ID = $execution.pickingWarehouseId
            $scenarioEnvironment.MAXIMO_LAB_PICKING_EXECUTE_ARTICLE = $execution.pickingSku
            $scenarioEnvironment.MAXIMO_LAB_PICKING_EXECUTE_LOCATION = $execution.pickingLocation
            $scenarioEnvironment.MAXIMO_LAB_PICKING_EXECUTE_LOT = $execution.pickingLot
            $scenarioEnvironment.MAXIMO_LAB_PICKING_EXECUTE_UNITS = [string]$execution.pickingUnits
        }
        if ($PickingMulti) {
            $multi = $fixture.pickingMulti
            $scenarioEnvironment.MAXIMO_LAB_PICKING_MULTI_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_PICKING_MULTI_RUN_ID = $multi.pickingId
            $scenarioEnvironment.MAXIMO_LAB_PICKING_MULTI_REFERENCE = $multi.pickingOrderReference
            $scenarioEnvironment.MAXIMO_LAB_PICKING_MULTI_CLIENT_ID = $multi.pickingClientId
            $scenarioEnvironment.MAXIMO_LAB_PICKING_MULTI_WAREHOUSE_ID = $multi.pickingWarehouseId
            $scenarioEnvironment.MAXIMO_LAB_PICKING_MULTI_STEPS = ConvertTo-Json -InputObject @($multi.pickingMultiSteps) -Depth 4 -Compress
        }
        if ($PickingShortage) {
            $shortage = $fixture.pickingShortage
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_RUN_ID = $shortage.pickingId
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_REFERENCE = $shortage.pickingOrderReference
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_SKU = $shortage.pickingSku
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_LOCATION = $shortage.pickingLocation
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_LOT = $shortage.pickingLot
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_PLANNED_UNITS = [string]$shortage.pickingUnits
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_PICKED_UNITS = [string]$shortage.pickingPickedUnits
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_REASON = $shortage.pickingShortageReason
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_CLIENT_ID = $shortage.pickingClientId
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_WAREHOUSE_ID = $shortage.pickingWarehouseId
            Write-LabTestResult (Invoke-CapturedLabProcess $node @(
                (Join-Path $repo 'tests/Support/mobile-picking-shortage-http.mjs')
            ) $scenarioEnvironment)
        }
        if ($CountDiscrepancies) {
            $differences = $fixture.countDiscrepancies
            $scenarioEnvironment.MAXIMO_LAB_COUNT_DISCREPANCY_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_COUNT_DISCREPANCY_COUNT_ID = $differences.countId
            $scenarioEnvironment.MAXIMO_LAB_COUNT_DISCREPANCY_OTHER_COUNT_ID = $differences.otherCountId
            $scenarioEnvironment.MAXIMO_LAB_COUNT_DISCREPANCY_CLIENT_ID = $differences.clientId
            $scenarioEnvironment.MAXIMO_LAB_COUNT_DISCREPANCY_WAREHOUSE_ID = $differences.warehouseId
            $scenarioEnvironment.MAXIMO_LAB_COUNT_DISCREPANCY_OTHER_CLIENT_ID = $differences.otherClientId
            $scenarioEnvironment.MAXIMO_LAB_COUNT_DISCREPANCY_OTHER_WAREHOUSE_ID = $differences.otherWarehouseId
            $scenarioEnvironment.MAXIMO_LAB_COUNT_DISCREPANCY_SKU = $differences.sku
            $scenarioEnvironment.MAXIMO_LAB_COUNT_DISCREPANCY_LOCATION = $differences.location
            $scenarioEnvironment.MAXIMO_LAB_COUNT_DISCREPANCY_ZONE = $differences.zone
            $scenarioEnvironment.MAXIMO_LAB_COUNT_DISCREPANCY_EXPECTED_UNITS = [string]$differences.expectedUnits
            $scenarioEnvironment.MAXIMO_LAB_COUNT_DISCREPANCY_FIRST_UNITS = [string]$differences.firstUnits
            $scenarioEnvironment.MAXIMO_LAB_COUNT_DISCREPANCY_SECOND_UNITS = [string]$differences.secondUnits
            $scenarioEnvironment.MAXIMO_LAB_COUNT_DISCREPANCY_DELTA_UNITS = [string]$differences.deltaUnits
            $scenarioEnvironment.MAXIMO_LAB_COUNT_DISCREPANCY_MOVEMENT_ID = $differences.movementId
        }
        if ($GuidedPalletReceipt) {
            $palletReceipt = $fixture.guidedPalletReceipt
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_PALLET_RECEIPT_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_PALLET_RECEIPT_TASK_ID = $palletReceipt.guidedReceiptTaskId
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_PALLET_RECEIPT_RECEIPT_ID = $palletReceipt.guidedReceiptRecordId
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_PALLET_RECEIPT_CLIENT_ID = $palletReceipt.guidedReceiptClientId
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_PALLET_RECEIPT_WAREHOUSE_ID = $palletReceipt.guidedReceiptWarehouseId
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_PALLET_RECEIPT_REFERENCE = $palletReceipt.guidedReceiptReference
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_PALLET_RECEIPT_NOTICE = $palletReceipt.guidedReceiptNotice
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_PALLET_RECEIPT_ARTICLE = $palletReceipt.guidedReceiptArticle
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_PALLET_RECEIPT_LOCATION = $palletReceipt.guidedReceiptLocation
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_PALLET_RECEIPT_LOT = $palletReceipt.guidedReceiptLot
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_PALLET_RECEIPT_UNITS_PER_PALLET = [string]$palletReceipt.guidedReceiptComposition.unitsPerPallet
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_PALLET_RECEIPT_FULL_PALLETS = [string]$palletReceipt.guidedReceiptComposition.fullPallets
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_PALLET_RECEIPT_PEAK_UNITS = [string]$palletReceipt.guidedReceiptComposition.peakUnits
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_PALLET_RECEIPT_TOTAL_UNITS = [string]$palletReceipt.guidedReceiptAcceptedUnits
        }
        if ($ReturnReinspection) {
            $returnCase = $fixture.supervisorReturn
            $returnFields = @{
                E2E = '1'
                CASE_ID = $returnCase.returnId
                LINE_ID = $returnCase.lineId
                QUARANTINE_ID = $returnCase.quarantineId
                CLIENT_ID = $returnCase.clientId
                WAREHOUSE_ID = $returnCase.warehouseId
                REFERENCE = $returnCase.reference
                DISPATCH_REFERENCE = $returnCase.dispatchReference
                RECEIVED_UNITS = [string]$returnCase.receivedUnits
                REASON = $returnCase.reason
                OWNER_LOGIN = $returnCase.ownerLogin
                FILE_BYTES = [string]$returnCase.fileBytes
                FILE_SHA256 = $returnCase.fileSha256
                OPERATOR_LOGIN = $returnCase.operatorLogin
                PEER_LOGIN = $returnCase.peerLogin
                OTHER_OPERATOR_LOGIN = $returnCase.otherOperatorLogin
                OTHER_CASE_ID = $returnCase.otherReturnId
                OTHER_LINE_ID = $returnCase.otherLineId
                OTHER_CLIENT_ID = $returnCase.otherClientId
                OTHER_WAREHOUSE_ID = $returnCase.otherWarehouseId
            }
            foreach ($field in $returnFields.GetEnumerator()) {
                $scenarioEnvironment['MAXIMO_LAB_RETURN_REINSPECTION_' + $field.Key] = $field.Value
            }
        } elseif ($runGroupedReturn) {
            $returnCase = $fixture.supervisorReturn
            $returnPrefix = if ($ReturnHeldRelease) { 'MAXIMO_LAB_RETURN_HELD_RELEASE_' }
                elseif ($ReturnEvidenceRead) { 'MAXIMO_LAB_RETURN_EVIDENCE_READ_' }
                elseif ($ReturnDecline) { 'MAXIMO_LAB_RETURN_DECLINE_' }
                elseif ($ReturnHold) { 'MAXIMO_LAB_RETURN_HOLD_' }
                elseif ($ReturnRejection) { 'MAXIMO_LAB_RETURN_REJECTION_' }
                elseif ($ReturnClose) { 'MAXIMO_LAB_RETURN_CLOSE_' }
                elseif ($ReturnReintegration) { 'MAXIMO_LAB_RETURN_REINTEGRATION_' }
                elseif ($PortalReturnDecision) { 'MAXIMO_LAB_PORTAL_RETURN_DECISION_' }
                elseif ($ReturnInspectionEvidence) { 'MAXIMO_LAB_RETURN_INSPECTION_EVIDENCE_' }
                elseif ($ReturnInspection) { 'MAXIMO_LAB_RETURN_INSPECTION_' }
                elseif ($ReturnReceiving) { 'MAXIMO_LAB_RETURN_RECEIVING_' }
                elseif ($ReturnArrival) { 'MAXIMO_LAB_RETURN_ARRIVAL_' }
                else { 'MAXIMO_LAB_SUPERVISOR_RETURN_AUTHORIZATION_' }
            $returnFields = @{
                E2E = '1'
                RETURN_ID = $returnCase.returnId
                REFERENCE = $returnCase.reference
                DISPATCH_REFERENCE = $returnCase.dispatchReference
                CLIENT_ID = $returnCase.clientId
                WAREHOUSE_ID = $returnCase.warehouseId
                OTHER_RETURN_ID = $returnCase.otherReturnId
                OTHER_REFERENCE = $returnCase.otherReference
                OTHER_CLIENT_ID = $returnCase.otherClientId
                OTHER_WAREHOUSE_ID = $returnCase.otherWarehouseId
                OWNER_LOGIN = $returnCase.ownerLogin
                OTHER_OWNER_LOGIN = $returnCase.otherOwnerLogin
            }
            if (!$ReturnEvidenceRead) { $returnFields.REASON = $returnCase.reason }
            if ($ReturnDecline) { $returnFields.LINE_COUNT = [string]$returnCase.lineCount }
            if (!$ReturnClose -and !$ReturnEvidenceRead) {
                $returnFields.UNITS = [string]$returnCase.units
                $returnFields.REQUIRES_CLIENT_DECISION = if ($returnCase.requiresClientDecision) { '1' } else { '0' }
            }
            foreach ($field in $returnFields.GetEnumerator()) {
                $scenarioEnvironment[$returnPrefix + $field.Key] = $field.Value
            }
            if ($ReturnReceiving -or $ReturnInspection -or $ReturnInspectionEvidence -or $ReturnReintegration -or $ReturnRejection -or $ReturnHold -or $ReturnHeldRelease) {
                $scenarioEnvironment[$returnPrefix + 'LINE_ID'] = $returnCase.lineId
                $scenarioEnvironment[$returnPrefix + 'OTHER_LINE_ID'] = $returnCase.otherLineId
                $scenarioEnvironment[$returnPrefix + 'EXPECTED_UNITS'] = [string]$returnCase.units
                $scenarioEnvironment[$returnPrefix + 'RECEIVED_UNITS'] = [string]$returnCase.receivedUnits
            }
            if ($ReturnInspection) {
                $scenarioEnvironment.MAXIMO_LAB_RETURN_INSPECTION_LOT = $returnCase.lot
                $scenarioEnvironment.MAXIMO_LAB_RETURN_INSPECTION_UNITS_PER_PALLET = [string]$returnCase.unitsPerPallet
                $scenarioEnvironment.MAXIMO_LAB_RETURN_INSPECTION_PALLET_COUNT = [string]$returnCase.palletCount
                $scenarioEnvironment.MAXIMO_LAB_RETURN_INSPECTION_PEAK_QUANTITIES = $returnCase.peakQuantities
            }
            if ($ReturnInspectionEvidence) {
                $scenarioEnvironment.MAXIMO_LAB_RETURN_INSPECTION_EVIDENCE_LOT = $returnCase.lot
                $scenarioEnvironment.MAXIMO_LAB_RETURN_INSPECTION_EVIDENCE_CLASSIFICATION = $returnCase.classification
            }
            if ($ReturnReintegration) {
                $scenarioEnvironment.MAXIMO_LAB_RETURN_REINTEGRATION_LOT = $returnCase.lot
                $scenarioEnvironment.MAXIMO_LAB_RETURN_REINTEGRATION_DESTINATION_ID = $returnCase.destinationId
                $scenarioEnvironment.MAXIMO_LAB_RETURN_REINTEGRATION_DESTINATION_CODE = $returnCase.destinationCode
                $scenarioEnvironment.MAXIMO_LAB_RETURN_REINTEGRATION_BLOCKED_DESTINATION_CODE = $returnCase.blockedDestinationCode
            }
            if ($PortalReturnDecision) {
                $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURN_DECISION_DELEGATE_LOGIN = $returnCase.delegateLogin
                $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURN_DECISION_OUTCOME = $returnCase.outcome
                $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURN_DECISION_EXPECTED_UNITS = [string]$returnCase.units
                $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURN_DECISION_RECEIVED_UNITS = [string]$returnCase.receivedUnits
            }
            if ($ReturnEvidenceRead) {
                $scenarioEnvironment.MAXIMO_LAB_RETURN_EVIDENCE_READ_LINE_ID = $returnCase.lineId
                $scenarioEnvironment.MAXIMO_LAB_RETURN_EVIDENCE_READ_OTHER_LINE_ID = $returnCase.otherLineId
                $scenarioEnvironment.MAXIMO_LAB_RETURN_EVIDENCE_READ_CLASSIFICATION = $returnCase.classification
                $scenarioEnvironment.MAXIMO_LAB_RETURN_EVIDENCE_READ_EXPECTED_UNITS = [string]$returnCase.expectedUnits
                $scenarioEnvironment.MAXIMO_LAB_RETURN_EVIDENCE_READ_RECEIVED_UNITS = [string]$returnCase.receivedUnits
                $scenarioEnvironment.MAXIMO_LAB_RETURN_EVIDENCE_READ_FILE_SHA256 = $returnCase.fileSha256
                $scenarioEnvironment.MAXIMO_LAB_RETURN_EVIDENCE_READ_FILE_BYTES = [string]$returnCase.fileBytes
            }
            if ($ReturnHeldRelease) {
                $scenarioEnvironment.MAXIMO_LAB_RETURN_HELD_RELEASE_LOT = $returnCase.lot
                $scenarioEnvironment.MAXIMO_LAB_RETURN_HELD_RELEASE_DESTINATION_ID = $returnCase.destinationId
                $scenarioEnvironment.MAXIMO_LAB_RETURN_HELD_RELEASE_DESTINATION_CODE = $returnCase.destinationCode
                $scenarioEnvironment.MAXIMO_LAB_RETURN_HELD_RELEASE_SOURCE_CODE = $returnCase.sourceCode
                $scenarioEnvironment.MAXIMO_LAB_RETURN_HELD_RELEASE_QUARANTINE_ID = $returnCase.quarantineId
                $scenarioEnvironment.MAXIMO_LAB_RETURN_HELD_RELEASE_RECEIPT_ID = $returnCase.receiptId
                $scenarioEnvironment.MAXIMO_LAB_RETURN_HELD_RELEASE_CASE_STATE = $returnCase.caseState
            }
            if ($ReturnHold) {
                $scenarioEnvironment.MAXIMO_LAB_RETURN_HOLD_CLASSIFICATION = $returnCase.classification
                $scenarioEnvironment.MAXIMO_LAB_RETURN_HOLD_LOT = $returnCase.lot
                $scenarioEnvironment.MAXIMO_LAB_RETURN_HOLD_DESTINATION_ID = $returnCase.destinationId
                $scenarioEnvironment.MAXIMO_LAB_RETURN_HOLD_DESTINATION_CODE = $returnCase.destinationCode
                $scenarioEnvironment.MAXIMO_LAB_RETURN_HOLD_NON_QUARANTINE_DESTINATION_CODE = $returnCase.nonQuarantineDestinationCode
            }
            if ($ReturnRejection) {
                $scenarioEnvironment.MAXIMO_LAB_RETURN_REJECTION_CLASSIFICATION = $returnCase.classification
                $scenarioEnvironment.MAXIMO_LAB_RETURN_REJECTION_LOT = $returnCase.lot
                $scenarioEnvironment.MAXIMO_LAB_RETURN_REJECTION_HELD_RETURN_ID = $returnCase.heldReturnId
                $scenarioEnvironment.MAXIMO_LAB_RETURN_REJECTION_HELD_LINE_ID = $returnCase.heldLineId
            }
            if ($ReturnClose) {
                $scenarioEnvironment.MAXIMO_LAB_RETURN_CLOSE_PENDING_RETURN_ID = $returnCase.pendingReturnId
                $scenarioEnvironment.MAXIMO_LAB_RETURN_CLOSE_PENDING_REFERENCE = $returnCase.pendingReference
                $scenarioEnvironment.MAXIMO_LAB_RETURN_CLOSE_LINE_COUNT = [string]$returnCase.lineCount
                $scenarioEnvironment.MAXIMO_LAB_RETURN_CLOSE_ACCEPTED_LINES = [string]$returnCase.acceptedLines
                $scenarioEnvironment.MAXIMO_LAB_RETURN_CLOSE_HELD_LINES = [string]$returnCase.heldLines
                $scenarioEnvironment.MAXIMO_LAB_RETURN_CLOSE_REJECTED_LINES = [string]$returnCase.rejectedLines
                $scenarioEnvironment.MAXIMO_LAB_RETURN_CLOSE_MISSING_LINES = [string]$returnCase.missingLines
            }
        }
        if ($ReceiptTaskCreation) {
            $documentCheck = $fixture.receiptTaskCreation
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_TASK_CREATION_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_TASK_CREATION_CLIENT_ID = $documentCheck.clientId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_TASK_CREATION_WAREHOUSE_ID = $documentCheck.warehouseId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_TASK_CREATION_RECEIPT_ID = $documentCheck.receiptId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_TASK_CREATION_REFERENCE = $documentCheck.reference
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_TASK_CREATION_PRIORITY = $documentCheck.priority
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_TASK_CREATION_CONTROL_RECEIPT_ID = $documentCheck.controlReceiptId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_TASK_CREATION_CONTROL_REFERENCE = $documentCheck.controlReference
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_TASK_CREATION_NO_NOTICE_RECEIPT_ID = $documentCheck.noNoticeReceiptId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_TASK_CREATION_NO_NOTICE_REFERENCE = $documentCheck.noNoticeReference
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_TASK_CREATION_OTHER_CLIENT_ID = $documentCheck.otherClientId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_TASK_CREATION_OTHER_WAREHOUSE_ID = $documentCheck.otherWarehouseId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_TASK_CREATION_OTHER_RECEIPT_ID = $documentCheck.otherReceiptId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_TASK_CREATION_OTHER_REFERENCE = $documentCheck.otherReference
        }
        if ($ReceiptCheckCompletion) {
            $documentCheck = $fixture.receiptCheckCompletion
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_COMPLETION_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_COMPLETION_TASK_ID = $documentCheck.taskId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_COMPLETION_REFERENCE = $documentCheck.reference
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_COMPLETION_STEP_ID = $documentCheck.stepId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_COMPLETION_CLIENT_ID = $documentCheck.clientId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_COMPLETION_WAREHOUSE_ID = $documentCheck.warehouseId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_COMPLETION_RECEIPT_ID = $documentCheck.receiptId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_COMPLETION_RECEIPT_REFERENCE = $documentCheck.receiptReference
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_COMPLETION_WEB_TASK_ID = $documentCheck.webTaskId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_COMPLETION_WEB_REFERENCE = $documentCheck.webReference
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_COMPLETION_OTHER_TASK_ID = $documentCheck.otherTaskId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_COMPLETION_OTHER_CLIENT_ID = $documentCheck.otherClientId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_COMPLETION_OTHER_WAREHOUSE_ID = $documentCheck.otherWarehouseId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_COMPLETION_OPERATOR_LOGIN = $documentCheck.operatorLogin
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_COMPLETION_ADMIN_LOGIN = $documentCheck.adminLogin
        }
        if ($ReceiptCheckRelease) {
            $documentCheck = $fixture.receiptCheckRelease
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_RELEASE_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_RELEASE_TASK_ID = $documentCheck.taskId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_RELEASE_REFERENCE = $documentCheck.reference
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_RELEASE_STEP_ID = $documentCheck.stepId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_RELEASE_CLIENT_ID = $documentCheck.clientId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_RELEASE_WAREHOUSE_ID = $documentCheck.warehouseId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_RELEASE_RECEIPT_ID = $documentCheck.receiptId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_RELEASE_RECEIPT_REFERENCE = $documentCheck.receiptReference
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_RELEASE_WEB_TASK_ID = $documentCheck.webTaskId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_RELEASE_WEB_REFERENCE = $documentCheck.webReference
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_RELEASE_OTHER_TASK_ID = $documentCheck.otherTaskId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_RELEASE_OTHER_CLIENT_ID = $documentCheck.otherClientId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_RELEASE_OTHER_WAREHOUSE_ID = $documentCheck.otherWarehouseId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_RELEASE_OPERATOR_LOGIN = $documentCheck.operatorLogin
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_RELEASE_NEXT_OPERATOR_LOGIN = $documentCheck.nextOperatorLogin
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_RELEASE_REASON = $documentCheck.reason
        }
        if ($ReceiptCheckIncident) {
            $documentCheck = $fixture.receiptCheckIncident
            $prefix = 'MAXIMO_LAB_RECEIPT_CHECK_INCIDENT_'
            $variables = @{
                E2E = '1'
                TASK_ID = $documentCheck.taskId
                REFERENCE = $documentCheck.reference
                CLIENT_ID = $documentCheck.clientId
                WAREHOUSE_ID = $documentCheck.warehouseId
                RECEIPT_ID = $documentCheck.receiptId
                RECEIPT_REFERENCE = $documentCheck.receiptReference
                STEP_ID = $documentCheck.stepId
                WEB_TASK_ID = $documentCheck.webTaskId
                WEB_REFERENCE = $documentCheck.webReference
                OTHER_TASK_ID = $documentCheck.otherTaskId
                OTHER_CLIENT_ID = $documentCheck.otherClientId
                OTHER_WAREHOUSE_ID = $documentCheck.otherWarehouseId
                OPERATOR_LOGIN = $documentCheck.operatorLogin
                ADMIN_LOGIN = $documentCheck.adminLogin
                REASON = $documentCheck.reason
            }
            foreach ($entry in $variables.GetEnumerator()) { $scenarioEnvironment[$prefix + $entry.Key] = $entry.Value }
        }
        if ($ReceiptCheckLifecycle) {
            $lifecycle = $fixture.receiptCheckLifecycle
            $prefix = 'MAXIMO_LAB_RECEIPT_CHECK_LIFECYCLE_'
            $variables = @{
                E2E = '1'
                CLIENT_ID = $lifecycle.clientId
                WAREHOUSE_ID = $lifecycle.warehouseId
                RECEIPT_ID = $lifecycle.receiptId
                RECEIPT_REFERENCE = $lifecycle.receiptReference
                WEB_TASK_ID = $lifecycle.webTaskId
                WEB_REFERENCE = $lifecycle.webReference
                OTHER_TASK_ID = $lifecycle.otherTaskId
                OTHER_CLIENT_ID = $lifecycle.otherClientId
                OTHER_WAREHOUSE_ID = $lifecycle.otherWarehouseId
                OPERATOR_LOGIN = $lifecycle.operatorLogin
                ADMIN_LOGIN = $lifecycle.adminLogin
                FILE_BYTES = $lifecycle.fileBytes
                FILE_SHA256 = $lifecycle.fileSha256
                INCIDENT_REASON = $lifecycle.incidentReason
                RESOLUTION_REASON = $lifecycle.resolutionReason
            }
            foreach ($entry in $variables.GetEnumerator()) { $scenarioEnvironment[$prefix + $entry.Key] = $entry.Value }
        }
        if ($ReceiptCheckResume) {
            $resume = $fixture.receiptCheckResume
            $prefix = 'MAXIMO_LAB_RECEIPT_CHECK_RESUME_'
            $variables = @{
                E2E = '1'
                TASK_ID = $resume.taskId
                REFERENCE = $resume.reference
                CLIENT_ID = $resume.clientId
                WAREHOUSE_ID = $resume.warehouseId
                RECEIPT_ID = $resume.receiptId
                RECEIPT_REFERENCE = $resume.receiptReference
                STEP_ID = $resume.stepId
                WEB_TASK_ID = $resume.webTaskId
                WEB_REFERENCE = $resume.webReference
                OTHER_TASK_ID = $resume.otherTaskId
                OTHER_CLIENT_ID = $resume.otherClientId
                OTHER_WAREHOUSE_ID = $resume.otherWarehouseId
                OPERATOR_LOGIN = $resume.operatorLogin
                ADMIN_LOGIN = $resume.adminLogin
            }
            foreach ($entry in $variables.GetEnumerator()) { $scenarioEnvironment[$prefix + $entry.Key] = $entry.Value }
        }
        if ($ReceiptCheckIncidentResolution) {
            $resolution = $fixture.receiptCheckIncidentResolution
            if ([DateTimeOffset]$resolution.leaseExpiresAt -le [DateTimeOffset]::UtcNow) {
                throw 'La toma sintética venció antes del recorrido de resolución.'
            }
            $prefix = 'MAXIMO_LAB_RECEIPT_CHECK_INCIDENT_RESOLUTION_'
            $variables = @{
                E2E = '1'
                TASK_ID = $resolution.taskId
                REFERENCE = $resolution.reference
                CLIENT_ID = $resolution.clientId
                WAREHOUSE_ID = $resolution.warehouseId
                RECEIPT_ID = $resolution.receiptId
                RECEIPT_REFERENCE = $resolution.receiptReference
                STEP_ID = $resolution.stepId
                OTHER_TASK_ID = $resolution.otherTaskId
                OTHER_REFERENCE = $resolution.otherReference
                OTHER_CLIENT_ID = $resolution.otherClientId
                OTHER_WAREHOUSE_ID = $resolution.otherWarehouseId
                OPERATOR_LOGIN = $resolution.operatorLogin
                ADMIN_LOGIN = $resolution.adminLogin
                PEER_ADMIN_LOGIN = $resolution.peerAdminLogin
                REASON = $resolution.reason
            }
            foreach ($entry in $variables.GetEnumerator()) { $scenarioEnvironment[$prefix + $entry.Key] = $entry.Value }
        }
        if ($ReceiptCheckDocument) {
            $documentCheck = $fixture.receiptCheckDocument
            if ($documentCheck.fileBytes -ne 606 -or $documentCheck.fileSha256 -cnotmatch '\A[0-9a-f]{64}\z') {
                throw 'No se acreditó la integridad del PDF sintético.'
            }
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_DOCUMENT_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_DOCUMENT_TASK_ID = $documentCheck.taskId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_DOCUMENT_REFERENCE = $documentCheck.reference
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_DOCUMENT_STEP_ID = $documentCheck.stepId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_DOCUMENT_CLIENT_ID = $documentCheck.clientId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_DOCUMENT_WAREHOUSE_ID = $documentCheck.warehouseId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_DOCUMENT_RECEIPT_ID = $documentCheck.receiptId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_DOCUMENT_RECEIPT_REFERENCE = $documentCheck.receiptReference
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_DOCUMENT_WEB_TASK_ID = $documentCheck.webTaskId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_DOCUMENT_WEB_REFERENCE = $documentCheck.webReference
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_DOCUMENT_OTHER_TASK_ID = $documentCheck.otherTaskId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_DOCUMENT_OTHER_CLIENT_ID = $documentCheck.otherClientId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_DOCUMENT_OTHER_WAREHOUSE_ID = $documentCheck.otherWarehouseId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_DOCUMENT_OPERATOR_LOGIN = $documentCheck.operatorLogin
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_DOCUMENT_ADMIN_LOGIN = $documentCheck.adminLogin
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_DOCUMENT_FILE_BYTES = [string]$documentCheck.fileBytes
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_CHECK_DOCUMENT_FILE_SHA256 = $documentCheck.fileSha256
        }
        if ($SupervisorTaskAssignment) {
            $assignment = $fixture.supervisorAssignment
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_ASSIGNMENT_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_ASSIGNMENT_TASK_ID = $assignment.taskId
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_ASSIGNMENT_TASK_VERSION = [string]$assignment.version
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_ASSIGNMENT_REFERENCE = $assignment.reference
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_ASSIGNMENT_CLIENT_ID = $assignment.clientId
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_ASSIGNMENT_WAREHOUSE_ID = $assignment.warehouseId
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_ASSIGNMENT_OPERATOR_ID = $assignment.operatorId
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_ASSIGNMENT_OPERATOR_NAME = $assignment.operatorName
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_ASSIGNMENT_OTHER_OPERATOR_ID = $assignment.otherOperatorId
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_ASSIGNMENT_OTHER_OPERATOR_NAME = $assignment.otherOperatorName
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_ASSIGNMENT_OTHER_TASK_ID = $assignment.otherTaskId
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_ASSIGNMENT_OTHER_REFERENCE = $assignment.otherReference
        }
        if ($SupervisorTaskReassignment) {
            $assignment = $fixture.supervisorAssignment
            if ($assignment.leaseActive -ne $true -or $assignment.status -cne 'pending') {
                throw 'La semilla de reasignación exige una tarea pendiente con toma vigente.'
            }
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_REASSIGNMENT_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_REASSIGNMENT_TASK_ID = $assignment.taskId
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_REASSIGNMENT_TASK_VERSION = [string]$assignment.version
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_REASSIGNMENT_REFERENCE = $assignment.reference
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_REASSIGNMENT_CLIENT_ID = $assignment.clientId
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_REASSIGNMENT_WAREHOUSE_ID = $assignment.warehouseId
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_REASSIGNMENT_OPERATOR_ID = $assignment.operatorId
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_REASSIGNMENT_OPERATOR_NAME = $assignment.operatorName
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_REASSIGNMENT_OPERATOR_LOGIN = $assignment.operatorLogin
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_REASSIGNMENT_CURRENT_OPERATOR_ID = $assignment.otherOperatorId
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_REASSIGNMENT_CURRENT_OPERATOR_NAME = $assignment.otherOperatorName
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_REASSIGNMENT_CURRENT_OPERATOR_LOGIN = $assignment.currentOperatorLogin
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_REASSIGNMENT_OTHER_TASK_ID = $assignment.otherTaskId
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_REASSIGNMENT_OTHER_REFERENCE = $assignment.otherReference
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_REASSIGNMENT_REASON = $assignment.reason
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_REASSIGNMENT_STATUS = $assignment.status
            $scenarioEnvironment.MAXIMO_LAB_SUPERVISOR_TASK_REASSIGNMENT_LEASE_ACTIVE = '1'
        }
        if ($GuidedReceipt) {
            $guided = $fixture.guidedReceipt
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_RECEIPT_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_RECEIPT_TASK_ID = $guided.guidedReceiptTaskId
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_RECEIPT_RECEIPT_ID = $guided.guidedReceiptRecordId
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_RECEIPT_CLIENT_ID = $guided.guidedReceiptClientId
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_RECEIPT_WAREHOUSE_ID = $guided.guidedReceiptWarehouseId
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_RECEIPT_REFERENCE = $guided.guidedReceiptReference
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_RECEIPT_NOTICE = $guided.guidedReceiptNotice
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_RECEIPT_ARTICLE = $guided.guidedReceiptArticle
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_RECEIPT_LOCATION = $guided.guidedReceiptLocation
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_RECEIPT_LOT = $guided.guidedReceiptLot
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_RECEIPT_DECLARED_UNITS = [string]$guided.guidedReceiptDeclaredUnits
            $scenarioEnvironment.MAXIMO_LAB_GUIDED_RECEIPT_ACCEPTED_UNITS = [string]$guided.guidedReceiptAcceptedUnits
        }
        if ($PickingShortageReview) {
            $shortageReview = $fixture.pickingShortageReview
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_REFERENCE = $shortageReview.reviewReference
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_CLIENT_ID = $shortageReview.reviewClientId
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_WAREHOUSE_ID = $shortageReview.reviewWarehouseId
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_OTHER_REFERENCE = $shortageReview.reviewOtherReference
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_OTHER_CLIENT_ID = $shortageReview.reviewOtherClientId
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_OTHER_WAREHOUSE_ID = $shortageReview.reviewOtherWarehouseId
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_SKU = $shortageReview.reviewSku
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_LOCATION = $shortageReview.reviewLocation
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_PICKED_UNITS = [string]$shortageReview.reviewPickedUnits
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_MISSING_UNITS = [string]$shortageReview.reviewMissingUnits
            $scenarioEnvironment.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_ORDER_REFERENCE = $shortageReview.reviewOrderReference
            Write-LabTestResult (Invoke-CapturedLabProcess $node @(
                (Join-Path $repo 'tests/Support/mobile-picking-shortage-review-http.mjs')
            ) $scenarioEnvironment)
        }
        if ($ReceiptQuarantineRelease) {
            $release = $fixture.quarantineRelease
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_RELEASE_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_RELEASE_CASE_ID = $release.caseId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_RELEASE_RECEIPT_ID = $release.receiptId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_RELEASE_STOCK_ID = $release.stockId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_RELEASE_REFERENCE = $release.reference
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_RELEASE_CLIENT_ID = $release.clientId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_RELEASE_WAREHOUSE_ID = $release.warehouseId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_RELEASE_SKU = $release.sku
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_RELEASE_LOT = $release.lot
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_RELEASE_LOCATION = $release.location
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_RELEASE_UNITS = [string]$release.units
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_RELEASE_REASON = $release.reason
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_RELEASE_OTHER_CASE_ID = $release.otherCaseId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_RELEASE_OTHER_RECEIPT_ID = $release.otherReceiptId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_RELEASE_OTHER_STOCK_ID = $release.otherStockId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_RELEASE_OTHER_REFERENCE = $release.otherReference
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_RELEASE_OTHER_CLIENT_ID = $release.otherClientId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_RELEASE_OTHER_WAREHOUSE_ID = $release.otherWarehouseId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_RELEASE_PROTECTED_CASE_ID = $release.protectedCaseId
        }
        if ($ReceiptQuarantineRead) {
            $quarantine = $fixture.receiptQuarantine
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_CLIENT_ID = $quarantine.quarantineClientId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_WAREHOUSE_ID = $quarantine.quarantineWarehouseId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_PENDING_REFERENCE = $quarantine.quarantinePendingReference
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_HELD_REFERENCE = $quarantine.quarantineHeldReference
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_PENDING_UNITS = [string]$quarantine.quarantinePendingUnits
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_HELD_UNITS = [string]$quarantine.quarantineHeldUnits
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_OTHER_CLIENT_ID = $quarantine.quarantineOtherClientId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_OTHER_WAREHOUSE_ID = $quarantine.quarantineOtherWarehouseId
            $scenarioEnvironment.MAXIMO_LAB_RECEIPT_QUARANTINE_OTHER_REFERENCE = $quarantine.quarantineOtherReference
            Write-LabTestResult (Invoke-CapturedLabProcess $node @(
                (Join-Path $repo 'tests/Support/mobile-receipt-quarantine-http.mjs')
            ) $scenarioEnvironment)
        }
        if ($PutawayConfirm) {
            $putawayHttp = @{
                WMS_MOBILE_PUTAWAY_CONFIRM_HTTP = '1'
                WMS_MOBILE_PUTAWAY_HTTP_FIXTURE = ($fixture.putawayHttp | ConvertTo-Json -Compress)
            }
            Write-LabTestResult (Invoke-CapturedLabProcess $node @(
                (Join-Path $repo 'tests/Support/mobile-putaway-confirmation-http.mjs')
            ) $putawayHttp)
        }
        if ($PutawayConfirmConsumer) {
            $scenarioEnvironment.MAXIMO_LAB_PUTAWAY_CONFIRM_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_PUTAWAY_TASK_ID = $fixture.putawayConsumer.taskId
            $scenarioEnvironment.MAXIMO_LAB_PUTAWAY_REFERENCE = $fixture.putawayConsumer.reference
            $scenarioEnvironment.MAXIMO_LAB_PUTAWAY_CLIENT_ID = $fixture.putawayConsumer.clientId
            $scenarioEnvironment.MAXIMO_LAB_PUTAWAY_WAREHOUSE_ID = $fixture.putawayConsumer.warehouseId
            $scenarioEnvironment.MAXIMO_LAB_PUTAWAY_DESTINATION_ID = $fixture.putawayConsumer.destinationId
            $scenarioEnvironment.MAXIMO_LAB_PUTAWAY_LOCATION = $fixture.putawayConsumer.location
            $scenarioEnvironment.MAXIMO_LAB_PUTAWAY_UNIT = $fixture.putawayConsumer.unit
            $scenarioEnvironment.MAXIMO_LAB_PUTAWAY_SERIALS = ConvertTo-Json -InputObject @($fixture.putawayConsumer.serials) -Compress
        }
        $scenarioEnvironment.MAXIMO_LAB_DRAFT_EDIT_E2E = if ($DraftEditConsumer) { '1' } else { '0' }
        if ($DraftEdit) {
            $draftEditFixture = $groupDraftFixtures['edit'].Manifest
            $scenarioEnvironment.MAXIMO_LAB_DRAFT_EDIT_ID = $draftEditFixture.draftEditId
            $scenarioEnvironment.MAXIMO_LAB_DRAFT_EDIT_REFERENCE = $draftEditFixture.draftEditReference
            $scenarioEnvironment.MAXIMO_LAB_DRAFT_EDIT_OTHER_ID = $draftEditFixture.draftEditOtherId
            $scenarioEnvironment.MAXIMO_LAB_DRAFT_EDIT_OTHER_REFERENCE = $draftEditFixture.draftEditOtherReference
            $scenarioEnvironment.MAXIMO_LAB_DRAFT_EDIT_SKU = $draftEditFixture.draftEditSku
            $scenarioEnvironment.MAXIMO_LAB_DRAFT_EDIT_NOTE = $draftEditFixture.draftEditNote
            Write-LabTestResult (Invoke-CapturedLabProcess $node @(
                (Join-Path $repo 'tests/Support/mobile-draft-edit-smoke.mjs')
            ) $scenarioEnvironment)
        }
        if ($DraftSubmit) {
            $draftSubmitFixture = $groupDraftFixtures['submit'].Manifest
            $scenarioEnvironment.MAXIMO_LAB_DRAFT_SUBMIT_ID = $draftSubmitFixture.draftSubmitId
            $scenarioEnvironment.MAXIMO_LAB_DRAFT_SUBMIT_REFERENCE = $draftSubmitFixture.draftSubmitReference
            $scenarioEnvironment.MAXIMO_LAB_DRAFT_SUBMIT_OTHER_ID = $draftSubmitFixture.draftSubmitOtherId
            $scenarioEnvironment.MAXIMO_LAB_DRAFT_SUBMIT_OTHER_REFERENCE = $draftSubmitFixture.draftSubmitOtherReference
            $scenarioEnvironment.MAXIMO_LAB_DRAFT_SUBMIT_SKU = $draftSubmitFixture.draftSubmitSku
            if ($DraftSubmitConsumer) { $scenarioEnvironment.MAXIMO_LAB_DRAFT_SUBMIT_E2E = '1' }
            Write-LabTestResult (Invoke-CapturedLabProcess $node @(
                (Join-Path $repo 'tests/Support/mobile-draft-submit-smoke.mjs')
            ) $scenarioEnvironment)
        }
        $scenarioEnvironment.MAXIMO_LAB_PORTAL_INCIDENT_CASE_E2E = if ($PortalIncidentCasesConsumer) { '1' } else { '0' }
        if ($PortalIncidentCases) {
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_INCIDENT_CASE_CLIENT_ID = $portalIncidentCaseFixture.clientId
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_INCIDENT_CASE_OWNER_LOGIN = $portalIncidentCaseFixture.ownerLogin
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_INCIDENT_CASE_DELEGATE_LOGIN = $portalIncidentCaseFixture.delegateLogin
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_INCIDENT_CASE_CONTROL_LOGIN = $portalIncidentCaseFixture.controlLogin
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_INCIDENT_CASE_SUBJECT = $portalIncidentCaseFixture.subject
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_INCIDENT_CASE_BODY = $portalIncidentCaseFixture.body
            Write-LabTestResult (Invoke-CapturedLabProcess $node @(
                (Join-Path $repo 'tests/Support/mobile-portal-incident-case-smoke.mjs')
            ) $scenarioEnvironment)
        }
        if ($runPortalCaseWindow -and !$PortalIncidentCases) {
            $portalCase = $portalIncidentCaseFixture
            $casePrefix = if ($PortalCaseOpening) {
                'MAXIMO_LAB_PORTAL_CASE_OPENING_'
            } elseif ($PortalCaseNoticeRead) {
                'MAXIMO_LAB_PORTAL_CASE_NOTICES_'
            } elseif ($AdminCaseReply) {
                'MAXIMO_LAB_ADMIN_CASE_REPLY_'
            } elseif ($AdminCaseRead) {
                'MAXIMO_LAB_ADMIN_CASE_READ_'
            } elseif ($PortalCaseReply) {
                'MAXIMO_LAB_PORTAL_CASE_REPLY_'
            } elseif ($PortalIncidentCaseAttachmentRead) {
                'MAXIMO_LAB_PORTAL_INCIDENT_CASE_ATTACHMENT_READ_'
            } else {
                'MAXIMO_LAB_PORTAL_INCIDENT_CASE_READ_'
            }
            $caseVariables = @{
                E2E = '1'
                CLIENT_ID = $portalCase.clientId
                CASE_ID = $portalCase.caseId
                REFERENCE = $portalCase.reference
                SECOND_CASE_ID = $portalCase.secondCaseId
                SECOND_REFERENCE = $portalCase.secondReference
                OTHER_CLIENT_ID = $portalCase.otherClientId
                OTHER_CASE_ID = $portalCase.otherCaseId
                OTHER_REFERENCE = $portalCase.otherReference
                RETURN_CASE_ID = $portalCase.returnCaseId
                RETURN_REFERENCE = $portalCase.returnReference
                OWNER_LOGIN = $portalCase.ownerLogin
                DELEGATE_LOGIN = $portalCase.delegateLogin
                UNSCOPED_DELEGATE_LOGIN = $portalCase.unscopedDelegateLogin
                OTHER_OWNER_LOGIN = $portalCase.otherOwnerLogin
                CLIENT_MESSAGE = $portalCase.clientMessage
                SUPERVISOR_MESSAGE = $portalCase.supervisorMessage
                ATTACHMENT_NAME = $portalCase.attachmentName
            }
            if ($PortalIncidentCaseAttachmentRead) {
                $caseVariables.ATTACHMENT_ID = $portalCase.attachmentId
                $caseVariables.FILE_BYTES = [string]$portalCase.fileBytes
                $caseVariables.FILE_SHA256 = $portalCase.fileSha256
            }
            if ($AdminCaseRead -or $AdminCaseReply) {
                $caseVariables.ADMIN_LOGIN = $portalCase.adminLogin
                $caseVariables.UNSCOPED_ADMIN_LOGIN = $portalCase.unscopedAdminLogin
                $caseVariables.WAREHOUSE_LOGIN = $portalCase.warehouseLogin
            }
            if ($PortalCaseReply -or $AdminCaseReply) {
                $caseVariables.RESOLVED_CASE_ID = $portalCase.resolvedCaseId
                $caseVariables.RESOLVED_REFERENCE = $portalCase.resolvedReference
                $caseVariables.REPLY_BODY = $portalCase.replyBody
                $previousUpdatedAt = $portalCase.updatedAt
                if ($previousUpdatedAt -is [DateTime] -or $previousUpdatedAt -is [DateTimeOffset]) {
                    $previousUpdatedAt = $previousUpdatedAt.ToUniversalTime().ToString("yyyy-MM-dd'T'HH:mm:ss'Z'", [Globalization.CultureInfo]::InvariantCulture)
                }
                if ($previousUpdatedAt -cnotmatch '\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z') {
                    throw 'El manifiesto de Atención no proporcionó una fecha UTC válida.'
                }
                $caseVariables.PREVIOUS_UPDATED_AT = $previousUpdatedAt
            }
            if ($AdminCaseReply) {
                $caseVariables.EXPECTED_CASE_STATE = $portalCase.expectedCaseState
                $caseVariables.ASSIGNED_TO_ME = $portalCase.assignedToMe
            }
            if ($PortalCaseNoticeRead) {
                $caseVariables.NOTICE_ID = $portalCase.noticeId
                $caseVariables.DELEGATE_NOTICE_ID = $portalCase.delegateNoticeId
                $caseVariables.OTHER_NOTICE_ID = $portalCase.otherNoticeId
                $caseVariables.RETURN_NOTICE_ID = $portalCase.returnNoticeId
                $caseVariables.INVALID_URL_NOTICE_ID = $portalCase.invalidUrlNoticeId
            }
            if ($PortalCaseOpening) {
                $caseVariables.CATEGORY = $portalCase.category
                $caseVariables.SUBJECT = $portalCase.subject
                $caseVariables.BODY = $portalCase.body
            }
            foreach ($entry in $caseVariables.GetEnumerator()) {
                $scenarioEnvironment[$casePrefix + $entry.Key] = $entry.Value
            }
        }
        if ($ExperienceRecognition) {
            $scenarioEnvironment.MAXIMO_LAB_EXPERIENCE_OWNER_LOGIN = $experienceFixture.ownerLogin
            $scenarioEnvironment.MAXIMO_LAB_EXPERIENCE_DELEGATE_LOGIN = $experienceFixture.delegateLogin
            $scenarioEnvironment.MAXIMO_LAB_EXPERIENCE_CLIENT_ID = $experienceFixture.clientId
            $scenarioEnvironment.MAXIMO_LAB_EXPERIENCE_POINTS = [string]$experienceFixture.points
            $scenarioEnvironment.MAXIMO_LAB_EXPERIENCE_EARNED_KEY = $experienceFixture.earnedKey
            if ($ConsumerScript) { $scenarioEnvironment.MAXIMO_LAB_EXPERIENCE_E2E = '1' }
            Write-LabTestResult (Invoke-CapturedLabProcess $node @(
                (Join-Path $repo 'tests/Support/mobile-experience-recognition-smoke.mjs')
            ) $scenarioEnvironment)
        }
        if ($PortalReturnRequestRace) {
            $portalReturnRaceStarted = $true
            Write-LabTestResult (Invoke-CapturedLabProcess $php @($returnsFixtureScript, 'race') $returnsEnvironment)
        } elseif ($PortalReturnRequest) {
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURN_REQUEST_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURN_REQUEST_OWNER_LOGIN = $returnsFixture.ownerLogin
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURN_REQUEST_DELEGATE_LOGIN = $returnsFixture.delegateLogin
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURN_REQUEST_OTHER_LOGIN = $returnsFixture.otherLogin
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURN_REQUEST_CLIENT_ID = $returnsFixture.clientId
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURN_REQUEST_SHIPMENT_ID = $returnsFixture.shipmentId
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURN_REQUEST_SHIPMENT_REFERENCE = $returnsFixture.shipmentReference
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURN_REQUEST_ARTICLE = $returnsFixture.article
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURN_REQUEST_LOT = $returnsFixture.lot
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURN_REQUEST_AVAILABLE_UNITS = [string]$returnsFixture.availableUnits
            Write-LabTestResult (Invoke-CapturedLabProcess $node @(
                (Join-Path $repo 'tests/Support/mobile-portal-return-request-smoke.mjs')
            ) $scenarioEnvironment)
        } elseif ($runPortalReturns) {
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURNS_MODE = $script:mobileGroupedPortalReturnsMode
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURNS_OWNER_LOGIN = $returnsFixture.ownerLogin
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURNS_DELEGATE_LOGIN = $returnsFixture.delegateLogin
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURNS_CONTROL_LOGIN = $returnsFixture.controlLogin
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURNS_OTHER_LOGIN = $returnsFixture.otherLogin
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURNS_CLIENT_ID = $returnsFixture.clientId
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURNS_OTHER_CLIENT_ID = $returnsFixture.otherClientId
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURNS_REFERENCES = ConvertTo-Json -Compress -InputObject @($returnsFixture.references)
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURNS_OTHER_REFERENCE = $returnsFixture.otherReference
            $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURNS_DETAIL_ID = $returnsFixture.detailId
            if ($ConsumerScript) {
                $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURNS_E2E = if ($PortalReturns) { '1' } else { '0' }
                $scenarioEnvironment.MAXIMO_LAB_PORTAL_RETURNS_PILOT_E2E = if ($PortalReturnsPilot) { '1' } else { '0' }
            }
            Write-LabTestResult (Invoke-CapturedLabProcess $node @(
                (Join-Path $repo 'tests/Support/mobile-portal-returns-smoke.mjs')
            ) $scenarioEnvironment)
        }
        if ($LocationCapacity) {
            $scenarioEnvironment.MAXIMO_LAB_LOCATION_CAPACITY_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_LOCATION_CAPACITY_OWNER_LOGIN = $capacityFixture.ownerLogin
            $scenarioEnvironment.MAXIMO_LAB_LOCATION_CAPACITY_CONTROL_LOGIN = $capacityFixture.controlLogin
            $scenarioEnvironment.MAXIMO_LAB_LOCATION_CAPACITY_CLIENT_ID = $capacityFixture.clientId
            $scenarioEnvironment.MAXIMO_LAB_LOCATION_CAPACITY_WAREHOUSE_ID = $capacityFixture.warehouseId
            $scenarioEnvironment.MAXIMO_LAB_LOCATION_CAPACITY_SHARED_WAREHOUSE_ID = $capacityFixture.sharedWarehouseId
            $scenarioEnvironment.MAXIMO_LAB_LOCATION_CAPACITY_KNOWN_CODE = $capacityFixture.knownCode
            $scenarioEnvironment.MAXIMO_LAB_LOCATION_CAPACITY_PENDING_CODE = $capacityFixture.pendingCode
            $scenarioEnvironment.MAXIMO_LAB_LOCATION_CAPACITY_QUERY = $capacityFixture.query
            Write-LabTestResult (Invoke-CapturedLabProcess $node @($capacitySmokeScript) $scenarioEnvironment)
            $locationCapacitySmoked = $true
        }
        if ($CountDiscrepancyApproval) {
            $scenarioEnvironment.MAXIMO_LAB_COUNT_APPROVAL_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_COUNT_APPROVAL_CLIENT_ID = $countApprovalFixture.clientId
            $scenarioEnvironment.MAXIMO_LAB_COUNT_APPROVAL_WAREHOUSE_ID = $countApprovalFixture.warehouseId
            $scenarioEnvironment.MAXIMO_LAB_COUNT_APPROVAL_COUNT_ID = $countApprovalFixture.countId
            $scenarioEnvironment.MAXIMO_LAB_COUNT_APPROVAL_LINE_ID = $countApprovalFixture.lineId
            $scenarioEnvironment.MAXIMO_LAB_COUNT_APPROVAL_SKU = $countApprovalFixture.sku
            $scenarioEnvironment.MAXIMO_LAB_COUNT_APPROVAL_EXPECTED_UNITS = [string]$countApprovalFixture.expectedUnits
            $scenarioEnvironment.MAXIMO_LAB_COUNT_APPROVAL_COUNTED_UNITS = [string]$countApprovalFixture.countedUnits
            $scenarioEnvironment.MAXIMO_LAB_COUNT_APPROVAL_DELTA_UNITS = [string]$countApprovalFixture.deltaUnits
        }
        if ($BlindCountStart) {
            $scenarioEnvironment.MAXIMO_LAB_BLIND_COUNT_START_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_BLIND_COUNT_START_CLIENT_ID = $countStartFixture.clientId
            $scenarioEnvironment.MAXIMO_LAB_BLIND_COUNT_START_WAREHOUSE_ID = $countStartFixture.warehouseId
            $scenarioEnvironment.MAXIMO_LAB_BLIND_COUNT_START_ZONE = $countStartFixture.zone
            $scenarioEnvironment.MAXIMO_LAB_BLIND_COUNT_START_COUNTER_ID = $countStartFixture.counterId
            $scenarioEnvironment.MAXIMO_LAB_BLIND_COUNT_START_RECOUNTER_ID = $countStartFixture.recounterId
            $scenarioEnvironment.MAXIMO_LAB_BLIND_COUNT_START_COUNTER_NAME = $countStartFixture.counterName
            $scenarioEnvironment.MAXIMO_LAB_BLIND_COUNT_START_RECOUNTER_NAME = $countStartFixture.recounterName
            $scenarioEnvironment.MAXIMO_LAB_BLIND_COUNT_START_OWNER_LOGIN = $countStartFixture.ownerLogin
            $scenarioEnvironment.MAXIMO_LAB_BLIND_COUNT_START_COUNTER_LOGIN = $countStartFixture.counterLogin
            $scenarioEnvironment.MAXIMO_LAB_BLIND_COUNT_START_RECOUNTER_LOGIN = $countStartFixture.recounterLogin
        }
        if ($PackingHandoff) {
            $handoffFixture = $fixture.packingHandoff
            $scenarioEnvironment.MAXIMO_LAB_PACKING_HANDOFF_E2E = '1'
            $scenarioEnvironment.MAXIMO_LAB_PACKING_HANDOFF_JOB_ID = $handoffFixture.jobId
            $scenarioEnvironment.MAXIMO_LAB_PACKING_HANDOFF_REFERENCE = $handoffFixture.reference
            $scenarioEnvironment.MAXIMO_LAB_PACKING_HANDOFF_CLIENT_ID = $handoffFixture.clientId
            $scenarioEnvironment.MAXIMO_LAB_PACKING_HANDOFF_WAREHOUSE_ID = $handoffFixture.warehouseId
            $scenarioEnvironment.MAXIMO_LAB_PACKING_HANDOFF_PARCELS = [string]$handoffFixture.parcels
            $scenarioEnvironment.MAXIMO_LAB_PACKING_HANDOFF_UNITS = [string]$handoffFixture.units
        }
        if ($ConsumerScript) {
            if ($SupervisorTaskReassignment -and ([DateTimeOffset]$fixture.supervisorAssignment.leaseExpiresAt -le [DateTimeOffset]::UtcNow)) {
                throw 'La toma sintética venció antes del recorrido de reasignación.'
            }
            if ($InboundAlertPreferences) { $scenarioEnvironment.MAXIMO_LAB_INBOUND_ALERT_PREFERENCES_E2E = '1' }
            $firefox = Join-Path $lab 'browsers/firefox-1589/firefox/firefox.exe'
            if (!(Test-Path -LiteralPath $firefox -PathType Leaf)) { throw 'Falta el Firefox dedicado.' }
            $consumerEnvironment = @{
                MAXIMO_LAB_ACCEL_COHORT = $GroupCohort
                MAXIMO_LAB_FIREFOX = $firefox
                MAXIMO_LAB_FIXTURE_FILE = $fixtureFile
                NODE_EXTRA_CA_CERTS = $proxyCa
            } + $scenarioEnvironment
            if (!$AgendaBlind -and $groupFixtureSeeded) {
                $consumerEnvironment.MAXIMO_LAB_PUTAWAY_REFERENCE = $fixture.putawayReference
                $consumerEnvironment.MAXIMO_LAB_INBOX_REFERENCE = $fixture.inboxReference
                $consumerEnvironment.MAXIMO_LAB_DRAFT_SKU = $fixture.draftSku
            }
            $previous = @{}
            foreach ($entry in $consumerEnvironment.GetEnumerator()) {
                $previous[$entry.Key] = [Environment]::GetEnvironmentVariable($entry.Key, 'Process')
                [Environment]::SetEnvironmentVariable($entry.Key, $entry.Value, 'Process')
            }
            try {
                $groupConsumerStarted = $true
                if ($PortalBookingNotices) { $bookingNoticesEnvironment.WMS_MOBILE_GROUP_PORTAL_BOOKING_NOTICES_BROWSER = 'true' }
                if ($BookingOperation) { $bookingOperationEnvironment.WMS_MOBILE_GROUP_BOOKING_OPERATION_BROWSER = 'true' }
                if ($PortalCaseReply -or $AdminCaseReply) { $portalIncidentCaseFixtureEnvironment.WMS_MOBILE_GROUP_PORTAL_CASE_REPLY_BROWSER = 'true' }
                if ($PortalCaseNoticeRead) { $portalIncidentCaseFixtureEnvironment.WMS_MOBILE_GROUP_PORTAL_CASE_NOTICE_READ_BROWSER = 'true' }
                if ($PortalCaseOpening) { $portalIncidentCaseFixtureEnvironment.WMS_MOBILE_GROUP_PORTAL_CASE_OPENING_BROWSER = 'true' }
                if ($PortalOrderCancellation) { $orderCancellationEnvironment.WMS_MOBILE_GROUP_ORDER_CANCELLATION_BROWSER = 'true' }
                if ($runBookingDecision) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_BOOKING_APPROVAL_BROWSER = 'true' }
                if ($BookingSubmission) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_BOOKING_SUBMISSION_BROWSER = 'true' }
                if ($BookingPlanning) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_BOOKING_PLANNING_BROWSER = 'true' }
                if ($BlindCaptureConsumer) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_CAPTURE_BROWSER = 'true' }
                if ($PutawayConfirmConsumer) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_PUTAWAY_BROWSER = 'true' }
                if ($ReceiptQuarantineRelease) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_RECEIPT_QUARANTINE_RELEASE_BROWSER = 'true' }
                if ($PackingParcel) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_PACKING_PARCEL_BROWSER = 'true' }
                if ($PackingConfirm) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_PACKING_CONFIRM_BROWSER = 'true' }
                if ($PackingMixed) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_PACKING_MIXED_BROWSER = 'true' }
                if ($PackingHandoff) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_PACKING_HANDOFF_BROWSER = 'true' }
                if ($PackingVoid) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_PACKING_VOID_BROWSER = 'true' }
                if ($PackingReopen) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_PACKING_REOPEN_BROWSER = 'true' }
                if ($PickingShortage) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_PICKING_SHORTAGE_BROWSER = 'true' }
                if ($PickingRelease) { $pickingReleaseEnvironment.WMS_MOBILE_GROUP_PICKING_RELEASE_BROWSER = 'true' }
                if ($runPickingShortageCount) { $pickingReconciliationEnvironment.WMS_MOBILE_GROUP_PICKING_SHORTAGE_RECONCILIATION_BROWSER = 'true' }
                if ($DispatchDeparture) { $departureEnvironment.WMS_MOBILE_GROUP_DISPATCH_DEPARTURE_BROWSER = 'true' }
                if ($PickingMulti) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_PICKING_MULTI_BROWSER = 'true' }
                if ($ReceiptTaskCreation) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_RECEIPT_TASK_CREATION_BROWSER = 'true' }
                if ($ReceiptCheckCompletion) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_RECEIPT_CHECK_COMPLETION_BROWSER = 'true' }
                if ($ReceiptCheckRelease) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_RECEIPT_CHECK_RELEASE_BROWSER = 'true' }
                if ($ReceiptCheckIncident) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_RECEIPT_CHECK_INCIDENT_BROWSER = 'true' }
                if ($ReceiptCheckIncidentResolution) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_RECEIPT_CHECK_INCIDENT_RESOLUTION_BROWSER = 'true' }
                if ($ReceiptCheckResume) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_RECEIPT_CHECK_RESUME_BROWSER = 'true' }
                if ($ReceiptCheckLifecycle) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_RECEIPT_CHECK_LIFECYCLE_BROWSER = 'true' }
                if ($ReceiptCheckDocument) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_RECEIPT_CHECK_DOCUMENT_BROWSER = 'true' }
                if ($SupervisorTaskAssignment -or $SupervisorTaskReassignment) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_SUPERVISOR_TASK_ASSIGNMENT_BROWSER = 'true' }
                if ($runGroupedReturn) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_SUPERVISOR_RETURN_AUTHORIZATION_BROWSER = 'true' }
                if ($GuidedReceipt) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_GUIDED_RECEIPT_BROWSER = 'true' }
                if ($GuidedPalletReceipt) { $groupFixtureEnvironment.WMS_MOBILE_GROUP_GUIDED_PALLET_RECEIPT_BROWSER = 'true' }
                & $consumer
                if (!$? -or $LASTEXITCODE -ne 0) { throw 'Falló el recorrido del consumidor.' }
                if ($BookingLifecycle) {
                    $bookingLifecycleEnvironment.WMS_MOBILE_GROUP_BOOKING_LIFECYCLE_PHASE = 'write-passed'
                    $delivery = Invoke-CapturedLabProcess $php @($bookingLifecycleScript, 'deliver') $bookingLifecycleEnvironment
                    Write-LabTestResult $delivery
                    $appNotice = $delivery.Stdout | ConvertFrom-Json
                    if ($appNotice.bookingId -cnotmatch '\A[1-9][0-9]{0,17}\z' -or
                        $appNotice.noticeId -cnotmatch '\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z' -or
                        !$appNotice.reference -or $appNotice.bookingLifecycleApprovalJobsProcessed -ne 1 -or
                        $appNotice.bookingLifecycleSubmissionJobsIsolated -ne 1) {
                        throw 'No se acreditó la entrega privada de aprobación.'
                    }
                    $env:MAXIMO_LAB_BOOKING_LIFECYCLE_PHASE = 'read'
                    $env:MAXIMO_LAB_BOOKING_LIFECYCLE_BOOKING_ID = $appNotice.bookingId
                    $env:MAXIMO_LAB_BOOKING_LIFECYCLE_REFERENCE = $appNotice.reference
                    $env:MAXIMO_LAB_BOOKING_LIFECYCLE_NOTICE_ID = $appNotice.noticeId
                    & $consumer
                    if (!$? -or $LASTEXITCODE -ne 0) { throw 'Falló la lectura del aviso de Agenda por el consumidor.' }
                    $bookingLifecycleReadPassed = $true
                    $bookingLifecycleEnvironment.WMS_MOBILE_GROUP_BOOKING_LIFECYCLE_PHASE = 'read-passed'
                }
                if ($BookingOperation) {
                    Write-LabTestResult (Invoke-CapturedLabProcess $php @($bookingOperationScript, 'deliver') $bookingOperationEnvironment)
                }
                if ($runBookingDecision) {
                    $deliveryAction = "deliver-booking-$bookingAction"
                    Write-LabTestResult (Invoke-CapturedLabProcess $php @($groupFixtureScript,$deliveryAction) $groupFixtureEnvironment)
                }
            } finally {
                foreach ($entry in $previous.GetEnumerator()) {
                    [Environment]::SetEnvironmentVariable($entry.Key, $entry.Value, 'Process')
                }
            }
        }
    } finally {
        $readFixtureFailure = $null
        if ($countStartSeeded) {
            try {
                try {
                    $countStartEnvironment.WMS_MOBILE_GROUP_BLIND_COUNT_START_APPLIED = if ($groupConsumerStarted) { 'true' } else { 'false' }
                    $countStartAudit = Invoke-CapturedLabProcess $php @($countStartFixtureScript, 'audit') $countStartEnvironment
                    if ($countStartAudit.ExitCode -ne 0) { Write-LabTestResult $countStartAudit }
                    $countStartObserved = $countStartAudit.Stdout | ConvertFrom-Json
                    if ($groupConsumerStarted) {
                        Write-LabTestResult $countStartAudit @($countStartObserved.operationKey)
                        $scenarioEnvironment.MAXIMO_LAB_BLIND_COUNT_START_OPERATION_KEY = $countStartObserved.operationKey
                        $scenarioEnvironment.MAXIMO_LAB_BLIND_COUNT_START_COUNT_ID = $countStartObserved.countId
                        $scenarioEnvironment.MAXIMO_LAB_BLIND_COUNT_START_LINE_ID = $countStartObserved.lineId
                        $countStartAudited = $true
                        Write-LabTestResult (Invoke-CapturedLabProcess $node @($countStartSmokeScript, 'open') $scenarioEnvironment) @($countStartObserved.operationKey)
                    } else {
                        Write-LabTestResult $countStartAudit
                    }
                } finally {
                    $countStartClosed = Invoke-CapturedLabProcess $php @($countStartFixtureScript, 'close') $countStartEnvironment
                    Write-LabTestResult $countStartClosed
                    $countStartRetirement = $countStartClosed.Stdout | ConvertFrom-Json
                    if ($countStartRetirement.retiredScopes -ne 3 -or $countStartRetirement.clientArchived -ne $true) {
                        throw 'No se acreditó la retirada de los tres ámbitos del recuento sintético.'
                    }
                    if ($countStartAudited) {
                        Write-LabTestResult (Invoke-CapturedLabProcess $node @($countStartSmokeScript, 'closed') $scenarioEnvironment) @($countStartObserved.operationKey)
                    }
                }
            } catch {
                $readFixtureFailure = $_
                Write-Warning ('Falló la auditoría o el cierre del alta ciega. ' + $_.Exception.Message)
            }
        }
        if ($countApprovalSeeded) {
            try {
                try {
                    $countApprovalEnvironment.WMS_MOBILE_GROUP_COUNT_APPROVAL_APPLIED = if ($groupConsumerStarted) { 'true' } else { 'false' }
                    Write-LabTestResult (Invoke-CapturedLabProcess $php @($countApprovalFixtureScript, 'audit') $countApprovalEnvironment)
                } finally {
                    $countApprovalClosed = Invoke-CapturedLabProcess $php @($countApprovalFixtureScript, 'close') $countApprovalEnvironment
                    Write-LabTestResult $countApprovalClosed
                    $countApprovalRetirement = $countApprovalClosed.Stdout | ConvertFrom-Json
                    if ($countApprovalRetirement.countDiscrepancyScopesRetired -ne 3 -or $countApprovalRetirement.countDiscrepancyClientsArchived -ne 1) {
                        throw 'No se acreditó la retirada de los tres ámbitos y el cliente de aprobación.'
                    }
                }
            } catch {
                $readFixtureFailure = $_
                Write-Warning ('Falló la auditoría o el cierre de aprobación de discrepancia. ' + $_.Exception.Message)
            }
        }
        if ($locationCapacitySeeded) {
            try {
                try {
                    Write-LabTestResult (Invoke-CapturedLabProcess $php @($capacityFixtureScript, 'audit') $capacityEnvironment)
                } finally {
                    $capacityClosed = Invoke-CapturedLabProcess $php @($capacityFixtureScript, 'close') $capacityEnvironment
                    Write-LabTestResult $capacityClosed
                    $capacityRetirement = $capacityClosed.Stdout | ConvertFrom-Json
                    if ($capacityRetirement.retiredScopes -ne 3 -or $capacityRetirement.clientArchived -ne $true) {
                        throw 'No se acreditó la retirada de los tres ámbitos sintéticos de capacidad.'
                    }
                    if ($locationCapacitySmoked) {
                        Write-LabTestResult (Invoke-CapturedLabProcess $node @($capacitySmokeScript, 'closed') $scenarioEnvironment)
                    }
                }
            } catch {
                $readFixtureFailure = $_
                Write-Warning ('Falló la auditoría o el cierre de capacidad. ' + $_.Exception.Message)
            }
        }
        if ($groupExperienceSeeded) {
            try {
                try {
                    Write-LabTestResult (Invoke-CapturedLabProcess $php @($experienceFixtureScript, 'audit') $experienceEnvironment)
                } finally {
                    Write-LabTestResult (Invoke-CapturedLabProcess $php @($experienceFixtureScript, 'close') $experienceEnvironment)
                }
            } catch {
                $readFixtureFailure = $_
                Write-Warning ('Falló la auditoría o el cierre de Experience. ' + $_.Exception.Message)
            }
        }
        if ($portalReturnsSeeded) {
            try {
                try {
                    if ($PortalReturnRequest -or $PortalReturnRequestRace) {
                        $returnsEnvironment.WMS_MOBILE_GROUP_PORTAL_RETURN_REQUEST_APPLIED = if ($groupConsumerStarted -or $portalReturnRaceStarted) { 'true' } else { 'false' }
                    }
                    Write-LabTestResult (Invoke-CapturedLabProcess $php @($returnsFixtureScript, 'audit') $returnsEnvironment)
                } finally {
                    Write-LabTestResult (Invoke-CapturedLabProcess $php @($returnsFixtureScript, 'close') $returnsEnvironment)
                }
            } catch {
                $readFixtureFailure = $_
                Write-Warning ('Falló la auditoría o el cierre de devoluciones. ' + $_.Exception.Message)
            }
        }
        try {
            if ($groupFixtureSeeded) {
                try {
                    if ($AgendaBlind -or $groupConsumerStarted) {
                        Write-LabTestResult (Invoke-CapturedLabProcess $php @($groupFixtureScript,'audit') $groupFixtureEnvironment)
                    }
                } finally {
                    try {
                        $closed = Invoke-CapturedLabProcess $php @($groupFixtureScript,'close') $groupFixtureEnvironment
                        Write-LabTestResult $closed
                        if ($BookingPlanning) {
                            $bookingRetirement = $closed.Stdout | ConvertFrom-Json
                            if ($bookingRetirement.bookingPlanningScopesRetired -ne 1 -or $bookingRetirement.bookingPlanningAccountsRetired -ne 2 -or $bookingRetirement.bookingPlanningClientsArchived -ne 2) {
                                throw 'No se acreditó la retirada del ámbito, cuentas y clientes sintéticos de la planificación de Agenda.'
                            }
                        }
                        if ($BookingSubmission) {
                            $bookingRetirement = $closed.Stdout | ConvertFrom-Json
                            if ($bookingRetirement.bookingSubmissionAccountsRetired -ne 4 -or $bookingRetirement.bookingSubmissionClientsArchived -ne 2) {
                                throw 'No se acreditó la retirada de las cuentas y clientes sintéticos del alta de Agenda.'
                            }
                        }
                        if ($runBookingDecision) {
                            $bookingRetirement = $closed.Stdout | ConvertFrom-Json
                            $metricPrefix = "booking$($bookingAction.Substring(0, 1).ToUpperInvariant())$($bookingAction.Substring(1))"
                            $expectedScopes = if ($BookingCancellation) { 0 } else { 1 }
                            $expectedAccounts = if ($BookingCancellation) { 4 } else { 2 }
                            if ($bookingRetirement.($metricPrefix + 'BookingsCancelled') -ne 2 -or $bookingRetirement.($metricPrefix + 'ScopesRetired') -ne $expectedScopes -or
                                $bookingRetirement.($metricPrefix + 'AccountsRetired') -ne $expectedAccounts -or $bookingRetirement.($metricPrefix + 'ClientsArchived') -ne 2) {
                                throw 'No se acreditó la retirada de las citas, el ámbito y las cuentas sintéticas de la decisión de Agenda.'
                            }
                        }
                        if ($runGroupedReturn) {
                            $returnRetirement = $closed.Stdout | ConvertFrom-Json
                            $metricPrefix = if ($ReturnHeldRelease) { 'returnHeldRelease' }
                                elseif ($ReturnReinspection) { 'returnReinspection' }
                                elseif ($ReturnEvidenceRead) { 'returnEvidenceRead' }
                                elseif ($ReturnDecline) { 'returnDecline' }
                                elseif ($ReturnHold) { 'returnHold' }
                                elseif ($ReturnRejection) { 'returnRejection' }
                                elseif ($ReturnClose) { 'returnClosure' }
                                elseif ($ReturnReintegration) { 'returnReintegration' }
                                elseif ($PortalReturnDecision) { 'portalReturnDecision' }
                                elseif ($ReturnInspectionEvidence) { 'returnInspectionEvidence' }
                                elseif ($ReturnInspection) { 'returnInspection' }
                                elseif ($ReturnReceiving) { 'returnReceiving' }
                                elseif ($ReturnArrival) { 'returnArrival' }
                                else { 'supervisorReturnAuthorization' }
                            $expectedScopes = if ($ReturnReinspection) { 5 }
                                elseif ($SupervisorReturnAuthorization -or $ReturnDecline -or $ReturnEvidenceRead -or $ReturnReintegration -or $ReturnClose -or $ReturnRejection -or $ReturnHold) { 3 } else { 4 }
                            $expectedAccounts = if ($ReturnReinspection -or $ReturnHeldRelease) { 5 } else { 4 }
                            if ($returnRetirement.($metricPrefix + 'ClientsArchived') -ne 2 -or
                                $returnRetirement.($metricPrefix + 'AccountsRetired') -ne $expectedAccounts -or
                                $returnRetirement.($metricPrefix + 'ScopesRetired') -ne $expectedScopes) {
                                throw 'No se acreditó la retirada de los clientes, cuentas y ámbitos sintéticos de devolución.'
                            }
                        }
                        if ($ReceiptTaskCreation -or $ReceiptCheckCompletion -or $ReceiptCheckRelease -or $ReceiptCheckDocument -or $ReceiptCheckIncident -or $ReceiptCheckLifecycle) {
                            $documentRetirement = $closed.Stdout | ConvertFrom-Json
                            $expectedDocumentScopes = if ($ReceiptCheckRelease) { 4 } else { 2 }
                            if ($documentRetirement.receiptTaskCreationScopesRetired -ne $expectedDocumentScopes -or $documentRetirement.receiptTaskCreationClientsArchived -ne 2) {
                                throw 'No se acreditó la retirada de los ámbitos sintéticos de comprobación documental.'
                            }
                        }
                        if ($ReceiptCheckIncidentResolution -or $ReceiptCheckResume) {
                            $resolutionRetirement = $closed.Stdout | ConvertFrom-Json
                            if ($resolutionRetirement.receiptTaskCreationScopesRetired -ne 3 -or $resolutionRetirement.receiptTaskCreationClientsArchived -ne 2 -or
                                $resolutionRetirement.receiptCheckIncidentResolutionSeedSessionsRevoked -ne 1 -or $resolutionRetirement.receiptCheckIncidentResolutionPeerAccountsRetired -ne 1) {
                                throw 'No se acreditó la retirada de clientes, ámbitos, sesión y cuenta de control de resolución documental.'
                            }
                        }
                        if ($SupervisorTaskAssignment -or $SupervisorTaskReassignment) {
                            $assignmentRetirement = $closed.Stdout | ConvertFrom-Json
                            if ($assignmentRetirement.supervisorTaskAssignmentScopesRetired -ne 4 -or $assignmentRetirement.supervisorTaskAssignmentClientsArchived -ne 2) {
                                throw 'No se acreditó la retirada de los ámbitos sintéticos de asignación supervisora.'
                            }
                        }
                        if ($ReceiptQuarantineRelease) {
                            $quarantineRetirement = $closed.Stdout | ConvertFrom-Json
                            if ($quarantineRetirement.quarantineReleaseScopesRetired -ne 3 -or $quarantineRetirement.quarantineReleaseClientsArchived -ne 2) {
                                throw 'No se acreditó la retirada de los ámbitos sintéticos de liberación de retención.'
                            }
                        }
                        if ($PackingMixed -or $PackingLabels -or $PackingAudit -or $PackingVoid -or $PackingReopen) {
                            $retirement = $closed.Stdout | ConvertFrom-Json
                            if ($PackingMixed -and ($retirement.packingMixedScopesRetired -ne 3 -or $retirement.packingMixedClientArchived -ne $true)) {
                                throw 'No se acreditó la retirada de los tres ámbitos sintéticos de Packing mixto.'
                            }
                            if ($PackingLabels -and ($retirement.packingLabelsScopesRetired -ne 4 -or $retirement.packingLabelsClientsArchived -ne 2)) {
                                throw 'No se acreditó la retirada de los ámbitos sintéticos de etiquetas Packing.'
                            }
                            if ($PackingAudit -and ($retirement.packingAuditScopesRetired -ne 3 -or $retirement.packingAuditClientsArchived -ne 2)) {
                                throw 'No se acreditó la retirada de los ámbitos sintéticos de auditoría de Packing.'
                            }
                            if ($PackingVoid -and ($retirement.packingVoidScopesRetired -ne 4 -or $retirement.packingVoidClientsArchived -ne 2)) {
                                throw 'No se acreditó la retirada de los ámbitos sintéticos de anulación Packing.'
                            }
                            if ($PackingReopen -and ($retirement.packingReopenScopesRetired -ne 5 -or $retirement.packingReopenClientsArchived -ne 2)) {
                                throw 'No se acreditó la retirada de los ámbitos sintéticos de reapertura Packing.'
                            }
                        }
                    } finally {
                        try {
                            if ($groupShipmentSeeded) {
                                try {
                                    Write-LabTestResult (Invoke-CapturedLabProcess $php @($shipmentFixtureScript, 'audit') $shipmentFixtureEnvironment)
                                } finally {
                                    Write-LabTestResult (Invoke-CapturedLabProcess $php @($shipmentFixtureScript, 'close') $shipmentFixtureEnvironment)
                                }
                            }
                        } finally {
                            $draftAuditFailures = @()
                            foreach ($operation in $groupDraftFixtures.Keys) {
                                try {
                                    Write-LabTestResult (Invoke-CapturedLabProcess $php @(
                                        $draftFixtureScript, $operation, 'audit'
                                    ) $groupDraftFixtures[$operation].Environment)
                                } catch {
                                    $draftAuditFailures += "${operation}: $($_.Exception.Message)"
                                }
                            }
                            if ($draftAuditFailures.Count -gt 0) { throw ($draftAuditFailures -join [Environment]::NewLine) }
                        }
                    }
                }
            }
        } finally {
            try {
                if ($portalOrderCancellationSeeded) {
                    try {
                        Write-LabTestResult (Invoke-CapturedLabProcess $php @($orderCancellationScript, 'audit') $orderCancellationEnvironment)
                    } finally {
                        $retiredOrders = Invoke-CapturedLabProcess $php @($orderCancellationScript, 'close') $orderCancellationEnvironment
                        Write-LabTestResult $retiredOrders
                        $retirement = $retiredOrders.Stdout | ConvertFrom-Json
                        if ($retirement.retiredClients -ne 2 -or $retirement.retiredAccounts -ne 3) {
                            throw 'No se acreditó la retirada de clientes y cuentas sintéticos de cancelación.'
                        }
                    }
                }
                if ($portalBookingNoticesSeeded) {
                    try {
                        Write-LabTestResult (Invoke-CapturedLabProcess $php @($bookingNoticesScript, 'audit') $bookingNoticesEnvironment)
                    } finally {
                        $closedBookingNotices = Invoke-CapturedLabProcess $php @($bookingNoticesScript, 'close') $bookingNoticesEnvironment
                        Write-LabTestResult $closedBookingNotices
                        $retirement = $closedBookingNotices.Stdout | ConvertFrom-Json
                        if ($retirement.retiredAccounts -ne 4 -or $retirement.retiredClients -ne 2 -or $retirement.retiredWarehouses -ne 2) {
                            throw 'No se acreditó la retirada de cuentas, clientes y naves sintéticas de avisos de Agenda.'
                        }
                    }
                }
                if ($dispatchDeliveryNoteSeeded) {
                    try {
                        Write-LabTestResult (Invoke-CapturedLabProcess $php @($deliveryNoteScript, 'audit') $deliveryNoteEnvironment)
                    } finally {
                        $closedDeliveryNote = Invoke-CapturedLabProcess $php @($deliveryNoteScript, 'close') $deliveryNoteEnvironment
                        Write-LabTestResult $closedDeliveryNote
                        $retirement = $closedDeliveryNote.Stdout | ConvertFrom-Json
                        if ($retirement.retiredScopes -ne 3 -or $retirement.archivedClients -ne 2) {
                            throw 'No se acreditó la retirada de la cohorte sintética del albarán de salida.'
                        }
                    }
                }
                if ($packingBarcodePreviewSeeded) {
                    try {
                        Write-LabTestResult (Invoke-CapturedLabProcess $php @($barcodeScript, 'audit') $barcodeEnvironment)
                    } finally {
                        $closedBarcode = Invoke-CapturedLabProcess $php @($barcodeScript, 'close') $barcodeEnvironment
                        Write-LabTestResult $closedBarcode
                        $retirement = $closedBarcode.Stdout | ConvertFrom-Json
                        if ($retirement.packingLabelsScopesRetired -ne 4 -or $retirement.packingLabelsClientsArchived -ne 2) {
                            throw 'No se acreditó la retirada de los ámbitos sintéticos de previsualización de bultos.'
                        }
                    }
                }
                if ($dailyOperationsSeeded) {
                    try {
                        Write-LabTestResult (Invoke-CapturedLabProcess $php @($dailyScript, 'audit') $dailyEnvironment)
                    } finally {
                        $closedDailyOperations = Invoke-CapturedLabProcess $php @($dailyScript, 'close') $dailyEnvironment
                        Write-LabTestResult $closedDailyOperations
                        $retirement = $closedDailyOperations.Stdout | ConvertFrom-Json
                        if ($retirement.retiredAccounts -ne 3 -or $retirement.retiredScopes -ne 2 -or $retirement.retiredWarehouses -ne 3 -or $retirement.retiredClients -ne 2 -or $retirement.archivedClients -ne 3) {
                            throw 'No se acreditó la retirada de clientes, naves y cuentas de Operaciones diarias.'
                        }
                    }
                }
                if ($shiftBoardProposalsSeeded) {
                    try {
                        Write-LabTestResult (Invoke-CapturedLabProcess $php @($proposalsScript, 'audit') $proposalsEnvironment)
                    } finally {
                        $closedProposals = Invoke-CapturedLabProcess $php @($proposalsScript, 'close') $proposalsEnvironment
                        Write-LabTestResult $closedProposals
                        $retirement = $closedProposals.Stdout | ConvertFrom-Json
                        if ($retirement.retiredAccounts -ne 3 -or $retirement.retiredWarehouses -ne 2 -or $retirement.receiptTaskCreationScopesRetired -ne 5 -or $retirement.receiptTaskCreationClientsArchived -ne 2) {
                            throw 'No se acreditó la retirada de los dos pares y tres cuentas sintéticas de propuestas.'
                        }
                    }
                }
                if ($receiptCheckHistorySeeded) {
                    try {
                        Write-LabTestResult (Invoke-CapturedLabProcess $php @($historyScript, 'audit') $historyEnvironment)
                    } finally {
                        $closedHistory = Invoke-CapturedLabProcess $php @($historyScript, 'close') $historyEnvironment
                        Write-LabTestResult $closedHistory
                        $retirement = $closedHistory.Stdout | ConvertFrom-Json
                        if ($retirement.receiptTaskCreationScopesRetired -ne 4 -or $retirement.receiptTaskCreationClientsArchived -ne 2 -or
                            $retirement.receiptCheckIncidentResolutionSeedSessionsRevoked -ne 1 -or $retirement.receiptCheckIncidentResolutionPeerAccountsRetired -ne 1) {
                            throw 'No se acreditó la retirada de clientes, ámbitos, sesión y cuenta de control del historial documental.'
                        }
                    }
                }
                if ($executiveShiftBoardSeeded) {
                    try {
                        Write-LabTestResult (Invoke-CapturedLabProcess $php @($shiftBoardScript, 'audit') $shiftBoardEnvironment)
                    } finally {
                        $closedShiftBoard = Invoke-CapturedLabProcess $php @($shiftBoardScript, 'close') $shiftBoardEnvironment
                        Write-LabTestResult $closedShiftBoard
                        $retirement = $closedShiftBoard.Stdout | ConvertFrom-Json
                        if ($retirement.receiptTaskCreationScopesRetired -ne 3 -or $retirement.receiptTaskCreationClientsArchived -ne 2) {
                            throw 'No se acreditó la retirada de clientes y ámbitos sintéticos del Panel de turno.'
                        }
                    }
                }
                if ($dispatchDepartureSeeded) {
                    try {
                        Write-LabTestResult (Invoke-CapturedLabProcess $php @($departureScript, 'audit') $departureEnvironment)
                    } finally {
                        try {
                            $closedDeparture = Invoke-CapturedLabProcess $php @($departureScript, 'close') $departureEnvironment
                            Write-LabTestResult $closedDeparture
                            $retirement = $closedDeparture.Stdout | ConvertFrom-Json
                            if ($retirement.dispatchLoadingScopesRetired -ne 4 -or $retirement.dispatchLoadingDevicesRevoked -ne 2 -or
                                $retirement.dispatchDepartureWarehousesRetired -ne 2 -or $retirement.dispatchDepartureClientArchived -ne $true -or
                                $retirement.dispatchDeparturePeerRetired -ne $true) {
                                throw 'No se acreditó la retirada de ámbitos y dispositivos de la expedición sintética.'
                            }
                        } finally {
                            Write-LabTestResult (Invoke-CapturedLabProcess $php @($departureScript, 'retire-jobs') $departureEnvironment)
                        }
                    }
                }
                if ($pickingReconciliationSeeded) {
                    try {
                        Write-LabTestResult (Invoke-CapturedLabProcess $php @($pickingReconciliationScript, 'audit') $pickingReconciliationEnvironment)
                    } finally {
                        $closedReconciliation = Invoke-CapturedLabProcess $php @($pickingReconciliationScript, 'close') $pickingReconciliationEnvironment
                        Write-LabTestResult $closedReconciliation
                        $retirement = $closedReconciliation.Stdout | ConvertFrom-Json
                        if ($retirement.pickingShortageReconciliationScopesRetired -ne 6 -or $retirement.pickingShortageReconciliationClientsArchived -ne 2 -or
                            $retirement.pickingShortageReconciliationWarehousesRetired -ne 2 -or $retirement.pickingShortageReconciliationSchedulesRetired -ne 1 -or
                            $retirement.pickingShortageReconciliationPeerRetired -ne $true) {
                            throw 'No se acreditó la retirada de la cohorte sintética del recuento de faltante de picking.'
                        }
                    }
                }
                if ($pickingReleaseSeeded) {
                    try {
                        Write-LabTestResult (Invoke-CapturedLabProcess $php @($pickingReleaseScript, 'audit') $pickingReleaseEnvironment)
                    } finally {
                        $closedPickingRelease = Invoke-CapturedLabProcess $php @($pickingReleaseScript, 'close') $pickingReleaseEnvironment
                        Write-LabTestResult $closedPickingRelease
                        $retirement = $closedPickingRelease.Stdout | ConvertFrom-Json
                        if ($retirement.pickingReleaseScopesRetired -ne 5 -or $retirement.pickingReleaseClientsArchived -ne 2 -or
                            $retirement.pickingReleaseWarehousesRetired -ne 2) {
                            throw 'No se acreditó la retirada de clientes, naves y ámbitos sintéticos de liberación de picking.'
                        }
                    }
                }
                if ($bookingLifecycleSeeded) {
                    try {
                        if ($bookingLifecycleReadPassed) {
                            Write-LabTestResult (Invoke-CapturedLabProcess $php @($bookingLifecycleScript, 'audit') $bookingLifecycleEnvironment)
                        }
                    } finally {
                        $closedBookings = Invoke-CapturedLabProcess $php @($bookingLifecycleScript, 'close') $bookingLifecycleEnvironment
                        Write-LabTestResult $closedBookings
                        $retirement = $closedBookings.Stdout | ConvertFrom-Json
                        if ($retirement.bookingLifecycleScopesRetired -ne 1 -or $retirement.bookingLifecycleAccountsRetired -ne 4 -or
                            $retirement.bookingLifecycleWarehousesRetired -ne 3 -or $retirement.bookingLifecycleClientsArchived -ne 2) {
                            throw 'No se acreditó el retiro de clientes, naves, cuentas y ámbitos sintéticos del ciclo de Agenda.'
                        }
                    }
                }
                if ($bookingOperationSeeded) {
                    try {
                        Write-LabTestResult (Invoke-CapturedLabProcess $php @($bookingOperationScript, 'audit') $bookingOperationEnvironment)
                    } finally {
                        $closedBookings = Invoke-CapturedLabProcess $php @($bookingOperationScript, 'close') $bookingOperationEnvironment
                        Write-LabTestResult $closedBookings
                        $retirement = $closedBookings.Stdout | ConvertFrom-Json
                        if ($retirement.bookingOperationScopesRetired -ne 2 -or $retirement.bookingOperationAccountsRetired -ne 3 -or
                            $retirement.bookingOperationWarehousesRetired -ne 2 -or $retirement.bookingOperationClientsArchived -ne 2) {
                            throw 'No se acreditó la retirada de clientes, naves, cuentas y ámbitos sintéticos de citas operativas.'
                        }
                    }
                }
                if ($executiveClientDirectorySeeded) {
                    try {
                        Write-LabTestResult (Invoke-CapturedLabProcess $php @($directoryScript, 'audit') $directoryEnvironment)
                    } finally {
                        $closedDirectory = Invoke-CapturedLabProcess $php @($directoryScript, 'close') $directoryEnvironment
                        Write-LabTestResult $closedDirectory
                        $retirement = $closedDirectory.Stdout | ConvertFrom-Json
                        $expectedRetiredWarehouses = if ($ExecutiveClientCapacity) { 4 } else { 3 }
                        if ($retirement.retiredScopes -ne 4 -or $retirement.retiredAccounts -ne 4 -or
                            $retirement.retiredWarehouses -ne $expectedRetiredWarehouses -or $retirement.retiredClients -ne 3 -or $retirement.archivedClients -ne 4) {
                            throw 'No se acreditó la retirada de ámbitos, cuentas, naves y clientes sintéticos del directorio.'
                        }
                    }
                }
                if ($portalIncidentCasesSeeded) {
                    try {
                        Write-LabTestResult (Invoke-CapturedLabProcess $php @(
                            $portalIncidentCaseFixtureScript, 'audit'
                        ) $portalIncidentCaseFixtureEnvironment)
                    } finally {
                        $retiredPortalCases = Invoke-CapturedLabProcess $php @(
                            $portalIncidentCaseFixtureScript, 'close'
                        ) $portalIncidentCaseFixtureEnvironment
                        Write-LabTestResult $retiredPortalCases
                        if (!$PortalIncidentCases) {
                            $retirement = $retiredPortalCases.Stdout | ConvertFrom-Json
                            $expectedAccounts = if ($AdminCaseRead -or $AdminCaseReply) { 6 } else { 4 }
                            if ($retirement.retiredClients -ne 2 -or $retirement.retiredAccounts -ne $expectedAccounts -or $retirement.retiredScopes -ne 1) {
                                throw 'No se acreditó la retirada de clientes, cuentas y ámbito sintéticos de Atención.'
                            }
                        }
                    }
                }
            } finally {
                $script:mobileGroupedEnabled = $false
                $script:inboxOptIn = $false
                Stop-LabApplication
                & git -C $repo switch 'feature/mobile-api-v1'
                if ($LASTEXITCODE -ne 0 -or (& git -C $repo rev-parse HEAD) -ne $groupBaseline) {
                    throw 'No se restauró el corte base del Backend móvil.'
                }
                Start-LabApplication
                try { Show-LabStatus } catch { Show-LabStatus }
                if ((Read-ManagedProcess 'mysql').Id -ne $workerBefore -or (Assert-DatabaseIdentity -PassThru) -ne $uuidBefore) {
                    throw 'La identidad de MySQL cambió durante la ventana.'
                }
                if ((Get-FileHash -LiteralPath $index -Algorithm SHA256).Hash -ne $indexBefore) {
                    throw 'El índice web estable cambió durante la ventana.'
                }
                Write-LabTestResult (Invoke-CapturedLabProcess $node @(
                    (Join-Path $groupTree 'tests/Support/mobile-grouped-smoke.mjs'), 'stable'
                ) @{})
                Write-Output "Corte base $groupBaseline restaurado. MySQL mantuvo PID $workerBefore e índice web $indexBefore."
            }
            if ($readFixtureFailure) { throw $readFixtureFailure }
        }
    }
} finally {
    if ($groupWindowLocked) { $groupMutex.ReleaseMutex() }
    $groupMutex.Dispose()
}
