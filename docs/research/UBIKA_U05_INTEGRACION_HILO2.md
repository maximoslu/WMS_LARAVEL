# U05 · Candidata conjunta · Hilo 2

## Control inicial · 16/12/2026 Madrid

Administración / TRABAJO. Candidata única para revisión `codex/ubika-u05-integracion-hilo2`. Worktree nuevo con origen en `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. El checkout principal se conserva en `39d4212`, sin commits exclusivos respecto a main y con seis cambios versionados y demás pendientes ajenos. CASA sin verificación directa. Main GitHub `5f85a0ad1ca80e5fb593cde2ab474a3879406e50` y Forge `85939083` cotejados directamente. Avance formal 29/91.

U05.4 `827731c32c25d0698e35cdf4ced453332d244575` es el ancestro común. Merges en orden Hilo 3 `83328ed`, Hilo 1 `2574a854`, Hilo 4 `7f2707e` y Hilo 2 `47d65cd`. Se conservaron todos los registros de los conflictos en SESSION_LOG y memoria. La ficha de HILO 3, el perímetro SQL de HILO 1 y las reglas de cuarentena de HILO 4 conservan sus cambios de rama.

## Contrato de la candidata

- `StockPutaway` conserva la relación de la tarea con la recepción admitida, su línea, el RECEIPT previo, la partida y su matrícula. Al emitir una orden, valida matrícula y series, bloquea origen y destino, revalida U05.4 y persiste tanto la plaza exclusiva como una intención interna `pilot_guided_moves` por paso, con partida, localizaciones, tipo y unidades resueltos en el servidor.
- Las instrucciones exigen origen y destino canónicos dentro del perímetro protegido y reconciliado por unidades. Consultar una propuesta no ocupa una plaza. La lectura de ocupación revalida el eje de unidades registradas y bloquea ejes aplicables sin acreditación. Se conserva una sola instrucción pendiente por destino.
- `TaskCommands` llama a `GuidedPilotTransfer::confirm()` tras cotejar el código leído y exigir la confirmación. El permiso de escritura acota conexión, paso, partida, origen, destino y movimiento. La misma transacción persiste el único TRANSFER de delta cero, la prueba del paso, el recibo por UUID y la liberación de la plaza. El asiento identifica la tarea y el paso y enlaza el RECEIPT original y la matrícula en metadatos. `TaskOrigin` contrasta el ID con ambas tablas. Repetir el UUID con otra intención devuelve conflicto.
- La expiración, pérdida de cobertura, pausa o incidencia conserva la plaza. Tras la caducidad, Administración puede cotejar la unidad en origen y retirar la intención pendiente o cotejarla en el destino instruido y llamar al mismo motor para registrar el resultado. Una ubicación incierta mantiene el bloqueo.
- El uso acreditado de cuarentena se excluye en origen y destino. La liberación U05.3 sigue su propio circuito. En zona acreditada de cuarentena conserva saldo, estado, evidencia y disponibilidad. La liberación comercial verificada por HILO 4 se mantiene fuera del perímetro de traslado.
- El piloto y la PDA de ubicación van desactivados de origen. Se conserva el bloqueo de escritores históricos dentro del perímetro. En este diseño la mercancía debe estar contabilizada y etiquetada antes de proteger el origen, porque el perímetro bloquea también nuevos RECEIPT y altas de matrículas. Falta acordar la operación física de reposición y retirada del perímetro antes de cualquier activación. La presente entrega no añade rutas, comandos ni datos de activación.

DEC-001/002/003. Siguiente control: recoger SQLite y MySQL focal, carrera, suite general, migración limpia/aditiva y recorrido PDA. No hay integración en main, despliegue, activación ni U06.
