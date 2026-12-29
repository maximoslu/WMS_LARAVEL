# G1 · Disponibilidad de stock para titulares del portal

## Punto de control inicial · 29/12/2026 13:43 Madrid

Dirección y Administración · Servidor_MONGE. Rama `codex/master-2027-g1` sobre `b504a44a`, cotejado con GitHub `main`. Trabajo aislado del cierre QA-001 y de D1. Sin cambios de aplicación en este punto.

La tabla de Stock muestra unidades físicas, reservadas, preparadas y disponibles por referencia y lote. La consulta por titular ya está segregada y el CSV filtrado comparte filas, pero carece del desglose de disponibilidad y no se puede filtrar por esos saldos. G1 añade ese filtro y completa el CSV filtrado, conservando el informe oficial en Excel, PDF y CSV. El criterio de disponibilidad sigue en `StockAvailability`, incluida la coincidencia entre reservas y preparación. Aplicación, pruebas y capturas pendientes.

**DEC-001.** Reanudar en la raíz central de Servidor_MONGE, cotejar GitHub y Forge, leer el expediente MASTER-2027 y recuperar `codex/master-2027-g1` en su worktree. Conservar los árboles de QA, D1 y demás entregas.

**DEC-002.** Primera acción, aplicar el filtro de disponibilidad al agregado existente de Stock y cotejarlo con CSV en dos titulares y una cuenta delegada. Registrar las pruebas antes de entregar el commit al coordinador. Mantener el trabajo parcial en la rama G1 y el desarrollo de pilotos fuera de esta entrega.

## Validación automatizada · 29/12/2026 13:47 Madrid

Filtro de disponibilidad aplicado a los agregados por artículo, lote y categoría de stock. Se conserva al paginar, ordenar y descargar el CSV filtrado. El CSV conserva sus siete columnas iniciales y añade Reservadas, Preparadas y Disponibles para el titular. La vista móvil muestra las unidades físicas y conserva los palés cuando existen. Academia recoge el filtro, la descarga y el solapamiento entre reserva y preparación.

SQLite aislado, 93 pruebas y 1.061 aserciones. Stock, exportaciones clásicas, portal, permisos y Academia conformes. El lote sintético coteja 15 unidades físicas, 6 reservadas, 4 preparadas y 9 disponibles. Las preparadas ya reservadas solo reducen una vez la disponibilidad. El segundo titular recibió únicamente su lote propio con una referencia compartida y la delegada de informes recibió 403 en Stock. Sin movimientos ni cambios de reservas. Pendientes Chrome y MySQL focal, build, Pint y revisión final.
