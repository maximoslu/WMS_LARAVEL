# MOB-09 · Bandeja de avisos de recepción

## Alcance

Continuación del Backend de laboratorio desde c1e5c518. Rama local codex/mobile-fase3/inbound-inbox con contrato propuesto 1.7.0-lab.1. El lote vive en un worktree independiente de la candidata 0.4.0 LABORATORIO. La fuente es la evaluación real de avisos de recepción del WMS. La app consulta alertas activas que corresponden al ámbito vigente de su identidad y registra la lectura por cuenta.

Los tres endpoints requieren la sesión Mobile y la capacidad notifications.inbound. La referencia de apertura cifra una identidad ligada al actor y a una generación de aviso. El ID público estable de esa generación sirve para conciliar repeticiones. La reapertura o un cambio de fecha o prioridad usa la nueva generación que indica la auditoría WMS. Un cambio simple de unidades pendientes no reabre una lectura. El servidor revalida el ámbito al listar, abrir o marcar leído. El estado de revisión global de Almacén y Administración conserva sus reglas y se gobierna desde el circuito existente.

## Registro, preferencias y entrega

La asociación de usuario, plataforma e instalación ya existe en las sesiones Mobile. Una fase posterior puede vincular el registro de entrega a la familia autenticada y a su baja o sustitución. Pendientes el consentimiento, la semántica de preferencias por canal, el plazo de conservación y la gestión de instalaciones compartidas. Las claves de APNs/FCM, la aceptación contractual y las pruebas físicas se reservan al piloto autorizado.

La bandeja funciona por consulta. Un futuro adaptador externo solo debe transportar una referencia opaca y la categoría necesaria para abrir la app. Cada apertura consultará el detalle autenticado. La deduplicación del transporte requerirá una clave por destinatario, instalación y generación. Para pruebas de integración pueden simularse entrega repetida, baja de instalación, fallo transitorio y cancelación sin enviar al exterior. Laravel Notification::fake acredita que el circuito de consulta y lectura no efectúa entregas.

## Continuidad

DEC-001. Conservar el WMS operativo y el recinto persistente durante la preparación del incremento. DEC-002. Registrar resultados y commits de las pruebas SQLite antes de transferir el paquete. Primera acción exacta. Verificar el contrato posterior y ejecutar la migración y el recorrido HTTPS sobre la rama integrada cuando exista una ventana autorizada. Mantener el proveedor externo pendiente.

## Validación del corte local

Código 74f54111 sobre c1e5c518. PHP lint, Pint, Actionlint y diff conformes. Swagger Parser y AJV verificaron 42 esquemas y 32 operaciones en el contrato 1.7.0-lab.1. El foco SQLite efímero aprobó 17 pruebas y 181 aserciones. Los tres casos nuevos verificaron la identidad estable por generación, la persistencia idempotente por actor, el aislamiento de cuentas y perfiles, el cambio de alcance durante la sesión y la invalidación de referencias antiguas al cambiar de prioridad, resolver o reabrir el aviso. La reapertura en el mismo segundo acreditó una generación nueva. La prueba de proveedor simulado registró cero entregas intentadas y el WMS conservó el reconocimiento sin cambios.

En ese corte quedaron pendientes la integración HTTPS/MySQL, el consumidor y las opciones de registro y preferencias. La migración solo se ejecutó en SQLite en memoria. El contrato propuesto quedó separado de la candidata 0.4.0 LABORATORIO.

## Preferencia LAB por sesión e instalación

El contrato `1.8.0-lab.21` incorpora `GET` y `POST /api/mobile/v1/notifications/inbound/preferences` bajo la capacidad `notifications.inbound.preferences`. El POST solo acepta un booleano `consent`. La respuesta indica modo de laboratorio, decisión de la cuenta y aptitud en su ámbito vigente. La bandeja sigue usando sus rutas y permisos existentes.

Solo se añade un booleano a la fila de sesión que ya acredita cuenta e instalación. Parte desactivado, se conserva durante la rotación de credenciales, y una sesión nueva requiere consentimiento propio. El cierre, la revocación desde otra instalación, el vencimiento y el reemplazo de la sesión dejan sin vigencia su preferencia. Con una sesión vigente, una cuenta que pierde el ámbito puede retirar el consentimiento guardado. La prueba local deja el transporte sin destinatarios, credenciales ni cola. El diseño de destinatarios, instalaciones compartidas y deduplicación de entrega sigue abierto.

El lanzador agrupado aplica la migración aditiva y habilita el ajuste solo con `-InboundAlertPreferences`. Primero se puede verificar la lista de migraciones con `-Mode Plan`. Este incremento se verificó con SQLite en memoria. La validación HTTPS/MySQL queda para una ventana autorizada.

El foco de preferencias, bandeja, sesiones y frontera LAB pasó 19 pruebas con 252 aserciones. Los dobles de notificación y cola registraron cero intentos. Swagger Parser y AJV validaron 86 operaciones y 113 esquemas del contrato.
