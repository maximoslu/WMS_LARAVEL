# U04.2 · Asignación exclusiva y recuperación de tareas

## Control 1 · 15/12/2026 17:32 Madrid · Administración / TRABAJO

DEC-001 completada. TRABAJO C:/DEV/WMS_LARAVEL_PORTATIL en 39d4212 con seis cambios versionados y archivos sin seguimiento preservados. CASA no accesible. Cierre U04.1 publicado en 613b1e9. Base y release cotejadas en 8ab542f y Forge 85864844. Se abre codex/ubika-u04-2 desde main vigente. Avance formal 21/91.

DEC-002. Se publica este control antes de implementar. Primera acción exacta: integrar una asignación con caducidad y vínculo a sesión en la misma transacción del motor existente. Probar recuperación, expedientes físicos inciertos y concurrencia MySQL. Usar TI-AUTOMOTIVE en documentación nueva. Pilotos sin habilitar. U04.3 fuera de alcance.

## Control 2 · 15/12/2026 17:40 Madrid · Candidata antes de suites

La asignación se persiste en la misma fila de la tarea, con una generación, una huella de la sesión autenticada y su vencimiento. El bloqueo de la fila precede al cambio de propietario, la renovación y la ejecución. Los reintentos consultan el recibo de U04.1. La recuperación de un paso físico incierto exige comprobante vigente o resolución explícita y motivada de Administración después de verificar que el origen no contiene evidencia de ejecución.

Prueba focalizada SQLite inicial 15 / 334. MySQL 8.4 aislado en localhost 33325: aplicado sobre 8ab542f, rollback vacío y reaplicación del cambio aditivo correctos. Pendientes carreras multiproceso, regresiones completas, Vite y verificación productiva. Avance formal 21/91.
