# U11 · Oleadas y reposición de picking · Hilo 1

18 de diciembre de 2026 · Administración · TRABAJO. Candidata de laboratorio `codex/ubika-u11-avanzado-hilo1`, sobre el tercer corte `b8a2384f51a9dba3495f3a8f097be54cd4f66ef4`. La primera base `91c6955` se actualizó al publicarse el corte y se conservaron el filtro de cola, la prioridad, la agrupación por zona y la lectura rápida de matrícula de U06.

| Criterio del maestro | Estado en la candidata |
| --- | --- |
| U11.1 · Oleadas | Operativa en laboratorio para pedidos por unidades. Agrupa por cliente, nave, fecha de corte y zona inicial. Controla plazas, ocupación del carro y una cubeta Code 39 por pedido. |
| U11.2 · Zonas y consolidación | Operativa en laboratorio con una asignación de operario por preparación. La PDA registra cubeta y zona, bloquea otro paso físico del carro mientras hay uno por comprobar y exige cubeta, ubicación y pedido al consolidar. Administración ve cantidades preparadas, por comprobar y faltantes. Queda el ensayo físico con lector y relevo entre operarios de zona. |
| U11.3 · Reposición | Funcional para unidades sueltas con ruta reserva–picking por artículo y nave. Calcula la demanda de reservas, prioridad, mínimos, máximos y lote FIFO/FEFO. Deduplica las propuestas y concilia contra una reubicación real del circuito existente. Falta la asignación automática de la instrucción y el recorrido de reposición en PDA. |
| U11.4 · Cross-docking | Pendiente el vínculo completo entre demanda, línea de recepción, custodia y expedición. |
| U11.5 · Plantillas | Pendiente definir y ejecutar las plantillas versionadas por cliente. |
| U11.6 · Editor | Pendientes los pasos opcionales, las validaciones de transición y la fijación de la versión en los pedidos iniciados. |
| U11.7 · B2B/FBA | Pendiente acreditar etiquetas y comprobaciones por destinatario. El embalaje, el peso y las medidas siguen disponibles en el packing de base. |

## Recorrido y conciliación

- Chrome completó `SOL-000001` en dos zonas. La cubeta `CUB-1-01` acreditó 12 unidades y 2 faltantes. `SOL-000002` entregó 6 en `CUB-1-02`. El terminal rechazó el intento de leer una cubeta del otro pedido. Sobre el tercer corte se reutilizó el carro una vez cerrado y se completó otra cubeta de 4 en `SOL-000005`, con lectura Code 39 y navegación por teclado.
- El picking conserva reservas, lote y origen y publica un UUID por preparación con cantidades reales por línea. Chrome cotejó tres trabajos independientes en packing con 12, 6 y 4 unidades y el faltante de 2 asociado exclusivamente al primer pedido. Las pruebas verifican el encolado al cierre con packing habilitado y cero movimientos de inventario durante picking.
- Dos pedidos originaron una propuesta de 13 unidades para `UNI-REP-U11`. Chrome trasladó 13 de `U11-A1` a `U11-C1` y concilió el movimiento 1. El saldo quedó en 17 + 13, con 30 unidades totales. El único movimiento del recorrido tuvo tipo `transfer` y delta cero.
- Las lecturas de custodia y las reubicaciones internas conservan su propio comprobante. Los servicios facturables siguen el circuito de extras de Hilo 2, con origen acreditado independiente.

## Validación del árbol candidato

- Árbol de código `bd32fa49331aa12c6f3bdf758673274daa0ab9ae`, commit técnico `984ed4c17fa83bd84630a455933f7b7b11335010`.
- Laravel SQLite 1.288 casos, 11.910 aserciones, cero fallos y una omisión prevista heredada del tercer corte.
- MySQL 8.4.13 aislado, 38 pruebas y 782 aserciones. Dos carreras separadas, 2 pruebas y 9 aserciones. Bloqueo del carro y deduplicación de la reposición verificados con dos conexiones.
- Vite 82 módulos, Node 44 pruebas, Pint en los 22 archivos PHP del delta y diff conformes. Las tres migraciones U11 son aditivas. La actualización del laboratorio desde el segundo al tercer corte conservó las cubetas ya entregadas.
- [Administración · 1440 px](evidencias/u11-hilo1/u11-oleada-administracion.jpg), [PDA · 390 px](evidencias/u11-hilo1/u11-oleada-pda.jpg) y [reposición conciliada](evidencias/u11-hilo1/u11-reposicion.jpg).

## Relevo

En un MySQL ficticio, aplicar las migraciones aditivas y activar las opciones `WMS_PICKING_LABORATORY`, `WMS_PICKING_WAVES_LABORATORY` y `WMS_PICKING_REPLENISHMENT_LABORATORY` únicamente en el proceso de laboratorio. Las dos opciones nuevas vienen desactivadas. Abrir **Preparación guiada → Oleadas** o **Reposición**. Las pruebas `PickingWavesTest`, `PickingReplenishmentsTest` y `AdvancedPickingConcurrencyTest` contienen los datos sintéticos y las comprobaciones del ensayo.

Aplicar DEC-001 antes de recuperar la rama en CASA o TRABAJO. Cotejar el origen, `main`, Forge y los pendientes locales. Aplicar DEC-002 para conservar los trabajos ajenos y registrar el próximo resultado. Con DEC-003, reutilizar la evidencia del tercer corte y ensayar solo el delta afectado. Primera acción para Hilo 3, cotejar el delta desde `b8a2384`, reproducir el recorrido con lector físico en laboratorio y mantener pendientes los criterios de la tabla. El avance formal sigue en 29/91. GitHub `main` en `5f85a0a` y Forge `85939083` se cotejaron en lectura. Candidata para laboratorio.
