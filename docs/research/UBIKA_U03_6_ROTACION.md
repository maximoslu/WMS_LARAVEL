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

## Control 4 · Lectura actual y exclusión concurrente · 14/12/2026 19:50 Madrid · Almacén / CASA

El árbol f61852f pasó 1.114/8.009 en SQLite, 321/2.615 en MySQL y Vite con 69 módulos. El primer escenario persistente de concurrencia encontró dos preparaciones confirmadas sobre las mismas 100 unidades bajo REPEATABLE READ. La segunda transacción había abierto una instantánea antes del bloqueo. El control toma el bloqueo del cliente antes de bloquear la expedición y lee las preparaciones vigentes con uniones y bloqueos explícitos. También lee reservas, matrículas y series actuales mientras mantiene los bloqueos de las candidatas. El reensayo en MySQL rechazó la segunda preparación de dos pedidos en FIFO y en FEFO, preservó 100 unidades físicas y generó cero asientos. SQLite focalizado 15/83 tras el ajuste final de las relaciones.

Se verificó en SQLite ficticio la retirada y reaplicación de la única migración de rotación con configuración e historial vacíos. U03.5 permaneció aplicada. El down tiene salvaguarda si ya existe configuración o una confirmación persistida. La revisión de cierre U03 mantiene las evidencias anteriores de entradas, reubicación, inventarios, importación, restauración y DECA; los nuevos ensayos cubren la selección de dos pedidos, el motivo y permisos de excepción y el asiento esperado al expedir.

DEC-001. Coteja la rama con main 52fde39 y Forge 85765338; conserva los pendientes ajenos. Primera acción exacta: ejecutar el build definitivo, la suite SQLite y la regresión MySQL con los dos ensayos concurrentes sobre este árbol. Si superan, publicar el control previo y preparar la release independiente.

DEC-002. Publica el siguiente control antes de integrar. Avance formal 19/91, U03 5/6. Saldo inicial comunicado 58 %, lectura actual no visible.

## Control 5 · Candidata validada antes del despliegue · 14/12/2026 19:52 Madrid · Almacén / CASA

Árbol operativo validado 32c60c13267065cd9ddd44d028d8d1831ed85f89. Suite SQLite 1.114 pruebas y 8.009 aserciones. MySQL 8.4.13 321 pruebas y 2.615 aserciones. El fixture de trigger SQLite se ejecutó en la general. Ensayos reales FIFO y FEFO, cada uno con dos pedidos de 100 unidades y una única preparación confirmada, conservación de 100 unidades y cero movimientos. Las pruebas focalizadas cubren fechas y desempates, aislamiento de stock comprometido, matrícula y series, motivo y permisos de excepción, reintento sin doble consumo y vínculo del movimiento a la auditoría. Vite 69 módulos.

Reversión ensayada en SQLite sin actividad, con retirada y reaplicación exclusiva de U03.6. En MySQL el down se negó a borrar dos clientes configurados y dos confirmaciones ficticias; quedaron 200 unidades y cero movimientos antes y después. Para volver a un release anterior, conservar el esquema y el historial; si hay clientes activados, detener temporalmente sus preparaciones y conciliarlas antes de reabrir con otra versión. U03.5 conserva su activación independiente.

DEC-001. Confirma los pendientes de ambos equipos y coteja main 52fde39 con Forge 85765338. Primera acción exacta: publicar solo los 19 archivos operativos de la candidata por avance directo de main. Esperar el despliegue automático, comprobar SHA, migraciones, /up, /login, rutas, colas, worker y programador y ensayar las políticas en memoria.

DEC-002. Publica el cierre al obtener la evidencia productiva. Avance acreditado 19/91, U03 5/6. Saldo inicial comunicado 58 %, lectura actual no visible.
