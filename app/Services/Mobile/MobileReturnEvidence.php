<?php

namespace App\Services\Mobile;

use App\Models\Client;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Returns\ReturnAccess;
use App\Services\Returns\ReturnEvidenceFile;
use Illuminate\Database\Eloquent\Builder;

final class MobileReturnEvidence
{
    public const CAPABILITY = 'returns.evidence.read';

    public function __construct(
        private readonly MobileAccess $mobile,
        private readonly ReturnAccess $returns,
        private readonly ReturnEvidenceFile $files,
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

        $file = $this->files->read($record->lines()->whereKey($line)->sharedLock()->firstOrFail());
        abort_if($file === null, 404);

        return $file;
    }
}
