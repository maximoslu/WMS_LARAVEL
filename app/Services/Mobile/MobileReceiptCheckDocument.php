<?php

namespace App\Services\Mobile;

use App\Models\GoodsReceipt;
use App\Models\OperationalTask;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\GoodsReceipts\GoodsReceiptDocumentStorage;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\OperationalTasks\TaskCommands;
use App\Support\Mobile\MobileApiResponse;
use Illuminate\Http\Request;

final class MobileReceiptCheckDocument
{
    public const CAPABILITY = 'tasks.receipt-check.document.read';

    public function __construct(
        private readonly MobileDocumentaryReceiptCheck $checks,
        private readonly TaskCommands $commands,
        private readonly InboundNotices $notices,
        private readonly GoodsReceiptDocumentStorage $documents,
        private readonly AuditLogService $audit,
    ) {}

    public static function enabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.receipt_check_document') === true;
    }

    public function download(User $actor, int $taskId, string $family, Request $request): string
    {
        abort_unless($actor->hasRole(Role::ALMACEN) && $actor->portal_permissions === null, 403);
        [$task, $step] = $this->checks->lock($actor, $taskId);
        $assignment = $this->commands->assignment($task, $actor, $family);
        abort_unless($assignment['status'] === 'current'
            && in_array($task->status, [OperationalTask::PENDING, OperationalTask::IN_PROGRESS], true)
            && in_array($step->status, [OperationalTask::PENDING, OperationalTask::IN_PROGRESS], true)
            && $step->confirmed_at === null && $step->confirmed_by === null
            && $step->evidence_id === null && $step->evidence_type === null && $step->evidence === null, 409);

        $origin = $this->checks->receipt($task);
        $receipt = GoodsReceipt::query()->where('client_id', $task->client_id)->lockForUpdate()->findOrFail($origin->id);
        $receipt->setRelation('inboundNotice', $receipt->inboundNotice()->sharedLock()->first());
        $this->notices->authorizeReceipt($actor, $receipt);
        $bytes = $this->documents->readPrivatePdf($receipt);
        abort_if($bytes === null, 404);
        abort_unless($task->hasActiveAssignment(), 409);

        $this->audit->record(
            'goods_receipt_document_downloaded', 'goods_receipts', 'Documento de entrada descargado.',
            auditable: $receipt, subject: $task, user: $actor, clientId: $receipt->client_id,
            metadata: ['warehouse_id' => $task->warehouse_id], correlationId: MobileApiResponse::correlation($request),
            source: 'mobile_lab', request: $request,
        );

        return $bytes;
    }
}
