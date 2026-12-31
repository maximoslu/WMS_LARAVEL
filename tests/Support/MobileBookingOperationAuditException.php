<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class MobileBookingOperationAuditException extends RuntimeException
{
    /** @param list<string> $failedChecks */
    public function __construct(public readonly array $failedChecks)
    {
        parent::__construct('Fallaron comprobaciones de citas operativas: '.implode(', ', $failedChecks));
    }
}
