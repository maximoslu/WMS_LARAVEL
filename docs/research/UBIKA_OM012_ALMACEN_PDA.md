# OM-012 · Almacén guiado y PDA

## Punto de control inicial · 20/12/2026, 11:29 Madrid

Administración / Almacén · TRABAJO. La rama `codex/ubika-om012-almacen-pda` parte exactamente de `3947f5f9af1fa2987ab704124aa622ecd39179d4`. `origin/main` estaba en `f18d2c585c1badbc84b8633d50441fb182f8dcca` en la apertura. Forge 86290232 procede del acta OM-009. El Hilo Maestro gestiona el cotejo y la promoción OM-010. El checkout principal en `39d4212` conserva seis cambios seguidos ajenos. CASA queda sin acceso desde TRABAJO.

El Benchmark 02 distingue PDA y adopción física (16), confirmación idempotente (17), picking y faltantes (18), packing y expedición (19–20), oleadas y reposición (21–23), cross-docking (24), recuentos, trazabilidad y devoluciones (27–29). Se reutilizan las pruebas y puertas existentes. El primer cotejo identifica señales de lectura contradictorias en la UI de recepción y rechazo ambiguo cuando el escáner repite una etiqueta. Se comprobarán con Chrome antes de modificar el código. Aprobación de usuarios, dispositivos, Wi-Fi, etiquetas, ubicaciones físicas y operación real siguen siendo condiciones del piloto.

**Estado.** Documento inicial. Worktree separado, dependencias copiadas desde la candidata OM-010 con los locks cotejados. Laboratorio previsto en loopback 33832/19532, sin producción ni datos reales. Pendiente acreditar y corregir lectura, comprobar el circuito, ejecutar la validación focal y general, y publicar las capturas con la matriz de siete resoluciones.

**Continuidad.** DEC-001, verificar origen y preservar los pendientes del checkout. DEC-002, recuperar este punto y mantener evidencia por resultado. La primera acción es ensayar una lectura de artículo ajeno y una repetición de serie en la recepción PDA ficticia.
