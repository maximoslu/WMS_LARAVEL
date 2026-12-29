# MASTER-2027 · D1 · Importación de pedidos en Administración

## 29/12/2026 13:31 Madrid · Inicio

Dirección y Administración · Servidor_MONGE · rama codex/master-2027-d1 sobre main b504a44a. Forge 86986049 consta en el expediente QA-001. Árbol de trabajo separado. Expediente inicial sin código ni pruebas nuevas.

El portal dispone de importación XLSX acotada, validaciones de catálogo por cliente y detección de duplicados. Administración requiere elegir cliente, cargar Excel o CSV, revisar y corregir filas y confirmar borradores por el circuito ordinario. La operación usará el identificador de origen bajo un índice único por cliente. Las pruebas usarán datos ficticios. La preparación, la notificación de pedidos y la trazabilidad de stock mantienen sus operaciones ordinarias.

DEC-001. Cotejar equipo, Git, worktrees y última release de producción desde Servidor_MONGE. Conservar los trabajos de QA-001, PDA e inventario en sus respectivos árboles.

DEC-002. Continuar en WORKTREES/master-2027-d1. Primera acción exacta. Revisar OrderWorkbook, MerchandiseRequestCreationService y las reglas de validación de pedidos para implementar previsualización y confirmación de oficina. Guardar avances en la rama D1 y registrar pruebas, límites y reversión. La integración y el despliegue corresponden a coordinación del mandato tras la validación.
