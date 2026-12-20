# WMS conjunto U05–U08 · Laboratorio HILO 3

17/12/2026 · Administración · TRABAJO. Worktree aislado procedente de `C:/DEV/WMS_LARAVEL_PORTATIL/.git`, base `af365bb5e21a215058dc53fc6e19ae3f466767a3`. Main `5f85a0a` y Forge `85939083` cotejados directamente. Principal `39d4212` con pendientes ajenos preservados. CASA sin verificación directa. La ventana de respaldo de las 20:30 fue cancelada por Dirección. Producción queda fuera del encargo.

## Referencias fijadas

- Picking — `f1a1dc9c7205d65dce5e91ee31c947afcdb2f26f`
- Packing — `afd943e8e97931fcff5ce31d0596729008d0eaa9`
- Expedicion — `1fcd6f5c69834a8dbb3876d7fcf2deb462b1dea0`
- Inventarios — `a872feed351f2cd8a45ef0d04a8e97f2d64a4557`
- Portal — `ee6ccdb5a951db5a00e59a0d9d701851f5ed9212`

Las ramas coinciden con GitHub y comparten la base U05. Se integran en rama aislada. DEC-001, DEC-002 y DEC-003. Primera acción: unir picking, packing, expedición, inventarios y portal, controlar migraciones y validar los cruces en laboratorio ficticio.

## Candidata y recorrido

Código integrado `c4aa7263576e40ee978eda9cce019eb5ca4d86ec` en `codex/ubika-integracion-u05-u08-hilo3`. Los seis SHAs son ancestros de la candidata. Se conservaron las migraciones de cada hilo. Dos pares comparten marca de tiempo, con nombres completos distintos. La única migración propia enlaza el comprobante de picking con su albarán mediante una referencia única y nullable.

El punto de entrada de oficina es [Recorrido integrado](http://127.0.0.1:18978/laboratorio/recorrido). Para abrir al mismo tiempo el [Portal de clientes](http://localhost:18978/dashboard), usar su cuenta de ensayo. Ambos se sirven desde la misma aplicación y base; los nombres de host separan las sesiones de Chrome.

| Módulo | Qué revisar | Captura Chrome |
|---|---|---|
| Portada | Navegación de oficina en el entorno ficticio | [Recorrido](evidencias/u05-u08-hilo3/00-recorrido.jpg) |
| Recepción | Albaranes de ejemplo contabilizados por el servicio de recepción | [Recepción](evidencias/u05-u08-hilo3/01-recepcion.jpg) |
| Stock y ubicación | Saldos y reservas de ensayo, catálogo y ámbito de nave | [Stock](evidencias/u05-u08-hilo3/02-stock.jpg) · [Ubicaciones](evidencias/u05-u08-hilo3/08-ubicaciones.jpg) |
| Preparación | Pedido ficticio de 135 unidades, 126 preparadas y 9 pendientes | [Picking](evidencias/u05-u08-hilo3/03-picking.jpg) |
| Packing | Palé de 126 unidades, etiqueta interna y albarán vinculado | [Packing](evidencias/u05-u08-hilo3/04-packing.jpg) |
| Expedición | Manifiesto ficticio con un bulto por verificar | [Expedición](evidencias/u05-u08-hilo3/05-expedicion.jpg) |
| Inventario | 137 teóricas, dos lecturas de 129 y revisión administrativa de la diferencia | [Inventario](evidencias/u05-u08-hilo3/06-inventario.jpg) |
| Portal | Inicio con sesión de cliente y acceso a sus pedidos | [Portal](evidencias/u05-u08-hilo3/07-portal.jpg) |

Las capturas son de Chrome en este worktree con las escenas sintéticas instaladas. La maqueta de datos deja la salida pendiente de lectura y firma y el inventario pendiente de decisión. La prueba HTTP completa la lectura, firma y expedición en una base desechable y otra prueba completa la aprobación del recuento. Recepción y ubicación guiada son escenarios del mismo laboratorio, independientes del pedido de preparación. El perímetro de ubicación guiada conserva su protección frente a escritores ordinarios.

## Reproducir en un worktree exclusivo sin .env

Requisitos comprobados: PHP 8.4, Composer, Node 22, Docker, MySQL 8.4, puertos libres 18978 y 33678 y dependencias de este árbol. Antes de empezar, comprobar equipo/origen y estado Git según DEC-001, y configurar un worktree independiente. En PowerShell, desde el worktree y con permisos para Docker:

```powershell
if ((Test-Path .env) -or (Test-Path bootstrap/cache/config.php) -or $env:APP_CONFIG_CACHE) {
    throw 'Usa un worktree de laboratorio sin .env real ni configuración compilada.'
}
docker run --name wms-u05-u08-h3 --rm -d -p 127.0.0.1:33678:3306 -e MYSQL_ROOT_PASSWORD=wms_joint_synthetic -e MYSQL_DATABASE=wms_joint_demo_h3 mysql:8.4
# Espera a que MySQL responda por el puerto local antes de migrar.
foreach ($name in 'DB_URL','DB_SOCKET','DB_READ_HOST','DB_WRITE_HOST') {
    Remove-Item "Env:$name" -ErrorAction SilentlyContinue
}
$env:APP_ENV='testing'
$env:APP_KEY='base64:'+ [Convert]::ToBase64String([Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
$env:APP_URL='http://127.0.0.1:18978'
$env:DB_CONNECTION='mysql'
$env:DB_HOST='127.0.0.1'
$env:DB_PORT='33678'
$env:DB_DATABASE='wms_joint_demo_h3'
$env:DB_USERNAME='root'
$env:DB_PASSWORD='wms_joint_synthetic'
$env:MAIL_MAILER='array'
$env:QUEUE_CONNECTION='sync'
$env:CACHE_STORE='array'
$env:SESSION_DRIVER='file'
$env:DECA_DISPATCH_ENABLED='false'
$env:WMS_PICKING_LABORATORY='true'
$env:WMS_PUTAWAY_LABORATORY='true'
composer install
npm ci
npm run build
php artisan migrate --force --env=testing
php tests/Support/seed-u05-u08-laboratory.php
php artisan serve --host=127.0.0.1 --port=18978
```

La semilla exige exactamente el esquema sintético `wms_joint_demo_h3`, MySQL en loopback y las banderas de laboratorio. Reutiliza el escenario ya instalado. Las cuentas `admin@conjunto-wms.test` y `cliente@conjunto-wms.test` usan la contraseña ficticia de la fábrica, `password`. Los reportes de tiempos y lecturas corresponden al laboratorio.

## Cruces y decisiones

- Se conservaron los imports de packing y expedición al confluir en rutas y las entradas de ambos lados en memoria y `SESSION_LOG.md`. Inventarios y portal añadían entradas a esos mismos registros; se conservaron.
- La preparación guiada ya bloqueaba el circuito ordinario. El enlace nuevo valida cliente/nave y relee las reservas del comprobante bajo transacción. Packing recibe las líneas preparadas, sin los faltantes, y sólo puede entregar con su albarán. Expedición exige el manifiesto firmado. El descuento sigue a cargo del escritor existente. Se informó de este cruce a los Hilos 1, 2 y 4.
- Se reusó el recuento ciego. Dos lecturas y una diferencia no ajustan stock por sí solas. El portal utiliza sólo la sesión autenticada del cliente.
- La demostración no implica acreditar aforos, dispositivos físicos, integraciones de transportista, Excel, calidad/devoluciones o autorización comercial. La puesta en producción sigue sujeta al respaldo recuperable y a una ventana específica de Dirección.

## Evidencia propia

- Prueba integrada SQLite, 1 prueba y 105 aserciones. Escaneo erróneo rechazado, desconexión y recuperación, picking parcial, dos peticiones que recuperan el mismo trabajo de packing y albarán, rechazo de albarán ajeno, y expedición firmada repetida con cuatro apuntes y un único descuento de 126 unidades. Las 9 faltantes quedan pendientes.
- Foco MySQL 8.4.13, 15 pruebas y 431 aserciones. Incluye el enlace de U06 y el inventario ciego con segundo recuento y ajuste aprobado, detección de instantánea obsoleta, packing, expedición y aislamiento del portal.
- Instalación nueva en MySQL y SQLite. Actualización desde U05 en otro esquema MySQL, 95 → 101 migraciones, misma fila histórica y 137 unidades; ningún apunte de movimiento nuevo.
- Vite 81 módulos. Pint de los PHP de integración y `git diff --check` conformes.

Los resultados anteriores se refieren al corte de las seis referencias de Dirección. Durante las comprobaciones aparecieron nuevas puntas en picking `f944a3a8a4b1dc472575c63f6e2e89ea9ecec8bb`, inventarios `6f024ebada58798c6aeba91e40392a6773ca3bbf` y portal `a6fde1d7820b7aed855d2f4d523d2b463d011efd`. Se conservaron las ramas propietarias. La continuación de picking de 126 + 9 en dos comprobantes y su cruce con el nuevo consumidor de inventario requieren un corte de validación posterior. La actual mantiene el caso trazable de 126 preparadas y 9 pendientes.

SQLite focal de los cruces y de recepción, ubicación y cuarentena: 21 pruebas y 603 aserciones conformes.

## Relevo CASA → laboratorio de Dirección

Antes de modificar archivos, aplica DEC-001. Identifica el equipo por `D:\dev\WMS_LARAVEL` o `C:\DEV\WMS_LARAVEL_PORTATIL` y verifica el origen si estás en un worktree. Lee el relevo, comprueba los pendientes, remoto, rama y HEAD, actualiza referencias y coteja GitHub con Forge. Conserva los cambios ajenos y el trabajo que sólo esté en el otro equipo.

Aplica DEC-002 durante el trabajo. Documenta cada avance recuperable en el registro, el resumen y la memoria, conserva las evidencias y publica sólo en la rama apropiada mediante push normal. Aplica DEC-003 a las ventanas de integración y producción. Recupera `codex/ubika-integracion-u05-u08-hilo3` de `maximoslu/WMS_LARAVEL` en un worktree limpio. Compara el SHA del informe y usa el laboratorio exclusivo para repetir el recorrido y las pruebas de cruces. La ventana de respaldo de las 20:30 fue cancelada. La copia recuperable y una nueva ventana acreditada siguen siendo requisitos previos a producción. Para ampliar el corte con los últimos tres hilos, validar el traspaso de los dos comprobantes y su reconciliación con inventario antes de promover.

Para el cruce posterior con el Hilo 1, mantener accesible la entrega a packing de cada comprobante anterior aunque la pantalla muestre la tanda más reciente. Verificar los dos UUID y sus cantidades incrementales, la secuencia de albaranes y que inventario enlaza la incidencia con la partida correcta. El Hilo 1 comunicó una validación independiente de la fuente de faltantes con el consumidor del Hilo 5. Esa evidencia es de sus ramas y queda fuera de las pruebas propias de esta candidata.

## General Laravel y cierre de la validación

Suite completa SQLite: 1.251 pruebas ejecutadas y 10.806 aserciones. Hubo un único error en la preparación de `InboundNoticesTest`: la fábrica aleatoria intentó asignar el mismo código a dos naves del mismo cliente. El commit `22f3bed6b09f975d5c08b32a689deeab4309c167` fija un código distinto solamente en esa prueba. El caso corregido pasó en SQLite y MySQL, 1 prueba y 25 aserciones por motor. Las otras 1.250 pruebas habían pasado en la ejecución general; el código de aplicación se mantuvo idéntico durante la corrección.

Pint cubrió los 94 PHP del diff conjunto antes del ajuste de la prueba, y el archivo ajustado pasó Pint por separado. Diff final conforme. Main y Forge se mantuvieron en `5f85a0ad1ca80e5fb593cde2ab474a3879406e50` y `85939083` respectivamente. Laboratorio activo en loopback para la demostración, con la ruta temporal de captura retirada.

## Segundo corte · 17/12/2026 · Administración / TRABAJO · Hilo 3

Corte iniciado sobre `70b793cfb742cc725f619135613cae7002fc7a5a`. Principal `39d4212`, seis cambios versionados y demás pendientes ajenos preservados. Estado local de CASA sin acceso. Base vigente comunicada directamente a Hilos 2 y 4. GitHub main `5f85a0a` y último despliegue Forge `85939083` Deployed cotejados directamente. Respaldo suspendido. Rama propia `codex/ubika-integracion-u05-u08-corte2-hilo3` y laboratorio loopback 19078/33688.

Referencias remotas cotejadas: picking `8e88ab95d49c8cb02799a80fb877c8a807133a11`, packing `48a51bf9b45df82afba762456c991def8de3e007` (delta `dbf3621`), expedición `6e101e8e15d50573aeb0f6860fe1dcacbc997c75`, inventarios `114190dfd3b0d87704d0d31ac78642b36e59b7ba`, portal `4ca2e2216fb99ba111af27e571364e2115f44b59`. Packing desciende del primer corte. Portal e inventarios comparten `551c06b`; el único commit de inventarios posterior a ese cruce registra la aceptación de portal. Siguiente paso: conciliar los dos contratos de picking/packing, probar 126 + 9 y después cruzar los demás módulos. CASA aplica DEC-001, recupera el SHA exacto y verifica pendientes. DEC-002 documenta avances y publica la evidencia recuperable en su propia rama. DEC-003 conserva las ventanas y autorización de producción separadas.

### Recorrido del segundo corte

El pedido de ensayo abrió dos comprobantes y dos trabajos de packing. La primera tanda preparó 126 de 135; la segunda conservó sólo las 9 restantes, tomadas de las partidas alternativas 4 + 5. Desde la última tanda se puede abrir el packing anterior. Antes de expedir, ambos trabajos conservaron las existencias. La primera carga usó su propio albarán y liberó sus reservas. El intento de abrir el segundo albarán mientras el primero estaba abierto recibió 409. Tras expedir el primero, el segundo se enlazó de forma independiente. La prueba completó ambos manifiestos con lectura y firma y repitió las salidas. Seis apuntes de salida sumaron −135, con −126 y −9 en sus respectivos tramos y cero unidades reservadas pendientes.

La integración detectó que el generador de alternativas del ensayo heredaba un pico aleatorio en partidas de unidades sueltas. Se fijó la composición ficticia y se excluyen partidas con composición incoherente al proponer, planificar y confirmar. La prueba verifica el rechazo con una partida sintética incoherente. Se conservó la entrada automática a packing, el bloqueo de la salida sin manifiesto y la reapertura auditada antes de entregar.

El laboratorio deja la primera tanda expedida, asignada al transportista y con una devolución inspeccionada pendiente de decisión. La segunda queda embalada y vinculada a un manifiesto pendiente de lectura. El recuento conserva el caso de 137 teóricas y dos lecturas de 129. La recepción y ubicación son escenarios adicionales del mismo laboratorio. El portal usa la cuenta con el mismo cliente del pedido.

| Módulo | Captura Chrome |
|---|---|
| Portada | [Recorrido](evidencias/u05-u08-corte2-hilo3/00-recorrido.jpg) |
| Recepción y ubicación | [Entradas](evidencias/u05-u08-corte2-hilo3/01-recepcion.jpg) · [Ubicaciones](evidencias/u05-u08-corte2-hilo3/02-ubicacion.jpg) |
| Picking | [Tanda de 9 y acceso al comprobante anterior de 126](evidencias/u05-u08-corte2-hilo3/03-picking.jpg) |
| Packing | [126, albarán 1](evidencias/u05-u08-corte2-hilo3/04-packing-126.jpg) · [9, albarán 2](evidencias/u05-u08-corte2-hilo3/05-packing-9.jpg) |
| Expedición y transporte | [Manifiesto de la segunda tanda](evidencias/u05-u08-corte2-hilo3/06-expedicion.jpg) · [Entrega del transportista](evidencias/u05-u08-corte2-hilo3/07-transporte.jpg) |
| Inventario y devoluciones | [Recuento ciego](evidencias/u05-u08-corte2-hilo3/08-inventarios.jpg) · [Devolución y origen físico](evidencias/u05-u08-corte2-hilo3/09-devoluciones.jpg) |
| Portal | [Inicio del cliente de ensayo](evidencias/u05-u08-corte2-hilo3/10-portal.jpg) |

Para reproducir el segundo corte, aplica el procedimiento anterior sustituyendo el puerto MySQL por `33688`, la base por `wms_joint2_demo`, el contenedor por `wms-u05-u08-corte2-h3`, la contraseña sintética del contenedor por `wms_joint2_lab` y el puerto HTTP por `19078`. Compila Vite antes de abrir o probar vistas. Ejecuta `php artisan migrate --force --env=testing` y `php tests/Support/seed-u05-u08-laboratory.php` en la base desechable indicada. La semilla devuelve las rutas concretas y exige los puertos, esquema y banderas del laboratorio. Usa las cuentas ficticias `admin@conjunto-wms.test`, `transportista@conjunto-wms.test` y `cliente@conjunto-wms.test` con la contraseña de fábrica `password`. En TRABAJO se emplearon tres nombres de host loopback para mantener sesiones separadas del mismo servidor.

### Verificaciones del segundo corte

- SQLite, prueba focal de picking, packing y expedición. **2 pruebas, 245 aserciones**. Se validaron la PDA, los dos comprobantes, la secuencia de albaranes, la doble petición y el libro de movimientos.
- MySQL 8.4.13, instalación limpia y actualización aislada desde `70b793c`. **101 → 105 migraciones**. Las nuevas cubren continuación de picking, inspecciones/devoluciones, referencia de portal y seguimiento de entrega. La fila histórica de 137 unidades conservó sus atributos y cero movimientos. Las dos migraciones con marca de tiempo 150000 citadas por el Hilo 5 pertenecen a cortes distintos; esta candidata incorpora sólo el seguimiento de entrega de expedición.
- Vite **82 módulos**, Pint de **92 PHP** del diff y revisión Git conformes. Las capturas son de este corte y contienen datos ficticios.
- Portal contiene como ancestro `551c06b`, común con inventarios y devoluciones. Se integraron los historiales por sus ancestros, preservando ambas entradas documentales. No se repitió el código de devoluciones. Los avisos posteriores de otros hilos quedan fuera de los SHAs fijados por Dirección.

### SQLite general y relevo

La suite general SQLite seleccionó cada archivo de `tests/Feature` y `tests/Unit` exactamente una vez en seis lotes. La primera pasada contabilizó **1.265 casos y 11.205 aserciones**. Seis casos de vistas arrancaron antes de que terminara Vite y fallaron por falta del manifiesto. Tras el build se repitieron los seis casos y pasaron. Una aserción del cruce U06 trataba como fijo el orden aleatorio de los dos códigos de bulto; se verifican ambas cantidades sin exigir ese orden. El foco SQLite definitivo pasó **2 pruebas y 252 aserciones**. El contrato de faltantes con tabla ficticia omite su caso al detectar la tabla real integrada. El foco usa esa tabla real y acredita un recuento sobre la partida exacta del faltante de 3, cero recuentos en el reintento y el faltante de 6 sin ubicación fuera del recuento automático. Inventario no añadió movimientos.

La actualización de la demostración dejó dos trabajos entregados, albarán 1 expedido y albarán 2 preparado. El laboratorio conserva cuatro apuntes de salida con −126 hasta completar el segundo manifiesto. La devolución de ejemplo se reconoce en Administración y en el portal con el pedido propio. Aún está pendiente la decisión sobre la unidad devuelta.

El plan maestro conserva **29 cierres formales**, con **17 tareas validadas en laboratorio, 14 parciales y 31 pendientes**. Entre las validaciones de laboratorio o parciales se consignan dos ramas externas al corte. El Hilo 2 publica U09 en `63d456d4b63318b36b06f20fe883cc51bb7692e8` y el Hilo 4 publica U10 en `83a960c7428e526d4edd2adcceeaf70469e852bc`. Ambas se cotejaron como referencias remotas y deben cruzar sus propios deltas contra la nueva base. Sus pruebas son las comunicadas por los propietarios. El respaldo permanece suspendido.

Desde CASA, aplicar DEC-001, identificar equipo y estado local, hacer fetch de `codex/ubika-integracion-u05-u08-corte2-hilo3` y abrir su SHA remoto verificado en otro worktree. DEC-002 exige conservar las evidencias del corte, documentar cada avance y publicar sólo una rama autorizada sin sobrescribir trabajo ajeno. Según DEC-003, cotejar el mes Atlas de U09 y el recorrido API–expedición–reintento simulado de U10 en ramas propias antes de cualquier nuevo cruce autorizado. Preservar el local de TRABAJO en `39d4212`; CASA no tuvo cotejo directo. La aplicación de prueba permanece disponible en loopback 19078. La petición temporal para guardar capturas fue retirada.

MySQL 8.4.13, foco de picking, packing, expedición, inventario, devoluciones y portal: **28 casos y 831 aserciones** en la pasada amplia. Los 27 casos restantes pasaron y el caso de los bultos reprodujo la misma comparación de orden. El foco definitivo pasó **2 pruebas y 252 aserciones** en un esquema MySQL exclusivo y vacío, con ambos albaranes y el recuento del faltante real. La prueba de contrato simulado de SQLite se conserva como alternativa cuando no existe la tabla del productor. El cruce de albaranes, recuento, devolución y acceso del cliente queda acreditado para laboratorio.

Candidata apta como base de laboratorio para los tramos U09 y U10. Al comparar esas ramas con el corte, conservar su base común `70b793c` y cruzar únicamente sus deltas. Quedan fuera las iteraciones posteriores de picking, devoluciones y portal comunicadas por sus hilos.

## Tercer corte U05–U10 · 18/12/2026 · Administración / TRABAJO · Hilo 3

Candidata aislada `codex/ubika-integracion-u05-u10-corte3-hilo3` sobre `91c69555ae579383c8bed78e35fabb125dfacd74`. Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. Principal local `39d4212`, sin commits exclusivos frente a main y con seis cambios versionados y demás pendientes preservados. CASA sin cotejo directo. GitHub main `5f85a0ad1ca80e5fb593cde2ab474a3879406e50` y último despliegue Forge `85939083` en estado Deployed, comprobado en lectura. Respaldo aplazado.

| Entrega | Referencia remota cotejada | Relación |
|---|---|---|
| U06 Picking | `7b0a79fb56f180142e98ed759d8d885692dbb919` | La base contiene `8e88ab9` y el enlace previo de packing |
| U07 Inventario y devoluciones | `5b9fe0f8b49b5c4e5d747d48f37fe5b177870e3c` | Su ancestro común con el Portal es `f42e340127128ff42019d7db55aeb8c9f2d93590` |
| U08 Portal | `0e43168e53a3ed7d19f7bdf400fe9c9315890bbf` | Contiene `138cf5e` y `f42e340`; Hilo 5 también contiene ambos |
| U09 Preliquidación | `63d456d4b63318b36b06f20fe883cc51bb7692e8` | Su delta parte de `70b793c` |
| U10 API y simulación | `83a960c7428e526d4edd2adcceeaf70469e852bc` | Su delta parte de `70b793c`; expedición `6e101e8` ya está en la base conjunta |

Se fusionaron U06–U08 antes de U09 y U10. Se conciliaron la cola de picking y el acceso a ambas tandas, los recuentos en la PDA, la generación de informes privados y el comando de integración simulada. Se mantuvieron ambos historiales en los conflictos de documentación. Se actualizó el actor requerido por la confirmación de picking en el escenario Atlas. La nueva prueba enlaza un pedido de API, su expedición, su preliquidación y la solicitud de devolución por el titular. Los Hilos 1 y 5 recibieron `91c6955` como base de trabajo. Los Hilos 2 y 4 recibieron el cotejo de base y deltas.

### Reproducir el laboratorio

Usar el procedimiento del primer corte con un worktree limpio de esta rama. Para el tercer corte usar el contenedor `wms-u05-u10-corte3-h3`, MySQL loopback `33708`, esquema desechable `wms_joint3_demo`, contraseña sintética `wms_joint3_lab`, servidor HTTP `19178` y `WMS_INTEGRATIONS_LAB_ENABLED=true`. Activar también las banderas de picking y ubicación de laboratorio, mantener `APP_ENV=testing`, correo en memoria y DECA deshabilitado. Compilar Vite antes de abrir o probar vistas. Ejecutar `php artisan migrate --force --env=testing` y `php tests/Support/seed-u05-u08-laboratory.php` para crear el escenario. La semilla imprime rutas y exige las condiciones aisladas. Los perfiles `admin`, `cliente`, `transportista` y `delegada` usan correos `@conjunto-wms.test` y la contraseña de fábrica `password`. Los datos ERP y las etiquetas son ficticios. La cuenta delegada sólo tiene acceso a informes.


### Resultados del tercer corte y continuidad

Laravel SQLite **1.285 casos, 11.763 aserciones, 0 fallos y 1 omitido**. El caso omitido usa una tabla simulada de faltantes. Con la tabla real integrada, el cruce 126 + 9 acredita un recuento en la partida exacta del faltante de 3, cero en el reintento y el faltante sin ubicación en revisión. Foco de integración **18 casos y 615 aserciones por motor**, tanto en SQLite como en MySQL 8.4.13. Vite **82 módulos**, Pint **109 archivos PHP del diff** y revisión del diff conformes.

Actualización MySQL desde 105 migraciones hasta 111 con seis adiciones únicas. La prueba conservó sin cambios la partida histórica de 137 unidades y los cero movimientos. Una instalación limpia en MySQL aplicó las 111. El cruce del segundo albarán deja las reservas en cero y los movimientos de expedición en −135 sólo tras las dos salidas físicas. El cruce API–facturación–portal verifica una línea facturable y una devolución al repetir las operaciones, conservando el saldo disponible en 48 unidades tras la única salida de 12.

[Resumen ejecutivo con nueve capturas](UBIKA_CORTE3_RESUMEN_EJECUTIVO.md). [Control individual de las 91 tareas](../../MAXIMO_WMS_Plan_Ubika_2026-12-12.md). La cuenta delegada de la demostración tiene acceso a informes por el permiso de su ámbito.

**Prompt de continuidad.** DEC-001, identifica CASA o TRABAJO por carpeta y remoto antes de modificar archivos, conserva cambios ajenos, coteja GitHub y Forge y abre un worktree limpio. DEC-002, recupera el SHA publicado de `codex/ubika-integracion-u05-u10-corte3-hilo3`, conserva las evidencias, registra el avance y publica sólo la rama autorizada. DEC-003, mantiene la separación entre cierre formal, validación de laboratorio e integración. Área Administración, origen TRABAJO, Hilo 3. Usa el motor y razonamiento disponibles para verificar la base y reproducir punto de entrada, permisos y cruce nuevo en entorno aislado. Los Hilos 1 y 5 pueden partir de esta base para U11 y U12 conforme a sus autorizaciones, con ramas independientes. La ventana de respaldo sigue suspendida y cualquier publicación en producción queda pendiente de autorización específica.
