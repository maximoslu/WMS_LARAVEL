# Calidad transversal U04 y propuesta documental U05

16/12/2026 · Administración / TRABAJO · Hilo 4

## Resumen ejecutivo

GitHub main ac1b7dc y Forge 85874659 cotejados directamente. U04.3 está en producción. U04.4, U04.5 y U04.6 se revisaron como candidatas independientes. El último avance formal acreditado es 23/91, U04 3/6. La puerta de entrada a U05 es el cierre integrado de U04 y un encargo explícito. U05 conserva 0/5.

El análisis estático a tres bandas con base ac1b7dc detectó conflictos de contenido entre U04.4 y U04.5 en resources/js/pda-terminal.js y resources/views/pda/terminal.blade.php. Ambas ramas también cambian el CSS del terminal. La prueba prioritaria debe comprobar el terminal combinado con los dos propietarios de estado, captura y confirmación, y con el panel compitiendo por la misma tarea. Los escenarios pendientes son riesgos de integración, sin incidencia productiva atribuida.

TRABAJO principal C:/DEV/WMS_LARAVEL_PORTATIL, main local 39d4212, 82 commits detrás, seis archivos modificados y pendientes sin seguimiento preservados. Cierre propio a8ab2ff sincronizado. Worktree documental procedente de TRABAJO, rama codex/ubika-calidad-u04-u05-hilo4 desde a8ab2ff. CASA D:/dev/WMS_LARAVEL inaccesible desde este equipo. Los laboratorios ajenos detectados en Docker quedaron fuera de esta revisión. No se ejecutaron suites ni pruebas sobre datos reales.

## Contratos contrastados

| Entrega | Contrato y evidencia publicada |
|---|---|
| U04.3 | Usuario/PIN, dispositivo y sesión PDA separados de la sesión web. Ámbito cliente/nave, toma y renovación U04.2. El terminal captura texto y consulta el estado antes de continuar. Cierre de Hilo 1 e167712 y despliegue integrado en ac1b7dc. |
| U04.4 | 4554e37, código 30636e4. Teclado, cámara y entrada manual emiten pda:scan con detail.raw textual. Conservan ceros, AIM y separador ASCII 29. Captura separada de confirmar y supresión de duplicados de interfaz. Node 26/26 publicado. Lector/cámara reales y cierre integrado pendientes. |
| U04.5 | f546991, código 350d2ac. Cotejo en servidor de code literal u observations dentro del paso y de la misma evidencia. UUID, asignación, sesión y versión; GET de comprobante autenticado y recuperación del mismo envío. Foco 2/115, MySQL 307/2.611 y carrera 1/14 publicados sobre su candidata. |
| U04.6 | 117f207. Panel administrativo con TaskAccess, ámbito cliente/nave y comandos de asignación/reasignación a través de TaskCommands. Capacidad consultiva condicionada a límites acreditados; proximidad pendiente de geometría fiable. Foco 21/496 en SQLite y MySQL por motor, con dos carreras MySQL publicadas. |

## Matriz de aceptación integrada

Los escenarios son para un laboratorio con dos clientes, dos naves y usuarios web/PDA ficticios. Medir acciones HTTP, versión, eventos, recibos y movimientos. Un rechazo debe dejar esos contadores iguales salvo auditoría de seguridad prevista. P0 bloquea la aceptación conjunta.

| Prioridad y cruce | Prueba concreta | Criterio de aceptación |
|---|---|---|
| P0 · U04.3/4/5, un dueño de Enter | Lector con sufijo Enter, teclado manual y cámara entregan el mismo código; probar doble lectura rápida y un segundo paso que legítimamente lee la misma etiqueta. Contar POST por acción. | Cada captura solo rellena y avisa. Solo la acción explícita crea un POST lógico. La deduplicación del lector caduca o se reinicia al cambiar de paso. Queda el foco útil tras error y al avanzar. |
| P0 · U04.4/5, GS1 frente a servidor | Comparar lectura nativa con prefijo AIM y ASCII 29, la forma HRI equivalente, un GTIN con cero inicial, AI desconocido, dígito incorrecto y un caso con lote y ubicación de partidas distintas. Incluir código ordinario y matrícula. | El texto llega intacto al adaptador; equivalencias admitidas producen las mismas observations. Un GS1 roto o parcial se rechaza con motivo y sin reinterpretarse como otro código válido. Cotejo en servidor contra la misma evidencia. |
| P0 · U04.2/5, respuesta perdida | En MySQL cortar red antes del POST y después del commit; recargar y volver a identificar al mismo operario en su ámbito. Reenviar UUID original y probar mismo UUID con payload o paso diferente. | Un solo evento/recibo y el movimiento del origen permanece único. GET recupera el recibo original si existe; sin recibo, el UUID original sigue siendo recuperable mientras sea viable. Un cambio de intención no reaprovecha el recibo como éxito. |
| P0 · U04.2/5/6, carrera de confirmación y reasignación | Dos conexiones MySQL. Debe haber un paso físico empezado, una respuesta perdida y una reasignación desde el panel, probando ambos órdenes de commit y la caducidad de toma. | El motor serializa sobre la tarea. Con efecto físico pendiente de aclaración, se bloquea el relevo hasta conciliar. Una sesión desplazada no confirma. Si el primer commit confirmó, el siguiente operador continúa desde el paso pendiente y el recibo y movimiento anteriores se conservan. |
| P0 · U04.3/5/6, identidad y ámbitos | Operario PDA A y Administración con ámbito A consultan tarea/UUID de B, otra nave, un dispositivo revocado y un PIN bloqueado. Probar URL directa, GET de recibo, POST y exportación si se comparte consumidor. | Cada ruta aplica sesión, rol y ámbito vigentes. Sin datos, contadores, observaciones ni existencia del recibo fuera de ámbito. Un PIN, credencial de dispositivo o imagen no queda en logs ni en almacenamiento de pendientes. |
| P0 · U04.5/origen, carga unitaria | Salida ficticia de 1.800 unidades en dos partidas, parcial anterior y repetición desde terminal y flujo web. Variante con déficit contable permitido y control con cliente sin permiso. | Una confirmación lógica acredita los movimientos reales elegibles de la nave, sin contar dos veces stock ni usar el déficit como lote, ubicación o prueba física. Totales de pedido, salida y libro cuadran. |
| P1 · U04.3/4, ciclo cámara | Probar lector físico, cámara compatible con permiso aceptado/denegado, dispositivo sin cámara, demo, cambio de paso y cierre/revocación durante lectura. Usar código malformado y texto excesivo. | El campo manual sigue disponible; al salir o revocar cesa la cámara y se descarta la lectura tardía. Entradas se validan y se presentan como texto. La demo y recursos ficticios quedan aislados. |
| P1 · U04.6, panel tras reconexión | Cambiar estado en PDA y refrescar panel con filtros, paginadores y carga por operario. Reprobar con capacidad sin datos, cupo completo y fallo de asignación. | Incidencia visible a Administración en el ámbito correcto. Contadores y listas usan el mismo filtro; versión obsoleta conduce a refresco. Con capacidad incompleta se mantiene la vía manual autorizada; proximidad se reserva para datos medidos. |

Orden propuesto para los hilos propietarios: incorporar U04.4 sobre la base productiva autorizada, resolver la unión con U04.5 conservando los contratos de lectura y recuperación, y después añadir U04.6. Ejecutar Node focalizado sobre la unión, navegador con hardware real y carreras MySQL separadas para recibo y reasignación. Registrar para cada fila SHAs, datos ficticios, resultados y trazas cuantitativas. Verificar los contratos con manos libres y dos dispositivos antes de activar piloto.

## TI-AUTOMOTIVE · Evidencia de solo lectura

El diagnóstico del 16/12 a las 06:18 Madrid acreditó que SOL-000209 estaba completado, incluidas las 1.800 unidades de PMBE0004ABF73. El total cargado coincidió con el libro de salida. Los diez movimientos automáticos examinados cuadraron con el cambio de composición y ocupación registrada, sin grupos duplicados ni nuevos déficits automáticos en la ventana examinada. Registrar el momento de la observación como histórico. La conciliación física sigue pendiente. [Diagnóstico de pedido y alcance](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15531488) · [Diagnóstico de movimientos y ocupación](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15531506).

Según ese diagnóstico hay 49 partidas negativas activas, 17 referencias y 10.683 unidades de déficit. El permiso allow_unit_stock_deficit se limita a TIAUTO, ID 4, sin caducidad automática. La habilitación original queda en ciauto_units_converted, los cambios de ficha en client_updated y los movimientos contables en el libro. El permiso no identifica la procedencia física de un déficit.

Procedimiento propuesto para la retirada futura:

1. Administración concilia por referencia saldo, albarán y movimientos; separa déficits previos, nuevas discrepancias y rectificaciones. Almacén documenta recuento y ocupación físicos y firma las divergencias.
2. Cotejar cargas unitarias abiertas y ya preparadas que dependan de déficit. Acordar cómo se resolverá cada salida comprometida y documentar el recuento de pendientes antes de fijar la ventana. Regularización, si procede, mediante autorización independiente y el circuito de inventario.
3. Tras autorización y conciliación, Administración desmarca «Permitir salidas por unidades con déficit» en la ficha TIAUTO y acredita client_updated con valor anterior y nuevo. Revisar de nuevo el permiso y los saldos en lectura. En laboratorio verificar que una salida suficiente progresa, una insuficiente se bloquea al preparar y que un déficit preconfirmado tampoco se aplica al enviar. Conservar albaranes, movimientos previos y contabilidad por cliente.

## Propuesta U05 · Recepción y ubicación guiadas

Base canónica: plan maestro, U05.1–U05.5 y criterios de cierre. Dependencia formal U04. Reutiliza catálogo y códigos, lotes, caducidad, series, matrículas, disponibilidad y restricciones del recorrido U03. Los controles de U05 aportan datos a U06 y U07.

| Tarea y secuencia | Dependencia y contrato reutilizable | Criterio y prueba propuesta |
|---|---|---|
| U05.1 · aviso previo | Confirmar contrato de identidad y cardinalidad aviso/booking/albarán. Booking y GoodsReceipt/GoodsReceiptLine; identidad por cliente y línea, claves estables para importaciones y reintentos. | Aviso 100 uds, primera recepción 60 y segunda 45. Separar recibido, pendiente y exceso, con documentos vinculados. Repetir el envío y abrir un aviso de otro cliente: sin duplicado ni acceso cruzado. Mantener entradas históricas sin aviso. |
| U05.2 · recepción PDA | U05.1 y contrato U04 validado. Reusar sesión/ámbito, lectura, recibo y la confirmación existente GoodsReceiptConfirmationService. La propuesta IA, el Excel y la captura web alimentan la revisión existente antes de contabilizar. | Leer referencia, lote y cantidades y exigir fecha/serie cuando corresponda. Un doble envío o pérdida de respuesta produce una confirmación y un único incremento por línea de entrada. Auditar el responsable y el instante. |
| U05.3 · daños y cuarentena | Diseñar junto con U05.2. La cuarentena básica es prerrequisito de activación. Reusar StockAvailability y bloqueos existentes tras acreditar que separan admitidos, retenidos y evidencia privada. | De las 45 recibidas en el segundo parcial, retener 5 por daño. Las 5 quedan contabilizadas según estado acordado y fuera de disponible y reservas. Justificante accesible solo a perfiles autorizados. Reintento sin doble retención; liberación por rol y con auditoría. |
| U05.4 · destino elegible | Trabajo documental independiente tras inventario físico de naves. Reusar Location, almacenes, composición real, ocupación y traslados. Acordar unidad de medida, capacidades, tipos y familias por cliente. | Probar hueco lleno, inactivo, familia incompatible y cliente/nave distintos. Propuesta explica regla y motivo. Dos tareas compiten por capacidad residual; revalidar bajo bloqueo al ejecutar y ofrecer alternativa si se agota. |
| U05.5 · ubicación guiada | U05.2–4 y contrato de tareas/recibos de U04. Reutilizar StockBatchRelocationService y el libro. Vincular a recepción contabilizada, matrícula cuando exista y destino verificado. | Confirmar origen, identidad y destino. Traslado conserva el total de unidades por cliente/artículo, disminuye origen y aumenta destino una sola vez. Probar ubicación parcial, red interrumpida, hueco cambiado, desvío autorizado y liberación trazable. |

**Riesgos de migración.** En futuros cambios, ensayar sobre esquema sintético limpio y sobre una copia aislada representativa de una versión anterior. Prever vínculos inicialmente opcionales para entradas sin aviso, identidad estable en avisos importados, incidencias y documentos existentes, y ubicaciones sin capacidad o familia acreditada. No asumir que hueco sin aforo tiene capacidad ilimitada ni que es elegible. Preservar el saldo por cliente/artículo/partida, la ocupación operativa, los enlaces privados y la aplicación previa de stock. Verificar lectura del código anterior, índices, particiones de datos por ámbito, reversión viable sin destruir historial y recuperación desde copia ensayada antes de un piloto.

**Trabajos futuros independientes.** Administración puede inventariar formatos de aviso, relaciones booking/albarán y decisiones sobre exceso/daño. Almacén puede levantar capacidades y compatibilidades con fuente y fecha. Calidad puede preparar casos ficticios, roles, conjuntos de etiquetas, guion de reconexión y conciliación de saldos. El diseño de ubicación puede preparar contratos en paralelo y esperar la conformidad del circuito de recepción.

**Requisitos para autorizar el inicio.** Cierre integrado de U04 acreditado con la matriz, encargo explícito de Dirección y responsable de integración. Acordar cliente y nave piloto, procedimiento de cuarentena y evidencia, datos medidos de ubicación y equipo físico disponible. Confirmar reglas de aceptación por Administración y Almacén, perímetro, plan de pruebas y recuperación. Inicio de desarrollo y activación operativa son decisiones separadas.

## Relevo

DEC-001. En CASA o TRABAJO, leer el expediente de las dos áreas y este registro. Identificar checkout y trabajo ajeno, hacer fetch y cotejar GitHub con Forge. El branch de informe comparte la base desplegada y el cierre propio.

DEC-002. Registrar avances significativos, decisiones, pruebas, pendientes y primera acción en el expediente, SESSION_LOG.md, memoria e informe. Reservar capacidad para relevo y publicar puntos seguros en la rama propia. La revisión actual termina antes de reunir las candidatas o comenzar U05.

DEC-003. Auditoría independiente Hilo 4, perfil recomendado medio. Primera acción para los hilos propietarios: tomar matriz P0 en la ventana autorizada, conservar orden U04.4 → U04.5 → U04.6 y acreditar las pruebas conjuntas. Para otro chat U05, pedir autorización explícita y únicamente el primer tramo acordado.

## Referencias cotejadas al cierre

- U04.3, contrato y cierre técnico acreditados en [e167712](https://github.com/maximoslu/WMS_LARAVEL/blob/e16771217d7379f7d8e5a895bc176a14af4fb059/docs/research/UBIKA_U04_3_TERMINAL_PDA.md). El bloque detallado de main conserva una casilla U04.3 anterior al cierre documentado. La revisión usa la evidencia acreditada del Hilo 1 para el avance formal.
- U04.4 avanzó a [0deb388](https://github.com/maximoslu/WMS_LARAVEL/blob/0deb388e66c454bbd452272f41f53d2542db8c14/docs/research/UBIKA_U04_4_COMPONENTES_ESCANEO.md). Las diferencias respecto a 4554e37 son de relevo y de la aserción MySQL de DailyOperationsTest. La corrección de portabilidad requiere su propia verificación en el Hilo 2.
- U04.5 avanzó a [a8d0d7a](https://github.com/maximoslu/WMS_LARAVEL/blob/a8d0d7a3a82c4aa04754ab3f44159e21003dcfec/docs/research/UBIKA_U04_5_CONFIRMACIONES_HILO1.md) y U04.6 a [5e8850a](https://github.com/maximoslu/WMS_LARAVEL/blob/5e8850a6796cfab98b44a1c102366d6a46d9ecac/docs/research/UBIKA_U04_6_PANEL_TURNO.md). Ambos avances son documentales respecto a los cortes funcionales de la matriz. Los responsables ya han abierto trabajos propios de consolidación y aceptación.
- Objetivos, prerrequisitos y cierre en el [plan maestro productivo](https://github.com/maximoslu/WMS_LARAVEL/blob/ac1b7dc7e753474de31002ec9c715cec17a6495d/MAXIMO_WMS_Plan_Ubika_2026-12-12.md). Reutilizar como primeras regresiones las de entradas, documentos y ubicaciones y AC05 de expedición parcial con DECA, de acuerdo con su alcance vigente.
