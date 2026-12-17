# U06.1 y U06.2 · Preparación guiada · Hilo 1

Candidata de laboratorio de Administración y Almacén sobre la base conjunta U05 `af365bb5e21a215058dc53fc6e19ae3f466767a3`. Requiere entorno local o de pruebas y `WMS_PICKING_LABORATORY=true`. La opción está desactivada por defecto. La migración crea las tablas de preparación y sus líneas.

- **Administración** abre Salidas, Pedidos pendientes y Preparación guiada. Selecciona cliente y nave, asigna un operario habilitado y consulta progreso, comprobante, incidencias y faltantes.
- **Almacén** toma la tarea en su PDA, coteja ubicación, SKU, lote y matrícula cuando procede y confirma las unidades. Motiva un parcial o un faltante. Puede pausar y recuperar su tarea sin repetir los pasos que constan confirmados.
- **Inventario**. Una preparación por pedido. El laboratorio trabaja en una sola nave por preparación sobre reservas existentes y ordena sus partidas según FIFO o FEFO. Una cantidad sin reserva apta se registra como faltante. La preparación conserva saldo y reservas. La replanificación de faltantes y la carga posterior quedan pendientes de la integración con los módulos correspondientes.

## Entrega a packing

`App\Services\Stock\GuidedPicking::handoff(int $orderId, int $warehouseId, string $preparationUuid): array` devuelve el comprobante persistido tras cerrar la tarea. Incluye `order_id`, `client_id`, `warehouse_id`, `preparation_uuid`, `operation_key`, `quantities` positivas por ID de línea, `pending` por ID de línea y `allocations` por partida, reserva, origen, lote, matrícula, series y picos cuando proceda. Una preparación que cerró sin unidades preparadas devuelve 409 para packing.

Hilo 2 puede usar este comprobante para llamar explícitamente a `PackingStation::enqueue(pedido, nave, UUID de preparación, cantidades verificadas por ID de línea)`. La clave estable es el UUID de preparación. El estado comercial del pedido conserva su significado y las unidades pendientes requieren decisión de Almacén y Administración.

## Evidencia

SOL-000001, ficticio. 135 solicitadas, 126 preparadas en cinco pasos y 9 pendientes. Palé de 100, pico de 15 y dos partidas unitarias con prioridad FEFO. El saldo y las reservas siguieron en 129, sin movimientos de inventario. La validación MySQL incluyó dos asignaciones simultáneas y una sola preparación persistida.

- Laravel/SQLite 1.237 pruebas y 10.474 aserciones. MySQL focalizado 47/628 y carrera real 1/7. JavaScript 44 pruebas. Vite 80 módulos. Pint y revisión del diff conformes.
- [Administración](evidencias/u06-hilo1/escritorio.jpg) y [PDA a 390 px](evidencias/u06-hilo1/pda.jpg).
- Main `5f85a0a` y [Forge 85939083](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85939083) cotejados directamente. Avance formal 29/91. Primera acción para CASA o TRABAJO. Recuperar la candidata aislada y ensayar el contrato con U06.3 usando datos ficticios.
