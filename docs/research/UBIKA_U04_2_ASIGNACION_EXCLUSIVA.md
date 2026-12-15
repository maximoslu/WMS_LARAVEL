# U04.2 · Asignación exclusiva y recuperación de tareas

## Control 1 · 15/12/2026 17:32 Madrid · Administración / TRABAJO

DEC-001 completada. TRABAJO C:/DEV/WMS_LARAVEL_PORTATIL en 39d4212 con seis cambios versionados y archivos sin seguimiento preservados. CASA no accesible. Cierre U04.1 publicado en 613b1e9. Base y release cotejadas en 8ab542f y Forge 85864844. Se abre codex/ubika-u04-2 desde main vigente. Avance formal 21/91.

DEC-002. Se publica este control antes de implementar. Primera acción exacta: integrar una asignación con caducidad y vínculo a sesión en la misma transacción del motor existente. Probar recuperación, expedientes físicos inciertos y concurrencia MySQL. Usar TI-AUTOMOTIVE en documentación nueva. Pilotos sin habilitar. U04.3 fuera de alcance.

## Control 2 · 15/12/2026 17:40 Madrid · Candidata antes de suites

La asignación se persiste en la misma fila de la tarea, con una generación, una huella de la sesión autenticada y su vencimiento. El bloqueo de la fila precede al cambio de propietario, la renovación y la ejecución. Los reintentos consultan el recibo de U04.1. La recuperación de un paso físico incierto exige comprobante vigente o resolución explícita y motivada de Administración después de verificar que el origen no contiene evidencia de ejecución.

Prueba focalizada SQLite inicial 15 / 334. MySQL 8.4 aislado en localhost 33325: aplicado sobre 8ab542f, rollback vacío y reaplicación del cambio aditivo correctos. Pendientes carreras multiproceso, regresiones completas, Vite y verificación productiva. Avance formal 21/91.
## Contrato de asignación para la futura PDA

Todas las rutas viven bajo `/gestion/tareas-operativas`. Usan autenticación web, CSRF en escrituras y el ámbito cliente/nave de U04.1. La sesión debe ser propia del dispositivo. El servidor calcula su huella y nunca la expone. El identificador de asignación coincide con el UUID de toma. La respuesta identifica la asignación como vigente y devuelve su ID al responsable en la sesión que la tomó. Un UUID por sí solo no autoriza comandos.

| Operación | HTTP | Entrada y respuesta |
| --- | --- | --- |
| Consultar tareas disponibles | GET `?available=1` | Lista paginada en prioridad, alta e ID. Operador con habilitación. Incluye tareas pendientes sin responsable y tareas propias que pueden recuperarse. Los filtros cliente, nave y estado se conservan. |
| Adquirir o recuperar una asignación vencida | POST `/{id}/asignacion` | `operation_key` UUID nuevo para cada toma y `version` obtenida del servidor. Devuelve comprobante, versión, `next_step_id` y `assignment` con ID, vencimiento y periodo recomendado. Repetir exactamente la toma mientras esa generación siga vigente devuelve el mismo comprobante. |
| Consultar asignación, recuperar tarea y ver siguiente paso | GET `/{id}` | Estado, pasos, comprobantes, autor y fecha, eventos paginados, `next_step_id` y estado de asignación `current`, `busy`, `expired`, `unclaimed` o `closed`. Si la sesión anterior ya caducó, vuelve a autenticarte y adquiere cuando venza la asignación. |
| Renovar | PUT `/{id}/asignacion` | `assignment_id` vigente. Devuelve el vencimiento efectivo. Una renovación no cambia la versión de la tarea ni crea eventos por latido. La actividad aceptada también puede renovar. |
| Iniciar trabajo físico, confirmar, declarar incidencia o liberar | POST `/{id}/comandos` | `operation_key`, `version`, `action` y, para el operador, `assignment_id`. Reutiliza `start_step`, `confirm_step`, `incident` y `release`. Los pasos físicos se inician en el servidor antes de ejecutarlos y se confirman con comprobante del origen. |
| Reasignar y resolver resultado incierto | POST `/{id}/comandos` | Administración con ámbito. `reassign` exige responsable nuevo y motivo. Puede pasar a pausada una tarea en curso si la asignación caducó y el resultado físico está despejado. `reconcile_step` exige motivo, paso y resolución explícita. |

La vigencia es de 300 segundos, con latido recomendado de 60. Configuración de servidor `WMS_TASK_ASSIGNMENT_TTL_SECONDS` y `WMS_TASK_HEARTBEAT_SECONDS`. Límites mínimos de 30 y 5 segundos. El latido no puede configurarse por encima de la mitad de la vigencia. Se renueva como máximo una vez por intervalo. Todos los vencimientos se deciden con reloj del servidor. El timeout no cambia el responsable, los pasos, el estado del origen ni el inventario. La renovación y los cambios de asignación se serializan sobre el bloqueo de la tarea.

Tras perder una respuesta, reenvía el mismo UUID y el mismo cuerpo desde la sesión original o consulta la tarea. Un comprobante repetido es histórico. Antes de ejecutar la siguiente acción, consulta la versión y el paso vigentes. La asignación vencida o sustituida no permite nuevas confirmaciones. Cambio de versión, tarea cerrada o conflicto de vigencia devuelven 409. Ámbito ajeno devuelve 404, rol insuficiente 403, sesión ausente 401, CSRF vencido 419 y datos o evidencia inválidos 422.

La tarea conserva un paso físico iniciado tras una desconexión. Administración puede documentar `confirmed` con el comprobante vigente, o `not_executed` con motivo y comprobación física explícita si el origen no contiene evidencia de ejecución. Si existe evidencia, el servidor exige conciliarla antes de autorizar una repetición. Esta resolución nunca crea movimientos ni corrige stock. Las operaciones independientes de recepción, expedición o inventario mantienen su autorización y son el origen de los comprobantes. El contrato de tareas protege los comandos de la tarea y no convierte esos flujos en comandos de PDA.

Migración aditiva de tres columnas nulas. Mantiene íntegro el histórico U04.1. La retirada en laboratorio se limita a esquemas sin asignaciones ni eventos de U04.2. Ante regresión después de un piloto, detener el uso de terminales, conservar columnas, eventos y comprobantes y conciliar las tareas en curso antes de volver al código anterior.

## Control 3 · 15/12/2026 17:43 Madrid · Candidata verificada

SQLite general OK (1142 tests, 8492 assertions). MySQL 8.4.13 OK (408 tests, 3343 assertions). Vite 69 módulos, Pint y diff comprobados. Instalación limpia y actualización correctas. El rollback vacío se aplicó y reaplicó. Con asignaciones ficticias guardadas la retirada se negó y conservó la migración. Siete carreras multiproceso con conexiones MySQL separadas superadas. Main 8ab542f y Forge 85864844 cotejados. Avance formal 21/91 hasta completar la verificación productiva.

| Criterio | Resultado acreditado |
| --- | --- |
| AC-U042-01 y 02 | Dos operarios y dos sesiones del mismo usuario. Una única adquisición efectiva en cada carrera. |
| AC-U042-03 y 04 | La sesión vigente renueva sin cambiar versión. La caducada no renueva ni confirma trabajo nuevo. |
| AC-U042-05 y 08 | Recupera pasos y recibos del servidor. Continúa por el primer pendiente y conserva la confirmación previa. |
| AC-U042-06 y 07 | Un UUID repetido devuelve el recibo original sin duplicar efectos. La sesión sustituida queda invalidada. |
| AC-U042-09 | Un paso físico incierto no se inicia de nuevo ni se reasigna hasta comprobarlo. Si existe un movimiento, se exige evidencia para confirmar y se rechaza declarar que no se ejecutó. |
| AC-U042-10 | Consulta y adquisición denegadas fuera del par cliente/nave autorizado. |
| AC-U042-11 | Si renueva primero, sigue una asignación vigente. Si la reasignación tras vencer se confirma primero, el latido antiguo se rechaza. |
| AC-U042-12 y 13 | La tarea cerrada no se toma ni se ejecuta. La recuperación mantiene stock, reservas y movimientos. |
| AC-U042-14 | TI-AUTOMOTIVE de laboratorio: 1.800 solicitadas, 1.100 expedidas de dos lotes, 700 pendientes, reconexión al siguiente paso, relevo y cierre con dos movimientos y sin duplicados. |

Primera acción pendiente: supervisar la release automática, confirmar SHA y migración, comprobar rutas y roles, worker, cola, scheduler, salud y acceso. Verificar en solo lectura el pedido unitario y la ausencia de pilotos.

## Control 4 · 15/12/2026 17:46 Madrid · Cierre técnico U04.2

Administración / TRABAJO. [GitHub main 2fc3a60](https://github.com/maximoslu/WMS_LARAVEL/commit/2fc3a60056a2ef34da6860756a01608e479e0c9c) y [Forge 85871771](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85871771) activos. Base 8ab542f. El [diagnóstico de solo lectura 15504627](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15504627) acredita SHA, lote 63, siete rutas autenticadas con roles, seis programas, cero habilitaciones, asignaciones, tareas, pasos y eventos, y cero trabajos pendientes o fallidos. Worker Running y scheduler instalado cada minuto. /up y /login HTTP 200. La consulta de tareas sin sesión respondió HTTP 401. El JavaScript de pedidos servido coincide con el build.

La vigencia efectiva es de 300 segundos, con latido recomendado de 60. La sesión anterior no puede renovar ni confirmar al caducar o ser sustituida. Los comprobantes, autor y fecha se conservan. AC-U042-01 a AC-U042-14 superados. SQLite 1.142 / 8.492. MySQL 408 / 3.343 y focalizada del motor, asignación y pedido unitario 15 / 334. Siete carreras MySQL multiproceso. Vite compiló 69 módulos. Pint y diff comprobados. Instalación limpia y actualización correctas. Reversión y reaplicación probadas sin asignaciones. La protección impide retirar el esquema con historial.

TI-AUTOMOTIVE conserva la excepción exclusiva de déficit unitario. En producción, PMBE0004ABF73 devuelve una opción y acepta 1.800 unidades sin asignar a partida o lote y con cero errores. Laboratorio: se expidieron 1.100 de dos lotes, quedaron 700 pendientes, reconexión y cierre con dos movimientos y sin duplicados. Cero pilotos y cero tareas ficticias en producción.

Avance formal 22/91 (24,18 %), U04 2/6. Validación técnica concluida. Administración y Almacén conservan la aceptación operativa previa al primer piloto. El contrato de la futura PDA está documentado. U04.3 espera un nuevo encargo.

DEC-001. TRABAJO C:/DEV/WMS_LARAVEL_PORTATIL sigue en 39d4212 con seis cambios versionados y demás pendientes preservados. La rama U04.1 codex/ubika-u04-1-integracion sigue en 613b1e9. CASA no accesible desde este equipo. Candidata y cierre en codex/ubika-u04-2. Las bases y registros de ejecución ficticios quedan en el laboratorio de TRABAJO. Las pruebas y su evidencia resumida se pueden reproducir desde GitHub.
DEC-002. Continuidad publicada en ambos planes, informe vivo, memoria, registro y resumen compartido. Siguiente acción exacta en CASA: hacer fetch preservando su checkout, cotejar 2fc3a60 / 85871771 y leer el control 4 de codex/ubika-u04-2 antes de cualquier nuevo encargo. Para un piloto, Administración revisa las habilitaciones y Almacén recorre toma, desconexión y comprobación física. Saldo no visible.
