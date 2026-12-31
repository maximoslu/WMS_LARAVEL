<?php

namespace App\Services\GoodsReceipts;

use App\Models\GoodsReceipt;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class GoodsReceiptDocumentStorage
{
    private const PRIVATE_PDF_MAX_BYTES = 5 * 1024 * 1024;

    /**
     * @return array<string, mixed>
     */
    public function store(UploadedFile $document, ?GoodsReceipt $receipt = null): array
    {
        return [
            'document_path' => $document->store('goods-receipts', 'local'),
            'document_original_name' => $document->getClientOriginalName(),
            'document_mime' => $document->getMimeType(),
            'document_processed_at' => null,
            'ai_status' => GoodsReceipt::AI_STATUS_PENDING,
            'ai_extracted_data' => null,
            'ai_error' => null,
        ];
    }

    public function delete(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                Storage::disk($disk)->delete($path);
            }
        }
    }

    public function resolveDisk(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return $disk;
            }
        }

        return null;
    }

    public function readPrivatePdf(GoodsReceipt $receipt): ?string
    {
        $path = $receipt->document_path;
        if ($receipt->document_mime !== 'application/pdf' || ! is_string($path)
            || preg_match('#\Agoods-receipts/[a-zA-Z0-9][a-zA-Z0-9._-]{0,174}\.pdf\z#i', $path) !== 1
            || $this->resolveDisk($path) !== 'local') {
            return null;
        }

        $disk = Storage::disk('local');
        $root = realpath($disk->path(''));
        $directory = realpath($disk->path('goods-receipts'));
        $logicalPath = $disk->path($path);
        $file = realpath($logicalPath);
        if ($root === false || $directory === false || dirname($directory) !== $root || basename($directory) !== 'goods-receipts'
            || $file === false || dirname($file) !== $directory || basename($file) !== basename($path)
            || is_link($logicalPath) || ! is_file($file)) {
            return null;
        }

        $bytes = @file_get_contents($file, false, null, 0, self::PRIVATE_PDF_MAX_BYTES + 1);

        return is_string($bytes) && strlen($bytes) <= self::PRIVATE_PDF_MAX_BYTES && str_starts_with($bytes, '%PDF-')
            && (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) === 'application/pdf' ? $bytes : null;
    }

    /**
     * @return array{disk: string, path: string, contents: string, mime: string|null, original_name: string|null}|null
     */
    public function read(GoodsReceipt $receipt): ?array
    {
        $disk = $this->resolveDisk($receipt->document_path);

        if ($disk === null || $receipt->document_path === null) {
            return null;
        }

        return [
            'disk' => $disk,
            'path' => $receipt->document_path,
            'contents' => Storage::disk($disk)->get($receipt->document_path),
            'mime' => $receipt->document_mime,
            'original_name' => $receipt->document_original_name,
        ];
    }
}
