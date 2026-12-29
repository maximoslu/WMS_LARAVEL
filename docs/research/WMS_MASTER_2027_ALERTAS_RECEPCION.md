
# MASTER-2027 · Bloque 9 · Alertas internas de recepción

## Inicio · 29/12/2026 Madrid

Dirección y Almacén · Servidor_MONGE · rama codex/master-2027-alertas sobre b85ee3ab. El módulo de stock conserva sus reglas y destinatarios configurados. H1 continúa en su propio árbol. Este corte se limita a avisos de recepción con fecha informada ya vencida o de hoy y unidades aún pendientes.

La bandeja conservará el ámbito vigente de cada aviso y un registro por aviso, con motivo, prioridad, fecha, área de Recepción, enlace de origen y auditoría de transiciones. Reconocer significa que el equipo ha revisado el aviso. La resolución requiere que desaparezca la condición del aviso y puede comprobarse a demanda desde la bandeja. La evaluación programada genera registros internos y no envía comunicaciones.

DEC-001. Cotejar equipo, Git y Forge desde Servidor_MONGE. Conservar los worktrees de masivas, H1, picking, cajas y reposición.

DEC-002. Continuar en WORKTREES/master-2027-alertas. Primera acción exacta. Reutilizar el cálculo de remanente de InboundNotices y sus permisos por cliente y nave. Implementar evaluación idempotente, historial y bandeja separada de H1. Coordinar las pruebas de base de datos. Puntos de control en la rama. La integración y el despliegue corresponden a coordinación del mandato.

## Candidata en navegador · 29/12/2026 Madrid

- La bandeja se abre desde Avisos de entrada o Alertas de stock. Usa la fecha informada del aviso y las unidades esperadas menos las llegadas vigentes, calculadas por artículo. Evalúa hasta el día actual de Madrid. La fecha vencida tiene prioridad sobre los avisos previstos para hoy. Los avisos futuros, sin fecha o sin remanente no abren una alerta.
- El ámbito es el del aviso de entrada en cada lectura y acción, con cliente y nave autorizados. El área responsable es Recepción. El enlace abre el aviso y el historial identifica al usuario que reconoce o verifica el caso. Reconocer deja la alerta activa y registra una revisión, sin cambiar las unidades pendientes.
- El evaluador por hora reconcilia avisos con condición y alertas activas. Mantiene una fila por aviso con restricción única y bloqueo de origen. Repetir el reconocimiento o una evaluación equivalente conserva la fila y el historial. Una fecha o prioridad nuevas solicitan otra revisión. La condición ausente resuelve la alerta. Si reaparece, se reabre la misma fila con historial.
- La resolución a demanda vuelve a comprobar el aviso. La bandeja y el evaluador solo registran alertas y auditoría internas. No se conectan al envío comercial ni agregan destinatarios, correos o avisos externos.
- Chromium real 1366 y 390 px en LAB/MASTER-2027-ALERTAS. Se acreditó selección de ámbito, reconocimiento con 10 uds pendientes, confirmación de continuidad, enlace y vinculación del albarán ficticio desde el aviso existente y resolución con pendiente cero. La alerta de otro cliente quedó abierta y oculta. Auditoría con una apertura, un reconocimiento y una resolución para el aviso propio, y cero movimientos, reservas o trabajos en cola. Instancia temporal detenida. Vite 100 módulos.

La migración añade una tabla; la reversión de código conserva sus registros y el historial. El foco SQLite y MySQL está pendiente de ventana coordinada. La integración y verificación productiva corresponden a coordinación.

DEC-001. Cotejar el HEAD de codex/master-2027-alertas con origin. DEC-002. Continuar con las pruebas sintéticas de fechas, alcance, apertura, escalada, reconocimiento y resolución. Documentar la guarda y liberar la ventana compartida.

## Cierre de laboratorio

- SQLite focal, 4 pruebas y 62 aserciones. Se corrigió el corte de fecha para SQLite, donde el cast conserva la hora en el valor almacenado. Se acreditan el día actual de Madrid, escalada en medianoche, saldos por artículo, reconocimiento repetido, resolución y reapertura de la misma fila, así como aislamiento y revocación del ámbito.
- MySQL aislado 11 pruebas y 275 aserciones con las regresiones de avisos y Hoy. Registro LOGS/CENTRAL-003C/mysql/20261229-143519-focus-44115f9fbd81.txt. Motor detenido y guarda liberada. Vite 100 módulos, Pint y diff conformes. La inversión del diff de código recuperó el árbol eb19fbe7 de b85ee3ab en un índice independiente.
- Confirmado en Chromium a 390 px que el texto de cada actuación puede leerse sin desplazar horizontalmente el historial. El recinto aislado conserva un aviso propio resuelto y el de otro cliente activo. Dos aperturas para dos avisos, un reconocimiento y una resolución. Cero reservas, movimientos o cola. Servidor temporal detenido.

La comprobación productiva de lectura debe cotejar main, Forge, esquema y programador, y abrir Avisos de entrada → Alertas de recepción desde una sesión autorizada de Administración. El primer ciclo horario se verifica por su resultado y registros. Las pruebas que crean o resuelven alertas se hacen en la instancia permanente con avisos ficticios. El corte cubre avisos de recepción y deja las demás fuentes de alerta en la cola del mandato.

DEC-001. Cotejar el HEAD de codex/master-2027-alertas antes de promover. DEC-002. Registrar la integración, el primer ciclo horario y la verificación autenticada tras la publicación. Para revertir, conservar la nueva tabla con sus eventos y volver al código anterior.
