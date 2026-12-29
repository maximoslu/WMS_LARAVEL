# U11 · Oleadas y reposición de picking · Hilo 1

## MASTER-2027 · Bloque 6 · 29/12/2026 14:08 Madrid

Dirección y Almacén · Servidor_MONGE. Rama `codex/master-2027-reposicion` desde `2152abc7`, comprobado contra `main`. El circuito U11 calcula demanda de reserva, mínimos, máximo físico y cantidades parciales por origen. La capacidad de la ficha se validaba en el traslado confirmado, después de poder asignar e iniciar la instrucción. Una partida con preparación abierta también podía quedar propuesta pese al bloqueo de ejecución.

**DEC-001.** Verificar `main`, Forge y laboratorio desde la raíz central. Conservar los demás árboles.

**DEC-002.** Primera acción, cotejar la admisión C1 al planificar e iniciar, excluir las partidas con preparación abierta y mostrar el remanente de una propuesta parcial. Mantener el circuito de confirmación y sus reservas, sin activar puertas de laboratorio en producción. La validación queda pendiente de la ventana coordinada.

### Validación del incremento · 29/12/2026 14:16 Madrid

Código funcional `389cca642aa187f047297e1bb5f040d99ef35ac1`. El plan y el inicio en PDA comprueban la admisión C1 de la carga bajo bloqueo de ubicación. La confirmación conserva el control del traslado nativo. Una partida con carga abierta confirmada queda fuera de las propuestas, igual que las partidas comprometidas con picking guiado. Se incluye la reserva activa del pedido parcialmente expedido mientras su remanente siga abierto. Se conserva la rotación asignada al cliente.

La necesidad de la regla es el mayor valor entre el mínimo y la demanda reservada en origen, menos las unidades libres en picking. El máximo físico y las unidades libres de una partida limitan la cantidad propuesta. Administración ve lo que queda por cubrir frente a esa necesidad inicial. Si la carga calculada supera un límite físico acreditado, la admisión devuelve el motivo y no crea una instrucción. Se mantienen los criterios de C1 para fichas pendientes de completar.

- **Pruebas automatizadas.** Foco SQLite de 14 casos. En la primera pasada, 13 casos pasaron, incluidos capacidad, altura, reserva con remanente, falta de origen disponible y traslado PDA de 13 o 3 unidades. Un caso previo de retirada de piloto falló por el manifiesto Vite ausente en el worktree nuevo. Tras compilar, pasó al repetirlo con 139 aserciones. Pint y revisión del diff conformes. Vite compiló 100 módulos.
- **Navegador.** Chrome a 1366 y PDA emulada a 390. Una ubicación con capacidad para 2 rechazó la propuesta de 3, con cero tareas y movimientos. Al acreditar capacidad para 3, Administración vio 3 propuestas y 10 pendientes de cubrir. Se redujo el límite antes de iniciar para comprobar el bloqueo en PDA. Tras restablecerlo se trasladaron 3 unidades. El origen conservó 13, las reservas del escenario siguieron en 18 y se emitió un único comprobante de traslado con delta cero. Evidencias ficticias en el recinto local MASTER-2027 Reposición, ya detenido.

**DEC-001.** Cotejar el último `main`, Forge y el estado de la instancia permanente. Conservar los worktrees de entregas concurrentes.

**DEC-002.** Primera acción, integrar `389cca64` cuando corresponda y repetir el foco en el árbol integrado. Queda por repetir la carrera MySQL de dos planificadores y por acreditar terminal y lector físicos. El incremento conserva las puertas de laboratorio y queda separado de su activación operativa. La reversión es de código, sin migración ni cambios en el libro de movimientos.

18 de diciembre de 2026 · Administración · TRABAJO. Candidata de laboratorio `codex/ubika-u11-avanzado-hilo1`, sobre el tercer corte `b8a2384f51a9dba3495f3a8f097be54cd4f66ef4`. La primera base `91c6955` se actualizó al publicarse el corte y se conservaron el filtro de cola, la prioridad, la agrupación por zona y la lectura rápida de matrícula de U06.

| Criterio del maestro | Estado en la candidata |
| --- | --- |
| U11.1 · Oleadas | Operativa en laboratorio para pedidos por unidades. Agrupa por cliente, nave, fecha de corte y zona inicial. Controla plazas, ocupación del carro y una cubeta Code 39 por pedido. |
| U11.2 · Zonas y consolidación | Operativa en laboratorio con una asignación de operario por preparación. La PDA registra cubeta y zona, bloquea otro paso físico del carro mientras hay uno por comprobar y exige cubeta, ubicación y pedido al consolidar. Administración ve cantidades preparadas, por comprobar y faltantes. Queda el ensayo físico con lector y relevo entre operarios de zona. |
| U11.3 · Reposición | Funcional para unidades sueltas con ruta reserva–picking por artículo y nave. Calcula la demanda de reservas, prioridad, mínimos, máximos y lote FIFO/FEFO. Deduplica las propuestas y concilia contra una reubicación real del circuito existente. Falta la asignación automática de la instrucción y el recorrido de reposición en PDA. |
| U11.4 · Cross-docking | Pendiente el vínculo completo entre demanda, línea de recepción, custodia y expedición. |
| U11.5 · Plantillas | Pendiente definir y ejecutar las plantillas versionadas por cliente. |
| U11.6 · Editor | Pendientes los pasos opcionales, las validaciones de transición y la fijación de la versión en los pedidos iniciados. |
| U11.7 · B2B/FBA | Pendiente acreditar etiquetas y comprobaciones por destinatario. El embalaje, el peso y las medidas siguen disponibles en el packing de base. |

## Recorrido y conciliación

- Chrome completó `SOL-000001` en dos zonas. La cubeta `CUB-1-01` acreditó 12 unidades y 2 faltantes. `SOL-000002` entregó 6 en `CUB-1-02`. El terminal rechazó el intento de leer una cubeta del otro pedido. Sobre el tercer corte se reutilizó el carro una vez cerrado y se completó otra cubeta de 4 en `SOL-000005`, con lectura Code 39 y navegación por teclado.
- El picking conserva reservas, lote y origen y publica un UUID por preparación con cantidades reales por línea. Chrome cotejó tres trabajos independientes en packing con 12, 6 y 4 unidades y el faltante de 2 asociado exclusivamente al primer pedido. Las pruebas verifican el encolado al cierre con packing habilitado y cero movimientos de inventario durante picking.
- Dos pedidos originaron una propuesta de 13 unidades para `UNI-REP-U11`. Chrome trasladó 13 de `U11-A1` a `U11-C1` y concilió el movimiento 1. El saldo quedó en 17 + 13, con 30 unidades totales. El único movimiento del recorrido tuvo tipo `transfer` y delta cero.
- Las lecturas de custodia y las reubicaciones internas conservan su propio comprobante. Los servicios facturables siguen el circuito de extras de Hilo 2, con origen acreditado independiente.

## Validación del árbol candidato

- Árbol de código `bd32fa49331aa12c6f3bdf758673274daa0ab9ae`, commit técnico `984ed4c17fa83bd84630a455933f7b7b11335010`.
- Laravel SQLite 1.288 casos, 11.910 aserciones, cero fallos y una omisión prevista heredada del tercer corte.
- MySQL 8.4.13 aislado, 38 pruebas y 782 aserciones. Dos carreras separadas, 2 pruebas y 9 aserciones. Bloqueo del carro y deduplicación de la reposición verificados con dos conexiones.
- Vite 82 módulos, Node 44 pruebas, Pint en los 22 archivos PHP del delta y diff conformes. Las tres migraciones U11 son aditivas. La actualización del laboratorio desde el segundo al tercer corte conservó las cubetas ya entregadas.
- [Administración · 1440 px](evidencias/u11-hilo1/u11-oleada-administracion.jpg), [PDA · 390 px](evidencias/u11-hilo1/u11-oleada-pda.jpg) y [reposición conciliada](evidencias/u11-hilo1/u11-reposicion.jpg).

## Relevo

En un MySQL ficticio, aplicar las migraciones aditivas y activar las opciones `WMS_PICKING_LABORATORY`, `WMS_PICKING_WAVES_LABORATORY` y `WMS_PICKING_REPLENISHMENT_LABORATORY` únicamente en el proceso de laboratorio. Las dos opciones nuevas vienen desactivadas. Abrir **Preparación guiada → Oleadas** o **Reposición**. Las pruebas `PickingWavesTest`, `PickingReplenishmentsTest` y `AdvancedPickingConcurrencyTest` contienen los datos sintéticos y las comprobaciones del ensayo.

Aplicar DEC-001 antes de recuperar la rama en CASA o TRABAJO. Cotejar el origen, `main`, Forge y los pendientes locales. Aplicar DEC-002 para conservar los trabajos ajenos y registrar el próximo resultado. Con DEC-003, reutilizar la evidencia del tercer corte y ensayar solo el delta afectado. Primera acción para Hilo 3, cotejar el delta desde `b8a2384`, reproducir el recorrido con lector físico en laboratorio y mantener pendientes los criterios de la tabla. El avance formal sigue en 29/91. GitHub `main` en `5f85a0a` y Forge `85939083` se cotejaron en lectura. Candidata para laboratorio.


## Continuación administrativa · 18/12/2026 07:23 Madrid · Hilo 1

TRABAJO, rama aislada sincronizada en 1bdeca3. GitHub main 5f85a0a y Forge 85939083 cotejados directamente. Principal 39d4212 con ajenos preservados. CASA sin cotejo. El informe vivo registra el punto de partida. U11.1 y U11.2 ya cuentan con evidencia. Empieza la continuación U11.3–U11.7 y la aplicación de reglas por cliente. El contrato de configuración se ha solicitado al Hilo 6. Primero se validará el laboratorio y la ejecución PDA de la reposición. Decisión de continuidad. Aplicar DEC-001, recuperar la rama sin sustituir cambios ajenos y cotejar GitHub y Forge. Aplicar DEC-002, actualizar este informe y el expediente en cada control y publicar solo código validado. Aplicar DEC-003, reutilizar la evidencia anterior y repetir pruebas únicamente para el delta afectado.



## Continuación U11.3–U11.7 · 18/12/2026 · Hilo 1

Base de la continuación 1bdeca31430036004b4cda31d33a400b62e6685e, de laboratorio sobre el tercer corte b8a2384. Adopta el contrato publicado por Hilo 6 en 8b55c555e8cc27ccb3efa84dbe9497312c8ef6f9. El perfil central sigue siendo la fuente de la regla comercial. El único registro de autorización es logistics_authorization de la línea original.

| Tarea | Estado y evidencia |
| --- | --- |
| U11.1 | Validación de laboratorio conservada. Oleada por corte, cliente, nave y zona con capacidad del carro y cubeta identificada por pedido. |
| U11.2 | Validación de laboratorio conservada. Clasificación y consolidación por pedido, con control de faltantes. Queda el ensayo físico del relevo de zona con lector. |
| U11.3 | Reglas de reserva y picking por artículo, mínimos y máximos, planificación periódica por demanda y prioridad. Asignación directa a operario y ejecución PDA con recuperación, incidencia física y comprobante. Una reposición para dos pedidos. Chrome a 390 px confirmó 13 unidades con el comprobante 2. El traslado registra delta cero. |
| U11.4 | Entrada aplicada y admitida, reserva de esa partida, tarea de picking, packing, manifiesto firmado y expedición del mismo lote. El recorrido acreditado abarca unidades sueltas sin series ni matrículas, una entrada vinculada por línea y cobertura del pedido antes de liberar la tarea. |
| U11.5 | Versiones por cliente y nave para estándar, oleadas, zonas, caducidad, serie y cross-docking. El pedido conserva la versión asignada al cambiar o publicar otras versiones. |
| U11.6 | Editor con secuencia validada de calidad, verificación, consolidación, pesaje, packing y manifiesto. El comprobante se liga a la carga y se invalida si la carga cambia. |
| U11.7 | Administración fija la regla de embalaje, peso, medidas y prefijo por destinatario y nave. Packing coteja el código interno con la etiqueta del destinatario, congela las reglas al verificar el primer bulto y exige cotejar todos los bultos antes de la entrega y salida. Se imprime el comprobante de la etiqueta externa verificada. El formato de etiqueta a presentar lo aporta el destinatario. Queda su validación física con etiquetas definitivas. |

### Regla comercial y conciliación

- Delivery ficticio, 9.000 solicitadas y 10.000 autorizadas y expedidas mediante dos matrículas de 5.000. La demanda original permanece. Se reservan 10.000 sin mover stock. La expedición aplica un solo descuento en stock y deja 5.000 de las 15.000 iniciales.
- Otro ensayo usa palés físicos de 5.000 y 4.700. Se autorizan, reservan y expiden 9.700. El límite de diferencia procede del perfil y la autorización conserva operador, motivo, versión y matrículas.
- Dos clientes ficticios conservan 9.000 expedidas, uno por unidades exactas y otro con un palé de 5.000 más un pico de 4.000. El cliente histórico sin regla sigue por su circuito habitual. La autorización anterior al movimiento es explícita. Los palés autorizados con serie quedan en su circuito específico y fuera del ensayo comercial.
- El cross-docking acreditó una entrada de seis y una salida de seis unidades de DOCK-1. Picking y packing añaden comprobantes sin descontar stock. Los reintentos conservan una reserva, un vínculo y un cotejo de etiqueta.
- [Ficha de cantidades Delivery](evidencias/u11-hilo1/u11-delivery-autorizacion.jpg), [editor de procesos](evidencias/u11-hilo1/u11-procesos.jpg), [PDA a 390 px](evidencias/u11-hilo1/u11-reposicion-pda-390.jpg) y [comprobante PDA](evidencias/u11-hilo1/u11-reposicion-pda-comprobante.jpg).

### Relevo técnico

La candidata se prueba en el laboratorio exclusivo de TRABAJO. Las cuatro migraciones del tramo propio y la migración del perfil compartido son aditivas. Las opciones de reposición y procesos arrancan desactivadas. El cierre de este tramo no cambia el avance formal de 29/91. GitHub main 997556d11d110c66f8d6fdd7e3eaebb74eefdfe6 y Forge 86145444 se cotejaron después de su actualización por el contraste móvil. Principal TRABAJO 39d4212 con ajenos preservados. La carpeta de CASA no estuvo accesible. Primera acción para Hilo 3 y el otro equipo, recuperar este SHA en un worktree aislado, cotejar el cuarto corte y el hotfix de main, validar el cruce y ensayar con lector físico y etiquetas de cada destinatario.



### Evidencias de cierre

- Suite Laravel en SQLite, 1.298 pruebas, 12.096 aserciones y una omisión prevista heredada. Foco final, 6 pruebas y 143 aserciones en SQLite y MySQL por motor.
- MySQL 8.4 aislado, 117 pruebas y 1.605 aserciones en regresión de picking, albaranes, perfiles, lotes y packing. Foco adicional de 88 pruebas y 801 aserciones. Tres carreras y 15 aserciones, incluido el rechazo de la segunda reserva de una misma matrícula. Pruebas sobre bases ficticias, con migraciones aditivas.
- Vite 82 módulos, JavaScript 44 pruebas, Pint y diff conformes. Chrome cotejó el editor, la reposición a 390 px y la ficha con 10.000 expedidas. PHP y MySQL de este laboratorio quedaron detenidos. Los datos ficticios del ensayo permanecen en su laboratorio.
- Para reproducir, recuperar el SHA en un worktree, aplicar las migraciones a una base ficticia y habilitar únicamente en la sesión de laboratorio las opciones previas de picking/reposición y WMS_ORDER_PROCESS_LABORATORY. Las pruebas CrossDockingTest, OrderProcessVersionTest, PdaPickingReplenishmentTest y CommercialHandlingTest fijan los pasos y sus resultados esperados.
