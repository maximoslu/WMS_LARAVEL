# UBIKA-AUDIT · Backlog y propuestas para Dirección

La prioridad se refiere al próximo **encargo explícito**. No cambia el estado de ninguna de las 91 tareas.

| Orden | Propuesta y enlace a matriz | Dependencias | Criterios de aceptación |
| --- | --- | --- | --- |
| P1.01 | Equivalencia de saldos y validación de cantidades (02.03, 02.04, 03.02). | Guion A/B/C, aceptación Almacén, libro y permisos existentes. | Mismo artículo y ámbito antes/después, saldo conciliado en cada fase, rechazo de negativos/exceso, sin doble descuento, sin saltarse la confirmación. Fixtures de dos naves y dos clientes. |
| P1.02 | Acción «Siguiente tarea» con cola y recuperación (03.01–03.05). | Resolver perfiles permitidos, ámbito nominal, lector y dispositivos U15.4. | Una toma atómica entre dos terminales, una acción desde inicio, salida libera la cola, error retiene el contexto, reintento devuelve el mismo comprobante. Flujo a 320/390 sin desbordamiento en la acción principal. |
| P1.03 | Retirada de lote con prueba de origen y salidas (02.05–02.06). | Libro, lotes, política ante excepción FEFO, documentos vigentes y reversión. | Fechas contrapuestas distinguen FIFO/FEFO. La política de excepción queda explícita, con origen, lotes, cantidades y documentos conciliados. Exportación sobre los mismos filtros y sin destinatarios ajenos. |
| P1.04 | Capacidad acreditada y advertencias en el plano (04.01–04.04). | Medidas, familias, estado de acreditación y conciliación de ocupación. | Una cifra en su unidad y fecha, altura desconocida sin capacidad inventada, no sugerir mezcla prohibida, detectar destino obsoleto y preservar diseño/catalogación de otras naves. |
| P2.01 | Búsqueda, favoritos y aviso accionable por papel (01.01–01.04). | Benchmark 02, telemetría autorizada o banco común de tareas, mismas dimensiones y datos. | Visibilidad del corte, incidencias y cinco filas en 1366/1920, volver con filtros, acciones de teclado, preferencias individuales, cero accesos nuevos. |
| P2.02 | Portal por fases y documentación (05.01–05.05). | Permisos clásicos, piloto por cliente, aceptación titular y equipo. | Llegar a pedido, stock o documento en dos acciones desde inicio, exportación y consulta con mismo scope, confirmación Excel auditable, sin romper las 62 rutas clásicas acreditadas. |
| P2.03 | Indicadores de turno y salud de datos (06.01–06.02). | Fuentes de despacho, costes acreditados para lo económico y glosario de corte. | SLA y unidades/operario reproducibles desde la fuente, desglose por nave/cliente, evidencia de si incluye pausas, comparar CSV con reporte en el mismo cierre. |
| P3.01 | Sincronización incremental e intercambio neutral (07.01–07.04). | Contrato estable, aplicaciones consumidoras autorizadas y permiso expreso de piloto. | Reproceso idempotente, límites por cliente, diferencias conciliadas, reintento sin duplicar, sin dependencia de agencia externa. |
| Aplazada | Prefacturación y simulación reproducible (06.03). | Dirección define tarifa, unidad, corte, redondeo, exclusiones y enlace Factusol. | Reproducir conceptos desde operaciones verificadas, prueba de un palé·día adicional y reapertura sin duplicar. Factusol sigue emitiendo. |
| Estratégica | Transporte propio/recogida y Monge (08.01–08.03). | Matriz de modos actual, decisiones de Monge 2027, integración 2028 y DECA. | Separar preparado, cargado, expedido y entregado, dos viajes por pedido sin tocar históricos, recuperación documentada. |
| Fuera / sustituida | Usos avanzados de devolución y conectores de agencia (08.04–08.05). | Decisiones vigentes de Dirección. | Mantener Entradas desde cliente y el circuito documental. El resultado de la auditoría no reactiva esas tareas. |

## Encargos autónomos propuestos tras la segunda fase

1. **P1 · Saldos y estados.** Fijar primero la secuencia stock–tarea–expedición y conservar el P0 7+3. Dependencias: libro, reservas y documentos vigentes. Aceptación: estado y saldo por fase, doble ejecución inocua, primer albarán intacto e importes DECA sin duplicar.
2. **P1 · Siguiente tarea y confirmación física.** Pequeño piloto precedido de validación de ámbito, reinicio y lector. Aceptación: nave de tarea y origen visibles y congruentes, una adquisición atómica, y recuperación por recibo tras perder respuesta.
3. **P1 · Ubicar y trazar.** Contrastar técnicas, guardar geometría por revisión e integrar capacidades acreditadas. Aceptación: lote elegido con explicación, alerta o autorización según regla, traslado delta cero y origen/salida/reingreso recuperables.
4. **P2 · Importación oficina/portal.** Guardar una importación validada por pedido, con edición previa y referencias recuperables. Aceptación: las cifras de calle/CP nunca se convierten en cantidades, duplicado explícito, errores por fila, confirmación atómica por alcance y reintento sin otro pedido.
5. **P2 · Métricas de Dirección y comparación de recorridos.** Glosario de universos, series, exclusiones y aperturas de portal. Aceptación: tres repeticiones por tarea, mismo equipo/resolución/datos, historial y cálculo en corte reproducible. Utilizar como evidencia separada métricas simuladas y realmente registradas.
6. **P3 · Intercambio incremental.** Sólo tras aprobar el contrato por cliente y los consumidores. Aceptación: página truncada con dos pedidos de misma marca, reanudación, deduplicación y eventos atrasados sin huecos. Sin activar integración o emitir facturas.

## Secuencia consolidada AUD-03

Empezar por A1: proteger el contrato de libro, reserva y salida parcial 7+3. En paralelo, E1 prepara fundamentos y un piloto visual con propietario único de CSS, y F1 prepara ayuda por rol y recetas sobre pantallas estables. Una nueva toma PDA y una práctica transaccional dependen de la conciliación y de un laboratorio compatible. El criterio visual incluye foco, área útil y ausencia de recortes, con comparación en resolución idéntica. La línea de integración espera un contrato de cursor, ámbitos y recuperación precisos. [Plan A–J y encargos independientes](MAXIMO_WMS_PLAN_EVOLUCION_PROPUESTA.md).

## Propuesta de actualización del maestro

Añadir enlaces como evidencia comparativa a U01/U02 para navegación y hábitos, U03/U07 para saldo y trazabilidad, U04/U05/U06/U11 para tarea y progresión física, U05/U12/U13 para ocupación y límites, U08 para piloto, U10 para interoperabilidad y U15 para aceptación. Mantener el cómputo **29/79** y **29/91**. Mantener intactas las exclusiones U07.4–6/U08.3, U10.4, U06.5 y U09.1–6 conforme a su motivación en el maestro vigente.

Propuesta de futuras líneas independientes: **Almacén** (P1.01–P1.03, un solo propietario del circuito físico); **Ingeniería de ubicaciones** (P1.04, exclusivo sobre diseñador); **Oficina/Portal** (P2.01–P2.02), **Dirección e integración** (P2.03 y P3.01, contratos comunes). Las dependencias compartidas de saldo, autenticación, riesgo y compatibilidad pasan revisión del maestro antes de integrar.
