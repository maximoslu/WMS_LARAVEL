# OM-004 · Bandeja de Almacén y PDA · Hilo 5

18 de diciembre de 2026, Administración, equipo TRABAJO. Base conjunta `3bae75a89ecb1d732ab579ba752afe0934423f21` cotejada con GitHub. Orden de Dirección `32702e89418fc133cedfabf4c45dc1625898cc22`. La rama de trabajo es `codex/ubika-om004-bandeja-almacen-hilo5` y este expediente identifica el delta que contiene el commit publicado.

## Recorrido de laboratorio

1. Abrir **Panel de turno**, elegir una nave y pasar de **Todas** a **Pendientes** o **Excepciones**. Pendientes reúne tareas sin cerrar. Excepciones muestra tareas bloqueadas o con toma vencida. Los recuentos y la paginación usan la selección filtrada. El orden sigue siendo prioridad, antigüedad e ID.
2. Abrir **Consultar** o **Gestionar** en la tarea. Volver, cancelar, completar la asignación o encontrar un conflicto conserva la vista, filtros y páginas de origen. La ficha y las acciones siguen autorizadas por `TaskAccess` y por las reglas de asignación vigentes.
3. En el terminal PDA de la nave, abrir **Excepciones** y consultar una tarea visible. **Volver a tareas** recupera filtro, página y foco de la fila si continúa visible. Si la página ha desaparecido, se carga la última disponible. La PDA mantiene la nave de su sesión y el botón **Preparación** aparece según su habilitación.

El caso sintético coloca una tarea urgente con toma vencida delante de una bloqueada con motivo «Pasillo temporalmente cerrado». La incidencia de otra nave autorizada aparece al seleccionar esa nave. Una tarea fuera del alcance devuelve 404. La PDA muestra únicamente las excepciones visibles para su sesión, incluso si se envía el identificador de otra nave. Consultar las bandejas generó cero movimientos y conservó la versión y los eventos de las tareas. El cambio de responsable se ensayó mediante su acción autorizada y preservó el saldo.

## Contrato de integración

- `shift-board.index` acepta `queue=all|open|exceptions`. Conserva cliente, nave, responsable, estado, prioridad, asignación, página de tareas y página de carga. La vista completa es la predeterminada.
- `shift-board.assignment` conserva el ID de tarea y su autorización. El parámetro opcional `board` contiene únicamente filtros y páginas admitidos y el servidor construye el retorno interno.
- `pda.tasks.index` admite `queue=exceptions`. Devuelve estados nativos y el indicador `assignment_expired`. El detalle conserva `pda.tasks.show` y el mismo ámbito de sesión. La precedencia y la ordenación nativas de Picking se mantienen. El Hilo 1 recibió el contrato.

## Validación y relevo

- Foco Laravel: `ShiftBoardTest`, `PdaTerminalTest`, `PdaIdentityTest`, `OperationalTasksTest`, `OperationalTaskAssignmentTest`, `GuidedPickingTest`, `PdaPickingReplenishmentTest`, `GuidedPdaReceiptTest` y `WarehouseVisualTest`.
- SQLite y MySQL conformes con 48 pruebas y 1.399 aserciones por motor. JavaScript 46 pruebas conformes, comprobación sintáctica del terminal, Vite 89 módulos, Pint de los cinco PHP modificados y `git diff --check` conformes.
- Laboratorio separado en `C:/Users/jorge/.codex/worktrees/ubika-om004-bandeja-almacen-hilo5/WMS_LARAVEL`, Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`, SQLite en memoria y MySQL 8.4.13 con esquema sintético `wms_om004_hilo5` ligado a `127.0.0.1:33775`. Las dependencias se copiaron según locks coincidentes. La evidencia de pantalla procede de respuestas HTML de Laravel y comprobaciones de API. La revisión visual en Chrome Administración/Trabajo y la prueba con un dispositivo físico quedan pendientes.
- GitHub main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6` y Forge `86145444` **Deployed** según el cotejo de lectura del Hilo Maestro. La candidata queda fuera de producción. El checkout principal y sus pendientes se conservaron. CASA no es accesible desde esta sesión.
- Primera acción desde CASA o desde el Hilo Maestro: aplicar DEC-001 y DEC-002, cotejar el SHA publicado y recuperar solo esta rama en un worktree exclusivo sobre el octavo corte. La suite general corresponde al cruce conjunto. La validación física mantiene su ventana de autorización.
