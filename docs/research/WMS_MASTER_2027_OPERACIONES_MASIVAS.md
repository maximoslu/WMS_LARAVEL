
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

En Pedidos, Administración fija el cliente y marca hasta 50 pedidos, aunque estén en distintas páginas de resultados. La selección se conserva en esa pestaña para la misma cuenta y cliente. Revisar selección CSV muestra la cantidad y las filas que se van a exportar. El CSV conserva el formato de oficina del listado, con Pedido, Fecha, Estado y Cliente.

La revisión dura quince minutos y vincula los datos del CSV a la cuenta y al cliente. La descarga recupera todos los pedidos con el mismo alcance y responde con el lote completo si los datos coinciden. Si cambia un valor exportado, se exige una revisión nueva. Si falta un pedido o queda fuera del cliente, se vuelve al listado para rehacer la selección. Los datos se leen de los pedidos existentes y el CSV se genera durante la descarga.

SQLite aislado, 81 pruebas y 634 aserciones. Se conciliaron los datos del CSV con el exportador filtrado, las selecciones mixtas, repetidas y fuera de límite, los cambios y las bajas después de revisar, el vencimiento y el aislamiento de cuenta. Incluye la regresión del circuito ordinario de pedidos. Evidencia local LOGS/MASTER-2027-MASIVAS-PEDIDOS/sqlite/20261229-151650-sqlite-c6bcfa6b4545.txt.

Chrome a 1.366 y 390 píxeles. En 15 pedidos de un cliente, se eligió un pedido de cada página y se cotejaron las dos filas del CSV. La tabla de revisión entra en ambas vistas, se pudo limpiar la selección y las rutas de revisión denegaron Almacén. Los 16 pedidos ficticios y los recuentos de reservas, movimientos, expediciones y cola conservaron sus valores. Evidencia local LAB/MASTER-2027-MASIVAS-PEDIDOS/browser-evidence.txt.

Candidata en la rama de desarrollo. Reversión validada en un índice Git aislado al árbol de 8813327f. Siguiente control, revisar la integración y verificar de nuevo los dos formatos CSV en el entorno autorizado.

## Integración del segundo corte

La rama de pedidos reúne 97d8d503 con d7c532bf, que incluye Servicios, la corrección de cabeceras D1, Alertas, Visor y UX. Los archivos del importador y sus pruebas coinciden byte a byte con d7c532bf, que incluye la corrección de cabeceras d5e7f6b. El lector de Servicios coincide con d7c532bf. Los cambios del corte conservan el CSV de pedidos seleccionados y el formato de oficina filtrado.

DEC-001. Trabajar en WORKTREES/master-2027-masivas-pedidos. Publicación de desarrollo en codex/master-2027-masivas-pedidos.

DEC-002. Punto anterior a MySQL. Verificar compilación Vite. Con la guarda CENTRAL-003C disponible, ejecutar selección CSV, tablas operativas, importador D1 y ZIP de albaranes en esquema ficticio. Registrar resultado, verificar reversión del delta sobre d7c532bf y publicar la candidata.

La combinación bd38b35e compiló 101 módulos Vite. MySQL CENTRAL-003C pasó 25 pruebas y 392 aserciones. El foco incluye OfficeOrderImportTest, MerchandiseRequestSelectionTest, UbikaOperationalTableTest y DeliveryNoteArchiveTest. El arnés retiró el esquema y la cuenta temporales y detuvo el motor. Evidencia local LOGS/CENTRAL-003C/mysql/20261229-152104-focus-4da4c374968b.txt.

Chrome de escritorio y móvil quedó acreditado en 97d8d503. La selección CSV mantiene la misma implementación en la combinación y la diferencia de estilos se limita a añadir sus clases al conjunto heredado. Se comprobó el reverso de la candidata sobre el árbol exacto de d7c532bf en un índice aislado. Siguiente control, suite general del árbol de integración.
