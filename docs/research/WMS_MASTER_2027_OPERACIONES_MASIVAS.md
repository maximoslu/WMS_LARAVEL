
# MASTER-2027 · Bloque 7 · Descarga de albaranes de entrada

## Inicio · 29/12/2026 Madrid

Dirección y Administración · Servidor_MONGE · rama codex/master-2027-masivas sobre c15d8e36. El listado de Albaranes ya limita cada consulta a un cliente y abre la descarga individual desde Entradas. Las salidas usan un PDF calculado con su propio circuito. Este corte añade selección y empaquetado ZIP de documentos de entrada ya adjuntos, preservando los archivos tal como se descargan individualmente.

La revisión previa mostrará cliente, archivos, tamaños y resultado previsto. Alcance de 10 archivos y 50 MiB por descarga. El servidor comprobará el ámbito de cada entrada, reutilizará la autorización y el almacenamiento vigentes, y descartará el conjunto ante un archivo ausente o modificado. No hay movimientos ni una migración.

DEC-001. Cotejar equipo, entorno Git y Forge desde Servidor_MONGE. Conservar los worktrees de QA-001, cajas, tareas, picking, reposición y D1.

DEC-002. Continuar en WORKTREES/master-2027-masivas. Primera acción exacta. Reutilizar la autorización InboundNotices y GoodsReceiptDocumentStorage, añadir selección a Gestión de Albaranes e implementar descarga y auditoría del ZIP tras validación completa. Coordinar SQLite y MySQL. Publicar controles en esta rama. La integración y el despliegue corresponden a coordinación del mandato.
