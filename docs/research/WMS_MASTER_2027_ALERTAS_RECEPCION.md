
# MASTER-2027 · Bloque 9 · Alertas internas de recepción

## Inicio · 29/12/2026 Madrid

Dirección y Almacén · Servidor_MONGE · rama codex/master-2027-alertas sobre b85ee3ab. El módulo de stock conserva sus reglas y destinatarios configurados. H1 continúa en su propio árbol. Este corte se limita a avisos de recepción con fecha informada ya vencida o de hoy y unidades aún pendientes.

La bandeja conservará el ámbito vigente de cada aviso y un registro por aviso, con motivo, prioridad, fecha, área de Recepción, enlace de origen y auditoría de transiciones. Reconocer significa que el equipo ha revisado el aviso. La resolución requiere que desaparezca la condición del aviso y puede comprobarse a demanda desde la bandeja. La evaluación programada genera registros internos y no envía comunicaciones.

DEC-001. Cotejar equipo, Git y Forge desde Servidor_MONGE. Conservar los worktrees de masivas, H1, picking, cajas y reposición.

DEC-002. Continuar en WORKTREES/master-2027-alertas. Primera acción exacta. Reutilizar el cálculo de remanente de InboundNotices y sus permisos por cliente y nave. Implementar evaluación idempotente, historial y bandeja separada de H1. Coordinar las pruebas de base de datos. Puntos de control en la rama. La integración y el despliegue corresponden a coordinación del mandato.
