# UBIKA-AUDIT · Contrato y arquitectura observable

## Prueba de API

El 24/12/2026 se ejecutaron seis GET por HTTPS, contra las rutas publicadas y sólo con el alcance del cliente ficticio autorizado. Se deshabilitaron redirecciones en las peticiones del ensayo. La evidencia retenida se limita a códigos HTTP, nombres de campos de nivel superior, contadores y cronometraje de una pasada. [Documentación API](https://ubikawms.com/documentacion-api).

| Operación documentada | HTTP | Resultado observado |
| --- | ---: | --- |
| GET `/api/integration/info` | 200 | Envelope `ok`, `tenant`, `client`, `warehouses`. |
| GET `/api/integration/stock?take=2&skip=0` | 200 | Envelope `ok`, `total`, `take`, `skip`, `hasMore`, `stock`. Total 494 y más resultados. |
| GET `/api/integration/stock?take=2&skip=2` | 200 | Mismo total y más páginas. La prueba no acredita que el orden sea estable bajo escrituras. |
| GET `/api/integration/inbounds?take=2&lines=1` | 200 | Envelope de paginación con `inbounds`, total 8. |
| GET `/api/integration/outbounds?take=2&lines=1` | 200 | Envelope de paginación con `outbounds`, total 23. |
| GET `/api/integration/products?sku=` con SKU ficticio inexistente | 404 | Envelope `message`, `error`, `statusCode`. |

Tiempos de una pasada de 124–344 ms desde TRABAJO, incluidos red y establecimiento de conexión. Sin conclusión de rendimiento, capacidad, SLO ni comparabilidad con los ensayos MySQL locales de MAXIMO.

El proveedor documenta autenticación por cabecera de ámbito, lecturas de stock con disponibilidad, lote, serie, caducidad y ubicación, altas de referencias y avisos, estados, deltas y webhooks con reintentos. También documenta anulaciones condicionadas por recepción o corte. En esta pasada se verificaron lectura, paginación y un 404 de recurso de prueba inexistente. Escrituras, deltas con concurrencia, anulaciones, reenvíos, entrega de webhook y temperatura quedan documentados y pendientes de ensayo. No se inspeccionaron llamadas internas más allá del uso normal del navegador y la API pública.

## API · ampliación de UBIKA-AUDIT-02

Se contrastó un pedido propio de Alimentación en escritorio, portal y API. El pedido C4 respondió con `SHIPPED` tras firmar y las dos entradas en `COMPLETED`. Por lote quedaron 2+1 unidades y 0 reservadas en el primer corte API. El aviso `AUD02-API-ASN` se creó en 201. El reintento idéntico dio 409 y GET mostró 1 prevista, 0 recibidas y un aviso. Es rechazo de repetición por referencia, con recuperación funcional mediante GET. No se acreditó un campo de idempotencia que devuelva la respuesta original. Devolución C4: POST 201, estado REQUESTED, una fila. Facturas emitidas: lectura 200 de una factura ficticia, 2.333,37 + 490,01 = 2.823,38 €. Sin pago, integraciones externas ni notificaciones de prueba. En el corte final GET confirmó 4 físicas, 2 disponibles, 2 reservadas y ninguna bloqueada en el artículo C4. La ficha devuelve embalaje de 2 y atributos de lote/caducidad. La referencia XLSX inválida y el pedido de portal cancelado dieron 404. La referencia válida permaneció en estado CREATED.

**Delta de paginación con marca idéntica (E27).** Dos pedidos firmados juntos quedaron actualizados a 16:47:08.686 UTC. Consulta por cambios desde 16:40:00 UTC, `take=1`, devolvió 2 totales y `hasMore=true`. La primera fila era C3 y el cursor ya era 16:47:08.686. Consultar desde ese cursor devolvió 0. En cambio, la segunda página con el corte original y `skip=1` devolvió C4, con la misma marca temporal. Reproducido con ISO UTC literal. Un consumidor debe agotar el conjunto del corte antes de avanzar la marca, y necesita solape/deduplicación o un cursor estable que desempate por identidad si pueden aparecer cambios durante la paginación. Falta confirmar contrato bajo concurrencia con el proveedor. En MAXIMO las instantáneas de la reconciliación van por ID exclusivo y conexión, con deduplicación, y no son un historial de cada transición intermedia.

**Separación de ámbitos.** La clave de Alimentación verifica C4. B3 es de Distribuciones, comprobado desde su propio portal. Sin credenciales adicionales no procede consultar B3 por esta API. Webhooks, impresión física, permisos de almacén, temperatura, anulaciones HTTP y comparativa bajo carga quedan pendientes. [Documentación API](https://ubikawms.com/documentacion-api).

## Frontend y reglas

- **Observado.** HTML accesible con panel lateral por bloques, favoritos, diálogos, teclado del buscador, tablas configurables con filtro y columnas ordenables, rotación por caducidad, visores 3D, interfaz de PDA web y entrada manual. El informe de lote actualizó resultados en la sesión. En la tabla Hoy se indicaba actualización cada 30 segundos. No se auditó el comportamiento bajo carga o caída de red.
- **Observado.** La importación de pedidos muestra previsualización y una variante de lectura del correo. La ficha de configuración ofrece perfiles por cliente y plantillas de técnica. Queda por probar su persistencia y qué efectos tienen al cambiar sobre pedidos ya iniciados.
- **Límite.** No se tuvo acceso al backend, esquema de datos, repositorio ni lógica privada de Ubika. Los resultados de la demo no establecen tablas internas, mecanismos de concurrencia, proveedor de identidad, tecnología 3D o algoritmo de asignación. No se conservaron bundles, capturas de red ni respuestas brutas.

## UBIKA-AUDIT-03 · Superficies y límites

Se consultó DOM visible y CSS computado, sin descargar hojas propietarias ni acceder a código privado. Varios listados de Ubika comparten estilado de cabecera y scroll local, pero tienen una densidad condicionada por el contenido y filtros. El ancho del documento por sí solo no prueba que cada descendiente sea accesible. La ayuda autenticada enlaza acciones por rol y el portal titular tiene FAQ propia. La UI de Oficina describe el selector de nave como preferencia personal, mientras una ayuda habla de cambio para todos. El contraste con la tarea ofertada a Administración en AUD-02 exige aclarar el contrato antes de replicar. [Auditoría de CSS](UBIKA_AUDITORIA_VISUAL_CSS.md) · [Preguntas priorizadas](UBIKA_PREGUNTAS_PROVEEDOR.md).

Las pruebas de AUD-03 no repitieron el ejercicio API delta ni las escrituras HTTP ya acreditadas. Compra, recuento, cartera de stock y cambios de vista se usaron por la interfaz normal. No se atribuye al backend una tecnología, esquema, algoritmo de arrendamiento o sistema de formación.

## Arquitectura recomendada en MAXIMO

1. **Libro y elegibilidad.** Proyectar disponibilidad y alertas reutilizando `StockAvailability`, `StockPallet`, `InventoryMovementService`, `LocationEligibility` y `WarehouseCapacity`. Guardar los movimientos por interfaces actuales, con operación identificada y scope cliente/nave. Conservar lecturas separadas para documento, saldo físico y tareas.
2. **PDA.** Encapsular la elección en la cola ya existente y delegar la toma en `TaskCommands::acquire`. Usar `PdaIdentity`, `PdaConfirmation` y `PdaReceipt` para identidad, confirmación y recuperación. El mismo UUID debe resolver a un comprobante y un movimiento a lo sumo.
3. **Importación y API.** Reutilizar previsualización y guardas de stock, validación de pedido, `IntegrationLabEnabled`, `IntegrationQueue` y portabilidad de historiales. La API propia en `routes/api.php` usa Bearer de alcance, idempotencia, operación asíncrona consultable y conciliación de laboratorio. Hoy la guarda impide exponerla por activar un flag en producción. Cualquier futuro contrato de disponibilidad o aviso debe conservar reconciliación, opt-in y evidencia de aceptación, sin conectores excluidos.
4. **Observabilidad.** Separar Hoy operativo, panel de turno y cuadro de Dirección. Calendario, cadencia de aviso y precisión de los indicadores se documentan con unidad, población, fuente y fecha de corte. La existencia de una tarea en `routes/console.php` acredita configuración, no la ejecución actual.
