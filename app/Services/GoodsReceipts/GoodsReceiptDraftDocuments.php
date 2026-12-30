<?php

namespace App\Services\GoodsReceipts;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptDocumentCapture;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class GoodsReceiptDraftDocuments
{
    private const CAPTURE_MINUTES = 10;

    public function __construct(
        private readonly GoodsReceiptDocumentStorage $storage,
        private readonly GoodsReceiptPhotoBundle $photos,
        private readonly InboundNotices $inbound,
        private readonly AuditLogService $audit,
    ) {}

    public static function revision(GoodsReceipt $receipt): string
    {
        return hash('sha256', $receipt->client_id.'|'.($receipt->document_path ?? ''));
    }

    public function snapshot(GoodsReceipt $receipt): array
    {
        return [
            'revision' => self::revision($receipt),
            'document' => $receipt->document_path === null ? null : [
                'name' => $receipt->document_original_name ?: 'Albarán adjunto',
                'url' => route('goods-receipts.documents.preview', $receipt),
            ],
        ];
    }

    public function authorize(User $actor, GoodsReceipt $receipt, bool $draft = true): void
    {
        abort_unless($actor->active && $actor->canAccessRole(Role::ALMACEN), 403);
        abort_unless($actor->client_id === null || (int) $actor->client_id === (int) $receipt->client_id, 404);
        $this->inbound->authorizeReceipt($actor, $receipt);
        abort_if($draft && (! in_array($receipt->status, [GoodsReceipt::STATUS_DRAFT, GoodsReceipt::STATUS_PENDING_REVIEW], true)
            || $receipt->hasStockApplied()), 409, 'El documento solo se puede modificar mientras la entrada siga abierta.');
    }

    /** @return array{capture: GoodsReceiptDocumentCapture, token: string} */
    public function start(User $actor, GoodsReceipt $receipt, string $revision): array
    {
        return DB::transaction(function () use ($actor, $receipt, $revision): array {
            $receipt = $this->lock($actor, $receipt->id);
            $this->requireRevision($receipt, $revision);
            $token = bin2hex(random_bytes(32));
            $capture = GoodsReceiptDocumentCapture::query()->updateOrCreate(['goods_receipt_id' => $receipt->id], [
                'user_id' => $actor->id,
                'client_id' => $receipt->client_id,
                'capture_key' => (string) Str::ulid(),
                'token_hash' => hash('sha256', $token),
                'document_revision' => self::revision($receipt),
                'expires_at' => now()->addMinutes(self::CAPTURE_MINUTES),
                'completed_at' => null,
                'revoked_at' => null,
                'upload_fingerprint' => null,
            ]);

            return ['capture' => $capture, 'token' => $token];
        });
    }

    public function state(User $actor, GoodsReceipt $receipt, string $key): array
    {
        return DB::transaction(function () use ($actor, $receipt, $key): array {
            $receipt = $this->lock($actor, $receipt->id);
            $capture = $this->forDesktop($actor, $receipt, $key)->firstOrFail();
            $status = $this->captureStatus($capture, $receipt);

            return ['status' => $status, 'expires_at' => $capture->expires_at->toIso8601String()]
                + $this->snapshot($receipt);
        });
    }

    public function revoke(User $actor, GoodsReceipt $receipt, string $key): void
    {
        DB::transaction(function () use ($actor, $receipt, $key): void {
            $receipt = $this->lock($actor, $receipt->id);
            $this->forDesktop($actor, $receipt, $key)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        });
    }

    public function inspect(User $actor, string $token): array
    {
        [$receipt, $capture] = $this->mobileContext($actor, $token);
        $status = $this->captureStatus($capture, $receipt);
        abort_if(in_array($status, ['expired', 'revoked'], true), 410, 'La sesión ya no admite documentos. Genera un nuevo QR en el ordenador.');

        return [
            'status' => $status,
            'expires_at' => $capture->expires_at->toIso8601String(),
            'replacing' => $status === 'pending' && $receipt->document_path !== null,
        ];
    }

    /** @param list<UploadedFile> $files */
    public function receive(User $actor, string $token, array $files): void
    {
        [$receipt, $capture] = $this->mobileContext($actor, $token);
        $status = $this->captureStatus($capture, $receipt);
        abort_if(in_array($status, ['expired', 'revoked'], true), 410, 'La sesión de captura ya no está disponible.');
        $fingerprint = $this->fingerprint($files);
        if ($status === 'received') {
            $this->requireReceivedUpload($capture, $fingerprint);

            return;
        }

        $this->withDocument($files, function (UploadedFile $document) use ($actor, $receipt, $token, $fingerprint): void {
            $hash = hash('sha256', $token);
            $this->write($actor, $receipt, $document, function (GoodsReceipt $locked) use ($actor, $hash, $fingerprint): bool {
                $capture = $this->forMobile($actor, $hash)->where('goods_receipt_id', $locked->id)
                    ->where('client_id', $locked->client_id)->lockForUpdate()->firstOrFail();
                $status = $this->captureStatus($capture, $locked);
                abort_if(in_array($status, ['expired', 'revoked'], true), 410, 'La sesión de captura ya no está disponible.');
                if ($status === 'received') {
                    $this->requireReceivedUpload($capture, $fingerprint);

                    return false;
                }

                return true;
            }, function (GoodsReceipt $locked) use ($hash, $fingerprint): void {
                GoodsReceiptDocumentCapture::query()->where('goods_receipt_id', $locked->id)->where('token_hash', $hash)->update([
                    'document_revision' => self::revision($locked),
                    'upload_fingerprint' => $fingerprint,
                    'completed_at' => now(),
                ]);
            });
        });
    }

    /** @param list<UploadedFile> $files */
    public function attach(User $actor, GoodsReceipt $receipt, string $revision, array $files): array
    {
        $this->authorize($actor, $receipt);
        $this->requireRevision($receipt, $revision);

        return $this->withDocument($files, fn (UploadedFile $document): array => $this->update($actor, $receipt, $revision, $document));
    }

    public function remove(User $actor, GoodsReceipt $receipt, string $revision): array
    {
        return $this->update($actor, $receipt, $revision, null);
    }

    private function update(User $actor, GoodsReceipt $receipt, string $revision, ?UploadedFile $document): array
    {
        return $this->write($actor, $receipt, $document, function (GoodsReceipt $locked) use ($revision): bool {
            $this->requireRevision($locked, $revision);

            return true;
        }, static function (GoodsReceipt $locked): void {
            GoodsReceiptDocumentCapture::query()->where('goods_receipt_id', $locked->id)
                ->whereNull('revoked_at')->update(['revoked_at' => now()]);
        });
    }

    private function write(User $actor, GoodsReceipt $receipt, ?UploadedFile $document, callable $permit, callable $after): array
    {
        $createdPath = null;
        try {
            return DB::transaction(function () use ($actor, $receipt, $document, $permit, $after, &$createdPath): array {
                $locked = $this->lock($actor, $receipt->id);
                if (! $permit($locked)) {
                    return $this->snapshot($locked);
                }
                $previousPath = $locked->document_path;

                if (! $this->identical($previousPath, $document)) {
                    $data = $document === null
                        ? array_fill_keys(['document_path', 'document_original_name', 'document_mime', 'document_processed_at',
                            'ai_status', 'ai_extracted_data', 'ai_error'], null)
                        : $this->storage->store($document, $locked);
                    if ($document !== null && ! is_string($data['document_path'])) {
                        throw new RuntimeException('No se pudo guardar el albarán en el almacén privado.');
                    }
                    $createdPath = $data['document_path'];
                    $locked->update($data);
                    $this->audit->record(
                        event: $document === null ? 'goods_receipt_document_removed' : 'goods_receipt_document_attached',
                        module: 'goods_receipts',
                        description: $document === null ? 'Documento retirado del borrador.' : 'Documento guardado en el borrador.',
                        auditable: $locked, user: $actor, clientId: $locked->client_id,
                    );
                    DB::afterCommit(function () use ($previousPath): void {
                        $this->delete($previousPath);
                    });
                }
                $after($locked);

                return $this->snapshot($locked);
            });
        } catch (Throwable $exception) {
            $this->delete($createdPath);
            throw $exception;
        }
    }

    private function lock(User $actor, int $id): GoodsReceipt
    {
        $receipt = GoodsReceipt::query()->lockForUpdate()->findOrFail($id);
        $this->authorize($actor, $receipt);

        return $receipt;
    }

    /** @return Builder<GoodsReceiptDocumentCapture> */
    private function forDesktop(User $actor, GoodsReceipt $receipt, string $key): Builder
    {
        return GoodsReceiptDocumentCapture::query()->where('goods_receipt_id', $receipt->id)
            ->where('client_id', $receipt->client_id)->where('user_id', $actor->id)->where('capture_key', $key);
    }

    /** @return array{GoodsReceipt, GoodsReceiptDocumentCapture} */
    private function mobileContext(User $actor, string $token): array
    {
        $hash = hash('sha256', $token);
        $receiptId = $this->forMobile($actor, $hash)->firstOrFail(['goods_receipt_id'])->goods_receipt_id;

        return DB::transaction(function () use ($actor, $hash, $receiptId): array {
            $receipt = $this->lock($actor, $receiptId);
            $capture = $this->forMobile($actor, $hash)->where('goods_receipt_id', $receipt->id)
                ->where('client_id', $receipt->client_id)->firstOrFail();

            return [$receipt, $capture];
        });
    }

    /** @return Builder<GoodsReceiptDocumentCapture> */
    private function forMobile(User $actor, string $hash): Builder
    {
        return GoodsReceiptDocumentCapture::query()->where('token_hash', $hash)->where('user_id', $actor->id);
    }

    private function captureStatus(GoodsReceiptDocumentCapture $capture, GoodsReceipt $receipt): string
    {
        return match (true) {
            $capture->revoked_at !== null, $capture->document_revision !== self::revision($receipt) => 'revoked',
            $capture->expires_at <= now() => 'expired',
            $capture->completed_at !== null => 'received',
            default => 'pending',
        };
    }

    private function requireRevision(GoodsReceipt $receipt, string $revision): void
    {
        abort_unless(hash_equals(self::revision($receipt), $revision), 409, 'El documento cambió en otra sesión. Vuelve a abrir la entrada.');
    }

    private function requireReceivedUpload(GoodsReceiptDocumentCapture $capture, string $fingerprint): void
    {
        abort_unless($capture->upload_fingerprint !== null && hash_equals($capture->upload_fingerprint, $fingerprint),
            409, 'Este QR ya recibió un albarán. Genera otro si necesitas sustituirlo.');
    }

    private function fingerprint(array $files): string
    {
        $parts = array_map(fn (UploadedFile $file): string => $this->checksum($file->getPathname()), $files);

        return hash('sha256', implode('|', $parts));
    }

    private function checksum(string $path): string
    {
        $hash = hash_file('sha256', $path);
        if ($hash === false) {
            throw new RuntimeException('No se pudo verificar el albarán.');
        }

        return $hash;
    }

    private function identical(?string $path, ?UploadedFile $document): bool
    {
        if ($document === null) {
            return $path === null;
        }
        $disk = $this->storage->resolveDisk($path);

        return $disk !== null && $this->checksum(Storage::disk($disk)->path($path)) === $this->checksum($document->getPathname());
    }

    private function withDocument(array $files, callable $operation): mixed
    {
        $document = $this->photos->make($files);
        try {
            return $operation($document);
        } finally {
            // Only a bundle is a temporary file owned by this service.
            if (count($files) > 1) {
                unlink($document->getPathname());
            }
        }
    }

    private function delete(?string $path): void
    {
        try {
            $this->storage->delete($path);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
