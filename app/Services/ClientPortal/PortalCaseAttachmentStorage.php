<?php

namespace App\Services\ClientPortal;

use App\Models\PortalCaseMessage;
use finfo;
use Illuminate\Support\Facades\Storage;

final class PortalCaseAttachmentStorage
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    private const DIRECTORY = 'portal-private/attachments';

    private const FORMATS = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'pdf' => 'application/pdf',
    ];

    public function available(PortalCaseMessage $message): bool
    {
        $file = $this->path($message);
        if ($file === null) {
            return false;
        }

        $size = @filesize($file);

        return is_int($size) && $size > 0 && $size <= self::MAX_BYTES;
    }

    /** @return array{bytes: string, mime: string, extension: string}|null */
    public function read(PortalCaseMessage $message): ?array
    {
        $file = $this->path($message);
        if ($file === null) {
            return null;
        }

        $bytes = @file_get_contents($file, false, null, 0, self::MAX_BYTES + 1);
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mime = self::FORMATS[$extension] ?? null;
        if (! is_string($bytes) || $bytes === '' || strlen($bytes) > self::MAX_BYTES
            || $mime === null || (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $mime) {
            return null;
        }

        return ['bytes' => $bytes, 'mime' => $mime, 'extension' => $extension === 'jpeg' ? 'jpg' : $extension];
    }

    private function path(PortalCaseMessage $message): ?string
    {
        $path = $message->attachment_path;
        if (! is_string($path) || ! is_string($message->attachment_name) || trim($message->attachment_name) === ''
            || preg_match('#\Aportal-private/attachments/[a-zA-Z0-9][a-zA-Z0-9._-]{0,174}\.(?:jpe?g|png|pdf)\z#i', $path) !== 1) {
            return null;
        }

        $disk = Storage::disk('local');
        $root = realpath($disk->path(''));
        $directory = realpath($disk->path(self::DIRECTORY));
        $file = realpath($disk->path($path));

        return $root !== false && $directory !== false && $file !== false && is_file($file)
            && basename($directory) === 'attachments' && basename(dirname($directory)) === 'portal-private'
            && dirname($directory, 2) === $root && dirname($file) === $directory ? $file : null;
    }
}
