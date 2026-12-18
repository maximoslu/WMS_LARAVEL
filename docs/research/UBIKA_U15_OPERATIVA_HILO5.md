# MAXIMO WMS · U15.1 operativa y preparación U15.4

18/12/2026 · Administración · TRABAJO · Hilo 5.

Base conjunta de laboratorio `0bce6d86e1946e6de5775f3e0cc43893ec62a526`, cotejada con Hilo 3 y GitHub. Este worktree procede de `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. El checkout principal local estaba en `39d4212` con seis cambios versionados y archivos sin seguimiento de otros trabajos. GitHub main y Forge coinciden en `997556d` (despliegue `86145444`). CASA queda sin acceso directo. [Cierre del quinto corte](UBIKA_CORTE5_PUBLICACION.md)

El laboratorio recorre unidades por lote y palés identificados. La aceptación con lectores físicos, clientes y naves reales queda pendiente. U15.4 prepara la extensión por ámbito y U13.6 conserva pendiente la calibración real.

## U15.4 · Preparación del piloto

Todos los identificadores de esta tabla corresponden al laboratorio. Cada fila representa una propuesta que Almacén y Administración deberán evaluar por separado en la nave real candidata.

| Perfil | Cliente ficticio | Nave ficticia | Circuito base | Avance condicionado |
| --- | --- | --- | --- | --- |
| Unidades por lote, caducidad y reserva | U15-NIMBO | U15-NORTE | Recepción, preparación tradicional, albarán y ajuste autorizado | Tras conciliación y formación, ensayar ubicación guiada, picking por zona y cubeta, packing y carga con manifiesto. |
| Palés identificados y composición controlada | U15-DELTA | U15-SUR | Preparación por palé en el circuito autorizado del cliente | Con altura, carga, huecos, matrículas y tolerancia acreditadas, ensayar reserva por matrícula y política vigente de redondeo. |
| Tránsito por unidades | U15-NIMBO | U15-NORTE | Entrada confirmada y expedición ordinaria | Activar cross-docking tras acreditar muelle segregado, lote, cantidad disponible, enlace recepción-pedido y lectura de carga. |
| Devoluciones | U15-NIMBO y U15-DELTA | Norte y Sur, con cuarentena segregada | Recepción de devolución e inspección bajo autorización | Exigir evidencia privada, tope por expedición y decisión por destino. Conservar en cuarentena hasta resolución autorizada. |

### Condiciones físicas a documentar

| Evidencia | Responsable | Comprobación antes de abrir |
| --- | --- | --- |
| Lectura | Almacén | Registrar terminal y perfil. Escanear artículo, ubicación, lote y matrícula en la nave. Probar etiquetas dañadas, desconexión y repetición. Verificar el último acuse antes de repetir una acción física. |
| Impresión | Almacén e informática | Probar impresora y consumible en muelle y preparación. Verificar código, contraste, adhesión, tamaño y lectura tras manipulación. Retirar copias sobrantes y reconciliar la relación matrícula-partida. |
| Huecos y equipos | Responsable de instalaciones | Levantar planta, altura útil por nivel, peso, volumen, orientación, tipo de mercancía, capacidad y zonas restringidas. Conservar fecha, responsable y evidencia de acreditación. |
| Ruta | Prevención y Almacén | Recorrer origen y destino con el equipo autorizado. Comprobar anchura, giros, cruces peatonales, puertas, gálibo, zonas de espera y desvío seguro. Registrar sentido, equipo, alcance, fecha y referencia de la medida. |
| Turnos y formación | Jefatura de turno | Dos operarios diferenciados para recuentos, responsable de devolución, sustituto y escalado. Repetir lectura errónea, falta parcial, desconexión, retención y cierre de turno en el simulador antes del ensayo físico. |

### Secuencia de activación y conciliación

1. Administración autoriza explícitamente cliente, nave, perfil y alcance. Almacén asigna responsables, equipos y un turno de observación. Confirmar convivencia con los pedidos tradicionales. Abrir una ventana de control por alcance.
2. El responsable de turno registra el corte e identifica existencias por artículo, lote, matrícula y ubicación, reservas activas, cargas preparadas, viajes y retenciones abiertas. Administración guarda el saldo y el último ID de movimiento, la lista de pedidos vivos y la preliquidación aún abierta. Cotejar con el recuento físico y resolver cualquier diferencia previa al alta.
3. Ejecutar un documento acotado y conservar IDs de operación, línea, pedido, albarán, movimiento, manifiesto y devolución. Cada responsable firma el acuse de su tramo y valida el impacto esperado. Las tareas y las reservas de preparación no aumentan el saldo físico.
4. Conciliar el nuevo saldo como saldo inicial más entradas y devoluciones contabilizadas, menos expediciones, más ajustes autorizados. Los traslados mantienen el total de la nave y deben conservar contrapartida por ubicación. Confirmar el remanente de reserva, pérdida de elegibilidad por bloqueo/cuarentena y la no duplicidad de albarán, movimiento y cargo.
5. Con un resultado incierto, el operario para el tramo y comunica al jefe de turno. Antes de reintentar, comprobar el acuse de operación, escaneo, partida y contador de movimientos. Con diferencia física, realizar segundo recuento y elevar a Administración. Con diferencia documental o económica, Administración e Hilo 2 revisan la fuente y el abono procedente. Con una etiqueta o una ruta insegura, el responsable de turno mantiene el área cerrada. Registrar decisión, evidencia, responsable y hora.
6. Si el ámbito requiere volver al circuito tradicional, dejar de generar tareas avanzadas para ese alcance. Conciliar primero tareas activas, reservas, matrículas y mercancía en tránsito. La reanudación requiere validación de Administración y de Almacén.

### U13.6 · Cuaderno para calibración autorizada

| Captura por jornada completa (Europe/Madrid) | Fuente y trazabilidad |
| --- | --- |
| Alcance, fecha local, tipo de jornada, turno, operarios y equipos efectivos | Aprobación, parte de turno y listado de jornadas excluidas con motivo. Mantener el supuesto del escenario con fecha de corte y versión. |
| Unidades de entrada y salida por cliente y nave | Libro nativo por tipo exacto `RECEIPT` y `DISPATCH`, `effective_at` UTC entre límites de Madrid. Excluir el original si tiene reversión efectiva antes del cierre de consulta. Conservar el ID del movimiento y el intervalo. |
| Tarea y tiempo transcurrido | `OperationalTask.started_at` / `closed_at`. Registrar esperas, pausas, incidencias y tipo de operación por separado. El tiempo transcurrido incluye esperas. |
| Corte y expedición | `DispatchManifest.cutoff_at` y `GoodsDispatch.sent_at` unidos por el vínculo nativo de manifiesto y expedición. |
| Distancia de recorrido | Medición con equipo, condiciones, sentido y evidencia. Una distancia en planta solo describe geometría. |
| Saldo por ubicación al cierre | Exportación por alcance y hora, lote, matrícula, unidades, reservas y estado. El saldo administrativo calculado por cliente tiene cobertura distinta. |

Recoger al menos cinco jornadas completas comparables para el contraste disponible. Cruzar previsión congelada con eventos exactos, calcular error absoluto medio de entradas y salidas y conservar el número de días y las exclusiones. Validar de forma específica saldos y pedidos antes de calibrar el panel. El ensayo sintético deja las observaciones reales y los resultados de calibración pendientes.

## Punto de control · 18/12/2026 16:32 Madrid

Rama `codex/ubika-u15-operativa-hilo5`, desde el SHA del quinto corte. MySQL 8.4.13 propio en loopback con esquema de demostración vacío, .env ausente y servicio web independiente previsto. Matriz y preparación guardadas. Se está validando la primera carga sintética para ejecutar los recorridos y recoger saldos y capturas. El código de la carga queda local hasta que funcione en el laboratorio.

**Reanudación.** DEC-001, identifica CASA o TRABAJO por ruta y remoto, conserva todos los pendientes, coteja GitHub y Forge en lectura y abre un worktree limpio de `codex/ubika-u15-operativa-hilo5` sobre el quinto corte publicado. DEC-002, tras cada avance significativo y antes de pruebas prolongadas, actualiza este informe, SESSION_LOG.md, memoria y resumen compartido, y publica un punto seguro con SHA, pruebas, limitaciones y siguiente acción. Continúa por el ensayo MySQL vacío, la carga de demo, los nueve recorridos y la aceptación del piloto aún física. Conserva la operativa tradicional y el límite de scope del Hilo 5.