# G1 · Disponibilidad de stock para titulares del portal

## Punto de control inicial · 29/12/2026 13:43 Madrid

Dirección y Administración · Servidor_MONGE. Rama `codex/master-2027-g1` sobre `b504a44a`, cotejado con GitHub `main`. Trabajo aislado del cierre QA-001 y de D1. Sin cambios de aplicación en este punto.

La tabla de Stock muestra unidades físicas, reservadas, preparadas y disponibles por referencia y lote. La consulta por titular ya está segregada y el CSV filtrado comparte filas, pero carece del desglose de disponibilidad y no se puede filtrar por esos saldos. G1 añade ese filtro y completa el CSV filtrado, conservando el informe oficial en Excel, PDF y CSV. El criterio de disponibilidad sigue en `StockAvailability`, incluida la coincidencia entre reservas y preparación. Aplicación, pruebas y capturas pendientes.

**DEC-001.** Reanudar en la raíz central de Servidor_MONGE, cotejar GitHub y Forge, leer el expediente MASTER-2027 y recuperar `codex/master-2027-g1` en su worktree. Conservar los árboles de QA, D1 y demás entregas.

**DEC-002.** Primera acción, aplicar el filtro de disponibilidad al agregado existente de Stock y cotejarlo con CSV en dos titulares y una cuenta delegada. Registrar las pruebas antes de entregar el commit al coordinador. Mantener el trabajo parcial en la rama G1 y el desarrollo de pilotos fuera de esta entrega.

## Validación automatizada · 29/12/2026 13:47 Madrid

Filtro de disponibilidad aplicado a los agregados por artículo, lote y categoría de stock. Se conserva al paginar, ordenar y descargar el CSV filtrado. El CSV conserva sus siete columnas iniciales y añade Reservadas, Preparadas y Disponibles para el titular. La vista móvil muestra las unidades físicas y conserva los palés cuando existen. Academia recoge el filtro, la descarga y el solapamiento entre reserva y preparación.

SQLite aislado, 93 pruebas y 1.061 aserciones. Stock, exportaciones clásicas, portal, permisos y Academia conformes. El lote sintético coteja 15 unidades físicas, 6 reservadas, 4 preparadas y 9 disponibles. Las preparadas ya reservadas solo reducen una vez la disponibilidad. El segundo titular recibió únicamente su lote propio con una referencia compartida y la delegada de informes recibió 403 en Stock. Sin movimientos ni cambios de reservas. Pendientes Chrome y MySQL focal, build, Pint y revisión final.

## Criterios de lectura y permisos

- **Unidades físicas.** Suma de `quantity_units` de las partidas del artículo, lote y categoría que forman la fila. La cifra conserva los déficits y el stock que el listado autoriza mostrar por estado.
- **Reservadas.** Saldo de reservas activas que devuelve `StockAvailability` para esas partidas.
- **Preparadas.** Unidades ya confirmadas en cargas abiertas y pendientes de contabilizar físicamente en la salida. Pueden coincidir con reservas.
- **Disponibles.** Por partida, unidades elegibles menos reservadas y menos preparadas que no estén cubiertas por esas reservas. El mínimo por partida es cero. La fila suma esos saldos calculados, con los criterios vigentes de bloqueo, caducidad y elegibilidad.
- **Filtro.** Aplica a los saldos agregados de la fila. Las referencias sin stock tienen saldo cero y pueden aparecer en la vista Sin stock con el filtro Sin unidades disponibles. La tarjeta global de palés del titular conserva su visibilidad y población existentes.
- **Titular.** Stock clásico y descarga en el ámbito de su cliente autenticado. El filtro y el CSV mantienen el ámbito incluso si se solicita otro identificador. Se conservan las exportaciones oficiales.
- **Delegada.** La cuenta de informes mantiene el alcance de su permiso. El filtro y el CSV de Stock clásico responden 403. G1 está disponible en Stock clásico sin activar el piloto de autoservicio, ampliar permisos ni tocar el stock.

## Evidencia de navegador y revisión · 29/12/2026 13:53 Madrid

Código funcional `a15a8c020b4154c25ce24c958d17c1097b3eb08d`. Chrome a 390×844 y 1366×850 confirmó el filtro de preparación, los saldos visibles, el CSV descargado y el alcance de dos titulares y una delegada. Atlas recibió su único lote preparado y el CSV coincidió en 15, 6, 4 y 9. Litoral sólo recibió su propio lote con el mismo SKU. La petición directa de CSV de la delegada obtuvo 403. La comprobación de la base después de navegar observó 15 físicas, 6 reservadas, 4 preparadas y ningún movimiento.

El primer ensayo Chrome no encontró el nombre accesible exacto del selector. Se vinculó explícitamente la etiqueta y se repitió. Se corrigió también un localizador del ensayo que coincidía tanto con el resumen móvil como con su detalle. La repetición completa pasó. Capturas y CSV ficticios en el recinto local G1. Vite compiló 100 módulos. JavaScript 60/60, Pint y diff conformes. Recinto web temporal detenido, sin publicación en `main` desde esta rama.

MySQL local aislado en esquema G1, 3 pruebas y 76 aserciones. La verificación de inicio del arnés falló en el primer intento por un argumento de host mal interpretado por PowerShell. La repetición con el argumento explícito aplicó las migraciones y completó el foco. El servidor temporal se detuvo tras las pruebas. GitHub `main` en `c94600b2` al cotejar, sin solapamiento con los archivos del commit funcional.

**DEC-001.** Cotejar el último `main`, Forge y la instancia permanente antes de integrar. Conservar los expedientes y worktrees de QA y D1.

**DEC-002.** Primera acción, integrar `a15a8c0` cuando corresponda a la secuencia del coordinador y repetir el foco `ClientStockAvailabilityTest` y `ClientPortalReleaseGateTest` sobre el integrado. Llevar este informe al árbol de entrega y actualizar el registro central con el despliegue verificado. Reversión de código por el commit G1, sin migración ni escritura de existencias. El seguimiento de otros flujos de G1 continúa por bloques.

## Segundo incremento · Seguimiento de pedidos · 29/12/2026 13:57 Madrid

Dirección y Administración · Servidor_MONGE. Rama `codex/master-2027-g1-seguimiento` en árbol propio desde `e7330aa8`. El listado clásico muestra el estado A1, pero el CSV del titular conserva sólo pedido, fecha y estado, y el buscador ignora la referencia de entrega. El detalle del pedido ya separa preparación, expediciones y albaranes por viaje.

**DEC-001.** Cotejar GitHub, Forge y los árboles de integración de QA, D1 y G1 desde la raíz central. Conservar su trabajo.

**DEC-002.** Primera acción, extender la búsqueda de Pedidos del titular por referencia de entrega y usar `MerchandiseRequestProgress` para el CSV por grupos, con acceso directo al detalle de viajes. Reutilizar la autorización existente de pedido y documento. Pruebas pendientes de ventana con el coordinador.

## Segundo incremento validado · 29/12/2026 14:04 Madrid

Código funcional `d47814db6f7fee67d7fcbea3921f693a3024c2cd`. El titular puede buscar por su referencia de entrega, abrir Viajes y albaranes desde Pedidos y descargar el seguimiento con los mismos filtros y orden de la tabla. El CSV conserva las tres primeras columnas y añade referencia, cantidades y viajes. Procesa 100 pedidos por grupo. El CSV interno conserva sus columnas. Academia recoge el nuevo recorrido en la ficha de pedidos de salida.

Los datos siguen la proyección A1 del listado. El objetivo aplica la autorización logística o las unidades requeridas cuando constan. Las expedidas proceden de las cargas del pedido ya expedidas. El saldo pendiente baja con las expediciones y se registra como sin servir cuando se cierra con faltante. La preparación sin registro y el progreso operativo de borradores se exportan como campos vacíos. Los viajes entregados requieren confirmación de entrega registrada.

La lista y descarga de albaranes comprueban que una salida vinculada pertenece también al cliente del pedido. Esta comprobación corrige el caso de datos históricos incoherentes, en el que una salida propia podía arrastrar información de un pedido de otro titular. Las salidas manuales sin pedido conservan su lista y descarga. Una delegada con permiso de informes sigue sin acceso a los pedidos y albaranes clásicos.

SQLite aislado, 17 pruebas y 569 aserciones conformes. Incluye exportación de 300 pedidos repartidos entre grupos, remanente abierto y cerrado, titular y delegada, segundo cliente con la misma referencia, salida manual sin pedido descargable y vinculación histórica ajena denegada en lista y descarga. El escenario sintético conservó 10 solicitadas, 7 expedidas y 3 pendientes en la primera salida. Con la segunda quedaron 9 expedidas, 0 pendientes y 1 sin servir al cierre. Cada salida expedida conservó su albarán.

Chrome a 390×844 y 1366×850 comprobó búsqueda por referencia propia, descarga del CSV, acceso a los dos viajes y PDF del viaje expedido. El segundo titular no accedió a los documentos de Atlas aun al pasar su identificador, y la delegada siguió recibiendo 403. Capturas y CSV ficticios en el recinto local G1 Seguimiento. Vite compiló 100 módulos. Pint y revisión del diff conformes. Recinto web temporal detenido.

**DEC-001.** Cotejar el `main` vigente, Forge y el estado de la instancia permanente. Conservar los worktrees y las pruebas de las otras entregas.

**DEC-002.** Primera acción, incorporar `d47814db` tras comprobar el orden de integración. Repetir `ClientOrderProgressExportTest` y `UbikaOperationalTableTest` en el árbol integrado, junto con la comprobación de los dos albaranes en laboratorio. Registrar el despliegue y verificación central. La reversión es de código, sin migración ni escritura de existencias.

## Seguimiento de recepciones · 29/12/2026 14:45 Madrid

Dirección y Administración en Servidor_MONGE. Árbol `master-2027-g1-recepciones` y rama `codex/master-2027-g1-recepciones` desde `8918ab1f`. Este primer punto modifica este expediente.

Avisos de entrada ya enseña la fecha y unidades previstas, el número de llegadas y los enlaces a los albaranes adjuntos. Una llegada registrada sin albarán carece de fecha, estado y cantidad visibles. Se prepara el desglose de las recepciones propias en revisión o confirmadas y un filtro de los avisos por presencia o estado de llegadas. Se conserva la misma puerta de autoservicio, el ámbito de titular y la descarga de albaranes.

Pendientes el código, las pruebas con dos titulares y una delegada, Chrome en 1366 y 390 px, y la validación PHP en una ventana acordada. El recinto SQLite 18110 es temporal y utiliza datos ficticios. El trabajo no requiere cambios de navegación, operaciones de almacén ni comunicaciones.

**Primera acción**. Habilitar el recinto de ensayo con dos titulares, una delegada y un aviso con llegadas en revisión y confirmadas. Capturar la vista de partida y ampliar su consulta de lectura.

**Prompt de continuidad**. DEC-001 comprueba Servidor_MONGE y el estado de Git en el árbol independiente. DEC-002 publica los puntos seguros en la rama y conserva un relevo. Completa el seguimiento de llegadas de titular en Avisos de entrada, prueba estados, cantidades, filtros y aislamiento de clientes. Entrega la rama al coordinador de la integración.

### Candidata de recepciones · 29/12/2026 14:50 Madrid

Chrome en la base mostró 120 unidades previstas y dos llegadas, sin fecha, estado ni unidades por llegada. El cliente ficticio del primer intento no estaba habilitado en el piloto. La activación en SQLite permitió cotejar la pantalla inicial.

La candidata modifica `ClientPortalInboundController`, la vista `client.portal.inbound` y su CSS de portal. Distingue En revisión y Confirmada, con fecha de recepción y unidades registradas de líneas de artículos del titular. Si esos datos faltan, se indica en el renglón. El filtro conserva el aviso entero y su desglose cuando alguna llegada coincide con el estado seleccionado. Los borradores, canceladas y vínculos ajenos quedan fuera del desglose y del filtro. Las notas y rutas internas quedan fuera de la consulta pública. Los enlaces de descarga conservan la ruta existente.

El foco añade escenarios a `ClientPortalSelfServiceTest` con dos titulares y la misma referencia de artículo, delegada de informes, cruces históricos y paginación. Pint conforme. Pendientes el build, el recorrido de 1366 y 390 px con la candidata y la regresión PHP.

### Seguimiento de recepciones validado · 29/12/2026 14:52 Madrid

Dirección y Administración en Servidor_MONGE. Candidata `795e3c6e` en la rama `codex/master-2027-g1-recepciones`. El estado y las unidades corresponden a cada recepción registrada, y la fecha prevista se conserva en el aviso. El filtro por estado recupera los avisos que tengan alguna llegada de ese estado y muestra todas sus llegadas propias.

Chrome en 1366 × 768 y emulación táctil de 390 × 844. Un titular pasó de ver 120 unidades previstas y dos llegadas a distinguir 21 unidades en revisión del 27/12 y 63 confirmadas del 28/12. Se comprobó el enlace del albarán y el filtro en ambos anchos, sin desbordamiento de página. Litoral vio sus 39 unidades propias. La delegada de informes recibió 403. El estado antes y después coincidió en avisos, estados de recepción, unidades, movimientos, notificaciones y cola. Recinto web temporal 18110 detenido.

SQLite aislado, 56 pruebas y 392 aserciones en autoservicio, piloto, albaranes y permisos. Los casos incluyen borradores y cancelaciones, datos ausentes, paginación y vínculos históricos cruzados de productos o recepciones. Node 60/60, Vite 100 módulos y Pint conforme. Los resultados acreditan el caso sintético en SQLite, con revisión MySQL integrada a cargo del coordinador. La ruta y el recorrido de Academia se conservan.

Evidencia local en `LAB/MASTER-2027-G1-RECEPCIONES`. La carpeta `despues` incluye el detalle visible en ambos anchos y la vista de Litoral. Resultado PHP en `LAB/MASTER-2027-G1-RECEPCIONES-SQLITE/logs`.

**Primera acción**. Integrar la rama en el corte G1, repetir el foco PHP sobre la candidata conjunta y comprobar la ruta de piloto en el laboratorio de integración.

**Prompt de continuidad**. DEC-001 comprueba Servidor_MONGE, el estado de Git y el árbol coordinado. DEC-002 publica los puntos seguros y conserva el relevo. Integra la rama de recepciones y repite el foco con dos titulares y la delegada, incluidos estados, filtros y descargas. Coteja la publicación y el piloto según el mandato central.
