# MAXIMO WMS Mobile · seguimiento de Atención

31/12/2026 · 06:12 Madrid · Infraestructura Mobile · Servidor_MONGE. Rama `codex/mobile-fase3/portal-case-reading` en `WORKTREES/mobile-fase3-portal-case-reading-backend`, sobre `9dddb4c829842201ed42db12fbab41a8ca811d28`.

La entrega .52 añade el listado y el hilo de los casos generales de Atención del cliente. El alcance se comprueba por la cuenta titular o delegada con `cases`, el cliente activo y el autoservicio general o piloto de WMS. La escucha Mobile se habilita con `WMS_MOBILE_LAB_PORTAL_CASES_READ` en el recinto agrupado.

Pruebas previstas en SQLite en memoria con usuarios, casos y mensajes ficticios. El trabajo queda local hasta la integración autorizada.

El contrato `1.8.0-lab.63` incorpora `GET /portal/incident-cases` y `GET /portal/incident-cases/{case}`. La capacidad `portal.incident-cases.read` declara el cliente exacto. Los casos se ordenan por actualización e ID descendentes, y los mensajes por ID ascendente. La proyección de mensajes contiene texto, fecha, origen cliente o personal, y presencia registrada de adjunto. Los casos vinculados a devoluciones siguen disponibles mediante el circuito Web vigente.

La validación local incluyó importación y generación canónicas Swagger, Hey API y Ajv, y foco SQLite de 16 pruebas y 387 aserciones. Se acreditaron el límite y el orden de ambas páginas, titular y delegada con `cases`, revocación del permiso, piloto, cliente ajeno y cero cambios persistentes. Se repitieron también las regresiones Web de piloto, cierre del autoservicio, devoluciones y la apertura Mobile de incidencias.

## Cohorte de lectura .52

El opt-in autónomo `-PortalIncidentCaseRead` prepara tres casos generales en dos empresas piloto y un cuarto caso vinculado a una devolución canónica sin mercancía. No utiliza los datos de Agenda y recuentos. El caso principal tiene un mensaje del cliente y una respuesta posterior de Administración con un PDF sintético privado. El titular y su delegada con `cases` pueden leer los dos casos generales de su empresa y el hilo en orden. La delegada sin ese permiso recibe 403. El titular de la otra empresa conserva su propio caso y recibe 404 al consultar el principal. El caso vinculado a la devolución tampoco aparece en el listado ni se abre por ID.

El callback `test-portal-incident-case-read-consumer.ps1` recibe el manifiesto `MAXIMO_LAB_PORTAL_INCIDENT_CASE_READ_*`. El nombre del PDF funciona como control de ausencia en el consumidor. WMS devuelve el indicador `hasAttachment`. El auditor comprueba los datos del caso y su hilo, el PDF almacenado, los permisos, la devolución, el inventario y los avisos. Entre las cuentas sintéticas, la comparación de auditoría admite los eventos normales de inicio, renovación y cierre de sesión. El archivado baja dos clientes, cuatro cuentas y un ámbito. Se preservan los casos y el PDF privado para su custodia.

El foco con la cohorte y las regresiones de lectura y alta aprobaron 11 pruebas y 280 aserciones en SQLite. El lanzador se comprueba con `-Mode Plan` y el callback Firefox. La prueba HTTPS/MySQL queda para la ventana coordinada.

## Respuesta a un caso general de Atención

Servidor_MONGE · Portal de clientes · Rama `codex/mobile-fase3/portal-case-reply`, base .51 `1e4e95d9`, cohorte .52 `743abdd4` y producto .53 `59dcb171`. DEC-001 y DEC-002. Continuar en este árbol separado con una cohorte sintética.

OpenAPI 1.8.0-lab.64, 201 operaciones, pin `abb3dcb5`, SHA-256 `2c34661eeb2c14bb2d1e09a8caf888bdc485915be830ef163009f1da35e772a8`. El opt-in `WMS_MOBILE_LAB_PORTAL_CASE_REPLY` anuncia `portal.incident-cases.reply` para el cliente de la cuenta titular o delegada con `cases`. Web y Mobile comparten la escritura cliente y la actualización de la fecha del caso. Mobile registra texto en casos generales abiertos o en atención. El acuse conserva la vinculación a mensaje, caso, autor y cliente en una tabla aditiva de LAB para expedientes sin nave. El texto se almacena en el hilo de WMS.

Foco SQLite en memoria con 2 pruebas y 94 aserciones. Tras integrar la cohorte .52 en `c37be99f`, la regresión del Portal, lectura, apertura Mobile y perímetro obtuvo 37 pruebas y 784 aserciones. Plan .52 aceptó el callback y mantuvo la migración de respuestas reservada para su propio opt-in. Se acreditan el acuse recuperable tras resolver el caso, el alcance por autor, cliente y permiso, los límites del texto, la reversión de la respuesta si falla el acuse y la conservación del estado. Se verificaron también los adjuntos de cliente en Web y el aviso del personal de Web.

El opt-in autónomo `-PortalCaseReply` reutiliza la cohorte .52 con el caso secundario Resuelto de control. La delegada autorizada es la única escritora en Firefox. Desde otra sesión obtiene el mismo acuse, y el titular de la empresa puede consultar la respuesta y recibe 404 al pedir ese acuse. Los controles incluyen otra empresa, un caso ligado a devolución y una delegada sin permiso. El callback `test-portal-case-reply-consumer.ps1` recibe los datos sintéticos en `MAXIMO_LAB_PORTAL_CASE_REPLY_*`.

La auditoría concilia exactamente un texto nuevo asociado a su autora y un acuse con la clave original. La fecha del caso avanza tras el nuevo mensaje. El estado, la asignación del caso, el resto del hilo, el PDF privado, el control Resuelto, el inventario y los avisos se conservan. La migración aditiva de acuses de respuesta se selecciona únicamente en `-PortalCaseReply` y exige el esquema identificado del laboratorio o SQLite en memoria para pruebas. La regresión de la cohorte, lectura, alta y respuesta pasó 14 pruebas y 417 aserciones en SQLite. El paso pendiente es la ventana HTTPS/MySQL.

## Cohorte de descarga de adjuntos .54

Servidor_MONGE · Portal de clientes · Rama `codex/mobile-fase3/portal-case-attachment-read-fixture`, producto .54 `cda61af4`, cohorte .53 `43ab2caa` y pin .65 `72085497`. DEC-001 y DEC-002.

El opt-in autónomo `-PortalIncidentCaseAttachmentRead` habilita los lectores de casos y adjuntos en el piloto sintético. Reutiliza el PDF privado de 606 bytes de la cohorte .52. El titular y su delegada con `cases` descargan los mismos bytes bajo el nombre genérico `adjunto.pdf`. Una delegada sin `cases` recibe 403. El titular de la otra empresa, el caso ligado a devolución y el uso del ID del adjunto en otro caso reciben 404.

El callback `test-portal-incident-case-attachment-read-consumer.ps1` recibe el ID, tamaño, SHA-256 y cuentas de contraste en `MAXIMO_LAB_PORTAL_INCIDENT_CASE_ATTACHMENT_READ_*`. El auditor del recinto compara en lectura sola la huella de los casos, mensajes, adjunto, acuses, inventario, avisos y cola dedicada. El cierre archiva dos empresas, desactiva cuatro cuentas y un ámbito y revoca las sesiones de la cohorte. El PDF se conserva en custodia privada.

La regresión aislada de Atención, piloto y perímetro obtuvo 36 pruebas y 809 aserciones en SQLite en memoria. El plan del lanzador pasó con el callback Firefox, sin nuevas migraciones para la descarga, y rechazó mezclarla con la respuesta de Atención. La ejecución HTTPS/MySQL queda para la ventana coordinada.

## Cohorte de lectura por Administración .55

El opt-in autónomo `-AdminCaseRead` acredita a Administración para un solo cliente a través de una pareja cliente y nave activa. Un segundo supervisor sintético carece de ámbito. El control de empresa ajena tiene su propio caso general, y el de devolución pertenece al cliente acreditado. El titular y un operario de Almacén sirven como controles de rol. La consulta del cliente o caso fuera de ámbito devuelve 404, y el acceso de titular y Almacén devuelve 403.

El hilo paginado devuelve texto, momento y origen de cada aporte. El PDF previo se conserva en disco privado y el contrato omite todos sus metadatos. `test-admin-case-read-consumer.ps1` recibe los datos de casos y los cuatro actores con prefijo `MAXIMO_LAB_ADMIN_CASE_READ_`. El auditor coteja el PDF, casos, devoluciones, permisos, avisos e inventario, y retira dos clientes, seis cuentas y el único ámbito sintético. Se conserva la cuenta operativa de Almacén usada para el control de rol.

SQLite aprobó 15 pruebas y 576 aserciones al reunir la cohorte, el lector de Administración y las regresiones de lectura, adjuntos y respuesta. `-Mode Plan` verificó el callback y la selección sin migraciones nuevas. La ventana HTTPS/MySQL queda pendiente de coordinación.

## Respuesta de Administración .56

Servidor_MONGE · Administración · Rama `codex/mobile-fase3/admin-case-staff-reply`, base .55 `e2b558f1`. DEC-001 y DEC-002. Contrato .67 de 207 operaciones, pin `d086c20c`.

El opt-in `WMS_MOBILE_LAB_ADMIN_PORTAL_CASE_REPLY` anuncia `administration.incident-cases.reply` para los clientes acreditados en la lectura de Administración. Responder admite cambiar el estado o asignar el caso a la persona que escribe. Web y Mobile comparten la escritura, el cambio de estado y el aviso interno `PortalUpdate` a la cuenta que abrió el caso cuando cumple las reglas de WMS. El aviso usa el canal database y contiene el asunto ya existente y el enlace, sin copiar el texto de la respuesta.

La respuesta, los cambios del caso, el aviso interno y el acuse se guardan en la misma transacción. El acuse conserva el resultado original y exige la misma persona con acceso vigente. Su tabla aditiva de LAB distingue esta operación de la respuesta del titular y no guarda el texto privado.

El foco de respuesta de Administración pasó con 3 pruebas y 118 aserciones. La regresión Web, Atención Mobile y perímetro obtuvo 43 pruebas y 1128 aserciones en SQLite en memoria. Pasaron Pint y la importación y generación canónicas Swagger, Hey API y Ajv del pin .67. Se verificaron la recuperación en otra sesión tras cambios posteriores en Web, los conflictos de clave, la retirada del ámbito y la reversión de mensaje, estado y aviso cuando falla el acuse. La cohorte coordinada seleccionará la migración `2026_12_31_041000_create_mobile_admin_portal_case_reply_receipts.php`; queda pendiente verificar el recorrido HTTPS/MySQL.

El opt-in autónomo `-AdminCaseReply` usa `test-admin-case-reply-consumer.ps1` y los datos `MAXIMO_LAB_ADMIN_CASE_REPLY_*`. El expediente principal comienza Abierto y sin responsable. Tras el único POST pasa a En atención y queda asignado a la misma persona de Administración que escribió. Otra sesión del autor recupera el acuse. La titular que abrió el expediente consulta la respuesta y es la única receptora de un aviso interno `PortalUpdate` en la base de datos. El control Resuelto permanece disponible para consulta.

El auditor enlaza un mensaje del personal, el estado, la asignación y el acuse. Coteja exactamente un aviso no leído con destinatario, tipo, asunto y enlace relativo y comprueba que la cola de la cohorte y las entregas externas sigan vacías. Los mensajes anteriores, el PDF privado, el expediente de devolución, el caso ajeno y el inventario se conservan. La regresión de la cohorte y de los circuitos de Atención pasó 14 pruebas y 593 aserciones en SQLite. El plan de lectura de Administración mantiene fuera la migración de escritura .56.

## Marcado de avisos personales .57

El opt-in autónomo `-PortalCaseNoticeRead` usa el callback `test-portal-case-notices-consumer.ps1` y el prefijo `MAXIMO_LAB_PORTAL_CASE_NOTICES_`. WMS registra un `PortalUpdate` para el caso general de la titular y cuatro avisos de contraste. La delegada autorizada y la titular de otra empresa tienen un aviso propio. Los otros dos están dirigidos a la titular del caso principal y apuntan a un caso vinculado a devolución o a una ruta no canónica. Esos avisos no entran en su lista de Atención. La cuenta delegada sin permiso recibe 403.

La titular marca su aviso y repite el POST en la misma sesión. WMS exige un objeto JSON vacío y devuelve la primera fecha de lectura. El aviso deja de aparecer en Pendientes y sigue disponible en la lista general. La auditoría concilia únicamente `read_at` y `updated_at` de esa fila. Conserva los demás avisos, casos, hilos, PDF, permisos, inventario y cola. La regresión con la cohorte y los focos de avisos y de respuesta de Administración pasó 11 pruebas y 481 aserciones en SQLite. La prueba HTTPS/MySQL queda para la ventana coordinada.

## Apertura de casos generales .59

Servidor_MONGE · Portal de clientes · Rama `codex/mobile-fase3/portal-general-case-opening`, base .58 `47226a4a`. DEC-001 y DEC-002. Contrato .70 de 214 operaciones, pin `d51d3590`.

El opt-in `WMS_MOBILE_LAB_PORTAL_CASE_OPENING` anuncia `portal.incident-cases.open` para el cliente vigente de la cuenta titular o delegada con `cases`. Web y Mobile comparten la apertura de incidencias, solicitudes de servicio y consultas en estado Abierto con un primer mensaje. La solicitud declara el cliente exacto y el Backend vuelve a cotejarlo con la cuenta y el expediente de autoservicio vigentes.

El acuse acredita el estado inicial y la categoría y se recupera exclusivamente con la cuenta creadora y su permiso vigente. La apertura de casos generales y la apertura específica de incidencias mantienen sus contratos y acuses independientes. La operación guarda el caso, el mensaje, el evento de auditoría sin texto privado y el acuse en la misma transacción. La apertura canónica carece de aviso al crear el expediente.

El foco SQLite aprobó 4 pruebas y 149 aserciones. Se acreditaron los límites Unicode, la recuperación en otra sesión, la pérdida de permiso, la reasignación de cliente, el rollback completo y cero avisos y efectos de inventario. Pint y la generación canónica Swagger, Hey API y Ajv del pin .70 pasaron. Siguiente paso preparar la cohorte sintética con `2026_12_31_043000_create_mobile_portal_case_opening_receipts.php`.

La regresión aislada de Atención Web y Mobile, el piloto del portal y el perímetro obtuvo 61 pruebas y 1606 aserciones. El recorrido HTTPS/MySQL queda para la cohorte coordinada.

El opt-in autónomo `-PortalCaseOpening` usa el callback `test-portal-case-opening-consumer.ps1` y los datos `MAXIMO_LAB_PORTAL_CASE_OPENING_*`. Una delegada con `cases` crea exactamente una solicitud de servicio y un primer mensaje. La titular de la misma empresa puede releer el hilo y recibe 404 para el acuse de otra persona. El control de empresa ajena recibe 404 y la delegada sin permiso recibe 403. La autora recupera el acuse original desde otra sesión.

El auditor enlaza caso, aportación inicial, acuse y evento `mobile_portal_case_opened` con el actor y cliente exactos. Conserva los casos previos, el PDF privado, el inventario y los avisos. La regresión con cohorte, alta, marcado de avisos y cierre documental pasó 16 pruebas y 648 aserciones en SQLite. El plan de .59 selecciona su migración de acuses de LAB y el plan de .58 la mantiene fuera. La prueba HTTPS/MySQL queda en manos de la ventana coordinada.
