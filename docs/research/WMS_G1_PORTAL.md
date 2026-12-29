# G1 · Disponibilidad de stock para titulares del portal

## Punto de control inicial · 29/12/2026 13:43 Madrid

Dirección y Administración · Servidor_MONGE. Rama `codex/master-2027-g1` sobre `b504a44a`, cotejado con GitHub `main`. Trabajo aislado del cierre QA-001 y de D1. Sin cambios de aplicación en este punto.

La tabla de Stock muestra unidades físicas, reservadas, preparadas y disponibles por referencia y lote. La consulta por titular ya está segregada y el CSV filtrado comparte filas, pero carece del desglose de disponibilidad y no se puede filtrar por esos saldos. G1 añade ese filtro y completa el CSV filtrado, conservando el informe oficial en Excel, PDF y CSV. El criterio de disponibilidad sigue en `StockAvailability`, incluida la coincidencia entre reservas y preparación. Aplicación, pruebas y capturas pendientes.

**DEC-001.** Reanudar en la raíz central de Servidor_MONGE, cotejar GitHub y Forge, leer el expediente MASTER-2027 y recuperar `codex/master-2027-g1` en su worktree. Conservar los árboles de QA, D1 y demás entregas.

**DEC-002.** Primera acción, aplicar el filtro de disponibilidad al agregado existente de Stock y cotejarlo con CSV en dos titulares y una cuenta delegada. Registrar las pruebas antes de entregar el commit al coordinador. Mantener el trabajo parcial en la rama G1 y el desarrollo de pilotos fuera de esta entrega.
