<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class MobileSupervisorReturnAuthorizationAuditException extends RuntimeException
{
    /** @param list<string> $failedChecks */
    public function __construct(public readonly array $failedChecks, bool $arrival = false)
    {
        $action = $arrival ? 'llegada' : 'autorización';
        parent::__construct('Comprobaciones de '.$action.' de devolución fallidas ('.implode(', ', $failedChecks).').');
    }
}
