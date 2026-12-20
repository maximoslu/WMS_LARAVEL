# OM-004 · Bandeja de excepciones de pedidos · Hilo 1

18/12/2026, Madrid · Administración · TRABAJO. Rama aislada `codex/ubika-om004-excepciones-pedidos-hilo1`, base cotejada `3bae75a89ecb1d732ab579ba752afe0934423f21`. Código de la entrega `27c7d802234f4852b074e3390a932ed4986f8199`. Orden `32702e8`.

## Uso y fuentes

Desde Preparación guiada, abrir **Excepciones** y elegir cliente, nave y tipo. La ruta `picking.exceptions.index` acepta `scope=cliente:nave` y `kind=all|shortage|blocked|receipt|origin`. La paginación conserva ambos filtros y los registros muestran únicamente pares autorizados para Administración. Cada pedido enlaza al detalle nativo. Cuando existe una tarea del ámbito, se abre su ficha `shift-board.assignment`.

| Caso visible | Evidencia y siguiente acción |
| --- | --- |
| Faltante por conciliar | Faltante registrado con conciliación pendiente. Consultar motivo, unidades y referencia y abrir Inventario para ese cliente y nave. |
| Preparación pausada, en incidencia o con paso físico pendiente | Estado nativo de la tarea, motivo registrado si existe y comprobación física abierta con asignación vencida o ausente. Abrir la tarea y su etapa en Preparación guiada. |
| Entrada pendiente de vincular | Pedido cross-docking pendiente o parcial, sin vínculo activo para la nave y sin tanda abierta o pendiente de expedir. Consultar las entradas contabilizadas en Procesos. |
| Origen ambiguo | Vínculo activo con una matrícula cuyo historial acredita que sus series provienen de varias recepciones. Cotejar matrícula y recepción antes de continuar. |

Los 422 de vinculación conservan su circuito actual. La bandeja no crea eventos por esos rechazos. Su consulta es paginada y usa el libro y los estados existentes. Las visitas verificadas conservaron exactamente las filas de pedidos, tareas, reservas, stock, vínculos y movimientos.

## Validación y continuidad

SQLite y MySQL 8.4.13 propio (`127.0.0.1:33771/wms_om004_h1`), **35 pruebas / 986 aserciones** por motor. Foco en `PickingExceptionsTest`, `ShiftBoardTest`, `OperationalTaskAssignmentTest`, `GuidedPickingTest`, `CrossDockingReceiptsTest` y `CommercialHandlingTest`. Se verificaron filtros, acceso directo de rol y ámbito, tarea vencida, paginación, 422 sin huella, evidencia histórica de una matrícula y regresiones de Delivery. Pint y diff conformes. Se comprobó el HTML por HTTP de Laravel. La sesión carecía de un medio para identificar y seleccionar el perfil Chrome autorizado. MySQL detenido, con registros locales en `laboratorio`. Sin migraciones nuevas.

GitHub main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. Forge `86145444` en estado Deployed según el cotejo del Hilo Maestro. Principal de TRABAJO `39d4212`, con seis archivos modificados y 3.865 sin seguimiento preservados. Estado local de CASA sin cotejo. Desde CASA, aplicar DEC-001 y recuperar la rama en un worktree propio. Hilo Maestro incorpora el delta al noveno corte y ejecuta la suite, Vite y revisión visual conjuntas.
