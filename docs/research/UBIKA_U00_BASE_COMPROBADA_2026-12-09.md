# U00 · Base comprobada de MAXIMO WMS

Fecha: 9 de diciembre de 2026. Entrega: U00 del [plan Ubika](UBIKA_WMS_PLAN_EJECUCION_2026-12-09.md).

## Resultado y límites

Completadas las comprobaciones y la definición de U00. La base funcional publicada pasa la suite completa, las regresiones seleccionadas con MySQL y las carreras existentes de inventario/importación/notificaciones. Se ha preparado un entorno sintético y ensayado su recuperación. Esta entrega contiene documentación, memoria y soporte de pruebas; no cambia controladores, servicios productivos, rutas, vistas, dependencias ni migraciones.

U00 **no equivale a certificar ausencia de vulnerabilidades ni a haber recuperado una copia real de producción**. Hay incidencias previas de mantenimiento registradas abajo. Deben atenderse antes de desplegar mejoras funcionales de U01. El alcance operativo de U01–U15 sigue pendiente.

## U00.1 · Versiones e aislamiento

| Elemento | Evidencia al iniciar U00 |
|---|---|
| Carpeta original | `C:/DEV/WMS_LARAVEL_PORTATIL`, rama `main`, commit `39d4212` |
| GitHub | `maximoslu/WMS_LARAVEL`, `main`, `c8f10b0d586a7774d48e8145b07ae5df609e76d0` |
| Forge | Sitio `3225771`, deployment `84592369`, estado **Deployed**, mismo SHA completo que GitHub |
| Flujo productivo | Push de `main` → Forge; releases sin parada y almacenamiento compartido según el log observado |
| Diferencia local/remota | Cuatro commits: entradas idempotentes, matriz CHI y reparto de palés, más sus registros documentales |
| Rama de U00 | `codex/ubika-u00`, creada desde `origin/main`, sin integrar cambios locales ajenos |
| Checkout de U00 | `C:/Users/jorge/.codex/worktrees/ubika-u00/WMS_LARAVEL` |
| Runtime local de prueba | PHP 8.4.22; Laravel 12.61.1; PHPUnit 11.5.55; MySQL 8.4.13 |

Cambios anteriores preservados en la carpeta original: `BrevoMailService.php`, `NotificationDeliveryService.php`, `GoodsDispatchManagementTest.php`, `MerchandiseRequestNotificationTest.php`; nuevos `BrevoNotificationMailService.php` y su test; `.claude/` y `tmp/`. La documentación del estudio/plan también estaba sin publicar. No se hizo stash, reset ni descarte de ese trabajo.

Evidencia remota: [commit base](https://github.com/maximoslu/WMS_LARAVEL/commit/c8f10b0d586a7774d48e8145b07ae5df609e76d0) y [deployment base](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/84592369).

### Comprobación de producción

- `https://wms.maximosl.com/login` responde y muestra el acceso de MAXIMO. No se inició sesión ni se crearon operaciones reales para probar.
- Forge muestra el worker de base de datos **Running**, un proceso, cola `default`, tres intentos y timeout de 120 segundos.
- Forge muestra el scheduler **Installed**, cada minuto, con `php8.4 .../current/artisan schedule:run`.
- El último log de despliegue base muestra build terminado, `Nothing to migrate`, activación del release y señal de reinicio de workers.
- Se lanzó una consulta técnica de solo lectura por Forge (comando `15243019`) para versiones efectivas, migraciones y copias. Forge la marcó **Finished**, pero mostró **No output available**. **No se deducen de ese comando** la versión exacta actual de PHP/MySQL del servidor, el número de jobs fallidos ni la antigüedad de las copias.
- No se modificaron código, configuración ni registros de negocio directamente en producción. La publicación documental y de pruebas quedó verificada por el flujo GitHub → Forge descrito al final del informe.

## U00.2 · Entorno, conciliación y recuperación

Contenedor nuevo `maximo-ubika-u00-mysql`, etiqueta `maximo.purpose=ubika-u00`, acceso exclusivamente por `127.0.0.1:33307`. Imagen oficial `mysql:8.4`, versión observada **8.4.13**, digest `sha256:32e5836cf9530d670b55a27114f647c7d6bca27efacb87b47f83b41e7362c378`.

Se separan tres bases: `wms_ubika_u00` para la muestra persistente, `wms_ubika_u00_tests` para los tests y `wms_ubika_u00_restore` para recuperar en vacío. No hay datos ni credenciales de producción. La contraseña local se genera aleatoriamente y queda en `storage/app/private/u00/mysql-password.txt`, ignorado por Git. No copiar `.env` real al entorno de pruebas.

Protecciones del soporte: exige `APP_ENV=testing`, host local, puerto 33307, nombres de base exactos, URL/prefijo vacíos y ausencia de configuración cacheada. Comprueba también la configuración efectiva de Laravel. Rechaza rellenar una muestra con clientes existentes y restaurar sobre tablas existentes. HTTP inesperado queda bloqueado en el generador; correo, notificaciones y jobs se simulan. Se comprobó expresamente que rechaza `APP_ENV=production` antes de acceder a la base.

Las **75 migraciones** se han aplicado en el MySQL vacío. Dos clientes ficticios comparten deliberadamente SKU y texto de lote para comprobar el ámbito por cliente. Los servicios existentes confirman entradas y salidas parciales; se repite el envío para comprobar que no descuenta otra vez.

| Cliente ficticio | Entrada | Salida | Stock final | Saldo del libro de movimientos | Pendiente del pedido |
|---|---:|---:|---:|---:|---:|
| U00-ALIMENTACION | 1.350 | 200 | 1.150 | 1.150 | 100 |
| U00-EDITORIAL | 650 | 200 | 450 | 450 | 100 |

Cada muestra incluye palés de 100 unidades y un pico de 50, ubicación, lote, pedido, carga, salida parcial, auditoría y documento privado ficticio. No reproduce condiciones comerciales reales ni configura un cliente productivo como piloto sin revisar su operativa.

**Recuperación verificada:** dump completo de la muestra mediante `mysqldump --single-transaction`, importación en la base de recuperación vacía y copia de sus documentos. Se compararon recuentos y SHA-256 del contenido de **46 tablas** y los hashes de **2 documentos**: coincidencia completa. Hash del dump de esta ejecución: `bc25913d1321ebd421e6f9ce13773dc1f8cb8de54e00eda300b1fb086bb23fda`.

### Cómo repetir las comprobaciones

Desde el checkout aislado, con Docker activo y el contenedor existente:

```powershell
pwsh -NoProfile -File tests/Support/ubika-u00.ps1 -Action Check
pwsh -NoProfile -File tests/Support/ubika-u00.ps1 -Action MysqlTests
pwsh -NoProfile -File tests/Support/ubika-u00.ps1 -Action Concurrency
```

Para un entorno nuevo, crear primero un contenedor oficial de MySQL con ese nombre, etiqueta, enlace local y base inicial, utilizando una contraseña aleatoria persistida solo en el archivo privado. Pasarla por variable de entorno, no por el texto del comando ni por Git. Ejecutar después `-Action Init`, `-Action Seed` y `-Action Restore`, en ese orden. No repetir Seed/Restore sobre la evidencia actual: están diseñados para rechazarlo. No borrar el contenedor para repetir una prueba sin comprobar antes su identidad y que contiene exclusivamente los datos ficticios U00.

Los scripts están en [ubika-u00.ps1](../../tests/Support/ubika-u00.ps1) y [ubika-u00.php](../../tests/Support/ubika-u00.php). No requieren instalarse como servicio, abrir puertos públicos ni añadirse al scheduler de Forge. Puede detenerse únicamente este contenedor con `docker stop maximo-ubika-u00-mysql` y reanudarse con `docker start maximo-ubika-u00-mysql`.

Evidencia local privada: `storage/logs/u00-*` y `storage/app/private/u00/` del checkout. No versionar dumps, contraseña ni archivos operativos. Las copias reales deben mantener cifrado, acceso restringido y custodia separada de las claves necesarias para recuperarlas.

### Pruebas ejecutadas

| Comprobación | Resultado |
|---|---|
| Suite completa de la versión publicada, SQLite en memoria | **1.047 tests, 6.824 assertions, OK** |
| Regresión seleccionada MySQL: entradas, cantidades reales, parciales DECA, reparto/reubicación, inventarios, backups, roles y documentos del cliente | **267 tests, 1.412 assertions, OK** después de corregir una comparación del test |
| Concurrencia MySQL de identidad de partidas | **6 tests, 47 assertions, OK** |
| Concurrencia MySQL de snapshots de importación | **3 tests, 30 assertions, OK** |
| Concurrencia MySQL de notificaciones | **1 test, 14 assertions, OK**, proveedor simulado |
| Reubicación SQLite después del ajuste del test | **18 tests, 145 assertions, OK** |
| Composer validate y requisitos de plataforma | OK |
| Instalación npm desde lockfile y build Vite | OK, 57 módulos; sin actualización de dependencias |
| Pint focalizado y sintaxis PHP | OK |
| Sintaxis PowerShell, enlaces documentales y exclusión de secretos/dumps de Git | OK |
| Recuperación y conciliación | 46 tablas / 2 documentos coincidentes; 2 clientes conciliados |
| Protección del generador contra producción | Rechazo comprobado antes de conectar |

**Incidencia del test resuelta:** `StockRelocationTest::test_split_merges_into_an_existing_compatible_destination_batch` comparaba con identidad estricta el entero `700` y el resultado `"700"` de `SUM` en MySQL. Se convierte el resultado a entero en esa única aserción. No se cambian cantidades, precisión, consulta, modelo ni reglas del reparto. El test sigue exigiendo 300 unidades en origen, 400 en destino, una única partida en destino y 700 en total.

## U00.3 · Recorridos, permisos y particularidades que conservar

| Área | Comportamiento actual y puntos de conservación |
|---|---|
| Entrada | `draft` / `pending_review` → `confirmed` o `cancelled`; confirmación transaccional, stock aplicado una vez, documento privado y revisión de extracción IA. La creación HTTP ya tiene token de idempotencia |
| Pedido | `draft`, `pending`, `preparing`, `sent`, `partially_fulfilled`, `completed`, `cancelled`; cantidades solicitadas y cantidades físicas reales pueden diferir; varias salidas por pedido |
| Salida | `draft` → `preparing` → `sent` → `completed`, con transiciones autorizadas y cancelación previa; carga real y asignaciones por partida. Enviar/aplicar por primera vez descuenta stock. Completar después no vuelve a descontar |
| Parciales | Saldo pendiente para viaje posterior o cierre explícito del resto con motivo. No eliminar la distinción entre pedido solicitado y cantidad realmente expedida |
| Stock | Cliente + artículo + lote + ubicación/estado y composición; palés completos, picos y palés de almacén. Traslado total o reparto de palés completos; los picos permanecen en origen en un reparto parcial |
| Discrepancias | Existe salida con saldo negativo controlado y trazabilidad. No imponer una nueva prohibición global que rompa esa excepción; futuras reservas deben distinguirla de la selección normal |
| Inventario físico | Sesiones y verificación de ubicaciones; detección de movimientos que obligan a revisar. Todavía no es un conteo ciego con ajuste aprobado como el de U07 |
| Transporte/DECA | Transporte propio, subcontratado o del cliente; datos de vehículo y carta de porte. Documento emitido se conserva; no regenerar o rectificar silenciosamente |
| TI Automotive | Tipo de vehículo y transporte completos, Excel de entradas, Word de salidas, referencias, conteo de vehículos y plantilla DECA específica |
| Friesland | Visibilidad de totales/ocupación configurable, lotes, importación de stock y cantidades reales por palé; conservar la composición física |
| Edelvives | Unidades requeridas y PDF de preparación configurables; conservar salidas parciales y documentación del pedido |
| Bookings/agenda | Solicitud, aprobación, planificación, ejecución, finalización, cancelación/rechazo; mantener calendario, errores de sincronización y permisos propios |
| Operaciones diarias | Agregación de servicios, palés y vehículos con anclas históricas; no convertir una fila agregada en varios cargos facturables en U09 |
| Trazabilidad | Movimientos inmutables e idempotentes dentro de transacciones; auditoría y actividad estimada separadas; alertas posteriores al commit |
| Exportaciones/documentos | CSV/Excel/PDF por ámbito permitido; adjuntos de entrada y DECA privados, enlaces firmados cuando corresponda; conservar permisos de descarga |

**Roles:** `cliente` (10), `almacen` (20), `administracion` (30), `superadmin` (40). La jerarquía no sustituye los filtros por cliente ni permisos particulares. Backups y regularizaciones tienen restricciones adicionales; actividad/auditoría/analítica no se abren al cliente. El portal de chóferes tiene acceso específico limitado y no equivale a un usuario de oficina. No ampliar privilegios al mover una opción de menú.

**Tareas programadas registradas en código:** snapshots de stock 02:15; exportación de base 02:30; poda de snapshots de 365 días 03:00; temporales de importación de 24 horas 03:15; evaluación de alertas 06:00. Mantener el worker y cron existentes. Un proceso instalado no demuestra por sí solo el éxito de la última ejecución; esa evidencia debe consultarse cuando se revise mantenimiento.

## U00.4 · Vocabulario y reglas de transición

Estas definiciones guían las siguientes entregas; no activan estados nuevos en U00.

| Concepto | Definición acordada para el desarrollo | Momento / responsable |
|---|---|---|
| Existencia registrada | Mercancía contabilizada por cliente, artículo, lote, ubicación y estado; puede diferir del conteo real hasta resolver una incidencia | Confirmación de entrada, salida, ajuste o traslado mediante servicios transaccionales |
| Disponible elegible | Existencia activa permitida por estado, categoría y reglas aplicables; cuando haya reservas se descontarán las reservas activas que aún no hayan consumido stock | Cálculo común en U03; no descontar dos veces preparación/reserva |
| Reservado | Cantidad asignada a una demanda que sigue físicamente en almacén; actualmente no existe como subsistema general | U03: crear/liberar/consumir dentro de transacción; excepción autorizada y auditada |
| Preparado | Cantidad efectivamente recogida/verificada para una salida; no prueba de entrega al destinatario | Operario autorizado; mantener separación solicitada/real y palés/picos |
| Bloqueado | Mercancía no asignable por el flujo normal hasta decisión autorizada; conservar motivo e historial | Calidad/administración según permiso; U07 completa inspección/cuarentena |
| Expedido | Mercancía cuya salida se confirma y descuenta una sola vez; preservar `stock_applied_at` y la evidencia física de carga | Usuario operativo autorizado, con validación de transporte/documentos |
| Entregado | Confirmación posterior de recepción por el destinatario, con evidencia cuando se incorpore | No deducirlo de `sent`; `completed` actual tampoco garantiza por sí solo prueba externa de entrega |
| Cancelado/resto cerrado | No continuar la demanda pendiente; si hubo movimiento físico, resolverlo con reversión o circuito autorizado | No borrar el historial ni reponer automáticamente mercancía expedida |

Unidad base: unidades enteras del artículo. Palé/caja son agrupaciones, no conversiones universales. Conservar la cantidad real de cada partida/asignación: dos palés del mismo artículo pueden contener unidades diferentes. `warehouse_pallets` representa el contador operativo de ocupación existente; no sustituirlo automáticamente por `full_pallets`. Un lote solo identifica dentro de su cliente/artículo. La matrícula individual y los futuros embalajes corresponden a U03.

## U00.5 · Piloto, pantallas y aceptación

Piloto técnico elegido: dos clientes ficticios con patrón alimentación/editorial, lotes, palés/picos y expedición parcial con transporte propio. Para el piloto real de U05 se seleccionará cliente y nave a partir de la operativa vigente, verificando equipos, unidades y reglas; U00 no cambia la configuración de Friesland o Edelvives.

| Pantalla objetivo | Base aprovechable | Entrega responsable |
|---|---|---|
| Menú, cabecera y componentes | Layout/dashboard y navegación por rol existentes | U01 |
| Hoy y búsqueda global | Dashboard, agenda y búsquedas AJAX parciales | U02 |
| Tablas y ficha de pedido | Entradas, pedidos, salidas, documentos y parciales | U02; ampliación U05–U07 |
| Stock, lotes, matrículas y reservas | Partidas, ubicaciones, movimientos y reparto | U03 |
| PDA y panel de turno | Reglas de negocio existentes, sin motor general de tareas | U04 |
| Recepción/ubicación | Entradas y confirmación idempotente | U05 |
| Preparación/packing/carga | Asignaciones reales, salidas y DECA | U06 |
| Conteos/calidad/devoluciones | Sesiones de inventario e incidencias | U07 |
| Portal y atención | Acceso actual del cliente a stock, pedidos y documentos | U08 |
| Servicios/tarifas/facturas | Operaciones diarias; motor de cargos pendiente | U09 |
| Conexiones y API | Integraciones específicas existentes; API general pendiente | U10 |
| Oleadas, zonas y reglas de flujo | Tareas y reservas construidas previamente | U11 |
| Nave y replay | Catálogo de ubicaciones; geometría real pendiente | U12 |
| Dirección/simulación | Analítica/ABC/previsión existentes, eventos del piloto | U13 |
| Formación/arranque/logros | Perfiles y entorno ficticio | U14; validación U15 |

Casos de aceptación de la base:

| ID | Resultado exigido | Evidencia U00 / ampliación |
|---|---|---|
| AC01 | Un cliente no consulta ni descarga operaciones del otro | Roles/documentos/stock en suites existentes |
| AC02 | Confirmar una entrada repetida no duplica stock | Entradas + concurrencia; creación idempotente remota conservada |
| AC03 | Mismo lote en clientes distintos no mezcla saldos | Concurrencia y muestra de dos clientes |
| AC04 | Mantener palés de tamaños diferentes y picos | ActualPalletQuantityPreparationTest |
| AC05 | Una salida parcial conserva el resto y el DECA correcto | PartialDispatchClosureWithDecaTest |
| AC06 | Repetir envío no repite consumo | Muestra persistente + suites de salida |
| AC07 | Repartir palés conserva unidades/picos y no duplica destino | StockRelocationTest, MySQL y SQLite |
| AC08 | Movimientos durante inventario obligan a revisar | StockInventorySessionTest |
| AC09 | Déficit controlado no consume otro lote ni duplica ajustes | GoodsDispatchNegativeStockTest en suite completa |
| AC10 | Corrección y permisos conservan auditoría y documentos | Suites de auditoría, DECA y movimientos |
| AC11 | Dos importaciones concurrentes no suman la misma fotografía | 3 casos MySQL de snapshots |
| AC12 | Dos workers no producen dos llamadas al proveedor | Caso MySQL con proveedor simulado |
| AC13 | Restaurar conserva tablas, cantidades y documentos | Manifiestos iguales de 46 tablas y 2 archivos |
| AC14 | El rediseño no oculta ni concede operaciones por error | Suite NavigationRenderingTest/RoleAccessTest; revisión visual en U01 |
| AC15 | Nueva PDA rechaza lote/hueco equivocado y doble ejecución | Requisito pendiente U03–U06; no cubierto por capacidades actuales |
| AC16 | Conteo/devolución no altera stock sin decisión válida | Requisito pendiente U07 |
| AC17 | Recalcular facturación no duplica cargos | Requisito pendiente U09 |
| AC18 | Webhook repetido o timeout no duplica pedido/envío | Requisito pendiente U10 |

Datos que se pedirán cuando hagan falta: cliente/nave piloto real antes de U05; códigos/embalajes/vida útil en U03; lectores e impresoras en U04/U06; capacidades y plano en U05/U12; contratos y cortes en U06/U10; tarifas y sistema fiscal en U09; tiempos representativos en U13. No suponer que un dato ausente se puede inventar.

## Incidencias previas y condiciones para la siguiente entrega

| ID | Hallazgo comprobado | Acción siguiente |
|---|---|---|
| U00-I01 | Carpeta original cuatro commits detrás y con trabajo de correo pendiente | Mantener el checkout aislado o crear otro desde remoto actualizado. Resolver correo en su propio trabajo; no sobrescribirlo |
| U00-I02 | Forge muestra aviso de versiones PHP con vulnerabilidades conocidas | Revisar versión instalada y [aviso oficial](https://laravel.com/forge/docs/knowledge-base/php-security-advisory-november-2026); planificar actualización compatible y comprobar después. No actualizar el VPS de forma improvisada |
| U00-I03 | `composer audit --locked`: 48 avisos en 9 paquetes; `npm audit`: 10 paquetes afectados (1 bajo, 7 altos, 2 críticos) | Analizar exposición y versiones corregidas; actualizar de forma acotada con regresión y build. El conteo no equivale a 48 fallos explotables de esta aplicación. No ejecutar `audit fix --force` |
| U00-I04 | La exportación JSON/ZIP del WMS sanea campos sensibles; `allow_sensitive_database_dump=false` en configuración base. No se ha acreditado la recuperación integral de una copia real reciente | Revisar copia MySQL completa, documentos privados, claves/configuración custodiadas fuera de Git y copia fuera del VPS. Ensayar en entorno aislado con acceso restringido antes de cambios de inventario |
| U00-I05 | Consulta técnica de Forge finalizada sin salida visible | Obtener evidencia legible de versiones exactas, migraciones, colas fallidas y última copia en el mantenimiento previo; no asumir éxito de lo que no se pudo leer |

Detalle de paquetes PHP con avisos: `laravel/framework` (25), `league/commonmark` (6), `league/flysystem` (1), `symfony/http-foundation` (6), `symfony/http-kernel` (2), `symfony/mailer` (2), `symfony/mime` (1), `symfony/routing` (3), `symfony/yaml` (2). Los informes completos están en `storage/logs/u00-composer-audit.json` y `u00-npm-audit.json` del checkout. En npm, aunque las dependencias figuran como desarrollo, algunas se empaquetan para el navegador; comprobar su uso efectivo antes de clasificar exposición.

No se han corregido esas versiones en U00: hacerlo es una entrega de mantenimiento con validación y despliegue propios. **Siguiente chat recomendado: mantenimiento previo de U00 (I02–I05), antes del rediseño U01.** Esto mantiene el orden funcional del plan sin mezclar actualización de plataforma con cambio visual.

## Publicación y verificación de cierre

- Commit U00: [`44c07f21e85019d5d765400b20b0cb7acb3712a5`](https://github.com/maximoslu/WMS_LARAVEL/commit/44c07f21e85019d5d765400b20b0cb7acb3712a5), publicado mediante push normal a `codex/ubika-u00` y avance de `main`, sin force push.
- Forge: [deployment `85311163`](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85311163), **Deployed**, SHA completo coincidente, duración 51 segundos.
- Log observado: instalación desde lockfile, `Nothing to migrate`, build terminado, activación de release, reinicio de workers y `Deployment complete`.
- Después del despliegue, recarga de `https://wms.maximosl.com/login`: acceso visible y sin errores de consola observados. No se hicieron operaciones autenticadas de negocio, porque esta entrega no cambia su lógica.
- Esta anotación de cierre solo añade evidencia documental al commit comprobado. El checkout original conserva los cambios ajenos y su HEAD anterior: no utilizarlo como si estuviera sincronizado con producción.
- **U00.1–U00.5 completados.** Permanecen abiertos los hallazgos de mantenimiento U00-I02–I05. No se inicia U01 en este chat.

## Continuidad

La preferencia de una entrega por chat queda en `AGENTS.md`, `CLAUDE.md` y [memoria del proyecto](../../memory/projects/ubika-maximo.md). Al cerrar cada punto, actualizar plan, pruebas, publicación, verificación y pendientes. No abrir otro chat ni empezar el siguiente punto automáticamente.

Instrucción para el próximo chat:

> Lee la memoria del plan Ubika y el informe U00. Ejecuta el mantenimiento previo U00-I02 a U00-I05 antes de U01: comprueba versiones, avisos de seguridad y recuperación de copias; aplica solo cambios compatibles y probados por GitHub → Forge cuando corresponda. Conserva los cambios de correo pendientes y verifica producción. Actualiza la memoria y detente al cerrar este punto.
