<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class MobileReceiptQuarantineReleaseAuditException extends RuntimeException
{
    /** @param list<string> $failedChecks */
    public function __construct(public readonly array $failedChecks)
    {
        parent::__construct('Comprobaciones de liberación de retención fallidas ('.implode(', ', $failedChecks).').');
    }
}
