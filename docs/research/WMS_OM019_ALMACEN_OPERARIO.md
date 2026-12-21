# OM-019 · Operario, tareas de almacén y PDA

## Relevo y alcance

21/12/2026, Madrid. Administración / TRABAJO, Hilo Maestro. Base comprobada `97ae07fbfb37742b8c43af12736a4bcf55cc708d`, repositorio `maximoslu/WMS_LARAVEL`. Forge mostraba el despliegue `86347828` en estado Desplegado con la misma referencia. La orden está registrada en [OM-019](https://github.com/maximoslu/WMS_LARAVEL/issues/1). Se cotejaron el relevo compartido, el [piloto OM-018](https://github.com/maximoslu/WMS_LARAVEL/blob/cf30f2dce3566cb0ffb91fa2177b7747c2e7d40d/docs/research/UBIKA_OM018_PILOTO_OPERATIVO.md), el parche de Pedidos de Almacén y el plan maestro.

La rama `codex/ubika-om019` parte de esa base y se trabaja en `C:/Users/jorge/.codex/worktrees/ubika-om019/WMS_LARAVEL`. Se preservó el principal de `C:/DEV/WMS_LARAVEL_PORTATIL` en `39d4212a`, con seis cambios versionados y 3.865 archivos ajenos detectados. CASA queda por cotejar desde ese equipo. La candidata queda fuera de `main` y de Forge conforme a la orden. El avance formal sigue en **29/79 vigentes y 29/91 históricos**.

## Matriz de aceptación

| Tramo | Resultado acreditado | Condición de implantación |
| --- | --- | --- |
| OM-019.1 · Rol | Operario nominativo y exclusivamente PDA. Administración y Superadmin gestionan el alta, edición y desactivación. Alta sin contraseña predeterminada. Se mantiene Almacén como encargado y se verifica su acceso a Pedidos y a la selección de los clientes autorizados. | Autorizar la migración y designar las personas y los pares cliente–nave. |
| OM-019.2 · Tareas | La agenda publica con UUID determinista en el motor U04. Pedidos clásico y portal, recepción, etiquetas, ubicación guiada, preparación, carga, inventario y reubicación usan los documentos y controles nativos. Se verifica la retirada de tareas ligadas a una cancelación, con incidencia si se inició una operación física. | Configurar un solo perímetro autorizado y una fecha de inicio. Resolver documentos sin nave o línea acreditada antes de convertirlos en órdenes físicas. |
| OM-019.3 · Asignación | La toma exclusiva, la versión y los recibos sobreviven al conflicto y al reintento. Los encargados sólo ven y gestionan tareas de su ámbito. Las reasignaciones y cambios de prioridad tienen historial. | Si un recuento ciego o traslado tiene titular identificado en el documento, cualquier cambio debe empezar por el circuito que lo asignó. |
| OM-019.4 · PDA | Mis tareas, Disponibles, Terminadas y Excepciones; prioridad visual, un paso, artículo, cantidad, lugar y código cuando corresponde. Chrome verificó lectura incorrecta rechazada, pausa, reanudación, lectura correcta y cierre a 390 px. | Probar lector, cámara y conectividad en el terminal físico. Chrome de laboratorio acreditó la entrada manual. |
| OM-019.5 · Flujos | Pedido con reserva válida y circuito autorizado → preparación → packing por cantidades efectivas. Recepción, etiqueta, recuento, reubicación y carga conservan sus evidencias originales. La lectura de carga verifica un bulto, con firma y expedición como acciones independientes. El recuento discrepante se registra para revisión. | Aceptación de impresión, descarga, ubicaciones acreditadas, traslado, recuento y carga parcial en el recinto designado. La ubicación guiada y la reposición conservan la puerta de laboratorio existente. |
| OM-019.6 · Incidencias | Los bloqueos físicos conservan el paso sin reasignación hasta conciliarlo. El inventario con diferencia queda en revisión. El operador puede recuperar por UUID la confirmación correspondiente. | Acordar quién concilia y firma cada clase de incidencia en el turno piloto. |
| OM-019.7 · Indicadores | Nave → Panel de turno permite ver responsables, prioridad, estado, progreso por pasos, tiempos, pendientes, finalizadas e incidencias. La última ubicación muestra el último dato confirmado dentro de la tarea y su hora. | Confirmar los criterios del turno con Almacén. La ubicación es evidencia histórica de una lectura. |
| OM-019.8 · Pruebas y publicación | SQLite, MySQL aislado, carrera MySQL, JavaScript, Vite, Pint y Chrome con datos ficticios. El corte se publica en la rama candidata. | La aprobación de la migración, la promoción y la aceptación física quedan pendientes. |

## Datos y stock

- Dos clientes ficticios, clásico y titular de portal. Dos tareas iniciales, cero duplicadas y cero movimientos. Las dos partidas conservan 100 unidades cada una. La cancelación de un pedido libera las 50 unidades reservadas en su origen y cancela la tarea al sincronizar. Un pedido con una línea sin ubicación no se da por revisado a partir del resto.
- Preparación guiada ficticia de 6 unidades. Se confirman 4, quedan 2 pendientes y se crea un único trabajo de packing. La partida conserva 30 unidades y las 6 reservadas. El libro conserva cero movimientos hasta la salida autorizada.
- Recuento ficticio de 99 frente a 100. El servidor rechaza la ubicación ajena, registra `−1` como diferencia, deja 100 físicas y cero movimientos. Reenviar la confirmación o recuperar su UUID devuelve el comprobante original.
- Recepción clásica aplicada una sola vez. Tras etiqueta y carga quedan 200 unidades en el escenario, un solo movimiento de entrada, ningún movimiento de salida, ningún envío ni firma de manifiesto. El bulto queda verificado por Juan.
- En reubicación, la tarea automática rechaza la confirmación hasta que el traslado nativo tiene comprobante. Se reanuda con otro inicio de sesión al caducar la toma anterior. En el origen quedan 17 unidades y en el destino se registran 13. El único `TRANSFER` tiene delta cero y las reservas se conservan. Se comprobó que la puerta de reposición en laboratorio no habilita automáticamente la preparación guiada.
- En el recorrido visual, dos partidas, 200 unidades, cero reservas y cero movimientos después del cierre. Los eventos registran la asignación, toma, inicio, pausa, reanudación, confirmación y cierre. Todo dato de los ejemplos es ficticio.

## Puertas, permisos y recuperación

La única migración `2026_12_21_103000_add_warehouse_operator_role.php` inserta el rol `operario` en `roles` con nivel 5. No rehace tablas. Laboratorio MySQL acreditó aplicación, retirada en vacío y reaplicación. Si existen cuentas con el rol, el rollback de datos se bloquea para conservar sus referencias. Antes de revertir código tras un eventual piloto, detener el generador, conciliar pasos físicos abiertos, desactivar los Operarios nuevos y revocar sus sesiones y dispositivos autorizados. Conservar roles con dependencias, tareas, recibos y movimientos. Revisar los saldos y reservas antes de reabrir el turno.

La agenda `wms:warehouse-tasks:sync` queda apagada con `warehouse_tasks.scopes` vacío. Cada entrada autorizada requiere `client_id`, `warehouse_id`, `supervisor_id`, `since` y `enabled`. `guided_picking` tiene consentimiento separado y exige reserva activa, perfil de packing acreditado y reglas nativas. Los documentos incompletos u operaciones especiales siguen su circuito clásico. La recepción sin aviso apto depende del comprobante clásico. La reubicación guiada reutiliza el traslado asignado existente. La candidata mantiene Factusol, DECA, el portal clásico, los ámbitos de los dos clientes de especial atención y los circuitos históricos.

Administración crea al Operario en Panel de turno → Operarios. Superadmin aplica la habilitación auditada U04 mediante `PUT /gestion/tareas-operativas/habilitaciones/{user}` para cada cliente y nave aprobados. Administración registra el terminal del ámbito, asigna el PIN individual en Terminales PDA y cierra su sesión antes de entregarlo. La retirada se prueba revocando PIN, sesión y dispositivo en el laboratorio. El rol Operario recibe 403 en administración, altas de pedidos, stock clásico y panel. El portal sigue limitado a su cliente.

## Evidencias de Chrome

- [Panel de turno de supervisión](evidencias/om019/01-panel-turno.jpg).
- [Bandeja Mis tareas](evidencias/om019/02-pda-mis-tareas.jpg).
- [Un paso con artículo, cantidad y código de ubicación](evidencias/om019/03-pda-paso.jpg).
- [Tarea terminada tras confirmación del servidor](evidencias/om019/04-pda-terminada.jpg).

La captura del paso usa el pedido ficticio 3 para mostrar la instrucción final. La bandeja original y el cierre muestran el pedido ficticio 1.

## Entorno y pruebas

PHP 8.4.29, MySQL 8.4.13 aislado y Laravel/Vite del worktree. Esquemas separados para pruebas, carrera y demostración. La suite conserva la omisión prevista del contrato aislado de faltantes cuando el esquema integrado ya contiene su tabla. La carrera se ejecuta por separado con dos procesos sobre MySQL. Ningún correo real ni operaciones ficticias en producción.

- Suite completa Laravel del árbol final, **1.416 pruebas aprobadas, 14.739 aserciones y una omisión prevista**. Los cuatro bloques de `php artisan test` cubren las 153 clases de Unit y Feature sin solapamientos, con resultados 352/3.730, 296/3.160, 394/3.510 y 374/4.339.
- MySQL aislado de regresión conjunta, **52 pruebas y 1.558 aserciones**. Cubre U04, recepción guiada, etiqueta, traslados, ubicación, inventario, expedición, permisos de navegación y portal.
- Carrera de toma MySQL, **1 prueba y 6 aserciones**. Dos procesos independientes, una toma persistida y segundo terminal rechazado con `409`.
- JavaScript, **50 pruebas aprobadas**. Vite generó el build con **89 módulos**. Pint y revisión del diff conformes.
- Prueba con la configuración de fábrica del generador, **0 creadas, 0 canceladas y 0 en revisión**. La reversión protegida conservó una fila de rol y dos cuentas ficticias cuando rechazó retirar el rol utilizado.

## Continuación

CASA aplica DEC-001, identifica carpeta, remoto, pendientes, rama, SHA y Forge, compara `main` y recupera la candidata únicamente en un worktree limpio. Aplica DEC-002 y DEC-003, conserva pendientes y enlaza evidencias. Administración valida un par cliente–nave y dos operarios nominales con Almacén. Hace falta autorización específica para la migración antes de la aceptación física y de cualquier promoción. El piloto no se extiende por lotes de clientes. Mantener el avance formal hasta la aceptación registrada.

En la aceptación física, Almacén coteja la partida y su reserva inicial, imprime y lee una etiqueta, confirma la ubicación acreditada, prueba un reintento tras cortar la conexión y registra un recuento discrepante. Después prepara y carga una parcial, verifica la firma y la salida sólo mediante el circuito autorizado y concilia stock por partida y ubicación, reservas, matrículas, series y movimientos. Se acepta con cero diferencias injustificadas, un comprobante por confirmación, ningún ajuste automático y firma de Administración y Almacén.
