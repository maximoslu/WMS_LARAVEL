# U15.2 y U15.3 técnica · Carga, recuperación y restauración · Hilo 4

Administración / TRABAJO. Preparación desde el último cuarto corte publicado `608c691f47ce0995c135d1b8117003f65172099f`, en worktree con origen `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. La ejecución final requiere el SHA conjunto estable confirmado por Hilo 3. El principal estaba en `39d4212` con seis cambios versionados y archivos ajenos sin seguimiento. CASA no está accesible desde este equipo. GitHub main `997556d` y Forge `86145444` cotejados directamente en lectura. El respaldo real y la publicación quedan en Hilo 3.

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
