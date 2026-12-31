<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class MobileSupervisorTaskAssignmentAuditException extends RuntimeException
{
    /** @param list<string> $failedChecks */
    public function __construct(public readonly array $failedChecks, bool $reassignment = false)
    {
        $action = $reassignment ? 'reasignación' : 'asignación';
        parent::__construct('Comprobaciones de '.$action.' supervisora fallidas ('.implode(', ', $failedChecks).').');
    }
}
