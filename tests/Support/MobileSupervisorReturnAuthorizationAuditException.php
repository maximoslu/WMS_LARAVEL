<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class MobileSupervisorReturnAuthorizationAuditException extends RuntimeException
{
    /** @param list<string> $failedChecks */
    public function __construct(public readonly array $failedChecks, string $action)
    {
        $name = match ($action) {
            'authorize' => 'autorización',
            'decline' => 'denegación de solicitud',
            'arrive' => 'llegada',
            'receive' => 'registro de unidades',
            'inspect' => 'inspección',
            'inspect_evidence' => 'inspección con evidencia',
            'evidence_read' => 'lectura de evidencia privada',
            'reinspect' => 'reinspección de retención con evidencia',
            'client_decision' => 'decisión del titular',
            'decide' => 'reincorporación',
            'close' => 'cierre',
            'reject' => 'rechazo administrativo',
            'hold' => 'retención en cuarentena',
            'release_hold' => 'liberación de devolución retenida',
        };
        parent::__construct('Comprobaciones de '.$name.' de devolución fallidas ('.implode(', ', $failedChecks).').');
    }
}
