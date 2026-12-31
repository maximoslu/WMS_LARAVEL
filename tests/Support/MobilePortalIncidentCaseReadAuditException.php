<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class MobilePortalIncidentCaseReadAuditException extends RuntimeException
{
    public function __construct(array $failed)
    {
        parent::__construct('Auditoría de Atención sin conciliar: '.implode(', ', $failed));
    }
}
