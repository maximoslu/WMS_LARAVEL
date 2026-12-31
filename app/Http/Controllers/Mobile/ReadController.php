<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Models\GoodsReceipt;
use App\Services\Audit\AuditLogService;
use App\Services\GoodsReceipts\GoodsReceiptDocumentStorage;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePortalBookingNotices;
use App\Services\Mobile\MobilePortalCaseNotices;
use App\Services\Mobile\MobilePortalCaseOpening;
use App\Services\Mobile\MobilePortalCaseReading;
use App\Services\Mobile\MobilePortalCaseReply;
use App\Support\GoodsReceipts\DocumentDisplayNamer;
use App\Support\Mobile\MobileApiResponse;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class ReadController
{
    private const MAX_DOCUMENT_BYTES = 10 * 1024 * 1024;

    public function __construct(
        private readonly MobileAccess $access,
        private readonly GoodsReceiptDocumentStorage $documents,
        private readonly AuditLogService $audit,
    ) {}

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $capabilities = [['key' => 'sessions.manage'], ...$this->access->capabilities($user)];
        if (config('mobile.portal_drafts') === true && $this->access->portalOwner($user)) {
            $capabilities[] = ['key' => 'portal.drafts.create'];
            $capabilities[] = ['key' => 'portal.order-drafts', 'clientIds' => [(string) $user->client_id]];
            if (config('mobile.portal_draft_edit') === true) {
                $capabilities[] = ['key' => 'portal.drafts.edit', 'clientIds' => [(string) $user->client_id]];
            }
            if (config('mobile.portal_draft_submit') === true) {
                $capabilities[] = ['key' => 'portal.drafts.submit', 'clientIds' => [(string) $user->client_id]];
            }
        }

        if ($this->access->canReadPortalCases($user)) {
            $capabilities[] = ['key' => MobilePortalCaseReading::CAPABILITY, 'clientIds' => [(string) $user->client_id]];
        }
        if ($this->access->canOpenPortalGeneralCase($user)) {
            $capabilities[] = ['key' => MobilePortalCaseOpening::CAPABILITY, 'clientIds' => [(string) $user->client_id]];
        }
        if ($this->access->canReadPortalCaseAttachments($user)) {
            $capabilities[] = ['key' => MobilePortalCaseReading::ATTACHMENT_CAPABILITY, 'clientIds' => [(string) $user->client_id]];
        }

        if ($this->access->canReadPortalBookingNotices($user)) {
            $capabilities[] = ['key' => MobilePortalBookingNotices::CAPABILITY, 'clientIds' => [(string) $user->client_id]];
        }

        if ($this->access->canReadPortalCaseNotices($user)) {
            $capabilities[] = ['key' => MobilePortalCaseNotices::CAPABILITY, 'clientIds' => [(string) $user->client_id]];
        }

        if ($this->access->canOpenPortalIncidentCase($user)) {
            $capabilities[] = ['key' => 'portal.incident-cases.create', 'clientIds' => [(string) $user->client_id]];
        }

        if ($this->access->canReplyToPortalCases($user)) {
            $capabilities[] = ['key' => MobilePortalCaseReply::CAPABILITY, 'clientIds' => [(string) $user->client_id]];
        }

        if ($this->access->hasPortalReturnsPermission($user) && EnsureClientPortalSelfService::allowsReturns($user->client)) {
            $capabilities[] = ['key' => 'portal.returns.read', 'clientIds' => [(string) $user->client_id]];
        }

        if ($this->access->hasPortalReturnDetailPermission($user) && EnsureClientPortalSelfService::allowsReturns($user->client)) {
            $capabilities[] = ['key' => 'portal.returns.detail', 'clientIds' => [(string) $user->client_id]];
        }

        if ($this->access->portalOwner($user) && $this->access->portalReturnRequestsEnabled($user)) {
            $capabilities[] = ['key' => 'portal.returns.request', 'clientIds' => [(string) $user->client_id]];
        }

        return response()->json([
            'actorId' => (string) $user->id,
            'displayName' => Str::limit($user->name, 200, ''),
            'role' => $user->role->slug,
            'capabilities' => $capabilities,
        ]);
    }

    public function documents(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $this->access->canReadDocuments($user)) {
            throw new MobileProblem(403, 'forbidden');
        }

        $input = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'query' => ['sometimes', 'required', 'string', 'max:120'],
            'cursor' => ['sometimes', 'required', 'string', 'max:128'],
        ]);
        $limit = (int) ($input['limit'] ?? 25);
        $search = (string) ($input['query'] ?? '');
        $cursorScope = "mobile-document-cursor:v1:{$user->id}:{$search}";
        $records = $this->access->visibleReceiptDocuments($user);
        if ($search !== '') {
            $needle = '%'.addcslashes($search, '\\%_').'%';
            $records->where(fn (Builder $query) => $query->whereLike('receipt_number', $needle)
                ->orWhereLike('external_document_number', $needle)
                ->orWhereLike('document_original_name', $needle));
        }
        if (isset($input['cursor'])) {
            $after = $this->decode($input['cursor'], $cursorScope);
            if ($after === null || preg_match('/\A([0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2})\|([1-9][0-9]{0,18})\z/', $after, $parts) !== 1) {
                throw new MobileProblem(422, 'validation_failed');
            }
            $records->where(fn (Builder $query) => $query->where('created_at', '<', $parts[1])
                ->orWhere(fn (Builder $row) => $row->where('created_at', $parts[1])->where('id', '<', $parts[2])));
        }

        $page = $records->whereNotNull('created_at')->orderByDesc('created_at')->orderByDesc('id')->limit($limit + 1)->get();
        $items = $page->take($limit)->map(fn (GoodsReceipt $record) => $this->describe($record))->filter()->values();
        $last = $page->count() > $limit ? $page[$limit - 1] : null;

        return response()->json([
            'items' => $items,
            'nextCursor' => $last === null ? null : $this->encode(
                $last->created_at->format('Y-m-d H:i:s').'|'.$last->id,
                $cursorScope,
            ),
        ]);
    }

    public function content(Request $request, string $documentId): Response
    {
        $user = $request->user();
        $id = $this->decode($documentId, 'mobile-receipt-document:v1');
        if (! $this->access->canReadDocuments($user) || $id === null || preg_match('/\A[1-9][0-9]{0,18}\z/', $id) !== 1) {
            throw new MobileProblem(404, 'not_found');
        }

        $receipt = $this->access->visibleReceiptDocuments($user)->find($id);
        $link = $receipt === null ? null : $this->file($receipt);
        if ($link === null) {
            throw new MobileProblem(404, 'not_found');
        }

        [$disk, $path, $size] = $link;
        $stream = Storage::disk($disk)->readStream($path);
        if (! is_resource($stream)) {
            throw new MobileProblem(404, 'not_found');
        }
        try {
            $bytes = stream_get_contents($stream, self::MAX_DOCUMENT_BYTES + 1);
        } finally {
            fclose($stream);
        }
        if ($bytes === false || strlen($bytes) !== $size || ! $this->matchesMime($bytes, $receipt->document_mime)) {
            throw new MobileProblem(404, 'not_found');
        }

        $this->audit->record(
            'mobile_receipt_document_downloaded', 'documents', 'Documento de entrada descargado desde el laboratorio móvil.',
            auditable: $receipt, user: $user, clientId: $receipt->client_id,
            correlationId: MobileApiResponse::correlation($request), source: 'mobile_lab', request: $request,
        );

        $file = $receipt->document_mime === 'application/pdf' ? 'albaran.pdf' : 'albaran.txt';

        return response($bytes, 200, [
            'Content-Type' => $receipt->document_mime,
            'Content-Length' => (string) $size,
            'Content-Disposition' => "attachment; filename=\"$file\"",
        ]);
    }

    private function describe(GoodsReceipt $receipt): ?array
    {
        $file = $this->file($receipt);
        if ($file === null) {
            return null;
        }

        return [
            'id' => $this->encode((string) $receipt->id, 'mobile-receipt-document:v1'),
            'title' => Str::limit(DocumentDisplayNamer::baseName($receipt), 180, ''),
            'mimeType' => $receipt->document_mime,
            'sizeBytes' => $file[2],
            'createdAt' => $receipt->created_at->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    private function file(GoodsReceipt $receipt): ?array
    {
        $path = $receipt->document_path;
        $disk = $this->documents->resolveDisk($path);
        if ($disk === null) {
            return null;
        }
        $size = Storage::disk($disk)->size($path);

        return $size >= 1 && $size <= self::MAX_DOCUMENT_BYTES ? [$disk, $path, $size] : null;
    }

    private function matchesMime(string $bytes, string $mime): bool
    {
        return match ($mime) {
            'application/pdf' => str_starts_with($bytes, '%PDF-'),
            'text/plain' => ! str_contains($bytes, "\0") && mb_check_encoding($bytes, 'UTF-8'),
            default => false,
        };
    }

    private function encode(string $value, string $scope): string
    {
        $data = $this->base64url($value);
        $mac = hash_hmac('sha256', $scope.':'.$data, (string) config('app.key'), true);

        return $data.'_'.$this->base64url($mac);
    }

    private function decode(string $value, string $scope): ?string
    {
        if (preg_match('/\A([A-Za-z0-9_-]+)_([A-Za-z0-9_-]{43})\z/', $value, $parts) !== 1) {
            return null;
        }
        $data = base64_decode(strtr($parts[1], '-_', '+/'), true);

        return $data !== false && hash_equals($this->encode($data, $scope), $value) ? $data : null;
    }

    private function base64url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
