# MAXIMO WMS Mobile · seguimiento de Atención

31/12/2026 · 06:12 Madrid · Infraestructura Mobile · Servidor_MONGE. Rama `codex/mobile-fase3/portal-case-reading` en `WORKTREES/mobile-fase3-portal-case-reading-backend`, sobre `9dddb4c829842201ed42db12fbab41a8ca811d28`.

La entrega .52 añade el listado y el hilo de los casos generales de Atención del cliente. El alcance se comprueba por la cuenta titular o delegada con `cases`, el cliente activo y el autoservicio general o piloto de WMS. La escucha Mobile se habilita con `WMS_MOBILE_LAB_PORTAL_CASES_READ` en el recinto agrupado.

Pruebas previstas en SQLite en memoria con usuarios, casos y mensajes ficticios. El trabajo queda local hasta la integración autorizada.

El contrato `1.8.0-lab.63` incorpora `GET /portal/incident-cases` y `GET /portal/incident-cases/{case}`. La capacidad `portal.incident-cases.read` declara el cliente exacto. Los casos se ordenan por actualización e ID descendentes, y los mensajes por ID ascendente. La proyección de mensajes contiene texto, fecha, origen cliente o personal, y presencia registrada de adjunto. Los casos vinculados a devoluciones siguen disponibles mediante el circuito Web vigente.

La validación local incluyó importación y generación canónicas Swagger, Hey API y Ajv, y foco SQLite de 16 pruebas y 387 aserciones. Se acreditaron el límite y el orden de ambas páginas, titular y delegada con `cases`, revocación del permiso, piloto, cliente ajeno y cero cambios persistentes. Se repitieron también las regresiones Web de piloto, cierre del autoservicio, devoluciones y la apertura Mobile de incidencias.
