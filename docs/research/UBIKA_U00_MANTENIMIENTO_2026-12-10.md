# U00-I02–I05 · Mantenimiento previo a U01

Fecha de cierre técnico: 10 de diciembre de 2026. Trabajo iniciado el 9 de diciembre.

## Alcance y protección del trabajo pendiente

Mantenimiento de seguridad y comprobaciones operativas del WMS. No se implementa U01 ni se cambian reglas de inventario, permisos, esquema de datos o pantallas. Los cambios de aplicación se publican mediante GitHub → Forge; el parche del runtime se aplica mediante la función oficial de Forge.

**Relevo CASA / TRABAJO.** Revisar el último informe de Administración y Almacén, identificar carpeta y rama, actualizar las referencias de GitHub y cotejar el commit compartido con Forge antes de modificar archivos. Conservar los cambios locales y aislar el trabajo sobre la base correcta. CASA sigue sin comprobar. En TRABAJO quedaron seis archivos de correo y pruebas al margen de esta entrega.

## U00-I02 · PHP

- [x] Versión inicial comprobada: PHP CLI 8.4.27; Forge también mostraba 8.4.27 y el aviso de vulnerabilidad.
- [x] Actualización oficial `Runtime → PHP → Update PHP 8.4`: instalada 8.4.28, sin cambiar de rama principal.
- [x] Forge muestra **PHP 8.4.28 · Site default · CLI default · Installed**, sin el aviso anterior.
- [x] Paquetes `php8.4-cli`, `php8.4-common` y `php8.4-fpm`: `8.4.28-3+debsuryorg24.04.1+1`, según [comando 15265162](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15265162).
- [x] El log de actualización acredita instalación de FPM y reinicios de servicios, incluido Nginx; el despliegue de la aplicación vuelve a emitir la señal de reinicio de workers.

La referencia oficial establece 8.4.28 como parche para la rama 8.4 y advierte del reinicio de PHP-FPM: [aviso de Forge](https://laravel.com/forge/docs/knowledge-base/php-security-advisory-november-2026). La comprobación directa `php-fpm8.4 -v` no dio salida visible en Forge; la evidencia de FPM procede del gestor de paquetes, del log de instalación y del funcionamiento web. No se deduce una versión de un comando sin salida.

## U00-I03 · Dependencias y regresión

Actualización acotada mediante los lockfiles, conservando las restricciones de composer.json y package.json. No se usa `audit fix --force`.

| Paquete | Antes | Después |
|---|---|---|
| laravel/framework | 12.61.1 | 12.76.0 |
| league/commonmark | 2.9.0 | 2.10.11 |
| league/flysystem | 3.34.0 | 3.36.0 |
| symfony/http-foundation, http-kernel | 7.4.13 | 7.4.25 |
| symfony/mailer | 7.4.12 | 7.4.24 |
| symfony/mime, routing | 7.4.13 | 7.4.24 |
| symfony/yaml | 8.1.0 | 8.1.13 |
| nesbot/carbon | 3.11.4 | 3.15.2 |
| axios | 1.17.0 | 1.22.0 |
| concurrently | 9.2.1 | 9.2.5 |
| vite | 7.3.5 | 7.3.8 |

También se actualizan las dependencias transitivas afectadas de npm. Carbon requiere `symfony/polyfill-time 1.42.0`.

La auditoría inicial pasó de 48 avisos PHP y 10 paquetes npm afectados a cero. Al retomar el 10/12, Composer incorporaba dos avisos de Carbon actualizados ese día; se añadió el parche 3.15.2 antes del cierre: [formatos de fecha](https://github.com/advisories/GHSA-2v85-79j8-g549) y [duraciones](https://github.com/advisories/GHSA-5m4p-gmwq-gpww). En el código inspeccionado, las dos llamadas a `isoFormat` usan formatos constantes; no se encontró `CarbonInterval::fromString` en aplicación, vistas o tests. Esto no sustituye la actualización.

| Comprobación | Resultado |
|---|---|
| Suite completa con Carbon corregido | 1.050 tests, 6.851 assertions, OK |
| Regresión MySQL final | 267 tests, 1.412 assertions, OK |
| Concurrencia final | 10 tests, 91 assertions, OK |
| Diagnóstico nuevo sobre SQLite y MySQL | 3 tests, 27 assertions en cada motor, OK |
| Build | Vite 7.3.8, OK; también compilado en Forge |
| Composer validate / requisitos de plataforma / Pint focalizado | OK |
| Composer audit --locked / npm audit | Cero avisos tras los parches, en la fecha comprobada |

Docker Desktop estaba detenido al retomar el 10/12. El guardián de aislamiento abortó antes de tocar la base; se arrancó Docker y únicamente el contenedor existente etiquetado `ubika-u00`, limitado a la interfaz local. Los scripts requieren PowerShell 7 para conservar correctamente los argumentos de Docker. Los datos de pruebas son ficticios y la base de regresión es `wms_ubika_u00_tests`.

## U00-I05 · Diagnóstico legible de producción

Se incorpora `php8.4 artisan wms:maintenance:status`, un comando exclusivamente de consulta. No tiene ruta web, no genera copias, no ejecuta migraciones ni reintenta trabajos. Devuelve versiones, migraciones pendientes, contadores de colas y metadatos de las últimas exportaciones. Omite claves, credenciales, payloads, errores privados y rutas de los archivos. Si falla una consulta devuelve código de error y un mensaje sin secretos.

El [comando 15265143](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15265143), ejecutado tras desplegarlo, devolvió:

- `checks_completed=true`; PHP 8.4.28; Laravel 12.76.0; MySQL 8.4.9.
- Entorno `production`, debug desactivado, mantenimiento desactivado.
- 75 migraciones aplicadas, ninguna pendiente.
- Cola `database`: 0 trabajos pendientes y 0 fallidos.
- Copia diaria de base de datos ID 591, finalizada el **10/12/2026 a las 02:30:05 UTC (03:30:05 Madrid)**; 932.525 bytes, archivo existente, formato `json.gz`, campos sensibles saneados y `.env` excluido.
- No hay exportación `full-system` registrada. `allow_sensitive_database_dump=false`.

Los datos son una fotografía del instante de consulta. El comando distingue el último intento del último éxito y no presenta la existencia de un archivo como una restauración verificada.

## U00-I04 · Recuperación integral

- [x] Revisada la exportación diaria real y comprobada su existencia mediante la aplicación.
- [x] Revisada la configuración de copias de Forge: la función está bloqueada por el plan contratado; no se ha ampliado la suscripción.
- [x] Confirmada la limitación del backup de aplicación: el JSON elimina secretos y no incluye configuración ni documentos; no acredita recuperación integral.
- [x] Dump completo, documentos privados/públicos y configuración/APP_KEY obtenidos el 11/12, fuera de Git.
- [x] Copia cifrada externa al VPS, hash y contenido autenticado verificados el 11/12.
- [x] Laboratorio LUKS2 cifrado y sin red preparado, validado y cerrado el 11/12.
- [x] Copia real restaurada: tablas, recuentos, relaciones, adjuntos, APP_KEY y autenticación/HTTP comprobados.
- [x] Confirmación de custodia de recuperación independiente del PC.

**U00 cerrada el 12/12/2026.** Copia integral cifrada y restauración aislada verificadas. El 12/12/2026 a las 19:59:43 de Madrid se verificó la coincidencia de la clave y el responsable confirmó su custodia independiente del PC. Publicaciones documentales verificadas el 12/12 en GitHub y Forge, `483c0ff` en `85595951` y `b1afb6e` en `85596098`. Revisión 3.2 publicada en `dfbd80b`, Forge `85615858` verificado. El informe de relevo identifica el commit de esta revisión y su despliegue. [Evidencias de restauración](UBIKA_U00_I04_RESTAURACION_2026-12-11.md).

No repetir la restauración, la pausa de producción ni el alta de SSH para este cierre.

El ensayo real complementa el piloto ficticio de U00. U01 no se inicia.

## Publicación y comprobación de producción

- Primera publicación: `ce3ba22cb5e3eb04ec657d818b0f001ad88a1032`, [Forge 85347437](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85347437), **Deployed** con SHA coincidente. Log terminado en `Deployment complete`, `Nothing to migrate`, build correcto y reinicio de workers.
- Parche final de Carbon: `3bf5987748bd8052c6c8da9b9290a47a4300b75f`, [Forge 85347920](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85347920), **Deployed** con SHA coincidente, log completo, build correcto, ninguna migración pendiente y señal de reinicio de workers.
- Diagnóstico posterior: [comando 15265348](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15265348), `checks_completed=true`, mismas versiones, 75 migraciones y cero trabajos pendientes/fallidos. Forge mostró inicialmente archivo de salida ausente, pero la salida final sí quedó disponible; no confundir ese estado transitorio con el resultado del comando.
- Acceso a `https://wms.maximosl.com/login` recargado tras el último parche, formulario correcto y consola sin errores. Worker con indicador verde y scheduler **Installed**. Sin operaciones reales de negocio como prueba.
- El 10/12 se cerraron U00-I02, I03 e I05. Para el estado posterior de I04, ver el apartado de recuperación.

Las comprobaciones de producción evitan movimientos de mercancía y comunicaciones reales de prueba.

Evidencias operativas conservadas de forma privada fuera de Git.

### Evidencias de la publicación del 12/12/2026

- GitHub `main` y [Forge 85595951](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85595951) coincidieron en `483c0ff`. Los ocho documentos de U00 se publicaron sin cambios de código ni de esquema. Compilación y activación terminadas, sin migraciones pendientes y con señal de reinicio de la cola.
- [Diagnóstico 15363540](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15363540) a las 12:06 de Madrid. Producción sin mantenimiento ni depuración, PHP 8.4.28, Laravel 12.76.0 y MySQL 8.4.9. Se contaron 75 migraciones aplicadas, 0 pendientes, 0 trabajos en cola y 0 fallidos. Exportación diaria saneada completada el 12/12 a las 02:30 UTC, archivo presente. La copia integral del 11/12 es independiente de esta exportación.
- Worker activo y programador instalado cada minuto. El [calendario 15363562](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15363562) confirmó las cinco tareas de alertas, instantáneas de stock, copia diaria y las dos limpiezas. El listado permite comprobar la programación, sin acreditar todas las ejecuciones pasadas.
- Formulario de acceso y página de salud disponibles. No se inició una sesión de negocio ni se ejecutaron tareas manualmente. Se cotejaron las 91 tareas, los 16 criterios de cierre y los 18 casos de aceptación. Las series de pruebas de software indicadas arriba corresponden a las fechas originales.

## Validación de cierre del 12/12/2026

El 12/12/2026 Jorge confirmó que comprobó personalmente el acceso a la copia de la clave desde otro dispositivo, sin depender de TRABAJO. La coincidencia se comprobó localmente a las 19:59:43 de Madrid. La prueba en el otro dispositivo está acreditada por su declaración.

La revisión 3.2 quedó publicada en `dfbd80b`, Forge `85615858` **Deployed**. El diagnóstico `15374896` de las 20:09 de Madrid confirmó 75 migraciones aplicadas, ninguna pendiente y cero trabajos pendientes o fallidos. El calendario `15374903` mostró las cinco tareas previstas. El 12/12 se ejecutaron en el entorno aislado de TRABAJO la suite general con SQLite en memoria (1.050 pruebas superadas y 6.851 comprobaciones en 115,25 s) y el build de Vite (64 módulos, 7,68 s).

## Continuidad

> Al cambiar entre CASA y TRABAJO, comprobar el estado local, actualizar las referencias de GitHub y cotejar el último commit compartido con Forge. Conservar los cambios pendientes. U01 solo se inicia por petición expresa de Jorge en otro chat.
