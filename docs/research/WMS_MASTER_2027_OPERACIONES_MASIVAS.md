
# MASTER-2027 · Bloque 7 · Descarga de albaranes de entrada

## Inicio · 29/12/2026 Madrid

Dirección y Administración · Servidor_MONGE · rama codex/master-2027-masivas sobre c15d8e36. El listado de Albaranes ya limita cada consulta a un cliente y abre la descarga individual desde Entradas. Las salidas usan un PDF calculado con su propio circuito. Este corte añade selección y empaquetado ZIP de documentos de entrada ya adjuntos, preservando los archivos tal como se descargan individualmente.

La revisión previa mostrará cliente, archivos, tamaños y resultado previsto. Alcance de 10 archivos y 50 MiB por descarga. El servidor comprobará el ámbito de cada entrada, reutilizará la autorización y el almacenamiento vigentes, y descartará el conjunto ante un archivo ausente o modificado. No hay movimientos ni una migración.

DEC-001. Cotejar equipo, entorno Git y Forge desde Servidor_MONGE. Conservar los worktrees de QA-001, cajas, tareas, picking, reposición y D1.

DEC-002. Continuar en WORKTREES/master-2027-masivas. Primera acción exacta. Reutilizar la autorización InboundNotices y GoodsReceiptDocumentStorage, añadir selección a Gestión de Albaranes e implementar descarga y auditoría del ZIP tras validación completa. Coordinar SQLite y MySQL. Publicar controles en esta rama. La integración y el despliegue corresponden a coordinación del mandato.

## Candidata · 29/12/2026 Madrid

- Administración puede marcar varios adjuntos de entrada en la página de Albaranes de un cliente. La revisión identifica cliente, número de archivos, total y nombres dentro del ZIP. Se admiten PDF, JPG y PNG con 10 documentos y 50 MiB de originales por paquete.
- Se conserva el acceso individual. La selección queda ligada a usuario, cliente y sesión durante 15 minutos. La confirmación vuelve a resolver el ámbito de cada aviso y coteja contenido y nombre. Un archivo ausente, cambiado o fuera del ámbito invalida el conjunto. El ZIP temporal se entrega como descarga privada y se elimina al terminar. La auditoría registra cliente, actor e IDs. Reintentar puede registrar otra descarga del mismo conjunto sin repetir operaciones de inventario.
- SQLite focal, 5 pruebas y 85 aserciones. Cubre originales de almacenamiento actual y anterior, rechazo de roles y cliente cruzado, pérdida de ámbito por nave, sesión ajena o caducada, límite y cambios entre revisión y descarga. Build Vite de 100 módulos, Pint y diff conformes.
- Chromium real 1366 y 390 px en LAB/MASTER-2027-MASIVAS. Se descargaron dos adjuntos ficticios y se compararon sus bytes con los originales. Quedó fuera el tercer documento de otro cliente y Almacén recibió HTTP 403. Tres entradas intactas, un evento de auditoría con dos IDs, cero reservas, movimientos o cola. Capturas y ZIP ficticio locales. Servidor temporal detenido.

La comprobación productiva de lectura debe cotejar main, Forge, salud, login y activos. En una sesión autorizada de Administración, abrir Gestión de Albaranes, filtrar un cliente y verificar las casillas y el enlace de Academia. Las selecciones de descarga y la comprobación de archivos se prueban en la instancia permanente con datos ficticios. El corte no requiere migración y puede revertirse devolviendo el código anterior.

DEC-001. Cotejar el HEAD de codex/master-2027-masivas y main antes de promover. DEC-002. Registrar el foco MySQL y el estado de integración. El primer corte cubre adjuntos de entrada. Salidas y las demás operaciones masivas quedan en la cola del mandato.

## Cierre de laboratorio

CENTRAL-003C MySQL aislado, 61 pruebas y 634 aserciones. Cubre descarga masiva, Gestión de albaranes, documentos del portal y Academia. Log local LOGS/CENTRAL-003C/mysql/20261229-142043-focus-652cf3137ec8.txt. Motor detenido y guarda liberada. La inversión del diff en un índice independiente recuperó el árbol 9d6d6391 de c15d8e36.

Código del corte 471bc723 en codex/master-2027-masivas. Candidata verificada para revisión e integración. La publicación y el cotejo productivo corresponden a coordinación. Mantener sin cambios los documentos y el registro de auditoría si se revierte el código.

## Segundo corte · CSV de pedidos seleccionados

Servidor_MONGE · Administración · 29/12/2026 Madrid. Rama codex/master-2027-masivas-pedidos, base 8813327f, worktree master-2027-masivas-pedidos. El listado de pedidos ofrecerá una selección discontinua para revisar y descargar un CSV con hasta 50 pedidos de un cliente. El formato reutiliza el CSV filtrado de oficina.

DEC-001. Cotejar ese árbol y conservar las otras ramas. La publicación se limita a la rama de desarrollo.

DEC-002. Primera acción exacta. Reutilizar las columnas del CSV de oficina y el alcance de pedidos. Añadir selección entre páginas, una revisión breve y comprobación íntegra antes de responder con el archivo. Verificar permisos y filas con PHP aislado y Chrome en escritorio y móvil. Pendiente implementación y pruebas.
