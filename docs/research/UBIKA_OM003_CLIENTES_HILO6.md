# OM-003 · Recorrido de clientes y portal · Hilo 6

**18/12/2026 · Administración · TRABAJO.** Base publicada `2fe438ebcafa8f35ef231a37a6d79dc56bc41a85` de `codex/ubika-om002-corte7-hilo-maestro`. Frente a `2a39e1714c9977117ad0e7be491d01c283dd8b9b`, el acta modifica documentación y continuidad; la comparación de código, configuración, migraciones, frontend, pruebas y locks no produjo diferencias. Worktree `codex/ubika-om003-clientes-hilo6` originado en `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. Principal `39d4212` con seis archivos versionados y demás pendientes ajenos preservados. La ruta de CASA queda sin verificar desde TRABAJO. GitHub main `997556d` y Forge `86145444` coincidieron con el historial consultado en lectura. [Cierre OM-002](UBIKA_HILO_MAESTRO_OM002.md) · [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments)

## Recorrido acreditado

Se reutilizó el guion OM-002 con los nombres y puertos exclusivos de Hilo 6. MySQL 8.4.13 corrió en `127.0.0.1:33766`, con esquemas separados `wms_om003_hilo6` y `wms_om003_hilo6_demo`. Laravel sirvió únicamente en `127.0.0.1:19466`. La compilación Vite se recuperó del mismo corte validado por Hilo Maestro. El manifiesto y sus archivos se comprobaron en la copia local. [Guion OM-002](UBIKA_OM002_CLIENTES_HILO6.md)

Hilo Maestro confirmó visualmente el selector **Administración / Trabajo**. La referencia exacta de su pestaña inocua, incluida la URL e identidad, permitió asociarla a una única instancia de Chrome en este hilo. El recorrido usó una pestaña independiente de esa instancia. Las capturas son de la aplicación en loopback con datos ficticios.

| Vista | Evidencia nueva |
| --- | --- |
| Administración | Al elegir redondeo por palé en un cliente por unidades, el servidor conserva el código comercial e indica la incompatibilidad. El alta se completó eligiendo «Operativa actual». La edición conservó unidades, política histórica y reservas sin activar. [Escritorio](evidencias/om003-clientes-hilo6/perfil-tradicional-escritorio.jpg) |
| Titular Atlas | El inicio móvil muestra cinco palés ficticios, avisos y facturación del titular. El menú abre, Escape lo cierra y el foco vuelve al botón. [Móvil](evidencias/om003-clientes-hilo6/portal-titular-movil.jpg) |
| Delegada Atlas | En Chrome aparecen la factura compartida OM002/A01 y la liquidación ficticia de 28,13 €. Las comprobaciones HTTP de la demo dieron 403 ante la ruta de Excel de la delegada y 404 ante el PDF de Atlas solicitado por Litoral. |
| Comprador | Sin una operación autorizada, la ruta de detalle redirige a la pantalla de acceso. La consulta autenticada, sus límites por operación, expiración y revocación se comprobaron en las pruebas de integración. [Móvil](evidencias/om003-clientes-hilo6/acceso-comprador-movil.jpg) |

## Validaciones y límites

- Foco de la candidata, **30 pruebas y 664 aserciones en SQLite y las mismas en MySQL**, sin fallos ni omisiones. Incluyó los siete perfiles, Delivery 9.000→10.000, 9.000→9.700 y 9.000 exactas, rechazo 422 sin reserva ante selección insuficiente, auditoría y único descuento al expedir.
- Sobre la demostración sembrada, **4 comprobaciones HTTP/HTML y 55 aserciones en MySQL**. Validaron alta y edición, aislamiento del stock y PDF, permisos de la delegada y acceso de comprador sin concesión. Las páginas públicas de inicio de sesión y comprador devolvieron HTTP 200 en loopback.
- No se reprodujeron defectos nuevos en el perímetro. Revisión de diferencias conforme. El delta contiene este expediente y las tres capturas. Se conserva la [matriz U15.5](UBIKA_OM001_CLIENTES_HILO6.md). Siguen pendientes la aceptación física y externa, las verificaciones de recuperación real y las autorizaciones de la ventana.
- Laboratorios propios detenidos. Los registros detallados y datos sintéticos permanecen en TRABAJO, ignorados por Git. Los puertos `33766`, `19466` y `5216` quedaron libres.

## Relevo

DEC-001. En CASA, confirma origen, pendientes, remoto, main y Forge. Recupera `2fe438e` y este expediente en un worktree separado. DEC-002. Preserva las evidencias OM-001 y OM-002 y coteja únicamente los deltas posteriores. DEC-003. Hilo Maestro incorpora el expediente al corte OM-003. La aceptación de clientes reales requiere su ventana y autorización propias.
