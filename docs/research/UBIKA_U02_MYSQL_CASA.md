# Reproducir el laboratorio MySQL de U02.1-E desde CASA

Referencia de código y evidencias: 95caaf8859ae69511f29308b9af8d7e43d7c6756. Consultar el [control 30 y el relevo](UBIKA_U02_1_BUSCADOR_GLOBAL.md) y el [JSON con resultados y EXPLAIN](evidencias-u02/u02-1-e-mysql-benchmark.json). Estos pasos quedan preparados para el siguiente encargo. En el cierre de Administración no se ejecutaron.

1. Aplica DEC-001 desde D:/dev/WMS_LARAVEL. Haz fetch, revisa los cambios ajenos y usa un worktree limpio de CASA en origin/codex/ubika-u02. Comprueba que 95caaf8 es ancestro del HEAD que vas a usar. Si vas a comparar una corrección, conserva una ejecución de referencia en el commit indicado. Nunca uses el checkout principal con cambios pendientes.
2. Usa Docker Desktop Linux, PHP CLI con PDO MySQL y Composer. TRABAJO usó PHP 8.4.22, MySQL 8.4.13 con modo estricto y ONLY_FULL_GROUP_BY. La imagen oficial se fija por digest para evitar que la etiqueta 8.4 cambie. Instala vendor desde composer.lock con composer install en el worktree limpio. El benchmark no necesita npm ni levantar el sitio.
3. En una terminal PowerShell nueva del worktree, comprueba el puerto y crea un contenedor nuevo. Las variables de acceso se generan solo para este laboratorio, sin usar archivos .env ni contraseñas de otro equipo. Docker asigna un volumen local nuevo. Si el puerto o el nombre ya existen, detente y verifica su origen antes de reutilizarlos.

```powershell
$ErrorActionPreference = 'Stop'
if ((Test-Path .env) -or (Test-Path bootstrap/cache/config.php) -or -not (Test-Path vendor/autoload.php)) {
    throw 'Usar un worktree aislado, sin .env ni caché y con vendor instalado.'
}
$lab = 'u02-e-casa-mysql'
$dbName = 'u02_e_volume'
$image = 'mysql@sha256:32e5836cf9530d670b55a27114f647c7d6bca27efacb87b47f83b41e7362c378'
$existing = docker ps -a --filter "name=^/$lab$" --format '{{.Names}}'
if ($LASTEXITCODE -ne 0) { throw 'Iniciar Docker Desktop en modo Linux.' }
if ($existing -or (Get-NetTCPConnection -LocalPort 33308 -State Listen -ErrorAction SilentlyContinue)) {
    throw 'Hay un laboratorio o puerto previo. No sobrescribir ni borrar.'
}
$labRoot = [Guid]::NewGuid().ToString('N')
$labUser = [Guid]::NewGuid().ToString('N')
docker run --detach --name $lab --label maximo.purpose=u02-e-fictional --publish 127.0.0.1:33308:3306 --env "MYSQL_ROOT_PASSWORD=$labRoot" --env "MYSQL_DATABASE=$dbName" --env MYSQL_USER=u02_lab --env "MYSQL_PASSWORD=$labUser" $image
if ($LASTEXITCODE -ne 0) { throw 'Docker no pudo crear el laboratorio.' }

$binding = docker inspect $lab --format '{{json .HostConfig.PortBindings}} {{index .Config.Labels "maximo.purpose"}}'
if ($LASTEXITCODE -ne 0 -or $binding -ne '{"3306/tcp":[{"HostIp":"127.0.0.1","HostPort":"33308"}]} u02-e-fictional') {
    throw 'Verificar etiqueta, dirección y puerto antes de continuar.'
}

```

4. Espera al arranque de MySQL y confirma con el usuario del esquema, sobre TCP, que la versión y el modo SQL son los esperados. Si el servicio aún arranca, repite únicamente la consulta de verificación. Usa la misma terminal para que la contraseña local se mantenga solo en la sesión.

```powershell
docker exec --env "MYSQL_PWD=$labUser" $lab mysql -h127.0.0.1 -u u02_lab -D $dbName --batch -e 'SELECT VERSION(), @@sql_mode, DATABASE()'
if ($LASTEXITCODE -ne 0) { throw 'MySQL aún no acepta la conexión autorizada al esquema.' }
$env:APP_ENV = 'testing'
$env:APP_DEBUG = 'false'
$env:DB_CONNECTION = 'mysql'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '33308'
$env:DB_DATABASE = $dbName
$env:DB_USERNAME = 'u02_lab'
$env:DB_PASSWORD = $labUser
foreach ($key in 'DB_URL','DB_SOCKET') { [Environment]::SetEnvironmentVariable($key,$null,'Process') }
$env:MAIL_MAILER = 'array'
$env:QUEUE_CONNECTION = 'sync'
$env:CACHE_STORE = 'array'
$env:SESSION_DRIVER = 'array'
$env:GOOGLE_CALENDAR_ENABLED = 'false'
$env:DECA_DISPATCH_ENABLED = 'false'
$env:APP_KEY = 'base64:' + [Convert]::ToBase64String([Text.Encoding]::ASCII.GetBytes([Guid]::NewGuid().ToString('N')))
php artisan migrate --env=testing --no-interaction
if ($LASTEXITCODE -ne 0) { throw 'Migraciones del laboratorio incompletas.' }
php tests/Support/ubika-u02-search-bench.php > storage/logs/u02-e-casa-benchmark.json
if ($LASTEXITCODE -ne 0) { throw 'Revisar el benchmark y conservar el esquema para diagnóstico.' }

```

El script exige host, puerto y nombre ficticios, aplicación en testing, URL/prefijo vacíos, ausencia de caché y tabla de clientes vacía. Genera ocho empresas con volumen, 9.608 pedidos y 19.208 líneas, más catálogos, ubicaciones, stock y documentos ficticios. Devuelve p50/p95 y número de consultas para los cuatro perfiles con BENCH, EMP1-ART-1 y AUSENTE-9XZ, más EXPLAIN de los proveedores representativos. Mide el servicio en localhost, tras dos calentamientos y con 15 muestras por combinación. Faker, estadísticas, caché y máquina pueden cambiar el plan observado y el tiempo. Comparar primero Cliente/ BENCH con el JSON de TRABAJO. Una ejecución lenta no implica por sí sola que haga falta un índice.

El benchmark escribe en el esquema de volumen y no se ejecuta dos veces sobre el mismo conjunto. Para otra carga usa otro esquema vacío admitido por sus guardas u otro contenedor dedicado, sin borrar el anterior. Las pruebas PHPUnit con RefreshDatabase se ejecutan solamente en un esquema de pruebas aparte y expresamente autorizado. No son un prerrequisito para reproducir la medición. Al terminar, vuelve a verificar la etiqueta del contenedor y detenlo con docker stop u02-e-casa-mysql para conservar su volumen. Cierra la terminal para descartar el entorno ficticio.

## Qué queda en TRABAJO

Los contenedores u02-e-mysql y u02-e-nginx y sus volúmenes ficticios, logs brutos en storage/logs/u02-e-*, el auxiliar temporal de simulación de navegador en storage/app/private/u02-e-errors-template.html y el diagnóstico puntual en storage/app/private/u02-e-plan-order.php. También las dependencias y los assets generados. No son entradas necesarias para el benchmark publicado. CASA genera su propia base con el script versionado y consulta el JSON publicado para los planes previos. No se transfieren bases, volúmenes, credenciales ni archivos .env. Para reproducir el rendimiento no se necesita el auxiliar de navegador, imágenes ni un proxy Nginx.
