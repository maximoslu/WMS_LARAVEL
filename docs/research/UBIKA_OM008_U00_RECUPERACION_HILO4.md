# OM-008 · Recuperación final sintética U00 · Hilo 4

18/12/2026, 22:13 Madrid · Administración · TRABAJO. Base `f1d3fac3c6a86c4130220b5268c4765dc7fe8b3f`, sólo documentación sobre el código probado `48efe560152032b3756beb21cf685746c2fe5555`. Orden `754cbcf4` y cierre OM-007 `8c38d809` consultados como referencias. Rama `codex/ubika-om008-4-hilo4`, worktree exclusivo y Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. GitHub main `997556d`; Forge `86145444` Deployed según el cotejo OM-007. Principal `39d4212` con seis cambios versionados y 3.865 entradas ajenas sin seguimiento preservadas. CASA sin verificación.

## Ensayo

Se reutiliza el arnés de OM-002. El perfil OM-008 debe restaurar el árbol actual de migraciones, SQL y ambos discos de un origen generado dentro del laboratorio. El exportador sólo dispondrá de la clave pública. MySQL y el verificador se ejecutarán sin red, con sockets propios. El puerto 33814 está reservado y libre. Manifiesto privado con SHA de código, SQL, filas, archivos y resumen; al expediente se trasladan sólo resultados agregados.

**Interfaz con Hilo 1.** El perfil usa el esquema `wms_om008_hilo4` y los sockets `/om008-seed/mysql.sock` para el origen y `/om002-socket/mysql.sock` para el destino, en contenedores sin red ni publicación de puertos. La CLI de Hilo 1 ejecuta `capture … expanded` y `compare`. Con `-WithStockReconciliation`, se cifra el NDJSON de origen junto al SQL y a los documentos, se verifica su SHA-256, se vuelve a capturar en el destino y se exige salida 0 del comparador. El detalle se conserva dentro del recinto. El arnés aplica además hash de filas completas, comparación del inventario de esquema y descargas con los permisos del WMS.

```powershell
pwsh -NoLogo -NoProfile -File tests/Support/Invoke-Om002SyntheticRecovery.ps1 -Round OM008
pwsh -NoLogo -NoProfile -File tests/Support/Invoke-Om002SyntheticRecovery.ps1 -Round OM008 -WithStockReconciliation
```

La segunda ejecución requiere los tres ficheros de soporte publicados por [Hilo 1 en `fcf0ed7`](https://github.com/maximoslu/WMS_LARAVEL/commit/fcf0ed7a95b2111e6366f7fa5f10e6c7378cd527). Maestro los integra desde la rama de su propietario. El perfil OM-002 conserva su entrada original.

### Resultado

**Recuperación y conciliación conformes.** MySQL 8.4.13 y verificador PHP 8.4.3. Origen y destino usaron red `none` y sólo sockets. El exportador carecía de clave privada. Coincidieron las huellas del paquete transferido, SQL, filas, documentos y NDJSON, y **3.446 registros de metadatos estructurales**. El comparador recorrió **25 tablas y 24 filas** con salida 0 y resumen `{}`. Ambas capturas NDJSON tienen la misma huella. Se restauraron 128 migraciones, 24 unidades físicas, 9 reservadas, dos movimientos, dos pedidos y una operación facturable histórica. Se verificaron dos PDF privados y un avatar público, salud 200, descargas propias 200/200 y cruzadas 403/403.

| Fase medida | Segundos |
| --- | ---: |
| Preparar y sembrar el origen | 77,80 |
| Captura SQL, documentos y conciliación | 9,13 |
| Identidad ficticia y cifrado | 3,12 |
| Copia y huella | 0,02 |
| Descifrado y cotejo de manifiesto | 0,62 |
| Arranque del recinto de recuperación | 11,89 |
| Importación SQL | 6,83 |
| Verificación y segunda conciliación | 16,46 |

**48,07 s** desde el inicio de captura hasta la validación. SQL 276.778 bytes, documentos 2.712 bytes, tar 305.152 bytes, cifrado 35.003 bytes. Artefactos locales 1.399.139 bytes y MySQL destino 239.022.080 bytes asignados, incluidos archivos internos. Son medidas de la muestra ficticia y no estiman cuota o tiempos reales. Los contenedores propios quedaron detenidos. El NDJSON, las identidades y el resto de artefactos quedan sólo en el recinto local.

El primer ensayo encontró un tercer cliente aleatorio creado por la fábrica de proveedores. Se vinculó cada proveedor a su titular y se añadió el control de composición al preparar y verificar el conjunto. El ensayo repetido y el recorrido combinado pasaron. El cambio es exclusivo del laboratorio; no se modificaron aplicación, dependencias ni migraciones.

El recorrido combinado usó inicialmente la clase de captura de Hilo 1 por el PDO limitado del fixture. Tras publicarse `fcf0ed7`, se repitieron sólo las dos capturas y la comparación con la CLI definitiva y los mismos contenedores. Ambas capturas fueron idénticas byte por byte a las del recorrido cifrado, con salida 0 y resumen `{}`. Se eliminaron del worktree las copias temporales del comparador y volvieron a detenerse los servicios propios.

### Cotejo final del SHA integrado · 22:35 Madrid

Se ejecutó una vez el comando con `-Round OM008 -WithStockReconciliation` sobre el SHA exacto `fbe4d721484dd8f5d029fa592391e7a118a91aff` del Git común de TRABAJO. El lock coincidía con el laboratorio propio. El origen y el destino usaron red `none`. Pasaron huellas de filas, estructura, SQL, NDJSON y ambos discos. La conciliación devolvió 0 en **25 tablas y 24 filas**. Coincidieron 128 migraciones, 24 unidades, 9 reservadas, dos movimientos y tres documentos. Salud 200, PDF propios 200/200 y cruzados 403/403.

Cifrado **35.044 bytes**, SQL 276.718 bytes y artefactos locales 1.398.984 bytes. Preparación 63,42 s, recorrido desde captura a validación **26,82 s**, importación 4,48 s. Medidas de laboratorio. La ejecución terminó en código 0, se detuvieron los contenedores propios y el worktree volvió limpio a su rama. GitHub mostraba `1200a12f` como punta de la rama del Maestro al cotejar, ancestro del SHA local ensayado. Esta actualización publica únicamente el comprobante agregado.

## Auditoría defensiva inicial

Composer 2.11.4 verificado, con y sin desarrollo, **0 avisos** sobre el lock integrado. npm, **0 avisos**. Cotejo del árbol versionado por patrones de claves privadas y tokens reconocibles, **0 coincidencias**, con perfil de prueba y de ejemplo como únicos `.env*` versionados. El cotejo cubre el árbol Git y esos patrones. No consulta configuración del servidor ni el historial completo. SQLite de puertas clásicas, 2FA, revocación y documentos **50/282**. Pint del fixture y diff conformes.

## Hoja técnica para la decisión U00

| Responsable | Evidencia previa a la acción |
| --- | --- |
| Jorge y custodio | Acreditar operador autorizado y suplente, acceso alternativo probado en el proveedor y recuperación desde la vía privada de la clave con una muestra ficticia. Registrar sólo fecha, responsable y resultado. P0 PHP conserva una decisión y un resguardo independientes. |
| Administración e IT | Confirmar destino corporativo, permisos mínimos del operador, cuota, crecimiento y espacio para staging, copia cifrada, restauración y temporales de MySQL. Verificar recinto cifrado con red saliente cerrada, sin puertos, cron, workers, correo ni conectores reales. |
| IT y Almacén | Registrar SHA de origen, esquema, discos, punto UTC y escritores. Preparar control de reapertura y retorno. Condicionar la pausa máxima de cinco minutos a tiempos medidos y drenaje efectivo. Si el corte consistente no es alcanzable dentro del límite, reabrir el circuito anterior y rechazar la captura. |
| IT y Hilo Maestro | Aplicar el [guion revisado OM-006](UBIKA_OM006_U00_SEGURIDAD_RELEASE_HILO4.md#guion-operativo-u00-para-it-tras-autorización-separada) para capturar BD y documentos en el mismo intervalo, cifrar, verificar fuera del VPS y restaurar en el recinto previsto. Cotejar integridad, documentos propios, exclusión cruzada y conciliación granular de todos los clientes, incluidos EDELVIVES y TI-AUTOMOTIVE, dentro de la autorización posterior. |
| IT y Administración | Cerrar el recinto, retirar el acceso de ventana y acreditar revocación, retirada de temporales claros y custodia independiente de cifrado y clave. Dirección evalúa después SHA y promoción. Ante fallo de release, retorno de código compatible con esquema expandido y conciliación; cualquier recuperación de datos requiere su propio alcance. |

El corte real sigue cancelado en OM-008. Los tiempos y tamaños de laboratorio describen la muestra ficticia y el equipo usados.

**DEC-001/002/003.** Recuperar la rama en worktree propio, cotejar origen, ajenos, main y Forge por relevo. Completar el ensayo en sintéticos y publicar métricas, resultados y condiciones U00. El cierre OM-007 permanece vigente para producción.
