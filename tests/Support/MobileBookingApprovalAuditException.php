<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class MobileBookingApprovalAuditException extends RuntimeException
{
    /** @param list<string> $failedChecks */
    public function __construct(public readonly array $failedChecks, string $decision = 'approval')
    {
        $action = match ($decision) {
            'cancellation' => 'cancelación',
            'rejection' => 'rechazo',
            default => 'aprobación',
        };
        parent::__construct('Comprobaciones de '.$action.' de Agenda fallidas ('.implode(', ', $failedChecks).').');
    }
}
