# U07.1 y U07.2 · Recuentos de inventario

17/12/2026, Madrid · Administración / TRABAJO · Hilo 5. Encargo GPT-6.2 con razonamiento alto. Worktree originado en `C:/DEV/WMS_LARAVEL_PORTATIL/.git`, rama `codex/ubika-u07-inventarios-hilo5` sobre la base conjunta `af365bb5e21a215058dc53fc6e19ae3f466767a3`.

## Operativa

- **Stock → Inventario → Recuentos físicos.** El panel muestra sesiones abiertas y cerradas, operarios y progreso. Administración crea por cliente, nave y zona. Los recuentos se integran en las sesiones y ubicaciones de inventario preexistentes mediante un modo diferenciado.
- **Terminal PDA → Recuentos de inventario.** Se usa la autenticación por dispositivo y PIN del terminal, con el ámbito del dispositivo y la asignación del operario. La cuenta web de Almacén asignada también puede usar la pantalla táctil. El lector funciona como teclado y Enter avanza por ubicación, artículo y matrícula o lote. Se admite SKU y código alternativo de la ficha. Las cantidades teóricas, las lecturas previas y el delta quedan en Administración.
- **Gestión de diferencias.** La primera lectura divergente abre un segundo recuento para otro operario. Administración ve el teórico, ambas lecturas, la diferencia y el motivo de la decisión. Si las dos cifras difieren, puede repetir las lecturas o cerrar la incidencia con motivo. Las lecturas antiguas se conservan cuando se levanta una nueva fotografía.
- **Aprobación.** Las lecturas guardan evidencia y dejan intacto el saldo. Para ajustar, Administración registra el motivo y el WMS exige dos lecturas coincidentes, la fotografía vigente y un movimiento auditable. Se admiten unidades sueltas y palés completos sin matrícula logística activa cuando la composición sigue siendo inequívoca. Las diferencias de matrículas activas, series, cuarentena, picos o composición que requiere revisión se tramitan por su circuito específico. La aprobación protege las reservas y rechaza la reducción si hay preparación física sobre la partida.
- **Ciclos ABC.** Administración asigna clase por SKU y cliente, y programa zona, clase, primera fecha, intervalo y operarios. El comando `wms:inventory-counts:generate` se ejecuta a las 06:15 en el horario del programador Laravel. Una regla puede pausarse y evita duplicar una sesión cíclica que siga abierta.
- **Faltantes comunicados.** El panel genera un recuento focalizado a partir de un parte o referencia de incidencia, el SKU y la ubicación. Los partes requieren una referencia operativa explícita. El enlace automático a un evento estructurado queda para cuando exista una fuente operativa trazable con ubicación y SKU confirmados.

## Fotografía y ajuste

La unidad de revisión es una partida registrada en la zona, con líneas separadas por cada matrícula logística activa y por el resto no matriculado. También se reconoce la matrícula histórica de partida. La fotografía registra identidad y composición, ubicación y último movimiento de esa partida. El registro y la aprobación adquieren el bloqueo de la fila de stock y consultan los datos actuales. Si cambió la composición, la ubicación o el movimiento confirmado, la línea pasa a «Stock cambiado» y exige nueva lectura. Un ajuste aprobado y su movimiento se confirman juntos. Una repetición de la misma aprobación recupera la decisión existente. Se conservan el inventario de verificación, su exportación y sus sesiones históricas.

La cobertura de la sesión es el conjunto de partidas positivas registradas al crearla. La mercancía físicamente presente sin partida identificable requiere un incidente y conciliación. El recuento de una matrícula activa admite una cifra física, pero cualquier diferencia de sus unidades se deriva al circuito que identifica su composición.

## Ejemplo ficticio y capturas reales

Cliente Ficticio U07, Nave de Pruebas, Pasillo A, ubicación A-01, SKU DEMO-CT-01, matrícula LAB-MAT-001. La fotografía registró **137 unidades**. Dos operarios distintos entraron por PIN en Chrome con ancho de PDA, escanearon los códigos mediante teclado y registraron **129 y 129**. Administración vio **−8**, autorizó con motivo y el movimiento del libro dejó el saldo en **129**. El cierre conservó las lecturas y el movimiento.

- [Panel de sesiones](evidencias/u07-hilo5/01-panel-administracion.jpg)
- [Primer conteo ciego](evidencias/u07-hilo5/02-pda.jpg)
- [Segundo recuento ciego](evidencias/u07-hilo5/03-pda.jpg)
- [Diferencia antes de aprobar](evidencias/u07-hilo5/04-diferencia-antes-de-aprobar.jpg)
- [Ajuste aprobado y sesión cerrada](evidencias/u07-hilo5/05-ajuste-aprobado.jpg)

## Comprobaciones

- Suite Laravel en SQLite, **1.242 pruebas y 10.493 aserciones**. Foco de recuentos nuevos y sesiones existentes, **17 pruebas y 163 aserciones** por motor.
- MySQL 8.4.13 aislado, **2 pruebas y 12 aserciones** de concurrencia. Se observó el bloqueo real en dos conexiones para el movimiento concurrente y la aprobación duplicada. Migración limpia aplicada y programador listado.
- Vite compiló 80 módulos. Pint de los archivos tocados y comprobación del diff conformes. Las capturas, el stock y el movimiento del ejemplo proceden del SQLite aislado con datos ficticios.
- GitHub `main` en `5f85a0ad1ca80e5fb593cde2ab474a3879406e50` al cotejar. La candidata parte 47 commits por delante de ese main. El relevo conjunto acredita [Forge 85939083](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85939083) en ese mismo main. La consulta de esta sesión a Forge redirigió a autenticación. La rama del Hilo 5 es para revisión e integración posterior bajo orden de Dirección.
- Principal de TRABAJO `39d4212`, 143 commits por detrás de GitHub main, con seis archivos versionados modificados y pendientes sin seguimiento ajenos preservados. CASA carece de verificación directa desde este equipo.

## Pendientes y relevo

Prueba física con PDA y lector, evaluación de fuente automática de faltantes y U07.3 de calidad. La entrega de devoluciones sigue en U07.4–U07.6. Revisar la primera versión en CASA y cotejar las ramas concurrentes antes de decidir una integración futura.

> DEC-001. Identifica el equipo por la carpeta y el repositorio. CASA usa D:\dev\WMS_LARAVEL y TRABAJO C:\DEV\WMS_LARAVEL_PORTATIL. En un checkout aislado, identifica su origen. Lee AGENTS.md, SESSION_LOG.md, la memoria Ubika, el último relevo de ambas áreas y este registro del Hilo 5. Comprueba los pendientes, remoto, rama y commit local. Haz fetch, coteja el último commit compartido, GitHub y Forge, y conserva íntegro el trabajo ajeno. Comprueba el entorno aislado antes de ejecutar pruebas.
>
> DEC-002. Preserva capacidad de relevo. Actualiza el resumen compartido, SESSION_LOG.md, la memoria y este registro tras cada avance significativo. Si se acerca un límite, detén las modificaciones en punto seguro. Si hay interrupción, conserva cambios ajenos, comprueba Git y publica el avance parcial en su rama cuando esté autorizado. Si queda solo local, registra ruta exacta y transferencia. Emite el informe de relevo con verificaciones, pendientes y primera acción. Mantén fuera de main y de Forge cualquier trabajo incompleto. Conserva evidencias y no repitas operaciones ya acreditadas. Cada prompt de continuación empieza por DEC-001 e incorpora DEC-002.
>
> Primera acción. Recupera `origin/codex/ubika-u07-inventarios-hilo5` en una carpeta aislada después de verificar el SHA publicado. Ejecuta con Almacén el ejemplo de 137, 129 y 129 usando PDA y lector físicos en un entorno ficticio y registra alcance del dispositivo, versión y resultado. Mantén pendiente U07.3 hasta recibir su encargo y coteja las dependencias de los otros hilos antes de integrar.

17/12/2026 12:52 Madrid

## U07.3–U07.6 · Control inicial de calidad y devoluciones

Administración / TRABAJO · Hilo 5. Base publicada y checkout de partida a872feed351f2cd8a45ef0d04a8e97f2d64a4557. GitHub main 5f85a0a, último Forge acreditado 85939083. Consulta directa redirigida a autenticación. Worktree vacío de cambios ajenos, principal TRABAJO intacto con sus pendientes en 39d4212. CASA sin acceso directo. PHP con SQLite y MySQL disponibles, dependencias y Vite presentes, checkout sin .env.

Control inicial documental. El encargo cubre inspección, decisión autorizada, devolución avisada o recibida de forma imprevista, conciliación con expedición y seguimiento. El stock se escribirá por el albarán y el servicio de cuarentena existentes. Hilo 1 comunicó el contrato de guided_picking_shortages. Hilo 6 recibe la interfaz de consulta para cliente. Sin migraciones ni pruebas de esta ampliación todavía.

> DEC-001. Identifica el equipo, conserva pendientes, actualiza referencias y coteja la base publicada, GitHub y Forge. Lee AGENTS.md, este informe y el expediente de relevo antes de intervenir.
>
> DEC-002. Preserva capacidad de guardar y relevar. Actualiza informe vivo, memoria, sesión y resumen compartido después de cada avance significativo y antes de pruebas prolongadas. Publica el punto de control en la rama del Hilo 5. Si se interrumpe, documenta las comprobaciones, la ruta de lo local y la primera acción exacta. Mantén fuera de main y de Forge la candidata.
>
> Primera acción de reanudación. Coteja la punta publicada y el último control de este informe. Implementa o continúa el recorrido sintético de devolución y valida que las decisiones sean idempotentes y que solo el servicio de entradas/cuarentena escriba stock.

17/12/2026 13:09 Madrid

### Control de implementación

El recorrido de devolución registra solicitud, autorización, llegada, contenido, inspección, evidencia, destino y cierre. La contabilización pasa por el albarán existente. La cuarentena permite retener, reinspeccionar y liberar mediante un movimiento de disponibilidad o retirar una partida rechazada con su ajuste auditado. Se probaron en SQLite el retorno sin propietario, la cuarentena nativa serializada y el límite de lo expedido. Se corrigió la comprobación de aislamiento del contrato de portal para esperar la excepción del servicio. MySQL limpio completó la migración. El contrato de Hilo 1 generó un único recuento en SQLite y dejó pendiente la fila sin ubicación. La suite y el ensayo de Chrome están en curso. Pendientes carreras MySQL, evidencia visual y comunicación final de SHA al Hilo 3 y Hilo 6.

> DEC-001. Retoma el checkout aislado del Hilo 5 tras cotejar su origen, cambios ajenos, base y punta remota, GitHub y Forge.
>
> DEC-002. Lee este punto y conserva los resultados de la suite y carreras. Publica el siguiente control y registra capturas y contratos sin integrar ni desplegar. Primera acción exacta. Revisar storage/logs/u07-returns-suite.log en TRABAJO o repetir los focos de ReturnWorkflowTest, PickingShortageCountsTest y ReturnConcurrencyTest en el laboratorio autorizado si ese log no está disponible.


### Recorrido de calidad y logística inversa

- **U07.3.** El panel de calidad reúne las devoluciones pendientes y los registros de cuarentena de entradas. La inspección registra responsable, defecto, clasificación y foto o PDF privado. Los rechazos o mermas se justifican. Una partida en reprocesado admite una nueva inspección antes de su liberación.
- **U07.4.** Solicitud avisada con expedición y autorización, o llegada sin aviso. Se registra propietario desconocido en custodia, se identifica después y se vinculan las partidas al movimiento físico de salida. El expediente conserva contenido esperado, recibido, faltante y exceso.
- **U07.5.** Recepción física e inspección no mueven existencias. La aceptación valida lote, caducidad, series, artículo y destino. El albarán de entrada y la cuarentena nativos anotan el stock y el libro de movimientos. La liberación retira el bloqueo sin sumar de nuevo. El rechazo inicial queda fuera de stock. La retirada de una partida ya retenida registra un único ajuste negativo y conserva evidencia. Una expedición con devoluciones contabilizadas exige conciliación antes de rectificar.
- **U07.6.** El expediente mantiene responsables, actuaciones e incidencias hasta el cierre, conserva enlaces a pedido y documentos y admite comunicaciones internas o visibles al cliente. Si se exige decisión del titular, Administración registra su respuesta antes de reincorporar. La interfaz de consulta para Hilo 6 es `App\Services\Returns\ClientReturns::list(User $actor, int $perPage = 20)` y `detail(User $actor, string $publicId)`. `detail` publica únicamente las líneas y comunicaciones autorizadas del cliente autenticado. Alta de solicitudes en esta versión desde el WMS interno.

**Conciliación en Chrome.** Expedición ficticia SAL-000001, pedido SOL-000001, devolución DEV-1. Expedidas 8, esperadas 4, recibidas 3 y faltante 1 documentado. Antes de decidir había 4 en stock y ningún movimiento de retorno. Tras aceptación y cierre quedaron 7. El libro contiene −8 de expedición y +3 del único albarán de retorno DEV-1-1.

- [Solicitud](evidencias/u07-devoluciones-hilo5/01-solicitud.jpg)
- [Panel de inspecciones](evidencias/u07-devoluciones-hilo5/02-panel-calidad.jpg)
- [Recepción pendiente de inspección](evidencias/u07-devoluciones-hilo5/03-inspeccion-pendiente.jpg)
- [Comparación y decisión](evidencias/u07-devoluciones-hilo5/04-diferencia-y-decision.jpg)
- [Expediente resuelto](evidencias/u07-devoluciones-hilo5/05-expediente-resuelto.jpg)

**Faltantes automáticos coordinados con Hilo 1.** La fuente publicada es `guided_picking_shortages` en `f944a3a8a4b1dc472575c63f6e2e89ea9ecec8bb`. El comando `wms:inventory-counts:picking-shortages` conserva la referencia estable y crea un recuento único para partida, artículo y ubicación verificados. Usa la pareja inequívoca de operarios de las reglas activas del mismo cliente, nave y zona. El faltante sin ubicación sigue pendiente. Hilo 1 acreditó en MySQL que el consumidor `6f024eb` creó un recuento para PICK-SHORT-4, cero al repetir, y conservó 141 unidades y cero movimientos. Administración puede marcar `reconciled_at` desde el recuento cerrado con motivo, lectura vigente y todas las líneas cuadradas o ajustadas. La repetición de la autorización conserva un único acuse y una sola auditoría. Hilo 1 verificó el acuse de `0bf0ad0` sobre PICK-SHORT-4 real en MySQL. Un operario y un recuento abierto quedaron rechazados. El recuento coincidente cerrado registró un único acuse y una sola auditoría tras reintento. Elegibles en origen 5 → 8, con saldo físico intacto. PICK-SHORT-5 permaneció pendiente sin ubicación.

17/12/2026 13:23 Madrid

### Validación final y relevo para CASA

Administración / TRABAJO. Hilo 5, GPT-6.2-sol con razonamiento alto. Worktree aislado de C:/DEV/WMS_LARAVEL_PORTATIL/.git. Código funcional 0bf0ad02a086ed8bde95cb9f3b156e5cd84b17e9. El cierre añade solo documentación y la selección del esquema aislado para las carreras.

- Laravel SQLite completo en cuatro bloques sin solapamiento, 1.248 pruebas y 10.663 aserciones. Un aviso de entrada ajeno al cambio chocó con el código de nave aleatorio del fixture y pasó al repetirlo aislado, 1 prueba y 25 aserciones. La primera ejecución concurrente compartía el directorio falso del disco local y se repitió con un directorio aislado por bloque.
- SQLite focal exacto de acuse, merma y rectificación, 3 pruebas y 47 aserciones. MySQL 8.4.13 aislado, 11 pruebas y 315 aserciones de devoluciones y cuarentena. Dos carreras y 12 aserciones probaron reintento simultáneo de una decisión y dos expedientes contra la misma expedición. Se observaron los bloqueos en la sesión y en la salida. Migraciones limpias en MySQL y SQLite. Vite 80 módulos, Pint de PHP tocado y diff conformes.
- Hilo 1 recibió los SHA y acreditó el cruce MySQL de generación y acuse sobre eventos reales de picking. Hilo 3 recibió el contrato de cuarentena y movimientos. Hilo 6 recibió ClientReturns para consulta autenticada, sin escritura desde el portal.
- GitHub main 5f85a0a y último Forge acreditado 85939083 por el relevo conjunto. La consulta directa redirigió a autenticación. Publicación exclusiva en codex/ubika-u07-inventarios-hilo5. Principal de TRABAJO 39d4212 con seis cambios versionados ajenos y otros pendientes preservados. Estado local de CASA sin acceso. En TRABAJO quedan ignorados los logs, arneses y el SQLite ficticio de capturas bajo storage/logs.
- Pendientes aceptación operativa en laboratorio con Almacén, integración conjunta autorizada. Expediciones antiguas sin movimiento físico trazable y devoluciones con propietario desconocido permanecen bajo custodia hasta identificar el origen. El caso de rechazo autoriza y documenta la retirada de stock cuando lo había en cuarentena. Su tratamiento físico y la comunicación externa corresponden al equipo operativo.

> DEC-001. Identifica CASA por D:\dev\WMS_LARAVEL o TRABAJO por C:\DEV\WMS_LARAVEL_PORTATIL. En un checkout aislado, verifica el origen. Lee AGENTS.md, SESSION_LOG.md, memoria y los relevos de ambos equipos. Conserva cambios ajenos, actualiza referencias y coteja la punta compartida, GitHub y Forge. Usa únicamente un entorno de datos ficticios.
>
> DEC-002. Preserva capacidad de guardar y relevar. Actualiza el resumen compartido, registro de sesión, memoria y este informe tras avances significativos y antes de pruebas prolongadas. Publica el punto de control en la rama del Hilo 5. Si se interrumpe, detén nuevas modificaciones, conserva trabajos ajenos, registra pruebas, pendientes y ruta exacta de lo local. Entrega el informe y la primera acción exacta. Cada prompt de continuación comienza por DEC-001 e incorpora DEC-002. Mantén fuera de main y de Forge esta candidata hasta la decisión de Dirección.
>
> Primera acción desde CASA. Recupera la punta publicada de codex/ubika-u07-inventarios-hilo5 en un checkout aislado y reproduce con Almacén una devolución ficticia de 4 esperadas y 3 recibidas. Identifica lote y evidencia, retén, reinspecciona y libera mediante Administración. Coteja un solo ingreso y cero delta en la liberación. Contrasta también el consumo U06 con el lector físico y la consulta de cliente con Hilo 6 antes de cualquier integración.

### Cruce de consulta con Hilo 6 · 17/12/2026

Verificado en GitHub que la rama codex/ubika-u08-portal-hilo6 publicó 4ca2e2216fb99ba111af27e571364e2115f44b59 e incorpora el contrato U07 de 551c06b. Hilo 6 acreditó consulta de estados y comunicaciones públicas para Atlas y Litoral, con respuesta 404 al intentar abrir un expediente ajeno. Suite Laravel 1.256/10.838, foco MySQL 16/414 y Chrome, según su informe. La solicitud desde el portal sigue pendiente del contrato de escritura. Siguiente acción desde CASA tras DEC-001 y DEC-002. Fijar ambos SHA y cotejar aislamiento, documentos y expedición en la candidata conjunta de Hilo 3. Mantener el ensayo físico de cuarentena y liberación como pendiente de Almacén. [Informe y capturas U08](https://github.com/maximoslu/WMS_LARAVEL/blob/4ca2e2216fb99ba111af27e571364e2115f44b59/docs/research/UBIKA_U08_PORTAL_HILO6.md).

17/12/2026 16:02 Madrid

### Control inicial · Terminación U07

Administración / TRABAJO. Rama codex/ubika-u07-inventarios-hilo5, base 114190dfd3b0d87704d0d31ac78642b36e59b7ba sincronizada. Hilo 6 4ca2e22 ya consulta devoluciones. Hilo 1 8e88ab9 acredita el productor de faltantes y el cruce previo. Main 5f85a0a y Forge 85939083 según último relevo, acceso directo redirigido a autenticación. Principal TRABAJO 39d4212 con seis cambios versionados ajenos y demás pendientes preservados. CASA sin verificación directa. PHP habilita SQLite y MySQL, dependencias presentes y worktree sin .env.

Prioridad inmediata. Publicar en ClientReturns requestOptions y request con titular autenticado, expedición trazada, una nave de origen por solicitud, límite acumulado e idempotencia. Confirmar recorrido mixto por línea, alcance de matrículas y casos pendientes de conciliación de faltantes. Pruebas iniciales de este tramo pendientes.

> DEC-001. Identifica el equipo por su carpeta y verifica origen del checkout, referencias, pendientes ajenos, GitHub y Forge. Lee AGENTS.md y el último relevo de ambas áreas.
>
> DEC-002. Preserva capacidad de guardar y relevar. Actualiza este informe, memoria, registro de sesión y resumen compartido después de avances significativos y antes de pruebas prolongadas. Publica controles seguros del Hilo 5 sin integrar main ni desplegar. Si se interrumpe, registra pruebas, pendientes y primera acción verificable. Primera acción exacta. Recuperar la punta de Hilo 5 y verificar el contrato de alta con el caso sintético antes de conectar U08.


### Contrato de alta para Hilo 6

- App\Services\Returns\ClientReturns::requestOptions(User $actor, int $dispatchId): array. Devuelve dispatch_id, expedition, order y lines con movement_id, warehouse_id, warehouse, sku, lot, shipped_units y requestable_units. Busca la expedición propia contabilizada y partidas físicas vigentes con nave de origen activa.
- App\Services\Returns\ClientReturns::request(User $actor, int $dispatchId, array $lines, string $reason, string $operationKey, ?string $externalReference = null): array. Cada línea exige movement_id y quantity (unidades enteras positivas). Hasta 100 partidas distintas, de una sola nave de origen. Devuelve la proyección de detail del expediente, inicialmente requested. La clave UUID del formulario se conserva en reintentos. Actor, cliente, expedición y contenido quedan vinculados en la transacción. Un cuerpo diferente con la misma clave produce 409. Expedición ajena o no expedida produce 404. Rol ajeno o cliente inactivo produce 403. Líneas inválidas y exceso producen errores de validación.
- El cupo restante descuenta ingresos anteriores y cantidades comprometidas por expedientes abiertos. Una denegación libera su cupo. La solicitud registra una actuación visible al cliente y queda pendiente de autorización, sin generar albarán ni movimientos. SQLite focal 3 pruebas y 23 aserciones. La migración es aditiva sobre return_cases.

17/12/2026 16:15 Madrid

### Control antes de la validación final

Alta publicada en 138cf5e y entregada al Hilo 6. SQLite y MySQL focal, 3 pruebas y 23 aserciones por motor. En el worktree se completaron separación de cantidades, cierre con retención activa, verificación de matrícula histórica, picos declarados y nuevo recuento para un faltante cuya foto quedó obsoleta. Validaciones focales, capturas, carrera de dos clientes concurrentes y suite en curso. El estado probado de alta sigue recuperable en su SHA independiente.

> DEC-001. Coteja la rama aislada de TRABAJO, la base publicada, Github main y Forge sin alterar ajenos.
>
> DEC-002. Preserva capacidad de guardar y relevar. Antes de continuar nuevas funciones, revisa los logs u07-final-focus, u07-final-mysql y suite-u07-cierre en storage/logs. Registra el resultado exacto, publica el control y acredita el caso mixto antes de comunicar el cierre a Hilo 3. Conserva los SHA de alta y consumidor como puntos recuperables.


### Decisión del cliente, recepción mixta y recuento de recuperación

ClientReturns::respond(User $actor, string $publicId, string $outcome, string $reason, string $operationKey): array registra approved o declined de forma idempotente y devuelve detail. El campo aditivo can_decide indica que Administración exigió la decisión al autorizar, que existe recepción y que hay una línea inspeccionada o retenida. El portal registra la respuesta y la reincorporación sigue bajo autorización de Administración.

Almacén puede separar una línea esperada para recibir en tandas, o separar las unidades ya recibidas antes de inspeccionar para aplicar distintos destinos. La separación conserva totales y registra la línea de origen y su hija. Un expediente puede cerrarse con un destino de cuarentena ya contabilizado. La retención sigue visible en Calidad y se reinspecciona, libera o rechaza desde el historial del mismo expediente.

Se comprueban series de expedición, composición de palés y hasta diez picos declarados con cantidad exacta. La matrícula expedida puede acreditar un retorno íntegro de su bulto. Una matrícula activa o una unidad cuya trazabilidad de expedición no se puede demostrar no se reutiliza. La matrícula histórica expedida conserva su estado. Queda fuera el ajuste físico de matrículas activas en recuento ciego y la reasignación de una etiqueta histórica a stock devuelto. Las fechas caducadas identificables pueden entrar bloqueadas y requieren resolución de calidad para su retirada.

Los faltantes conservan un cursor por referencia. Administración puede repetir un recuento cerrado que quedó obsoleto y conserva ambas sesiones. Una partida activa de cantidad cero puede contarse si es la partida exacta registrada por picking en la misma ubicación. El acuse exige la lectura vigente de la sesión vinculada y no altera el saldo. Si falta ubicación o la partida ya no está en ese ámbito, queda pendiente de conciliación.

Foco SQLite final de este control, 8 pruebas y 141 aserciones. Se corrigió el valor de palés completos para albaranes históricos de unidades sueltas y se repitió el foco. Suite, MySQL y Chrome en curso.


### Caso mixto comprobado en Chrome y SQLite

Cliente Ficticio Retorno, expediente DEV-1, referencia RMA-MIXTO-U07 y SAL-000001. El contrato de alta recibió la solicitud de 6 unidades de las 8 expedidas. Almacén registró 5, y la separación dejó una línea de 2/2 conformes y otra de 4 esperadas, 3 recibidas y 1 faltante. Administración reincorporó 2 y retuvo 3 en la ubicación de cuarentena acreditada. El expediente quedó resuelto con la retención abierta en Calidad. El libro registró −8, +2 y +3, con un albarán por línea aprobada. Saldo tras la expedición 4 disponibles. Saldo final 6 disponibles y 3 bloqueadas. La prueba focal liberó después la partida a una ubicación distinta con delta de unidades cero y conservó los dos albaranes.

- [Solicitud desde portal en el WMS](evidencias/u07-cierre-hilo5/01-solicitud-portal.jpg)
- [Inspecciones y diferencia](evidencias/u07-cierre-hilo5/02-inspecciones-y-diferencia.jpg)
- [Expediente resuelto con retención](evidencias/u07-cierre-hilo5/03-devolucion-resuelta-con-retencion.jpg)
- [Retención activa en el panel de calidad](evidencias/u07-cierre-hilo5/04-cuarentena-sigue-en-calidad.jpg)

### Alcance individual respecto al maestro

| Entrega | Alcance de la candidata |
| --- | --- |
| U07.1 | Conteo ciego PDA, recuento por segundo operario, comparación y aprobación, con rechazo de foto obsoleta. Las diferencias que exigen intervenir matrículas activas, series o una composición compleja siguen en su circuito específico. |
| U07.2 | Ciclos por zona/ABC y consumo automático de faltantes localizados con acuse autorizado. Admite repetir una foto obsoleta y contar una partida activa de cero unidades en el ámbito exacto. Los faltantes sin ubicación o sin partida activa trazable se conservan para revisión. |
| U07.3 | Inspección, evidencia privada, defecto, clasificación, responsable y destino autorizado. Reprocesado mediante reinspección, merma auditada, liberación o rechazo desde el expediente. |
| U07.4 | Alta interna o por cliente del portal, expedición original, autorización, llegada avisada o imprevista, custodia sin propietario y recepciones por tramos. |
| U07.5 | Diferencias esperadas y reales, reincorporación tras inspección con lote, fechas, series y medidas de palés/picos. Cuarentena nativa y tope acumulado por movimiento de expedición. La matrícula expedida íntegra se puede acreditar, conservando su estado histórico. |
| U07.6 | Historial, comunicaciones visibles según ámbito, decisión de cliente por contrato y enlaces a pedido y albaranes. Hilo 6 verificó la consulta y recibió los contratos de alta y respuesta para su interfaz. |

El caso cubre AC16 en laboratorio. El ensayo físico de Almacén y la integración autorizada conservan su propio control.

17/12/2026 16:32 Madrid

### Cierre de laboratorio y relevo para integración

Administración / TRABAJO, Hilo 5. GPT-6.2-sol con razonamiento alto. Worktree aislado de C:/DEV/WMS_LARAVEL_PORTATIL/.git. Base 114190dfd3b0d87704d0d31ac78642b36e59b7ba, alta probada 138cf5e y código funcional f42e340127128ff42019d7db55aeb8c9f2d93590.

- SQLite Laravel completo 1.255 pruebas y 10.786 aserciones en cuatro bloques sin solapamiento. Foco final 8 pruebas y 141 aserciones. Vite 80 módulos, Pint de PHP tocado y diff conformes.
- MySQL 8.4.13 aislado. Alta inicial 3/23. Foco final de devoluciones, portal y cuarentena 18 pruebas y 430 aserciones. Código final, 3 carreras y 17 aserciones en reintento de decisión, dos expedientes sobre una expedición y dos solicitudes del portal por el mismo cupo. Ensayos directos con 10 comprobaciones de devolución mixta y 10 de reconteo obsoleto sobre fuente sintética. Migración limpia aplicada. El primer foco detectó un valor nulo para palés completos en líneas de unidades sueltas. Se corrigió a cero y se repitieron los controles.
- Hilo 1 verificó también f42e340 en su MySQL con PICK-SHORT-9 real de PDA, cinco unidades en B-07. Un recuento sobre la partida y ubicación exactas, cero duplicados al reintentar y cero movimientos. La fila sin ubicación permanece sin recuento automático. Hilo 6 recibió la clave de alta en 138cf5e y la respuesta autenticada en f42e340. El archivado de evidencia de inspección permanece interno. Hilo 3 recibió ambos contratos, código y capturas.
- GitHub main 5f85a0a y Forge 85939083 según el último relevo acreditado. Acceso directo a Forge redirigido a autenticación. La publicación se limitó a codex/ubika-u07-inventarios-hilo5. Principal de TRABAJO 39d4212 con seis cambios versionados ajenos y otros pendientes preservados. CASA sin verificación directa. Solo en TRABAJO quedan ignorados los logs, arneses y el SQLite ficticio de capturas bajo storage/logs.

> DEC-001. Identifica CASA por D:\dev\WMS_LARAVEL y TRABAJO por C:\DEV\WMS_LARAVEL_PORTATIL. En un checkout aislado, confirma el origen. Lee AGENTS.md, SESSION_LOG.md, el plan, la memoria y ambos relevos. Preserva pendientes, actualiza referencias y coteja la base publicada, GitHub y Forge. Comprueba el entorno aislado antes de probar.
>
> DEC-002. Preserva capacidad de guardar y relevar. Registra avances, archivos, decisiones, pruebas, pendientes y primera acción en resumen compartido, SESSION_LOG.md, memoria e informe. Publica controles seguros en la rama antes de pruebas prolongadas. Ante interrupción, detén cambios en punto seguro, documenta Git y la ruta exacta de lo local, conserva trabajos ajenos y deja un prompt autónomo con verificación y relevo. Mantén fuera de main y Forge los cambios de laboratorio hasta el siguiente encargo.
>
> Primera acción de CASA. Recupera el SHA final de Hilo 5, coteja la revisión U08 que conecta el alta y respuesta, y verifica la candidata del Hilo 3 sin duplicar ancestros. Con Almacén, ensaya una devolución mixta con etiqueta y lector físicos. Verifica un único ingreso por línea, evidencia privada y liberación con delta cero. Conserva explícitamente pendientes las diferencias de matrículas activas y las devoluciones sin origen fiable.
