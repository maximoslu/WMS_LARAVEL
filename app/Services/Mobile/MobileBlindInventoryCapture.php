<?php

namespace App\Services\Mobile;

use App\Models\Client;
use App\Models\StockInventoryCountLine;
use App\Models\StockInventorySession;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\BlindStockCount;
use App\Support\Mobile\MobileProblem;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final class MobileBlindInventoryCapture
{
    private const TABLE = 'mobile_blind_reading_receipts';

    public function __construct(
        private readonly BlindStockCount $counts,
        private readonly TaskAccess $access,
    ) {}

    public function context(User $actor, string $countId, string $lineId): array
    {
        $count = $this->count($countId);
        $this->authorizeScope($actor, $count);
        $line = $count->countLines()->findOrFail($lineId);
        $round = match ($line->state) {
            'first' => 1,
            'second' => 2,
            default => null,
        };
        abort_unless($round !== null && $count->isInProgress(), 404);
        $this->authorizeRound($actor, $count, $round);

        return [
            'countId' => (string) $count->id, 'lineId' => (string) $line->id,
            'round' => $round, 'version' => (int) $line->version, 'requiresSerials' => $line->capturesSerials(),
        ];
    }

    /** The caller holds the actor and mobile session locks in the surrounding transaction. */
    public function capture(User $actor, string $countId, string $lineId, array $input, string $key, string $correlation): array
    {
        $fingerprint = hash_hmac('sha256', json_encode(
            ['mobile-blind-reading-v1', $countId, $lineId, $input],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
        ), (string) config('app.key'));
        $saved = DB::table(self::TABLE)->where('operation_key', $key)->first();
        if ($saved !== null) {
            $this->authorizeReceipt($actor, $saved, lock: true);
            if (! hash_equals($saved->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->receipt($saved);
        }

        $count = $this->count($countId, lock: true);
        $this->authorizeScope($actor, $count, lock: true);
        $this->authorizeRound($actor, $count, $input['round']);
        $line = $count->countLines()->lockForUpdate()->findOrFail($lineId);
        if (! $this->pending($count, $line, $input['round'], $input['version'])) {
            throw new MobileProblem(409, 'reading_unavailable');
        }

        if (! $line->capturesSerials() && filled($input['serials'])) {
            throw ValidationException::withMessages(['serials' => 'Esta línea no solicita números de serie.']);
        }

        $result = $this->counts->read($actor, $count, $line, $input);
        $readingId = $result === 'saved' ? $line->readings()
            ->where('version', $input['version'])->where('round', $input['round'])->sole()->id : null;
        $row = [
            'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $count->client_id,
            'warehouse_id' => $count->scope_filters['warehouse_id'],
            'count_id' => $count->id, 'line_id' => $line->id, 'reading_id' => $readingId,
            'round' => $input['round'], 'version' => $input['version'], 'fingerprint' => $fingerprint,
            'state' => $result === 'saved' ? 'recorded' : 'review_required',
            'correlation_id' => $correlation, 'completed_at' => now()->utc()->format('Y-m-d H:i:s'),
        ];
        try {
            DB::table(self::TABLE)->insert($row);
        } catch (UniqueConstraintViolationException) {
            $collision = DB::table(self::TABLE)->where('operation_key', $key)->lockForUpdate()->first();
            abort_if($collision !== null && (int) $collision->actor_id !== $actor->id, 404);
            throw new MobileProblem(409, 'reading_unavailable');
        }

        return $this->receipt((object) $row);
    }

    public function operation(User $actor, string $key): array
    {
        $saved = DB::table(self::TABLE)->where('operation_key', $key)->first();
        abort_if($saved === null, 404);
        $this->authorizeReceipt($actor, $saved);

        return $this->receipt($saved);
    }

    private function count(string $id, bool $lock = false): StockInventorySession
    {
        return StockInventorySession::query()->where('mode', StockInventorySession::MODE_BLIND)
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }

    private function authorizeScope(User $actor, StockInventorySession $count, bool $lock = false): void
    {
        $warehouseId = (int) ($count->scope_filters['warehouse_id'] ?? 0);
        $clientId = (int) $count->client_id;
        abort_unless($warehouseId > 0 && $this->access->allows($actor, $clientId, $warehouseId, lock: $lock), 404);
        if ($lock) {
            $client = Client::query()->whereKey($clientId)->where('active', true)->sharedLock()->first(['id']);
            $warehouse = Warehouse::query()->whereKey($warehouseId)->where('active', true)
                ->where(fn ($query) => $query->whereNull('client_id')->orWhere('client_id', $clientId))
                ->sharedLock()->first(['id']);
            abort_unless($client !== null && $warehouse !== null, 404);
        }
    }

    private function authorizeRound(User $actor, StockInventorySession $count, int $round): void
    {
        $assigned = $round === 1 ? $count->counter_id : $count->recounter_id;
        abort_unless((int) $assigned === $actor->id, 404);
    }

    private function authorizeReceipt(User $actor, stdClass $saved, bool $lock = false): void
    {
        abort_unless((int) $saved->actor_id === $actor->id, 404);
        $count = $this->count((string) $saved->count_id, lock: $lock);
        abort_unless((int) $count->client_id === (int) $saved->client_id
            && (int) ($count->scope_filters['warehouse_id'] ?? 0) === (int) $saved->warehouse_id, 404);
        $this->authorizeScope($actor, $count, lock: $lock);
        $this->authorizeRound($actor, $count, (int) $saved->round);
    }

    private function pending(StockInventorySession $count, StockInventoryCountLine $line, int $round, int $version): bool
    {
        return $count->isInProgress() && (int) $line->version === $version
            && $line->state === ($round === 1 ? 'first' : 'second');
    }

    private function receipt(stdClass $row): array
    {
        return [
            'operationKey' => $row->operation_key, 'countId' => (string) $row->count_id, 'lineId' => (string) $row->line_id,
            'round' => (int) $row->round, 'version' => (int) $row->version, 'state' => $row->state,
            'recordedAt' => CarbonImmutable::parse($row->completed_at, 'UTC')->toIso8601ZuluString(),
            'correlationId' => $row->correlation_id,
        ];
    }
}
