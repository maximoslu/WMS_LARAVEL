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

## Incremento · Pedidos por estado vigente · 29/12/2026 15:13 Madrid

Dirección y Administración en Servidor_MONGE. Árbol `master-2027-h1-pedidos` y rama `codex/master-2027-h1-pedidos` desde `3be9bcfb`. Este control modifica este expediente.

H1 dispone de movimientos, expediciones con manifiesto y tareas, pero carece del saldo de pedidos por estado administrativo. La candidata reutilizará los estados de `MerchandiseRequest` publicados por `WmsStatus`, con un pedido por registro, cliente, detalle paginado y CSV. El corte representa el estado actual. La nave se atribuirá sólo cuando todas las salidas vigentes tengan manifiesto compatible de una única nave. Los pedidos sin cobertura o con varias naves se mostrarán como atribución pendiente. La ficha de nave distinguirá falta de evidencia de cero.

Pendientes el código, pruebas de dos clientes y naves, Chrome 1366 y 390 y SQLite aislada. El recinto temporal previsto utiliza 18112. Se conserva el acceso de Dirección y el filtro de cliente de `ExecutiveScope`.

**Primera acción**. Añadir la lectura de pedidos con cobertura de manifiestos y vincular cada estado a su detalle.

**Prompt de continuidad**. DEC-001 comprueba Servidor_MONGE, estado de Git y árbol de desarrollo propio. DEC-002 publica los puntos seguros en la rama y conserva el relevo. Completa el saldo H1, valida los estados exactos, la atribución de nave, el CSV y el acceso al pedido. Entrega la rama al coordinador de la integración.

### Candidata de pedidos · 29/12/2026 15:19 Madrid

El panel añade los siete estados administrativos vigentes y comparte población con el detalle paginado y el CSV. Los estados de preparación derivados por los listados de operación conservan su circuito. Para atribuir una nave, las salidas vigentes deben estar vinculadas a manifiestos del mismo cliente y de una única nave compatible. Si falta un vínculo o aparecen varias naves, el pedido queda en la cobertura pendiente. Sin pedidos acreditados en una nave, la cifra se presenta como No disponible.

Cambios en `ExecutiveOrders.php`, `ExecutiveDashboardController.php`, vistas de Dirección y `ExecutiveOrdersTest.php`. SQLite pasó 9 pruebas y 206 aserciones. Los dos primeros ensayos detectaron errores de fixture de transporte, corregidos al añadir el calendario obligatorio y secuenciar salidas de prueba. JavaScript 60/60 y Vite 100 módulos. Pendiente el recorrido Chrome con el recinto temporal 18112.

### Cierre · 29/12/2026 15:22 Madrid

Dirección y Administración en Servidor_MONGE. Candidata `3130a9d0` y ajuste de etiqueta en `codex/master-2027-h1-pedidos`. El estado procede del registro administrativo y se mide al consultar todas las fechas de alta. Los indicadores históricos conservan su propio período. La atribución exige manifiestos del mismo cliente y una nave compatible para todas las salidas vigentes, con las canceladas fuera de la cobertura. La falta de una nave única se puede abrir como detalle. Los estados de preparación derivados por los listados conservan su circuito.

Chrome a 1366 × 768 y emulación táctil de 390 × 844. La cuenta de Atlas consultó noviembre y vio sus cuatro pedidos actuales, dos sin nave única, uno Enviado en Norte y otro Completado en Sur. Los dos viajes de Norte aportaron un solo pedido Enviado. El CSV, el detalle por estado y el enlace al pedido concordaron. La nave sin evidencia mostró No disponible. Dirección global vio dos clientes en Norte y el desglose de Litoral mostró sólo su pedido En preparación. Las huellas antes y después coincidieron en pedidos, salidas, manifiestos, tareas y movimientos. Recinto temporal 18112 detenido.

SQLite aislado 9 pruebas y 206 aserciones. Incluye paginación, estados exactos, ámbitos, vínculo de cliente ajeno o nave incompatible, múltiples naves, falta de un manifiesto, viajes válidos y salidas canceladas. JavaScript 60/60, Vite 100 módulos y Pint conforme. Queda la validación MySQL de integración. Evidencia y capturas en `LAB/MASTER-2027-H1-PEDIDOS`.

**Primera acción**. Integrar la rama en el corte H1 y repetir el foco ejecutivo sobre la candidata conjunta.

**Prompt de continuidad**. DEC-001 comprueba Servidor_MONGE, estado de Git y árbol de integración. DEC-002 publica los puntos seguros y conserva el relevo. Integra el incremento de pedidos, coteja el CSV y el detalle frente a los estados vigentes, y repite la atribución de nave con el arnés de integración. Conserva los indicadores históricos y los permisos.

## Incremento · Recepciones por estado actual

Dirección y Administración · Servidor_MONGE · rama codex/master-2027-h1-recepciones desde fd88ca95. El cuadro distinguirá los estados vigentes de albaranes y los avisos con unidades pendientes. La nave de un albarán se obtendrá de las ubicaciones documentadas de todas sus líneas cuando acrediten una única nave compatible. Los avisos conservarán su propia nave y su conciliación por artículo. Las cifras serán recuentos de documentos de cada población.

DEC-001. Trabajar en WORKTREES/master-2027-h1-recepciones y conservar los demás árboles. La publicación se limita a la rama de desarrollo.

DEC-002. Primera acción exacta. Reutilizar la conciliación de avisos y el detalle paginado y CSV de Dirección. Contrastar alcance, atribución, estados y ausencia de escrituras en SQLite y Chrome ficticios sin usar el MySQL compartido.

### Contrato y validación

Dirección muestra los albaranes en borrador, pendiente de revisión, confirmada y cancelada, con desglose por cliente y enlaces por estado. Cada albarán aporta un solo documento. Su nave se atribuye si todas las líneas tienen ubicación y las ubicaciones acreditan una única nave compatible con el cliente. Un albarán sin líneas, con una ubicación ausente, con varias naves o con una nave incompatible queda en el detalle Sin nave única acreditada. El vínculo al aviso conserva su función de trazabilidad. Cuando la nave filtrada carece de albaranes atribuibles se indica No disponible.

Los avisos se cuentan en su propia sección, con la nave anotada en el aviso y el pendiente por artículo de InboundNotices. La conciliación usa las llegadas pendientes de revisión y confirmadas vinculadas al mismo cliente y artículo. Incluye avisos futuros o sin fecha mientras tengan unidades pendientes. Dirección puede abrir cada conjunto por separado. Los enlaces a los documentos de origen se muestran con sus permisos operativos vigentes, incluidos aviso asociado, registros de cuarentena y devoluciones cuando corresponda.

El CSV utiliza las mismas poblaciones y sus recuentos en secciones diferenciadas. La selección de cliente y nave acota ambos bloques. La ventana histórica sigue aplicándose a los indicadores históricos. Las cifras de esta foto actual cuentan documentos. El indicador histórico de unidades recibidas conserva como fuente los movimientos acreditados.

SQLite aislado aprobó 20 pruebas y 419 aserciones. Cubrió filtros, fechas, cuatro estados, avisos parciales y completos, ausencia de atribución, compatibilidad de nave, visibilidad del origen y la regresión de Dirección, pedidos, cola y alertas. Vite compiló 102 módulos. Pint y revisión del diff conformes.

Chrome a 1.366 y 390 píxeles cotejó ocho albaranes y dos avisos para Atlas, cuatro albaranes sin nave y tres atribuidos a Norte. El escenario cubrió el enlace al albarán, el detalle de avisos, el CSV, una nave sin evidencia, el cliente ajeno y la denegación de Almacén. Los estados de los nueve albaranes ficticios, las once líneas, los cuatro avisos y los recuentos de movimientos, reservas y cola se mantuvieron durante las consultas. Evidencia local LAB/MASTER-2027-H1-RECEPCIONES/browser-evidence.txt y LOGS/MASTER-2027-H1-RECEPCIONES/sqlite/20261229-164205-sqlite-4e1ed9fda3c1.txt. El recinto Chrome quedó detenido.

La inversión del delta de la rama recuperó el árbol exacto de fd88ca95 en un índice aislado. Siguiente control, revisar la integración y validar el foco en MySQL cuando exista ventana autorizada.
