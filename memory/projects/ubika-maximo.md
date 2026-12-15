# Memoria del plan Ubika para MAXIMO

U04.1 en validación por Administración / TRABAJO sobre `d8c1c62` y el relevo CASA `7966196`. Motor en `c09338c` y T01–T08 SQLite 8/126. Avance formal 20/91. [Control 6 y verificaciones pendientes](../../docs/research/UBIKA_U04_1_TAREAS_OPERATIVAS.md).

## U04.1 · Diseño y criterios publicados · 14/12/2026 · Almacén / CASA

Contrato, estados, permisos, integración y matriz T01–T08 en codex/ubika-u04-1. Implementación pendiente. Avance formal 20/91 y U04 0/6. [Diseño y relevo](../../docs/research/UBIKA_U04_1_TAREAS_OPERATIVAS.md).

## U03.6 · Desplegada y verificada técnicamente · 14/12/2026 · Almacén / CASA

Avance vigente 20/91 (21,98 %), U03 6/6. Main y SHA activo d8c1c62, Forge 85767625, diagnóstico 15460175 y migración lote 59. SQLite 1.114/8.009, MySQL 321/2.615, ensayos concurrentes FIFO y FEFO y Vite 69 módulos. Cero clientes con política activa. [Informe vivo y relevo](../../docs/research/UBIKA_U03_6_ROTACION.md).

## U03.5 · Desplegada y verificada técnicamente · 14/12/2026 · Almacén / CASA

Avance al cierre de U03.5 19/91 (20,88 %), U03 5/6 (83,33 %). Main y SHA activo 52fde39, Forge 85765338. Migración aditiva en lote 58 y verificación mediante los diagnósticos 15459355 y 15459376. Activación operativa pendiente de conciliación, cero clientes activados. SQLite 1.109/7.972, MySQL 299/2.485, dos ensayos concurrentes y Vite 69 módulos. [Informe vivo y relevo](../../docs/research/UBIKA_U03_5_RESERVAS.md).

U03.4 cerrada técnicamente en `f604da8`, Forge 85755153. Avance acreditado 18/91 (19,78 %), U03 4/6. La matrícula interna identifica posiciones comprobadas y conserva historial. `stock_pallets` sigue siendo la fuente de saldo. [Informe vivo y prompt de cambio de usuario](../../docs/research/UBIKA_U03_4_MATRICULAS.md) en `codex/ubika-u03-4`. U03.5 requiere encargo explícito.

U03.3 está desplegada y verificada técnicamente en `ce805f1`, Forge 85723594. Avance acreditado 17/91 (18,68 %), U03 3/6. Las fechas viven en la partida y los movimientos nuevos. Las series identifican unidades y se comprueban por artículo del cliente. Consultar el [informe vivo](../../docs/research/UBIKA_U03_3_CONTROLES_FISICOS.md) en `codex/ubika-u03-3` para evidencias, protecciones y limitación de la revisión visual. U02.5 sigue en seguimiento separado. U03.4 requiere un encargo explícito.

## U03.2 · Completada y desplegada · 14/12/2026

Avance al cierre de U03.2 16/91 tareas (17,58 %). U03 2/6.

Main `e8b6183`, Forge `85718043`. MySQL aislado 65 pruebas y 733 aserciones. Suite general 1.092 pruebas y 7.809 aserciones. [Informe vivo y relevo de U03.2](../../docs/research/UBIKA_U03_2_CATALOGO.md)

## U03.1 · Completada y desplegada · 14/12/2026

[Informe vivo y relevo de U03.1](../../docs/research/UBIKA_U03_1_IDENTIDAD_FISICA.md)

Avance al cierre de U03.1: 15/91 tareas (16,48 %). U02.5 conserva la aceptación productiva pendiente.

## U02.5 · Desplegada y técnicamente validada, aceptación productiva pendiente · 14/12/2026

[Informe vivo y relevo de U02.5](../../docs/research/UBIKA_U02_5_ALERTAS.md)

**DEC-004.** Resolver comprobaciones rutinarias con accesos y herramientas autorizados, reutilizar la evidencia vigente y evitar preguntas rutinarias o repetir intentos bloqueados. Consultar el control 5 para los límites y la reanudación.

## Control 7 · U02.4 completada con ajuste visual desplegado · 14/12/2026 · Almacén / TRABAJO

[Informe vivo y relevo de U02.4](../../docs/research/UBIKA_U02_4_FICHA_PEDIDO.md)

## U02.3 · Cerrada · 14/12/2026 08:52 Madrid · Administración / TRABAJO

Panel Hoy desplegado y verificado. Main fab0b6d, Forge 85696959. Avance 13/91 tareas (14,29 %) y 2/16 entregas cerradas. Suite 1.082 pruebas y 7.581 aserciones; MySQL 8.4 y Vite correctos. Los asuntos históricos de colas, alias Forge y exportadores SQL continúan en seguimiento. [Evidencia y relevo](../../docs/research/UBIKA_U02_3_PANEL_HOY.md). U02.4 queda para otro encargo.

## U02.2 · Cerrada · 14/12/2026 08:17 Madrid · Administración / TRABAJO

Pedidos, Entradas, Salidas, Stock y Clientes desplegados y verificados en producción. Main 795fcac, Forge 85694572. Avance 12/91 tareas (13,19 %) y 2/16 entregas cerradas. Suite 1.080 pruebas y 7.489 aserciones; MySQL 8.4 y Vite correctos. Los asuntos históricos de colas, alias Forge y exportadores SQL continúan en seguimiento. [Evidencia y relevo](../../docs/research/UBIKA_U02_2_TABLAS_FILTROS.md). El próximo encargo requiere DEC-001, DEC-002 y autorización explícita para su alcance.


## U02.1 · Cerrada · 14/12/2026 07:46 Madrid · Administración / TRABAJO

Buscador operativo en Forge 85691207 y main 16efe817. Criterios originales acreditados en control 51. La revisión de la ruta, controlador y servicios confirma ejecución síncrona sin trabajos en cola. Avance 11/91 (12,09 %), 2/16 entregas cerradas. U02.2 sigue pendiente. Los contadores generales de cola y los dos asuntos de privacidad quedan como seguimiento de infraestructura. Ver control 53.


## U02.1 · Producción verificada funcionalmente · 14/12/2026 07:09 Madrid · Administración / TRABAJO

Buscador desplegado y operativo en main 16efe817, Forge 85691207. Se abrió por botón y Ctrl+K en sesión autorizada del dominio corporativo; una consulta no sensible devolvió resultados y abrió un destino autorizado. /up y /login HTTP 200, sin migraciones pendientes, worker Running, scheduler instalado cada minuto. Forge Commands terminó sin salida utilizable para contadores de cola y fallidos. U02.1 desplegada y verificada funcionalmente, comprobación operativa de contadores pendiente. Avance formal 10/91 y 2/16 hasta cierre. U02.2 sigue pendiente. Ver control 51 del informe vivo.

## U02.1-E · Estado en CASA · 13/12/2026

El [control 49 de U02.1](../../docs/research/UBIKA_U02_1_BUSCADOR_GLOBAL.md) cierra la sesión de Almacén en CASA. Buscador global sin desplegar. Main b0628fe y Forge 85646756 conservados; candidata independiente 16efe817 verificada. Antes de integrar, Administración debe cerrar la privacidad del alias Forge y de los exportadores SQL. Se conservan todas las evidencias. Avance 10/91 tareas y 2/16 entregas; U02.2 pendiente.


## Cierre vigente de U01 · 13/12/2026 · Almacén / CASA

U01 cerrada y verificada el 13/12/2026 a las 09:18 de Madrid. GitHub main y release activa de Forge en `7cc66e0267e4ce6ff203b6b8e4f07673c894aa28`. Despliegue automático [85638613](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85638613) correcto en 52 s. Hoy, Entradas y Pedidos cargaron con U01 en sesión autorizada de lectura. /up y /login HTTP 200, 75 migraciones aplicadas, 0 pendientes, 0 trabajos pendientes o fallidos, worker activo y scheduler instalado con cinco tareas. U01.1–U01.5 cerradas. Avance global 10/91 tareas y 2/16 entregas cerradas (10,99 % por tareas). U02 sin iniciar. El [informe vivo de U01](../../docs/research/UBIKA_U01_DISENO_2026-12-12.md) recoge preparación, reversión y verificación productiva. Los controles anteriores se conservan como historial.


## Control histórico 9 · 13/12/2026 08:54 Madrid · Almacén / CASA

Inspección exclusivamente, sin cambios funcionales, suite general ni despliegue. CASA actualizó por fast-forward el worktree C:/Users/jorge/.codex/worktrees/u01-casa/WMS_LARAVEL desde dec5a49 hasta f2ecd8e375e23de137d0b8d92578dc16cc40e338, último commit de Administración. Carpeta principal D:/dev/WMS_LARAVEL limpia en 59c25eb y preservada. Main remoto continúa en 125f857. Siete commits nuevos recuperados; INC-001 resuelta y ambas historias conservadas. Comparación estática: 26/26 destinos con rutas, patrones y límites de rol idénticos; configuración no visual idéntica; app, routes y database sin diferencias frente a main. Esto no sustituye validación visual ni ensayo multicliente nuevo.

Control 6 acredita en TRABAJO 1.053 pruebas / 7.048 comprobaciones / 80,84 s, SQLite en memoria, y build 65 módulos / 6,02 s sobre base 2607c76. Logs completos y capturas no están versionados ni disponibles en CASA; evidencia recuperada es el resumen persistente. f2ecd8e añade únicamente flex: 0 0 auto a métricas hasta 640 px, además de documentación: build y comprobación móvil posteriores siguen sin acreditar. U01.1–U01.5 parciales, ninguna cerrada. Forge actual en CASA redirige a Sign in; último estado documentado por Administración: 85616140 Deployed / 125f857. No confundirlo con consulta actual.

Siguiente bloque acotado: comprobar entorno ficticio, publicar control y ejecutar solo build y validación visual de Entradas/Pedidos a 390 px tras f2ecd8e, guardando evidencia saneada y revisando foco/Escape. No repetir suite general idéntica ni U00; no desplegar ni iniciar U02. Informe detallado y prompt en docs/research/UBIKA_U01_DISENO_2026-12-12.md, control 9. Este control sustituye los prompts anteriores que todavía indicaban recuperar código, repetir defectos ya corregidos o desplegar dentro de esta inspección.


## Control histórico 4 · 13/12/2026 07:57 Madrid · Administración / TRABAJO

INC-001 resuelta. Worktree localizado en C:/Users/jorge/.codex/worktrees/ubika-u01/WMS_LARAVEL, rama codex/ubika-u01. Recuperación local 2822f20d22b8a74d464ca4b7ff862d0be6109a6c. Merge normal con dec5a49 de CASA, preservando ambas historias y registros completos, publicado en 3cf6f93a42791afca42677d2bb1cdf6f105dbce2. SHA remoto comprobado con git ls-remote. Main permanece en 125f857. Ningún despliegue nuevo. Forge actual pendiente de consulta, última evidencia 85616140.
Recuperados 13 archivos de U01, incluidos config/wms.php, resources/css/u01.css, resources/js/app.js, resources/views/layouts/dashboard.blade.php, resources/views/dashboard/index.blade.php, vite.config.js, tests/Feature/UbikaNavigationTest.php, modelos HTML y sistema visual. Todos publicados. Documentos de CASA conservados por merge. Los seis archivos ajenos conservan SHA-256. CASA local no se ha inspeccionado desde TRABAJO.
Capturas previas y posteriores se observaron en el chat del 12/12, pero no se encontraron archivos de capturas versionados en docs ni exportados en storage. No se declaran perdidas, exportación persistente pendiente. Resultado focalizado recuperado del chat, 36 pruebas y 317 comprobaciones. Builds observados correctos. Cache PHPUnit modificada el 12/12 20:34, con dos defectos en ClientGoodsReceiptDocumentTest y DecaModuleTest. No sustituye una salida completa. Hay que reproducirlos y contrastarlos con la reorganización de secciones.
Estado U01.1–U01.5 parcial, ninguna cerrada. Suite final, revisión visual completa en cuatro tamaños, capturas persistentes, etiquetas accesibles de perfil/salir en móvil, revisión de diff, despliegue y verificación pendientes. U00 cerrada. U02 sin iniciar.
Primera acción exacta. Consultar Forge, reproducir los dos defectos de PHPUnit sobre el commit publicado y verificar si responden al nuevo mapa o a una pérdida de acceso. Publicar cada corrección antes de pruebas prolongadas. El servidor ficticio 8011 no está activo al reanudar, reiniciar desde el entorno independiente existente sin regenerar datos ni tocar .env.
La falta de créditos interrumpió la sesión anterior antes de publicar el código. Las comprobaciones y la publicación autorizada han vuelto a funcionar en esta sesión.

### Prompt del control 4

DEC-001. Identifica CASA o TRABAJO y el origen del worktree, lee AGENTS.md, memoria, maestro e informe vivo. Comprueba status, remoto, rama, HEAD y fetch, contrasta main y Forge. Conserva todos los cambios ajenos y evita trabajar sobre la carpeta principal atrasada.
DEC-002 reforzada. Publica el punto de control antes de nuevas modificaciones y cada avance técnico significativo, como máximo cada diez minutos efectivos cuando sea posible. Publica antes de suites, builds, comprobaciones prolongadas y despliegues. Mantén informe vivo, memoria, SESSION_LOG.md y resumen compartido actualizados con hora, área/equipo, rama/commit, archivos, pruebas, pendientes y primera acción. Reserva recursos para el relevo. Parciales solo en desarrollo, nunca en main ni producción.
Continúa U01.1–U01.5 en codex/ubika-u01. INC-001 ya está resuelta por 2822f20 y merge 3cf6f93 con CASA dec5a49. No reinicies ni reconstruyas código. Revisa el último control antes de actuar. Reproduce los defectos cacheados, revisa accesibilidad móvil y completa capturas y validación de 1920, 1366, 1024 y 390 px con datos ficticios. Publica antes de la suite general y build, registra resultados persistentes. Integra en main y despliega solo con aceptación satisfecha y verifica Forge. Conserva U00 cerrada y seis archivos ajenos. No iniciar U02.


Actualización del 12 de diciembre de 2026. Se conservan las decisiones de U00, el desarrollo propio de MAXIMO en español y la prioridad de continuidad productiva.

## Documentos canónicos

- **Referencia principal** · [Índice maestro Ubika, revisión 3.6](../../MAXIMO_WMS_Plan_Ubika_2026-12-12.md). Jorge lo designó para las 91 tareas, los criterios de cierre, los 18 casos de aceptación y la coordinación entre Administración y Almacén. Los informes técnicos posteriores con evidencia actualizan los estados.
- [Plan de ejecución: U00–U15 y 91 tareas](../../docs/research/UBIKA_WMS_PLAN_EJECUCION_2026-12-09.md).
- [Estudio de referencia](../../docs/research/UBIKA_WMS_ESTUDIO_2026-12-09.md).
- [Informe de U00 y continuidad](../../docs/research/UBIKA_U00_BASE_COMPROBADA_2026-12-09.md).
- [Mantenimiento U00-I02–I05](../../docs/research/UBIKA_U00_MANTENIMIENTO_2026-12-10.md).
- [Copia real U00-I04 del 11/12](../../docs/research/UBIKA_U00_I04_COPIA_REAL_2026-12-11.md).
- [Última entrega U00-I04: restauración y custodia verificadas](../../docs/research/UBIKA_U00_I04_RESTAURACION_2026-12-11.md).
- [Procedimiento U00-I04: acceso, copia integral y restauración](../../docs/research/UBIKA_U00_I04_RECUPERACION_2026-12-10.md).
- [Reglas del proyecto](../../AGENTS.md).

## Forma de trabajar entre chats

**DEC-001 · 12/12/2026.** Cada prompt para Codex debe empezar por el bloque de relevo del índice maestro, también en correcciones y reanudaciones. CASA corresponde a `D:\dev\WMS_LARAVEL` y TRABAJO a `C:\DEV\WMS_LARAVEL_PORTATIL`. El rol y el equipo son independientes. Revisar el último informe de ambas áreas y evitar duplicar tareas. Antes de trabajar, comprobar la carpeta, cambios pendientes, rama, remoto, commit compartido, GitHub y Forge. Aislar el trabajo sobre la base correcta, sin descartar cambios ni asumir sincronización. Al terminar, devolver equipo, rama, commit publicado, estado de Forge, pendientes solo locales y siguiente acción para el otro equipo.

El 12/12 se comprobó la base inicial de TRABAJO. La carpeta principal estaba en `39d4212`, 11 commits detrás de `origin/main`. GitHub y Forge coincidían en `ef5508e`, despliegue `85400660`. Se utilizó `codex/ubika-maintenance`. No consta una publicación más reciente desde CASA en las referencias revisadas. No se puede deducir el estado local de CASA.

1. Leer esta memoria, la entrega pedida y el informe de la última entrega.
2. Comprobar GitHub/Forge y el estado local actual: las versiones registradas aquí son fotografías, no garantías de actualidad.
3. Ejecutar únicamente el punto pedido y sus requisitos necesarios, preservando trabajos ajenos.
4. Probar reglas de inventario y concurrencia con MySQL aislado. No usar operaciones reales como datos de prueba.
5. Publicar los cambios de software por GitHub → Forge y verificar su resultado; no pedir otra autorización genérica.
6. Actualizar las casillas con evidencia real, el informe y esta memoria. Terminar indicando qué debe pedir Jorge en el nuevo chat.
7. No iniciar automáticamente la siguiente entrega. No crear un nuevo chat por la mera intención de abrirlo después.

## Estado de ejecución

- **U00 cerrada el 12/12/2026. 5 de 91 tareas terminadas y 86 pendientes.** Ensayo inicial con datos ficticios del 09/12. 1.047 tests de suite completa, 267 regresiones MySQL y 10 pruebas de concurrencia, 75 migraciones en vacío y restauración coincidente de 46 tablas/2 documentos. Commit `44c07f21e85019d5d765400b20b0cb7acb3712a5`, Forge `85311163` **Deployed** con el mismo SHA, log terminado y acceso web recargado sin errores de consola.
- U01–U15: pendientes; ninguna mejora funcional de esas entregas se considera implementada.
- **U00-I02, I03 e I05 completados y desplegados.** PHP CLI/FPM 8.4.28, Laravel 12.76.0, Carbon 3.15.2; auditorías Composer y npm sin avisos en la comprobación del 10/12. Suite final: 1.050 tests / 6.851 assertions; MySQL: 267 / 1.412; concurrencia: 10 / 91. Código final `3bf5987748bd8052c6c8da9b9290a47a4300b75f`, Forge `85347920` **Deployed**; publicación inicial `ce3ba22`, Forge `85347437`. El cierre documental posterior es solo documentación.

- **U00-I04 cerrada.** El 12/12/2026 a las 19:59:43 de Madrid se verificó la coincidencia de la clave y el responsable confirmó su custodia independiente del PC. La copia cifrada externa se contrastó el 12/12 con la huella privada del 11/12. El laboratorio aislado recuperó las 46 tablas y 20.257 filas, sin huérfanos en 79 relaciones. Coincidieron 233 archivos y se comprobaron siete respuestas HTTP. Laboratorio cerrado y acceso temporal retirado. Consultar el informe de restauración.
- U00-I01 conserva los seis archivos de correo y pruebas de la carpeta principal. No integrarlos en el mantenimiento.
- Diagnóstico de consulta disponible en Forge mediante `php8.4 artisan wms:maintenance:status`. Revisar también el calendario y el proceso de cola.

## Hallazgos que el siguiente chat debe conservar

- La versión remota ya incorpora creación idempotente de entradas, matriz CHI y reparto de palés entre ubicaciones. No desarrollar sobre la base local anterior perdiendo esas mejoras.
- Sidebar de escritorio, portal, inventario por ubicaciones, parciales, palés/picos, stock negativo controlado, importadores y trazabilidad ya existen. Evolucionarlos respetando sus reglas.
- Los estados actuales no implementan reservas generales ni todas las fases de Ubika. No presentar funcionalidades futuras como existentes.
- Los avisos de PHP/dependencias detectados en U00 fueron atendidos en el mantenimiento del 10/12. Renovar auditorías en futuras entregas; no ejecutar actualizaciones masivas automáticas.
- La exportación de backups del WMS sanea campos sensibles: por sí sola no acredita una restauración integral de credenciales/configuración. El ensayo inicial U00 usó datos ficticios. El 11/12 se añadió copia real de producción y restauración aislada verificada; ver informe U00-I04.

### Evidencias de la publicación del 12/12/2026

- GitHub `main` y [Forge 85595951](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85595951) coincidieron en `483c0ff`. Los ocho documentos de U00 se publicaron sin cambios de código ni de esquema. Compilación y activación terminadas, sin migraciones pendientes y con señal de reinicio de la cola.
- [Diagnóstico 15363540](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15363540) a las 12:06 de Madrid. Producción sin mantenimiento ni depuración, PHP 8.4.28, Laravel 12.76.0 y MySQL 8.4.9. Se contaron 75 migraciones aplicadas, 0 pendientes, 0 trabajos en cola y 0 fallidos. Exportación diaria saneada completada el 12/12 a las 02:30 UTC, archivo presente. La copia integral del 11/12 es independiente de esta exportación.
- Worker activo y programador instalado cada minuto. El [calendario 15363562](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15363562) confirmó las cinco tareas de alertas, instantáneas de stock, copia diaria y las dos limpiezas. El listado permite comprobar la programación, sin acreditar todas las ejecuciones pasadas.
- Formulario de acceso y página de salud disponibles. No se inició una sesión de negocio ni se ejecutaron tareas manualmente. Se cotejaron las 91 tareas, los 16 criterios de cierre y los 18 casos de aceptación. Las series de pruebas de software indicadas arriba corresponden a las fechas originales.

- La revisión 3.2 quedó publicada en `dfbd80b`, Forge `85615858` **Deployed**. El diagnóstico `15374896` de las 20:09 de Madrid confirmó 75 migraciones aplicadas, ninguna pendiente y cero trabajos pendientes o fallidos. El calendario `15374903` mostró las cinco tareas previstas.
- El 12/12/2026 Jorge confirmó que comprobó personalmente el acceso a la copia de la clave desde otro dispositivo, sin depender de TRABAJO. La coincidencia se comprobó localmente a las 19:59:43 de Madrid. La prueba en el otro dispositivo está acreditada por su declaración.
- El 12/12 se ejecutaron en el entorno aislado de TRABAJO la suite general con SQLite en memoria (1.050 pruebas superadas y 6.851 comprobaciones en 115,25 s) y el build de Vite (64 módulos, 7,68 s). Consultar el [registro de sesiones](../../SESSION_LOG.md).

## Publicación y próximo chat

Publicaciones documentales verificadas el 12/12 en GitHub y Forge, `483c0ff` en `85595951` y `b1afb6e` en `85596098`. El diagnóstico `15363643` de las 12:09 ya confirmaba 75 migraciones aplicadas, ninguna pendiente y cero trabajos pendientes o fallidos. Consultar el informe de relevo para el commit y despliegue de la revisión 3.5. Al preparar la revisión 3.5, la carpeta principal de TRABAJO seguía en `39d4212`, 14 commits por detrás de `dfbd80b`. Se mantuvo separada de la rama de publicación.

**Relevo CASA / TRABAJO.** Revisar el último informe de Administración y Almacén, identificar carpeta y rama, actualizar las referencias de GitHub y cotejar el commit compartido con Forge antes de modificar archivos. Conservar los cambios locales y aislar el trabajo sobre la base correcta. CASA sigue sin comprobar. En TRABAJO quedaron seis archivos de correo y pruebas al margen de esta entrega.

**Instrucción para el próximo chat.** Identifica CASA o TRABAJO y aplica el protocolo de relevo antes de editar. Lee la memoria, el maestro 3.3 o posterior y el último informe de U00. Solo si Jorge lo solicita expresamente, ejecuta U01 y detente al terminar esa entrega.

No repetir la ventana de mantenimiento, la captura, la restauración ni el alta de SSH para este cierre. Los archivos de recuperación, sus verificaciones y los asistentes quedan exclusivamente bajo custodia privada. Si el trabajo se retoma en otro equipo, comprobar que el commit compartido está disponible antes de editar el plan.

## DEC-002 · Continuidad obligatoria · 12/12/2026

La continuidad entre Administración y Almacén, CASA y TRABAJO, cuentas y sesiones prevalece sobre intentar terminar una implementación con recursos insuficientes. Aplicar DEC-001 antes de modificar archivos.

1. Controlar el contexto y los límites de uso que sean visibles. Reservar capacidad para guardar y documentar el estado y entregar el relevo. No afirmar que se conocen créditos o límites que la plataforma no expone.
2. Después de cada avance significativo, actualizar el resumen compartido, SESSION_LOG.md, la memoria técnica y el registro de la entrega. Registrar trabajo realizado, archivos modificados, decisiones, pruebas, resultados, pendientes y primera acción del siguiente usuario.
3. Ante proximidad conocida al límite de contexto, tokens, créditos o disponibilidad, detener nuevas modificaciones en un punto seguro y priorizar el relevo.
4. Si el encargo queda interrumpido, guardar el trabajo, comprobar Git, identificar archivos y cambios pendientes, preservar íntegramente trabajos ajenos y publicar el avance parcial en una rama de desarrollo identificada cuando sea seguro y esté autorizado. Nunca incorporar código incompleto en main ni desplegarlo.
5. Si no puede publicarse, indicar qué queda exclusivamente local, su carpeta exacta y cómo transferirlo. Actualizar los documentos de continuidad y generar el informe completo con la capacidad restante. Una interrupción no cierra la tarea.
6. No declarar completado lo inconcluso, exigir al siguiente usuario que reconstruya por suposición, repetir operaciones acreditadas, publicar secretos o datos de producción, ni comenzar otra entrega automáticamente.
7. Todo prompt de continuación comienza con DEC-001 e incorpora esta misma DEC-002. Dejar un prompt autónomo con el punto exacto de reanudación.

### Informe obligatorio en caso de interrupción

INICIO INFORME DE RELEVO MAXIMO WMS

Fecha y hora de Madrid
Usuario o área
Equipo de origen CASA / TRABAJO
Entrega y subtarea
Motivo de interrupción

ESTADO GENERAL

Objetivo original
Trabajo completado, parcialmente completado y pendiente
Criterios de aceptación satisfechos y pendientes

ESTADO TÉCNICO

Carpeta utilizada y repositorio
Rama de desarrollo y commit de partida
Último commit local y último commit publicado
Estado de GitHub y Forge
Archivos modificados
Cambios sin commit y sin publicar
Trabajo disponible únicamente en local
Cambios ajenos preservados

PRUEBAS Y VALIDACIONES

Pruebas realizadas y resultados
Pruebas pendientes y estado del build
Errores detectados, limitaciones y riesgos pendientes

CONTINUIDAD

Decisiones adoptadas y documentación actualizada
Archivos que debe consultar el siguiente usuario
Punto exacto donde se ha detenido el trabajo
Primera acción del siguiente usuario
Instrucciones para continuar
Acciones que no deben repetirse
Bloqueos reales

PROMPT DE CONTINUACIÓN

Incluir un prompt autónomo que comience por el protocolo CASA/TRABAJO DEC-001 e incorpore DEC-002, con la tarea pendiente y su estado verificable.

FIN INFORME DE RELEVO MAXIMO WMS

## Punto de control 2 · 12/12/2026

Forge cotejado al comenzar. 85616140 Deployed con 125f857, igual que main. DEC-002 publicada en rama de desarrollo en c1f973a.
Implementación provisional en config/wms.php, resources/views/layouts/dashboard.blade.php, resources/views/dashboard/index.blade.php, resources/css/u01.css, resources/js/app.js y vite.config.js. Se conservan 26 destinos con sus restricciones de rol. Navegación agrupada por trabajo real, salto a contenido y foco móvil. No hay migraciones ni cambios en cálculos, stock, correos o endpoints.
Regresiones de navegación y roles con el nuevo UbikaNavigationTest. 36 pruebas, 317 comprobaciones, 2,61 s, todas correctas en SQLite en memoria. Build Vite correcto. Detectada y corregida prioridad CSS antigua durante revisión visual.
Entorno ficticio de capturas disponible solo en 127.0.0.1:8011. SQLite independiente en storage/app/private/u01-visual.sqlite. Docker MySQL de U00 está apagado. No se arrancó ni se modificó producción. Capturas iniciales de dashboard, entradas y pedidos observadas en la sesión. Exportación de evidencia visual persistente pendiente.
Pendiente. Suite general, validación responsive y teclado completa, pantallas modelo Hoy/pedidos/ficha/PDA, documentación individual U01.1–U01.5 y filtros, revisión del diff, publicación e inspección de producción. Ninguna tarea U01 se da por cerrada.
Primera acción al retomar. Revisar este checkpoint y Git, ejecutar o recoger la suite pendiente y comprobar el diseño en el servidor ficticio. Evitar duplicar cambios existentes. No repetir U00 ni iniciar U02.

## Control vigente y DEC-002 reforzada · Almacén / CASA · 12/12/2026 21:27 Madrid

U01 autorizada y en recuperación; ninguna tarea U01 cerrada. origin/main está en `125f857`; el único commit de Administración en `codex/ubika-u01` es `c1f973a`, solo siete documentos. No están publicados los cambios técnicos ni capturas comunicados; su ubicación actual en TRABAJO está sin verificar. No duplicar implementación. CASA principal limpia en `59c25eb`, 18 commits detrás; worktree aislado `C:\Users\jorge\.codex\worktrees\u01-casa\WMS_LARAVEL`. Forge pide autenticación: estado actual sin verificar. No se toca producción ni se reabre U00. Se conservan 5/91 tareas cerradas, 86 pendientes y 1/16 entregas cerradas; los 16 criterios de cierre y 18 casos siguen intactos.

DEC-002 reforzada: reutilizar `docs/research/UBIKA_U01_DISENO_2026-12-12.md` como informe vivo y resumen compartido. Publicar control inicial antes de código; actualizar tras avances y máximo diez minutos efectivos cuando sea posible; publicar antes de pruebas prolongadas, builds, revisiones extensas y despliegues. Cada control incluye fecha/hora Madrid, usuario/área/equipo, tarea, rama/commit, archivos, completado/pendiente, pruebas, cambios no publicados, bloqueos, primera acción y prompt autónomo DEC-001 + DEC-002. Reservar recursos para guardar/publicar sin esperar avisos; parciales solo en desarrollo, nunca incompletos en main ni producción. Norma permanente completa en AGENTS.md.

Primera acción en TRABAJO: `git -C C:\DEV\WMS_LARAVEL_PORTATIL worktree list`; localizar el checkout U01, revisar/guardar cambios técnicos antes de integrar los controles de CASA y publicar mediante push normal a la misma rama. Seguir el prompt autónomo del informe vivo. No incorporar los seis archivos de correo/pruebas. Maestro revisión 3.4 y plan técnico revisión 8. Los estados anteriores de U01 sin iniciar son históricos y quedan sustituidos por este control. U02 no iniciada.
**Actualización 21:30 Madrid.** Control 2 guardado localmente en d7261bb; push Git rechazado por permisos de la cuenta local. Publicación de continuidad por el conector GitHub autenticado como maximoslu, sin cambiar credenciales ni main. Login y /up de producción devuelven HTTP 200; estado interno y SHA de Forge sin verificar. El control 3 del informe vivo documenta las cinco tareas bloqueadas, AC01/AC14 pendientes y archivos candidatos de recuperación. No se ha modificado código ni ejecutado suite/build U01. Copia compartible localizada en CASA, revisión previa 3.3 sin aportaciones exclusivas; actualizar a 3.4 y cotejar hash. El prompt del control 2 sigue vigente.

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


## INC-002 · 13/12/2026 · Administración / TRABAJO

Cierre técnico verificado en main b0628fe, Forge 85646756. U02 sincronizada sin reaplicar el parche ni desplegar el buscador. Accesos históricos sin verificar. Consultar el control 7 de docs/research/UBIKA_U02_1_BUSCADOR_GLOBAL.md para evidencias, límites y relevo.

## U02.1-B · 13/12/2026 · Administración / TRABAJO

Endpoint autenticado GET /busqueda-global y proveedor Pedidos implementados en desarrollo. Pruebas focalizadas en c505712, 27 correctas y 263 aserciones en SQLite en memoria con datos ficticios. La empresa se toma de la cuenta autenticada y se aplica en SQL. INC-002 sigue intacta. U02.1 sigue abierta por proveedores restantes, interfaz y validación de cierre. U02.2 sigue pendiente. Detalle y relevo en el control 11 de docs/research/UBIKA_U02_1_BUSCADOR_GLOBAL.md.

## U02.1-C · 13/12/2026 · Administración / TRABAJO

Cinco proveedores publicados y validados en desarrollo: Artículos y variantes, Lotes, Ubicaciones, Clientes y Documentos. Comprobación conjunta GlobalSearchTest y AjaxSearchTest sobre 132ecf4: 32 pruebas, 422 aserciones en SQLite en memoria. U02.1 sigue abierta por interfaz y verificación de cierre. Main b0628fe, Forge 85646756. U02.2 sigue pendiente. Ver control 19 de docs/research/UBIKA_U02_1_BUSCADOR_GLOBAL.md para evidencias, límites y relevo.

## U02.1-D · 13/12/2026 · Administración / TRABAJO

Diálogo de búsqueda integrado en la cabecera U01 y validado en desarrollo. Cuatro perfiles ficticios, escritorio y móvil 390 × 844, teclado, retorno del foco, menú U01 y navegación a un pedido autorizados. 68 pruebas y 739 aserciones, Vite 67 módulos. Capturas ficticias en docs/research/evidencias-u02. Consultar control 25 de docs/research/UBIKA_U02_1_BUSCADOR_GLOBAL.md. U02.1-E pendiente, U02.2 sin iniciar.

## U02.1-E · 13/12/2026 · Administración / TRABAJO

Aceptación parcial, bloqueada para integración. MySQL 8.4.13 verifica compatibilidad, AC01/AC14 y 70 pruebas/750 aserciones. POST con CSRF evita registrar q en la URL y los errores SQL se sanean. Navegador valida errores, caída de red y respuesta tardía. Con 19.208 líneas de pedido el perfil Cliente supera 250 ms, p95 máxima 3.496,78 ms. Falta estabilizar el plan y verificar el tratamiento de cuerpos y trazas en la infraestructura. Control 30 y matriz de aceptación en docs/research/UBIKA_U02_1_BUSCADOR_GLOBAL.md. U02.2 sigue pendiente.

## Relevo de Administración a Almacén · 13/12/2026 · TRABAJO

Código, pruebas y resultados U02.1-E publicados hasta 95caaf8. Las [instrucciones de reproducción del laboratorio desde CASA](../../docs/research/UBIKA_U02_MYSQL_CASA.md) permiten generar sus propios datos ficticios. El control 31 del informe vivo documenta la sincronización, los límites y la primera acción. Integración pendiente por p95 en Pedidos para Cliente y comprobación de trazas.

U02.2 · 14/12/2026 · Implementación publicada en codex/ubika-u02-2. Validación inicial SQLite superada. El control vivo de tablas y filtros recoge evidencias y continuación MySQL/navegador. Avance formal 11/91 hasta completar validación y despliegue.

U02.3 en desarrollo en codex/ubika-u02-3. El panel Hoy y sus filtros se publican antes de contrastar cifras, perfiles, navegador y producción. Avance formal 12/91. Véase el informe vivo de U02.3.

U03.2 abierta el 14/12/2026 por Administración / TRABAJO. Avance formal 15/91. Consultar docs/research/UBIKA_U03_2_CATALOGO.md en codex/ubika-u03-2.

U03.2 control 2 · Implementación focalizada publicada en desarrollo. SQLite 3 pruebas y 69 aserciones. Pendientes MySQL, suite, build, revisión visual y verificación productiva. Avance 15/91. Véase el informe vivo de U03.2.

U03.2 control 3 · Candidata validada con MySQL 65/733, suite SQLite 1.092/7.809, Vite 69 módulos y revisión móvil. Avance 15/91 hasta verificación en producción. Véase el informe vivo U03.2.
