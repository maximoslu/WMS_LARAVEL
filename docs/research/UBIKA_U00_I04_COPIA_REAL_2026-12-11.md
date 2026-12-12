# U00-I04 · Evidencias de la copia real externa

**Seguimiento del 12/12/2026.** Copia y restauración verificadas. Sigue pendiente acreditar la custodia independiente de la clave. La publicación de esta revisión se verifica comparando el commit de GitHub con el despliegue de Forge y el informe de retorno del 12/12. No dar por verificado el despliegue solo por tener este documento. [Restauración aislada](UBIKA_U00_I04_RESTAURACION_2026-12-11.md).

## Autorización y protección de producción

La autorización cubrió una ventana de hasta cinco minutos y acceso temporal limitado al período de la intervención. Se comprobó la identidad del servidor antes de conectar.

Base de la captura: `ef5508e1841f44f4263a7b9d5c461f04e21971b0`, release `85400660`. PHP 8.4.28, Laravel 12.76.0 y MySQL 8.4.9. Se confirmó espacio libre de unos 37 GiB, carga baja, 46 tablas InnoDB, sin vistas/triggers/rutinas/eventos observados y permisos de exportación suficientes mediante un dump de esquema a `/dev/null`. No hubo cambios de aplicación, migraciones, actualización de paquetes productivos ni reinicio del VPS.

## Ventana y coherencia

- Inicio: **06:19:31 Europe/Madrid** (`05:19:31Z`). Fin: **06:20:41** (`05:20:41Z`). Duración: **70 segundos**.

- Mantenimiento del WMS sin bypass, espera de 65 segundos para drenar peticiones (FPM tiene `request_terminate_timeout=60`), cola vacía y parada del único proceso de cola del WMS.
- Las cinco tareas programadas fueron revisadas en el release real: ninguna usa ejecución durante mantenimiento. El modo mantenimiento las excluye; no se modificó el cron global ni se pararon servicios de otros sitios.
- Dump transaccional completo y captura de documentos/configuración mientras no había escritores del WMS. Punto registrado en el manifiesto DB: **06:20:38** (`05:20:38Z`). SHA de release verificado antes y después.
- Trampa de reapertura y vigilancia independiente a 250 segundos preparadas antes de la pausa. Reapertura normal, sin necesitar el rescate automático. Compresión, cifrado y transferencia posteriores con producción ya abierta.
- Durante la pausa `/login` devolvió 503; después devolvió 200. `/up` puede seguir devolviendo 200 durante mantenimiento y por sí solo no acredita que el acceso web esté abierto.
- Tras reabrir: maintenance=false, worker RUNNING, 75 migraciones sin pendientes, cero trabajos pendientes/fallidos. Copia saneada diaria ID 597 sigue intacta; este paquete operativo no aparece como full-system en la tabla de backups de la aplicación.

## Paquete y verificaciones

Se verificó la transferencia de 102.740.710 bytes mediante SHA-256. La copia cifrada guardada en TRABAJO mantuvo la misma huella al cotejarla el 12/12. El manifiesto y las ubicaciones de custodia se mantienen fuera del repositorio.

- Cifrado con age 1.4.0 para el destinatario público preparado; la identidad privada no viajó al servidor. Binario Linux desde publicación oficial, con huella verificada, en carpeta operativa temporal fuera de la aplicación.
- Incluye dump MySQL completo sin saneado, **233 documentos privados/públicos**, `.env`, configuración efectiva de Laravel (incluida APP_KEY), código/release, vendor, lockfiles, assets compilados, configuración Nginx/FPM/worker, calendario de tareas y manifiestos.
- Dump SQL: **8.634.505 bytes**, 46 tablas; manifiesto del corte con **20.257 filas** agregadas. El ensayo posterior confirmó esos recuentos.
- Hash externo coincidente servidor/PC; descifrado autenticado completo; lectura del tar en memoria y **43.765 hashes internos coincidentes**. Presencia de APP_KEY efectiva, `.env`, locks y terminación correcta del dump comprobada sin mostrar contenidos sensibles. No se extrajeron archivos reales en claro al disco local.
- Exclusiones documentadas dentro del paquete: backups anteriores, `.git`, node_modules, cachés/logs/sesiones regenerables y enlace public/storage. Certificados TLS del servidor se reemitirían con Forge; no se copiaron claves SSH privadas del servidor. No es una imagen completa del VPS ni una copia de otros sitios.

Se retiraron los datos temporales en claro tras verificar el paquete externo. La copia integral cubre el WMS y no equivale a una imagen del VPS.

## Acceso retirado y claves

La clave temporal fue retirada desde Forge al terminar; la pantalla volvió a **No SSH keys yet**. Nueva conexión con esa misma clave: **Permission denied (publickey), código 255**. No queda acceso temporal activo ni sesión SSH persistente.

En TRABAJO, verificar la copia de la clave desde el soporte independiente mediante el asistente local. Registrar únicamente el resultado y la fecha. Conservar los intentos previos. En CASA, no deducir la custodia por la existencia del archivo maestro. No iniciar U01.
