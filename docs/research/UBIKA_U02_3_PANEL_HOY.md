# U02.3 · Panel operativo Hoy

## Control 1 · Inicio · 14/12/2026 08:38 Madrid · Administración / TRABAJO

DEC-001. Checkout principal C:/DEV/WMS_LARAVEL_PORTATIL, repositorio maximoslu/WMS_LARAVEL, main local 39d4212 con seis archivos ajenos de correo y pruebas y otros cambios separados. Se preserva. Worktree aislado inc-002-trabajo/WMS_LARAVEL, rama codex/ubika-u02-3 desde e41beb9, informe U02.2 control 9. GitHub confirma main y release en 795fcac. Forge presenta el mismo SHA como desplegado en 85694572. La base funcional de desarrollo coincide con main. CASA queda sin verificar. Vendor y node_modules presentes, sin .env ni caché de configuración.

DEC-002. Saldo inicial comunicado 36 %. Preparar relevo al 20 %, detener desarrollo adicional al 10 % e informar de inmediato al 5 %. Avance formal 12/91. Primera acción: ampliar dashboard y filtros existentes, verificar desde los enlaces el mismo conjunto de datos y publicar antes de pruebas prolongadas. Mantener el calendario y el ámbito de cada perfil. Avances publicables solo en desarrollo hasta comprobar candidata. No iniciar U02.4.

### Prompt de continuidad

DEC-001. Identifica CASA (D:/dev/WMS_LARAVEL) o TRABAJO (C:/DEV/WMS_LARAVEL_PORTATIL), y vincula cualquier worktree a su origen. Revisa cambios ajenos, fetch, SHA de main, rama codex/ubika-u02-3 y Forge. Lee AGENTS.md y el último control de este informe. Aísla el trabajo y verifica la base de pruebas antes de usarla.

DEC-002. Publica cada bloque revisado y el control antes de pruebas prolongadas. Si se comunica 20 % o menos, prepara el relevo. Al 10 % detén desarrollo nuevo y al 5 % entrega inmediatamente el informe. Para U02.3 continúa desde el último control y actualiza ambos planes, memoria y registro. Mantén los pendientes históricos separados. Integra solo con aceptación, build y suite correctos y verifica Forge y producción en lectura. U02.4 queda para otro encargo.

Base y relevo verificados. El panel existente y su agenda serán el punto de entrada.

## Control 2 · Indicadores y listados enlazados · 14/12/2026 · Administración / TRABAJO

Dashboard y filtros implementados. Pedidos pendientes hoy en estado pendiente, preparados con carga registrada y confirmada en una salida abierta, expedidos por primera salida registrada en la fecha civil de Madrid. Próximas llegadas y salidas según bookings aprobados/planificados en siete fechas de calendario incluida hoy; mixtos se incluyen en ambos tipos. Incidencias de entrada marcadas y sin cancelación, disponibles para almacén y perfiles superiores. La cuenta sin empresa no obtiene indicadores. Se reutilizan las consultas del destino, filtros U02.2, agenda existente, CSS de Hoy y navegación. Los avisos sin leer conservan su propio bloque. Pint y diff comprobados. Publicación de código y pruebas antes de ejecutarlas. Próximo paso: suite focalizada, MySQL, navegador y candidata; producción aún en 795fcac/85694572. Aplicar DEC-001 y DEC-002 de control 1.

## Control 3 · Regresiones focalizadas y límites de fecha · 14/12/2026 · Administración / TRABAJO

Primeras ejecuciones detectaron aserciones heredadas que esperaban «pendiente» para avisos, una relación incorrecta en la fixture y el día final de agenda excluido por el formato SQLite. Se corrigieron etiquetas de las pruebas, fixture y límite superior exclusivo del día siguiente (sin aplicar funciones a la columna en la agregación). Los listados explicativos usan sus filtros de fechas existentes. Laboratorios ficticios preparados, SQLite visual en copia propia y MySQL 8.4 en puerto 33311 exclusivamente local. Siguiente paso: validar la corrección focalizada, MySQL y navegador. Main/Forge mantienen la base. DEC-001 y DEC-002 de control 1.

## Control 4 · Aceptación focalizada y candidata · 14/12/2026 · Administración / TRABAJO

SQLite: 92 pruebas y 973 aserciones, incluye buscador global, navegación, tablas de U02.2, notificaciones y bookings. MySQL 8.4.13: 2 pruebas, 92 aserciones; contrastados los seis indicadores con sus listados bajo los cuatro roles, dos empresas, fecha límite de agenda, límites UTC del día Madrid, carga confirmada, cero/unidad y cuenta sin empresa. En navegador con datos ficticios se recorrieron los seis enlaces y se verificó la adaptación a 390 px, incluido el destino de Pedidos preparados. Se corrigió el contraste del encabezado de los indicadores con el tema claro U01. Capturas en evidencias-u02. Siguiente paso: candidata con código y pruebas sobre 795fcac, suite general y build único; refrescar GitHub y Forge antes de integrar. Main/Forge aún en U02.2.

## Control 5 · Candidata verificada y despliegue en curso · 14/12/2026 · Administración / TRABAJO

Candidata fab0b6da65e49d03d9d148d7a07ce59651d56cd7 publicada en codex/ubika-u02-3-release y confirmada en main por avance directo sin fuerza desde 795fcac. Build Vite correcto; suite definitiva 1.082 pruebas, 7.581 aserciones. Diff revisado de 13 archivos de aplicación/vistas/estilos/pruebas, sin rutas ni cambios de infraestructura. GitHub sin PR abiertas a main en la comprobación previa; Forge 85694572 vigente antes del push. Nuevo despliegue automático 85696959 muestra el SHA y estado Deploying. Punto de relevo: confirmar activación, salud y panel Hoy con sus seis destinos. Verificar buscador y tablas en lectura. Avance formal 12/91 hasta completar.

## Control 6 · Cierre verificado · 14/12/2026 08:52 Madrid · Administración / TRABAJO

**U02.3 cerrada. Avance global 13/91 (14,29 %) y 2/16 entregas cerradas.** Main y codex/ubika-u02-3-release apuntan a fab0b6da65e49d03d9d148d7a07ce59651d56cd7. Forge 85696959 corresponde a ese SHA y quedó Deployed desde main. En sesión autorizada de producción se observaron las seis tarjetas de Hoy y se recorrieron los destinos: los seis totales coincidieron. Se comprobó el estado vacío con filtros en Bookings, el enlace al calendario, el buscador global con una consulta no sensible y la continuidad de las cinco tablas U02.2. /up y /login HTTP 200. Operaciones de lectura exclusivamente.

Criterios funcionales: pendientes por estado actual; preparados al menos con una carga real totalmente confirmada en una salida abierta, incluidos pedidos parciales que cumplen el criterio; expedidos por primera expedición registrada en la fecha civil de Madrid. Próximas llegadas y salidas según siete fechas desde hoy inclusive, bookings aprobados o planificados; un mixto aparece en el listado de ambos tipos. Solo se ofrecen incidencias de entradas marcadas no canceladas y a perfiles internos. Cliente sin empresa muestra indisponibilidad. El monitor de avisos sin leer queda separado. Las consultas agregan en SQL y delimitan el rango de agenda con límite final exclusivo para aprovechar las columnas de fecha sin convertirlas. Ninguna regla de estados, inventario ni expedición fue modificada.

Evidencia. SQLite focalizada 92/973, MySQL 8.4.13 2/92, suite general 1.082/7.581, Vite correcto. Capturas ficticias de escritorio y móvil 390 px en evidencias-u02. La primera pasada detectó el límite SQLite del último día y aserciones heredadas del texto de avisos; corrección validada antes del despliegue. Producción sin migraciones ni cambios de dependencias.

DEC-001. TRABAJO conserva los seis archivos ajenos en el checkout principal 39d4212. Worktree aislado inc-002-trabajo/WMS_LARAVEL, base documental e41beb9 y base funcional 795fcac. Los logs, las dos bases ficticias visuales y el volumen de pruebas quedan locales en TRABAJO; los cambios y capturas necesarios están publicados. El servidor Laravel, Vite y el MySQL propio de U02.3 se detuvieron. CASA local no verificada. DEC-002. Siguiente acción para CASA: confirmar carpeta, revisar cambios pendientes, ejecutar git fetch y cotejar origin/main, origin/codex/ubika-u02-3 y Forge 85696959. Leer este control; los asuntos históricos de colas, alias Forge y exportadores SQL siguen en su seguimiento. U02.4 queda para otro encargo.
