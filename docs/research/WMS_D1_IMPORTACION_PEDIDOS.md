# MASTER-2027 · D1 · Importación de pedidos en Administración

## 29/12/2026 13:31 Madrid · Inicio

Dirección y Administración · Servidor_MONGE · rama codex/master-2027-d1 sobre main b504a44a. Forge 86986049 consta en el expediente QA-001. Árbol de trabajo separado. Expediente inicial sin código ni pruebas nuevas.

El portal dispone de importación XLSX acotada, validaciones de catálogo por cliente y detección de duplicados. Administración requiere elegir cliente, cargar Excel o CSV, revisar y corregir filas y confirmar borradores por el circuito ordinario. La operación usará el identificador de origen bajo un índice único por cliente. Las pruebas usarán datos ficticios. La preparación, la notificación de pedidos y la trazabilidad de stock mantienen sus operaciones ordinarias.

DEC-001. Cotejar equipo, Git, worktrees y última release de producción desde Servidor_MONGE. Conservar los trabajos de QA-001, PDA e inventario en sus respectivos árboles.

DEC-002. Continuar en WORKTREES/master-2027-d1. Primera acción exacta. Revisar OrderWorkbook, MerchandiseRequestCreationService y las reglas de validación de pedidos para implementar previsualización y confirmación de oficina. Guardar avances en la rama D1 y registrar pruebas, límites y reversión. La integración y el despliegue corresponden a coordinación del mandato tras la validación.

## 29/12/2026 13:43 Madrid · Candidata D1

- Pedidos → Importar pedidos ofrece plantillas CSV y Excel, carga por cliente activo, reconocimiento de cabeceras, validación de referencias y códigos alternativos, edición de filas e informe CSV de incidencias. Admite 500 filas y 2 MiB. Se aplican límites al contenido interno del XLSX. Las fórmulas reciben un error de validación.
- Los pedidos se agrupan por referencia. Se localizan destinatarios registrados del cliente. La fecha solicitada, si viene informada en formato AAAA-MM-DD, se conserva en las notas con aviso visible. La fecha operativa del pedido mantiene la semántica del alta ordinaria.
- La confirmación de Administración crea borradores mediante MerchandiseRequestCreationService. Bloqueo del cliente, restricción única por referencia y cliente, y correlación de auditoría para recuperar el mismo resultado tras una respuesta perdida. Transacción para el conjunto. Una incidencia impide confirmar el lote entero. La previsualización y el alta de borradores preservan stock, reservas y correo.
- Pruebas focales SQLite D1, 4 casos y 72 aserciones. La primera pasada conjunta detectó un argumento erróneo de la API de OpenSpout en el fixture de fórmula; se corrigió y el foco D1 pasó completo. Build Vite de 100 módulos, Pint de cambios y diff conformes.
- Chromium real 1366 y 390 px en LAB/MASTER-2027-D1 y escucha temporal 127.0.0.1:18126. Recorrido de Administración, corrección y descarga de incidencias, dos borradores de 3 y 2 unidades, reintento sin duplicado y frontera de Almacén HTTP 403. Auditoría final con 20 unidades físicas, 0 reservas, 0 movimientos y 0 trabajos en cola. Instancia temporal detenida. El navegador usó CSV y las pruebas automatizadas cubren XLSX.
- Guía añadida a Academia para Administración. D1 interpreta UNIDAD y PALÉ según el resolver vigente. La caja, el bulto y el detalle por lote/serie requieren ampliar el contrato del importador cuando corresponda a QA-001. Queda aceptación de hojas de oficina con formatos reales autorizados y el foco MySQL antes de integrar. La adaptación configurable de nombres de cabecera queda pendiente. El reconocimiento actual usa la plantilla y alias definidos.

DEC-001. Cotejar el HEAD de codex/master-2027-d1 con origin y conservar el trabajo de QA-001.

DEC-002. Continuar con el foco MySQL de D1 y regresiones relativas a pedidos, portal y Academia. El expediente se publica con el código en la rama D1. main, Forge y la instancia permanente se mantienen bajo coordinación de MASTER-2027.
