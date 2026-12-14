# U03.6 · FIFO, FEFO y excepciones autorizadas

## Control 1 · Inicio · 14/12/2026 19:34 Madrid · Almacén / CASA

Checkout principal D:/dev/WMS_LARAVEL en 59c25eb, rama main limpia, 53 commits detrás de GitHub. Se conservan los commits exclusivos bbe359f, d7261bb y 8798015 y los archivos ignorados. TRABAJO queda sin inspección actual desde CASA. Relevo 8ece95a en codex/ubika-u03-5. Base comprobada 52fde39a54e087d009a532b3c3ff42caa1c50abd, Forge 85765338 terminado, diagnóstico 15459376 con lote 58 y cero activaciones o reservas; salud 200. Worktree aislado en CASA, rama codex/ubika-u03-6.

Contenedor nuevo u03-6-mysql para MySQL 8.4.13 en 127.0.0.1:33321/wms_u036_test. Políticas, pruebas, integración y despliegue pendientes. Avance 19/91, U03 5/6. Saldo inicial comunicado 58 %, lectura actual no visible.

DEC-001. Identifica CASA o TRABAJO, coteja carpeta, GitHub y Forge, y conserva los cambios ajenos. Parte de codex/ubika-u03-6. Primera acción exacta: revisar propuestas y confirmación de carga, las asignaciones antiguas, las posiciones y la disponibilidad de U03.5 para incorporar una única política optativa por cliente.

DEC-002. Publica antes de pruebas largas, builds y despliegue. Actualiza el informe, planes, sesión, memoria y resumen compartido. Respeta los umbrales comunicados y deja la activación del piloto U03.5 a Administración. U04 queda fuera de esta entrega.

## Control 2 · Modelo, selección y auditoría · 14/12/2026 19:43 Madrid · Almacén / CASA

El inicio está en f7d0aea. Se configuró la política por cliente con valor nulo inicial, manteniendo el circuito histórico y la activación de reservas independiente. FIFO ordena por entrada e identificador. FEFO ordena por caducidad válida, entrada e identificador y relega fechas ausentes o desconocidas. La propuesta vive en el formulario de preparación y carga. La confirmación protege las partidas, aplica disponibilidad de U03.5, comprueba posición y serie y exige Administración y motivo para apartarse del orden entre partidas compatibles. Auditoría enlaza la propuesta y la carga definitiva, y el movimiento efectivo lleva la referencia a la política. No hay necesidad acreditada para LIFO.

Código en modelos Client y GoodsDispatch, StockRotation y sus opciones físicas, disponibilidad, flujo y asignación de salidas, controladores, formularios y migración 2026_12_14_160000. StockRotationTest comprueba políticas, permisos, excepción repetida, stock reservado, pico matriculado y serie, movimiento y compatibilidad histórica. La ejecución focalizada dio 14 correctas y un fallo de la vista heredada de reservas por falta de manifest Vite en el checkout nuevo. El primer escenario marcado se corrigió usando claves de matrícula en una colección base. Pendientes build, concurrencia real, suites y verificación productiva.

DEC-001. Coteja CASA o TRABAJO, GitHub y Forge, preservando trabajos ajenos. Continúa en este control de codex/ubika-u03-6. Primera acción exacta: verificar la serialización de dos confirmaciones reales en MySQL aislado, afinar la protección de picos y preparar el build.

DEC-002. Publica el siguiente bloque antes de las suites y el despliegue. Avance acreditado 19/91, U03 5/6. Saldo inicial comunicado 58 %, lectura actual no visible.

## Control 3 · Candidata antes del build y de las suites · 14/12/2026 19:46 Madrid · Almacén / CASA

El control técnico está publicado en 9882c04. La candidata bloquea las partidas candidatas antes de consultar preparaciones, conserva el asiento del libro en la aplicación física y usa el mismo orden para proponer partidas en la pantalla de almacén. Si una carga previa tomó unidades sueltas sin identificar posiciones, solicita identificar los picos en vez de reasignar una posición dudosa. Se distinguen fechas válidas y desconocidas. StockRotationTest pasa 5 pruebas y 37 aserciones en SQLite. El ensayo nuevo de MySQL fuerza a competir dos pedidos por una sola partida para cada política. Faltan resultados del build final, suite general, hechos de concurrencia y regresión MySQL.

DEC-001. Coteja la rama y main 52fde39 con Forge 85765338; conserva el trabajo local de ambos equipos. Primera acción exacta: construir Vite, ejecutar suite general y regresión MySQL con archivos separados, y ejecutar el ensayo de concurrencia después de la regresión MySQL en wms_u036_test.

DEC-002. Publica la validación antes de integrar, y el resultado del diagnóstico antes de dar cierre. Avance acreditado 19/91, U03 5/6. Saldo inicial comunicado 58 %, lectura actual no visible.
