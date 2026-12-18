# MAXIMO WMS · Hilo Maestro · OM-004

## Punto de control

18/12/2026, Administración, TRABAJO. [Orden OM-004 cotejada en GitHub](https://github.com/maximoslu/WMS_LARAVEL/blob/32702e89418fc133cedfabf4c45dc1625898cc22/docs/research/ORDEN_DIRECCION_OM004.md). Base exacta `3bae75a89ecb1d732ab579ba752afe0934423f21`, con `d655ea28` y `0541d9c` como ancestros. La rama de Dirección contiene sólo la orden. Noveno corte `codex/ubika-om004-corte9-hilo-maestro`, worktree `C:/Users/jorge/.codex/worktrees/ubika-om004-corte9-hilo-maestro/WMS_LARAVEL` con Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. Principal `39d4212` con seis cambios versionados y 3.865 archivos ajenos sin seguimiento. CASA no es accesible. Chrome Administración, distintivo Trabajo. GitHub main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6` y Forge `86145444` **Deployed** cotejados directamente. [OM-003](UBIKA_HILO_MAESTRO_OM003.md) · [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86145444)

## P0 · Ventana separada para PHP 8.4

**Decisión de Jorge.** Autorizó reservar el **18/12/2026 de 20:30 a 21:15 Madrid** para parchear PHP 8.4 en los dos sitios y realizar las recargas estrictamente necesarias de FPM y del worker. **Ejecución condicionada.** Sigue pendiente que Almacén confirme baja actividad y ausencia de trabajos incompatibles y que IT acredite operador, acceso de recuperación y referencia de un resguardo restaurable para ambos sitios. La ejecución se mantiene bloqueada hasta comprobar estos puntos y abrir la franja. Reservar 45 minutos de agenda, con **cinco minutos consecutivos de indisponibilidad no planificada** como umbral propuesto para activar recuperación. El intervalo de 45 minutos no se toma como predicción de caída. [Inventario OM-003](UBIKA_HILO_MAESTRO_OM003.md#p0--php-afectado-y-parche-disponible) · [Aviso oficial de Forge](https://laravel.com/forge/docs/knowledge-base/php-security-advisory-december-2026)

Con main y Forge sin deriva se reutiliza el inventario de OM-003. PHP 8.4.28 CLI/FPM con candidato 8.4.29, dos sitios sobre FPM 8.4, worker y scheduler con php8.4. La actualización incluye las extensiones PHP 8.4 instaladas para mantener revisiones coherentes. Node 22.22.3 queda fuera de CVE-2026-143945. El parche no cambia Node, el SHA de WMS, la base ni los permisos. [Diagnóstico previo](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15673801) · [Aviso oficial de Node.js](https://nodejs.org/en/blog/vulnerability/december-2026-json-parse-vulnerability)

| Orden | Responsable | Marcar conforme antes de avanzar |
| --- | --- | --- |
| 1 · Abrir ventana | Jorge e IT, con Almacén | Registrar autorización, operador, suplente, verificador de cada sitio y responsable de parar. Almacén confirma baja actividad y ausencia de trabajos incompatibles. Comprobar que nadie está desplegando ni manteniendo paquetes. |
| 2 · Preparar recuperación | IT | Comprobar acceso de recuperación por el canal corporativo desde una segunda sesión autorizada. Identificar referencia, fecha, cobertura y procedimiento de retorno del resguardo de servidor, paquetes, extensiones y configuración. Verificar que el operador puede usarlo y que la recuperación contempla los datos vigentes de ambos sitios. Una instantánea que sobrescriba datos requiere decisión de recuperación separada. |
| 3 · Registrar base | IT y Administración | Confirmar los dos sitios en Forge y sus comprobaciones esperadas. Registrar release/HTTP, FPM y PHP CLI, paquetes/extensiones en uso, worker y scheduler, cola pendiente/activa/fallida, espacio e inodos y errores recientes. Confirmar procedencia firmada del candidato y coherencia de la rama. Si hay tarea crítica en ejecución o bloqueo de APT, aplazar. |
| 4 · Aplicar en ventana | IT | Usar el mecanismo gestionado de Forge para actualizar la rama PHP 8.4 tras verificar el alcance mostrado y el objetivo 8.4.29. Registrar inicio y salida. Confirmar configuración de FPM antes de devolver tráfico. Si el mecanismo ya recargó FPM y está operativo, evitar recargas redundantes. Recargar ordenadamente sólo el worker PHP persistente cuando pueda terminar su trabajo actual. Inspeccionar qué tipo de scheduler existe y verificar la siguiente ejecución ordinaria. |
| 5 · Verificar y cerrar | IT y Administración | Confirmar CLI/FPM corregidos y activos y PHP/extensiones coherentes. Verificar `/up` 200, login y lectura protegida WMS con los permisos habituales, y salud y lectura esperada del segundo sitio. Verificar nuevo proceso del worker con php8.4 y avance normal de cola, scheduler y logs, sin crear pedidos ni operaciones ficticias en producción. Cotejar SHA y Forge sin cambio. Registrar tiempos, resultados y responsables. |
| 6 · Parar y recuperar | Responsable de guardia | Detener ante candidato inesperado, fallo FPM, caída de un sitio, deterioro de cola o scheduler, error repetido o cinco minutos consecutivos de indisponibilidad. Preservar trabajos y evidencias. Recuperar primero servicio/configuración de PHP con runtime corregido usando el punto acreditado. Si la única recuperación exige volver al runtime afectado, elevar a Dirección y mantener la exposición controlada hasta su decisión. |

**U00 integral · precondiciones independientes.** La última restauración real acreditada es del 11/12. OM-002 acreditó SQL y discos privado/público en una instancia sintética. El destino propuesto es la carpeta corporativa restringida `MAXIMO_WMS_BACKUPS` en Google Drive. Siguen pendientes del expediente:

| Responsable | Evidencia mínima |
| --- | --- |
| Administración y propietario del almacenamiento | Carpeta privada identificada, sin enlaces públicos, grupo mínimo de lectura/escritura confirmado y espacio efectivo para la retención aprobada de 14 diarias, 8 semanales y 6 mensuales. Dimensionar desde metadatos agregados autorizados de BD y ambos discos, con margen para generación y transferencia. Los 37 GiB del filesystem de la aplicación no acreditan esta cuota. |
| Jorge, custodio independiente | Disponibilidad de la clave por canal privado, segunda vía de recuperación operativa y apertura de muestra ficticia cifrada al destinatario aprobado. Registrar resultado y huella pública o referencia interna, sin clave privada ni frase de paso. |
| Administración e IT | Acceso temporal limitado con operador y caducidad aprobados para la extracción real. Acreditar recinto de TRABAJO con almacenamiento cifrado, espacio y aislamiento, sin correo, webhooks ni ruta de escritura hacia producción. Confirmar procedimiento, comprobantes agregados, eliminación controlada y ventana propia. |
| Dirección y Almacén | Autorizar específicamente copia real y ensayo de restauración. Publicación WMS requiere copia actual y restauración integral acreditadas, aceptación aplicable y autorización de promoción. |

No se actualizó PHP ni se inició copia, acceso temporal, pausa, piloto, main o despliegue. [Procedimiento U00 sintético](UBIKA_OM002_U00_TECNICA_HILO4.md) · [Restauración real del 11/12](UBIKA_U00_I04_RESTAURACION_2026-12-11.md)

## Coordinación funcional

Los cinco turnos están en marcha sobre la misma base, cada uno en su worktree y MySQL de loopback. Hilo 7 permanece reservado.

| Hilo | Encargo | Rama | Turno | Puerto |
| --- | --- | --- | --- | --- |
| 1 | Excepciones de pedidos/preparación | `codex/ubika-om004-excepciones-pedidos-hilo1` | `01a28a37-1359-7c72-9522-19de42085ae6` | 33771 |
| 2 | Incidencias económicas | `codex/ubika-om004-incidencias-economia-hilo2` | `01a28a37-1499-7700-b6f2-7548085c80aa` | 33772 |
| 4 | P0 y portabilidad por titular | `codex/ubika-om004-tecnica-portabilidad-hilo4` | `01a28a37-11f6-7743-8ef8-9888b4f290af` | 33774 |
| 5 | Bandeja de Almacén/PDA | `codex/ubika-om004-bandeja-almacen-hilo5` | `01a28a37-172c-73d2-9f5c-606a670a2996` | 33775 |
| 6 | Resumen de configuración y seguimiento | `codex/ubika-om004-configuracion-clientes-hilo6` | `01a28a37-15e7-7763-8584-cd0cdf65e070` | 33776 |

Operación y Almacén reutilizan los estados nativos y el identificador de tarea con URL autorizada. Las bandejas son de lectura. Administración conserva las puertas nativas y los perfiles tradicionales. Economía separa estimación de importes acreditados. Portabilidad sintética usa ámbitos de titular y no comparte datos de terceros. Maestro integra rutas y navegación, verifica diffs, focos, suite, build y compatibilidad y consolida maestro de 91 tareas sin cambiar estados por mejoras adicionales.
