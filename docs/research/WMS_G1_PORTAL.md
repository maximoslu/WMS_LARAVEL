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
