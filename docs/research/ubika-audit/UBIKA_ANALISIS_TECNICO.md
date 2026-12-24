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

## Frontend y reglas

- **Observado.** HTML accesible con panel lateral por bloques, favoritos, diálogos, teclado del buscador, tablas configurables con filtro y columnas ordenables, rotación por caducidad, visores 3D, interfaz de PDA web y entrada manual. El informe de lote actualizó resultados en la sesión. En la tabla Hoy se indicaba actualización cada 30 segundos. No se auditó el comportamiento bajo carga o caída de red.
- **Observado.** La importación de pedidos muestra previsualización y una variante de lectura del correo. La ficha de configuración ofrece perfiles por cliente y plantillas de técnica. Queda por probar su persistencia y qué efectos tienen al cambiar sobre pedidos ya iniciados.
- **Límite.** No se tuvo acceso al backend, esquema de datos, repositorio ni lógica privada de Ubika. Los resultados de la demo no establecen tablas internas, mecanismos de concurrencia, proveedor de identidad, tecnología 3D o algoritmo de asignación. No se conservaron bundles, capturas de red ni respuestas brutas.

## Arquitectura recomendada en MAXIMO

1. **Libro y elegibilidad.** Proyectar disponibilidad y alertas reutilizando `StockAvailability`, `StockPallet`, `InventoryMovementService`, `LocationEligibility` y `WarehouseCapacity`. Guardar los movimientos por interfaces actuales, con operación identificada y scope cliente/nave. Conservar lecturas separadas para documento, saldo físico y tareas.
2. **PDA.** Encapsular la elección en la cola ya existente y delegar la toma en `TaskCommands::acquire`. Usar `PdaIdentity`, `PdaConfirmation` y `PdaReceipt` para identidad, confirmación y recuperación. El mismo UUID debe resolver a un comprobante y un movimiento a lo sumo.
3. **Importación y API.** Reutilizar previsualización y guardas de stock, validación de pedido, `IntegrationLabEnabled`, `IntegrationQueue` y portabilidad de historiales. La API propia en `routes/api.php` usa Bearer de alcance, idempotencia, operación asíncrona consultable y conciliación de laboratorio. Hoy la guarda impide exponerla por activar un flag en producción. Cualquier futuro contrato de disponibilidad o aviso debe conservar reconciliación, opt-in y evidencia de aceptación, sin conectores excluidos.
4. **Observabilidad.** Separar Hoy operativo, panel de turno y cuadro de Dirección. Calendario, cadencia de aviso y precisión de los indicadores se documentan con unidad, población, fuente y fecha de corte. La existencia de una tarea en `routes/console.php` acredita configuración, no la ejecución actual.
