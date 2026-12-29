# MASTER-2027 · H1 · Cola operativa de Dirección

2026-12-29 14:12:45 +01:00 Madrid · Servidor_MONGE · Dirección y Administración.

DEC-001. GitHub main cotejado en c15d8e3698191608aa2c9c77a8982f9741c90eef. Rama codex/master-2027-h1 en WORKTREES/master-2027-h1. Los demás árboles quedan fuera de esta entrega.

DEC-002. Punto inicial. U13 y OM-017 ya calculan actividad histórica y tareas cerradas. Falta un saldo actual de tareas operativas con desglose y conciliación. Primera actuación concreta. Leer los estados vigentes de operational_tasks en ExecutiveOperations, conservar el ámbito de ExecutiveScope y enlazar el detalle paginado con los permisos de TaskAccess. Mostrar la misma población por cliente y nave en el panel y el CSV, con fecha de consulta en Madrid. En el siguiente control documentar fórmulas, exclusiones y pruebas. Sin código ni pruebas nuevas ejecutadas en este punto.

## Medición y validación

2026-12-29 14:20:35 +01:00 Madrid · Servidor_MONGE · codex/master-2027-h1.

La cola actual clasifica cada tarea de un cliente y una nave activos y compatibles en un solo estado.

| Estado mostrado | Evidencia en el motor |
| --- | --- |
| Sin asignar | Pendiente sin responsable |
| Asignadas | Pendiente con responsable |
| En curso | En curso |
| Pausadas | Pausada |
| Con incidencia | Incidencia activa |

La población excluye las tareas cerradas. Cliente y nave limitan la lectura. La ventana mensual sigue rigiendo los indicadores históricos y el corte de esta cola se toma al consultar, en hora de Madrid. La tarjeta suma sus cinco recuentos por ámbito. El detalle presenta 40 filas por página, empezando por la tarea más antigua, y usa los mismos filtros y clasificación. TaskAccess determina cuáles de esas fichas muestran enlace al expediente operativo. El CSV añade el corte actual, el total y los subtotales por cliente y nave.

En Chrome, la consulta ficticia de noviembre mostró 47 tareas abiertas en diciembre. 42 sin asignar, una asignada, una en curso, una pausada y dos con incidencia. Las dos naves aportaron 45 y 2, respectivamente. El CSV reprodujo esos importes de recuento y el detalle sin asignar mostró páginas de 40 y 2. El expediente autorizado devolvió HTTP 200 y el cliente ajeno devolvió 404. La comprobación a 1366 y 390 píxeles acreditó navegación y ajuste de ancho. La primera ejecución del guion esperaba texto exacto en una celda móvil que añade un rótulo. Se ajustó el selector del guion y se repitió la navegación. La base ficticia quedó con 49 tareas, cero eventos de tarea y cero movimientos. Las evidencias están en LAB/MASTER-2027-H1.

SQLite aprobó 7 pruebas y 157 aserciones entre cola actual, cuadro histórico y validación de costes. Vite compiló 100 módulos. Pint y revisión del diff conformes. La entrega carece de migraciones. Quedan la validación MySQL en la integración y la revisión de producción por el coordinador. Las demás cifras de H1 conservan sus expedientes y dependencias de fuente.

DEC-001. Cotejar main y Forge. DEC-002. Abrir la rama codex/master-2027-h1 y revisar el delta con el coordinador. Primera acción exacta. Ejecutar ExecutiveTaskQueueTest, ExecutiveDashboardTest y ExecutiveCostValidationTest en la candidata MySQL aislada y cotejar el CSV con el total por estado de la ficha de Dirección.
