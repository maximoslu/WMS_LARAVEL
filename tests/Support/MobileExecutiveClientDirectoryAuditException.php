<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class MobileExecutiveClientDirectoryAuditException extends RuntimeException
{
    public function __construct(array $failed)
    {
        parent::__construct('Directorio sintético sin conciliar: '.implode(', ', $failed));
    }
}
