<?php

namespace App\Services\Returns;

use App\Models\ReturnLine;
use finfo;
use Illuminate\Support\Facades\Storage;

final class ReturnEvidenceFile
{
    private const MAX_BYTES = 10 * 1024 * 1024;

    private const DIRECTORY = 'return-inspections';

    private const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf',
    ];

    public function exists(ReturnLine $line): bool
    {
        return $this->path($line) !== null;
    }

    /** @return array{bytes: string, mime: string, extension: string}|null */
    public function read(ReturnLine $line): ?array
    {
        $file = $this->path($line);
        if ($file === null) {
            return null;
        }

        // Verify the exact bytes that are used for the download or as existing evidence.
        $bytes = @file_get_contents($file, false, null, 0, self::MAX_BYTES + 1);
        $mime = $line->evidence_mime;
        if (! is_string($bytes) || $bytes === '' || strlen($bytes) > self::MAX_BYTES
            || ! hash_equals($line->evidence_hash, hash('sha256', $bytes))
            || (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $mime) {
            return null;
        }

        return ['bytes' => $bytes, 'mime' => $mime, 'extension' => self::EXTENSIONS[$mime]];
    }

    private function path(ReturnLine $line): ?string
    {
        $path = $line->evidence_path;
        if (! is_string($path) || ! preg_match('#\A'.self::DIRECTORY.'/[a-zA-Z0-9_-]+\.(?:jpe?g|png|pdf)\z#', $path)
            || ! isset(self::EXTENSIONS[$line->evidence_mime]) || ! is_string($line->evidence_hash)) {
            return null;
        }

        $disk = Storage::disk('local');
        $root = realpath($disk->path(''));
        $directory = realpath($disk->path(self::DIRECTORY));
        $file = realpath($disk->path($path));

        return $root !== false && $directory !== false && dirname($directory) === $root
            && basename($directory) === self::DIRECTORY && $file !== false && dirname($file) === $directory
            && is_file($file) ? $file : null;
    }
}
