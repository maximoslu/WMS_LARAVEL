# OM-006 · Recuperación U00 y seguridad de la candidata · Hilo 4

18/12/2026 · Administración · TRABAJO. Base `723d6a338a0693fd606165036bc1adc8f742c376` del décimo corte. Código funcional `0f714d0c53019659727eaf2f6513cf4d55c8a9a1`; `bff745ff` añade el ajuste de prueba del buscador. Rama exclusiva `codex/ubika-om006-u00-seguridad-release-hilo4`, Git común de `C:/DEV/WMS_LARAVEL_PORTATIL`. GitHub main `997556d` confirmado. Forge `86145444` Deployed según el cotejo del Hilo Maestro en Administración/Trabajo. Checkout principal `39d4212` con 6 cambios versionados y 3.865 entradas ajenas sin seguimiento preservadas. CASA sin verificación directa.

## Decisión pendiente

**U00 real, NO GO hasta acreditación y autorización independiente.** Dirección fija ventana y alcance para la copia actual del WMS y su restauración en recinto cifrado. IT designa operadores, Administración acredita destino y cuota, y el custodio verifica recuperación de la clave por su vía independiente. El acta de restauración conforme habilita elevar una decisión de promoción posterior. El parche PHP de ambos sitios permanece en H7/IT y Hilo Maestro, con su ventana y requisitos propios. La copia WMS del 11/12 cubrió el WMS. Por sí sola no acredita un retorno de ambos sitios y PHP/FPM.

| Control U00 | Evidencia previa | Evidencia pendiente y responsable |
| --- | --- | --- |
| Método y punto de recuperación | 11/12. age, SHA-256, 46 tablas / 20.257 filas, 233 documentos, 79 relaciones sin huérfanos. Pausa 70 s e importación 7 s en aquella muestra. OM-002 restauró 128 migraciones, SQL y ambos discos sin red. | IT confirma SHA de origen, versiones efectivas, tablas y motores agregados, objetos especiales, escritores y discos incluidos en el corte actual. |
| Custodia | El 12/12 Jorge confirmó una vía independiente y se cotejó la huella del paquete. | Custodio identifica destinatario y coteja recuperación desde el segundo dispositivo mediante muestra ficticia, sin mostrar identidad privada, claves ni frases de paso. |
| Destino y retención | Carpeta `MAXIMO_WMS_BACKUPS` observada en la unidad sincronizada y confirmada por metadatos de Google Drive. Google devuelve compartición desactivada, un único permiso de propietario y ningún permiso de tipo público o dominio. No se listó ni abrió contenido. | Administración confirma que el propietario visible es el operador aprobado o acredita acceso mínimo separado, y aporta cuota libre efectiva, crecimiento y capacidad para la política de 14 diarias, 8 semanales y 6 mensuales. Los 37 GiB del filesystem de la release corresponden a otra medición. |
| Recinto y acceso | WSL2/LUKS2 cifrado y cerrado tras la restauración anterior. Acceso temporal del 11/12 revocado. | IT acredita montaje dedicado cifrado con espacio/inodos, aislamiento efectivo y operador nominal con acceso mínimo, caducidad y medio de retirada probado. |
| Momento consistente | Expediente previo documenta precopia, drenaje y reapertura del WMS. | IT y Almacén identifican web, workers, scheduler, importaciones y escritores externos; acuerdan ventana y límite de pausa, vigilancia independiente y medida de reapertura. |

[Copia real del 11/12](UBIKA_U00_I04_COPIA_REAL_2026-12-11.md) · [Restauración real del 11/12](UBIKA_U00_I04_RESTAURACION_2026-12-11.md) · [Recuperación sintética OM-002](UBIKA_OM002_U00_TECNICA_HILO4.md) · [U00 y controles P0 en OM-004](UBIKA_HILO_MAESTRO_OM004.md#p0--ventana-separada-para-php-84)

## Aviso de promoción · Dependencias

Composer 2.11.4 verificado por SHA-256, `composer audit --locked` con configuración desechable y sin plugins, scripts ni instalación. Packagist informó **40 avisos en 12 paquetes**. De ellos, 39 en 11 paquetes de ejecución y uno en Pint de desarrollo. Comprobar como prioridad los ocho avisos altos en `guzzlehttp/guzzle`, `symfony/http-foundation`, `symfony/http-kernel` y `symfony/mime`. El comparativo del lock confirma que estas versiones ya figuran en main. El hallazgo acredita versiones marcadas por el registro; quedan por acreditar versión efectiva, alcance de cada aviso y resolución de actualización. npm informó 0 avisos en su auditoría del lock. [Descargas y huellas de Composer](https://getcomposer.org/download/) · [Registro de avisos de Packagist](https://packagist.org/apidoc#list-security-advisories)

**NO GO de promoción.** Hilo Maestro asumió la coordinación y autorizó incorporar el lock resuelto en la rama de Hilo 4. Faltan el cruce al corte conjunto, el preflight y la autorización de promoción tras U00 real. El entorno de despliegue conserva su herramienta y sus versiones hasta una intervención autorizada. El parche PHP de P0 mantiene su propia ventana y controles.

En una copia desechable de `composer.json` y `composer.lock`, el resolvedor encontró 15 actualizaciones, cero altas y cero bajas, sin cambiar restricciones. Entre ellas, Laravel 12.77.0, Symfony 7.4.27, Guzzle 7.19.1, PSR-7 2.13.8 y Pint 1.33.0. La auditoría del lock resuelto devolvió cero avisos. Resolución realizada con `--no-install`, dependencias del worktree intactas. Huella SHA-256 del lock local resuelto `ccc6f8b5b548f940276e25d33eeae9901ff9582454dd1d25b13423b939086d75`. El candidato sólo puede pasar a release tras integrarse y superar login/2FA, permisos, API cerrada, documentos/adjuntos, correo simulado, carga y expedición. Para reproducir, ejecutar en directorio desechable con ambos ficheros copiados y Composer verificado:

```sh
composer --no-plugins --no-scripts update guzzlehttp/guzzle guzzlehttp/psr7 laravel/framework laravel/pint masterminds/html5 symfony/error-handler symfony/http-foundation symfony/http-kernel symfony/mailer symfony/mime symfony/routing vlucas/phpdotenv --with-all-dependencies --minimal-changes --no-install
composer --no-plugins --no-scripts audit --locked
```

Symfony publica los parches de su rama mantenida. Packagist devuelve un identificador por aviso. En el lock original, HTTP Foundation reportó `CVE-2026-149628`, `CVE-2026-151726` y `CVE-2026-149603`; HTTP Kernel `CVE-2026-149617`; Mime `CVE-2026-149606`, `CVE-2026-149604` y `CVE-2026-149605`; Guzzle `PKSA-m2sm-vwsc-j9wy`. Estos son los ocho que Packagist clasificó como altos. En el registro de promoción conservar la salida por paquete y confirmar la versión efectiva de Composer y de las dependencias del despliegue. [Publicación Symfony 7.4.27](https://symfony.com/blog/symfony-7-4-27-released) · [Auditoría Composer](https://getcomposer.org/doc/03-cli.md#audit)

**Foco con el lock resuelto.** Copia de `0f714d0` fuera del worktree, PHP 8.4.22, Composer 2.11.4 y SQLite exclusivamente en memoria. Se detuvo el primer intento por falta del manifiesto Vite y se incorporó al recinto una copia de los artefactos acreditados del décimo corte con entradas y lock de frontend idénticos. La ejecución con el lock efectivo pasó **58 pruebas y 472 aserciones** en 16,763 s. Casos `Om005ClassicReleaseTest`, `PortalClosureTest`, `ClientGoodsReceiptDocumentTest` y `JointReleaseCompatibilityTest`. Cubren puertas clásicas, 2FA y revocación, aislamiento documental, correo simulado y flujo estándar de pedido a entrega.

**Lock incorporado.** Se copió `composer.lock` con la huella exacta del ensayo. `composer.json`, las restricciones, Node y el frontend conservan identidad. Quedan 94 paquetes de ejecución y 35 de desarrollo, con 14 actualizaciones de ejecución y una de desarrollo, Pint 1.33.0. No hay altas ni bajas. `validate` y los requisitos de ejecución sobre PHP 8.4.22 pasaron. Composer 2.11.4 con huella oficial se usó sólo en el laboratorio. Reproducir la instalación y las comprobaciones en recinto sintético:

```sh
composer --no-plugins --no-scripts install --prefer-dist --no-progress
composer --no-plugins --no-scripts validate --no-check-publish
composer --no-plugins --no-scripts audit --locked --format=summary
composer --no-plugins --no-scripts audit --locked --no-dev --format=summary
composer --no-plugins --no-scripts check-platform-reqs --lock --no-dev
```

Resultado final de Composer con y sin desarrollo, **0 avisos**. La advertencia del Composer 2.8.5 local se resolvió usando 2.11.4 verificado sólo en el laboratorio. IT aún debe cotejar versión de Composer, PHP y extensiones efectivas del entorno de despliegue por su canal autorizado.

## Guion operativo U00 para IT, tras autorización separada

**1. Preflight y dimensionamiento.** Hilo Maestro congela e identifica el SHA de publicación propuesto y lo distingue del SHA desplegado que se va a respaldar. IT coteja release y esquema de origen, versiones exactas, cron, colas, discos, ubicaciones privadas/históricas y almacenamiento externo. Los siguientes comandos sólo devuelven metadatos. `TABLE_ROWS` es una estimación en InnoDB. Inventariar vistas, disparadores, rutinas y eventos por tipo, con el usuario de alcance mínimo de la ventana privada. Para cotejo restaurable usar recuentos exactos y agregados de dominio en el punto de corte, sin volcar datos a logs.

```sql
SELECT COALESCE(ENGINE, 'VISTA') AS motor, COUNT(*) AS objetos,
       COALESCE(SUM(DATA_LENGTH + INDEX_LENGTH), 0) AS bytes_estimados
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
GROUP BY ENGINE;
```

```sh
df -Pk -- "$u00_stage" "$u00_target"
df -Pi -- "$u00_stage" "$u00_target"
du -sk -- "$u00_release" "$u00_private_disk" "$u00_public_disk"
```

Administración añade al acta bytes y cuota del destino corporativo y de discos externos, ACL, crecimiento, espacio de staging, destino cifrado, importación y temporales del servidor aislado. Dimensionar staging por SQL medido y ficheros más el cifrado concurrente y margen. Dimensionar restauración por paquete, salida extraída, datos MySQL e índices y temporales. Retención por el máximo efectivo de copias distintas de cada conjunto, con margen de crecimiento. Medir tasas con una muestra ficticia o metadatos autorizados y acordar tiempo de pausa, transferencia, importación y verificación por separado. Sin cifra actual se mantiene la parada; los 70 s de pausa y 7 s de importación del 11/12 son un precedente.

**2. Corte coherente.** IT prepara la precopia de los dos discos y almacenes externos en el directorio cifrado dedicado, el inventario de volúmenes, la verificación previa de permisos y la vigilancia de reapertura independiente. Administración y Almacén validan exclusividad y el límite de pausa. En ventana autorizada, bloquear y drenar sólo los escritores WMS, incluidos accesos HTTP, workers, scheduler, integraciones e importaciones efectivamente activos. Tras confirmar cero escrituras incompatibles y ausencia de DDL, completar el delta de documentos y capturar el SQL dentro del mismo intervalo estable. Registrar UTC del punto, release, versiones de servidor/cliente, lista de migraciones, GTID/binlog si aplica como metadato, recuentos, totales y objeciones. Si se desconoce un escritor o se supera el límite, reapertura aprobada y captura rechazada. Confirmar el regreso del servicio con `/login` y con el estado del worker y la cola. `/up` por sí solo no acredita reapertura.

**3. Captura y cifrado.** Plantilla para la fase aprobada, con shell estricto, variables de la orden privada, staging cifrado vacío y permisos restrictivos. Usar cliente MySQL compatible, cuenta de extracción aprobada, esquema nominal, acceso privado y archivo de opciones temporal de permisos mínimos bajo custodia. Confirmar previamente los permisos para los objetos detectados. `--single-transaction` cubre motores transaccionales y exige exclusión de DDL. Si existe un motor no transaccional o falta un objeto esperado, parar y resolver el método antes de aceptar el punto. `--set-gtid-purged=OFF` corresponde a este ensayo de restauración independiente; conservar coordenadas separadas si el plan aprobado requiere PITR. La clave de cifrado de aplicación y la identidad de age se recuperan por sus canales de custodia. Sin valores de acceso en comandos, logs, paquete de evidencias o Git.

```sh
set -euo pipefail
umask 077
mysqldump --defaults-file="$u00_capture_options" --no-login-paths \
  --single-transaction --quick --hex-blob --routines --events --triggers \
  --skip-lock-tables --no-tablespaces --set-gtid-purged=OFF \
  "$u00_database" > "$u00_stage/database.sql"
test -s "$u00_stage/database.sql"
```

Una vez confirmada la captura estable de SQL y archivos, reabrir el WMS mediante el procedimiento autorizado. Antes de empaquetar, archivar la release, la configuración aprobada y los documentos copiados en staging, con inventario de discos y referencia a custodia fuera del paquete. Preservar el tratamiento anterior de copias antiguas, cachés, logs, sesiones, `.git`, `node_modules` y el enlace `public/storage`. Recrear enlaces previstos en el recinto y tratar claves/configuración de acceso mediante custodia. Excluir adjuntos históricos fuera de alcance sólo mediante decisión registrada. El manifiesto de hashes cubre el SQL, el acta y cada fichero. Comparar el total y los caminos con el inventario antes de cifrar.

```sh
(
  cd "$u00_stage"
  test ! -e SHA256SUMS
  find . -type f ! -path './SHA256SUMS' -print0 | sort -z | xargs -0r sha256sum > SHA256SUMS
  sha256sum --strict -c SHA256SUMS --status
)
test ! -e "$u00_cipher"
tar -C "$u00_stage" -czf - . | age -R "$u00_recipient_public" -o "$u00_cipher"
sha256sum -- "$u00_cipher"
```

IT y Administración transfieren sólo el cifrado por su canal aprobado. Comparar SHA-256 y bytes en origen y destino, y custodiar la huella como comprobante separado. La compresión, cifrado y comprobación de la copia externa pueden continuar con el WMS reabierto. El manifiesto, nombres de rutas y volcado permanecen en el recinto privado.

**4. Restauración aislada.** IT prepara imágenes y dependencias antes de introducir datos, volumen nuevo cifrado, destinatario y clave bajo custodia, contenedores con `--network none`, sin puertos publicados, sin sockets del host ni montajes de producción. Sólo socket MySQL dedicado compartido con el verificador aislado. No arrancar cron, workers o scheduler, y configurar destinos ficticios para correo, webhooks y conectores. Iniciar MySQL con `event_scheduler=OFF`. El acta registra `docker inspect` de la red, exposición de puertos y volúmenes exclusivamente del recinto. Recuperar la huella esperada por el canal independiente, verificar cifrado antes de abrirlo y descifrar directo al volumen cifrado. Inspeccionar que el inventario del tar sólo contiene rutas relativas e identificadas sin escapes ni enlaces hacia fuera, y verificar `SHA256SUMS` antes de importar.

```sh
set -euo pipefail
sha256sum -- "$u00_cipher"
age --decrypt -i "$u00_identity_file" "$u00_cipher" | tar -tvzf -
# Tras cotejar la huella y aprobar la lista de entradas:
age --decrypt -i "$u00_identity_file" "$u00_cipher" \
  | tar -C "$u00_restore_root" --no-same-owner --no-same-permissions -xzf -
(cd "$u00_restore_root" && sha256sum --strict -c SHA256SUMS --status)
# Destino comprobado vacío, socket propio y eventos deshabilitados.
mysql --defaults-file="$u00_restore_options" --no-login-paths --protocol=SOCKET \
  --socket="$u00_restore_socket" --database="$u00_restore_schema" \
  < "$u00_restore_root/database.sql"
```

**5. Aceptación y cierre.** IT valida esquema y objetos, tablas, recuentos/relaciones, archivos presentes y hashes, release en el SHA de origen, salud y acceso de lectura a documentos propios y rechazo cruzado. Administración y Almacén cotejan agregados de inventario, reservas, movimientos y operaciones abiertas contra el manifiesto sin registrar datos de terceros. Distinguir operaciones posteriores al punto de corte. Rechazar si hay fallo de importación no explicado, divergencia de SHA, esquema, huella, reconciliación, privacidad o aislamiento. Revocar acceso temporal y usuario de la ventana, verificar que no quedan logins válidos, detener el recinto y desmontar/cerrar cifrado. Retirar temporales claros sólo después de verificar la copia fuera del VPS y registrar la política de eliminación. Conservar cifrado, acta y clave por canales independientes. El acta con responsable y tiempos se eleva a Dirección para decidir la promoción por separado.

[Opciones y privilegios MySQL 8.4](https://dev.mysql.com/doc/refman/8.4/en/mysqldump.html) · [Aislamiento de red Docker](https://docs.docker.com/engine/network/drivers/none/) · [Manual de age](https://github.com/FiloSottile/age/blob/main/doc/age.1.ronn)

## Superficie de la candidata clásica

| Control | Evidencia y comprobación pendiente |
| --- | --- |
| Permisos, 2FA y sesiones | El middleware web valida la versión 2FA por sesión y conserva inscripción optativa y desafío con límite. Permisos de rol, cliente y delegado vigentes en las rutas. `PortalClosureTest` cubre inscripción, recuperación de un uso, revocación y adjuntos. Cotejar con los responsables los roles efectivos y los usuarios 2FA de la ventana sin compartir valores ni materiales de recuperación. |
| API, comprador y consumidores de laboratorio | API v1 tiene puerta conjunta entorno local/pruebas e indicador optativo con valor inicial desactivado; autenticación, permisos de operación y ámbito aplican dentro de ese perímetro. La extensión de portal de integraciones lleva la misma frontera. OM-005 acreditó 22 aserciones con entorno producción simulado, incluida la API cerrada con el indicador forzado. Modo comprador y otros optativos quedan apagados para la candidata clásica. Verificar el entorno efectivo, indicadores, ámbito de naves y consumidores programados con la configuración de release en lectura. |
| Documentos | Descargas propias por cuenta y rutas firmadas temporales del flujo histórico. `ClientGoodsReceiptDocumentTest` cubre expiración, acceso cruzado denegado y disco privado; `PortalClosureTest` cubre informes y expedientes privados. El lector de entradas conserva su fallback histórico al disco público. Los enlaces DECA del flujo histórico tienen su canal previsto. Cotejar por metadatos los discos reales y el enlace web de almacenamiento para descartar exposición de adjuntos privados, sin abrir documentos ni URLs privadas. |
| Secretos y artefactos | Cotejo de archivos versionados y patrones de claves privadas y tokens conocidos en el árbol, sólo nombres de coincidencia. Cero coincidencias en esos patrones. Sólo `.env.example` y `.env.testing` versionados, sin delta frente a main. El perfil de pruebas usa SQLite en memoria y correo en memoria. Cero dumps o claves con extensiones inventariadas. Verificar en preflight que el webroot sea `public/` y que artefacto y volúmenes excluyan material privado. El cotejo cubre el árbol Git, no el historial completo ni la configuración efectiva del servidor. |
| Migraciones | 38 adiciones frente a main, cero cambios o bajas de migraciones anteriores e identidad del esquema con el ciclo acreditado `90 → 128 → 90 → 128`. Conservar `stock_pallets`, trazabilidad y permisos por ámbito. Para avanzar, la matriz de migración exige orden y artefacto fijo, preflight de motor y bloqueos, responsables y reconciliación. Ante incidente, retorno de código compatible con esquema expandido. Un rollback destructivo con escrituras nuevas queda fuera. [Inventario y retorno](UBIKA_CORTE5_MIGRACIONES.md) |
| Dependencias | Dos paquetes PHP añadidos por 2FA, `pragmarx/google2fa` 9.1.0 y `paragonie/constant_time_encoding` 3.1.5. `package-lock.json` coincide con main y npm devolvió cero avisos. El lock inicial de Composer tenía 40 avisos. El lock efectivo de esta rama tiene cero y superó el foco. Llevar sólo ese lock al corte conjunto. |

El corte `723d6a3` coincide con `bff745ff` en código, tests, configuración y locks. Los arneses de recuperación y el esquema coinciden con la evidencia OM-002. Se reutilizan las suites y restauraciones previas para ese árbol y se añade el foco indicado para el lock nuevo. Se revisó la sintaxis del guion operativo con `bash -n`, las opciones de ambos clientes MySQL 8.4 con `--help` en contenedores sin red ni servidor y el delta con `git diff --check`. Ningún comando de copia, pausa o restauración real se ha ejecutado. Los pendientes de API y módulos opcionales se contienen con su activación cerrada. La incorporación al corte, la copia/restauración real U00 y el preflight siguen pendientes para la promoción clásica.

**Continuación DEC-001/002/003.** Recuperar este SHA en worktree exclusivo y cotejar código, ajenos, main y Forge por relevo. Hilo Maestro coordina primero la resolución de Composer y su foco con el propietario del lock. IT, Administración y el custodio elevan la evidencia pendiente de U00 a Dirección para una ventana distinta de P0. Mantener el expediente y sus comprobantes recuperables. Ninguna orden de ejecución real con este documento.
