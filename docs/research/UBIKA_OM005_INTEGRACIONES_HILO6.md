# OM-005 · Integraciones y portal · Hilo 6

## Punto de control · 18/12/2026 19:04 +01:00 · Administración / TRABAJO

Worktree exclusivo de `C:/DEV/WMS_LARAVEL_PORTATIL` con remoto `maximoslu/WMS_LARAVEL`. Rama `codex/ubika-om005-integraciones-hilo6`, base exacta `9f0813d44764de5c00d5c117f2926ac0b38ecffb`. La base sucede al commit probado `0fdedb32bb004b509d054bc47e1c51e92434344c` con cuatro cambios documentales. OM-004 ya es ancestro. Orden `4f42aa68a40b9b94c0b603f97fa0d463d8763b83` consultada por separado. Main `997556d`. Forge `86145444` según cotejo del Hilo Maestro. Principal `39d4212` con pendientes ajenos preservados. CASA no accesible.

El contrato U10 publicado ya tiene lectura de entradas y devoluciones, credenciales revocables, webhooks simulados y conectores de tienda y transporte. El contrato de v1 identifica que falta escribir entradas y devoluciones empresariales. El siguiente paso es cerrar esas escrituras como avisos y solicitudes sobre los servicios nativos y comprobar el diagnóstico por ámbito. La conciliación fiscal neutral corresponde al Hilo 2 y los avisos y etiquetas operativas al Hilo 1.

Único archivo inicial, este expediente. Puertos comprobados antes de reservar. MySQL sintético publicado en el loopback 33786 del contenedor exclusivo. Foco por motor pendiente, sin despliegue. Ningún código de aplicación ha cambiado en este punto.

## Punto de control · 18/12/2026 19:13 Madrid

El delta de trabajo agrega escrituras idempotentes a la cola v1 con `InboundNotices` y `ReturnWorkflow`, consultas de naves y partidas retornables, diagnóstico visible de conexiones y actualización del OpenAPI. Los cambios de aplicación, vistas y pruebas siguen en el worktree hasta el foco final. No se toca el circuito fiscal, el de etiquetas operativas ni la navegación compartida.

SQLite acreditó 26 pruebas y 678 aserciones antes de incorporar las consultas de naves y partidas. Vite compiló 89 módulos. Los focos finales de ambos motores están en curso sobre el contrato actualizado. MySQL 8.4.13 cotejado por PDO en `127.0.0.1:33786`, esquema `wms_om005_hilo6`. La primera acción si se interrumpe es revisar `storage/logs/om005-*-final/run.log` y cotejar código y OpenAPI antes de publicar.

## Resultado de OM-005

La API v1 encola avisos previos de entrada y solicitudes de devolución con los permisos optativos `receipts.write` y `returns.write`. La conexión determina el cliente y la autorización nativa determina la nave. La cola conserva la identidad externa y su resultado. Los reintentos de solicitudes idénticas recuperan la operación anterior. Revocar entre la recepción de una petición y su procesado detiene la escritura. El contrato de comprador por pedido y el intercambio fiscal neutral mantienen sus circuitos.

La consulta de partidas de devolución exige un movimiento de salida con origen autorizado y aplica el filtro de nave a cada partida. La regresión reproduce que la versión inicial devolvía 200 vacío a una expedición propia situada íntegramente fuera del alcance del emisor. El delta de cierre acredita 404 en ese caso y 200 vacío cuando el origen está autorizado y las partidas quedaron revertidas.

### Matriz de aceptación

Criterios del [plan maestro del noveno corte](../../MAXIMO_WMS_Plan_Ubika_2026-12-12.md). La columna técnica describe exclusivamente el tramo de laboratorio asignado al Hilo 6.

| ID | Criterio del maestro | Técnica | Evidencia reproducible | Dependencia externa, responsable y acción mínima |
| --- | --- | --- | --- | --- |
| U10.1 | «Publicar API versionada de artículos, entradas, pedidos, devoluciones y stock, con claves revocables por cliente, permisos, límites e identificadores externos.» | Sí, API v1 de laboratorio. | OpenAPI 1.2 y 30 métodos/rutas cotejados con Laravel. Consultas de naves y partidas, avisos y solicitudes idempotentes, validación de ámbito, repetición y revocación en cola. `IntegrationLabTest` y `IntegrationConnectorsTest`. | IT y proveedor del primer piloto deben acordar emisor, alcance cliente/nave, mapeo de identificadores y canal de eventos HTTPS. Ejecutar su contrato en sandbox con muestras autorizadas. |
| U10.3 | «Seleccionar el primer conector según la operativa real y validar un ciclo completo. Registrar para cada conexión: pendiente, implementada en pruebas o comprobada con el servicio real.» | Sí, ciclo y estados de laboratorio. Selección comercial pendiente. | ERP, tienda y transportista constan como **implementados en pruebas**. Se acreditan alta/lectura de pedido, cola, sincronización y revocación. Ninguno está acreditado con servicios reales. `IntegrationLabTest` y `IntegrationConnectorsTest`. | Dirección y Operaciones eligen el primer proveedor y un cliente/nave de prueba. IT y proveedor acuerdan contrato versionado, sandbox, cuenta habilitada y un ciclo completo con pedido, expedición y conciliación. |
| U10.4 | «Integrar transportistas con contrato propio o del cliente: etiqueta, anulación, seguimiento, devolución y gestión de respuestas ambiguas. Prevenir altas o cargos duplicados tras timeouts.» | Sí, simulador. Homologación pendiente. | Prueba del transportista con etiqueta, anulación, seguimiento y etiqueta de retorno. La primera respuesta se pierde tras registrar el efecto y el reintento conserva el mismo resultado. Sin cargos ni peticiones de red. `IntegrationConnectorsTest`. | Transporte identifica agencia, titular del contrato, servicios y formato de etiqueta. Agencia e IT facilitan sandbox, API de alta/anulación/seguimiento/retorno y semántica de idempotencia. Probar pérdida de respuesta y conciliar un único cargo. |
| U10.5 | «Integrar tiendas/marketplaces: catálogo, variantes, pedidos, cambios, anulaciones y sincronización de disponibilidad. Conciliar diferencias con trabajos periódicos.» | Sí, simulador. Homologación pendiente. | Variante propia, alta y revisión de pedido, anulación, conciliación de stock y cursor incremental. Petición sobre variante ajena rechazada. `IntegrationConnectorsTest`. | Titular y Comercio identifican canal y tienda de prueba, catálogo de SKU y variantes, regla de disponibilidad y estados permitidos para cambio/anulación. IT verifica APIs, eventos, límites y reintentos en sandbox con un pedido y su ajuste de saldo. |
| U15.1 | «Ejecutar recorridos integrales por los perfiles y clientes activos: entrada, ubicación, reserva, preparación, carga, devolución, ajuste y facturación.» | Sí, delta de integraciones y portal en laboratorio. Recorrido físico conjunto pendiente. | Recorrido previo de perfiles en OM-004 y regresión focal de avisos, retornos, roles y comprador en este delta. Administración ve dos operaciones procesadas en Chrome. El titular ve una tienda revocada en móvil, con las preferencias ocultas. | Almacén y Administración acuerdan cliente, nave y ventana. El Maestro coordina ensayo físico completo y cotejo de albarán, ajustes y facturación con representantes autorizados. |

Los cuatro pendientes de homologación U10 afectan al módulo optativo de integraciones, apagado por defecto. U15.1 conserva su aceptación física transversal. Este delta no modifica el circuito clásico ni abre una conexión externa.

### Evidencias y relevo

- [Cola de Administración en escritorio](evidencias/om005-integraciones-hilo6/administracion-cola.jpg)
- [Estado de la tienda revocada en móvil](evidencias/om005-integraciones-hilo6/portal-conexion-movil.jpg)
- [Contrato OpenAPI](UBIKA_U10_API_V1.openapi.json) y [recorrido de integración](UBIKA_U10_API_V1.md).
- Chrome Administración/Trabajo vinculado por la pestaña «Relevo MAXIMO WMS» y la ventana confirmada. Laravel en `127.0.0.1:19486`, esquema de demo `wms_om005_hilo6_demo`. Los logins y datos corresponden a usuarios ficticios del laboratorio. El contenido móvil coincide con el ancho desplazable de la página.
- Foco `IntegrationLabTest|IntegrationConnectorsTest|IntegrationBuyerAccessTest|InboundNoticesTest|ReturnWorkflowTest|PortalClosureTest|PortalExtensionAccessTest`. **27 pruebas y 695 aserciones** en SQLite y el mismo resultado en MySQL 8.4.13. Vite 7.3.8 compiló 89 módulos. Pint de los PHP modificados y diff conformes. La suite general corresponde al Maestro.
- GitHub `origin/main` en `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. Forge **86145444 · Deployed**, según cotejo de lectura del Maestro para OM-005. La rama del Hilo 6 y los dos esquemas ficticios son de laboratorio. [Despliegue cotejado](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86145444)
- El siguiente paso del Maestro es cruzar el SHA de cierre con la regresión de naves y ejecutar la suite general. Desde CASA, comprobar primero los pendientes propios, actualizar referencias y recuperar la rama publicada en un worktree independiente. Los datos y registros sintéticos locales quedan en TRABAJO.

### Prompt de continuidad

DEC-001. Identifica CASA/TRABAJO, origen Git y ajenos, comprueba los remotos, main y cotejo Forge. Conserva el principal. DEC-002. Usa exclusivamente la rama y laboratorio de Hilo 6 descritos aquí, registra cambios y evidencias en este expediente, publica deltas seguros en desarrollo. Recupera el SHA publicado y conserva el aislamiento de cliente y nave. Usa los resultados focales y las capturas indicados arriba. En el cruce conjunto, ejecuta la suite general y deja a Dirección los pendientes de homologación. Cualquier activación en producción requiere su autorización específica.
