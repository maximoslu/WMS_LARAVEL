<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class MobileReceiptTaskCreationAuditException extends RuntimeException
{
    public function __construct(array $failed)
    {
        parent::__construct('Comprobación documental sin conciliar: '.implode(', ', $failed));
    }
}
