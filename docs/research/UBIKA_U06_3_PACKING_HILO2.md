# U06.3 · Estación de packing · Hilo 2

17/12/2026 · Administración / TRABAJO. Base conjunta `af365bb5e21a215058dc53fc6e19ae3f466767a3` preservada en su rama. GitHub main `5f85a0a`. Último Forge acreditado 85939083; la comprobación directa inicial agotó su tiempo. Rama aislada `codex/ubika-u06-packing-hilo2`. DEC-001, DEC-002 y DEC-003. Contratos coordinados con Hilos 1 y 4. Recepción explícita por preparación y cantidades por ID de línea. Entrega por código interno tras confirmación sin escritura en expediciones. Primera acción: construir y probar la estación con dos bultos ficticios.


## Validación de laboratorio · 17/12/2026 10:18 Madrid

Código `35ddae93cc2e4af30345540749fe6a28697f5d35`. Cola por cliente y nave, activación e instrucciones por ámbito, escaneo de SKU para localizar la línea, cotejo de cantidades, anulación de borrador, evidencia privada opcional, etiqueta interna Code 39, confirmación y entrega. Una migración aditiva para perfiles, trabajos y bultos. Perfiles inicialmente vacíos. El panel de turno enlaza con la estación.

- Entrada Hilo 1. `GuidedPicking::handoff(orderId, warehouseId, preparationUuid)` ofrecerá el comprobante verificado. Packing publica `PackingStation::enqueue($order, $warehouseId, $preparationUuid, $quantities)`, con cantidades positivas por ID de línea. El ejemplo usa fixtures que entregan ese mapa. El consumidor enlazará ambos servicios cuando se coordine la integración.
- Salida Hilo 4. `PackingStation::handoffParcel($code, $clientId, $warehouseId)` lee un bulto entregado, con código `PKG-` y 32 caracteres hexadecimales, peso, medidas, pedido y albarán si se vinculó. `handoffParcelsForDispatch($dispatchId, $clientId, $warehouseId)` devuelve `id`, `code` y `quantity_units` para el conjunto vinculado y entregado. Un albarán ajeno, cancelado o sin vincular no habilita asignación. Packing no escribe en picking, reservas, movimientos o albaranes.
- Ejemplo: SOL-000001, cinco vasos y tres tapas. Caja 1 con cuatro vasos, 1.350 g y 300 × 180 × 170 mm. Caja 2 con un vaso y tres tapas, 1.950 g y 350 × 240 × 180 mm. Confirmadas ocho unidades y dos códigos, entrega al albarán ficticio #1. [Cola](evidencias/u06-3-packing-hilo2/packing-cola.jpg) · [Escritorio](evidencias/u06-3-packing-hilo2/packing-escritorio.jpg) · [PDA 390 px](evidencias/u06-3-packing-hilo2/packing-pda.jpg) · [Etiqueta](evidencias/u06-3-packing-hilo2/packing-etiqueta.jpg).
- SQLite y MySQL aislados 1/32 por motor. Suite general SQLite 1.237/10.432 en cinco bloques sin solapamiento. Vite 80, Pint y diff conformes. Chrome real con navegador móvil emulado, teclado/Enter y dos bultos. Pendiente cotejo con las ramas integradas de picking/expedición y lector e impresora físicos.

DEC-001/002/003. Administración / TRABAJO. Worktree `C:/Users/jorge/.codex/worktrees/ubika-u06-packing-hilo2/WMS_LARAVEL`, origen `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. Principal `39d4212` con seis cambios versionados y demás pendientes ajenos. Worktree U05.5 y SHA `af365bb` preservados. Main `5f85a0a`, [Forge 85939083](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85939083) cotejado directamente. CASA sin verificación directa. Desde CASA, preservar pendientes, actualizar referencias y recuperar la candidata. Probar el comprobante de Hilo 1 como entrada y el conjunto por albarán con Hilo 4.

## Integración con el comprobante real · Control inicial

Administración / TRABAJO / Hilo 2. Rama codex/ubika-u06-packing-integracion-hilo2 desde 70b793cfb742cc725f619135613cae7002fc7a5a. Contiene picking f1a1dc9, packing afd943e y expedición 1fcd6f5. Reutilizar el puente c4aa726 del Hilo 3. Siguiente paso: conectar el cierre confirmado de PDA con la cola y validar corrección, etiquetas y entrega en laboratorio. DEC-001 cotejado. DEC-002 publicar y mantener el relevo. DEC-003 sin ventana de producción. Main 5f85a0a y Forge 85939083 por último relevo; la lectura directa redirige a autenticación.

