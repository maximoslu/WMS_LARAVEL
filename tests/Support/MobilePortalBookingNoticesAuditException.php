<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class MobilePortalBookingNoticesAuditException extends RuntimeException
{
    public function __construct(array $failed)
    {
        parent::__construct('Avisos sintéticos de Agenda sin conciliar: '.implode(', ', $failed));
    }
}
