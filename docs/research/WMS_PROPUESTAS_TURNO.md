# MASTER-2027 · Bloque 4 · Propuestas para el panel de turno

2026-12-29 13:47:44 +01:00 Madrid · Dirección, Administración y Almacén · Servidor_MONGE.

DEC-001. Repositorio maximoslu/WMS_LARAVEL, base b504a44a4d918156f9be6c30ed6804598ceae2a0. Rama codex/master-2027-tareas en WORKTREES/master-2027-tareas. El clon base y los árboles de otros bloques quedan fuera de esta entrega.

DEC-002. Punto inicial. El panel del turno opera sobre tareas creadas y la recomendación de responsable utiliza capacidad acreditada. Primera actuación concreta. Incorporar una bandeja de propuestas calculadas sobre entradas pendientes vinculadas a avisos, manifiestos con carga o salida pendiente y recuentos en curso. Reutilizar el alcance de cliente y nave del motor, enlazar los circuitos existentes y ordenar por fecha con prioridad configurable. Las pruebas deben acreditar ámbito, estado, desaparición al completarse, deduplicación y ausencia de escrituras. Verificar en SQLite ficticio y Chrome. Los cambios se guardarán únicamente en la rama asignada hasta pasar las pruebas e integración. Sin archivos de código modificados en este punto.

## Validación de la entrega

2026-12-29 13:56:19 +01:00 Madrid · Servidor_MONGE · codex/master-2027-tareas.

- El acceso **Propuestas** del panel de turno reúne entradas pendientes vinculadas a avisos, manifiestos con salidas preparadas y recuentos ciegos abiertos con lecturas o revisiones pendientes. Carga y Expedición distinguen la firma del manifiesto. Al actualizar, las propuestas se recalculan a partir de los estados.
- El ámbito de cliente y nave del motor se aplica también a los filtros. Cada origen aparece una vez aunque existan varias partidas o salidas. Se dejan fuera los recuentos con ámbito inconsistente. Los enlaces abren la ficha que conserva la autorización y la confirmación operativas.
- Los valores de config/shift_board.php en proposal_priorities son enteros por tipo y los menores se muestran primero. A igualdad se ordena por fecha conocida y por identidad de origen. La configuración inicial asigna el mismo orden por tipo. La bandeja es de consulta y se apoya en los circuitos existentes para registrar acciones.
- SQLite verificó 14 pruebas y 368 aserciones de propuestas, tareas U04 y motor operativo. Acreditó filtros, naves compartidas, acceso por rol, ausencia de escrituras operativas, deduplicación, reclasificación, actualización y prioridad configurada. El primer arranque de PHPUnit encontró una colisión de nombre en un helper de prueba. Se corrigió el fixture y se repitió el foco.
- Chrome con backend Laravel real y datos ficticios en 18105 verificó la entrada desde el panel, cuatro fichas con HTTP 200, filtrado por teclado y exclusión de ámbito ajeno. Capturas a 1366 × 768 y 390 × 844. La primera navegación encontró que el fixture del recuento omitía la zona. Se completó el fixture y la repetición pasó. Evidencias en LAB/MASTER-2027-TAREAS.
- Build Vite de 100 módulos, Pint de los archivos afectados y git diff --check conformes. La entrega carece de migraciones. Quedan la validación MySQL en integración y la revisión de producción por el coordinador. La ampliación de fuentes a pedidos, ubicaciones, reposiciones e incidencias seguirá el ámbito y las prioridades de sus circuitos.

DEC-001. Cotejar main y Forge. DEC-002. Abrir la rama codex/master-2027-tareas, contrastar el cambio con el árbol activo e integrar mediante el coordinador del mandato. Primera acción exacta. Ejecutar ShiftBoardProposalsTest con el arnés MySQL aislado de la candidata integrada y verificar el acceso desde el panel en laboratorio. Para revertir después de una publicación, aplicar el commit inverso del cambio validado vía GitHub y Forge.

## Incremento · Ubicación pendiente · 29/12/2026 14:55 Madrid

Dirección, Administración y Almacén en Servidor_MONGE. Árbol `master-2027-propuestas-ubicacion`, rama `codex/master-2027-propuestas-ubicacion` desde `673e6042`. Este control modifica este expediente.

La bandeja actual no detecta partidas físicas disponibles sin ubicación aunque exista una nave acreditada en `unlocated_warehouse_id`. La propuesta se consultará desde el mismo panel y llevará el ámbito `TaskAccess`. El piloto guiado exige una ubicación de origen existente. El formulario clásico Reubicar Stock acepta la partida sin ubicación, pero lista otros clientes y naves. El enlace directo se reserva al superadministrador global. La ficha de un usuario con ámbito conserva la identificación y la instrucción para tramitarla con acceso autorizado.

Pendientes el código, pruebas de dos clientes y naves, confirmación separada en Stock y comprobación Chrome. Recinto SQLite 18111 para datos ficticios. El clon de dependencias del commit de base coincide con el lockfile.

**Primera acción**. Añadir la fuente de partidas físicas activas sin ubicación a la unión de propuestas y conservar los controles de ubicación existentes.

**Prompt de continuidad**. DEC-001 comprueba Servidor_MONGE, estado de Git y árbol de desarrollo propio. DEC-002 publica los puntos seguros y conserva el relevo. Completa la propuesta de ubicación pendiente. Verifica los ámbitos, las partidas excluidas, la desaparición tras una reubicación autorizada y la separación del piloto guiado. Entrega la rama al coordinador de integración.

### Candidata de ubicación pendiente · 29/12/2026 15:00 Madrid

La bandeja suma una propuesta por partida física activa en estado Disponible, sin ubicación real y con nave acreditada. El artículo debe estar activo y pertenecer al mismo titular. Se excluyen déficits, categorías bloqueadas u obsoletas, y combinaciones de cliente y nave incompatibles. El ámbito de tareas limita tanto las propuestas como las opciones de filtro. La ficha identifica SKU, partida, lote si consta, unidades registradas y nave de origen.

El acceso de superadministrador global preselecciona la partida en Reubicar stock, sin enviar la operación. Los usuarios de ámbito parcial ven la ficha con la indicación para tramitarla con un responsable autorizado. El circuito guiado sigue exigiendo una ubicación de origen. Archivos funcionales `ShiftBoardProposals.php` y `shift-board/proposals.blade.php`, más regresiones en `ShiftBoardProposalsTest.php`.

El foco SQLite de propuestas, turno, reubicación, piloto y reinicio de ubicaciones completó 48 pruebas y 835 aserciones. Vite compiló 100 módulos y Pint pasó. Pendiente completar Chrome a 390 px, verificar el acceso global y comparar el estado antes de consultar, tras consultar y tras guardar en Stock.

### Cierre de ubicación pendiente · 29/12/2026 15:02 Madrid

Dirección, Administración y Almacén en Servidor_MONGE. Candidata `b4ce88ca` y ajuste posterior de presentación del lote en la rama `codex/master-2027-propuestas-ubicacion`. Se presenta el lote cuando es real según el normalizador de Stock.

Chrome a 1366 × 768 y emulación móvil de 390 × 844. La cuenta de Administración vio la partida de 40 unidades en su nave acreditada, con SKU, lote y referencia. El filtro y la ficha conservaron su ámbito. El superadministrador global vio partidas elegibles de dos clientes y tres naves. Abrió Reubicar stock con la partida preseleccionada. Se comparó el estado previo con el estado tras ambas consultas y la apertura del formulario. Las huellas coincidieron.

La confirmación aparte en Stock colocó sólo la partida elegida. El estado final conserva 40 unidades, registra una transferencia con la nave de origen, origen sin ubicación y destino físico, y mantiene cero tareas. La propuesta desapareció y las otras siguieron visibles. Recinto web temporal 18111 detenido.

SQLite aislado, 48 pruebas y 836 aserciones. Comprueba exclusiones por estado, categoría, ausencia o incompatibilidad de nave, baja del artículo, inconsistencia de cliente y ausencia de stock físico. El piloto rechazó con 422 la falta de ubicación de origen. El formulario clásico rechazó un destino inactivo y aceptó la ubicación autorizada. Vite 100 módulos, Node 60/60, Pint y diff conformes. Las evidencias son sintéticas y quedan pendientes las comprobaciones MySQL de integración.

Evidencia Chrome y estado en `LAB/MASTER-2027-PROPUESTAS-UBICACION`. Resultado PHPUnit en `LAB/MASTER-2027-PROPUESTAS-UBICACION-SQLITE/logs`.

**Primera acción**. Integrar la rama en el corte coordinado y repetir el foco de propuestas y reubicación con la candidata conjunta.

**Prompt de continuidad**. DEC-001 comprueba Servidor_MONGE, estado de Git y árbol de integración. DEC-002 publica los puntos seguros y conserva el relevo. Integra la rama de ubicación pendiente. Coteja la propuesta con dos titulares y naves, el permiso de salida a Stock, la ausencia de escrituras en consulta y la desaparición tras confirmar el traslado en laboratorio.

## Incremento · Preparación pendiente · 29/12/2026 15:45 Madrid

Dirección, Administración y Almacén en Servidor_MONGE. Árbol `master-2027-propuestas-preparacion` y rama `codex/master-2027-propuestas-preparacion` desde `24b50a14`. Este control modifica este expediente.

La bandeja todavía carece de una propuesta para pedidos con reserva vigente y preparación pendiente. El origen comprobará la nave de las ubicaciones actuales de las partidas, la coincidencia del cliente y de la línea, y la ausencia de trabajo activo para el mismo origen. La ficha abrirá el pedido existente. El remanente ordinario se limitará a líneas reservadas que carezcan de una salida aplicada previa, con evidencia de un parcial anterior en el pedido. El remanente guiado necesita el cierre y el replanteo del piloto.

**Primera acción**. Incorporar la consulta de reservas de sólo lectura a la bandeja y acreditar el caso inicial, un parcial ordinario, la separación por naves y los estados de exclusión. Después verificar Chrome en el recinto temporal 18115 y el foco PHP en SQLite aislada.

**Prompt de continuidad**. DEC-001 comprueba Servidor_MONGE, estado de Git y árbol de desarrollo propio. DEC-002 publica los puntos seguros en la rama y conserva el relevo. Completa la propuesta de preparación con los ámbitos vigentes y comprueba el enlace autorizado al pedido. Entrega la rama al coordinador de la integración.

### Cierre · 29/12/2026 15:53 Madrid

Dirección, Administración y Almacén en Servidor_MONGE. Candidata en `codex/master-2027-propuestas-preparacion` desde `24b50a14`. La bandeja incorpora Preparación pendiente para pedidos en los estados iniciales que usa el picking y para remanentes ordinarios con una salida aplicada previa y reservas en líneas sin salida aplicada. Los pedidos con circuito guiado vigente o proceso asignado se gestionan en su circuito, y el remanente de una línea ya expedida requiere conciliar cantidades de esa línea.

La nave se deduce únicamente si todas las reservas vigentes del pedido apuntan a partidas de ese cliente y sus ubicaciones actuales acreditan una misma nave compatible. Se descartan caducidad, liberación, bloqueo, obsolescencia, matrículas incoherentes, ubicaciones pendientes de conciliación y partidas cuya cantidad no cubra la suma de las reservas activas. La categoría Varios conserva la elegibilidad del circuito de preparación. La ficha muestra las unidades reservadas en esa nave y enlaza al pedido. Los controles de ejecución siguen en el flujo de Stock y preparación.

SQLite aislado aprobó 25 pruebas y 779 aserciones. Los escenarios cubren dos clientes y naves, reservas liberadas o caducadas, dos reservas en la misma partida, sobreasignación histórica, vínculos de cliente incoherentes, tarea activa en el mismo ámbito y un remanente ordinario. Las primeras ejecuciones detectaron campos obligatorios de las líneas y el nombre de una relación de la fábrica de salidas. Se corrigieron los datos de ensayo y se repitió el foco.

Chrome se ejecutó en 1366 × 768 y 390 × 844. La cuenta de Atlas vio un pedido inicial con 7 unidades reservadas y un parcial con 6. El enlace del parcial respondió 200. La oficina global vio dos clientes y tres naves. El pedido multinave y la reserva liberada quedaron fuera. Almacén recibió 403 según la política del panel. Las huellas de pedidos, stock, reservas, salidas, tareas y movimientos fueron iguales antes y después. Recinto temporal 18115 detenido.

Vite compiló 101 módulos. Node 63/63 y Pint conformes. El cambio carece de migraciones. MySQL aislado aprobó 38 pruebas y 862 aserciones. La primera ejecución encontró datos aleatorios en la ruta de una prueba de picking existente. Se fijó la geometría de esa prueba y se repitieron picking en SQLite (6 pruebas y 319 aserciones) y el foco integrado MySQL. Evidencia bajo `LAB/MASTER-2027-PROPUESTAS-PREPARACION`.

**Primera acción**. Integrar la rama en el corte coordinado y repetir el foco de preparación, propuestas y picking sobre MySQL aislado.

**Prompt de continuidad**. DEC-001 comprueba Servidor_MONGE, estado de Git y árbol de integración. DEC-002 publica los puntos seguros y conserva el relevo. Integra la fuente de preparación pendiente. Repite el foco con dos titulares y naves, la suma de reservas por partida, el remanente y el acceso de lectura al pedido.

## Incremento · Reposición necesaria · 29/12/2026 16:35 Madrid

Dirección, Administración y Almacén en Servidor_MONGE. Árbol `master-2027-propuestas-reposicion`, rama `codex/master-2027-propuestas-reposicion` y base `fd88ca95cf5fd76ec90a780d41fe8cca00562725`. El control inicial modifica sólo este expediente. GitHub main y el cierre G2 acreditan ese SHA y Forge 87013328.

La bandeja carece de una señal de necesidad vigente para las reglas de reposición de preparación guiada. Se estudiará reutilizar el cálculo existente en una consulta de sólo lectura con el ámbito del turno, sin arrancar una tarea ni provocar cambios de inventario. El enlace abrirá la pestaña operativa existente del cliente y nave autorizados.

**Primera acción**. Determinar cómo reutilizar el cálculo de reposición y acreditar la capacidad, además de detectar trabajos activos para la misma ruta. Verificar los casos en SQLite y Chrome dentro de un recinto propio.

**Prompt de continuidad**. DEC-001 comprueba Servidor_MONGE, estado de Git y árbol independiente. DEC-002 publica los puntos seguros en la rama y conserva el relevo. Completa la señal de reposición acreditada y verifica el alcance de las dos cuentas, el enlace operativo, las exclusiones y la lectura sin escrituras. Entrega la rama al coordinador de la integración.

### Candidata · 29/12/2026 16:42 Madrid

La bandeja incorpora «Reposición necesaria» con SKU, lote, unidades, origen y destino de la misma nave. Reutiliza el cálculo de Preparación guiada para las reglas activadas y autorizadas, descarta instrucciones abiertas y tareas de reposición del piloto que ya cubren el mismo artículo y destino, y exige capacidad acreditada para la cantidad calculada. El enlace abre por GET la regla exacta dentro del ámbito vigente. La escritura continúa en las acciones autorizadas del flujo existente.

El foco SQLite de la candidata pasó 3 pruebas y 58 aserciones. Comprueba rotación, reservas, exclusiones de capacidad, rutas no vigentes, ausencia de escrituras y permisos. La primera pasada encontró datos sintéticos incoherentes de cantidades físicas y cliente. Se corrigieron las partidas ficticias y se repitió. Vite compila. Quedan el recorrido Chrome en 18117 y la regresión del circuito de reposición.

**Primera acción**. Ejecutar el recorrido Chrome a 1366 y 390 en 18117 y el foco de reposición, propuestas y PDA en SQLite propio.

**Prompt de continuidad**. DEC-001 comprueba Servidor_MONGE, estado de Git y árbol de desarrollo. DEC-002 publica los puntos seguros y conserva el relevo. Completa la verificación de la candidata con dos clientes y naves, desde Propuestas del turno hasta la regla de Preparación guiada, y coteja que no cambien tareas, reposiciones ni stock al consultar.

### Cierre · 29/12/2026 16:48 Madrid

Dirección, Administración y Almacén en Servidor_MONGE. Árbol `master-2027-propuestas-reposicion`, rama `codex/master-2027-propuestas-reposicion`. El corte funcional parte de `fd88ca95` y el primer commit de código es `2d9528b5`. La señal depende de las opciones vigentes de Preparación guiada y reposición. Destino pendiente, saturado, protegido o ajeno queda excluido. La propuesta enseña la cantidad libre calculada por el flujo para el lote elegido, aun si cubre sólo una parte de la necesidad. Al consultar no se inicia ni se asigna trabajo.

SQLite aislado aprobó 29 pruebas y 734 aserciones. Incluye la coincidencia entre propuesta y planificación, la supresión por instrucción abierta o tarea activa del piloto, y la exclusión de reservas de otro titular en el cálculo de demanda. Se comprobó que la regla de otro cliente o con una ubicación ajena devuelve 404. Vite compiló 102 módulos, Node aprobó 65 pruebas y Pint completó la revisión. El cambio carece de migraciones.

Chrome a 1366 y 390 px abrió la ficha de Atlas con 13 unidades, lote L-A, origen U11-A1 y destino U11-C1. Dirección filtró dos naves, Boreal vio su propia regla y la de capacidad pendiente quedó excluida. Almacén y portal recibieron 403. El recorrido corrigió la asociación de etiquetas de filtros y una comparación de identificadores de texto en las consultas SQLite del formulario. La regresión fija el filtrado por cliente y nave.

Las huellas de reglas, reposiciones, tareas, partidas, reservas, movimientos y trabajos en cola coincidieron antes y después de la lectura. Una acción explícita posterior en el flujo de Preparación guiada creó una instrucción Atlas y retiró la propuesta. El resto de huellas conservó el mismo estado, incluidos cero movimientos y cero tareas. El recinto 18117 queda apagado. Registros, huellas y cinco capturas en `LAB/MASTER-2027-PROPUESTAS-REPOSICION`.

**Primera acción**. Integrar la punta publicada y repetir el foco de reposición y propuestas sobre el corte coordinado en MySQL aislado.

**Prompt de continuidad**. DEC-001 comprueba Servidor_MONGE, estado de Git y SHA publicado. DEC-002 publica los puntos seguros y conserva el relevo. Integra la candidata de reposición, verifica el filtrado de la unión en MySQL y el enlace GET acotado y conserva las banderas vigentes de Preparación guiada.
