# UBIKA-AUDIT · Auditoría funcional y técnica para MAXIMO WMS

24/12/2026 · Dirección / Administración · TRABAJO. Corte de investigación del entorno de demostración, con una segunda ronda operativa delimitada. El proveedor comunicó acceso hasta el 23/03/2027.

## UBIKA-AUDIT-03 · Cierre y propuesta de evolución

El corte final aporta **55 funciones, 46 con al menos un caso probado, 6 pendientes, 2 bloqueadas y 1 fuera del ensayo**, con 46 evidencias y 15 fichas agrupadas. La geometría de Ubika se midió en Chrome y los componentes de MAXIMO en el árbol `721ffe5`, con referencias visuales previas. En el caso de Pedidos el listado mostró 4 filas completas a 1366 y 11 a 1920, pero ninguna al inicio a 390. En el caso de la PDA, la acción siguiente quedó visible entre 320 y 430. El formulario Nuevo pedido abrió con foco en el cuerpo y Escape no cerró en la prueba. En MAXIMO las causas verificadas de divergencia incluyen reglas de ancho de shell por módulo, escalas locales de tabla y foco dependiente de la especificidad.

- [Cierre ejecutivo y primera acción](UBIKA_CIERRE_INVESTIGACION.md)
- [Cobertura funcional, visual y formativa](UBIKA_CONTROL_COBERTURA.md)
- [Diagnóstico visual, 24 fichas y referencias CSS](UBIKA_AUDITORIA_VISUAL_CSS.md)
- [Benchmark de nueve resoluciones y recorridos](UBIKA_BENCHMARK_USABILIDAD.md)
- [Sistema de diseño y adopción](MAXIMO_WMS_DESIGN_SYSTEM_PROPUESTA.md)
- [Control visual permanente propuesto](MAXIMO_WMS_CONTROL_CALIDAD_VISUAL.md)
- [Academia de nueve perfiles y entorno de prácticas](MAXIMO_WMS_ACADEMIA_PROPUESTA.md)
- [Plan de evolución A–J y encargos propuestos](MAXIMO_WMS_PLAN_EVOLUCION_PROPUESTA.md)
- [Preguntas priorizadas para el proveedor](UBIKA_PREGUNTAS_PROVEEDOR.md)

A1 conserva el contrato de libro y parciales. E1 y F1 pueden avanzar en paralelo previa orden con propiedad separada. No se inició ningún desarrollo ni se cambiaron el plan formal, main o producción.

## UBIKA-AUDIT-02 · Resultados de la segunda fase

- **Stock y expedición.** En B3 se acreditaron 7/10, siete descuentos antes de packing, recuperación tras recarga y devolución a cola. En el portal seguía En preparación con 7/10. Sigue pendiente el segundo viaje comercial. En C4 se ejecutó recepción, ubicación, selección por caducidad, packing, firma de ensayo, trazabilidad y devolución. La firma trasladó el estado comercial a Enviado, observado también en A.
- **Reglas que conviene separar.** La técnica avanzada mostraba FIFO y exigía lote/caducidad, mientras la PDA propuso el lote recibido después que vencía antes. El ensayo acredita esa precedencia en el caso probado. La cola de Administración ofreció desde un terminal que mostraba Nave 1 un pedido cuyos hueco, nave comercial y preferencia de oficina eran Nave 2. La sesión con PIN de Nave 1 tomó B3.
- **Importación y API.** El lector de correo llegó a usar el CP como cantidad, mientras el Excel excluyó entero un pedido si una de sus filas fallaba. En la API, dos pedidos del mismo manifiesto compartieron marca temporal. Avanzar el cursor sin drenar sus páginas dejó uno fuera en el ensayo.
- **DEC-002.** Se publicaron tres controles recuperables en el mismo worktree. El [control de cobertura](UBIKA_CONTROL_COBERTURA.md) separa las funcionalidades probadas de las visitas y bloqueos. La [especificación consolidada](UBIKA_ESPECIFICACION_FUNCIONAL.md) expone contratos y [preguntas para el proveedor](UBIKA_ESPECIFICACION_FUNCIONAL.md#preguntas-para-el-proveedor).

## Decisión ejecutiva

1. **Primero, saldo y tarea.** Antes de adaptar la experiencia PDA, comparar cuándo cambian saldo, reserva, preparado y expedición. En Ubika se midieron altas por cotejo de recepción y descuentos físicos por confirmación en picking, previos a packing y manifiesto. MAXIMO acredita contabilización al confirmar y conservación del físico al reservar o preparar. Mantener el libro y las reglas de MAXIMO. Estudiar una vista de saldo operativo con fases explícitas y una única acción «Siguiente tarea» con adquisición atómica. La prueba de cantidad negativa también fija un requisito de aceptación de alto valor.
2. **Separar capacidad, recomendación y ejecución.** Ubika muestra fondo × alturas, capacidad en palés, ocupación y sugerencia de calle. MAXIMO tiene diseñador 2D/3D, códigos propios, catálogo versionado y elegibilidad dependiente de acreditación. Incorporar capacidad operativa acreditada en la vista, manteniendo publicación, historial y trazabilidad independientes.
3. **Mantener el portal clásico y reducir consultas.** Probar de forma controlada stock por estado, documentos vinculados y entradas esperadas en la cesta de autoservicio, por cliente. Cuatro perfiles de Ubika pudieron autenticarse, con menús nominalmente comunes y datos diferenciados. La inspección no certifica el control de acceso de terceros.
4. **Preservar el modelo empresarial.** Factusol continúa como emisor fiscal. El cálculo simulado de almacenaje sirve como referencia para una prefacturación futura aplazada. Monge se define en 2027 y se prevé integración progresiva en 2028. Devoluciones por Entradas desde cliente. Conectores externos fuera de alcance y DECA se conserva.

## Relevo y versión de referencia

| Elemento | Resultado |
| --- | --- |
| Equipo y repositorio | TRABAJO, raíz `C:/DEV/WMS_LARAVEL_PORTATIL`, Git común de ese checkout, remoto `maximoslu/WMS_LARAVEL`. |
| Local principal | Rama `main`, HEAD `39d4212aa38f457ef4b88ab3c1904c1e709c2ef0`, seis cambios versionados y 3.865 entradas ajenas sin seguimiento. Principal 558 commits por detrás al inicio. Preservado. |
| GitHub/main | Fetch y cotejo con remoto de `721ffe5260e1a8af35327855948e7ae8212db8bc`. OM-020.2 sobre el P0 de parciales `691b738`. Rama OM-019 separada, `e1a990d` ajeno a la ascendencia de main. |
| Forge | Deployed `86585553`, observado en el historial durante el corte del 24/12 con `721ffe5`. El acta anterior acredita activación, salud y ausencia de nuevas migraciones el 23/12. |
| Worktree | Aislado `C:/Users/jorge/.codex/worktrees/ubika-audit-2026/WMS_LARAVEL`, rama documental `codex/ubika-audit-2026`. Rama creada y publicada para este trabajo. Sin `.env`, `vendor` ni `node_modules` en la copia. |
| CASA | La ruta del otro equipo no es accesible. Cambios sólo de CASA, correspondencia con TRABAJO y pendientes de sus otros repositorios sin verificar. |
| Maestro | Raíz `MAXIMO_WMS_Plan_Ubika_2026-12-12.md`. **29/79 formal vigente y 29/91 histórico**; 38/79 y 47/91 validadas en laboratorio, 11/79 y 14/91 parciales, 1/79 y 1/91 pendientes. Integración 78/79 y 90/91, indicador independiente del cierre. Se conservan estados y denominadores. |

Base contrastada con AGENTS.md, SESSION_LOG.md, memoria del proyecto, relevo del 23/12, expediente OM-020.2, P0 de parciales, OM-017, OM-019 y Benchmark 02. La evidencia histórica conserva su fecha y su entorno. [Acta OM-020.2](https://github.com/maximoslu/WMS_LARAVEL/blob/17aef2a7c1e6016cea57fb80331d0af2cbcbaf25/docs/research/WMS_OM020_2_CORRECCION_IMPLANTACION.md) · [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86585553) · [Benchmark 02](https://github.com/maximoslu/WMS_LARAVEL/blob/67491a123dcc0d949a48fdee1b2e936e9ed651e7/docs/research/UBIKA_BENCHMARK_02_2026-12-20.md).

## Cobertura real

| Bloque | Acciones o resultados comprobados | Siguiente comprobación que aumenta cobertura |
| --- | --- | --- |
| AUD-01 Oficina | Acceso Administración y Almacén, búsqueda de SKU, Escape, selector de nave, listados y navegación de proceso. | Recorrido repetible con reloj a 1366/1920 y dispositivo real a 320/390. Columnas, favoritas, importación y descargas con fixture aislada. |
| AUD-02 Stock | Recepción y traslado con deltas, retiro histórico y salidas físicas durante picking en A, B y C. | Conciliar disponible/reservado/preparado en tres pedidos de auditoría con corte por artículo, lote y ubicación. |
| AUD-03 PDA | Cinco PIN autorizados, recepción, ubicación con códigos y errores, recepción→tareas, toma y liberación, packing, faltante y aviso FEFO no bloqueante en el caso observado. | Dos expediciones parciales, cierre de remanente, dos terminales, cámara y lector físicos. |
| AUD-04 Naves | Cifras de las cuatro, calle en bloque y sugerencia real. Plan 3D, calor, localización, replay y simulación observados. | Medir cuatro naves, probar editor en plano de ensayo y comparar capacidad/ocupación por escenario. |
| AUD-05 Portal | Cuatro cuentas separadas, tablero y saldos diferenciados, áreas clave de stock, pedidos, entradas, caducidades, mensajes y facturas. | Alta/importación de pedido ficticio con vista previa, PDF propio, delegación autorizada y regresión móvil. |
| AUD-06 Dirección | Hoy, informes, turno y simulación de almacenaje con variación numérica. | Validar SLA y productividad con muestra y ajustar definiciones de costes. |
| AUD-07 API | Contrato público, seis peticiones normales de lectura en ámbito autorizado y estructuración de resultados. | Delta con fecha UTC anotada e idempotencia de un único alta ficticia cuando se complete el circuito manual. |
| AUD-08 Transporte | Un bulto expedido en la zona con transporte propio, manifiesto y firma pendiente. Cortes y devoluciones observados. | Conciliar el estado del detalle de pedido con el manifiesto, la firma y dos viajes parciales. |

Tres subagentes analizaron en paralelo fuentes y pruebas versionadas de MAXIMO, con reparto 01/07, 02/03/04 y 05/06/08. La toma de tareas y las escrituras sintéticas se hicieron secuencialmente desde la coordinación. El expediente contiene paráfrasis y trazas textuales. Quedan fuera el código y la base de datos privada de Ubika, redes no documentadas y pruebas de seguridad. No se repitieron Laravel ni Vite porque el diff autorizado es documental.

## Índice

- [Inventario y recorrido de pantallas](UBIKA_INVENTARIO_FUNCIONAL.md)
- [Matriz de resultados y aceptación](UBIKA_MATRIZ_COMPARATIVA.md)
- [Flujos A, B y C y saldos medidos](UBIKA_FLUJOS_OPERATIVOS.md)
- [API, arquitectura y límites de observación](UBIKA_ANALISIS_TECNICO.md)
- [Propuesta de evolución y encargos](UBIKA_BACKLOG_MEJORAS.md)
- [Registro de evidencias y cambios sintéticos](UBIKA_EVIDENCIAS.md)

**Continuidad desde CASA o TRABAJO.** Aplicar DEC-001/002/003, comprobar la rama documental remota y abrir un worktree allí. Para B3, comprobar con el proveedor si se puede cerrar una primera expedición sin declarar falta ni anular el pedido, y continuar el mismo ID con el remanente. No reescanee las siete unidades registradas. C4 ya tiene trazabilidad hasta firma y reingreso. La ampliación debe contrastar técnicas FIFO/FEFO/LIFO en un ámbito propio y probar el motivo de excepción. Usar [control y pendientes](UBIKA_CONTROL_COBERTURA.md).
