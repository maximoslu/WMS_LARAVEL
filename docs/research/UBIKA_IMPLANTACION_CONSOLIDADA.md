# MAXIMO WMS · Consolidación e implantación

## Relevo inicial · 20/12/2026 · Administración / TRABAJO

Worktree independiente con Git común C:/DEV/WMS_LARAVEL_PORTATIL/.git y remoto maximoslu/WMS_LARAVEL. Principal `39d4212` con seis cambios versionados y 3865 archivos no seguidos preservados. CASA no es accesible. Verificados GitHub main `3947f5f9af1fa2987ab704124aa622ecd39179d4` y Forge `86292287` Desplegado. PHP 8.4.29 local. Base de comparación del portal fijada antes de consolidar.

| Rama | SHA verificado |
| --- | --- |
| Navegación UX | `482089c087abf3d0ec77ae38594e2074b906b932` |
| Transporte | `ea9628211372680f1998d3770d7ba39139783918` |
| Portal | `c9ab73af853a2eee93627997f376b5645cd0d643` |
| PDA | `b174847b28c9d6d1f6eb796bf88740e0429820c9` |

## Contrato de regresión del portal de producción

Base `3947f5f`. Se cotejan destinos, métodos y middleware del clásico y se ensayan con dos clientes ficticios. El perfil delegado conserva únicamente sus permisos efectivos y el titular conserva su navegación clásica. Las puertas activas en la configuración efectiva deben cotejarse antes de promover.

| Área | Contrato que debe conservarse | Validación |
| --- | --- | --- |
| Acceso y seguridad | Login, logout, perfil, recuperación de cuenta y 2FA según inscripción. Invitado redirigido. | Pruebas de autenticación y seguridad, y formulario y sesión Chrome. |
| Inicio y menú | Inicio y sección de pedidos, stock, citas y documentos del titular. Delegado limitado a su menú autorizado. | Comparación de DOM, destinos y estados con los mismos roles en base y candidata. |
| Consultas y stock | Artículos, partidas, búsqueda, stock y exportaciones del propio cliente según permiso. | Pruebas de búsqueda, stock y acceso cruzado. |
| Entradas y albaranes | Mis albaranes, documentos de entrada, salida y descarga firmada con sus controles existentes. | HTTP de documento propio, ajeno y borrador. Cotejo de navegación y privacidad. |
| Pedidos y solicitudes | Listado, alta, borrador, seguimiento y citas según el circuito clásico. Devoluciones físicas mediante Entradas desde cliente. | Regresiones HTTP de pedidos, citas, recepciones y retorno al filtro. |
| Permisos individuales | Titular y delegado no ganan ni pierden concesiones. Nunca se amplía de forma masiva un permiso. | Comparar concesiones existentes y autorización por rol y cliente. |
| Notificaciones | Contador, lista, enlace y marcado dentro del usuario vigente. | Pruebas del centro de notificaciones y navegación. |
| Escritorio y móvil | Menú, buscador y accesos probados en los siete tamaños de OM-010. | Chrome real con cuentas, documentos y partidas sintéticas. |
| Funcionalidades optativas | Autoservicio disponible en código tras habilitación individual. Ningún piloto activado por defecto. Se conservan las puertas independientes de API, comprador, PDA y facturación. | Configuración efectiva en release, prueba de acceso apagado y validación de la única migración aditiva. |

Primer control siguiente. Consolidar las cuatro referencias en este worktree, cotejar el contrato de atribución por cliente/nave y ejecutar regresiones conjuntas y actualización aditiva con MySQL aislado. Antes de promover, verificar recuperación, condiciones operativas y huellas productivas por ámbito.

Reanudar con DEC-001, identificando CASA/TRABAJO, origen, rama, HEAD, pendientes, GitHub y Forge. Aplicar DEC-002 a los controles y preservar cambios ajenos. Aplicar DEC-003 en laboratorio y respetar la autorización condicionada de Dirección para la promoción.

## Controles de recuperación y preparación

- U00 del 20/12 a las 08:53:20 UTC. Paquete cifrado de 199.329.480 bytes autenticado de nuevo con age contra el destino privado de TRABAJO. La comprobación no materializó datos ni publicó la identidad. El acta de restauración real cubre 90 migraciones, 63 tablas, 21.696 filas, 132 relaciones y 915 documentos. El punto es anterior a la actualización de esquema de OM-009. Para este despliegue el retorno ordinario conserva la base actual y reaplica únicamente el código de la release anterior. [Acta de recuperación](https://github.com/maximoslu/WMS_LARAVEL/blob/1b233a9ed510491300f9568b9fa7e1d3c2255255/docs/research/UBIKA_HILO_MAESTRO_OM009.md).
- Producción activa en PHP 8.4.29 y MySQL 8.4.9 con 128 migraciones, cero pendientes y cero trabajos pendientes, reservados o fallidos recientes. Las puertas de autoservicio, facturación, PDA guiada, integraciones y comprador están cerradas. DECA conserva su valor activo. El control de transacción de sólo lectura coincide con el cierre anterior en las nueve tablas comparables, las 7.014 filas y las dos huellas específicas de EDELVIVES y TI-AUTOMOTIVE. [Lectura de control](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15744497).
- El mecanismo actual ejecuta migraciones durante la preparación de la release, activa el enlace y reinicia el worker. Forge conserva la release exacta 3947f5f con dependencias y assets. La tabla clients es InnoDB Dynamic y el preflight acredita ALTER y cero esperas de metadatos o consultas largas observadas. La siguiente lectura precede a la promoción. [Preflight de DDL](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15744617) · [Mecanismo de activación](https://laravel.com/forge/docs/sites/deployments#zero-downtime-deployments).
- En laboratorio se aplicó únicamente `2026_12_20_120000_add_portal_self_service_pilot_to_clients` de 128 a 129 migraciones, con un valor predeterminado 0. Se conservaron los clientes históricos y las huellas de once tablas de usuarios, saldos y operaciones. Un fixture aleatorio de ubicación del foco de Transporte se hizo determinista para evitar una colisión de código en MySQL. El cambio sólo afecta al test.

## Decisión estratégica

Factusol sigue como único emisor oficial. La prefacturación futura se aplaza y el código económico existente queda sin activación. Se preservan DECA y los circuitos documentales. Las devoluciones siguen en Entradas desde cliente. Monge se define en 2027, con integración progresiva prevista en 2028. [Maestro y alcance](../../MAXIMO_WMS_Plan_Ubika_2026-12-12.md).

## Evidencia conjunta

Laravel SQLite, **1.400 aprobadas y 14.180 aserciones**, con una omisión heredada. PHP 8.4.29. En el primer foco MySQL, 486 casos pasaron y el único fallo correspondió a una ubicación de fixture que coincidía por azar. El foco definitivo en la misma versión de código de aplicación, con el fixture corregido y pruebas de manifiestos, permisos y piloto, pasó **14 pruebas y 345 aserciones**. Cubre expediciones parciales, recogidas, DECA, el reintento de PDA, flujo clásico de recepción y aislamiento por cliente. Node **48/48**, Vite **89 módulos**, Pint y diff conformes.

Las 62 rutas clásicas seleccionadas coinciden por URI, método, destino y middleware. Chrome comparó **40 respuestas HTTP y 42 vistas** por versión con dos titulares y siete resoluciones. Las descargas de albaranes de entrada y salida se probaron con documentos ficticios y los accesos ajenos conservaron su rechazo. La versión anterior sobre la base ampliada repitió la misma matriz. El perfil delegado, los permisos, notificaciones y el veto efectivo del piloto se verificaron en las regresiones HTTP.

[Albaranes del titular a 1366 px](evidencias/implantacion-consolidada/portal-1366.jpg) · [Albaranes del titular a 390 px](evidencias/implantacion-consolidada/portal-390.jpg) · [Stock de Administración a 1366 px](evidencias/implantacion-consolidada/stock-1366.jpg).

La comparación web encontró un problema de foco al volver de móvil a escritorio con el menú abierto. El ajuste conserva el foco del control aunque el navegador ya haya ocultado el botón móvil antes del evento de cambio de ancho. Chrome repitió las 14 combinaciones de Administración y Almacén en siete resoluciones, incluyendo retorno de foco, permisos, búsqueda y filtros. La validación funcional de cada rama de origen se conserva para los recorridos de almacén y PDA. La aceptación con lector, etiquetas y equipo físico continúa abierta.

## Acta productiva · 20/12/2026 · Administración / TRABAJO

| Control | Resultado |
| --- | --- |
| Promoción | Push ordinario en avance rápido de `3947f5f` a `50f61a1e099c48e461c7897374f1cac1ec75ecb8`. Forge `86297324` Desplegado desde main. El SHA activo coincide con GitHub. |
| Implantación | Menú Transporte, navegación plegable, consulta de pedidos, albaranes y DECA por ámbito, control de piloto del portal y recuperación PDA. Forge preparó y activó la release sin pausa de mantenimiento. |
| Salud | 65 consultas HTTP 200 a `/up` y 65 a `/login` durante la promoción. Después de activar también respondió el inicio clásico de la PDA. |
| Navegación autenticada | Con la sesión autorizada de oficina se abrieron Hoy, Stock, Pedidos, Entradas, Salidas, Gestión de albaranes, Expediciones y DECA. La regresión por rol de Administración, Almacén, titular y delegado se acreditó en laboratorio. |
| Portal y documentos | `/mis-albaranes` y las rutas del portal redirigen al login en tráfico invitado. El portal clásico autenticado, los permisos individuales y los PDF propios se compararon en laboratorio con dos titulares y la misma base anterior y posterior. El control productivo acredita la conservación de las concesiones por huella y no empleó una sesión de un cliente real. |
| Conciliación | **13 tablas y 7.039 filas, cero diferencias**. Incluye partidas con cliente, artículo y ubicación, naves y ubicaciones vinculadas, reservas, movimientos, matrículas, series, cuarentena, entradas, pedidos y salidas. Las partidas de EDELVIVES y TI-AUTOMOTIVE coinciden por separado. Coinciden los datos previos de clientes y los campos de autorización de usuarios. |
| Esquema | Migración aditiva `2026_12_20_120000_add_portal_self_service_pilot_to_clients` aplicada. De 128 a **129 migraciones**, cero pendientes. El valor inicial es falso y el recuento productivo de pilotos activos es cero. |
| Puertas, colas y errores | Autoservicio, PDA avanzada, comprador, API de integración y facturación cerrados. DECA conserva su estado activo. Worker en ejecución, agenda cada minuto, cero trabajos pendientes, reservados o fallidos recientes. El log de Laravel no registró errores tras el build y Forge completó la activación. |
| Retorno | La release anterior se mantiene retenida y la prueba de compatibilidad sobre el esquema ampliado fue conforme. No hubo que revertir. Ante una incidencia crítica se restaura la release anterior conservando la columna aditiva y los datos. |

[Release de Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86297324) · [SHA de GitHub](https://github.com/maximoslu/WMS_LARAVEL/commit/50f61a1e099c48e461c7897374f1cac1ec75ecb8) · [Huella previa](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15744696) · [Huella posterior](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15744757) · [Control de errores](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15744783).

**Avance y relevo.** La implantación técnica no cierra tareas pendientes de aceptación. Quedan 29 cierres sobre las 79 tareas del alcance estratégico y 29 sobre las 91 tareas históricas. Administración conserva Factusol como emisor y las puertas de autoservicio sin activar. Almacén conserva la aceptación física PDA y el ensayo de recogida y expedición parcial con sus documentos y saldos conciliados. Principal TRABAJO y pendientes ajenos preservados. Worktree de validación limpio y laboratorios detenidos. CASA debe aplicar DEC-001 y DEC-002 antes de recuperar main en un worktree limpio. La siguiente decisión es autorizar un piloto nominal después de la aceptación física.
