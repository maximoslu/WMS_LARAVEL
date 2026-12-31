<?php

namespace App\Services\Mobile;

use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\Role;
use App\Models\User;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

final class MobileReceiptCheckHistory
{
    public const CAPABILITY = 'tasks.receipt-check.history.read';

    public const MAX_PAGE = 1000;

    private const EVENTS = [
        'create', 'assign', 'acquire', 'start', 'resume', 'pause', 'incident',
        'resolve', 'release', 'reassign', 'start_step', 'confirm_step', 'close',
    ];

    private const STATES = [
        OperationalTask::PENDING, OperationalTask::IN_PROGRESS, OperationalTask::PAUSED,
        OperationalTask::INCIDENT, OperationalTask::CLOSED,
    ];

    public function __construct(private readonly MobileDocumentaryReceiptCheck $checks) {}

    public static function enabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.receipt_check_history') === true;
    }

    public static function allowsActor(User $actor): bool
    {
        return $actor->hasRole(Role::ALMACEN) || $actor->hasRole(Role::ADMINISTRACION);
    }

    public function page(User $actor, int $taskId, int $page, int $limit): array
    {
        return DB::transaction(function () use ($actor, $taskId, $page, $limit): array {
            $task = $this->checks->visibleTask($actor, $taskId);
            $events = $task->events()->orderBy('id')->simplePaginate(
                $limit, ['id', 'action', 'new_status', 'result', 'created_at'], page: $page,
            );

            return [
                'taskId' => (string) $task->id, 'clientId' => (string) $task->client_id, 'warehouseId' => (string) $task->warehouse_id,
                'items' => $events->getCollection()->map($this->project(...))->filter()->values()->all(),
                'page' => $page, 'nextPage' => $page < self::MAX_PAGE && $events->hasMorePages() ? $page + 1 : null,
            ];
        });
    }

    private function project(OperationalTaskEvent $record): ?array
    {
        $rawDate = $record->getRawOriginal('created_at');
        if (! is_string($rawDate) || preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/', $rawDate) !== 1) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $rawDate, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d H:i:s') !== $rawDate) {
            return null;
        }

        $result = $record->result;
        $version = $result['version'] ?? null;
        $recognized = in_array($record->action, self::EVENTS, true) && in_array($record->new_status, self::STATES, true)
            && ($result['status'] ?? null) === $record->new_status && is_int($version) && $version >= 1 && $version <= 4294967295;

        return [
            'event' => $recognized ? $record->action : 'unknown',
            'taskStatus' => $recognized ? $record->new_status : null,
            'version' => $recognized ? $version : null,
            'recordedAt' => $date->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
