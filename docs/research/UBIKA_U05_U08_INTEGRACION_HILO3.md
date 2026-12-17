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

- Prueba integrada SQLite, 1 prueba y 105 aserciones. Escaneo erróneo rechazado, desconexión y recuperación, picking parcial, doble petición con el mismo bulto y albarán, rechazo de albarán ajeno, y expedición firmada repetida con cuatro apuntes y un único descuento de 126 unidades. Las 9 faltantes quedan pendientes.
- Foco MySQL 8.4.13, 15 pruebas y 431 aserciones. Incluye el enlace de U06 y el inventario ciego con segundo recuento y ajuste aprobado, detección de instantánea obsoleta, packing, expedición y aislamiento del portal.
- Instalación nueva en MySQL y SQLite. Actualización desde U05 en otro esquema MySQL, 95 → 101 migraciones, misma fila histórica y 137 unidades; ningún apunte de movimiento nuevo.
- Vite 81 módulos. Pint de los PHP de integración y `git diff --check` conformes.

Los resultados anteriores se refieren al corte de las seis referencias de Dirección. Durante las comprobaciones aparecieron nuevas puntas en picking `f944a3a8a4b1dc472575c63f6e2e89ea9ecec8bb`, inventarios `6f024ebada58798c6aeba91e40392a6773ca3bbf` y portal `a6fde1d7820b7aed855d2f4d523d2b463d011efd`. Se conservaron las ramas propietarias. La continuación de picking de 126 + 9 en dos comprobantes y su cruce con el nuevo consumidor de inventario requieren un corte de validación posterior. La actual mantiene el caso trazable de 126 preparadas y 9 pendientes.

SQLite focal de los cruces y de recepción, ubicación y cuarentena: 21 pruebas y 603 aserciones conformes.
