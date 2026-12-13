# U01 · Diseño visual y navegación · Registro de entrega

## Control vigente 9 · 13/12/2026 08:54 Madrid · Almacén / CASA

Inspección exclusivamente, sin cambios funcionales, suite general ni despliegue. CASA actualizó por fast-forward el worktree C:/Users/jorge/.codex/worktrees/u01-casa/WMS_LARAVEL desde dec5a49 hasta f2ecd8e375e23de137d0b8d92578dc16cc40e338, último commit de Administración. Carpeta principal D:/dev/WMS_LARAVEL limpia en 59c25eb y preservada. Main remoto continúa en 125f857. Siete commits nuevos recuperados; INC-001 resuelta y ambas historias conservadas. Comparación estática: 26/26 destinos con rutas, patrones y límites de rol idénticos; configuración no visual idéntica; app, routes y database sin diferencias frente a main. Esto no sustituye validación visual ni ensayo multicliente nuevo.

Control 6 acredita en TRABAJO 1.053 pruebas / 7.048 comprobaciones / 80,84 s, SQLite en memoria, y build 65 módulos / 6,02 s sobre base 2607c76. Logs completos y capturas no están versionados ni disponibles en CASA; evidencia recuperada es el resumen persistente. f2ecd8e añade únicamente flex: 0 0 auto a métricas hasta 640 px, además de documentación: build y comprobación móvil posteriores siguen sin acreditar. U01.1–U01.5 parciales, ninguna cerrada. Forge actual en CASA redirige a Sign in; último estado documentado por Administración: 85616140 Deployed / 125f857. No confundirlo con consulta actual.

Siguiente bloque acotado: comprobar entorno ficticio, publicar control y ejecutar solo build y validación visual de Entradas/Pedidos a 390 px tras f2ecd8e, guardando evidencia saneada y revisando foco/Escape. No repetir suite general idéntica ni U00; no desplegar ni iniciar U02. Informe detallado y prompt en docs/research/UBIKA_U01_DISENO_2026-12-12.md, control 9. Este control sustituye los prompts anteriores que todavía indicaban recuperar código, repetir defectos ya corregidos o desplegar dentro de esta inspección.

### Evidencia de recuperación y alcance

Commits posteriores a dec5a49: 2822f20 (recuperación), 3cf6f93 (merge de ambas historias), 4a3bd26 (cierre INC-001), 2607c76 (expectativas de navegación y etiquetas móviles), 61d9186 (resultados y arnés visual), 2acb179 (control responsive) y f2ecd8e (flex-basis móvil). Se comprobó que dec5a49 y 2822f20 son ancestros de HEAD. No aparece un archivo de relevo separado del 13/12: los controles 4–8 están en el informe vivo y documentos compartidos. Se preserva maestro revisión 3.5.

Archivos funcionales recuperados: config/wms.php; resources/css/u01.css; resources/js/app.js; resources/views/layouts/dashboard.blade.php; resources/views/dashboard/index.blade.php; vite.config.js. Pruebas/soportes: tests/Feature/UbikaNavigationTest.php, ClientGoodsReceiptDocumentTest.php, DecaModuleTest.php y tests/Support/u01-visual-harness.html. Diseño: docs/research/U01_MODELOS.html y UBIKA_U01_SISTEMA_VISUAL.md.

La comparación de config/wms.php se ejecutó con PHP 8.4.22 sin arrancar Laravel ni acceder a bases: 26 destinos antes y después; route, display_route, active_patterns, minimum_role y exact_role idénticos por clave. El resto de configuración también coincide. WmsNavigation, rutas, controladores, modelos, servicios y migraciones no cambian. Las modificaciones de los dos tests históricos ajustan agrupaciones, conservando denegaciones. La suite acreditada incluye las pruebas existentes de aislamiento; no se ha repetido ni certificado visualmente AC01/AC14 sobre esta sesión. El portal de chóferes no cambia. Sin cambios en cálculos, stock, reservas, movimientos o estados.

U01.1: CSS compartido y cuatro modelos recuperados; validación final de componentes pendiente. U01.2: nuevo mapa, Hoy y control de foco recuperados; límites de rol comprobados estáticamente, revisión visual/teclado final pendiente. U01.3: 26 destinos y correspondencia documental recuperados; recorrido de accesos/importadores/documentos pendiente de cierre. U01.4: cabecera, etiquetas de perfil/salir y contrato de filtros documentados; evidencia de filtrar/limpiar pedidos registrada por Administración, cobertura final pendiente. U01.5: aplicación mediante layout/CSS a pantallas reales, doce combinaciones sin desbordamiento según control 7; build y comprobación posterior al último CSS y capturas persistentes pendientes.

Entorno CASA: PHP CLI disponible; worktree sin vendor, node_modules, .env ni caché de configuración. No se instalaron dependencias ni se inició una base o servidor. Las rutas localhost:8011 y logs citados por TRABAJO no implican que existan aquí. Los archivos storage/logs/u01-final-tests.xml y u01-final-build.log no están presentes en CASA. Git diff --check correcto. No hay trabajo funcional nuevo local. Estado actual del disco TRABAJO y huellas de sus seis archivos: sin verificar desde CASA; su conservación está documentada por Administración. Capturas/logs podrían seguir solo allí; no se declaran perdidos.

Archivos de este control documental: AGENTS.md, informe vivo, SESSION_LOG.md, memoria y resumen del maestro. Publicación prevista por conector GitHub en la rama existente, sin main ni force push, seguida de fetch y comprobación del SHA. El SHA del propio control se obtiene con git log -1 -- docs/research/UBIKA_U01_DISENO_2026-12-12.md. Ningún bloqueo de recuperación persiste; limitaciones: dependencias/datos ficticios de CASA sin preparar, artefactos completos de TRABAJO sin transferir y Forge sin sesión.

### Prompt breve para el siguiente bloque

DEC-001: identifica equipo y origen del worktree, lee el control 9, AGENTS.md, memoria y maestro; comprueba Git, fetch, concurrencia y Forge cuando haya acceso. Preserva la carpeta principal y los cambios ajenos. DEC-002: publica cada bloque técnico revisado y mantén relevo breve; al 20 % prepara/publica, al 10 % detén desarrollo y cierra control, al 5 % entrega inmediatamente informe sin herramientas adicionales. Si desconoces el saldo, no esperes avisos. Nunca incompletos en main.

Sobre codex/ubika-u01 con f2ecd8e ya recuperado, realiza solo el siguiente bloque: verificar/preparar entorno local ficticio independiente, publicar control antes del build, ejecutar npm run build y comprobar Entradas/Pedidos a 390 px tras la corrección flex-basis; guardar resultados y capturas saneadas, verificar métricas, desplazamiento de tablas y foco/Escape. No reiniciar U01, repetir U00 ni repetir la suite general acreditada sin cambios que lo justifiquen. No desplegar ni iniciar U02. Publicar evidencia en desarrollo y devolver un informe breve; detenerse al finalizar ese bloque.


## Control vigente 4 · 13/12/2026 07:57 Madrid · Administración / TRABAJO

INC-001 resuelta. Worktree localizado en C:/Users/jorge/.codex/worktrees/ubika-u01/WMS_LARAVEL, rama codex/ubika-u01. Recuperación local 2822f20d22b8a74d464ca4b7ff862d0be6109a6c. Merge normal con dec5a49 de CASA, preservando ambas historias y registros completos, publicado en 3cf6f93a42791afca42677d2bb1cdf6f105dbce2. SHA remoto comprobado con git ls-remote. Main permanece en 125f857. Ningún despliegue nuevo. Forge actual pendiente de consulta, última evidencia 85616140.
Recuperados 13 archivos de U01, incluidos config/wms.php, resources/css/u01.css, resources/js/app.js, resources/views/layouts/dashboard.blade.php, resources/views/dashboard/index.blade.php, vite.config.js, tests/Feature/UbikaNavigationTest.php, modelos HTML y sistema visual. Todos publicados. Documentos de CASA conservados por merge. Los seis archivos ajenos conservan SHA-256. CASA local no se ha inspeccionado desde TRABAJO.
Capturas previas y posteriores se observaron en el chat del 12/12, pero no se encontraron archivos de capturas versionados en docs ni exportados en storage. No se declaran perdidas, exportación persistente pendiente. Resultado focalizado recuperado del chat, 36 pruebas y 317 comprobaciones. Builds observados correctos. Cache PHPUnit modificada el 12/12 20:34, con dos defectos en ClientGoodsReceiptDocumentTest y DecaModuleTest. No sustituye una salida completa. Hay que reproducirlos y contrastarlos con la reorganización de secciones.
Estado U01.1–U01.5 parcial, ninguna cerrada. Suite final, revisión visual completa en cuatro tamaños, capturas persistentes, etiquetas accesibles de perfil/salir en móvil, revisión de diff, despliegue y verificación pendientes. U00 cerrada. U02 sin iniciar.
Primera acción exacta. Consultar Forge, reproducir los dos defectos de PHPUnit sobre el commit publicado y verificar si responden al nuevo mapa o a una pérdida de acceso. Publicar cada corrección antes de pruebas prolongadas. El servidor ficticio 8011 no está activo al reanudar, reiniciar desde el entorno independiente existente sin regenerar datos ni tocar .env.
La falta de créditos interrumpió la sesión anterior antes de publicar el código. Las comprobaciones y la publicación autorizada han vuelto a funcionar en esta sesión.

### Prompt autónomo vigente

DEC-001. Identifica CASA o TRABAJO y el origen del worktree, lee AGENTS.md, memoria, maestro e informe vivo. Comprueba status, remoto, rama, HEAD y fetch, contrasta main y Forge. Conserva todos los cambios ajenos y evita trabajar sobre la carpeta principal atrasada.
DEC-002 reforzada. Publica el punto de control antes de nuevas modificaciones y cada avance técnico significativo, como máximo cada diez minutos efectivos cuando sea posible. Publica antes de suites, builds, comprobaciones prolongadas y despliegues. Mantén informe vivo, memoria, SESSION_LOG.md y resumen compartido actualizados con hora, área/equipo, rama/commit, archivos, pruebas, pendientes y primera acción. Reserva recursos para el relevo. Parciales solo en desarrollo, nunca en main ni producción.
Continúa U01.1–U01.5 en codex/ubika-u01. INC-001 ya está resuelta por 2822f20 y merge 3cf6f93 con CASA dec5a49. No reinicies ni reconstruyas código. Revisa el último control antes de actuar. Reproduce los defectos cacheados, revisa accesibilidad móvil y completa capturas y validación de 1920, 1366, 1024 y 390 px con datos ficticios. Publica antes de la suite general y build, registra resultados persistentes. Integra en main y despliega solo con aceptación satisfecha y verifica Forge. Conserva U00 cerrada y seis archivos ajenos. No iniciar U02.


## Punto de control 2 · 12/12/2026 21:27 Madrid · CASA

- Usuario: Jorge; área: Almacén; equipo: CASA. Entrega U01, recuperación y continuidad de U01.1–U01.5.
- Origen comprobado: `D:\dev\WMS_LARAVEL`, remoto `maximoslu/WMS_LARAVEL`, main limpia en `59c25eb694661fac3e65acd7729d92d8c0547529`, 18 commits detrás de origin/main. Se conserva sin modificar.
- Checkout aislado vinculado al chat: `C:\Users\jorge\.codex\worktrees\u01-casa\WMS_LARAVEL`; rama existente `codex/ubika-u01`, base `c1f973a81d4c49ac3839998d482afc80108df0e7`.
- Fetch completado. GitHub main y base común: `125f857ffa18744124b84d6d2d929e40743a4784`. Contiene el cierre U00. Único commit U01 publicado por Administración: `c1f973a`, siete archivos documentales, 210 líneas añadidas, cero cambios técnicos. Único control recuperado: control 1. No se encontraron capturas U01 versionadas; solo imágenes de marca.
- Bloqueo: los cambios de menú, estilos, móvil y teclado comunicados por Administración no están en esta rama remota. Su existencia y ubicación actuales en TRABAJO están sin verificar. No se reconstruyen ni se consideran perdidos. Los seis archivos de correo/pruebas de TRABAJO siguen excluidos; no se ha accedido al otro ordenador.
- Forge: acceso actual redirige a Sign in; SHA y estado actuales sin verificar. `85616140 / 125f857 / Deployed` es evidencia histórica aportada, no comprobación actual. No se despliega esta continuidad parcial.
- Completado: identificación, comparación Git, recuperación documental, aislamiento, inventario básico de entorno y preparación del refuerzo DEC-002.
- Archivos de esta publicación documental: AGENTS.md, CLAUDE.md, SESSION_LOG.md, memory/projects/ubika-maximo.md, MAXIMO_WMS_Plan_Ubika_2026-12-12.md, plan técnico y este informe vivo. Código de aplicación intacto.
- Entorno: PHP 8.4.22 con PDO MySQL/SQLite, mbstring, XML, curl y zip; Composer 2.10.1; Node 24.16.0; npm 11.13.0. Checkout sin vendor, node_modules, .env ni caché de configuración. .env.testing versionado presente. No se observan servicios MySQL ni listeners en 3306/33307; base aislada sin verificar. Navegador integrado disponible. No se ejecutan pruebas de escritura ni migraciones.
- Pruebas U01: las 33 pruebas comunicadas y la suite interrumpida no tienen resultado persistente recuperado. Suite final, build y revisión visual pendientes; no atribuir a U01 los resultados históricos de U00.
- Pendientes: recuperar implementación y capturas desde el checkout aislado de TRABAJO, validar individualmente U01.1–U01.5, preparar entorno ficticio, pruebas y despliegue cuando se cumplan criterios. U02 no iniciada.
- Cambios no publicados al redactar: únicamente esta continuidad documental, prevista para commit seguro y push normal en codex/ubika-u01. El SHA del propio control se obtiene con `git log -1 -- docs/research/UBIKA_U01_DISENO_2026-12-12.md`.
- Primera acción exacta del siguiente usuario: en TRABAJO ejecutar `git -C C:\DEV\WMS_LARAVEL_PORTATIL worktree list` y localizar el checkout que usa codex/ubika-u01; inspeccionar allí `git status --short`, `git log -5 --oneline` y `git diff --stat` antes de cambiar nada.

### Prompt autónomo de continuación

DEC-001: identifica CASA (`D:\dev\WMS_LARAVEL`) o TRABAJO (`C:\DEV\WMS_LARAVEL_PORTATIL`) y el origen de cualquier worktree. Lee AGENTS.md, SESSION_LOG.md, memory/projects/ubika-maximo.md, el plan maestro y este informe vivo. Comprueba estado, remoto, rama, HEAD, worktrees y `git fetch origin`; compara con main y Forge. Conserva todos los cambios ajenos.

DEC-002 reforzada: reutiliza este informe vivo, publica control inicial antes de código, actualiza después de cada avance y como máximo cada diez minutos efectivos cuando sea posible; publica antes de suites, builds, revisiones largas y despliegues. Incluye hora de Madrid, área/equipo, tarea, rama/commit, archivos, completado/pendiente, pruebas, cambios no publicados, bloqueos, primera acción y prompt. Guarda parciales en desarrollo, nunca en main ni producción. Reserva recursos para el relevo sin depender de un aviso de límite.

Continúa U01, no la reinicies. En CASA se comprobó que origin/main era 125f857 y que el único commit de Administración en codex/ubika-u01 era c1f973a, exclusivamente documental. Faltan los cambios técnicos comunicados desde TRABAJO. Primero, desde TRABAJO, ejecuta `git -C C:\DEV\WMS_LARAVEL_PORTATIL worktree list`; localiza el checkout aislado U01 y revisa estado, diff, commits locales y capturas. No hagas reset, clean, force push ni pull con el árbol sucio. Conserva los seis archivos de correo/pruebas de la carpeta principal. Revisa y añade solo rutas U01 explícitas; excluye .env, secretos, datos reales, dependencias y artefactos sensibles. Guarda la implementación parcial en un commit seguro en la rama de desarrollo ANTES de integrar el control documental nuevo de CASA. Haz fetch, compara ambas puntas e integra mediante merge normal los controles de origin/codex/ubika-u01, conservando ambas historias y resolviendo solo conflictos documentales comprendidos. Publica con push normal a esa misma rama y verifica el SHA remoto; si el push es rechazado, vuelve a comparar, nunca fuerces. Publica también resultados y capturas saneadas disponibles. No declares perdidos los archivos no localizados ni los reconstruyas por suposición.

Una vez recuperados, continúa U01.1–U01.5 según plan: componentes/modelos, menú por roles, conservación de accesos, cabecera/filtros y aplicación a dashboard/entradas/pedidos. Preserva reglas operativas y aislamiento. Valida AC01/AC14, estilos, contraste, 390 px, Escape/foco y los cuatro tamaños pedidos. Publica control antes de php artisan test y npm run build; registra pruebas, comprobaciones, duración y base. Integra en main y despliega por GitHub → Forge solo con criterios satisfechos; verifica SHA, salud, migraciones, colas, scheduler y pantallas autorizadas. Forge requiere sesión autenticada en CASA. Actualiza documentación y entrega informe completo. No repetir U00 ni iniciar U02.

## Punto de control 1 · 12/12/2026

Estado en análisis. Ninguna tarea U01 cerrada. U00 sigue cerrada. Base 125f857ffa18744124b84d6d2d929e40743a4784, GitHub main cotejado y sin commits posteriores. Forge requiere nueva consulta al inicio de U01. Última evidencia histórica 85616140 Deployed.
Equipo TRABAJO. Rama codex/ubika-u01. Checkout aislado creado desde origin/main y vinculado al chat. Carpeta principal conservada en 39d4212, 15 commits detrás, con sus seis archivos de correo y pruebas intactos según SHA-256. CASA no inspeccionada.
Autorización expresa de U01.1–U01.5 recibida de Jorge después de que la revisión automática solicitara confirmación del encargo adjunto.
Archivos en preparación documental. AGENTS.md, CLAUDE.md, memoria técnica, plan maestro, plan técnico, SESSION_LOG.md y este registro. No se ha modificado código.
Validaciones actuales. Git y hashes de seis archivos. Suite y build de U01 pendientes. Evidencias de U00 históricas, no repetir recuperación.
Siguiente acción. Terminar persistencia DEC-002, cotejar Forge, inspeccionar plantillas/componentes, preparar entorno ficticio y capturas previas. Después implementar y validar U01 exclusivamente.
No desplegar avances parciales. Los checkpoints se publican en codex/ubika-u01. No iniciar U02.

## Resumen compartido

Este registro y el resumen del plan maestro son el relevo compartido versionado. No se necesita exportar conversaciones. Cada avance significativo debe actualizar también SESSION_LOG.md y memory/projects/ubika-maximo.md.

## Punto de control 2 · 12/12/2026

Forge cotejado al comenzar. 85616140 Deployed con 125f857, igual que main. DEC-002 publicada en rama de desarrollo en c1f973a.
Implementación provisional en config/wms.php, resources/views/layouts/dashboard.blade.php, resources/views/dashboard/index.blade.php, resources/css/u01.css, resources/js/app.js y vite.config.js. Se conservan 26 destinos con sus restricciones de rol. Navegación agrupada por trabajo real, salto a contenido y foco móvil. No hay migraciones ni cambios en cálculos, stock, correos o endpoints.
Regresiones de navegación y roles con el nuevo UbikaNavigationTest. 36 pruebas, 317 comprobaciones, 2,61 s, todas correctas en SQLite en memoria. Build Vite correcto. Detectada y corregida prioridad CSS antigua durante revisión visual.
Entorno ficticio de capturas disponible solo en 127.0.0.1:8011. SQLite independiente en storage/app/private/u01-visual.sqlite. Docker MySQL de U00 está apagado. No se arrancó ni se modificó producción. Capturas iniciales de dashboard, entradas y pedidos observadas en la sesión. Exportación de evidencia visual persistente pendiente.
Pendiente. Suite general, validación responsive y teclado completa, pantallas modelo Hoy/pedidos/ficha/PDA, documentación individual U01.1–U01.5 y filtros, revisión del diff, publicación e inspección de producción. Ninguna tarea U01 se da por cerrada.
Primera acción al retomar. Revisar este checkpoint y Git, ejecutar o recoger la suite pendiente y comprobar el diseño en el servidor ficticio. Evitar duplicar cambios existentes. No repetir U00 ni iniciar U02.

## Punto de control 3 · 12/12/2026 21:30 Madrid · Cierre bloqueado en CASA

Almacén / Jorge / CASA; U01.1–U01.5 en recuperación, no cerradas. Commit local de control 2: `d7261bb1fb25ba4baca5bde2a674bd00d0804537`. El push HTTPS fue rechazado con 403 para la cuenta local JorgeMongeES. No se modifican credenciales. El conector GitHub está autenticado como maximoslu; se usa para publicar el mismo contenido documental sobre c1f973a con actualización normal de referencia y comprobación de concurrencia. El commit local se conserva en una rama de respaldo si el conector genera otro SHA. Comprobar el último commit remoto antes de retomar. Archivos modificados: los mismos siete documentos del control 2. Ningún código de aplicación, ruta, permiso, migración ni dato comercial modificado.

Comprobaciones nuevas: GET de `https://wms.maximosl.com/login` y `/up` devuelve HTTP 200. No demuestra el SHA desplegado, migraciones, colas, scheduler ni pantallas autenticadas: siguen sin verificar. Forge redirige a Sign in. `git diff --check` correcto. No hay suite/build U01 ejecutados en CASA; falta recuperar su código. No se repiten pruebas históricas de U00 sobre una versión idéntica.

### Estado individual, matriz de pantallas y aceptación U01

| Tarea | Estado | Recuperado / añadido en CASA | Evidencia y pendiente |
|---|---|---|---|
| U01.1 componentes | Bloqueada, no acreditada | Plan y control inicial; ninguna implementación | Recuperar CSS/layout/componentes y modelos Hoy/pedidos/ficha/PDA; verificar prioridad y comparación visual |
| U01.2 menú | Bloqueada, no acreditada | Mapa objetivo documentado; ninguna implementación | Recuperar configuración/navegación; comprobar roles, activos, submenús, móvil y teclado |
| U01.3 accesos | Pendiente de comprobación | Base existente intacta | Recuperar correspondencia menú anterior/nuevo y validar bookings, calendario, DECA, importadores y resto de accesos |
| U01.4 cabecera/filtros | Bloqueada, no acreditada | Requisitos conservados | Recuperar cambios de cabecera/avisos/filtros; validar persistencia, perfil y cierre de sesión |
| U01.5 aplicación/visual | Bloqueada, no acreditada | Sin capturas publicadas recuperadas | Recuperar dashboard, entradas y pedidos; validar 1920×1080, 1366×768, 1024×768 y 390 px, Escape/foco y desbordamiento |

La matriz canónica de pantallas y los 18 casos siguen en U00.5 de UBIKA_U00_BASE_COMPROBADA_2026-12-09.md. Esta tabla registra únicamente el estado U01: no cambia el cierre histórico U00. AC01 y AC14 del rediseño siguen pendientes de pruebas sobre el código recuperado. Las funciones futuras siguen siendo referencias de diseño. Validación automática U01 nueva: ninguna; validación visual Codex nueva: ninguna; validación humana: pendiente. No se concede ni oculta ninguna operación porque no se cambia código.

### Archivos candidatos a recuperar en TRABAJO (no es un inventario comprobado)

Revisar el diff real y archivos no seguidos del worktree U01; por los avances comunicados podrían afectar `config/wms.php`, `app/Support/WmsNavigation.php`, `resources/css/app.css`, `resources/js/app.js`, `resources/views/layouts/dashboard.blade.php`, componentes, vistas de dashboard/entradas/pedidos y pruebas de navegación/roles. Buscar también sus capturas y salida de suite/build en ese checkout. Esta lista orienta la búsqueda, no autoriza añadir archivos sin revisar ni demuestra dónde existen cambios.

### Publicación, copia compartible y recuperación

Maestro revisión 3.4; plan técnico revisión 8. Copia compartible accesible: `C:\Users\jorge\Mi unidad\MAXIMO\WEB\MAXIMO_WMS_Plan_Ubika_2026-12-12.md`. Se contrastó íntegramente con la copia versionada: era revisión 3.3, solo le faltaba DEC-002 de Administración; no tenía aportaciones exclusivas. Actualizarla con revisión 3.4 y comprobar igualdad SHA-256. La sincronización efectiva al dispositivo TRABAJO no puede acreditarse desde CASA.

No se publica en main ni se despliega U01 incompleta. Recuperación de esta sesión: solo documentación; cualquier rectificación se hará por nuevo commit en desarrollo, sin reset/force push. Para el despliegue futuro, documentar reversión al SHA productivo comprobado antes de publicar; hoy no se acredita un SHA actual de Forge. Estado global: 5 completadas / 86 pendientes / 1 entrega cerrada de 16. U01 no cerrada; U02 no iniciada.

Primera acción y prompt autónomo: los del control 2 permanecen vigentes. La recuperación de archivos se debe realizar primero desde TRABAJO; una vez publicados se podrá continuar desde cualquiera de los equipos. No repetir U00, no reconstruir a ciegas ni incorporar correo. Motivo de parada: implementación ausente del remoto y equipo TRABAJO inaccesible, no agotamiento de recursos. Pendiente comprobar publicación del conector y sincronización local antes del informe final.

## Verificación del control 3 · 12/12/2026 21:31 Madrid

Publicación confirmada por el conector GitHub: `1431015c55b2cf4a45e90538843587f61e45407a` en `codex/ubika-u01`, descendiente de c1f973a, sin force push. Árbol idéntico al commit local bbe359f: `4ca74bfb26b6580a9b994d2788105d2e2e2bf398`. Fetch y diff íntegro sin diferencias. Main continúa en `125f857ffa18744124b84d6d2d929e40743a4784`; no se ha desplegado. Copia compartible 3.4 actualizada en la ruta CASA indicada y SHA-256 idéntico al archivo versionado; llegada al otro dispositivo sin verificar.

La rama local `codex/ubika-u01` vuelve a seguir exactamente origin/codex/ubika-u01. Los commits locales d7261bb y bbe359f se conservan en `codex/u01-casa-checkpoint`; son respaldo documental de contenido ya publicado, no trabajo funcional pendiente. Ambos checkouts limpios; principal CASA permanece en 59c25eb. `git diff --check` correcto. Los siete archivos son exclusivamente Markdown, sin cambios de código ni migraciones. Esta nota completa la verificación que estaba pendiente al redactar el control 3 y se publica también en la misma rama. Para el SHA final de la nota consultar HEAD remoto o `git log -1 -- docs/research/UBIKA_U01_DISENO_2026-12-12.md`.

Bloqueo y primera acción sin cambios: recuperar y publicar el diff real y las capturas del worktree U01 en TRABAJO usando el prompt autónomo del control 2. U01.1–U01.5 no acreditadas; U02 no iniciada. No quedan cambios de contenido exclusivamente en CASA tras publicar esta nota; el respaldo local tiene SHAs distintos porque el conector creó el commit publicado. Forge requiere autenticación y su estado interno continúa sin verificar. No hay un despliegue nuevo que revertir.

## Control 5 · 13/12/2026 08:00 Madrid · Administración / TRABAJO
Base publicada 4a3bd26, rama codex/ubika-u01. INC-001 cerrada. Dos fallos reproducidos en pruebas heredadas, 44 pruebas correctas y 2 fallidas. Ambos exigían agrupaciones anteriores, no revelaron pérdida de permiso. Actualizadas las expectativas de ClientGoodsReceiptDocumentTest (albaranes dentro de Entradas) y DecaModuleTest (DECA dentro de Pedidos y salidas), conservando pruebas de acceso y denegación por rol. Completadas etiquetas accesibles de perfil y salir en móvil. Configuración de navegación normalizada sin índices numéricos redundantes. Diff sin errores.
Archivos adicionales config/wms.php, layout dashboard y los dos tests citados. Ningún código de negocio. Pendientes suite general final, build, matriz visual y capturas persistentes, despliegue. Los resultados nuevos aún no se acreditan. Primera acción exacta ejecutar suite focalizada y general con informe JUnit persistente, después comprobar visual. Prompt del control 4 vigente con estos pendientes, no repetir recuperación INC-001 ni U00.

## Control 6 · 13/12/2026 08:02 Madrid · Administración / TRABAJO
Base 2607c76. Suite general completa, 1.053 pruebas superadas, 7.048 comprobaciones, 80,84 s. SQLite en memoria. Build Vite correcto, 65 módulos, 6,02 s. Resultados completos locales storage/logs/u01-final-tests.log, u01-final-tests.xml y u01-final-build.log, resumen acreditado aquí para CASA.
Forge consultado, main 125f857 en 85616140 Deployed. Filtros de pedidos comprobados, búsqueda vacía devuelve cero y Limpiar devuelve ocho ejemplos ficticios. Capturas actuales escritorio 1280×720. El API viewport no cambia el tamaño en esta sesión, medido en el DOM. Añadido tests/Support/u01-visual-harness.html para cargar las pantallas reales en marcos de dimensiones exactas y exportar evidencias capturadas por el navegador. Copia local en public/build, ignorada por Git y ajena al build productivo.
Pendiente matriz visual completa, exportación de capturas, revisión de permisos visuales, diff y criterios individuales, publicación productiva y verificación. Primera acción exacta abrir localhost:8011/build/u01-visual-harness.html y validar cuatro tamaños con datos ficticios. No repetir la suite si no hay más cambios funcionales. Prompt del control 4 sigue vigente con este estado.

## Control 7 · 13/12/2026 · revisión responsive en curso

Las doce combinaciones de Hoy/Entradas/Pedidos con 1920×1080, 1366×768, 1024×768 y 390×844 se cargan sin desbordamiento horizontal de página. Las tablas conservan desplazamiento propio. Se detecta altura excesiva de métricas en móvil por flex-basis heredado de 22rem al cambiar el padre a columna. Pendiente corregir solo CSS, reconstruir y repetir las dos vistas afectadas. No se autoriza el cierre visual todavía. Captura Hoy1920 exportada a Downloads; restantes capturas en visor, pendientes de guardar en repositorio. Producción sin cambios, U02 no iniciada.

## Control 8 · 13/12/2026 · corrección móvil publicada antes del build

resources/css/u01.css fija flex: 0 0 auto solo para métricas bajo 640px. Evita heredar la base vertical de 22rem al apilar la cabecera. La suite general anterior continúa acreditada con 1053 pruebas y 7048 aserciones; el cambio posterior es exclusivamente CSS. Pendiente build y comprobación visual focalizada. No hay cambios en producción.


## Control 10 · 13/12/2026 08:55 Madrid · Almacén / CASA

Objetivo: build y comprobación móvil 390 px de Entradas/Pedidos; DEC-003. Rama codex/ubika-u01, partida 930833f, main 125f857; CASA principal limpia en 59c25eb. Worktree aislado limpio, sin vendor ni node_modules ni .env; .env.testing presente. PHP 8.4.22, Node 24.16.0 y npm 11.13.0. Entorno ficticio aún no preparado; no usar datos reales. Forge actual sin verificar, último control documentado 85616140. TRABAJO local sin verificar. No hay cambios funcionales propios ni pruebas nuevas. Antes de build publicar este control; luego instalar dependencias y preparar entorno aislado. Pendientes: build, revisión visual, capturas y resultados. No suite general ni despliegue. DEC-003: los futuros encargos indicarán modelo y razonamiento adecuados a la tarea.

Primera acción: instalar dependencias del worktree aislado y comprobar entorno ficticio antes de ejecutarlo. Prompt: DEC-001 comprueba equipo, rama, GitHub y Forge, preserva cambios; DEC-002 publica avances y relevo, 20% preparar, 10% detener, 5% informar inmediatamente. Continuar exclusivamente build y revisión móvil 390 px con datos ficticios; no U00, U02 ni despliegue.


## Control 11 · 13/12/2026 08:57 Madrid · Almacén / CASA

Build posterior a f2ecd8e: npm ci correcto, 86 paquetes, auditoría npm 0 vulnerabilidades; npm run build correcto, Vite 7.3.8, 65 módulos, 511 ms. Node 24.16.0 y npm 11.13.0. No se repitió suite general ni se modificó código. El entorno visual ficticio aún no está listo: instalación Composer iniciada en worktree CASA y pendiente de comprobar terminación; vendor y node_modules son dependencias locales ignoradas. Validación 390 px, métricas, tablas, menú, teclado/Escape y capturas aún no realizadas ni publicadas. No se despliega. GitHub main 125f857; Forge actual sin verificar, última evidencia histórica 85616140. Otros cambios locales de TRABAJO sin verificar. DEC-003 registrada en control 10: futuros encargos indicarán modelo y razonamiento adecuados. Primera acción: comprobar instalación Composer y preparar SQLite ficticio aislado, sin datos reales, antes de validar.

Prompt: DEC-001 identifica equipo/worktree, revisa GitHub, cambios y Forge sin alterar trabajo ajeno. DEC-002 publica avances y relevo; al 20% preparar, al 10% detener, al 5% informar inmediatamente. Continuar exclusivamente validación móvil U01 a 390 px en Entradas y Pedidos con datos ficticios: métricas, tablas, desbordamiento, menú, teclado y Escape/foco. Guardar capturas saneadas y publicar resultados. Build ya correcto en commit técnico f2ecd8e; no repetir suite general sin justificación, no desplegar ni iniciar U02. Documentar errores para bloque siguiente.


## Control 12 · 13/12/2026 09:01 Madrid · Almacén / CASA

Composer terminó correctamente (exit 0). En worktree aislado se creó SQLite nueva e ignorada storage/app/u01-casa-ficticio.sqlite; APP_ENV testing, DB sqlite, correo array, cola sync, datos generados mediante factories. Migraciones aplicadas solo a esta base. Cuenta y datos ficticios. El primer acceso devolvió 419 porque .env.testing usa SESSION_DRIVER=array, no persistente entre peticiones; se reinició solo el servidor local con SESSION_DRIVER=file y el acceso funcionó. Un primer comando de generación tuvo error de sintaxis; otro usó created_by en pedidos donde no existe, corregido a requested_by; no es defecto de aplicación. No se modificó código funcional, producción ni credenciales reales.

Viewport 390×844 comprobado mediante navegador: Entradas tres registros, métricas altura 65px, flex 0 0 auto, ancho de página 375 sin desbordamiento, listado móvil en tarjetas; tabla de escritorio oculta. Pedidos tres registros ficticios sin líneas, métricas altura 65px, flex 0 0 auto, ancho de página 375; tabla 1088px dentro de contenedor 362px. Menú abierto mediante botón: foco en Cerrar menú; Escape cierra y devuelve foco a Abrir menú. Capturas completas de ambas pantallas incluidas en docs/research/evidencias-u01. Limitaciones: cantidades de pedidos son cero; no se ha probado arrastre horizontal manual ni ciclo completo Tab/Shift+Tab; validar estas interacciones con datos ficticios representativos en siguiente bloque. No se repitieron build ni suite general.

Main 125f857; estado actual Forge sin verificar, 85616140 última evidencia histórica. TRABAJO local sin verificar. Dependencias, base y sesiones del laboratorio solo en CASA e ignoradas, no transportar a Git. Primera acción: verificar manualmente desplazamiento horizontal de tabla y ciclo Tab/Shift+Tab con cantidades ficticias no nulas; registrar resultados y evaluar U01 sin desplegar automáticamente. Prompt: DEC-001 identifica equipo, Git, worktrees y Forge; conserva cambios. DEC-002 publica avances, prepara relevo al 20%, detiene al 10%, informa inmediatamente al 5%. Continúa solo comprobaciones móviles pendientes con datos ficticios; no U00, INC-001, U02 ni despliegue. DEC-003 indica modelo y razonamiento adecuados en futuros encargos.


## Control 13 · 13/12/2026 09:03 Madrid · Almacén / CASA

Objetivo exclusivo: comprobar pedidos ficticios con cantidades, scroll de tabla y ciclo Tab/Shift+Tab; sin código funcional, build, suite ni despliegue. Base 9dc50a0; main 125f857; CASA principal limpia 59c25eb. Worktree aislado limpio y sincronizado; Composer, npm, build y SQLite ficticio disponibles; servidor 8019 no está escuchando. Forge actual y datos locales de TRABAJO sin verificar; última evidencia histórica Forge 85616140. Ningún cambio funcional propio. Próxima acción: verificar que SQLite es el fichero aislado, crear líneas ficticias por factories con cliente coherente, arrancar servidor localhost con sesión de archivo, evaluar y publicar resultados/capturas. Detener servidor. DEC-001 comparar origen y remoto, conservar cambios. DEC-002 publicar cada bloque; 20% relevo, 10% detener, 5% informar inmediatamente. No repetir U00, INC-001, suite o build ni iniciar U02.


## Control 14 · 13/12/2026 09:04 Madrid · Almacén / CASA

Validación acotada en SQLite ficticia preexistente, servidor solo 127.0.0.1:8019, APP_ENV testing, sesión file, correo array y cola sync. Una línea de fábrica vinculada al cliente correcto: producto ficticio U01, 3 palés de 100 unidades, 300 unidades, 0 picos. Pantalla Pedidos a 390×844: 3 registros, resumen 3 palés / 0 picos, total 300 uds y fila 3 / 0 / 300; página sin desbordamiento general (scrollWidth 375). Tabla overflow-x auto, contenedor 362 px, desplazamiento máximo 726 px. Al alcanzar la acción por teclado el navegador desplazó a 715,43 px y la acción Gestionar quedó íntegramente dentro del contenedor. No se verificó un gesto táctil manual; el desplazamiento demostrado es mediante enfoque por teclado.

Menú: abrir da foco al botón de cierre. Se recorrieron 45 pulsaciones Tab y 45 Shift+Tab en dos ciclos independientes; cero focos fuera del menú, 17 destinos distintos observados. Shift+Tab y Tab devuelven entre extremos observados; Escape cierra y retorna foco a Abrir menú. Capturas saneadas de datos ficticios: evidencias-u01/pedidos-cantidades-390.png y pedidos-acciones-390.png. Sin defectos funcionales detectados en el alcance ejercitado; pendiente ensayo táctil real, picos no nulos y validación humana si se exige acreditar esos casos. No se modificó código funcional ni se repitió build/suite. Servidor local detenido.

Rama codex/ubika-u01, punto de partida 9dc50a0, control previo 06ff45a; main 125f857. Forge actual sin verificar, 85616140 evidencia histórica; TRABAJO local sin verificar. SQLite, sesiones y dependencias solo locales e ignoradas. Archivos publicados: este informe y dos capturas; sin cambios de código. Siguiente acción: revisar evidencia U01 y decidir validación táctil y de picos no nulos antes de cierre; no desplegar en este bloque. Prompt: DEC-001 identifica equipo, worktree y Git/Forge, conserva cambios; DEC-002 publica avances y relevo, 20% preparar, 10% detener, 5% informar inmediatamente. Consultar controles 12–14, no repetir U00, INC-001, suite/build acreditados ni iniciar U02; validar únicamente el siguiente bloque autorizado. DEC-003 indicar modelo y razonamiento adecuados en futuros encargos.
