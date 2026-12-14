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
