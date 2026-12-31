<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class MobileBookingApprovalAuditException extends RuntimeException
{
    /** @param list<string> $failedChecks */
    public function __construct(public readonly array $failedChecks)
    {
        parent::__construct('Comprobaciones de aprobación de Agenda fallidas ('.implode(', ', $failedChecks).').');
    }
}
