# OM-006 · Recuperación U00 y seguridad de la candidata · Hilo 4

18/12/2026 · Administración · TRABAJO. Base `723d6a338a0693fd606165036bc1adc8f742c376` del décimo corte. Código funcional `0f714d0c53019659727eaf2f6513cf4d55c8a9a1`; `bff745ff` añade el ajuste de prueba del buscador. Rama exclusiva `codex/ubika-om006-u00-seguridad-release-hilo4`, Git común de `C:/DEV/WMS_LARAVEL_PORTATIL`. GitHub main `997556d` confirmado. Forge `86145444` Deployed según el cotejo del Hilo Maestro en Administración/Trabajo. Checkout principal `39d4212` con 6 cambios versionados y 3.865 entradas ajenas sin seguimiento preservadas. CASA sin verificación directa.

## Decisión pendiente

**U00 real, NO GO hasta acreditación y autorización independiente.** Dirección fija ventana y alcance para la copia actual del WMS y su restauración en recinto cifrado. IT designa operadores, Administración acredita destino y cuota, y el custodio verifica recuperación de la clave por su vía independiente. El acta de restauración conforme habilita elevar una decisión de promoción posterior. El parche PHP de ambos sitios permanece en H7/IT y Hilo Maestro, con su ventana y requisitos propios. La copia WMS del 11/12 cubrió el WMS. Por sí sola no acredita un retorno de ambos sitios y PHP/FPM.

| Control U00 | Evidencia previa | Evidencia pendiente y responsable |
| --- | --- | --- |
| Método y punto de recuperación | 11/12. age, SHA-256, 46 tablas / 20.257 filas, 233 documentos, 79 relaciones sin huérfanos. Pausa 70 s e importación 7 s en aquella muestra. OM-002 restauró 128 migraciones, SQL y ambos discos sin red. | IT confirma SHA de origen, versiones efectivas, tablas y motores agregados, objetos especiales, escritores y discos incluidos en el corte actual. |
| Custodia | El 12/12 Jorge confirmó una vía independiente y se cotejó la huella del paquete. | Custodio identifica destinatario y coteja recuperación desde el segundo dispositivo mediante muestra ficticia, sin mostrar identidad privada, claves ni frases de paso. |
| Destino y retención | Destino corporativo restringido y retención propuestos en OM-004. Los 37 GiB del filesystem de la release corresponden a otra medición. | Administración y titular del almacenamiento acreditan ACL de lectura/escritura, enlaces públicos deshabilitados, cuota y crecimiento, además de retención aprobada de 14 diarias, 8 semanales y 6 mensuales. |
| Recinto y acceso | WSL2/LUKS2 cifrado y cerrado tras la restauración anterior. Acceso temporal del 11/12 revocado. | IT acredita montaje dedicado cifrado con espacio/inodos, aislamiento efectivo y operador nominal con acceso mínimo, caducidad y medio de retirada probado. |
| Momento consistente | Expediente previo documenta precopia, drenaje y reapertura del WMS. | IT y Almacén identifican web, workers, scheduler, importaciones y escritores externos; acuerdan ventana y límite de pausa, vigilancia independiente y medida de reapertura. |

[Copia real del 11/12](UBIKA_U00_I04_COPIA_REAL_2026-12-11.md) · [Restauración real del 11/12](UBIKA_U00_I04_RESTAURACION_2026-12-11.md) · [Recuperación sintética OM-002](UBIKA_OM002_U00_TECNICA_HILO4.md) · [U00 y controles P0 en OM-004](UBIKA_HILO_MAESTRO_OM004.md#p0--ventana-separada-para-php-84)

## Aviso de promoción · Dependencias

Composer 2.11.4 verificado por SHA-256, `composer audit --locked` con configuración desechable y sin plugins, scripts ni instalación. Packagist informó **40 avisos en 12 paquetes**. De ellos, 39 en 11 paquetes de ejecución y uno en Pint de desarrollo. Comprobar como prioridad los ocho avisos altos en `guzzlehttp/guzzle`, `symfony/http-foundation`, `symfony/http-kernel` y `symfony/mime`. El comparativo del lock confirma que estas versiones ya figuran en main. El hallazgo acredita versiones marcadas por el registro; quedan por acreditar versión efectiva, alcance de cada aviso y resolución de actualización. npm informó 0 avisos en su auditoría del lock. [Descargas y huellas de Composer](https://getcomposer.org/download/) · [Registro de avisos de Packagist](https://packagist.org/apidoc#list-security-advisories)

**NO GO de promoción.** Hilo Maestro y el propietario de dependencias deben acordar el delta y su foco de regresión o documentar la resolución de aplicabilidad. El lock de release y el entorno de despliegue no han cambiado en este hilo. El parche PHP de P0 conserva su propia autorización y controles.

**Continuación DEC-001/002/003.** Recuperar este punto en worktree exclusivo y cotejar código, ajenos, main y Forge por relevo. Completar comandos y superficie de release en este expediente. Conservar código y pruebas si la revisión no acredita una regresión. Ninguna orden de ejecución real con este documento.
