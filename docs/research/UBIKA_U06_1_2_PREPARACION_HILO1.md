# U06.1 y U06.2 · Preparación guiada · Hilo 1

Candidata de laboratorio de Administración y Almacén sobre la base conjunta U05 `af365bb5e21a215058dc53fc6e19ae3f466767a3`. Requiere entorno local o de pruebas y `WMS_PICKING_LABORATORY=true`. La opción está desactivada por defecto. La migración crea las tablas de preparación y sus líneas.

- **Administración** abre Salidas, Pedidos pendientes y Preparación guiada. El panel filtra pendientes, en preparación, preparados y con incidencias. Prioriza el servicio para hoy y los pedidos vencidos o que vencen hoy, y después ordena por fecha solicitada. Puede reasignar una tarea sin una instrucción física abierta, dejar el motivo y consultar la propuesta para el saldo pendiente.
- **Almacén** toma la tarea en su PDA, coteja ubicación, SKU, lote y matrícula cuando procede y confirma las unidades. Motiva un parcial o un faltante. Puede pausar y recuperar su tarea sin repetir los pasos que constan confirmados.
- **Inventario**. El pedido admite una tanda activa en la misma nave. La continuación conserva las cantidades preparadas, aprovecha reservas aptas y propone partidas elegibles por FIFO o FEFO para el resto. Al reasignar la cobertura de un faltante localizado, las unidades que dejan de estar reservadas en el origen permanecen fuera del disponible hasta la conciliación. Picking genera cero movimientos de inventario.

## Entrega a packing

`App\Services\Stock\GuidedPicking::handoff(int $orderId, int $warehouseId, string $preparationUuid): array` devuelve el comprobante persistido tras cerrar la tarea. Incluye `order_id`, `client_id`, `warehouse_id`, `preparation_uuid`, `operation_key`, `quantities` positivas por ID de línea, `pending` por ID de línea y `allocations` por partida, reserva, origen, lote, matrícula, series y picos cuando proceda. Una preparación que cerró sin unidades preparadas devuelve 409 para packing.

Cada UUID identifica una tanda. Las cantidades son incrementales y el pendiente es el saldo del pedido después de la tanda. Hilo 2 puede usar este comprobante para llamar explícitamente a `PackingStation::enqueue(pedido, nave, UUID de preparación, cantidades verificadas por ID de línea)`. La clave estable es el UUID de preparación. El estado comercial del pedido conserva su significado y las unidades pendientes requieren decisión de Almacén y Administración.

## Recuento de faltantes

Cada confirmación con faltante inserta en la misma transacción una fila en guided_picking_shortages. La referencia única PICK-SHORT-{id de línea picking} identifica el caso ante reintentos. La fila comunica cliente, nave, pedido y línea, artículo, origen, partida, cantidad, motivo y operario. Hilo 5 usa la referencia para abrir un recuento idempotente si location_id identifica una ubicación comprobada. Las filas sin ubicación siguen en revisión de picking. released_units mantiene la indisponibilidad de la cantidad liberada en origen. El circuito de inventario solo informa reconciled_at tras completar la conciliación autorizada del caso.

## Evidencia de la primera versión

SOL-000001, ficticio. 135 solicitadas, 126 preparadas en cinco pasos y 9 pendientes. Palé de 100, pico de 15 y dos partidas unitarias con prioridad FEFO. El saldo y las reservas siguieron en 129, sin movimientos de inventario. La validación MySQL incluyó dos asignaciones simultáneas y una sola preparación persistida.

- Laravel/SQLite 1.237 pruebas y 10.474 aserciones. MySQL focalizado 47/628 y carrera real 1/7. JavaScript 44 pruebas. Vite 80 módulos. Pint y revisión del diff conformes.
- [Administración](evidencias/u06-hilo1/escritorio.jpg) y [PDA a 390 px](evidencias/u06-hilo1/pda.jpg).
- Main `5f85a0a` y [Forge 85939083](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85939083) cotejados directamente. Avance formal 29/91. Primera acción para CASA o TRABAJO. Recuperar la candidata aislada y ensayar el contrato con U06.3 usando datos ficticios.

## Evidencia de continuación

- SOL-000001 en MySQL de laboratorio actualizado desde la versión anterior. 126 en la primera tanda y 9 en la segunda, 4 y 5 desde partidas FEFO. Reasignación a un segundo operario y cierre en la PDA a 390 px. Dos UUID, cero pendientes y cero movimientos. Las existencias ficticias se mantuvieron en 141 unidades al iniciar y cerrar la continuación. Reservas de 129 a 135 por la reasignación de cobertura de 3 unidades y la reserva de las 9 alternativas.
- Consumidor de Hilo 5 `6f024eb` contra la fuente de picking `f944a3a8a4b1dc472575c63f6e2e89ea9ecec8bb`. Un recuento para la partida de `PICK-SHORT-4`, ninguno adicional al reintentar. `PICK-SHORT-5` conserva la revisión sin ubicación. Con el candidato 0bf0ad0, un recuento coincidente permitió el acuse`reconciled_at` en el caso localizado. Generó una sola auditoría, volvió a habilitar las 3 unidades previamente retenidas y rechazó el acuse prematuro y el de un operario. Sin movimientos en ese recuento.
- Suite Laravel/SQLite 1.238/10.529. MySQL focalizado 48/683. Concurrencia MySQL 3/24, incluida la asignación de picos distintos a dos pedidos sobre la misma partida. Vite 80, JavaScript 44, Pint y diff.
- [Propuesta](evidencias/u06-hilo1/continuacion-alternativas.jpg) · [PDA](evidencias/u06-hilo1/continuacion-pda.jpg) · [Preparados](evidencias/u06-hilo1/continuacion-preparados.jpg).

Primera acción para CASA o TRABAJO. Recuperar la candidata aislada y ensayar ambas entregas por separado con U06.3 y el caso de recuento con diferencia con Hilo 5. Main y Forge se cotejaron en `5f85a0a` / `85939083`. Avance formal 29/91.

## Productividad operativa y prueba de las dos tandas

- **U06.1 y U06.2.** Cola personal ordenada por prioridad, zona y código de la siguiente ubicación, con selector de operario en Administración. El historial conserva ambos comprobantes, incluso cuando la última tanda ya está abierta o cerrada.
- **U06.7, parte visual de preparación.** Carga y unidades por comprobar por operario. El indicador de riesgo refleja tareas con incidencia y pedidos que vencen hoy o ya vencieron. El servicio para hoy sin fecha explícita cuenta como riesgo mientras haya trabajo por resolver.
- **PDA.** Con una matrícula completa reservada y sin series, se cotejan ubicación y matrícula y se confirma explícitamente la cantidad. El servidor conserva artículo, lote y reserva. En preparación unitaria, Enter en cantidad confirma tras las lecturas requeridas. Los pasos con series conservan sus cotejos.
- **Cruce de packing.** En MySQL aislado, el consumidor de Hilo 2 `48a51bf` aceptó los comprobantes reales del pedido SOL-000001, por 126 y 9 unidades y saldo pendiente de 9 y 0. Dos trabajos por sus UUID originales tras repetir ambos mensajes. Un UUID reutilizado con otra cantidad devolvió 409. Stock y reservas intactos, cero movimientos. Hilo 3 publicó el corte conjunto 692ee23 con ambos albaranes, lectura y firma, y descuentos independientes de 126 y 9 al expedir. [Corte conjunto](https://github.com/maximoslu/WMS_LARAVEL/blob/692ee2399dcee9f8af6f4936c17ff6ca0ba33e20/docs/research/UBIKA_U05_U08_INTEGRACION_HILO3.md#recorrido-del-segundo-corte).
- **Cruce de inventario.** En la PDA se confirmaron 4 de 9 unidades en B-07. El consumidor de Hilo 5 `f42e340` abrió un único recuento por las 5 unidades faltantes de la partida exacta. La repetición creó cero recuentos y el faltante histórico sin ubicación se mantuvo en revisión.
- [Cola de Administración](evidencias/u06-hilo1/productividad-panel.jpg) · [Historial 126 + 9](evidencias/u06-hilo1/productividad-tandas.jpg) · [Cola PDA](evidencias/u06-hilo1/productividad-cola-pda.jpg) · [Confirmación de matrícula](evidencias/u06-hilo1/productividad-matricula.jpg).

- Laravel/SQLite 1.239 pruebas y 10.558 aserciones. MySQL 50/715 y tres carreras 3/24. JavaScript 44, Vite 80, Pint y diff conformes.
