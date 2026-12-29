# MASTER-2027 · D1 · Importación de pedidos en Administración

## 29/12/2026 13:31 Madrid · Inicio

Dirección y Administración · Servidor_MONGE · rama codex/master-2027-d1 sobre main b504a44a. Forge 86986049 consta en el expediente QA-001. Árbol de trabajo separado. Expediente inicial sin código ni pruebas nuevas.

El portal dispone de importación XLSX acotada, validaciones de catálogo por cliente y detección de duplicados. Administración requiere elegir cliente, cargar Excel o CSV, revisar y corregir filas y confirmar borradores por el circuito ordinario. La operación usará el identificador de origen bajo un índice único por cliente. Las pruebas usarán datos ficticios. La preparación, la notificación de pedidos y la trazabilidad de stock mantienen sus operaciones ordinarias.

DEC-001. Cotejar equipo, Git, worktrees y última release de producción desde Servidor_MONGE. Conservar los trabajos de QA-001, PDA e inventario en sus respectivos árboles.

DEC-002. Continuar en WORKTREES/master-2027-d1. Primera acción exacta. Revisar OrderWorkbook, MerchandiseRequestCreationService y las reglas de validación de pedidos para implementar previsualización y confirmación de oficina. Guardar avances en la rama D1 y registrar pruebas, límites y reversión. La integración y el despliegue corresponden a coordinación del mandato tras la validación.

## 29/12/2026 13:43 Madrid · Candidata D1

- Pedidos → Importar pedidos ofrece plantillas CSV y Excel, carga por cliente activo, reconocimiento de cabeceras, validación de referencias y códigos alternativos, edición de filas e informe CSV de incidencias. Admite 500 filas y 2 MiB. Se aplican límites al contenido interno del XLSX. Las fórmulas reciben un error de validación.
- Los pedidos se agrupan por referencia. Se localizan destinatarios registrados del cliente. La fecha solicitada, si viene informada en formato AAAA-MM-DD, se conserva en las notas con aviso visible. La fecha operativa del pedido mantiene la semántica del alta ordinaria.
- La confirmación de Administración crea borradores mediante MerchandiseRequestCreationService. Bloqueo del cliente, restricción única por referencia y cliente, y correlación de auditoría para recuperar el mismo resultado tras una respuesta perdida. Transacción para el conjunto. Una incidencia impide confirmar el lote entero. La previsualización y el alta de borradores preservan stock, reservas y correo.
- Pruebas focales SQLite D1, 4 casos y 72 aserciones. La primera pasada conjunta detectó un argumento erróneo de la API de OpenSpout en el fixture de fórmula; se corrigió y el foco D1 pasó completo. Build Vite de 100 módulos, Pint de cambios y diff conformes.
- Chromium real 1366 y 390 px en LAB/MASTER-2027-D1 y escucha temporal 127.0.0.1:18126. Recorrido de Administración, corrección y descarga de incidencias, dos borradores de 3 y 2 unidades, reintento sin duplicado y frontera de Almacén HTTP 403. Auditoría final con 20 unidades físicas, 0 reservas, 0 movimientos y 0 trabajos en cola. Instancia temporal detenida. El navegador usó CSV y las pruebas automatizadas cubren XLSX.
- Guía añadida a Academia para Administración. D1 interpreta UNIDAD y PALÉ según el resolver vigente. La caja, el bulto y el detalle por lote/serie requieren ampliar el contrato del importador cuando corresponda a QA-001. Queda aceptación de hojas de oficina con formatos reales autorizados y el foco MySQL antes de integrar. La adaptación configurable de nombres de cabecera queda pendiente. El reconocimiento actual usa la plantilla y alias definidos.

DEC-001. Cotejar el HEAD de codex/master-2027-d1 con origin y conservar el trabajo de QA-001.

DEC-002. Continuar con el foco MySQL de D1 y regresiones relativas a pedidos, portal y Academia. El expediente se publica con el código en la rama D1. main, Forge y la instancia permanente se mantienen bajo coordinación de MASTER-2027.

## 29/12/2026 13:49 Madrid · Evidencia final y promoción

- CENTRAL-003C MySQL aislado, 86 pruebas y 1.015 aserciones. Incluye D1, portal clásico y autoservicio, Gestión de pedidos y Academia. Foco D1 SQLite, 5 pruebas y 83 aserciones. Regresión conjunta SQLite anterior al ensayo adicional de rollback, 85 pruebas y 1.004 aserciones.
- Se inyectó un fallo al crear el segundo pedido. Se verificaron cero pedidos, líneas y auditorías del lote tras el rollback. El reintento creó dos borradores y dos eventos. Repetir la correlación devolvió el mismo resultado. Sin reservas ni movimientos.
- La carrera MySQL de dos conexiones enfrentó oficina y portal con la misma referencia por cliente. Quedaron un borrador y un evento. El portal recibió el diagnóstico de duplicado. En la repetición concurrente de la misma correlación de oficina, ambos trabajadores obtuvieron el mismo ID y quedó un evento. Ambos escenarios conservaron las existencias. Registros locales LOGS/CENTRAL-003C/mysql/20261229-134742-focus-95bc3a089aac.txt para la carrera y el log de foco de la ejecución a36ea4133168. Motor de ensayo detenido y guarda liberada.
- La web acredita Administración y Superadmin por el nivel estándar. Las comprobaciones ejercitaron altas, vista previa, plantillas e informe con Administración, veto directo a Cliente y Almacén, aislamiento de catálogo y destinatario y denegación de un token de otro administrador. Chromium verificó Administración y Almacén. La agenda resuelve la dirección guardada en el cliente y la vuelve a consultar al confirmar. El borrador conserva esa dirección para su revisión en Pedidos.
- La fecha solicitada del archivo se conserva en las notas con formato validado e incidencia informativa. `requested_date` se asigna con la fecha de alta del circuito ordinario. La importación no adquiere un nivel de servicio ni una promesa de expedición. El pedido permanece en borrador hasta su envío ordinario.
- D1 no requiere migraciones. Puede revertirse el cambio de código conservando los borradores, sus referencias y el historial de auditoría. La inversión se verificó en un índice Git separado y recuperó el árbol de partida a9d5e366.

### Comprobación productiva de lectura tras una promoción autorizada

1. Cotejar SHA de GitHub main, su árbol validado y la activación del mismo SHA en Forge. Confirmar estado desplegado, worker activo y migraciones pendientes mediante los controles de lectura establecidos.
2. Verificar `/up`, `/login` y activos del build. En sesión autorizada de Administración, abrir Pedidos → Importar pedidos, comprobar plantillas CSV/XLSX y acceso a la guía de Academia. Abrir la ruta como invitado y comprobar la redirección al acceso. Acreditar el 403 de Almacén con su sesión autorizada cuando esté disponible.
3. Dejar las cargas, correcciones, descargas de incidencias y confirmación de pedidos para la instancia permanente con clientes ficticios. Cotejar registros de errores y anotar verificaciones productivas pendientes si la sesión autenticada no está disponible.

DEC-001. Cotejar el HEAD publicado de esta rama, la diferencia respecto a main y los resultados de Forge bajo coordinación de MASTER-2027.

DEC-002. Continuar con integración revisada de esta rama y repetición focal proporcional al árbol resultante. Conservar los límites de la primera entrega y volver a verificar permisos y operación en la instancia permanente tras actualizarla.

## D1 · Segundo incremento · 29/12/2026 Madrid

Dirección y Administración · Servidor_MONGE · rama codex/master-2027-d1-mapeo sobre bd2185e0. La integración y verificación del primer incremento continúan en otro árbol, a cargo de coordinación. Este punto contiene solo documentación.

Completar la asignación explícita de columnas de Excel y CSV con sugerencia automática, revisión de columnas sin asignar y revalidación antes de confirmar. Conservar límites de carga, controles de titularidad y recuperación transaccional. Evaluar un campo de fecha solicitada separado del alta ordinaria, sin introducir una promesa de expedición.

DEC-001. Cotejar equipo, Git, worktrees y última release desde Servidor_MONGE. Conservar los cambios de master-2027-d1.

DEC-002. Continuar en WORKTREES/master-2027-d1-mapeo. Primera acción exacta. Revisar OrderImportFile, OfficeOrderImportController y el formulario de previsualización para capturar las columnas de origen y aplicar un mapeo validado. Ejecutar pruebas de laboratorio en la ventana coordinada. Publicar controles en esta rama. La integración y el despliegue corresponden a coordinación del mandato.

### Mapeo · Candidata verificada en SQLite

- Las columnas con cabeceras inequívocas mantienen la previsualización automática. Para el resto se abre el selector con la posición de cada columna, la cantidad de valores y un ejemplo. Se asigna un campo por columna o se indica su exclusión. Las posiciones repetidas de Excel se distinguen aunque el título sea idéntico.
- El servidor conserva las filas y columnas de origen en la sesión de importación, vuelve a validar el mapeo y rota el token. Las filas con datos solo en columnas excluidas siguen visibles y bloquean la confirmación hasta su corrección. Reasignar exige confirmar la reposición de los valores de origen si ya hubo correcciones. Al confirmar se retira de la sesión la copia del archivo.
- Se conservan 2 MiB, 500 filas y 24 columnas. Se reconocen CSV UTF-8 con o sin BOM y XLSX de una hoja. Se rechazan datos fuera de la cabecera y fórmulas en campos de pedido. La guía de Academia incorpora el paso de asignación.
- Foco SQLite 7 pruebas y 140 aserciones. La primera pasada detectó un error de compilación Blade en el selector y se corrigió. Se probaron CSV con cabeceras libres, Excel con cabeceras duplicadas, exclusión, reintento, aislamiento y recuperación de filas. Candidato sin cambios de esquema.

DEC-001. Cotejar el HEAD de codex/master-2027-d1-mapeo y el primer incremento que coordinación desplegó. DEC-002. Continuar con fecha solicitada separada en un commit posterior y con la validación MySQL y de navegador coordinadas.

### Fecha solicitada · Segundo commit funcional

La migración 2026_12_29_140100 añade requested_delivery_date como DATE nullable al final de merchandise_requests. Los pedidos existentes conservan sus datos y las antiguas notas de D1. La importación nueva registra la fecha solicitada, la incluye en la auditoría y la muestra en edición y ficha. El campo requested_date sigue el alta ordinaria y la transición de borrador, y continúa siendo el campo de las consultas y prioridades existentes. El usuario elige el nivel de servicio al enviar el pedido.

SQLite aprobó el caso focal de fecha con 28 aserciones. Se acreditó que la fecha informativa sobrevive al envío, se conserva el nivel de servicio seleccionado, los pedidos históricos funcionan con la columna nula y el filtro de pendientes y la prioridad operativa conservan sus resultados. La prueba también acredita el rechazo de retirada de la columna cuando contiene fechas.

Chromium real acreditó una importación manual a 1366 y 390 px en LAB/MASTER-2027-D1-MAPEO. Se probó la asignación duplicada, su corrección y la exclusión explícita. El borrador de 3 uds conservó fecha operativa 29/12/2026 y entrega solicitada 05/01/2027. Auditoría final de 20 físicas y cero reservas, movimientos o cola. Servidor temporal detenido. Vite compiló 100 módulos.

La promoción debe aplicar la migración antes de activar el código. Para volver a la versión anterior se revierte el código y se conserva la columna con las fechas registradas. El foco MySQL conjunto se documentará en el siguiente control. La homologación productiva corresponde a coordinación.

DEC-001. Cotejar rama de mapeo y commit de fecha separado del primer incremento productivo. DEC-002. Registrar el foco MySQL y el estado de integración antes de promover. Verificar los dos campos de fecha con datos ficticios en la instancia permanente.

### Cierre de laboratorio del segundo incremento

Foco CENTRAL-003C MySQL completado con 91 pruebas y 1.210 aserciones. Cubrió importación de oficina, portal, Academia, pedidos y oleadas con la migración aplicada en un esquema ficticio. Registro local LOGS/CENTRAL-003C/mysql/20261229-140541-focus-e0b1f6951009.txt. Se detuvo el motor de ensayo y se liberó la guarda. La inversión del diff de código en un índice independiente recuperó el árbol e865f28e de bd2185e0.

Mapeo 92314eb4 y fecha 31355530 son commits separados en codex/master-2027-d1-mapeo. Se preservaron los cambios concurrentes de coordinación en el worktree master-2027-d1. Quedan la integración en el main vigente y la validación de la release en Forge y en la instancia permanente. La fecha informativa no se usa como fecha comprometida.

## Importar cajas desde oficina

El tipo CAJA usa la presentación exacta del catálogo y el lote del artículo para el cliente elegido. Si el mismo lote figura en varias ubicaciones, el código del hueco permite determinar la partida. Si hay varias partidas en el mismo hueco, se utiliza la selección directa del formulario de pedido. Para mercancía sin lote, se escribe NO LOTE.

La previsualización indica la conversión a unidades. El servidor vuelve a validar el archivo y la partida antes de guardar. Si el catálogo cambia entre la revisión y la confirmación, Administración debe comprobar la nueva equivalencia. El borrador conserva la presentación y la conversión que se revisaron. Las columnas de cajas se aplican al importador de oficina. El contrato de Excel del titular sigue usando los tipos UNIDAD y PALÉ.

Chrome en 1366 y 390 px verificó dos borradores de dos cajas de seis unidades en el lote ficticio L-2027. Se rechazó el lote ambiguo hasta introducir el hueco. Los dos borradores conservaron 12 unidades y el factor seis. La conciliación registró cero movimientos, reservas y trabajos en cola. SQLite focal 14 pruebas y 507 aserciones. La primera pasada detectó que la fábrica ajustaba automáticamente el titular de la partida al del artículo. La prueba pasó tras crear un artículo propio del segundo cliente con el mismo SKU.
