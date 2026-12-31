<?php

namespace App\Services\Mobile;

use App\Models\Client;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Returns\ReturnAccess;
use finfo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

final class MobileReturnEvidence
{
    public const CAPABILITY = 'returns.evidence.read';

    private const MAX_BYTES = 10 * 1024 * 1024;

    private const DIRECTORY = 'return-inspections';

    private const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf',
    ];

    public function __construct(
        private readonly MobileAccess $mobile,
        private readonly ReturnAccess $returns,
    ) {}

    /** @return array{bytes: string, mime: string, extension: string} */
    public function content(User $actor, string $case, string $line): array
    {
        abort_unless($this->mobile->canReadReturnEvidence($actor), 403);
        $scopes = $this->mobile->portalReturnIntakeScopes($actor);
        $record = $this->returns->visible($actor)->where('public_id', $case)
            ->whereExists((clone $scopes)->selectRaw('1')
                ->whereColumn('operational_task_scopes.client_id', 'return_cases.client_id')
                ->whereColumn('operational_task_scopes.warehouse_id', 'return_cases.warehouse_id'))
            ->sharedLock()->firstOrFail();

        $scope = $scopes->where('client_id', $record->client_id)->where('warehouse_id', $record->warehouse_id)
            ->sharedLock()->first(['id']);
        $client = Client::query()->whereKey($record->client_id)->where('active', true)
            ->sharedLock()->first(['id']);
        $warehouse = Warehouse::query()->whereKey($record->warehouse_id)->where('active', true)
            ->where(fn (Builder $query) => $query->whereNull('client_id')->orWhere('client_id', $record->client_id))
            ->sharedLock()->first(['id']);
        abort_unless($scope !== null && $client !== null && $warehouse !== null, 404);
        $this->returns->authorize($actor, (int) $record->client_id, (int) $record->warehouse_id);

        $evidence = $record->lines()->whereKey($line)->sharedLock()->firstOrFail();
        $path = $evidence->evidence_path;
        $mime = $evidence->evidence_mime;
        $hash = $evidence->evidence_hash;
        abort_unless(is_string($path) && (bool) preg_match('#\A'.self::DIRECTORY.'/[a-zA-Z0-9_-]+\.(?:jpe?g|png|pdf)\z#', $path)
            && isset(self::EXTENSIONS[$mime]) && is_string($hash), 404);

        $disk = Storage::disk('local');
        $root = realpath($disk->path(''));
        $directory = realpath($disk->path(self::DIRECTORY));
        $file = realpath($disk->path($path));
        abort_unless($root !== false && $directory !== false && dirname($directory) === $root
            && basename($directory) === self::DIRECTORY && $file !== false && dirname($file) === $directory
            && is_file($file), 404);

        // Verify the exact bytes that will leave the private disk with this response.
        $bytes = @file_get_contents($file, false, null, 0, self::MAX_BYTES + 1);
        abort_unless(is_string($bytes) && $bytes !== '' && strlen($bytes) <= self::MAX_BYTES
            && hash_equals($hash, hash('sha256', $bytes))
            && (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) === $mime, 404);

        return ['bytes' => $bytes, 'mime' => $mime, 'extension' => self::EXTENSIONS[$mime]];
    }
}
