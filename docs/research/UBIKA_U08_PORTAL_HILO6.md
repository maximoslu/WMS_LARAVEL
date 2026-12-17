# U08 · Portal del cliente · Hilo 6

## 17/12/2026 · Inicio · Administración / TRABAJO

Worktree aislado de maximoslu/WMS_LARAVEL, rama codex/ubika-u08-portal-hilo6, base conjunta af365bb5e21a215058dc53fc6e19ae3f466767a3 verificada en GitHub. Main remoto 5f85a0ad1ca80e5fb593cde2ab474a3879406e50, ancestro a 47 commits de la conjunta. El informe de Hilo 2 acredita Forge 85939083 en ese main. Consulta actual de Forge redirige a acceso y /up devuelve 200. Principal TRABAJO 39d4212 con seis archivos versionados y demás pendientes ajenos preservados. CASA sin acceso directo.

Revisados el maestro, memoria, registro de sesión y relevo U05.5. La base ya ofrece stock por partida, alta manual y consulta de pedidos, booking y albaranes. Los avisos de entrada U05 son administrativos. Siguiente paso: construir inicio de cliente y acceso a los recorridos U08 con pruebas ficticias. PHP 8.4.22 con PDO SQLite y MySQL; dependencias instalándose en el worktree. Pruebas pendientes. Fuera de la ventana de producción.

> DEC-001. Identifica CASA/TRABAJO por carpeta y repositorio, preserva cambios, coteja rama, SHA, GitHub y Forge y usa el worktree aislado.
>
> DEC-002. Lee este informe, SESSION_LOG.md, el maestro y la memoria. Mantén publicados los puntos probados en la rama. Primera acción exacta: revisar el contrato de avisos y los alcances de cliente antes de construir el inicio. Mantén U08 fuera de main y Forge.

## 17/12/2026 11:02 Madrid · Inicio y recorridos funcionales

Inicio de cliente en dashboard con el total físico solo si el cliente ya tenía permiso, pedidos pendientes/en preparación/parciales, citas de entrada o mixtas de los próximos siete días, incidencias con albarán y últimos movimientos de entrada/salida del libro. Se conservan el resumen de Hoy, Stock, pedidos, mensajería y las descargas existentes. Destinatarios de entrega con alta, edición, eliminación y traslado de la dirección al formulario existente. El portal muestra avisos administrativos propios y permite comunicar una llegada mediante Booking. U08.3, importación Excel y U08.5 continúan pendientes.

Pruebas de portal SQLite: 3 pruebas, 88 aserciones. Dos clientes con documentos, stock, pedidos, agenda y movimientos distintos. Edición y eliminación de destinatarios y preselección de direcciones ajenas rechazadas. Vite: 80 módulos. Próximo control: suite completa, foco MySQL, Pint y evidencia Chrome. Se publican solo cambios de esta rama. Consulte SESSION_LOG.md para los comandos y el punto de reanudación.

## 17/12/2026 11:10 Madrid · Regresión de agenda y captura

Restaurados la agenda semanal propia y los avisos por módulo en el nuevo inicio. La agenda semanal conserva las reservas operativas de toda la semana, incluidas las salidas y las citas pasadas vigentes. El indicador de llegadas conserva su propio intervalo de siete días hacia delante. Regresión dirigida: 5 pruebas, 14 aserciones. MySQL 8.4.13 en Docker de uso exclusivo: 3 pruebas, 88 aserciones. Suite Laravel final en curso.

Chrome autenticado con dos clientes ficticios. Escritorio 1440 px y móvil 390 px, agenda expandida y sin desbordamiento. Evidencias [Atlas](evidencias/u08-portal-hilo6/portal-escritorio-atlas.jpg) y [Litoral](evidencias/u08-portal-hilo6/portal-movil-litoral.jpg). Stock, seguimiento, alta manual, destinatarios, avisos y albaranes respondieron correctamente en ambas sesiones.

## 17/12/2026 · Validación de acceso y cotejo de Forge

La candidata protege las nuevas rutas para cuentas activas de cliente y excluye las desactivadas del resumen nuevo y de la reutilización de destinatarios, incluso con una sesión previa. SQLite y MySQL 8.4.13 verifican el caso añadido: 3 pruebas y 91 aserciones en cada motor. La revisión de 2FA, equipo y permisos delegados se mantiene en U08.5. La vista de despliegues autenticada de Forge mostró 85939083 en estado Deployed, desde main, con SHA corto 5f85a0a, coincidente con GitHub. No se ejecutó ningún comando ni despliegue en Forge.

## 17/12/2026 11:28 Madrid · Cierre de la candidata

**Entrega.** U08.1 verificada en laboratorio. El inicio muestra palés almacenados cuando ese total está habilitado para el cliente, pedidos activos, llegadas previstas para los próximos siete días, incidencias con albarán y las últimas entradas y salidas del libro. Conserva la agenda semanal, los avisos sin leer y los indicadores de Hoy. El laboratorio carece de un circuito de devoluciones publicable y el portal omite su indicador.

**Primer tramo de U08.2.** Reutiliza stock por referencia y partida, alta manual, estados del pedido, agenda y albaranes de entrada y salida. La agenda de destinatarios permite guardar, editar y quitar direcciones. Al crear un pedido desde un destinatario se copia la dirección al formulario. Los pedidos guardados conservan su propia dirección. El portal muestra avisos de entrada registrados por Administración sin exponer sus notas y enlaza la solicitud de cita existente. La creación de avisos operativos con líneas sigue en Administración. Excel queda pendiente, incluidos los errores por fila y la prevención de duplicados. U08.5 conserva 2FA y permisos delegados.

**Demostración.** Entra como Atlas Distribución para consultar 84 palés, tres pedidos activos, dos llegadas y una incidencia. Abre un pedido, consulta el lote desde Stock y descarga el albarán propio desde la incidencia. En Destinatarios, crea un pedido con una dirección ya guardada. En Avisos de entrada, abre la solicitud de cita. Repite con Litoral Suministros, que tiene 35 palés, dos pedidos, una llegada y ninguna incidencia comunicada. Las cifras proceden de datos ficticios persistidos por los modelos de aplicación. [Atlas, escritorio](evidencias/u08-portal-hilo6/portal-escritorio-atlas.jpg) · [Litoral, móvil](evidencias/u08-portal-hilo6/portal-movil-litoral.jpg).

**Pruebas.** Laravel general en SQLite: 1.239 pruebas en la pasada de integración. La repetición sobre el código final en cinco lotes sin solapamiento dio 1.239 pruebas y 10.491 aserciones, sin errores ni fallos. Foco final U08: 3 pruebas y 91 aserciones en SQLite y otras 3 y 91 en MySQL 8.4.13. Se acreditaron filtros de stock, pedidos y avisos, documentos directos, destinatarios ajenos y cuentas desactivadas. Vite 80 módulos. Pint de los PHP de U08 y diff del alcance conformes. Pint global señala tres archivos de la base sin cambios en U08: ConfirmGoodsDispatchLoadingRequest.php, UpdateMerchandiseRequestLinesRequest.php y GoodsDispatchWorkflowService.php.

**Estado compartido.** Código publicado 858c7a768871b54be3e028a003070dd060323532 en codex/ubika-u08-portal-hilo6. Main en GitHub 5f85a0ad1ca80e5fb593cde2ab474a3879406e50 y [Forge 85939083](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85939083) cotejados directamente, estado Deployed desde main. La salud pública respondió HTTP 200. La conjunta af365bb5e21a215058dc53fc6e19ae3f466767a3 añade 47 commits a ese main y es la base exacta de U08. La rama U08 queda fuera de main y Forge.

**Estado de TRABAJO.** Worktree C:/Users/jorge/.codex/worktrees/ubika-u08-portal-hilo6/WMS_LARAVEL, Git común C:/DEV/WMS_LARAVEL_PORTATIL/.git. Principal en 39d4212, 143 commits por detrás de main remoto y con los mismos seis archivos modificados y pendientes sin seguimiento que al inicio. CASA no es accesible desde TRABAJO. Código, pruebas, registro y capturas están en GitHub. Solo los artefactos descartables del laboratorio, datos ficticios, guiones y logs quedan bajo storage/logs del worktree. El servidor de demostración y el MySQL dedicado están detenidos. El entorno de demostración de TRABAJO se puede recuperar ejecutando storage/logs/u08-lab.ps1 desde el worktree.

### Relevo autónomo

> DEC-001. Identifica el equipo antes de editar. CASA usa D:/dev/WMS_LARAVEL y TRABAJO usa C:/DEV/WMS_LARAVEL_PORTATIL. En un checkout aislado identifica su Git común. Lee este registro, SESSION_LOG.md, memory/projects/ubika-maximo.md y el maestro. Comprueba los pendientes, remoto, rama, SHA, GitHub y Forge de solo lectura y valida el entorno de pruebas. Conserva los cambios de ambos equipos y no reconstruyas lo ausente por suposición.
>
> DEC-002. Mantén un punto de control con fecha de Madrid, alcance, rama, SHA, archivos, decisiones, pruebas, pendientes y primera acción. Actualiza el registro, la sesión, la memoria y el resumen compartido después de cada avance significativo y antes de tareas largas. Reserva capacidad para el relevo. Si la sesión se interrumpe, detén ediciones en un punto seguro y publica solo el avance recuperable de la rama; si queda local, indica ruta y forma de transferirlo. Conserva el trabajo ajeno, emite el informe de relevo completo y evita repetir controles acreditados, exponer datos o iniciar otra entrega. U08 sigue fuera de main y Forge.
>
> Primera acción en CASA: ejecutar git fetch origin codex/ubika-u08-portal-hilo6, cotejar el SHA publicado y abrir la referencia en un worktree limpio. Revisar las dos capturas y contrastar el recorrido con Dirección y Almacén. Si Jorge encarga continuar U08.2, definir el contrato de Excel, sus errores por fila y la identidad de duplicado antes de implementar. Mantener devoluciones y 2FA en sus entregas asignadas.

## 17/12/2026 12:52 Madrid · Reapertura U08.2 · Hilo 6

Administración / TRABAJO. Worktree de C:/DEV/WMS_LARAVEL_PORTATIL/.git, ee6ccdb local y remoto, limpio. Principal 39d4212 con seis cambios versionados ajenos y otros pendientes. CASA inaccesible. GitHub main 5f85a0a y Forge 85939083 Deployed cotejados directamente, /up HTTP 200. PHP con PDO SQLite/MySQL y Zip, Node 22; sin .env ni caché de configuración. Hilo 5 a872fee publica inventarios, sin contrato de devoluciones disponible en esa rama. Primera acción: construir Excel con preparación de borradores, validación de filas y confirmación idempotente. Abrir la interfaz de devoluciones solo como punto de entrada informativo mientras falta U07.4–U07.6.

> DEC-001. Comprueba equipo, remoto, base, Forge, trabajo ajeno y laboratorio. Recupera esta rama desde GitHub.
>
> DEC-002. Preserva el worktree, publica cada bloque validado, actualiza informe, sesión y memoria y reserva capacidad para el relevo. U08 sigue fuera de main y Forge.

## 17/12/2026 13:25 Madrid · Autoservicio y contrato de devoluciones

Excel agrupa por código de pedido de cliente y crea borradores tras previsualizar y confirmar. El navegador confirmó 3 filas de Atlas como 2 borradores. La regresión focal verificó las filas físicas, los duplicados por empresa, el stock ajeno y la revocación del token. Los avisos reutilizan el modelo y escritor de U05 y exigen cita propia, aprobada o planificada, con nave válida. Acreditado reintento sin entradas ni stock, y rechazo de artículo y cita ajenos. El centro agrupa incidencias comunicadas y notificaciones. Informes de stock reutilizados y exportación propia de movimientos físicos de 30 días.

Hilo 5 comunicó y publicó ClientReturns list/detail, código 0bf0ad0 y evidencia 551c06b. Se incorpora su candidata como dependencia trazable de la rama U08 para ensayar listado y detalle, y se preserva el alta en WMS interno. Siguiente control: unión de ramas solo en U08, foco integrado, suite, Vite, capturas y SHA a Hilo 3.
