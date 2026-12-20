# OM-008 · Preparación del mantenimiento PHP · Hilo 7

## Punto de control

18/12/2026, Administración, TRABAJO. Orden `754cbcf4d4fa6361f7e0180378664231812eb971` y cierre OM-007 `8c38d809750933e4038cd4d0db2edd603308d982` cotejados. Rama `codex/ubika-om008-7-hilo7` en worktree independiente, con Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. Base documental `f1d3fac3c6a86c4130220b5268c4765dc7fe8b3f`. Frente a `48efe560152032b3756beb21cf685746c2fe5555` sólo difieren cuatro archivos documentales. Principal `39d4212` con pendientes ajenos preservados. CASA sin cotejo. GitHub main `997556d`. Se reutilizó el cotejo OM-007 de Forge `86145444` y PHP 8.4.28.

PHP CLI y FPM **8.4.29** arrancaron en la imagen oficial `docker.io/library/php:8.4.29-fpm`, digest `sha256:61fdc0a383c40c9b330460583ae64ef3d08c796a5fccdb2564be8da58f4e528b`, sin red. `php-fpm -t` validó la configuración de esa imagen. Preparación de la candidata y foco Laravel aislado en curso. [Imagen oficial](https://hub.docker.com/_/php) · [Aviso de Forge](https://laravel.com/forge/docs/knowledge-base/php-security-advisory-december-2026).

**Primera acción de relevo.** DEC-001, comprobar remoto y estado del worktree, conservar el principal y comprobar el corte activo sin repetir lecturas acreditadas. DEC-002, cotejar el registro de pruebas del laboratorio H7 y actualizar este expediente antes de publicar avances. IT debe aportar la evidencia de operador y recuperación descrita en el cierre OM-007.

## Expediente para IT y Hilo Maestro

**Mantenimiento productivo pendiente.** OM-008 canceló la implantación desasistida. La actualización PHP y el retorno requieren su propia ventana. La confirmación del proveedor, el operador titular y suplente, la vía alternativa y el punto restaurable siguen pendientes. Los accesos autorizados y el expediente de OM-007 acreditan la vista del sitio en Forge. No identifican una cuenta autorizada del proveedor VPS. La restauración del 11/12 corresponde al WMS de aquel día. [Cierre OM-007](https://github.com/maximoslu/WMS_LARAVEL/blob/8c38d809750933e4038cd4d0db2edd603308d982/docs/research/UBIKA_HILO_MAESTRO_OM007.md).

| Orden | Responsable | Evidencia y decisión |
| --- | --- | --- |
| 1. Acreditar canal de rescate | Custodio e IT | En el panel corporativo del VPS, vincular el recurso al servidor WMS mediante el identificador de inventario confirmado por el custodio. En **Acceso / Recovery Console**, registrar operador titular, suplente, fecha, vía independiente y resultado de la comprobación autorizada. Mantener las credenciales en el canal privado. |
| 2. Acreditar retorno | Custodio e IT | En **Snapshots / Backups**, registrar referencia no sensible, fecha, estado completado, cobertura de discos y volúmenes de ambos sitios, paquetes PHP y extensiones, configuración FPM y servicios persistentes. Identificar retención, acceso efectivo, procedimiento y evidencia de restauración aplicable. Una recuperación de disco que recupere datos antiguos exige una decisión específica para preservar y conciliar los datos vigentes. |
| 3. Cotejar base y exclusividad | Maestro, IT y Almacén | Registrar ventana específica, operador disponible y salud de ambos sitios con sus comprobaciones habituales. Cotejar release, CLI, FPM, paquetes y extensiones, espacio e inodos, worker, scheduler, cola y ausencia de trabajos o despliegues incompatibles. Validar que el gestor ofrece 8.4.29 y una revisión coherente de paquetes. |
| 4. Aplicar tras GO | Maestro e IT | Seguir el mecanismo gestionado de Forge de OM-004 para la rama PHP 8.4. Confirmar configuración y servicio FPM. Recargar sólo procesos persistentes necesarios cuando la cola lo permita. Registrar inicio, versión efectiva, comprobaciones y responsables. |
| 5. Comprobar y recuperar | Maestro e IT | Verificar HTTP y lectura autorizada en ambos sitios, worker y siguiente ejecución ordinaria del scheduler. Cotejar el mismo SHA WMS. Parar ante versión inesperada, error de FPM, fallo de un sitio, deterioro de cola/scheduler o el umbral de cinco minutos consecutivos de indisponibilidad no planificada definido en OM-004. Aplicar el retorno PHP acreditado y elevar a Dirección si sólo queda una revisión anterior afectada. |

Comprobaciones previstas para el operador en la ventana, sin ejecutar en este hilo. El origen y el nombre del servicio se cotejan con inventario antes de usarlos.

```sh
php8.4 -v
php8.4 -m
php-fpm8.4 -v
php-fpm8.4 -t
systemctl is-active php8.4-fpm
dpkg-query -W 'php8.4*'
apt-cache policy php8.4-cli php8.4-fpm php8.4-common
df -h
df -i
```

[Procedimiento OM-004](https://github.com/maximoslu/WMS_LARAVEL/blob/8c38d809750933e4038cd4d0db2edd603308d982/docs/research/UBIKA_HILO_MAESTRO_OM004.md#p0--ventana-separada-para-php-84) · [Procedimiento oficial Forge](https://laravel.com/forge/docs/knowledge-base/php-security-advisory-december-2026).

## Cierre de laboratorio · 18/12/2026, 22:17 Madrid

- Candidata `48efe560152032b3756beb21cf685746c2fe5555` reproducida desde su base documental mediante `git archive`. Composer instaló las versiones del lock y `composer check-platform-reqs` pasó en PHP 8.4.29. La imagen local añadió `pdo_mysql` y `zip` a la base oficial, con `pdo_sqlite` ya disponible. CLI y FPM acreditaron la versión exacta. La validación FPM cubre la sintaxis de la configuración del contenedor.
- Foco Laravel `NavigationRenderingTest|UbikaTodayDashboardTest` con **5 pruebas y 101 aserciones en SQLite** y **5 pruebas y 101 aserciones en MySQL 8.4.13**, puerto interno exclusivo 33817. La red MySQL era privada e interna, sin puerto publicado en el host, y el contenedor SQLite usó `--network none`. Se repitió el foco con un `.env` vacío y efímero dentro de cada contenedor tras advertencias de lectura en el primer pase. Ambos resultados finales pasaron con fallo habilitado ante advertencias y avisos. Pint conforme en los dos archivos de pruebas ejecutados. El diff de la rama contiene sólo este expediente.
- Se detuvo MySQL y se retiró la red propia. Imagen de laboratorio y registros detallados en `C:/Users/jorge/.codex/worktrees/ubika-om008-7-hilo7/laboratorio` disponibles para reproducción. El ensayo cubre compatibilidad focal de la candidata, no reproduce la configuración de los dos sitios, paquetes del VPS, pools FPM, worker ni scheduler de producción.
- **Pendiente para Maestro e IT.** La preparación queda documentada. La intervención requiere operador nominal, vía alternativa probada, punto restaurable aplicable a ambos sitios y PHP/FPM, y ventana específica. La primera comprobación desde CASA es cotejar esta rama con el expediente de IT tras identificar el checkout y preservar sus pendientes.
