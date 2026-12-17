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
