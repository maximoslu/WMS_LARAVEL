# U03.5 · Reservas de mercancía

## Control 1 · Inicio · 14/12/2026 18:57 Madrid · Almacén / CASA

Repositorio maximoslu/WMS_LARAVEL. Checkout principal CASA D:/dev/WMS_LARAVEL, main local limpio en 59c25eb y 52 commits detrás de GitHub. Se conservan sus archivos ignorados y worktrees previos. TRABAJO no está disponible en este equipo. El relevo publicado identifica su checkout principal en 39d4212 con pendientes ajenos preservados.

Base del worktree aislado f604da8347330d416e9bd5aae06e9fe6225123cd, verificada con fetch y GitHub. Rama codex/ubika-u03-5. Documentación recuperada de 94a4e9aa211acc4ada02f609894fbfe94d9ae326. El relevo acredita Forge 85755153, SHA f604da8 y lote 57. /up responde 200 en este control. Consulta autenticada directa de Forge pendiente.

WSL 2 y Docker iniciados. Contenedor nuevo u03-5-mysql en 127.0.0.1:33320/wms_u035_test con imagen MySQL 8.4.13. Pendiente comprobar conexión y preparar dependencias. Se publican el informe vivo, los dos planes, SESSION_LOG.md, la memoria técnica y los informes del relevo. Código, pruebas, conciliación y despliegue U03.5 pendientes. Avance formal 18/91, U03 4/6. Saldo no visible.

DEC-001. Comprueba carpeta, Git y Forge desde CASA o TRABAJO y abre el worktree sobre la rama publicada codex/ubika-u03-5. Lee este informe y el control 5 de U03.4. Preserva los pendientes ajenos. Primera acción: trazar asignación, preparación, expedición aplicada, cambios físicos e importaciones para definir el contrato transaccional de reservas y disponibilidad común.

DEC-002. Publica el siguiente bloque revisado en la rama de desarrollo y actualiza el relevo. Repite al alcanzar un avance significativo, antes de operaciones prolongadas y como máximo cada diez minutos de trabajo efectivo cuando sea posible. Conserva un relevo recuperable al 20 % de saldo visible, detén desarrollo adicional al 10 % y emite el informe al 5 %. U03.6 queda pendiente.

## Control 2 · Modelo y saldo elegible · 14/12/2026 19:02 Madrid · Almacén / CASA

El control de inicio está publicado en 7d17a00. Git local solo tiene permiso de lectura; el conector autorizado como maximoslu publicó el relevo. La API de Forge confirma 85755153 terminado con SHA f604da8. El lote 57 y el SHA de current proceden del diagnóstico previo; salud HTTP 200 observada en esta sesión. El contenedor nuevo respondió MySQL 8.4.13 con el esquema wms_u035_test. Composer y npm instalaron desde los archivos de bloqueo.

Implementados el esquema aditivo, la marca de activación por cliente inicialmente vacía, el registro de eventos y el servicio de creación, modificación, liberación y cálculo de unidades elegibles. La reserva se serializa con el pedido y la partida; las pruebas focalizadas SQLite pasan 3/8. Archivos operativos: modelos StockReservation y StockReservationEvent, StockAvailability y StockReservations, migración 2026_12_14_150000 y StockReservationTest. La revisión de escrituras de stock mostró circuitos distintos para salida explícita, salida heredada, correcciones, reubicación y regularización. Pendiente integrarlos y acreditar preparación, cierre de remanentes, caducidad y conciliación. Todavía no hay rutas de reserva ni activación operativa.

DEC-001. Confirma el equipo, actualiza referencias, compara GitHub con Forge y preserva los cambios ajenos. Parte de este control en codex/ubika-u03-5. Primera acción exacta: integrar consumo de reserva con la transacción de aplicación de existencias por source_request_line_id y proteger el saldo de otras demandas en todos los caminos de expedición. Después, conectar cambios físicos, preparación, cancelaciones, interfaz y pruebas.

DEC-002. Publica el siguiente bloque en desarrollo antes de pruebas prolongadas y actualiza la documentación y el resumen compartido. Aplica la cadencia y los umbrales del control 1. Avance formal 18/91, U03 4/6. Saldo no visible.

## Control 3 · Salida, caducidad y cambios físicos · 14/12/2026 19:07 Madrid · Almacén / CASA

El modelo base se publicó en 5283074 con árbol idéntico al commit local 84f9248. MySQL 8.4.13 aislado pasa 3/8 sobre ese modelo. SQLite pasa 5/17 en este bloque, incluida salida parcial con conciliación del saldo y caducidad repetida. El primer intento de regresión de vistas encontró que faltaba el manifest Vite en el checkout nuevo. Sus resultados parciales no acreditan la regresión; repetir con el manifest compilado de la candidata.

Este control añade consumo físico de reservas durante aplicación de stock, liberación en cancelación o cierre, caducidad en el programador, protección ante bajas y ajustes, y continuidad de reservas en repartos y cambios de matrícula compatibles. Archivos: StockPallet, controladores de pedidos y reubicación, flujo y asignación de salidas, cancelación, StockReservations, StockAvailability, LogisticUnits, LotCanonicalizationService, StockBatchRelocationService, routes/console.php y StockReservationTest. Pendientes: verificación de corrección de salida ya aplicada, conciliación con preparación, interfaz, permisos, concurrencia real y regresión completa. Main y Forge continúan en U03.4.

DEC-001. Identifica equipo, preserva sus cambios y coteja GitHub y Forge. Lee estos controles y continúa desde codex/ubika-u03-5. Primera acción exacta: integrar disponibilidad común con las cargas registradas y exponerla en stock, pedido, trazabilidad y previsión. Completar las vías de corrección y someter la candidata a la matriz de pruebas.

DEC-002. Publica el siguiente avance antes del build y las suites. Actualiza el resumen compartido y el relevo. Avance formal 18/91, U03 4/6. Saldo no visible.

## Control 4 · Candidata para laboratorio · 14/12/2026 19:15 Madrid · Almacén / CASA

El control de integridad está publicado en 8c2e8f4. La candidata incorpora la consulta común de reservas y preparación confirmada, y muestra unidades físicas, reservadas, preparadas y disponibles en Stock y trazabilidad. Pedido interno permite reservar, revisar y liberar con la misma autorización que la gestión de líneas. El portal ve las reservas de su propio pedido y el saldo agregado de su cliente. Se añadió reversión de consumo durante la corrección autorizada de salidas. SQLite focalizado 6/22, incluido el solapamiento entre preparación y reserva y la denegación de escritura al portal. Archivos de esta fase: controladores y vistas de pedidos, stock y trazabilidad, disponibilidad y previsión, flujo de salidas, modelos y migración, web.php y pruebas. Ningún cliente activado.

Se publica antes de compilar Vite, ejecutar suite general y repetir MySQL con concurrencia real. Para recuperar una versión previa antes de activar clientes, conservar tablas y registros aditivos, desplegar el release anterior y comprobar que la activación siga vacía. Tras activar un cliente, suspender temporalmente los procesos afectados antes de usar código anterior. El código anterior desconoce los compromisos de stock; conservar esquema, eventos y movimientos y conciliar lo ocurrido durante la suspensión antes de reabrir. No ejecutar el down si ya existen reservas.

DEC-001. Confirma la base CASA o TRABAJO, los cambios ajenos, GitHub y Forge. Usa el árbol de esta candidata. Primera acción exacta: ejecutar el build Vite y usarlo para la suite general y la regresión MySQL aislada. Después ejecutar tests/Support/run-stock-reservations-concurrency-mysql.php en ese mismo laboratorio cuando la regresión haya terminado.

DEC-002. Publica el siguiente control con resultados y diff antes de integrar o desplegar. Avance formal 18/91, U03 4/6, saldo no visible.

## Control 5 · Corrección de vistas · 14/12/2026 19:19 Madrid · Almacén / CASA

El control 4 quedó en 678a1b3. El build Vite compiló 69 módulos. Se interrumpieron las primeras suite general y regresión MySQL tras detectar compilación Blade inválida en pedido y trazabilidad. Se corrigieron los delimitadores y se añadió cobertura de ficha y permisos del portal, división de matrícula reservada y cancelación. Pruebas focalizadas de reservas y composición pasan 12/100 en SQLite. El control solo modifica vistas, pruebas y esta evidencia. Los resultados completos deben obtenerse sobre este árbol. Main f604da8 y Forge 85755153.

DEC-001. Coteja CASA o TRABAJO, main, Forge y los pendientes ajenos. Continúa desde este control de codex/ubika-u03-5. Primera acción exacta: construir Vite y lanzar la suite SQLite y la regresión MySQL sobre la versión corregida, con directorios de almacenamiento separados. Probar concurrencia tras terminar la regresión MySQL.

DEC-002. Publica el resultado y revisa la trazabilidad de los cambios antes de integrar. Actualiza el resumen compartido. Avance formal 18/91, U03 4/6, saldo no visible.

## Control 6 · Reintento concurrente con lectura actual · 14/12/2026 19:23 Madrid · Almacén / CASA

El árbol publicado 98eef66 superó suite general SQLite 1.108/7.964 y Vite 69 módulos. MySQL 298 pruebas correctas y 2.477 aserciones; el único fallo fue el trigger del fixture StockImportTest que usa sintaxis de SQLite, ya registrado en U03.4. El primer escenario concurrente concedió una única reserva para dos pedidos. El reintento concurrente leyó el evento confirmado, pero la relación se resolvió dentro de una instantánea MySQL anterior al commit. En este control tanto el evento como su reserva se leen bajo bloqueo. El ejecutable de concurrencia ahora devuelve un código real de fallo si encuentra una excepción.

También se igualó la cifra de unidades disponibles del selector de artículos y analítica con Stock y trazabilidad, y se añadió una comprobación de carga registrada antes de cancelar una expedición en los clientes activados. Las pruebas focalizadas pasan 10/46. Acreditan reubicación con matrícula y series, reserva dividida y ajuste de stock repetido por el punto de entrada existente. El árbol cambia en StockReservations, GoodsDispatchWorkflowService, StockVariantCatalog, ClientInventoryAnalyticsService, la vista de reservas y los dos archivos de pruebas. Requiere repetir build, suite y regresión MySQL en el árbol final. La regresión MySQL excluirá el fixture SQL exclusivo de SQLite, que sí se ejecuta en la suite general.

DEC-001. Recupera este control desde codex/ubika-u03-5 y coteja carpeta, GitHub y Forge. Primera acción exacta: verificar ambos escenarios de concurrencia con dos procesos y repetir las dos suites sobre este árbol. Main f604da8 y Forge 85755153.

DEC-002. Publica el siguiente control antes de integrar, con cifras y revisión del diff. Avance formal 18/91, U03 4/6, saldo no visible.

## Control 7 · Validación previa a despliegue · 14/12/2026 19:25 Madrid · Almacén / CASA

Candidata operativa b926fe95a81307befc8aa6fa19014505e28b4271. Suite general SQLite 1.109 pruebas y 7.972 aserciones. MySQL 8.4.13 aislado 299 pruebas y 2.485 aserciones. Se excluyó únicamente el ensayo de importación con trigger escrito en SQLite; pasó en la suite general. Dos procesos concurrentes conceden solo 70 unidades de las 100 registradas a uno de dos pedidos. Dos procesos con la misma operación recuperan la misma reserva y un único evento. Vite final 69 módulos. El diff entre main y la candidata pasa git diff --check.

AC01 y AC03 acreditados con permisos, separación del lote de otro cliente y concurrencia. AC04 incluye tamaños reales, picos y división de matrículas. AC05 y AC06 cubren salida parcial, DECA y reintento de aplicación de existencias. AC07 cubre reparto y continuidad de matrícula y series de una reserva. AC09 conserva la discrepancia controlada en sus regresiones. No se activan clientes en el despliegue técnico.

DEC-001. Confirma la rama, el entorno y los cambios ajenos. Coteja f604da8 y Forge 85755153 antes de integrar. Primera acción exacta: ensayar la protección de la migración con una reserva y un movimiento posterior en el laboratorio. Publicar exclusivamente el árbol operativo de U03.5 por avance directo cuando se confirme la recuperación. Verificar el SHA activo, lote de migración, salud, servicio, ruta y programador por Forge.

DEC-002. Este control precede a la publicación de main. Deja el resultado de Forge y el cierre en el informe y el resumen compartido. Avance formal 18/91, U03 4/6, saldo no visible.

## Control 8 · Ensayo de recuperación · 14/12/2026 19:26 Madrid · Almacén / CASA

Sobre MySQL 8.4.13 ficticio, se volvió a ejecutar la concurrencia y se registró un movimiento posterior de +1 unidad. Antes y después del intento de reversión aditiva se observaron 101 unidades registradas, 70 reservadas, un evento de reserva y el movimiento de +1. La migración rechazó la reversión destructiva y conservó el lote de migración. Se verificó el procedimiento de recuperación que conserva el esquema y el historial.

DEC-001. Compara main f604da8 con Forge 85755153 y preserva los trabajos ajenos. El árbol operativo validado está en b926fe9 y los controles documentales permanecen en la rama de desarrollo. Primera acción exacta: integrar por avance directo solo los cambios de U03.5, esperar el despliegue y comprobar el SHA de current, migración, ruta, programación y disponibilidad en memoria.

DEC-002. Publica el cierre al obtener la evidencia productiva. Avance formal 18/91, U03 4/6, saldo no visible.

## Control 9 · Cierre técnico y cambio de equipo · 14/12/2026 19:30 Madrid · Almacén / CASA

**Producción.** GitHub main y codex/ubika-u03-5-release en 52fde39a54e087d009a532b3c3ff42caa1c50abd. Avance directo desde f604da8. Los 30 archivos operativos de la entrega coinciden con la candidata b926fe9. [Forge 85765338](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85765338) terminó por push en 45 segundos, a las 19:28:42 de Madrid. Confirmados SHA de current, ruta y caducidad cada cinco minutos en [15459355](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15459355). Confirmados por [15459376](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15459376) lote 58, ambas tablas, ruta, disponibilidad de 125 unidades elegibles y cero tras simular caducidad en memoria. /up y /login HTTP 200. Producción registra cero reservas y cero clientes activados. Las existencias productivas no se modificaron durante la comprobación.

**Operativa.** La reserva se vincula a cliente, pedido, línea y partida, con unidades reales y, cuando proceda, matrícula o números de serie. Las acciones internas se ejecutan en la ficha de pedido. Cada cambio, liberación, expedición, caducidad o redistribución genera un evento. Una salida solo consume las unidades físicas aplicadas de la demanda correspondiente, manteniendo stock_applied_at. La disponibilidad común cruza las reservas con la preparación confirmada, conserva stock_pallets como saldo y deja warehouse_pallets como dato físico independiente. Stock, portal, selector, previsión y trazabilidad muestran las cifras con sus permisos respectivos.

**Evidencias.** SQLite 1.109 pruebas y 7.972 aserciones. MySQL 8.4.13 299 pruebas y 2.485 aserciones, más los dos ensayos de concurrencia. El fixture de trigger SQLite se ejecutó en la suite general. Vite 69 módulos. La recuperación de laboratorio conservó 101 unidades registradas, 70 unidades reservadas, un evento de reserva y un movimiento posterior de +1 unidad. AC01, AC03, AC04, AC05, AC06, AC07 y AC09 quedan en el control 7. Las pruebas operativas se ejecutaron con datos ficticios. La inspección móvil de la ficha y las validaciones anteriores de impresora y lector siguen en seguimiento separado.

**Continuidad.** Avance 19/91 (20,88 %), U03 5/6 (83,33 %). Activación controlada por la marca stock_reservations_enabled_at del cliente, inicialmente vacía. Administración debe conciliar existencias y cargas abiertas antes de aprobar el primer piloto. Almacén probó el flujo con datos ficticios; la validación real corresponde al piloto. U02.5, las revisiones visuales anteriores y los pendientes históricos de infraestructura mantienen su seguimiento separado.

CASA principal D:/dev/WMS_LARAVEL en 59c25eb, rama main limpia, 53 commits por detrás de GitHub después de la entrega. Se preservaron tres commits locales históricos bbe359f, d7261bb y 8798015 y los archivos ignorados preexistentes. El estado actual de TRABAJO no fue verificado desde CASA. El relevo anterior registra TRABAJO en 39d4212 con seis archivos ajenos y otros pendientes previos. Los artefactos ficticios quedan locales e ignorados en el worktree de U03.5. Saldo no visible.

DEC-001. Identifica CASA o TRABAJO, ejecuta fetch, comprueba los pendientes y coteja main 52fde39 con Forge 85765338 y el diagnóstico 15459376. Consulta este control de codex/ubika-u03-5 y preserva los trabajos ajenos. Primera acción exacta en TRABAJO: Administración debe conciliar físicamente las partidas y cargas abiertas del cliente elegido para el piloto, contrastar las cifras en Stock y fijar responsables y procedimiento de recuperación antes de habilitar reservas.

DEC-002. Publica el siguiente relevo en una rama de desarrollo antes de operaciones prolongadas y aplica las cadencias y umbrales registrados en AGENTS.md. U03.6 requiere encargo explícito.
