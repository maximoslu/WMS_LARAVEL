# OM-008 · Recuperación final sintética U00 · Hilo 4

18/12/2026, 22:13 Madrid · Administración · TRABAJO. Base `f1d3fac3c6a86c4130220b5268c4765dc7fe8b3f`, sólo documentación sobre el código probado `48efe560152032b3756beb21cf685746c2fe5555`. Orden `754cbcf4` y cierre OM-007 `8c38d809` consultados como referencias. Rama `codex/ubika-om008-4-hilo4`, worktree exclusivo y Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. GitHub main `997556d`; Forge `86145444` Deployed según el cotejo OM-007. Principal `39d4212` con seis cambios versionados y 3.865 entradas ajenas sin seguimiento preservadas. CASA sin verificación.

## Ensayo

Se reutiliza el arnés de OM-002. El perfil OM-008 debe restaurar el árbol actual de migraciones, SQL y ambos discos de un origen generado dentro del laboratorio. El exportador sólo dispondrá de la clave pública. MySQL y el verificador se ejecutarán sin red, con sockets propios. El puerto 33814 está reservado y libre. Manifiesto privado con SHA de código, SQL, filas, archivos y resumen; al expediente se trasladan sólo resultados agregados.

**Interfaz con Hilo 1.** El perfil usa el esquema `wms_om008_hilo4` y los sockets `/om008-seed/mysql.sock` para el origen y `/om002-socket/mysql.sock` para el destino, en contenedores sin red ni publicación de puertos. El comparador usa `capture … expanded` y `compare`. Con `-WithStockReconciliation`, se cifra el NDJSON de origen junto al SQL y a los documentos, se verifica su SHA-256, se vuelve a capturar en el destino y se exige salida 0 del comparador. El detalle se conserva dentro del recinto. El arnés aplica además hash de filas completas, comparación del inventario de esquema y descargas con los permisos del WMS.

## Auditoría defensiva inicial

Composer 2.11.4 verificado, con y sin desarrollo, **0 avisos** sobre el lock integrado. npm, **0 avisos**. Cotejo del árbol versionado por patrones de claves privadas y tokens reconocibles, **0 coincidencias**, con perfil de prueba y de ejemplo como únicos `.env*` versionados. El cotejo cubre el árbol Git y esos patrones. No consulta configuración del servidor ni el historial completo. SQLite de puertas clásicas, 2FA, revocación y documentos **50/282**. Pint del fixture y diff conformes.

**DEC-001/002/003.** Recuperar la rama en worktree propio, cotejar origen, ajenos, main y Forge por relevo. Completar el ensayo en sintéticos y publicar métricas, resultados y condiciones U00. El cierre OM-007 permanece vigente para producción.
