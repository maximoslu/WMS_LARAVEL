# U02.5 · Alertas y resolución

## Control 1 · Candidata en validación · 14/12/2026 · Almacén / TRABAJO

DEC-001. TRABAJO confirmado por C:/DEV/WMS_LARAVEL_PORTATIL y el remoto maximoslu/WMS_LARAVEL. Principal 39d4212 con cambios ajenos preservados, incluidos los seis de correo y pruebas. CASA no accesible. Worktree aislado C:/Users/jorge/.codex/worktrees/ubika-u02-5/WMS_LARAVEL, base 8d81eaf coincidente con GitHub main y Forge 85704814. Relevo de U02.4 9015ac0, control 7. El laboratorio de U02.5 usa dependencias copiadas y MySQL ficticio en localhost:33315.

Candidata 9d0e7e5 publicada en codex/ubika-u02-5. Hoy muestra el total de stock pendiente y enlaza el mismo filtro; reconocimiento y lectura no cierran eventos, los silencios vigentes se excluyen y las alertas resueltas se consultan por separado. Trazabilidad mantiene la resolución administrativa y muestra prioridad, estado, fechas y responsables registrados. Las incidencias de entrada enlazan el listado existente con ficha y edición autorizada. El centro de notificaciones sigue reflejando lectura. Suite general y medición MySQL en curso.

DEC-002. Avance formal 14/91, U02 4/5. Publicar controles y conservar la capacidad de relevo. Al 20 % preparar el relevo, al 10 % detener modificaciones adicionales y al 5 % entregar el informe. Si se interrumpe, conservar el trabajo en la rama publicada y mantener main fuera de la integración hasta acreditar los criterios. Los pendientes históricos de colas, alias Forge y exportadores SQL siguen separados.

### Prompt de continuidad

DEC-001. Identifica CASA (D:/dev/WMS_LARAVEL) o TRABAJO (C:/DEV/WMS_LARAVEL_PORTATIL), comprueba remoto, rama, cambios locales y commit. Lee AGENTS.md, memoria y los controles vigentes de U02.4 y U02.5. Haz fetch, coteja GitHub y Forge, y conserva cambios ajenos. Comprueba el laboratorio aislado antes de usarlo.

DEC-002. Continúa por el último control de U02.5, publica avances, actualiza ambos planes, memoria, registro y este informe. Reserva capacidad para el relevo y aplica 20/10/5 %. Verifica antes de contabilizar el cierre y deja un punto exacto de reanudación. Si queda incompleto, publícalo solo en desarrollo. No iniciar U03.1.

DEC-003. Indica modelo y razonamiento adecuados en el siguiente encargo.

## Control 2 · Rendimiento y laboratorio · 14/12/2026 · Almacén / TRABAJO

MySQL Community 8.4.13 en localhost:33315. Regresión de Alertas, Trazabilidad y Hoy: 25 pruebas y 231 aserciones. Se verificaron permisos, paginación, prioridad, empresa, resolución, reconocimiento, silencio vigente y vencido y el estado de lectura independiente.

Medición sintética con 12.000 eventos, 100 reglas, 25 clientes y 25 incidencias de entrada. Veinte repeticiones tras un calentamiento, sin red HTTP, renderizado ni navegador. Contador de stock: 900 pendientes, una consulta, p50 3,30 ms y p95 3,62 ms. Indicadores de Hoy: 8 consultas, p50 14,43 ms y p95 15,68 ms. Preparación del listado con 30 filas y 900 resultados totales: 11 consultas, p50 37,12 ms y p95 40,53 ms. Las relaciones de cliente, artículo y responsables se precargan por página. El filtro Pendientes de actuación omite la previsión de reglas. EXPLAIN del contador muestra recorrido completo de unas 12.040 filas estimadas; los índices existentes por cliente, prioridad y fecha son útiles para sus filtros, pero no cubren la condición global de resolución y silencio. Se mantiene el esquema dado el tiempo medido.

Objetivos propuestos, sujetos a validación con volumen real y acuerdo operativo: p95 de hasta 25 ms para el contador, 100 ms para los indicadores de Hoy y 150 ms para preparar la página del listado al volumen ensayado. No son garantías de latencia HTTP. No se repitió el benchmark del buscador. El script de la medición queda en C:/DEV/WMS_LARAVEL_PORTATIL/tmp/U025-benchmark.php.

Vite compiló 69 módulos. El laboratorio de revisión manual escucha en localhost:8025 con datos ficticios. Se solicitó comprobar escritorio y ventana estrecha, los enlaces de Hoy y los estados. Aplicar DEC-001, DEC-002 y DEC-003 del control 1.

## Control 3 · Desplegada, aceptación de escritorio, móvil y producción pendiente · 14/12/2026 · Almacén / TRABAJO

GitHub main avanzó sin fuerza de 8d81eaf a 9d0e7e516797448b7aba2f84cbe60e539fd6d02b, sin incluir cambios de documentación u otros trabajos. Forge 85708662 confirmó ese SHA con estado Deployed por Push to deploy. Suite general final en SQLite: 1.086 pruebas y 7.657 aserciones. Vite: 69 módulos. MySQL y rendimiento en control 2. El diff de publicación contiene ocho archivos de alerta, Hoy, entradas y pruebas. Sin migraciones ni cambios en los mecanismos de notificación o resolución.

DEC-001. TRABAJO, maximoslu/WMS_LARAVEL. Principal 39d4212 con cambios ajenos preservados, CASA inaccesible. Worktree aislado ubika-u02-5; rama codex/ubika-u02-5 contiene código y relevo. El laboratorio ficticio, SQLite de la suite, MySQL en 127.0.0.1:33315, servidor local 8025, dependencias copiadas y scripts temporales permanecen en TRABAJO. Los archivos definitivos están publicados.

DEC-002. Se solicitó la comprobación manual de escritorio y ventana estrecha en el laboratorio, y de funcionamiento en producción, debido al bloqueo previo del navegador de Codex. SHA verificado por Forge; presentación y navegación en producción pendientes de acreditación. No declarar visible ni operativa la funcionalidad hasta tener esa comprobación. Avance formal 14/91 (15,38 %), U02 4/5 y 2/16 entregas cerradas. Saldo inicial comunicado 61 %; sin lectura posterior disponible.

Primera acción para CASA o TRABAJO: aplicar DEC-001, DEC-002 y DEC-003 del control 1, recopilar los resultados manuales solicitados y cotejar GitHub main y Forge 85708662. No volver a publicar ni repetir las pruebas acreditadas si el árbol es idéntico. Si se confirman los criterios, cerrar U02.5 y U02, actualizar ambos planes, memoria, registro e informe a 15/91 (16,48 %) y 3/16. No iniciar U03.1. Los pendientes históricos conservan su propio seguimiento.

## Control 4 · Cierre documental parcial y aceptación pendiente · 14/12/2026 · Almacén / TRABAJO

DEC-001. Checkout principal C:/DEV/WMS_LARAVEL_PORTATIL, remoto maximoslu/WMS_LARAVEL, HEAD local 39d4212 con cambios ajenos preservados. Worktree aislado C:/Users/jorge/.codex/worktrees/ubika-u02-5/WMS_LARAVEL, limpio al inicio, rama codex/ubika-u02-5 sincronizada con c186c888d7ddf10c0dafa6206d7f7e080263396f. Fetch confirmó main 9d0e7e516797448b7aba2f84cbe60e539fd6d02b, sin diferencias de aplicación, vistas o pruebas respecto al relevo. Consulta directa de Forge 85708662: Deployed, desde main, con el SHA completo coincidente. CASA no comprobada.

Se conservaron la suite de 1.086 pruebas y 7.657 aserciones, las 25 pruebas y 231 aserciones MySQL, la medición sintética y el build de 69 módulos. La inspección del árbol publicado reconfirmó el mismo ámbito pendingAction para Hoy y el listado, los enlaces al listado de stock y a entradas con incidencia, el enlace independiente al centro de notificaciones y el mínimo Administración para resolver. La prueba acreditada separa la lectura de la resolución y verifica coincidencia entre el total de Hoy y el listado con paginación. Esto acredita el comportamiento de la candidata, pero no una observación en la sesión real.

El Laravel ficticio sigue escuchando en 127.0.0.1:8025 y MySQL aislado en 127.0.0.1:33315. El build local está disponible y no hay .env. Al seleccionar la pestaña del laboratorio ya abierta, el control de acceso denegó observar el origen local. No se repitió el intento ni se recurrió a otro mecanismo para eludirlo. La restricción ya conocida del WMS de producción impide acreditar allí los contadores o enlaces desde esta sesión. Quedan pendientes las capturas del laboratorio y el contraste autenticado de Hoy con su listado. No se repitieron pruebas, mediciones, compilación ni despliegue.

DEC-002. Se publica exclusivamente el relevo documental en desarrollo. Avance formal 14/91 (15,38 %), U02 4/5 y 2/16 entregas cerradas. Saldo inicial comunicado 42 %, sin lectura posterior disponible. Los pendientes históricos de colas, alias Forge y exportadores SQL conservan seguimiento separado.

Reanudación: aplica DEC-001, DEC-002 y DEC-003 del control 1. Aporta desde una sesión humana autorizada las vistas de escritorio y móvil del laboratorio y confirma en producción, sin datos de clientes y solo en lectura, si el contador de Hoy coincide con el listado filtrado, los enlaces permiten revisar las operaciones y las notificaciones siguen separadas. Si se acredita, actualizar ambos planes, memoria, registro e informe vivo a 15/91 (16,48 %), U02 5/5 y 3/16. No iniciar U03.1.

## Control 5 · Validación técnica acreditada, aceptación productiva pendiente · 14/12/2026 · Almacén / TRABAJO

DEC-001. TRABAJO confirmado por C:/DEV/WMS_LARAVEL_PORTATIL y el remoto maximoslu/WMS_LARAVEL. Principal 39d4212 con cambios ajenos preservados. Worktree aislado ubika-u02-5 limpio al inicio, en db6650929d1f6d4e4bbf3e6442618ef863ae1601. Fetch confirma main 9d0e7e516797448b7aba2f84cbe60e539fd6d02b y el mismo árbol de aplicación, recursos y pruebas que el relevo. Forge 85708662 con ese SHA consta como Deployed en la consulta directa del control 4. CASA no accesible.

El laboratorio ficticio en localhost:8025 y MySQL aislado en localhost:33315 siguen disponibles, con manifest compilado y sin .env ni caché de configuración. No se halló Playwright, Playwright Core, Puppeteer ni Selenium en la resolución local de Node o en los paquetes globales, ni un conector autorizado de lectura para el WMS productivo. La denegación previa del navegador se respetó. No se obtuvieron nuevas capturas ni medidas productivas. Se reutilizan las evidencias del control 2 y 3 sobre coincidencia del contador y listado, enlaces, lectura separada de resolución, permisos de Administración, 1.086 pruebas, MySQL, rendimiento y Vite. Nada de ello equivale a una lectura de los contadores reales.

DEC-004 · Autonomía técnica y optimización de recursos. Resolver comprobaciones rutinarias con código, documentación, pruebas y herramientas o accesos autorizados disponibles. Reutilizar la evidencia vigente cuando el árbol coincida. Ante un fallo, utilizar únicamente una alternativa permitida, sin reintentar bloqueos conocidos ni eludir controles. No formular preguntas rutinarias innecesarias ni reiterar autorizaciones. Reservar la intervención humana para falta de acceso autorizado, decisiones no delegadas o riesgo material. Documentar el límite de la evidencia y conservar capacidad para el relevo.

DEC-002. Estado de U02.5: desplegada y técnicamente validada, con aceptación productiva pendiente. Las capturas de escritorio y móvil siguen sin acreditar. Avance formal 14/91 (15,38 %), U02 4/5 y 2/16 entregas. Saldo inicial comunicado 39 %, sin lectura posterior disponible. Los pendientes históricos de infraestructura se mantienen separados. No se repitieron pruebas, mediciones, build ni despliegue.

Reanudación: aplica DEC-001, DEC-002 y DEC-003 del control 1 y DEC-004 de este control. El siguiente paso en CASA o TRABAJO es consultar este relevo y, si ya existe un canal autenticado de lectura autorizado, contrastar Hoy con su listado real, enlaces y separación de notificaciones. Incorporar evidencias visuales solo por un medio permitido. Si se cumple la aceptación, cerrar U02.5 y U02 en los documentos, sin volver a desplegar. No iniciar U03.1.
