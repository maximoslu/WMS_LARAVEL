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

Foco SQLite en memoria con 2 pruebas y 94 aserciones. Se acreditan el acuse recuperable tras resolver el caso, el alcance por autor, cliente y permiso, los límites del texto, la reversión de la respuesta si falla el acuse y la conservación del estado. Se verificaron también los adjuntos de cliente en Web y el aviso staff de Web. La primera acción siguiente es conciliar una respuesta Mobile y un acuse con el PDF y el resto del caso intactos en la ventana HTTPS/MySQL.

## Respuesta de Administración .56

Servidor_MONGE · Administración · Rama `codex/mobile-fase3/admin-case-staff-reply`, base .55 `d3739698`. DEC-001 y DEC-002. Fijar primero el contrato de respuesta y acuse recuperable. Reutilizar la rama de Administración de WMS Web y su canal database, con alcance vivo de lectura por cliente y habilitación expresa de laboratorio. Continuar con pruebas SQLite aisladas de estado, asignación, aviso y reversión.
