# U05.4 · Elegibilidad de ubicaciones y capacidad

## Control inicial · 16/12/2026 09:10 Madrid

Administración · TRABAJO · HILO 3. Worktree aislado en `C:\Users\jorge\.codex\worktrees\ubika-u05-4-hilo3\WMS_LARAVEL`. Rama `codex/ubika-u05-4-hilo3`, parte de `7414d1d65e6204fd0f047ea504fe94ecaa75583c`. Fetch y consulta directa de Forge acreditan esa base como `main` y despliegue `85923777`. El checkout principal de TRABAJO continúa en `39d4212` con cambios ajenos preservados. Estado local de CASA sin comprobar. HILOS 1 y 2 ya tienen ramas de U05.1 y U05.2. U05.4 queda en preparación, avance global 26/91.

Alcance autorizado: consultas, contrato y evaluación explicable con datos sintéticos. Pendientes del primer control: implementación, matriz para Almacén y pruebas focalizadas. El esquema actual de ubicaciones conserva nave, código, componentes de dirección y activación; el tipo del catálogo se utiliza al dar formato al código y no se guarda. Sin cambios en producción ni pruebas ejecutadas en este punto. Este control modifica este informe, el log y la memoria.

## Prompt de continuación

DEC-001. Identifica CASA (`D:\dev\WMS_LARAVEL`) o TRABAJO (`C:\DEV\WMS_LARAVEL_PORTATIL`), origen de cualquier worktree, repositorio, área y tarea. Revisa relevo, rama, HEAD, cambios, remoto, main de GitHub y Forge tras fetch. Aísla el trabajo y conserva cambios ajenos.

DEC-002. Lee el plan maestro, este informe y la memoria Ubika. Registra evidencias y límites, publica controles en la rama y deja el relevo antes de agotar recursos. Aplica DEC-003 y reserva capacidad para publicar e informar.

GPT-6.2 Sol (si disponible), alto. Administración, TRABAJO, HILO 3, ejecución individual. Primera acción: recuperar `codex/ubika-u05-4-hilo3` y verificar su último control. Alcance y aceptación: contrato, consultas, evaluación explicable y revalidación de capacidad con propuestas concurrentes. Usa un laboratorio aislado, datos sintéticos y pruebas focalizadas. Mantén fuera de alcance recepción, PDA, cuarentena, migraciones definitivas, integración y despliegue.

## Contrato candidato · 16/12/2026 09:16 Madrid

El módulo `App\Services\Locations\Eligibility` consulta ubicaciones por identificadores en la nave solicitada. El servidor llamador comprueba primero las facultades del actor sobre el cliente, nave y tarea. En U05.5 debe reutilizar `TaskAccess` y la autorización del comando concreto. La consulta limita la nave al cliente indicado o a uso compartido. En una nave compartida el perfil de la ubicación debe incluir el cliente explícitamente. Los identificadores no visibles devuelven el mismo motivo que los inexistentes. La decisión devuelve `status`, `reason`, `message` y `metric` cuando procede. Los estados son `eligible`, `review` y `rejected`.

`proposals` toma una lista acotada de candidatos. Sugiere el primero elegible por código de catálogo y, en empate, identificador. Los demás candidatos conservan su propio motivo. La selección puede refinarse cuando se acrediten prioridades o geometrías. La propuesta carece de efecto sobre capacidad, movimientos o reservas. Las ubicaciones históricas siguen por el circuito vigente. Cuando faltan datos, el evaluador devuelve revisión manual en ámbito autorizado. Los bloqueos, la cuarentena y el ámbito incorrecto excluyen el destino normal. Un desvío o liberación seguirá el comando autorizado de U05.3/U05.5 con su evidencia.

La función lectora aporta tipo y estado de uso, permiso por cliente, política por familia, máximos aplicables y ocupación actual. Una clave ausente significa que ese eje fue declarado no aplicable en el perfil acreditado. Si aplica y su valor es desconocido, la fuente declara `null`. La ausencia de todos los límites da revisión. Cero expresa un valor acreditado; para ocupación se admite como medida válida. Las unidades fijas son `product_units`, `logistic_units`, `weight_g` y `volume_cm3`. Las dimensiones son largo, ancho y alto en mm, en la orientación acreditada. No se convierte volumen libre en prueba de que exista un hueco contiguo. Cada criterio aplicable se contrasta con su propia medida. No se infiere un tipo a partir de código o nombre ni se calcula proximidad.

`RecordedLocationStock` agrega unidades de producto positivas de partidas activas con FK de ubicación. Las partidas bloqueadas presentes ocupan, incluyendo las de otros clientes en un destino compartido. La decisión no publica cifras ni desglose. Las reservas existentes corresponden a demanda de salida. El módulo tampoco resta déficits unitarios al estimar ocupación. Usar esa suma como ocupación física solo cuando Almacén haya conciliado el alcance de la ubicación, incluidas partidas identificadas por texto, unidades en tránsito y demás existencias físicas. Las cantidades de partidas o las matrículas por sí solas no acreditan el número de huecos ocupados. Peso bruto, volumen efectivo y unidades logísticas requieren fuente propia conciliada, con una sola contabilización física.

`revalidate` exige una transacción del llamador. Adquiere lectura actual compartida de cliente y nave, bloquea la fila de la ubicación y vuelve a leer perfil y ocupación. La función lectora recibe `currentRead=true`: al respaldarse por base de datos debe usar lecturas actuales, sin cachés ni medidas desfasadas. Cuando U05.5 esté autorizado, comprobar de nuevo evidencia y permiso, llamar a la revalidación, registrar movimiento y recibo idempotente en la misma transacción; si se agota el aforo, ofrecer otro destino. Acordar un orden común de bloqueos para origen/destino y las identidades de partidas al integrar `StockBatchRelocationService`. La garantía depende de que todos los escritores del ámbito piloto cooperen con el mismo bloqueo. Los caminos históricos todavía no participan. El libro `InventoryMovement` sigue como evidencia de cambios; la consulta opera sobre el stock vigente.

## Matriz de acreditación de Almacén

| Dato | Qué debe acreditar por ubicación y nave |
| --- | --- |
| Identidad y ámbito | ID y código canónico, nave, clientes admitidos y régimen compartido o exclusivo. Conciliar ubicaciones registradas solo por texto. |
| Tipo y uso | Tipo físico/funcional y operaciones admitidas. Distinguir almacenamiento, tránsito y zonas destinadas a excepciones. Señalar si el destino es seleccionable. |
| Aforo y unidad | Aforo respaldado por la medición. Indicar ejes aplicables, límite de unidades de producto o de unidades logísticas y qué unidad logística ocupa plaza en ese perfil. Acreditar cómo se mide la ocupación actual y de dónde se obtiene. |
| Peso y volumen | Carga bruta máxima aplicable, unidad y fuente, incluidos embalaje y soporte. Si hay límites por ubicación y estructura compartida, acreditar ambos antes de activar la regla. Registrar volumen útil y contribución real cuando aplique. |
| Dimensiones | Largo, ancho y alto útiles en mm. Orientación admisible, accesos, holguras, apilado y si se puede verificar un hueco contiguo. Acreditar coordenadas o distancias únicamente si se quieren usar para priorizar. |
| Familias | Identificador estable por cliente, catálogo y familias admitidas. Confirmar si se permite mezclar familias y bajo qué restricciones. Documentar explícitamente cualquier política de admisión general. |
| Bloqueo y cuarentena | Estado, causa, responsable y vigencia. Zona autorizada, facultades para desvíos y liberación, y evidencia que queda en U05.3/U05.5. |
| Trazabilidad | Fecha, fuente, responsable y validador de la medición, vigencia de las restricciones, excepciones y ubicación alternativa autorizada. |

## Validación pendiente de ejecutar

Este control incorpora el contrato, el evaluador, las consultas y el banco de pruebas. SQLite en memoria y MySQL 8.4 en `127.0.0.1:33454`, base `wms_u054_synthetic`. El ensayo MySQL usa dos sesiones e inspecciona el bloqueo sobre la fila de la ubicación. Los datos y las escrituras serán sintéticos. Pendientes: ejecutar y publicar resultados, contrastar y acreditar matriz física, acordar persistencia e integración con U05.3/U05.5.
