# U00-I04 · Restauración real validada

**Seguimiento del 12/12/2026.** Copia y restauración verificadas. Sigue pendiente acreditar la custodia independiente de la clave. La publicación de esta revisión se verifica comparando el commit de GitHub con el despliegue de Forge y el informe de retorno del 12/12. No dar por verificado el despliegue solo por tener este documento.

## Copia utilizada

Se restauró el paquete cifrado del 11/12 fuera del servidor. Se verificó el manifiesto de 43.765 archivos antes de arrancar la copia.

Los detalles de la captura del WMS y la pausa autorizada de 70 segundos están en el [informe de copia real](UBIKA_U00_I04_COPIA_REAL_2026-12-11.md).

## Laboratorio cifrado y aislado

Se resolvió el bloqueo de EFS/Windows Home usando Ubuntu 24.04 ya instalado en WSL2. Se instaló `cryptsetup-bin` desde los repositorios de Ubuntu y se creó exclusivamente una imagen nueva de 4 GiB en almacenamiento privado. No se formateó ningún disco existente ni se cambió la edición/configuración de cifrado global de Windows.

Volumen LUKS2, AES-XTS con clave de 512 bits, clave aleatoria de 64 bytes protegida con DPAPI. Se comprobó primero cierre/reapertura y lectura/escritura desde Docker con datos ficticios. El descifrado real fue directo al volumen cifrado, sin archivo claro intermedio en Windows. Los 43.765 hashes del paquete extraído coincidieron antes de preparar la aplicación de ensayo.

MySQL local **8.4.13**, imagen existente `mysql:8.4`, y PHP CLI **8.4.3** de la imagen DDEV existente. Son versiones compatibles de las mismas ramas, no una reproducción exacta de los parches productivos (MySQL 8.4.9/PHP 8.4.28). Cada contenedor se ejecutó con **network none**, sin puertos publicados, sin Docker socket, con raíz de solo lectura y datos/temporales persistentes en LUKS. MySQL sin TCP, eventos desactivados y sin binlog. Sin workers, cron ni scheduler de aplicación.

La aplicación utilizó una `.env` local nueva: base de pruebas mediante socket Unix, contraseña generada exclusivamente para el laboratorio, correo `array`, sesiones/caché `array`. Se conservó la APP_KEY de recuperación para el ensayo; no se reutilizaron credenciales productivas de conexión ni configuración externa activa. La configuración productiva archivada permaneció separada del código ejecutado. La ausencia de red impedía cualquier llamada externa incluso si se leyeran ajustes almacenados en la base copiada.

## Importación e integridad

Importación SQL del 11/12 **22:32:45–22:32:52 Europe/Madrid** (`21:32:45Z–21:32:52Z`), 7 segundos. Se comprobó base de destino nueva y ausencia de órdenes de cambio a la base productiva en el dump. No se ejecutaron migraciones, seeders ni suites con `RefreshDatabase`.

El primer intento de disponibilidad detectó que `mysqladmin ping` podía responder antes de que terminase la inicialización de credenciales. Se corrigió el requisito del ensayo a proceso MySQL definitivo y consulta SQL autenticada antes de importar. La importación final terminó sin errores; aparecieron **29 avisos 1681** por ancho de presentación de enteros obsoleto. No se modificó el dump ni se corrigieron datos para ocultarlos.

| Comprobación | Resultado |
|---|---:|
| Tablas restauradas y `CHECK TABLE` correcto | 46 |
| Filas restauradas, iguales al manifiesto del corte | 20.257 |
| Tablas con diferencia de recuento | 0 |
| Relaciones de clave foránea comprobadas | 79 |
| Registros huérfanos | 0 |
| Archivos de documentos restaurados con hash coincidente | 233 |
| Referencias a adjuntos de entradas, todos presentes | 97 |
| PDF DECA con SHA-256 coincidente con la base | 123 |
| Adjuntos ausentes o PDF DECA alterados | 0 |

La APP_KEY recuperada superó una prueba de cifrado/descifrado de un valor de ensayo. No se identificaron columnas de modelo cifradas en el código revisado; no se afirma haber descifrado registros históricos cifrados que no se han identificado.

## Aplicación y documentos

Se creó una cuenta ficticia únicamente en una transacción de la base restaurada, con rol superadmin y contraseña aleatoria. La autenticación fue correcta. Se ejercitó el kernel HTTP de Laravel dentro del contenedor sin red:

- Login, dashboard, stock, entradas y listado DECA: **HTTP 200**.
- Descarga de un adjunto de entrada y un PDF DECA: **HTTP 200**, contenido con hash coincidente con el archivo/base correspondiente.
- Se revirtieron la cuenta ficticia y todas las escrituras de auditoría de la transacción. Después se repitieron los recuentos, claves foráneas y comprobaciones de adjuntos: mismos resultados, 20.257 filas.

Estas son comprobaciones del backend y respuestas HTTP de la copia; no constituyen una revisión visual de todas las pantallas. No se hicieron movimientos reales ni envíos de correo.

## Cierre del laboratorio y evidencias

Los contenedores del ensayo se detuvieron y retiraron. Docker mantenía montajes auxiliares del volumen: se identificaron por el dispositivo LUKS y se desmontaron solo los correspondientes a este ensayo, sin desmontajes forzados ni almacenamiento ajeno. Finalmente se cerró LUKS y se comprobó la ausencia del mapeo y de contenedores de ensayo. La imagen permanece cifrada y cerrada; no hay aplicación de restauración escuchando ni MySQL de ensayo activo.

El 12/12 se cotejaron el paquete cifrado y los resúmenes privados de integridad, acceso HTTP y cierre. No se repitió la restauración.

## Última condición de cierre

- [x] Copia real externa cifrada, autenticada y con manifiesto verificado.
- [x] Restauración MySQL real, relaciones, documentos, autenticación y respuestas HTTP comprobadas.
- [x] Producción preservada, acceso SSH revocado y laboratorio cifrado cerrado.
- [ ] Custodia independiente de la clave verificada por el responsable.

Custodia independiente pendiente. El intento anterior se canceló y no consta una comprobación válida posterior. En TRABAJO, verificar la copia de la clave desde el soporte independiente mediante el asistente local. Registrar únicamente el resultado y la fecha. Conservar los intentos previos. En CASA, no deducir la custodia por la existencia del archivo maestro. No iniciar U01.
