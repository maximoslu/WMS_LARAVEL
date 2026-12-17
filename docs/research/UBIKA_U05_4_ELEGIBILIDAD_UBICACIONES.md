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

## Validación de la preparación · 16/12/2026 09:18 Madrid

- GPT-6.2 Sol, razonamiento alto, verificados en Codex. Administración / TRABAJO. Candidata técnica `3fac33dc51c726a6d88195ec1b40a85e8151107a`. Los cambios afectan al módulo de elegibilidad, sus pruebas y la documentación de continuidad.
- SQLite en memoria, 20 pruebas y 70 aserciones. MySQL 8.4.13 con base sintética, 20 pruebas y 70 aserciones. Pint focalizado y revisión de diff correctos. La suite general queda para la integración autorizada. El laboratorio propio se detuvo y los demás contenedores siguieron activos.
- La carrera MySQL ejecutó dos sesiones con `REPEATABLE READ`. Ambas propuestas resultaron elegibles. La primera transacción revalidó y ocupó el único cupo en datos ficticios. `performance_schema.data_lock_waits` acreditó la espera sobre la fila de `locations`. Tras el commit, la segunda transacción releyó la ocupación, aun con su instantánea anterior, y devolvió `insufficient_capacity`. Se comprobó una sola fila de stock y una unidad contabilizada.
- GitHub `main` en `7414d1d65e6204fd0f047ea504fe94ecaa75583c`. Forge `85923777` coincide con esa referencia de partida, cotejada directamente en el historial de Forge. Esta preparación se publica solo en `codex/ubika-u05-4-hilo3`. Avance formal 26/91. U05.4 queda pendiente de acreditación y cierre.
- El principal de TRABAJO continúa en `39d4212`, con seis cambios versionados y archivos sin seguimiento ajenos. El worktree de U05.4 procede de `C:\DEV\WMS_LARAVEL_PORTATIL\.git`. CASA carece de verificación local desde este equipo. Quedan sin acreditar límites, dimensiones, familias, restricciones y ocupación física en ubicaciones comerciales. Pendientes compartidos con U05.3/U05.5: origen de datos, migración compatible, esquema de transacciones y permisos, y pruebas integradas.

### Reproducción focalizada en laboratorio

Con PHP 8.4 y dependencias de `composer.lock`, usar un worktree sin archivos de entorno ni configuración cacheada. Establecer `APP_ENV=testing`. SQLite requiere `DB_CONNECTION=sqlite` y `DB_DATABASE=:memory:`. MySQL requiere un contenedor desechable local de 8.4, host `127.0.0.1`, puerto `33454`, esquema `wms_u054_synthetic` y usuario sintético `root` sin contraseña. El bootstrap comprueba el destino y aplica únicamente migraciones pendientes.

```text
php vendor/phpunit/phpunit/phpunit --bootstrap tests/Support/bootstrap-u054-synthetic.php tests/Feature/LocationEligibilityTest.php
php tests/Support/run-location-capacity-concurrency-mysql.php
```

Ejecutar la segunda orden después del foco MySQL. La carrera necesita `performance_schema` y `REPEATABLE READ`. Las escrituras de prueba se limitan al laboratorio.

### Relevo para CASA o TRABAJO

DEC-001. Antes de editar, comprueba carpeta CASA o TRABAJO, origen del worktree, repositorio, cambios pendientes, rama, HEAD y remoto. Haz fetch, coteja GitHub y Forge, revisa el expediente y preserva trabajo ajeno. Confirma la seguridad del entorno de pruebas.

DEC-002. Lee el plan maestro, memoria, expediente y este informe. Conserva evidencias, publica controles en la rama propia, actualiza el log y prepara el relevo. DEC-003. Reserva recursos para cerrar, publicar e informar según los límites visibles. El saldo no está expuesto.

Perfil GPT-6.2 Sol alto si está disponible. HILO 3, Administración, equipo que certifique el protocolo. Primera acción: recuperar `origin/codex/ubika-u05-4-hilo3` y contrastar la matriz con Almacén para cliente y nave propuestos. Coordina con U05.3/U05.5 la fuente acreditada de perfil y ocupación y el orden común de bloqueos. Retoma desarrollo integrado solo con autorización. Criterios de cierre: decisiones físicas respaldadas, migración compatible, permisos y pruebas integradas de traslado bajo concurrencia y auditoría. Mantén una única candidata a partir de esta rama. Avance acreditado 26/91 hasta un cierre autorizado.

## Control inicial de consolidación · 16/12/2026 09:47 Madrid

Administración / TRABAJO. HILO 3. Worktree existente y limpio al recuperar `a345880` desde su rama en GitHub. Integra `main` `79c56da571aa2b5fd5e75ee3613cfa5ac21a2808` en la rama propia. Forge `85932531` cotejado directamente y desplegado en ese SHA. Avance formal 27/91. El checkout principal sigue en `39d4212`, con seis cambios versionados y archivos ajenos sin seguimiento. CASA sin verificación local. Se conserva la revisión independiente 15/49 como resultado comunicado, con la rama local de revisión en el mismo SHA y sin cambios pendientes. Coordinación individual en HILO 3.

Primera acción tras publicar: preparar almacenamiento de acreditaciones por ubicación, configuración administrativa y lectura actual bajo el bloqueo de la fila. Reutilizar el evaluador y `Location::displayLabel()` disponible en main. No hay un mecanismo posterior publicado en las referencias inspeccionadas. Pendientes: implementación, catálogo de escritores y validación.

DEC-001. Identifica CASA/TRABAJO, carpeta, repositorio, área, rama, HEAD y cambios. Revisa relevo, plan y memoria. Actualiza referencias y coteja GitHub/Forge. Conserva checkout y cambios ajenos.
DEC-002. Publica controles recuperables en rama, actualiza este informe, memoria, log y resumen compartido. DEC-003. Reserva recursos para pruebas, publicación y relevo. GPT-6.2 Sol alto si disponible. HILO 3, trabajo individual. Consolida solo U05.4. Aceptación: persistencia compatible sin valores supuestos, permisos administrativos, relectura y carrera de última plaza, migraciones, pruebas focalizadas y generales solicitadas. Sin despliegue, cierre operativo ni activación de U05.5.

## Consolidación candidata · 16/12/2026 09:53 Madrid

La migración aditiva `2026_12_16_100000_create_location_capacity_settings` introduce una fila opcional por ID de ubicación. El documento tipado de acreditaciones conserva unidad por clave, valor, estado, fuente, fecha y responsable para cada criterio. Capacidad, peso, volumen y unidades logísticas se contrastan por separado. Dimensiones y orientación forman una acreditación conjunta. El valor cero es un límite explícito. Los ejes pendientes impiden la aceptación por falta de datos. Para omitir un eje, se registra su inaplicabilidad con evidencia. La migración no modifica ni rellena ubicaciones históricas.

La ficha está enlazada desde Editar ubicación, muestra `Location::displayLabel()` con nave y calle, y permite simular la carga usando la ocupación introducida por el usuario. La simulación no registra datos de ocupación. El acceso a acreditaciones requiere Administración con ámbito cliente/nave en naves exclusivas. La configuración de un perfil compartido requiere Superadministración interna, dado que afecta a varios clientes. El guardado registra auditoría y utiliza versión para detectar formularios obsoletos. La pantalla no cambia la ubicación, su actividad, el stock ni el flujo normal.

### Contrato de concurrencia y escritores

| Escritura inventariada en 79c56da | Servicio o entrada | Condición de integración |
| --- | --- | --- |
| Entradas, aplicación, reversión y consolidación de partidas | `GoodsReceiptStockApplicationService`, confirmación/borrado de recepciones, enlace U05.1 | Validar deltas físicos por ubicación en la misma transacción del asiento. U05.2 y cuarentena deben usar el contrato cuando estén integradas. |
| Traslado total, fraccionado y edición directa de ubicación | `StockRelocationController`, `StockBatchRelocationService`, edición de partidas en `StockController` | Bloquear origen y destino, volver a resolver identidad, validar entradas/deltas y guardar traslado y asiento juntos. La edición directa de FK también debe participar. |
| Ajustes y carga masiva | `StockAdjustmentService`, `StockExcelImportService` y reposición/retiro de instantáneas | Comprobar capacidad acumulada por destino en la misma transacción. Excluir ubicaciones del piloto si la ruta no puede acreditar el delta. |
| Expedición, restos, devolución y cancelación | `GoodsDispatchWorkflowService`, `StockDispatchAllocationService` | Comprobar aumentos por restos o reversiones y releer la ocupación documentada si cambia composición. |
| Matrículas y representación física | `LogisticUnits`, `ConvertCiAutoUnits`, consolidaciones de lotes y partidas | Materializar una sola vez la ocupación por unidad física. Coordinar cambios de estado y movimiento que afecten a los ejes. |
| Operaciones administrativas de ubicaciones y naves | `LocationIntegrityService`, `LocationPurgeService`, `WarehouseIntegrityService`, comandos de limpiar, deduplicar y consolidar | Coordinar cambios de ámbito, actividad, FK y consolidación. Posponer mantenimiento que no siga el protocolo en ubicaciones del piloto. |
| Reservas de salida y libro de movimientos | `StockReservations`, `InventoryMovementService`, herramientas de reconstrucción histórica | La reserva saliente por sí sola no libera hueco. Mantener el asiento con la escritura real. Acreditar si algún proceso de mantenimiento cambia el stock y excluirlo o adaptarlo antes de habilitar destinos. |

Primero resolver ámbito, evidencia e idempotencia. Estabilizar cliente y nave, abrir una única transacción y ordenar todas las filas de `locations` de origen y destino por ID mediante `LocationCapacityLock::acquire`. Leer los datos actuales con bloqueo, calcular el delta físico agregado por destino y llamar a `LocationEligibility::revalidate` a través de `LocationAccreditation::reader` con un lector de ocupación vigente y acreditado. Tras aceptar, conservar el bloqueo hasta guardar stock, matrícula, movimiento y recibo y confirmar. Reintentar la transacción completa ante interbloqueo, usando la misma clave idempotente. Si otra transacción ya consumió el aforo, ofrecer un destino válido o revisión manual autorizada. Mantener las rutas de actividad y traslados existentes fuera del piloto hasta confirmar que adoptan este protocolo o queden excluidas de esas ubicaciones. Ningún escritor ajeno se modifica en este control. El guardado de acreditaciones ya toma el mismo bloqueo de ubicación y comprueba la versión.

Casos de aceptación U05.5: reintento con mismo recibo y un movimiento, exactitud de capacidad con varias líneas para el mismo hueco, conflictos simultáneos de última plaza, cambios de perfil mientras se confirma, rechazo de ubicación inactiva, cuarentena y ámbito ajeno, desvío autorizado con motivo y sin duplicar stock. Nombrar una fuente de ocupación actual por eje, resolver retornos y altas directas, comprobar acceso físico y conciliar los destinos compartidos antes de activar el circuito.

Pendiente en este control: ejecutar migraciones, foco SQLite/MySQL, carrera con perfil persistido, build y suite SQLite general. La implementación y las pruebas candidatas ya están guardadas y se publican en la rama propia.

## Controles de validación · 16/12/2026 09:58 Madrid

- Candidata `56bccc9`. Foco anterior inmediato 34/162 en SQLite y en MySQL. En el árbol con guardado reforzado y compatibilidad de presentación, MySQL foco 34/162 en esquema nuevo `wms_u054_consolidated` y carrera en el mismo esquema, ejecutada después del foco. La repetición sobre un esquema que ya contenía el stock de la carrera previa ensució las aserciones de tablas vacías. La repetición en esquema nuevo acredita el resultado. SQLite general en curso.
- Migración completa sobre limpio y actualización sobre esquema anterior comprobadas en SQLite y MySQL 8.4.13. La comparación de la actualización toma la fila histórica persistida antes de migrar, con todos sus campos por defecto ya materializados. Se conserva el ID y el conjunto de atributos, y el nuevo catálogo de acreditaciones queda vacío.
- La carrera usa el perfil persistido y el lector de ocupación sintético. Se observó el bloqueo real sobre `locations`; segunda revalidación rechazada y una sola unidad contabilizada.
- Vite compiló 78 módulos. HILO 1 publicó el contrato `7da0413`. La ficha llama a `Location::fullDisplayLabel()` cuando esté presente; en la base `79c56da` conserva `displayLabel()`. Se carga la nave mediante la relación existente. Se verifica nave y calle con el mismo código en dos naves. [Contrato HILO 1](https://github.com/maximoslu/WMS_LARAVEL/blob/7da0413/docs/research/WMS_UBICACIONES_COMPLETAS_HILO1.md).
- `PdaConfirmation` y `TaskOrigin` verifican movimientos previamente contabilizados. El inventario por sesión captura recuentos y marcas de movimiento; la alteración de saldo, cuando proceda, debe seguir el circuito de ajustes. Las reservas de salida y la previsión de rotación no liberan físicamente capacidad.

## Consolidación validada · 16/12/2026 10:05 Madrid

Administración / TRABAJO, HILO 3. GPT-6.2 Sol, razonamiento alto, verificados en Codex. Código consolidado en `f699f50cf1834944fe1a2285740e7c6678df8bb6`. La revisión de guardado añadió comparación exacta de códigos de familia; `01` y `1` conservan su identidad y dejan su propio asiento de auditoría. El worktree procede de `C:\DEV\WMS_LARAVEL_PORTATIL\.git`. En el principal, `39d4212` está 116 commits por detrás de la base acreditada y conserva los seis cambios versionados y demás pendientes ajenos. El estado local de CASA queda sin verificar.

| Ensayo | Resultado |
| --- | --- |
| SQLite general con Vite construido | 1.207 pruebas y 9.525 aserciones correctas, sin omisiones. Inició en `56bccc9`, antes de añadir la regresión de códigos de familia. |
| Foco SQLite y MySQL 8.4.13 con código final | 35 pruebas y 167 aserciones correctas en cada motor, incluida la regresión de códigos de familia. |
| Carrera MySQL después del foco | Dos propuestas aptas bajo `REPEATABLE READ`; espera de fila en `locations` acreditada; segunda revalidación rechazada; una sola unidad contabilizada. |
| Migraciones limpias y aditivas | Esquemas limpios y actualización desde el anterior en SQLite y MySQL. ID y atributos históricos intactos, cero acreditaciones automáticas. |
| Vite, Pint y diff | Vite 78 módulos, Pint de todos los archivos PHP afectados y revisión del diff conformes. |

Para repetir, compilar primero con `npm run build`. En SQLite, ejecutar PHPUnit con `--bootstrap tests/Support/bootstrap-u054-synthetic.php` para la suite general y seleccionar `tests/Feature/LocationEligibilityTest.php tests/Feature/LocationCapacitySettingsTest.php` para el foco. En MySQL, usar el mismo bootstrap y foco con un esquema sintético limpio; a continuación ejecutar `php tests/Support/run-location-capacity-concurrency-mysql.php`. La carrera deja su fixture contabilizado en la base desechable y el foco comprueba tablas inicialmente vacías. Para actualización usar `php tests/Support/run-location-capacity-upgrade.php` en SQLite en memoria o en un esquema MySQL dedicado y vacío `wms_u054_upgrade_legacy`. El laboratorio MySQL de U05.4 quedó detenido. La primera comparación de actualización comparaba el modelo recién creado con la fila persistida que incluye valores por defecto; se corrigió el ensayo y se repitió. Las repeticiones del foco sobre el esquema ya usado por la carrera conservaron su fixture; los resultados finales usan un laboratorio limpio.

La consolidación queda en `codex/ubika-u05-4-hilo3`. Main de partida `79c56da571aa2b5fd5e75ee3613cfa5ac21a2808` y Forge `85932531` cotejados directamente. La ficha queda preparada para usar el contrato de presentación de HILO 1 cuando esté presente en main; la última rama de HILO 1 cotejada fue `1d1729f`, sin cambio en `Location::fullDisplayLabel()` respecto de `7da0413`. Avance formal 27/91. Pendientes: acreditaciones físicas, fuentes de ocupación fiables por eje y adopción del bloqueo por los escritores operativos, integración con U05.2/U05.3 y aceptación de U05.5 cuando se autorice. U05.4 sigue abierta y la rama queda fuera de producción.

### Relevo autónomo

DEC-001. Identifica CASA (`D:\dev\WMS_LARAVEL`) o TRABAJO (`C:\DEV\WMS_LARAVEL_PORTATIL`), origen de la carpeta aislada, repositorio, área y entrega. Revisa cambios pendientes y relevo. Haz fetch, coteja rama, HEAD, GitHub y Forge, y conserva cualquier trabajo ajeno. Confirma la seguridad del laboratorio.

DEC-002. Lee AGENTS.md, el plan, memoria, expediente y este informe. Publica controles recuperables en rama y actualiza el resumen compartido, SESSION_LOG.md e informe. DEC-003. Reserva recursos para publicar los resultados y entregar el relevo. GPT-6.2 Sol alto si está disponible. HILO 3, ejecución individual. Primera acción para CASA: recuperar `origin/codex/ubika-u05-4-hilo3` y llevar la matriz de U05.4 a Almacén para acreditar ubicaciones concretas. Conservar código y unidades registradas. Usar el contrato para acordar fuentes de ocupación y enlistar los escritores que deben participar en el bloqueo común. La aceptación posterior requiere comprobar transacciones, permisos y seguridad de los desvíos con los flujos integrados y pilotos bajo autorización. Mantener el avance 27/91 hasta un cierre acreditado.

## Acoplamiento de la etiqueta publicada · 16/12/2026 10:26 Madrid

Administración / TRABAJO, HILO 3. Cotejo directo de GitHub `124aebe8dc071ac02610bdd7b9fa6c4d8a72b9a8` y Forge `85936326` desplegado. HILO 1 comunicó verificación productiva de Stock y Pedidos. Se incorpora esa base en la rama propia, conservando ambas entradas de continuidad. La candidata previa es `e9a3ebe`. Principal `39d4212`, 124 commits por detrás, con sus cambios ajenos preservados. CASA sin verificación local. Primera acción: usar el método de etiqueta publicado en la ficha y comprobar ambos ámbitos con el mismo código; ejecutar foco de regresión y build. El avance queda en 27/91 y la preparación no cambia producción.

DEC-001. Coteja equipo, origen del worktree, Git, GitHub y Forge, revisa el relevo y conserva cambios ajenos. DEC-002. Publica el punto de control y las pruebas en la rama propia, actualiza el expediente, el log y la memoria. DEC-003. Reserva recursos para el relevo. GPT-6.2 Sol alto si está disponible. HILO 3, ejecución individual. Alcance exclusivo de presentación en U05.4. Criterio: se ve nave y calle sin alterar el código y se conservan permisos y ámbito.

### Resultado después de incorporar la etiqueta de HILO 1

La ficha carga `warehouse` y usa directamente `Location::fullDisplayLabel()`, ya disponible en la base `124aebe`. El caso de dos ubicaciones con código `7` conserva la nave correspondiente y comprueba que una etiqueta histórica con el nombre de nave incluido no duplica el prefijo. SQLite focal combinado de U05.4 y presentación de HILO 1: 37 pruebas y 195 aserciones. Vite 78, Pint y diff comprobados. El pase SQLite general y el laboratorio MySQL de la consolidación se acreditaron en la base anterior; en este ajuste de presentación se ejecutó el foco indicado. U05.4 sigue abierta, 27/91. Sin cambios en producción. CASA debe recuperar la rama actualizada y contrastar el inventario de ubicaciones con Almacén.

## Control de reentrada sobre U05.2 y U05.3 · 16/12/2026 14:14 Madrid

Administración / TRABAJO, HILO 3. Candidata `121fd1efb354a184bac2be5ac0228b3ef3fef884` limpia y sincronizada antes del cruce. GitHub `main` `5f85a0ad1ca80e5fb593cde2ab474a3879406e50` y Forge `85939083` Deployed cotejados directamente. Avance formal 29/91 por los cierres de U05.2 y U05.3 en el expediente. El checkout principal queda en `39d4212`, 143 por detrás, con sus seis cambios versionados y demás pendientes ajenos. El estado de CASA queda sin verificar. Worktree de validación `C:\Users\jorge\.codex\worktrees\ubika-u05-4-integrada\WMS_LARAVEL`, derivado de `C:\DEV\WMS_LARAVEL_PORTATIL\.git`; rama local de trabajo `codex/ubika-u05-4-validacion-integrada`, publicación por avance rápido en `codex/ubika-u05-4-hilo3`. La revisión inicial confirma ausencia de .env real y usa SQLite y MySQL sintéticos. Se conservan las entradas de ambos hilos en los documentos de continuidad.

DEC-001. Identifica equipo, área, repositorio, origen del worktree, cambios, rama y HEAD. Haz fetch, contrasta GitHub y Forge y preserva los trabajos ajenos.
DEC-002. Lee AGENTS.md, memoria, expediente, plan y este informe. Publica controles en la rama propia y registra pruebas, límites y primera acción. DEC-003. Reserva recursos para guardar y publicar el relevo. GPT-6.2 Sol alto si está disponible. HILO 3, ejecución individual. Primera acción: acreditar ocupación con una partida retenida de U05.3 y validar el circuito existente U05.2/U05.3 sin editarlo. Entrega de U05.4 en rama, con foco, migraciones, carrera real, suite y ficha visual. No promover ni iniciar U05.5.

### Garantías y límites del contrato con el circuito desplegado

U05.2 conserva las identidades y el recibo de confirmación de la PDA. U05.3 excluye las partidas retenidas del disponible y sus reservas, preserva su saldo físico y realiza una liberación auditada de delta cero. La capa consultiva U05.4 no usa disponibilidad para calcular el espacio ocupado. Una segregación pendiente de contabilizar, una ubicación por texto o una posición física sin conciliar pueden dejar incompleto el dato de ocupación. Si falta ese dato, el lector devuelve una medida desconocida y el resultado es revisión manual aunque la suma de partidas registradas sea cero. `StockPallet::fullLocationLabel()` con `location.warehouse` precargada es presentación de una partida y no sustituye la FK. La ficha de ubicación usa `Location::fullDisplayLabel()`.

El consumidor futuro debe resolver el origen con la evidencia de recepción confirmada y revisar el estado actual. Si la línea tiene retención pendiente o la partida sigue bloqueada o en cuarentena, el circuito normal no puede trasladarla ni resolver la excepción. La liberación por U05.3 cambia disponibilidad; sin traslado físico demostrado no aporta capacidad al hueco. El saldo continúa en `stock_pallets`. Las medidas de peso, volumen, plazas y disposición tienen su propia fuente de ocupación vigente y acreditada. El lector de unidades registradas solo es una fuente de ocupación cuando Almacén ha conciliado ese eje para la ubicación.

Para una operación válida, autorizar actor, cliente, nave y fuente idempotente. Abrir la transacción, estabilizar ámbitos y adquirir las filas de todos los orígenes y destinos implicados mediante `LocationCapacityLock::acquire` por ID ascendente. Comprobar que el conjunto bloqueado coincide con el solicitado. Leer perfil y ocupación actuales tras el bloqueo. Invocar `LocationEligibility::revalidate` con `LocationAccreditation::reader` y el incremento acumulado por destino para todos los ejes aplicables, incluyendo el efecto de reagrupaciones físicas. Revisar familias, dimensiones y orientación por carga, además de los totales aditivos. Rechazar si falta la evidencia, el perfil o el aforo. Mantener todos los bloqueos hasta confirmar el movimiento, las matrículas y el recibo idempotente en la misma transacción; en un interbloqueo, reintentar la transacción completa. Un desvío autorizado conserva controles de ámbito, cuarentena y capacidad del destino alternativo.

La garantía sobre un ámbito solo es aplicable cuando todos sus escritores respetan el mismo orden y protocolo, o cuando las rutas sin integrar se excluyen del piloto. La confirmación/reversión de una recepción, los traslados, lotes, importaciones, ajustes, devoluciones y escrituras administrativas siguen bajo sus contratos actuales. HILO 3 conserva esos componentes. Altas directas con una ubicación de destino y correcciones masivas quedan como puntos de integración documentados. [Matriz de campo para Almacén](UBIKA_U05_4_MATRIZ_ALMACEN.md)

Control previo a suites en la rama propia. Se añade una prueba de cruce U05.4 con el servicio real de cuarentena y una ficha de acreditación sintética. Se comprobarán antes y después de confirmar el albarán y de liberar la partida; las pruebas propias de PDA, cuarentena y presentación permanecen como regresiones ejecutadas sobre el mismo árbol.

### Evidencias del cruce · 16/12/2026 14:24 Madrid

El código probado es `ac6330cb6efec5d1f139a7bbc06ece211564bd79`. Foco de U05.4, presentación de ubicaciones, recepción PDA y cuarentena con 43 pruebas y 438 aserciones conformes en SQLite y MySQL 8.4.13. La prueba nueva acredita 5 unidades en cuarentena, 0 disponibles, 5 ocupadas en el ensayo conciliado, y rechazo del destino lleno. Tras la liberación quedan 5 disponibles, las mismas 5 ocupadas y un asiento UNBLOCK de delta cero. El supuesto sin conciliación requiere revisión manual.

La carrera MySQL volvió a observar la espera del segundo proceso sobre `locations` y rechazó la segunda revalidación; solo contabilizó una unidad ficticia. Migraciones de instalación y actualización aditiva con ubicación histórica intacta y sin acreditaciones automáticas en ambos motores. Vite 80, Pint y diff conformes. Las primeras invocaciones de PHPUnit precedieron a la generación del autoload; se repitieron con Composer completo. SQLite general en ejecución sobre el árbol probado.

En Chrome, la ficha autenticada con perfil de Administración de ensayo y cliente/nave habilitados mostró `Nicaragua 8 - Calle 7` y `Nicaragua 9 - Calle 7`. Se verificaron fuente, fecha, responsable y estados. La simulación aceptó capacidad y peso exactos, rechazó una carga con todas las plazas ocupadas y pasó a revisión manual con peso aplicable pendiente. El primer arranque local apuntó al directorio incorrecto del router PHP y se corrigió antes de validar. Se detuvieron los laboratorios del hilo en `8954` y `33454`. La revisión visual y las pruebas de permisos usan solo datos ficticios. La acreditación física y la conformidad de Administración sobre mediciones comerciales corresponden al piloto autorizado.

## Candidata lista para la aceptación técnica · 16/12/2026 14:31 Madrid

SQLite general Laravel conforme, 1.216 pruebas y 9.803 aserciones, sin omisiones. Código funcional y de prueba en `ac6330c`. Foco 43/438 en ambos motores, carrera MySQL, migraciones limpias y aditivas, comprobación visual en Chrome, Vite 80, Pint y diff conformes. GitHub main `5f85a0ad1ca80e5fb593cde2ab474a3879406e50` y Forge `85939083` cotejados directamente. La publicación queda en `codex/ubika-u05-4-hilo3`. Avance formal 29/91 (31,87 %). No se promueve esta entrega.

Administración tiene comprobados en laboratorio el acceso, el ámbito cliente/nave, la auditoría y la revisión manual. Falta su conformidad sobre datos reales y circuito de excepciones. Almacén debe confirmar tipo, medidas, compatibilidades y fuente de ocupación por eje para las ubicaciones previstas. El cierre depende además de coordinar los escritores y ejecutar el ensayo operativo que Dirección autorice en ventana exclusiva. [Matriz de Almacén](UBIKA_U05_4_MATRIZ_ALMACEN.md).

### Relevo autónomo

DEC-001. Identifica CASA en `D:\dev\WMS_LARAVEL` o TRABAJO en `C:\DEV\WMS_LARAVEL_PORTATIL`, el origen del worktree, el área y la rama. Revisa cambios pendientes y expediente, actualiza referencias, compara GitHub con Forge y preserva trabajo ajeno. Confirma la seguridad del laboratorio.

DEC-002. Lee AGENTS.md, memoria, plan y este informe. Publica registros en la rama propia y deja las evidencias en el expediente. DEC-003. Reserva recursos para publicar e informar. Perfil GPT-6.2 Sol alto si está disponible. HILO 3, trabajo individual. Primera acción CASA: recuperar `origin/codex/ubika-u05-4-hilo3` y pedir a Almacén que complete y acredite la matriz de las ubicaciones propuestas. Administración valida el ámbito y excepciones. Validar la integración únicamente tras acuerdo sobre el bloqueo común y autorización de Dirección. No iniciar U05.5 ni repetir los ensayos ya acreditados si el código y la base siguen siendo los mismos.

## Release administrativa · control inicial · 16/12/2026 15:46 Madrid

Administración / TRABAJO, HILO 3. Rama `codex/ubika-u05-4-release-hilo3` derivada de la candidata intacta `827731c32c25d0698e35cdf4ced453332d244575`. Worktree propio procedente de `C:\DEV\WMS_LARAVEL_PORTATIL\.git`. GitHub main `5f85a0a` y Forge `85939083` desplegado, cotejados directamente. Principal `39d4212` con pendientes ajenos preservados; CASA por verificar. Avance formal 29/91. Trabajo pendiente: ficha imprimible, distinción visible de estados, verificación aislada y procedimiento administrativo.

DEC-001. Cotejar equipo, Git, GitHub y Forge y preservar cambios ajenos. DEC-002. Publicar los controles y pruebas en esta rama, conservar los logs y dejar el relevo. DEC-003. Reservar recursos para verificación y publicación. Perfil solicitado GPT-6.2 Sol medio. Primera acción: preparar salida de lectura reutilizando el permiso de ubicación y el catálogo, con valores desconocidos en blanco. Release de acreditación y simulación sin conexión operativa. Dirección coordina el despliegue.

### Uso y procedimiento de release administrativa

Desde **Capacidad de ubicación → Ficha imprimible para Almacén**, se obtiene una hoja por hueco. Precarga identificación de catálogo y acreditaciones guardadas dentro del mismo permiso de cliente/nave. Conserva los valores desconocidos en blanco y distingue un cero explícito. Almacén puede anotar mediciones, ocupación, alcance estructural, fuente, fecha y responsable. Se imprime en papel o se guarda como PDF desde el navegador. El estado «Perfil acreditado» exige que todos los criterios estén resueltos y exista al menos un eje de capacidad acreditado. Es un estado documental; la operación comercial conserva sus circuitos.

**Antes de la ventana autorizada.** Cotejar SHA aprobado, main y Forge. Confirmar que el diff incluye la migración aditiva `location_capacity_settings`, sin carga de datos, y conserva elegibilidad, bloqueo y escritores. Preparar respaldo recuperable y anotar el release activo anterior. Acordar qué usuarios podrán gestionar fichas. Para la comprobación inicial usar identidades de prueba autorizadas y datos ficticios en laboratorio.

**Verificación tras el despliegue.** Comprobar SHA, salud, registro de migración y ausencia de perfiles creados por la migración antes de cualquier captura administrativa. Cotejar autenticación y alcance cliente/nave en la ficha, incluida la salida imprimible. Mantener sin conexión operativa el evaluador y los escritores. Comprobar que la simulación sigue siendo de lectura, que la ficha refleja el estado documental y que recepción, tareas, reservas y movimientos conservan su circuito actual. Registrar evidencia y liberar la ventana.

**Recuperación.** Si fallan los controles de acceso, alcance, esquema o salud, detener el uso de la ficha y restaurar el release anterior por el mecanismo aprobado de Forge. Conservar la tabla aditiva y cualquier acreditación capturada. Evitar el rollback destructivo de la tabla y conservar el respaldo. Verificar de nuevo SHA, salud y rutas del release recuperado. La promoción, la apertura a escrituras administrativas y la eventual activación comercial requieren sus autorizaciones correspondientes.

### Evidencias de la release · 16/12/2026 15:55 Madrid

Árbol probado `6b4e2b9`. Foco 37 pruebas y 203 aserciones en cada motor, SQLite y MySQL 8.4.13. La hoja respeta autenticación, rol y ámbito, conserva un cero explícito, distingue medidas desconocidas y no añade perfiles, stock, reservas ni movimientos al consultarla. El guardado de perfiles conserva el circuito de auditoría existente. La instalación limpia y la actualización aditiva preservan una fila histórica y generan cero acreditaciones. Chrome comprobó la ficha ficticia Nave de ensayo – Calle 7, identidad precargada, peso en blanco, salida de lectura y estilo de impresión. Vite 80, Pint y diff conformes. Las comprobaciones de migración, rutas operativas y contratos de elegibilidad/bloqueo no presentan cambios respecto de la candidata original. Los laboratorios web y MySQL quedan detenidos. SQLite general en curso.

Las primeras ejecuciones quedaron en espera mientras Composer generaba el autoload. Se generó un autoload normal con el lock y paquetes ya instalados, sin modificar los manifiestos de la release. Los laboratorios arrancaron tras esa comprobación.

### Release administrativa validada · 16/12/2026 16:03 Madrid

Suite general Laravel en SQLite sobre `6b4e2b9`: 1.217 pruebas y 9.825 aserciones conformes, sin omisiones. Foco 37/203 en SQLite y MySQL. Ambas migraciones, build de 80 módulos, Chrome en laboratorio, Pint y diff comprobados. Se conservó la candidata original `827731c32c25d0698e35cdf4ced453332d244575`. GitHub main `5f85a0a` y Forge `85939083` se cotejaron directamente. Decisión de recuperación: restaurar el release anterior preservando la tabla nueva y los registros administrativos. Dirección puede autorizar en la misma ventana el despliegue y el uso administrativo. La activación operativa requiere un encargo separado. Avance formal 29/91.

DEC-001. Desde CASA o TRABAJO, identificar el equipo y origen del worktree, revisar pendientes y cotejar GitHub/Forge tras fetch. DEC-002. Preservar candidata, pruebas y registros, compartir las verificaciones y dejar el relevo. DEC-003. Reservar recursos para documentar y cerrar. HILO 3, Administración, GPT-6.2 Sol medio. Primera acción para CASA: recuperar `origin/codex/ubika-u05-4-release-hilo3`, verificar la hoja de campo y llevar a Almacén la lista de ubicaciones autorizadas. Preparar respaldo, controles y recuperación para la ventana que autorice Dirección. Mantener el avance 29/91 y la activación operativa inactiva.

## Protocolo firmable de aceptación administrativa · 16/12/2026 16:25 Madrid

Administración · TRABAJO · HILO 3 · GPT-6.2 Sol medio. Worktree de `codex/ubika-u05-4-release-hilo3`, procedente de `C:\DEV\WMS_LARAVEL_PORTATIL\.git`. SHA funcional revisado `83328ed4231c58823f475225624b1816aeaa1ec9`, con SQLite focal de aceptación **36 pruebas y 190 aserciones** sobre el mismo SHA. La evidencia de release anterior incluye SQLite general 1.217/9.825, MySQL focal 37/203, Chrome, Vite 80 y migraciones limpia/aditiva. El árbol funcional sigue igual. Avance formal 29/91. GitHub main `5f85a0ad1ca80e5fb593cde2ab474a3879406e50` y Forge `85939083` cotejados directamente.

La rama `codex/ubika-u05-integracion-hilo2` sigue sin aparecer en GitHub en el cotejo. `47d65cd13674986a8b08f89f17fb3920163f3749` en la rama propia de U05.5 es un insumo de la integración, no el SHA conjunto. HILO 2 es el integrador único. Los otros insumos comunicados son el perímetro y los escritores de HILO 1 `2574a854` y cuarentena segregada de HILO 4 `7f2707e`. La revisión cruzada queda pendiente hasta que HILO 2 publique y declare el SHA integrado.

**Datos de la sesión de aceptación**
SHA a aprobar: ____________________ · Fecha y hora: ____________________
Nave e IDs de ubicaciones autorizadas: ____________________ · Evidencias adjuntas: ____________________
Realizar la pasada con datos ficticios en un laboratorio aislado. En la columna final dejar ✓, incidencia o pendiente y el identificador de evidencia. Las firmas operativas requieren la acreditación física y una autorización posterior.

| Nº | Comprobación y resultado exigido | Responsable | Evidencia / resultado |
| --- | --- | --- | --- |
| 1 | Desde Ubicaciones, abrir Capacidad de una ubicación de ensayo sin perfil. Debe verse pendiente. Guardar un criterio ficticio y recargar. Deben conservarse el ID, la nave y el valor, con su versión. | Administración | |
| 2 | Abrir la ficha imprimible y revisar papel o PDF. Debe mostrar nave, código, ID, evidencia registrada y espacio para medidas y observaciones. Debe ser de lectura y conservar la misma autorización que la ficha. | Ambos | |
| 3 | Comparar una medida desconocida y un cero explícito. La medida desconocida debe quedar en blanco y el cero acreditado debe verse como 0. Un criterio necesario desconocido exige revisión manual. | Ambos | |
| 4 | Guardar una acreditación con fuente, fecha y responsable. Comprobar el asiento de auditoría, la versión y el rechazo de una edición con versión obsoleta. | Administración | |
| 5 | Verificar acceso autorizado y denegación para sesión ausente, rol insuficiente y usuario sin cliente/nave. En nave compartida, verificar la restricción de configuración y las denegaciones desde acceso directo a la ficha y a la impresión. | Administración | |
| 6 | Simular carga para una ubicación comercial ficticia, de ámbito conocido y con capacidad sin acreditar. La decisión debe pedir revisión manual y explicar la falta de datos. | Ambos | |
| 7 | Usar un hueco compartido y dos clientes ficticios. El control de ocupación debe contar el material presente, incluido el retenido, y la respuesta solo debe mostrar la decisión y motivo, sin cantidades ni desglose del otro cliente. Una simulación con entradas manuales debe indicarlo y no consultar existencias reales. | Ambos | |
| 8 | La ficha debe mostrar «Activación operativa inactiva» incluso con un perfil acreditado. Si el SHA conjunto incluye un perímetro piloto, verificar además que el perímetro está vacío por defecto y que intentar operar fuera de él conserva el comportamiento previsto. | Administración | |
| 9 | Comparar antes y después de abrir la impresión y simular aceptación, hueco lleno y dato pendiente. Deben conservarse movimientos, reservas y stock. Un guardado de perfil solo registra acreditación y auditoría. | Administración | |
| 10 | Aplicar la migración en una base de ensayo limpia y desde el esquema anterior. Debe crear únicamente la tabla de perfiles, conservar las ubicaciones y dejar cero acreditaciones automáticas. Ensayar la recuperación del release previo conservando la tabla y los perfiles que se hubieran autorizado. | Dirección / Administración | |

El punto 7 ya está probado en el servicio de elegibilidad con stock retenido de otro cliente. La interfaz administrativa simula ocupación introducida por el usuario y la salida impresa no muestra ocupación comercial. La recuperación de aplicación con la tabla y registros conservados es un ejercicio de la ventana autorizada; la evidencia vigente cubre las migraciones limpia y aditiva.

**Firmas tras la aceptación**
Administración ____________________ · Fecha ____________________
Almacén ____________________ · Fecha ____________________
Dirección · autorización de la ventana y perímetro ____________________ · Fecha ____________________

### Procedimiento para Dirección

1. **Fijar el candidato.** Para el tramo administrativo aislado, el SHA de referencia es `83328ed4231c58823f475225624b1816aeaa1ec9`. Si se incluye en el tramo conjunto, usar el SHA exacto publicado por HILO 2 y repetir el cotejo de diferencias. Cualquier cambio material en rutas, permisos, perfiles, vistas, esquema o acoplamiento necesita foco SQLite/MySQL, Chrome, suite Laravel y build sobre ese árbol.
2. **Preparar la ventana.** Dirección autoriza el SHA y el alcance. Registrar SHA y release anterior de Forge, respaldo comprobable y responsable de recuperación. Confirmar dependencias del lock, build, credenciales gestionadas por el entorno, permisos y estado inactivo del circuito operativo. HILO 2 coordina las dependencias y migraciones adicionales de un eventual release conjunto.
3. **Aplicar esquema y verificar.** La release administrativa usa la migración `2026_12_16_100000_create_location_capacity_settings`. Verificar esquema aplicado y sin altas automáticas, salud, SHA activo, autenticación, permisos y ficha de lectura en un ámbito autorizado. Verificar el indicador de activación inactiva y, si el release conjunto incorpora el perímetro de HILO 1, confirmar que su estado efectivo coincide. Usar pruebas de escritura y simulaciones con datos ficticios en laboratorio. Recoger evidencias, firma administrativa y conformidad física según el perímetro autorizado.
4. **Abortar y recuperar.** Detener la ventana ante SHA o esquema imprevistos, salud degradada, acceso fuera de ámbito, acreditaciones automáticas, perímetro no autorizado o cambios de stock, reservas o movimientos causados por consultas. Restaurar el release anterior por el mecanismo autorizado de Forge y comprobar SHA, salud, rutas y permisos. Conservar respaldo, tabla aditiva y datos autorizados. No ejecutar el rollback que elimina la tabla al recuperar solo la aplicación.

**Relevo.** DEC-001. Identificar CASA/TRABAJO, origen del worktree, Git, GitHub y Forge y preservar cambios ajenos. DEC-002. Cotejar el SHA publicado por HILO 2 y anotar las evidencias de la lista firmable. DEC-003. Reservar recursos para el relevo. GPT-6.2 Sol medio, HILO 3, revisión individual administrativa. Primera acción para CASA: cotejar el SHA vigente y coordinar con Almacén la matriz física. Primera acción de revisión conjunta: obtener el SHA que HILO 2 declare integrado, comparar el diff y validar los controles afectados en un checkout aislado. La ventana y la activación requieren autorización de Dirección.


## Candidata administrativa independiente · 17/12/2026

**GO técnico administrativo, pendiente de ventana exclusiva de Dirección.** Administración · TRABAJO · Hilo 3 · GPT-6.2 Sol, razonamiento alto según el perfil de Codex. La candidata tiene el mismo código, vistas, rutas y migraciones que `83328ed4231c58823f475225624b1816aeaa1ec9`. Parte de la rama administrativa publicada en `5102d43503f03911b7b97a4b958a1307bbafdc2c`. Esta actualización deja constancia de la revalidación y el procedimiento. El SHA exacto para autorización es el del commit que contiene esta sección en `codex/ubika-u05-4-release-hilo3`.

### Alcance y compatibilidad

- Main de GitHub `5f85a0ad1ca80e5fb593cde2ab474a3879406e50` es ancestro de la candidata, con cero commits divergentes de main al cotejar. Forge `85939083` muestra el mismo SHA como desplegado desde main. Se preservó el checkout principal de TRABAJO en `39d4212`, con seis cambios versionados previos y otros archivos sin seguimiento. No se identificaron cambios de CASA en las referencias y el relevo. Hubo dos publicaciones documentales de TRABAJO esta mañana, el relevo conjunto de Hilo 2 `77c3b2b2a942fa9399dfd98a642383f22b3de590` y el procedimiento de reposición de Hilo 1 `2661564757cb0a37c28eaf5f311e3baf20025908`. El checkout y los pendientes de CASA quedan por verificar desde ese equipo. [Forge de referencia](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85939083)
- Las rutas nuevas son la lectura y el guardado de capacidad para Administración autorizada. Se acredita tipo, uso, familia, clientes y ejes de capacidad, con fuente, fecha, responsable, versión y auditoría. En naves compartidas la ficha requiere superadministración sin cliente vinculado. La ficha imprimible y la simulación son lecturas. El apartado de simulación usa la ocupación que se introduce en el formulario. La pantalla indica «Activación operativa inactiva».
- El diff desde main añade una única migración, `2026_12_16_100000_create_location_capacity_settings`. Crea la tabla aditiva de perfiles con un registro como máximo por ubicación. El esquema limpio de MySQL alcanza 91 migraciones. Desde el esquema anterior, la ubicación histórica sintética conservó todos sus atributos y el recuento de acreditaciones nuevas quedó en cero. Ausencia verificada de tablas del perímetro y de ubicación guiada y de triggers en el esquema de actualización.
- La corrección de `e749307de470462a43a9261c8f8179dfa32da321`, vigente en el código de `77c3b2b`, evita que la edición o reubicación ordinaria saque una partida retenida de la zona acreditada sin traslado. El conjunto incorpora además `LocationAccreditation::operationalUse()` para aplicar ese uso a la operación. La release administrativa conserva la simulación del perfil y el circuito U05.3 de main. Publicar U05.4 administrativa no depende de la corrección, siempre que el uso se limite a capturar y revisar fichas. Para hacer que la acreditación de una zona gobierne la liberación comercial, se requiere una entrega operativa autorizada con la corrección y su regresión. [Corrección del integrador](https://github.com/maximoslu/WMS_LARAVEL/commit/97858eded514328a0f8b5b3bafa9a98938036764)
- Se reutilizan las capturas reales de Chrome del 16/12, publicadas en `33436f6a6f5d75936db12c80cdd4741f2ea805ab` y tomadas sobre la candidata conjunta `5d4d95ae227f8bdb8b5c1d61ded541c6cf55e59c` con datos ficticios. El cotejo confirmó las mismas vistas, estilos y controlador administrativos. Aplican las imágenes 01 ficha, 02 impresión, 03 simulación y 06 revisión manual. Las imágenes de PDA muestran aquella candidata conjunta. [Índice de capturas](https://github.com/maximoslu/WMS_LARAVEL/blob/33436f6a6f5d75936db12c80cdd4741f2ea805ab/docs/research/UBIKA_U05_EVIDENCIA_ADMINISTRATIVA_HILO3.md#capturas-reales-en-chrome)

### Manual breve

1. **Administración.** En Ubicaciones, abre la ubicación autorizada y entra en **Capacidad de ubicación**. Verifica nave, código e ID antes de registrar un criterio. Usa **Acreditado** cuando haya evidencia, **No aplica** cuando esté justificado y deja pendiente lo que falte. Guarda las acreditaciones. Si otra persona editó el perfil mientras tanto, vuelve a abrir la ficha y revisa los cambios antes de guardar.
2. **Almacén.** Pide a Administración la **Ficha imprimible para Almacén**. Verifica el ID en campo, mide los ejes aplicables, identifica ocupación compartida y restricciones, y anota fuente, fecha y responsable. Distingue el cero medido del dato desconocido. Devuelve la ficha para que Administración registre valores y evidencia. [Matriz de Almacén](UBIKA_U05_4_MATRIZ_ALMACEN.md)
3. **Simulación.** Desde Capacidad, selecciona el cliente autorizado, el tipo y la familia. Indica carga y ocupación de ensayo y lee el motivo del resultado. Si se pide revisión manual, completa el dato con Almacén antes de acreditar. El perfil documental y la simulación no reservan huecos ni cambian inventario.

### Ventana autorizada y recuperación

1. Dirección debe aprobar expresamente el SHA administrativo publicado y dar la ventana exclusiva. Volver a cotejar GitHub main y Forge, comprobar el responsable de ejecución y recuperación y anotar el release anterior. Confirmar un respaldo recuperable y que el diff incluye exclusivamente la release administrativa y la migración esperada. Si avanzó main, repetir el cotejo y validar la base resultante antes de promover.
2. En la ventana, promover por avance rápido si se mantiene la ascendencia y desplegar mediante el flujo GitHub → Forge. Verificar SHA activo, salud, migración registrada, ningún perfil creado automáticamente, autenticación, permisos sobre ficha e impresión y estado operativo inactivo. Recoger evidencia con lecturas autorizadas. Cualquier ensayo que cree datos usa el laboratorio.
3. Ante SHA imprevisto, migración fallida, salud degradada o acceso fuera de ámbito, suspender apertura administrativa. Registrar el error y recuperar el release anterior por el mecanismo autorizado de Forge. Si falló DDL, comparar la tabla y el registro de migraciones antes de reintentar. Preservar la tabla aditiva, las acreditaciones autorizadas y el respaldo. Comprobar el SHA recuperado, salud, autenticación, rutas anteriores y servicios de cola y planificación. Registrar el cierre de ventana.

### Controles del 17/12

- Laravel completo sobre SQLite en memoria, PHP 8.4.22. **1.217 pruebas y 9.825 aserciones**, sin omisiones.
- MySQL 8.4.13 aislado, `127.0.0.1:33454`. **39 pruebas y 230 aserciones** en perfiles, elegibilidad, compatibilidad de recepción/cuarentena y presentación de ubicaciones. En la carrera de última plaza, dos propuestas eran elegibles, se observó el bloqueo de fila y la segunda quedó rechazada al revalidar. Se contabilizó una unidad ficticia.
- Instalación limpia y actualización desde esquema anterior, 91 migraciones, cero altas automáticas y ubicación histórica intacta. El laboratorio propio queda detenido. Vite compiló 80 módulos. Pint de los PHP de la release y `git diff --check` conformes.

DEC-001/002/003. Se preservaron los cambios del principal. El avance oficial sigue en 29/91. CASA debe hacer fetch conservando sus pendientes, cotejar el SHA publicado y recuperar la candidata en un worktree propio. Administración prepara la firma de permisos y auditoría. Almacén acredita medidas, ocupación, uso y segregación por ubicación. Dirección decide la ventana administrativa y conserva pendiente cualquier activación operativa de U05.5.


## Release administrativa con cuarentena segregada · 17/12/2026 · Control inicial

Administración / TRABAJO / HILO 3. Worktree aislado desde `C:/DEV/WMS_LARAVEL_PORTATIL/.git`, rama `codex/ubika-u05-4-admin-cuarentena-hilo3` sobre la release `5ce190360c082b9284c9b22041e6e233c6327039`. Main `5f85a0a` (ancestro de la release) y Forge `85939083` verificados directamente. Candidata conjunta `16a0124` cotejada con GitHub. Principal TRABAJO `39d4212` con pendientes ajenos preservados. CASA sin verificación directa y sin relevo posterior publicado sobre este encargo. Avance formal 29/91.

DEC-001. Cotejar equipo, cambios, rama, GitHub y Forge. DEC-002. Publicar controles y conservar la release previa. DEC-003. GPT-6.2 / alto. Primera acción exacta: recuperar el bloqueo de liberación de Hilo 4 y la corrección de reubicación, probar ambas sobre la release administrativa y conservar U05.5 fuera del árbol de entrega.


### Control antes de las pruebas

Portados los cuatro archivos funcionales de `7f2707e` y `97858ed`, comparados byte por byte con `16a0124`, junto con la regresión de Hilo 4 y sus ensayos de concurrencia. Única adaptación del laboratorio: esquema y puerto propios. El diff desde main solo incorpora la migración de perfiles que ya tenía `5ce1903`. La revisión ejecutará primero las regresiones, migración limpia y aditiva, dos carreras MySQL, suite Laravel y Pint. U05.5 y TI-AUTOMOTIVE quedan fuera.
