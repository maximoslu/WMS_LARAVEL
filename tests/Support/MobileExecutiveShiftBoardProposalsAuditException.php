<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class MobileExecutiveShiftBoardProposalsAuditException extends RuntimeException
{
    public function __construct(array $failed)
    {
        parent::__construct('Propuestas del turno sin conciliar: '.implode(', ', $failed));
    }
}
