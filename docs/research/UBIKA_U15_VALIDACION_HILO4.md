# U15.2 y U15.3 técnica · Carga, recuperación y restauración · Hilo 4

Administración / TRABAJO. Preparación desde el cuarto corte `608c691`. El arnés propio se trasladó al quinto corte estable `0bce6d86e1946e6de5775f3e0cc43893ec62a526`, confirmado y publicado por Hilo 3. El worktree tiene origen `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. El principal estaba en `39d4212` con seis cambios versionados y archivos ajenos sin seguimiento. CASA no está accesible desde este equipo. GitHub main `997556d` y Forge `86145444` cotejados directamente en lectura. El respaldo real y la publicación quedan en Hilo 3.

## Matriz y fuentes

| Escenario | Comprobación o fuente reutilizable |
| --- | --- |
| Operarios simultáneos, búsquedas, listados y pantallas críticas | Cuatro procesos PHP separados, dos clientes, cuatro naves, 800 artículos, 8.000 partidas, 800.000 unidades y 1.200 pedidos históricos con una línea. 20 muestras por operario tras una ronda de calentamiento. Tres rutas API y tres pantallas/variantes web. Contabiliza estado, contenido, p50, p95, máximo y memoria pico. |
| Reserva en la misma partida y matrícula | `GuidedPickingConcurrencyTest`, `AdvancedPickingConcurrencyTest` y los guardas de concurrencia de las pruebas preexistentes. Contrastar cantidad física, unidades retenidas y comprobante tras la carrera. |
| Doble lectura, PDA interrumpida y reanudación | `PdaConfirmationConcurrencyTest`, `GuidedPdaReceiptTest`, `PdaIdentityTest`, `tests/Unit/js/pda-confirmation.test.js`, `pda-reading.test.js` y `receipt-pda.test.js`. Separar reintento tras respuesta perdida de conectividad física. |
| Reintento de recepción, preparación y expedición | `GuidedPdaReceiptConcurrencyTest`, `GuidedPickingConcurrencyTest`, `IntegrationLabTest` y `DispatchManifestTest`. Verificar unicidad del comprobante y saldo. |
| Cola persistente, webhook y respuesta ambigua | Restaurar un pedido pendiente. Reiniciar el trabajador entre comandos, observar el fallo temporal y recuperar al vencer el plazo. `IntegrationConnectorsTest` cubre etiqueta, cancelación y retorno simulados. |
| Trabajos programados y cargos/documentos | `PortalClosureTest::test_scheduled_reports_are_private_and_retries_create_one_report_with_own_preference` y `LogisticsBillingConcurrencyTest`. Usar los comandos focalizados. |
| Autorización en rutas, servicios, documentos y exportaciones | Hilo 6 cubre alta/edición, titular, delegado y comprador, permisos de Administración, documentos, revocación y 2FA con recuperación. Hilo 4 verifica sesión PDA, credencial de integración, exportación transversal y aislamiento de U14. |
| Restauración y datos históricos | Copiar el esquema sintético completo y el almacenamiento privado de laboratorio. Verificar identidad de ambas bases por volcado ordenado y comprobar el SHA de la evidencia. La actualización histórica de Hilo 3 es evidencia de base. Acreditar el delta nuevo sólo sobre su conjunto estable. |

## Entorno y reproducibilidad

MySQL en Docker de laboratorio, etiqueta `maximo.wms.lab=u15-hilo4`, imagen local `mysql:8.4`, puerto `127.0.0.1:33715`. Los comandos requieren checkout aislado, dependencias, sin `.env` ni caché de configuración. Se permite el perfil de pruebas versionado si coincide con HEAD. Todos los ejemplos usan datos sintéticos.

```powershell
. ./tests/Support/U15Lab.ps1 load
$env:LARAVEL_STORAGE_PATH = Join-Path (Get-Location) 'storage/logs/u15-load-files'
New-Item -ItemType Directory -Force "$env:LARAVEL_STORAGE_PATH/logs","$env:LARAVEL_STORAGE_PATH/framework/views" | Out-Null
php artisan migrate --force
npm run build
php tests/Support/run-u15-load-mysql.php seed
php tests/Support/run-u15-load-mysql.php profile
./tests/Support/Restore-U15Synthetic.ps1
```

El perfil ejecuta middleware, controlador, consultas y renderizado de Laravel desde su kernel en procesos separados. La autenticación web de los cuatro procesos se prepara con usuarios ficticios del alcance asignado. La API utiliza el middleware y credenciales sintéticas. La medición excluye Wi-Fi, latencia HTTP entre equipos, Vite en desarrollo y dispositivos reales. Su distribución es determinista y tiene una línea por pedido, por lo que tampoco representa pedidos masivos con muchas líneas. Comparar únicamente mediciones del mismo entorno y carga.

Para reproducir las carreras existentes sin cambiar sus guardas, preparar un segundo contenedor MySQL etiquetado `maximo.wms.lab=u15-hilo4-races`, nombre `maximo-h4-u15-races`, con las publicaciones `127.0.0.1:33320`, `33327`, `33452`, `33671`, `33691` y `33694` sobre su puerto 3306. Comprobar antes que los puertos estén libres. Ejecutar `./tests/Support/Invoke-U15Race.ps1 -Scenario reservas` y repetir para `pda`, `recepcion`, `picking`, `avanzado`, `facturacion` e `integraciones`. Cada prueba migra su esquema de laboratorio y conserva los guardas originales.



## Prueba de carga y corrección

Cuarto y quinto cortes se mantuvieron separados. Los resultados acreditados corresponden a código de `0bce6d8` más este delta. La referencia de Hilo 3 avanzó a `e1b1afc` durante el ensayo con cambios limitados al registro y al procedimiento de recuperación.

El reloj se mide desde la entrega de la petición al kernel hasta el final de su respuesta, con contenido comprobado. Host de TRABAJO, Intel i9-11900H de 8 núcleos y 16 hilos, PHP 8.4.22 y MySQL 8.4.13 con buffer pool de 128 MiB. Una muestra puntual durante el ensayo registró 532 MiB y 33 % de CPU en el contenedor. Los trabajadores usan cachés de Blade separadas para evitar que la compilación inicial de Laravel en Windows contamine la medición. La temperatura de la base y los trabajos concurrentes del host pueden cambiar los tiempos.

En la reproducción de 16 muestras por ruta, Stock repetía la resolución de nivel de rol al renderizar cada fila de la tabla y la vista móvil. Se trasladó el cálculo al controlador, una vez por petición. La ruta mantiene la política de permisos y los botones de los mismos roles. El listado pasó de 139 a 37 consultas por petición y la búsqueda de 79 a 37. La regresión compara páginas de 25 y 50 filas y verifica lo que ven Almacén y Administración. El p95 del listado de la muestra corta fue 2,62 s antes y 2,71 s después. La carga simultánea de otros ensayos durante la muestra impide atribuir una mejora de latencia al cambio. La reducción de consultas sí se observó en todas las peticiones de ambos lotes.

## Autorización y continuidad de datos

Hilo 6 conserva la validación funcional de Administración, portal, 2FA y recuperación de un uso. La cobertura propia sobre el conjunto incluye caducidad y revocación del dispositivo, PIN y sesión PDA, credenciales de integración limitadas, accesos cruzados de cliente, el ámbito de nave en operaciones y formación, documentos del circuito y exportación oficial de stock en CSV, XLSX y PDF. Los alcances históricos de los roles internos de Stock permanecen vigentes. La matriz integrada verifica ambos roles y deja cualquier cambio de política al propietario de ese circuito. Formación conserva el modo de laboratorio y sus escrituras quedan en las tablas de práctica.

La restauración copió el esquema MySQL completo de 126 migraciones, 2,50 MB, y el fichero privado ficticio. Copia en 3,46 s. Importación, extracción, segundo volcado y cotejo en 28,36 s. Se verificaron 800.000 unidades, 1.200 pedidos y la operación pendiente antes de consumirla. SHA-256 canónico de ambos volcados `21B95BD45E022F317CD545C5192D37406E7610D0DEDB7F0A37379F156EDF3A7D`. El canon conserva datos, columnas, claves y collations. Admite únicamente que MySQL explicite el juego de caracteres de una columna cuando ya consta en su collation. La evidencia privada conservó su hash. Después de la restauración, cuatro invocaciones de trabajadores nuevos procesaron un pedido una sola vez, recuperaron un solo webhook en su segundo intento y dejaron cero movimientos. Las copias, configuraciones de prueba y registros detallados permanecen en el laboratorio de TRABAJO.

Hilo 3 acreditó `90 → 126 → 90 → 126` en MySQL sintético con once conjuntos históricos y saldos y reservas conservados. Se reutiliza esa prueba de actualización y reversión. Hilo 4 repitió los casos cruzados de perfiles históricos y alta, preparación y expedición con datos ficticios. El ensayo U15 no acredita tiempos de recuperación del respaldo real, carga de redes físicas ni una exportación integral de todos los archivos de clientes. [Evidencia histórica de Hilo 3](UBIKA_CORTE5_PUBLICACION.md)



### Medición final en laboratorio

480 peticiones medidas en 74,98 s, más sus seis peticiones de calentamiento por operario. Cada ruta tuvo 80 muestras y cero errores de estado o contenido. Memoria pico de PHP, 90 MiB en cada uno de los cuatro procesos.

| Ruta | p50 ms | p95 ms | Máximo ms | Consultas por petición |
| --- | ---: | ---: | ---: | ---: |
| API catálogo | 29,21 | 39,63 | 100,96 | 6 |
| API existencias | 43,25 | 54,68 | 93,13 | 11 |
| API pedidos | 34,23 | 43,69 | 49,64 | 6 |
| Stock, listado | 1.904,54 | 2.324,61 | 2.719,86 | 37 |
| Stock, búsqueda | 833,27 | 1.046,60 | 1.425,12 | 37 |
| Pedidos, listado | 268,37 | 435,19 | 610,72 | 18 |

Stock sigue siendo la pantalla más lenta del ensayo. La medida incluye el HTML generado por Laravel y excluye transporte de red, pintado en Chrome y lectores físicos. No se ha fijado un SLA de producción a partir de este escenario.



## Veredicto y relevo

- Foco propio en SQLite y MySQL aislados, **58 pruebas y 1.324 aserciones por motor**, incluido el trabajo programado de informes, sus reintentos y su documento privado. Regresión de Stock y compatibilidad cruzada, **11 pruebas y 238 aserciones por motor**.
- Carreras MySQL, **11 pruebas y 91 aserciones**, más dos ensayos directos de reserva. PDA 1/14, recepción 1/9, picking 3/24, picking avanzado 3/15, facturación 1/5 e integración 2/24. Los dos ensayos directos verifican una única reserva para dos pedidos que compiten por 100 unidades y una única reserva con el mismo UUID. La matriz comprueba movimientos, comprobantes, cargos y etiquetas en el nivel donde se originan. JavaScript de PDA, **20 casos**, con pérdida de respuesta antes y después del commit y recuperación del UUID.
- Suite general Laravel SQLite, **1.335 casos y 12.865 aserciones, sin fallos y con una omisión heredada** del contrato de picking con tabla simulada. Vite **88 módulos**. Pint del delta PHP y revisión del diff conformes.
- U15.2 técnica conforme en laboratorio para el volumen y los procesos ensayados. U15.3 técnica conforme para los controles y la copia descritos. Hilo 6 conserva la validación operativa de Administración/portal. Hilo 3 conserva el respaldo real y el cierre conjunto. Quedan fuera de esta acreditación el rendimiento en producción, los lectores y la red física, y el ensayo del respaldo real.
- DEC-001. En CASA o en el siguiente corte de Hilo 3, verificar equipo, origen, rama, SHA, GitHub y Forge. Preservar el principal y los cambios de terceros. DEC-002. Recuperar `codex/ubika-u15-validacion-hilo4` en un worktree y usar los perfiles de laboratorio documentados para registrar únicamente pruebas nuevas. DEC-003. Incorporar sólo el delta U15 al corte autorizado, cotejar el resultado funcional de Hilo 6 y preparar el ensayo físico. La promoción y el respaldo real requieren la ventana de Hilo 3.
