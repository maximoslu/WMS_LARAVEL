
# MASTER-2027 · Bloque 14 · Informe de servicios ejecutados

## Inicio · 29/12/2026 Madrid

Dirección y Administración · Servidor_MONGE · rama codex/master-2027-servicios sobre 550790eb. Factusol sigue como emisor fiscal. El alcance de este corte es un informe operativo de lectura por cliente y mes, separado del circuito económico.

Se reutilizará BillingSources para recepciones, almacenaje materializado, picking entregado, packing entregado y expediciones. El resumen mostrará cantidades por tipo y unidad de servicio. El CSV conservará la fecha, la referencia visible y la identidad de la fuente por medida, mediante la exportación segura de OperationalTable. Las medidas de pallets y bultos se cargarán agrupadas para evitar una consulta por cada documento o línea sin cambiar sus reglas.

DEC-001. Cotejar equipo, Git, worktrees y última release desde Servidor_MONGE. Conservar los trabajos de masivas, alertas, H1 y los demás bloques.

DEC-002. Continuar en WORKTREES/master-2027-servicios. Primera acción exacta. Implementar agrupación de fuentes, puerta de Administración y pantalla de consulta. Verificar conciliación con las operaciones, aislamiento de cliente y conteo de consultas. Coordinar las pruebas MySQL y publicar controles en esta rama. La integración y el despliegue corresponden a coordinación del mandato.
