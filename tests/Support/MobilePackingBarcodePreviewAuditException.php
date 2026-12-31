<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class MobilePackingBarcodePreviewAuditException extends RuntimeException
{
    public function __construct(array $failed)
    {
        parent::__construct('Previsualización de bultos sin conciliar: '.implode(', ', $failed));
    }
}
