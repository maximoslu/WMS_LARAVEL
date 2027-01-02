# INC-010 · Operarios de almacén

2027-01-02T11:27:21.8470758+01:00 · Servidor_MONGE · Dirección, Administración y Almacén.

DEC-001. Main central, GitHub y 18102 coinciden en aefec59c. Forge de relevo 87312438. Clon histórico 721ffe52 preservado. Rama codex/inc-010 en WORKTREES/inc-010.

DEC-002. Punto inicial. Revisar autenticación, permisos operativos por nave, auditoría y gestión de operarios. Validar con usuarios y mercancía ficticios antes de publicar.

## Contrato de integración

Se reutiliza el rol de Almacén. Las cuentas gestionadas tienen un nombre de usuario individual. Las cuentas anteriores mantienen su vía de acceso. El alta, la edición, los cambios de estado y el restablecimiento pertenecen al módulo de Operarios. Los accesos anteriores de gestión no modifican estas cuentas.

La asignación de naves se registra en `warehouse_operator`. Los datos de mercancía y las tareas se limitan a pares cliente–nave explícitos en `operational_task_scopes`. Una nave exclusiva concede su cliente propietario activo. Una nave compartida requiere elegir los clientes autorizados.

02/01/2027 · El catálogo operativo y su interfaz están implementados. Se confirmó Forge 87312438 en la base `aefec59c`; el recinto 18102 sirve esa misma revisión. Acceso, ámbito y actividad avanzan en worktrees separados. Primera acción exacta: integrar los tres componentes y comprobar los permisos y las sesiones con datos ficticios antes de iniciar la validación completa.
