# U04.1 · Motor de tareas operativas

## Control 1 · Inicio y relevo preventivo · 14/12/2026 19:58 Madrid · Almacén / CASA

Saldo comunicado 22 %. Se prepara el relevo desde el inicio. Checkout CASA D:/dev/WMS_LARAVEL, main local limpio en 59c25eb y 54 commits detrás de GitHub. Se conservan bbe359f, d7261bb y 8798015 y los archivos preexistentes. TRABAJO queda sin inspección actual desde CASA. Main d8c1c621c73b5d589964068957715fab6b6ecf73, Forge 85767625 terminado, /up HTTP 200. Relevo U03.6 d44b140, control 6. Worktree aislado codex/ubika-u04-1. Docker operativo y PHP con PDO MySQL y SQLite. No se reutilizan laboratorios de otras entregas. Avance formal 20/91, U03 6/6.

DEC-001. Identifica el equipo, actualiza referencias, compara GitHub con Forge y preserva los trabajos ajenos. Continúa desde codex/ubika-u04-1. Primera acción exacta: localizar modelos de tareas, workflows de operaciones, auditoría, asignaciones y cola, y documentar el modelo canónico y sus pruebas.

DEC-002. Publica el diseño y el relevo para Administración y Almacén en esta rama. Al 20 % prepara el relevo, al 10 % detén desarrollo y al 5 % entrega el informe sin más herramientas. U04.2 y la activación de pilotos quedan fuera de este control.

## Control 2 · Contrato funcional y relevo · 14/12/2026 19:59 Madrid · Almacén / CASA

El control inicial está publicado en 95d3b61. La rama recupera la documentación de U03.6 y conserva el árbol operativo de main d8c1c62. Este encargo entrega diseño, matriz de pruebas y criterios de aceptación. U04.1 permanece abierta hasta implementar y acreditar el contrato. Avance formal 20/91 (21,98 %), U04 0/6.

### Qué se reutiliza

| Mecanismo en la base d8c1c62 | Uso previsto |
| --- | --- |
| [GoodsDispatchWorkflowService](../../app/Services/GoodsDispatches/GoodsDispatchWorkflowService.php), pedidos, entradas y sus líneas | Las operaciones y sus estados comerciales siguen siendo la referencia del trabajo. El motor referencia la operación y registra la evidencia devuelta por su flujo existente. |
| [StockInventorySessionService](../../app/Services/Stock/StockInventorySessionService.php), sesión de inventario y ubicaciones comprobadas | Reutilizar sesiones, responsables de comprobación y reglas de conciliación. Una tarea puede referenciar una comprobación existente sin crear otra sesión ni repetir un conteo. |
| [StockAvailability](../../app/Services/Stock/StockAvailability.php), [StockRotation](../../app/Services/Stock/StockRotation.php) y [InventoryMovementService](../../app/Services/Inventory/InventoryMovementService.php) | La selección, los compromisos de stock y las mutaciones físicas permanecen en sus servicios. Confirmar una tarea requiere evidencia del origen allí donde tenga efecto físico. |
| [AuditLogService](../../app/Services/Audit/AuditLogService.php), roles y naves | Reutilizar auditoría de negocio y correlación, reglas de acceso y relación cliente–nave. Warehouse permite naves compartidas. User expone cliente y roles, sin asignación operativa por nave encontrada en esta base. |
| [Cola y notificaciones](../../app/Jobs) y [programador](../../routes/console.php) | Ejecutan procesos técnicos. El estado del trabajo humano vive en la base de datos del WMS y se puede consultar aunque esos procesos se reinicien. |

La búsqueda de modelos, rutas, migraciones y pruebas no encontró un agregado general de tareas y pasos. El plan maestro ya distingue esta ausencia de los flujos existentes.

### Modelo propuesto

| Registro | Contrato |
| --- | --- |
| Tarea operativa | Identificador, client_id y warehouse_id obligatorios, tipo de trabajo, tipo de origen permitido, referencia al origen, clave estable de ocurrencia, prioridad, estado, responsable opcional y versión. Marcas de alta, actualización, primer inicio y cierre, con actor de alta y de cierre. |
| Paso | Pertenece a una sola tarea. Posición única dentro de la tarea, tipo de instrucción, referencia a línea o ubicación cuando corresponda, condición de obligatoriedad, estado y marcas de inicio y confirmación. Conserva la evidencia de la operación ejecutada y el usuario que la confirmó. Se preserva el orden y se cierra un paso obligatorio antes de avanzar al siguiente obligatorio. |
| Evento de tarea | Registro inmutable de transición y comprobante de reintento. Guarda tarea, paso cuando corresponda, acción, estado y responsable anteriores y nuevos, actor, fecha UTC, motivo y referencia de correlación. La pareja tarea y clave de operación es única. Misma clave con otra acción, actor o datos devuelve conflicto. El resultado previo se devuelve únicamente tras comprobar el alcance del solicitante. |

La creación usa una clave de negocio única por cliente, nave, tipo de tarea, operación origen y ocurrencia. Permite, por ejemplo, preparar dos expediciones parciales del mismo pedido con referencias de expedición distintas. Tipo y referencia de origen se resuelven desde una lista cerrada de flujos del servidor. Se verifica su cliente, sus ubicaciones y la nave efectiva. Una nave exclusiva solo acepta su cliente; una nave compartida exige que la operación pertenezca al cliente explícito. Si la nave no puede deducirse, se requiere una selección administrativa comprobable. Las fechas se guardan en UTC y se muestran en la zona operativa. La prioridad usa urgente, alta, normal y baja, con desempate por fecha de alta e identificador.

### Ciclo de vida y permisos

| Acción | Estado inicial → final | Condición y efecto |
| --- | --- | --- |
| Asignar | Pendiente → pendiente | Administración asigna un usuario activo de Almacén habilitado para cliente y nave. Una tarea sin responsable no se puede iniciar. |
| Iniciar o reanudar | Pendiente o pausada → en curso | Solo el responsable vigente. Se fija el primer inicio una vez y cada reanudación deja un evento. |
| Pausar | En curso → pausada | Responsable vigente. Conserva asignación y pasos ya confirmados. Registra el motivo. |
| Declarar incidencia | En curso o pausada → con incidencia | Responsable vigente o Administración, con motivo. Impide comenzar y confirmar nuevos pasos hasta resolución. |
| Resolver incidencia | Con incidencia → pausada | Administración registra la resolución. Conserva evidencias y deja la reanudación al responsable. |
| Liberar | Pendiente, en curso o pausada → pendiente sin responsable | Responsable vigente o Administración, con motivo, si no hay acción física iniciada con resultado incierto. Conserva los pasos confirmados. La siguiente asignación parte del primer paso pendiente. |
| Reasignar | Pendiente o pausada → mismo estado con otro responsable | Administración, motivo y nuevo responsable activo dentro del ámbito. Una tarea en curso se pausa antes. Una incidencia se resuelve antes de reanudar trabajo. |
| Confirmar paso | Tarea en curso; paso pendiente/en curso → confirmado | Responsable vigente, orden de pasos respetado y evidencia del origen si corresponde. Una confirmación repetida no invoca de nuevo el flujo físico. |
| Cerrar | En curso → cerrada | Responsable vigente, con todos los pasos obligatorios confirmados, sin resultado físico incierto. Estado terminal, con actor y fecha. Las correcciones del origen mantienen su circuito y pueden motivar una tarea posterior explícita. |

Los permisos se recalculan en cada comando. Se reutilizan los roles de Administración y Almacén. La habilitación por nave y cliente debe representarse explícitamente en la implementación cuando no exista una relación utilizable. Hasta que exista esa asignación comprobable, se deniega el comando operativo. La autorización del origen sigue siendo necesaria. El portal Cliente queda fuera del contrato de mutación.

El servicio de comandos comprueba alcance, versión y estado; bloquea la fila de tarea y los pasos afectados, registra el evento y actualiza estado y responsable en una sola transacción. Si un comando también toca el origen, su integración conserva el orden de bloqueo y la idempotencia del flujo existente. Un origen fuera de la misma transacción requiere reconciliar su comprobante antes de confirmar el paso. La modificación del origen, por ejemplo cancelar un pedido, impide nuevas confirmaciones que hayan quedado inválidas. Esta fase define asignación administrativa y controles de escritura de la tarea. La toma exclusiva por terminal y la recuperación tras desconexión son U04.2.

### Pruebas preparadas y criterios de aceptación

Usar dos clientes ficticios, una nave exclusiva por cliente y una nave compartida. Crear un responsable activo, otro de la misma nave, un usuario de ámbito ajeno, un usuario inactivo, Administración y un usuario de portal. Usar un origen real de expedición ficticia con dos pasos obligatorios y uno opcional. Probar SQLite en memoria y MySQL 8.4.13 en un esquema exclusivo nuevo, con pruebas HTTP según se habilite una entrada al servicio. Las pruebas siguientes son especificaciones para la implementación.

| Caso | Ejecución | Criterio observable |
| --- | --- | --- |
| T01 · Creación y vínculo | Crear, repetir la clave, cambiar el origen con la misma clave y crear una expedición parcial distinta del mismo pedido. | Una tarea para el primer origen; conflicto ante cambio de datos; ocurrencia válida independiente. Las dos conservan cliente y nave. |
| T02 · Aislamiento | Cruce de cliente y nave exclusiva, nave compartida con cliente ajeno, rol Cliente, usuario inactivo y ausencia de habilitación. | Mutación y consulta denegadas según alcance. Cero eventos, cambios de estado o filtraciones. |
| T03 · Estados | Ejecutar asignación, inicio, pausa, reanudación, incidencia, resolución y cierre. Intentar cerrar con un paso obligatorio pendiente o desde incidencia. | Estados, responsables, horas y motivos coinciden con la matriz. Los intentos inválidos no alteran registros. |
| T04 · Liberación y relevo | Confirmar el primer paso, pausar, liberar, reasignar, reanudar. Repetir con resultado físico incierto. | El nuevo responsable continúa en el segundo paso. El anterior ya no puede escribir. La liberación incierta se rechaza y conserva el historial. |
| T05 · Reintentos | Repetir creación, confirmación y cierre con la misma clave; cambiar actor o entradas con la clave previa. | Se conserva un evento por comando y una sola evidencia; claves incompatibles devuelven conflicto sin revelar información ajena. |
| T06 · Escritores concurrentes | Dos conexiones MySQL envían inicio o reasignación sobre la misma versión. | Una transición efectiva. La otra obtiene conflicto o el comprobante del mismo reintento. El caso no valida toma exclusiva de terminal ni recuperación. |
| T07 · Saldo y fallos | Comparar reservas, stock y libro antes y después de transiciones administrativas; confirmar el paso físico con evidencia del origen y forzar un fallo del evento dentro de la transacción. | Transiciones administrativas dejan saldo intacto. Un paso físico se vincula a la única evidencia del origen. Ante error atómico se conserva el estado anterior y se puede reintentar. |
| T08 · Históricos | Cerrar dentro de un flujo con DECA, cancelar un origen con pasos pendientes y reejecutar entradas, salidas e inventarios existentes. | Los estados comerciales, documentos, movimientos y conciliación se conservan. Se rechazan nuevas confirmaciones del origen invalidado. |

Entorno comprobado en CASA. Docker 29.10.1 y PHP con PDO MySQL y SQLite. Se observaron apagados los contenedores de entregas anteriores. No se arrancó un esquema para este diseño ni se ejecutaron pruebas de un motor aún no implementado. Las cifras de U03.6 siguen siendo su evidencia, no una prueba de U04.1.

### Relevo para Administración y Almacén

Administración debe revisar el alcance de asignación por cliente y nave, la resolución de incidencias y qué evidencias del origen permiten cerrar trabajo. Almacén debe recorrer T03 y T04 con una expedición ficticia y confirmar que el relevo continúa desde el paso pendiente. La primera implementación se aísla en una rama desde este contrato: migración aditiva, servicio de comandos y pruebas T01–T08 antes de conectar productores reales. Main y Forge mantienen U03.6. Sin código operativo nuevo ni despliegue. Saldo inicial comunicado 22 %; saldo actual no visible.

DEC-001. Identifica CASA o TRABAJO, ejecuta fetch, coteja d8c1c62 con Forge 85767625 y conserva los pendientes. Lee este contrato desde codex/ubika-u04-1. Primera acción exacta: revisar con Administración la habilitación por cliente y nave, y recorrer con Almacén el relevo T04. Si el encargo autoriza implementar, comenzar por las tablas y el servicio de comandos con T01–T06 en laboratorio aislado.

DEC-002. Publica el siguiente avance antes de suites o builds. Mantén el relevo preparado al 20 %, detén desarrollo al 10 % y emite informe inmediato al 5 %. U04.2, pilotos y despliegue de código parcial quedan fuera del encargo.

## Control 3 · Cierre de sesión para Administración · 14/12/2026 20:09 Madrid · Almacén / CASA

Saldo comunicado 16 %. Relevo preventivo del control 2 verificado en GitHub en ee6e0c2dabe42cbd5fb09085a3f09015540e654f. Main remoto d8c1c621c73b5d589964068957715fab6b6ecf73 coincide con la última release de Forge 85767625, terminada. El checkout principal CASA está limpio en 59c25eb, 54 commits por detrás. Se preservan bbe359f, d7261bb y 8798015, además de los archivos locales preexistentes. TRABAJO no es accesible desde CASA y su estado actual queda sin verificar.

Los seis contenedores de laboratorio estaban detenidos. El cierre solo actualiza documentación. Avance formal 20/91 (21,98 %). U03 completada técnicamente, U04.1 diseñada y pendiente de implementación, U04 0/6.

DEC-001. En TRABAJO, identifica el checkout, ejecuta fetch, coteja d8c1c62 con Forge 85767625 y conserva cualquier pendiente ajeno. Abre este control en codex/ubika-u04-1. Administración debe revisar quién puede asignar por cliente y nave; Almacén debe recorrer el caso T04 y acordar cómo se conserva la evidencia del paso confirmado. La implementación requiere un encargo explícito.

DEC-002. Se cierra la sesión de Almacén para el cambio de usuario con el relevo publicado. Las pruebas, pilotos, U04.2 y cambios de producción quedan fuera de este cierre.

## Control 4 · Inicio de implementación · 15/12/2026 06:13 Madrid · Administración / TRABAJO

GitHub main `d8c1c621c73b5d589964068957715fab6b6ecf73`. Relevo CASA `7966196eb66f4fa80ad8d65deb37a783f098bf83`, recuperado en `codex/ubika-u04-1`. El árbol operativo de partida coincide con main. Forge 85767625 y SHA constan en diagnóstico 15460175, último acreditado antes de este control. /up y /login HTTP 200 observados. Checkout principal TRABAJO `C:/DEV/WMS_LARAVEL_PORTATIL` en `39d4212`; se preservan los seis archivos ajenos y los demás pendientes. CASA local no accesible desde TRABAJO. Worktree `C:/Users/jorge/.codex/worktrees/ubika-u04-1/WMS_LARAVEL`. Docker restablecido, PHP 8.4.22 con PDO MySQL y SQLite. Laboratorio por inicializar.

Decisión conservadora. Administración y Almacén necesitan habilitación explícita del par cliente/nave. Superadmin puede mantener habilitaciones y administrar tareas dentro de su alcance de cuenta. Almacén opera sus propias asignaciones vigentes. Se reconocerán comprobantes persistidos de expedición, recepción e inventario; el motor no repite acciones de origen ni modifica reservas, stock o rotación. La entrada HTTP es para el motor; no se conectan productores automáticos ni pilotos.

Este control cambia informe, sesión y memoria. Pruebas y build pendientes. Avance formal 20/91. Primera acción exacta: crear la migración aditiva, la autorización, el resolvedor de orígenes y el servicio de comandos bajo transacción. Después, reproducir T01–T08 en bases desechables previamente migradas mediante `migrate`.

DEC-001. Identifica CASA o TRABAJO y el origen del worktree. Lee AGENTS.md, sesión, memoria, ambos planes, resumen compartido y controles de U04.1. Ejecuta fetch, contrasta main y Forge, identifica cambios locales y preserva los trabajos ajenos. Comprueba el laboratorio antes de probar.

DEC-002. Publica el punto inicial antes del código, un control tras avances significativos y como máximo cada diez minutos cuando sea posible, y un control antes de suites, builds e integración. Actualiza informe, sesión, memoria y resumen compartido. Al 20 % prepara el relevo, al 10 % detén desarrollo, al 5 % entrega el informe sin más herramientas. Publica avances incompletos solo en desarrollo. Aplica DEC-003 y DEC-004 y mantén U04.2 fuera del encargo.

## Control 5 · Motor y entrada HTTP · 15/12/2026 06:20 Madrid · Administración / TRABAJO

Control inicial publicado en `7755ad3`. En desarrollo: migración de habilitaciones, tareas, pasos y eventos; permisos por par, entrada HTTP autenticada, resolución de expediciones, recepciones e inventario, y validación de comprobantes de movimientos, inventario y consumo de reservas. Servicio bajo bloqueo de fila y versión, evento inmutable que conserva el recibo del comando y auditoría de negocio en la misma transacción. T04 preserva al autor original de cada paso y bloquea la cesión mientras haya una acción física incierta.

No hay conexión automática a productores ni habilitaciones sembradas. MySQL 8.4.13 escucha en `127.0.0.1:33324/wms_u041_test`. Implementación publicada antes de pruebas. Pendientes T01–T08, concurrencia real, recuperación, build y Forge. Primera acción exacta: crear las pruebas del contrato y aplicar migraciones aditivas en bases de laboratorio sin usar el reinicio destructivo de Laravel. Avance formal 20/91. Saldo no visible.

## Control 6 · Antes de suites y build · 15/12/2026 06:26 Madrid · Administración / TRABAJO

Motor publicado en `c09338c`. T01–T08 pasan en SQLite con 126 aserciones. T04 comprueba el rechazo de relevo ante una acción física incierta y la continuación desde el primer pendiente, con todos los campos del paso confirmado intactos. T07 deja intacta una reserva de otro pedido y prueba que un fallo de auditoría revierte el comando. T08 compara el DECA histórico y su PDF. Se publica la prueba de concurrencia multiproceso MySQL antes de ejecutarla.

Primera acción exacta. Aplicar, revertir sobre tablas vacías y volver a aplicar la nueva migración en el contenedor ficticio. Ejecutar SQLite general, MySQL focalizado, concurrencia y Vite. Publicar evidencias antes de integrar. Avance formal 20/91 y saldo no visible.

## Control 7 · 15/12/2026 16:29 Madrid · Administración / TRABAJO

DEC-001 completada. TRABAJO C:/DEV/WMS_LARAVEL_PORTATIL en 39d4212 con seis archivos modificados y pendientes sin seguimiento preservados. CASA no accesible desde este equipo. GitHub main c7d2319 coincide con Forge 85862990 Desplegado. U04.1 histórica acdda6e, limpia y publicada sobre d8c1c62. Candidata aislada codex/ubika-u04-1-integracion creada desde c7d2319. El 20/91 sigue vigente.
DEC-002. Se publica este control antes de recuperar código. Próxima acción: recuperar el motor y sus pruebas por alcance, revisar las interacciones con CiAuto y aplicar la migración en MySQL desechable sobre el esquema de main.

## Control 8 · 15/12/2026 16:32 Madrid · Administración / TRABAJO

Motor, rutas, migración y pruebas recuperados de acdda6e. Revisión de alcance: solo se escriben tareas, pasos, eventos, habilitaciones y auditoría. Los comprobantes se leen del flujo de origen, con el pedido bloqueado antes de la expedición. CiAuto conserva las reglas, importadores y vistas de main. Prueba integrada ampliada a 1.800 unidades, dos lotes, 1.100 expedidas, 700 pendientes, relevo y reintento sin nuevas deducciones. El ensayo focalizado ejecutó las transiciones y detectó una comparación de representación decimal de ocupación corregida a valor numérico. Vite 69 módulos. MySQL 8.4.13 disponible, sin tabla de migraciones en wms_u041_test.
Primera acción pendiente: migrar el esquema de main y aplicar, revertir y reaplicar U04.1 con tablas vacías. Probar también instalación limpia, suite general, MySQL focalizado y concurrencia. Candidata en desarrollo y avance 20/91.

## Control 9 · 15/12/2026 16:37 Madrid · Administración / TRABAJO

Migración aplicada sobre el esquema de c7d2319, revertida con tablas vacías y reaplicada en lote 2 del laboratorio. Instalación limpia MySQL 8.4.13 también correcta. Comparación de esquemas de ambos recorridos: 54 columnas, 34 posiciones de índices y 13 claves foráneas coincidentes. Con tareas ficticias guardadas, la reversión se negó y conservó la migración y el historial.

El ensayo multiproceso reprodujo un 409 erróneo ante el mismo UUID por la vista anterior de MySQL REPEATABLE READ. Lectura vigente del recibo bajo bloqueo después de bloquear la tarea. Ensayo final: mismo UUID y un evento; UUID distinto y 409; reasignaciones competidoras y 409. Prueba de turno en modo palés y mixto, más el caso completo de 1.800 unidades. Las pruebas conservan la evidencia y comprueban que cerrar la tarea no altera el saldo. El comparador del recibo compara el JSON ignorando el orden de claves. Las regresiones de PDF y del importador usan una descripción dentro del límite del campo e inyectan un fallo en la segunda inserción sin DDL específico de SQLite. Sus aserciones se conservan.

Suites finales SQLite y MySQL en curso. Vite 69 módulos. Próximo paso: cotejar resultados, aplicar Pint, revisar diff y verificar que main y Forge siguen en c7d2319 / 85862990 antes de promover. Avance formal 20/91.

## Control 10 · 15/12/2026 16:39 Madrid · Candidata verificada

SQLite general: OK (1137 tests, 8367 assertions). MySQL 8.4.13: 403 pruebas y 3.218 aserciones. T01–T08 más el circuito de unidades: 10 pruebas y 209 aserciones en MySQL. Concurrencia multiproceso con tres casos superados. Vite 69 módulos, Pint y diff comprobados. Main y Forge cotejados en c7d2319 / 85862990. Se integra solo la candidata de U04.1 y se espera el despliegue automático.

Primera acción tras la activación: cotejar migración, rutas y permisos, worker, cola y scheduler, salud y acceso. Verificar en solo lectura el pedido por unidades y confirmar cero habilitaciones, tareas y pilotos. Si hay una regresión crítica, revertir el cambio de código a través de GitHub y Forge dejando las tablas aditivas disponibles. El avance oficial se actualiza tras esta comprobación.

## Control 11 · 15/12/2026 16:43 Madrid · Cierre técnico U04.1

Administración / TRABAJO. [GitHub main 8ab542f](https://github.com/maximoslu/WMS_LARAVEL/commit/8ab542f976dde63b0ec271d031e34c9145b01bcf) y [Forge 85864844](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85864844) verificados. Base c7d2319. El [diagnóstico de runtime 15502159](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15502159) confirma el SHA activo, cinco rutas con autenticación y mínimos por rol y seis programas Laravel. Worker de base de datos en ejecución y scheduler de Forge instalado cada minuto. /up y /login HTTP 200. La ruta de tareas sin sesión respondió HTTP 401. El JavaScript de pedidos servido coincide con el build local.

El [diagnóstico MySQL 15502140](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15502140) acredita migración en lote 62 y cero habilitaciones, tareas, pasos y eventos. Cero trabajos en cola y cero fallidos al comprobar. Las tres modalidades siguen disponibles. PMBE0004ABF73 devuelve una opción y admite 1.800 unidades en una línea sin asignar a partida o lote. CiAuto conserva su excepción y es el único cliente con el permiso. Ambas consultas se ejecutaron en solo lectura.

SQLite general 1.137 / 8.367. MySQL 8.4.13 403 / 3.218 y focalizada T01–T08 más pedido unitario 10 / 209. Vite 69 módulos, Pint y diff correctos. Instalación limpia y actualización equivalentes. Retirada en laboratorio comprobada con tablas vacías. Con datos, la protección conserva historial. Recuperación productiva ante regresión crítica: revertir el código mediante GitHub y Forge, conservando las tablas y sus datos. Tres ensayos concurrentes superados. T04 conserva comprobante, autor y fecha originales, continúa desde el primer paso pendiente y bloquea el relevo de una acción física incierta. El parcial de 1.100 unidades de dos lotes dejó 700 pendientes, dos movimientos y ocupación conciliada. Repetir confirmación, repetir expedición o cerrar la tarea no duplicó el consumo.

Avance formal 21/91 (23,08 %), U04 1/6. Sin pilotos ni tareas comerciales de prueba en producción. La validación técnica se hizo desde Administración / TRABAJO. Queda la aceptación operativa de Administración y Almacén antes de habilitar un par. Próximo hito: U04.2 con encargo explícito.

DEC-001. TRABAJO principal en C:/DEV/WMS_LARAVEL_PORTATIL, 39d4212, con sus pendientes originales. CASA no accesible en esta sesión. Rama histórica codex/ubika-u04-1 intacta en acdda6e. Candidata y cierre en codex/ubika-u04-1-integracion. Los registros de consola y las bases sintéticas permanecen en el laboratorio de TRABAJO; el informe, las pruebas y los pasos de reproducción se comparten por GitHub.
DEC-002. Continuidad publicada en ambos planes, informe, memoria, registro y resumen compartido. Siguiente acción exacta en CASA: hacer fetch preservando su checkout, cotejar 8ab542f con Forge 85864844 y leer el control 11 de codex/ubika-u04-1-integracion. Antes de cualquier piloto, Administración revisa las habilitaciones por cliente y nave y Almacén repasa T04. U04.2 espera encargo. Saldo no visible.
