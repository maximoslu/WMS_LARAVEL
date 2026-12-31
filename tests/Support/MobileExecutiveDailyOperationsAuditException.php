<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class MobileExecutiveDailyOperationsAuditException extends RuntimeException
{
    public function __construct(array $failed)
    {
        parent::__construct('Operaciones diarias sin conciliar: '.implode(', ', $failed));
    }
}
