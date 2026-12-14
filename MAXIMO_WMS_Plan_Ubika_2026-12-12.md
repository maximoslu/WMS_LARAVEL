# MAXIMO WMS · Plan maestro Ubika

## Control 7 · U02.4 completada con ajuste visual desplegado · 14/12/2026 · Almacén / TRABAJO

[Informe vivo y relevo de U02.4](docs/research/UBIKA_U02_4_FICHA_PEDIDO.md)

## U02.3 · Cerrada · 14/12/2026 08:52 Madrid · Administración / TRABAJO

Panel Hoy desplegado y verificado. Main fab0b6d, Forge 85696959. Avance 13/91 tareas (14,29 %) y 2/16 entregas cerradas. Suite 1.082 pruebas y 7.581 aserciones; MySQL 8.4 y Vite correctos. Los asuntos históricos de colas, alias Forge y exportadores SQL continúan en seguimiento. [Evidencia y relevo](docs/research/UBIKA_U02_3_PANEL_HOY.md). U02.4 queda para otro encargo.

## U02.2 · Cerrada · 14/12/2026 08:17 Madrid · Administración / TRABAJO

Pedidos, Entradas, Salidas, Stock y Clientes desplegados y verificados en producción. Main 795fcac, Forge 85694572. Avance 12/91 tareas (13,19 %) y 2/16 entregas cerradas. Suite 1.080 pruebas y 7.489 aserciones; MySQL 8.4 y Vite correctos. Los asuntos históricos de colas, alias Forge y exportadores SQL continúan en seguimiento. [Evidencia y relevo](docs/research/UBIKA_U02_2_TABLAS_FILTROS.md). El próximo encargo requiere DEC-001, DEC-002 y autorización explícita para su alcance.


## U02.1 · Cerrada · 14/12/2026 07:46 Madrid · Administración / TRABAJO

Buscador operativo en Forge 85691207 y main 16efe817. Criterios originales acreditados en control 51. La revisión de la ruta, controlador y servicios confirma ejecución síncrona sin trabajos en cola. Avance 11/91 (12,09 %), 2/16 entregas cerradas. U02.2 sigue pendiente. Los contadores generales de cola y los dos asuntos de privacidad quedan como seguimiento de infraestructura. Ver control 53.


## U02.1 · Producción verificada funcionalmente · 14/12/2026 07:09 Madrid · Administración / TRABAJO

Buscador desplegado y operativo en main 16efe817, Forge 85691207. Se abrió por botón y Ctrl+K en sesión autorizada del dominio corporativo; una consulta no sensible devolvió resultados y abrió un destino autorizado. /up y /login HTTP 200, sin migraciones pendientes, worker Running, scheduler instalado cada minuto. Forge Commands terminó sin salida utilizable para contadores de cola y fallidos. U02.1 desplegada y verificada funcionalmente, comprobación operativa de contadores pendiente. Avance formal 10/91 y 2/16 hasta cierre. U02.2 sigue pendiente. Ver control 51 del informe vivo.

## U02.1-E · Estado en CASA · 13/12/2026

El [control 49 de U02.1](docs/research/UBIKA_U02_1_BUSCADOR_GLOBAL.md) cierra la sesión de Almacén en CASA. Buscador global sin desplegar. Main b0628fe y Forge 85646756 conservados; candidata independiente 16efe817 verificada. Antes de integrar, Administración debe cerrar la privacidad del alias Forge y de los exportadores SQL. Se conservan todas las evidencias. Avance 10/91 tareas y 2/16 entregas; U02.2 pendiente.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).


## Cierre vigente de U01 · 13/12/2026 · Almacén / CASA

U01 cerrada y verificada el 13/12/2026 a las 09:18 de Madrid. GitHub main y release activa de Forge en `7cc66e0267e4ce6ff203b6b8e4f07673c894aa28`. Despliegue automático [85638613](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85638613) correcto en 52 s. Hoy, Entradas y Pedidos cargaron con U01 en sesión autorizada de lectura. /up y /login HTTP 200, 75 migraciones aplicadas, 0 pendientes, 0 trabajos pendientes o fallidos, worker activo y scheduler instalado con cinco tareas. U01.1–U01.5 cerradas. Avance global 10/91 tareas y 2/16 entregas cerradas (10,99 % por tareas). U02 sin iniciar. El [informe vivo de U01](docs/research/UBIKA_U01_DISENO_2026-12-12.md) recoge preparación, reversión y verificación productiva. Los controles anteriores se conservan como historial.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).


## Control histórico 9 · 13/12/2026 08:54 Madrid · Almacén / CASA

Inspección exclusivamente, sin cambios funcionales, suite general ni despliegue. CASA actualizó por fast-forward el worktree C:/Users/jorge/.codex/worktrees/u01-casa/WMS_LARAVEL desde dec5a49 hasta f2ecd8e375e23de137d0b8d92578dc16cc40e338, último commit de Administración. Carpeta principal D:/dev/WMS_LARAVEL limpia en 59c25eb y preservada. Main remoto continúa en 125f857. Siete commits nuevos recuperados; INC-001 resuelta y ambas historias conservadas. Comparación estática: 26/26 destinos con rutas, patrones y límites de rol idénticos; configuración no visual idéntica; app, routes y database sin diferencias frente a main. Esto no sustituye validación visual ni ensayo multicliente nuevo.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

Control 6 acredita en TRABAJO 1.053 pruebas / 7.048 comprobaciones / 80,84 s, SQLite en memoria, y build 65 módulos / 6,02 s sobre base 2607c76. Logs completos y capturas no están versionados ni disponibles en CASA; evidencia recuperada es el resumen persistente. f2ecd8e añade únicamente flex: 0 0 auto a métricas hasta 640 px, además de documentación: build y comprobación móvil posteriores siguen sin acreditar. U01.1–U01.5 parciales, ninguna cerrada. Forge actual en CASA redirige a Sign in; último estado documentado por Administración: 85616140 Deployed / 125f857. No confundirlo con consulta actual.

Siguiente bloque acotado: comprobar entorno ficticio, publicar control y ejecutar solo build y validación visual de Entradas/Pedidos a 390 px tras f2ecd8e, guardando evidencia saneada y revisando foco/Escape. No repetir suite general idéntica ni U00; no desplegar ni iniciar U02. Informe detallado y prompt en docs/research/UBIKA_U01_DISENO_2026-12-12.md, control 9. Este control sustituye los prompts anteriores que todavía indicaban recuperar código, repetir defectos ya corregidos o desplegar dentro de esta inspección.


## Control histórico 4 · 13/12/2026 07:57 Madrid · Administración / TRABAJO

INC-001 resuelta. Worktree localizado en C:/Users/jorge/.codex/worktrees/ubika-u01/WMS_LARAVEL, rama codex/ubika-u01. Recuperación local 2822f20d22b8a74d464ca4b7ff862d0be6109a6c. Merge normal con dec5a49 de CASA, preservando ambas historias y registros completos, publicado en 3cf6f93a42791afca42677d2bb1cdf6f105dbce2. SHA remoto comprobado con git ls-remote. Main permanece en 125f857. Ningún despliegue nuevo. Forge actual pendiente de consulta, última evidencia 85616140.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Recuperados 13 archivos de U01, incluidos config/wms.php, resources/css/u01.css, resources/js/app.js, resources/views/layouts/dashboard.blade.php, resources/views/dashboard/index.blade.php, vite.config.js, tests/Feature/UbikaNavigationTest.php, modelos HTML y sistema visual. Todos publicados. Documentos de CASA conservados por merge. Los seis archivos ajenos conservan SHA-256. CASA local no se ha inspeccionado desde TRABAJO.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Capturas previas y posteriores se observaron en el chat del 12/12, pero no se encontraron archivos de capturas versionados en docs ni exportados en storage. No se declaran perdidas, exportación persistente pendiente. Resultado focalizado recuperado del chat, 36 pruebas y 317 comprobaciones. Builds observados correctos. Cache PHPUnit modificada el 12/12 20:34, con dos defectos en ClientGoodsReceiptDocumentTest y DecaModuleTest. No sustituye una salida completa. Hay que reproducirlos y contrastarlos con la reorganización de secciones.
Estado U01.1–U01.5 parcial, ninguna cerrada. Suite final, revisión visual completa en cuatro tamaños, capturas persistentes, etiquetas accesibles de perfil/salir en móvil, revisión de diff, despliegue y verificación pendientes. U00 cerrada. U02 sin iniciar.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Primera acción exacta. Consultar Forge, reproducir los dos defectos de PHPUnit sobre el commit publicado y verificar si responden al nuevo mapa o a una pérdida de acceso. Publicar cada corrección antes de pruebas prolongadas. El servidor ficticio 8011 no está activo al reanudar, reiniciar desde el entorno independiente existente sin regenerar datos ni tocar .env.
La falta de créditos interrumpió la sesión anterior antes de publicar el código. Las comprobaciones y la publicación autorizada han vuelto a funcionar en esta sesión.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

### Prompt del control 4

DEC-001. Identifica CASA o TRABAJO y el origen del worktree, lee AGENTS.md, memoria, maestro e informe vivo. Comprueba status, remoto, rama, HEAD y fetch, contrasta main y Forge. Conserva todos los cambios ajenos y evita trabajar sobre la carpeta principal atrasada.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
DEC-002 reforzada. Publica el punto de control antes de nuevas modificaciones y cada avance técnico significativo, como máximo cada diez minutos efectivos cuando sea posible. Publica antes de suites, builds, comprobaciones prolongadas y despliegues. Mantén informe vivo, memoria, SESSION_LOG.md y resumen compartido actualizados con hora, área/equipo, rama/commit, archivos, pruebas, pendientes y primera acción. Reserva recursos para el relevo. Parciales solo en desarrollo, nunca en main ni producción.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Continúa U01.1–U01.5 en codex/ubika-u01. INC-001 ya está resuelta por 2822f20 y merge 3cf6f93 con CASA dec5a49. No reinicies ni reconstruyas código. Revisa el último control antes de actuar. Reproduce los defectos cacheados, revisa accesibilidad móvil y completa capturas y validación de 1920, 1366, 1024 y 390 px con datos ficticios. Publica antes de la suite general y build, registra resultados persistentes. Integra en main y despliega solo con aceptación satisfecha y verifica Forge. Conserva U00 cerrada y seis archivos ajenos. No iniciar U02.


**Edición compartida del 13 de diciembre de 2026 · Revisión 3.6 · Administración y Almacén · España peninsular**
16 entregas · 91 tareas principales · 5 asuntos de mantenimiento de U00 · 18 casos de aceptación

> **U00 y U01 cerradas y verificadas.** U02–U15 pendientes. El avance y las evidencias del cierre productivo de U01 constan en el control vigente.

## Cómo usar esta fuente en ChatGPT

Este archivo reúne el plan detallado, sus criterios de cierre y el estado comunicado por Codex. Se puede consultar desde cualquiera de los dos equipos sin abrir las conversaciones anteriores. El índice de entregas permite identificar las dependencias de cada fase. Para encontrar una tarea concreta, buscar su código completo, por ejemplo `U03.5`.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

- **Administración** valida pedidos, clientes, permisos, documentos, servicios, facturación, costes e integraciones.
- **Almacén** valida la operación física, el escaneo, las unidades, la ubicación, la preparación, el conteo, la carga y las incidencias.
- **ChatGPT** mantiene el índice en el hilo maestro, recoge las decisiones de ambas áreas y redacta el encargo para Codex que se le solicite.
- **Codex** comprueba el entorno técnico, ejecuta la entrega solicitada, actualiza la documentación técnica y devuelve evidencias. La pertenencia al proyecto de ChatGPT no otorga permisos de producción.

El hilo maestro de WMS concentra los acuerdos y resultados. Las conversaciones de detalle pueden mantenerse dentro del mismo proyecto. Al terminar, llevar al hilo maestro el informe de retorno del final de este documento. Conservar una sola ejecución activa por tarea. Si dos personas han abierto conversaciones distintas, contrastar el último informe antes de enviar un segundo encargo.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

La fecha de esta edición es la referencia para comparar informes. El archivo subido no se actualiza al cambiar el código. Ante discrepancias, identificar la fecha, la tarea y la evidencia más reciente. Si falta un informe, solicitar solo el resumen que falte. No dar por leídas conversaciones privadas, archivos locales o paneles técnicos sin acceso.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

## Índice de las 16 entregas y dependencias

Estimaciones propias de planificación, no compromisos de fecha. Son jornadas efectivas de ingeniería con comprobaciones de cada entrega, para una persona dedicada y con programación asistida. No equivalen al tiempo de una sesión del asistente. Excluyen esperas de terceros, cambios de alcance y carga manual de datos. Se recalibrarán tras U02 y tras el primer piloto completo U06.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

| Código | Entrega | Requiere | Jornadas estimadas | Completadas / total | Estado al 12/12 |
|---|---|---|---:|---:|---|
| U00 | Base comprobada y definición operativa | — | 2–4 | 5 / 5 | Cerrada y verificada |
| U01 | Diseño y navegación | U00 | 3–5 | 5 / 5 | Cerrada y verificada en producción |
| U02 | Buscador, tablas y panel Hoy | U01 | 4–7 | 1 / 5 | En curso |
| U03 | Identidad física, lotes y reservas | U00; antes de activar la PDA | 8–14 | 0 / 6 | Pendiente |
| U04 | Motor de tareas y terminal PDA | U01, U03 | 6–10 | 0 / 6 | Pendiente |
| U05 | Recepción y ubicación guiadas | U04 | 5–9 | 0 / 5 | Pendiente |
| U06 | Preparación, packing y expedición | U04, U05 | 8–14 | 0 / 7 | Pendiente |
| U07 | Inventarios, calidad y devoluciones | U05, U06 | 7–12 | 0 / 6 | Pendiente |
| U08 | Portal completo y atención al cliente | U02, U06, U07 | 6–10 | 0 / 6 | Pendiente |
| U09 | Servicios, tarifas y facturación | U03, U05–U08 | 12–20 | 0 / 6 | Pendiente |
| U10 | API, webhooks y conexiones | U03, U05–U08; U09 para facturas | 6–10 + conectores | 0 / 6 | Pendiente |
| U11 | Oleadas, zonas, reposición y flujos | U04–U07 | 8–14 | 0 / 7 | Pendiente |
| U12 | Plano 2D, almacén 3D y replay | U03–U06 y plano real | 8–14 | 0 / 6 | Pendiente |
| U13 | Dirección y simulación | U09, U11, U12 e histórico válido | 12–20 | 0 / 6 | Pendiente |
| U14 | Gamificación y puesta en marcha guiada | U04, U08, U11 | 4–7 | 0 / 4 | Pendiente |
| U15 | Validación integral y extensión | Entregas aplicables anteriores | 3–6 | 0 / 5 | Pendiente |
| **Total** | **16 entregas** | — | **102–176** | **10 / 91** | **81 tareas pendientes, 2/16 entregas cerradas. Mantenimiento aparte** |

Total de referencia del núcleo: **102–176 jornadas, aproximadamente 20–35 semanas de dedicación**. Cada conector externo se presupuestará por separado; reserva inicial orientativa de 3–10 jornadas por conector corriente, revisable al estudiar su documentación, contrato y pruebas. Los conectores complejos pueden excederla. La emisión fiscal de U09 también se reestimará al concretar su solución.

Hitos de uso:

- **Tras U02:** oficina visualmente próxima a la referencia, con datos existentes reales.
- **Tras U06:** primer cliente/proceso capaz de completar entrada → ubicación → preparación → carga mediante PDA.
- **Tras U10:** gestión 3PL con portal, facturación e integración seleccionada.
- **Tras U15:** alcance avanzado validado, incluidos flujos, nave y planificación.

El orden de presentación es el recomendado para ejecutarlo paso a paso. Las dependencias permiten adelantar un bloque cuando convenga; no autorizan cambios simultáneos incompatibles sobre el mismo inventario.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

## Estado y evidencias de cierre de U00

**Avance al cierre de U00** · 5 de 91 completadas y 86 pendientes en ese momento. El mantenimiento se controla aparte. Las tareas tienen tamaños diferentes y este recuento no mide el porcentaje de esfuerzo consumido.

| Código | Estado registrado | Evidencia y límite |
|---|---|---|
| U00.1–U00.5 | Completadas | Inventario de versiones, laboratorio, recorridos, vocabulario, pantallas y casos de prueba. Base publicada en `44c07f2`, Forge `85311163`. |
| U00-I01 | Completado | Se aislaron seis archivos de correo y pruebas. Se conservaron sus contenidos. Su integración corresponde a un trabajo independiente. |
| U00-I02 | Desplegado y comprobado | PHP 8.4.28 en consola y servidor web. |
| U00-I03 | Desplegado y comprobado | Laravel 12.76.0 y Carbon 3.15.2. Auditorías de dependencias sin avisos en la revisión del 10/12. |
| U00-I04 | Cerrado y verificado | Copia integral cifrada y restauración aislada verificadas. Custodia independiente confirmada el 12/12/2026. |
| U00-I05 | Desplegado y comprobado | Diagnóstico de versiones, migraciones, colas y copias. Se observaron 75 migraciones aplicadas, ninguna pendiente y cero trabajos pendientes o fallidos. |
| Documentación de cierre | Verificada | Publicaciones documentales verificadas el 12/12 en GitHub y Forge, `483c0ff` en `85595951` y `b1afb6e` en `85596098`. Revisión 3.2 publicada en `dfbd80b`, Forge `85615858` verificado. El informe de relevo identifica el commit de esta revisión y su despliegue. |

### Qué se comprobó

- **9 de diciembre, base.** La suite general pasó 1.047 pruebas. Se ejecutaron 267 regresiones MySQL y 10 pruebas de concurrencia. El ensayo inicial utilizó datos ficticios.
- **10 de diciembre, mantenimiento.** La suite final pasó 1.050 pruebas con 6.851 comprobaciones. Las series MySQL y de concurrencia registraron 267 y 10 pruebas respectivamente. El cambio de software quedó en `3bf5987`, despliegue Forge `85347920`.
- **11 de diciembre, captura real.** Se obtuvo una copia integral del WMS cifrada fuera del servidor, de 102.740.710 bytes. Se comprobaron la huella SHA-256 y 43.765 archivos del manifiesto. La captura corresponde a las 06:20:38 de Madrid sobre `ef5508e`, versión de Forge `85400660`. La pausa autorizada duró 70 segundos. El servicio volvió a estar disponible y se revocó el acceso SSH temporal.
- **11 de diciembre, recuperación.** En un laboratorio cifrado y sin red se restauraron 46 tablas con 20.257 filas. Las 79 relaciones revisadas no tenían filas huérfanas. Coincidieron los 233 archivos y se comprobaron 97 referencias de entradas y 123 PDF DECA. La importación tardó siete segundos, con 29 avisos de compatibilidad y ningún error. Ese tiempo corresponde solo a la importación SQL.
- **Comprobación de uso.** Se verificaron la autenticación y siete respuestas HTTP correctas, incluidas dos descargas. Se revirtieron los cambios de prueba y se repitieron los recuentos. Se comprobó el cifrado de la aplicación con una muestra de prueba. No se encontraron columnas históricas cifradas que permitieran ampliar ese ensayo. El laboratorio quedó cerrado y cifrado.
- **Límites.** Los resultados son históricos. El ensayo utilizó versiones de mantenimiento distintas dentro de PHP y MySQL 8.4. Las comprobaciones HTTP no cubren la revisión visual completa. El paquete permite recuperar el WMS y no pretende reconstruir todo el servidor.

- **12 de diciembre, verificación.** Tras publicar los ocho documentos, comprobamos el formulario de acceso y la página de salud. El diagnóstico de las 12:06 de Madrid registró 75 migraciones aplicadas, ninguna pendiente y cero trabajos pendientes o fallidos. El proceso de cola estaba activo y se verificó la configuración de las cinco tareas. Los resultados acreditan la publicación documental. CASA continúa sin inspeccionar.

### Resumen de la sesión de cierre en TRABAJO

La revisión 3.2 quedó publicada en `dfbd80b`, Forge `85615858` **Deployed**. El diagnóstico `15374896` de las 20:09 de Madrid confirmó 75 migraciones aplicadas, ninguna pendiente y cero trabajos pendientes o fallidos. El calendario `15374903` mostró las cinco tareas previstas. El acceso web y la página de salud respondieron, con el proceso de cola activo y el programador instalado cada minuto. El 12/12 se ejecutaron en el entorno aislado de TRABAJO la suite general con SQLite en memoria (1.050 pruebas superadas y 6.851 comprobaciones en 115,25 s) y el build de Vite (64 módulos, 7,68 s). No se repitieron la captura ni la restauración. Los seis archivos pendientes de correo y pruebas quedaron fuera de la publicación.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

### Control de cierre

1. **Custodia de recuperación.** El 12/12/2026 Jorge confirmó que comprobó personalmente el acceso a la copia de la clave desde otro dispositivo, sin depender de TRABAJO. La coincidencia se comprobó localmente a las 19:59:43 de Madrid. La prueba en el otro dispositivo está acreditada por su declaración. Se conservó el intento anterior cancelado y se volvió a cotejar la huella de la copia cifrada.
2. **Publicación documental.** Tras el despliegue `85596098`, el diagnóstico `15363643` de las 12:09 confirmó el mismo recuento de migraciones y colas. El informe de relevo recoge la verificación posterior de esta revisión.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

**Próximo paso.** Al cambiar entre CASA y TRABAJO, comprobar el estado local, actualizar las referencias de GitHub y cotejar el último commit compartido con Forge. Conservar los cambios pendientes. U01 solo se inicia por petición expresa de Jorge en otro chat. Mantener cerrados el laboratorio y el acceso SSH temporal. No repetir la captura.

## Trabajo desde casa y desde el portátil

| Equipo | Carpeta de referencia según el historial | Qué comprobar al retomar |
|---|---|---|
| Casa | `D:\dev\WMS_LARAVEL` | Confirmar la carpeta y la rama, obtener las referencias remotas y verificar que contiene el último commit compartido. |
| Trabajo / portátil | `C:\DEV\WMS_LARAVEL_PORTATIL` | Preservar los cambios locales de correo y pruebas. Verificar el commit de relevo antes de actualizar la carpeta principal. |

Las rutas proceden del historial técnico del proyecto. Si se está usando una carpeta de trabajo aislada, comprobar su repositorio y rama antes de decidir dónde operar. El equipo y el rol son datos independientes. Ambas áreas pueden retomar el hilo desde cualquiera de los equipos.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

**Repositorio común** · `maximoslu/WMS_LARAVEL` · rama productiva `main` · Laravel, PHP y MySQL · despliegue por GitHub → Laravel Forge → VPS. La aplicación está en producción con operaciones reales.

### Protocolo de relevo

**Base al comenzar el 12/12/2026.** En TRABAJO la carpeta principal estaba en `39d4212`, 11 commits detrás de `main`. GitHub y Forge coincidían en `ef5508e` (despliegue `85400660`). Los seis archivos pendientes conservaban sus huellas. Se preparó la publicación desde una rama aislada. CASA no se ha inspeccionado. Repetir el contraste al retomar cada tarea.

1. **Antes de trabajar.** Indicar área, equipo, código de tarea y último informe conocido. Comprobar si otra persona ya está ejecutando esa tarea. Si existe un trabajo en curso, revisar su estado antes de duplicarlo.
2. **En Codex.** Leer las instrucciones del proyecto, la memoria técnica y la última entrega disponible. Identificar carpeta, remoto, rama, commit y archivos pendientes. Actualizar las referencias remotas y comparar el estado de GitHub con Forge. Si la carpeta está atrasada o contiene trabajo ajeno, aislar el cambio en una rama de trabajo a partir de la base correcta. Evitar descartar cambios, sobrescribir carpetas o forzar sincronizaciones.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
3. **Si se cambia de ordenador a mitad de una tarea.** Compartir el trabajo revisado en una rama de desarrollo autorizada y registrar su nombre y commit. Mantener el trabajo parcial fuera de la rama productiva. Si solo existe en local, indicar «solo en casa» o «solo en trabajo» y qué falta transferir. El otro equipo puede analizar y validar lo que tenga disponible, sin recrear a ciegas los cambios ausentes.
4. **Al retomar.** Confirmar que el commit indicado existe en el remoto y que la carpeta usada lo contiene. Verificar los servicios y la base de pruebas de ese equipo. Los entornos locales pueden tener datos distintos. Git transporta el código versionado y la documentación publicada. No traslada los cambios sin publicar, las bases locales, las claves ni los accesos del otro equipo.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
5. **Al terminar.** Devolver al hilo maestro el informe de retorno, con equipo de origen, estado y siguiente acción. Conservar los acuerdos en el proyecto WMS de ChatGPT. No hace falta exportar conversaciones a otros servicios.

**Ejemplo de relevo actual** · «Estoy en CASA. Revisa el último informe de Administración y Almacén, comprueba los cambios locales, GitHub y Forge y confirma que puedo consultar el cierre de U00. Conserva los cambios de ambos equipos. No inicies U01».

## Objetivo y forma de ejecutar

Tomar [Ubika WMS](https://ubikawms.com/) como referencia para reproducir con el mayor grado práctico de similitud la organización de pantallas, facilidad de uso y capacidades observadas de Ubika, mediante implementación propia sobre MAXIMO. Mantener Laravel, MySQL, Forge y las particularidades operativas existentes. Todo en español; el multidioma queda excluido.

La referencia visual se aplicará a oficina, portal y PDA: lateral permanente, buscador superior, panel del día, pestañas por estado, tablas consistentes y tareas guiadas. La marca y los contenidos serán de MAXIMO. El funcionamiento interno de Ubika que no se pudo comprobar se considera requisito objetivo por validar, no funcionalidad demostrada.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

Cada entrega tiene un código `U00`–`U15`. Sus tareas se pueden ejecutar individualmente: `U03.2`, por ejemplo. Una casilla marcada significa que existe evidencia de cierre; redactar el plan no marca las mejoras como terminadas.

**Regla de cierre de una entrega de software:** implementación → pruebas apropiadas → revisión → GitHub → Forge → verificación en producción. La autorización de despliegue existente se aplica cuando se ejecute cada entrega. No se vuelve a pedir una aprobación genérica de despliegue. Los bloqueos reales se documentan; no se sustituye el despliegue por dejar código solo en local.

Los documentos de definición se cierran cuando están guardados y verificables. Las reglas que afecten a existencias se activarán gradualmente por cliente/proceso, después de reconciliar datos. Los avances visuales y los nuevos módulos se desplegarán en entregas utilizables.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

## U00 · Preparar una base comprobada

**Resultado:** saber exactamente qué versión vamos a ampliar, cómo funciona hoy y cómo validar cada mejora.

- [x] **U00.1.** Inventariar versiones local, GitHub y Forge al comenzar la ejecución. Identificar cambios previos y trabajar en una rama `codex/` aislada cuando proceda, sin mezclarlos.
- [x] **U00.2.** Preparar un entorno de prueba con MySQL y datos ficticios representativos de clientes, lotes, palés, picos y salidas parciales. Comprobar el procedimiento de recuperación en ese entorno.
- [x] **U00.3.** Documentar los recorridos actuales y sus estados. Inventariar permisos, exportaciones, adjuntos, colas, tareas programadas y particularidades de cada cliente activo, incluidos desarrollos específicos existentes.
- [x] **U00.4.** Definir el vocabulario operativo: existencia física, disponible, reservado, preparado, bloqueado, expedido y entregado; momento exacto de cada cambio y responsable de sus excepciones.
- [x] **U00.5.** Crear una matriz de pantallas objetivo y un conjunto de casos de aceptación. Elegir un proceso piloto representativo y registrar los datos pendientes de la sección final.

**Cierre:** entorno aislado utilizable, reconciliación de ejemplo reproducible, línea base de pruebas documentada y reglas de unidades/estados decididas. Las incidencias preexistentes se distinguen de las nuevas.

La base se validó el 09/12/2026. La corrección de una aserción de prueba sobre el tipo devuelto por `SUM` en MySQL mantuvo las reglas productivas. Consultar el estado de U00 de esta edición para distinguir el ensayo inicial de la restauración real del 11/12.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

## U01 · Replicar la organización visual

**U01 cerrada y verificada en producción el 13/12/2026.** Consultar el control vigente y la matriz de aceptación.

**Resultado:** oficina, portal y PDA comparten un diseño reconocible y consistente.

- [x] **U01.1.** Definir componentes y estilos: lateral oscuro, superficie clara, tarjetas, tipografía legible, espaciado, botones, filtros y estados con texto y color. Preparar pantallas modelo de Hoy, pedidos, ficha y PDA.
- [x] **U01.2.** Reorganizar el menú: Hoy, Entradas, Pedidos y salidas, Stock, Nave, Devoluciones, Clientes, Facturación, PDA, Conexiones y Configuración. Mostrar cada destino cuando exista y esté permitido.
- [x] **U01.3.** Mantener acceso a bookings, calendario, DECA, importadores y operaciones diarias dentro del nuevo mapa de navegación.
- [x] **U01.4.** Unificar cabecera, filtros de cliente/almacén, migas de navegación, avisos y acciones. Definir qué filtros se conservan al cambiar de pantalla.
- [x] **U01.5.** Aplicar el diseño al dashboard y a una pantalla real de entradas y pedidos. Validar escritorio, pantalla estrecha, teclado y móvil; extender luego los componentes compartidos.

**Cierre:** comparación visual documentada con la referencia, sin rutas perdidas ni permisos ampliados por el rediseño. Las pantallas reales conservan su funcionamiento.

## U02 · Buscador, tablas y centro de control

**Resultado:** encontrar información y actuar sobre el trabajo del día desde una misma estructura.

- [x] **U02.1.** Crear búsqueda global de artículos, lotes, ubicaciones, clientes, pedidos y documentos. Añadir atajo de teclado, resultados agrupados y enlaces a acciones permitidas.
- [x] **U02.2.** Unificar las tablas: pestañas por estado y contadores, búsqueda, filtros, orden, paginación, columnas seleccionables y exportación con los mismos criterios.
- [x] **U02.3.** Implementar Hoy con pendientes, preparados, expedidos, próximas llegadas/salidas e incidencias disponibles. Cada cifra abre su listado explicativo; no se confunden avisos sin leer con pedidos pendientes.
- [x] **U02.4.** Crear la ficha operativa de pedido: líneas, cantidades solicitadas/reales, estados, expediciones parciales, documentos, DECA y cronología.
- [ ] **U02.5.** Integrar alertas y un acceso a resolución. Medir carga de consultas y acordar límites de respuesta con el volumen real; usar estados vacíos y explicaciones cuando falte información.

**Cierre:** búsqueda aislada por permisos; contadores y listados coinciden; filtros sobreviven a la vuelta desde una ficha; las exportaciones no incluyen clientes ajenos. El riesgo por corte se ampliará cuando existan datos suficientes en U06/U13.

## U03 · Identidad física y disponibilidad fiable

**Resultado:** representar qué mercancía concreta se puede mover y reservar.

- [ ] **U03.1.** Definir la relación entre partidas agregadas actuales y unidades logísticas individuales. Diseñar migraciones compatibles y un procedimiento de conversión que mantenga los saldos.
- [ ] **U03.2.** Ampliar artículos con códigos alternativos/EAN, embalajes, unidad/caja/palé, pesos, medidas, familia y requisitos opcionales. Conservar la conversión usada en documentos históricos.
- [ ] **U03.3.** Añadir caducidad y consumo preferente donde apliquen, requisitos de vida útil y número de serie opcional. Resolver fechas desconocidas y lotes compartidos entre ubicaciones sin inventar información.
- [ ] **U03.4.** Crear matrículas persistentes de palé/bulto, etiquetas y relaciones de contenido. Resolver división, agrupación y movimientos conservando su historia.
- [ ] **U03.5.** Implementar reservas: creación, modificación, liberación, consumo y caducidad si corresponde. Compartir la misma definición de disponible entre oficina, portal, previsión y futura API.
- [ ] **U03.6.** Añadir políticas de selección FIFO/FEFO y excepciones autorizadas. Preparar LIFO solo para operativas que lo requieran. Integrar todas las mutaciones con el libro de movimientos existente.

**Cierre:** saldo antes/después conciliado; dos pedidos concurrentes no reservan la misma disponibilidad; bloqueo/caducidad impiden asignación normal; una repetición no duplica movimientos. Verificar con MySQL y conservar el circuito explícito de discrepancias físicas.

## U04 · Motor de tareas y PDA

**Resultado:** el operario recibe una instrucción concreta y el sistema controla su ejecución.

- [ ] **U04.1.** Crear tareas y pasos con cliente, nave, operación origen, prioridad, estado, responsable y marcas de tiempo. Definir inicio, pausa, incidencia, liberación, reasignación y cierre.
- [ ] **U04.2.** Implementar toma exclusiva y recuperación tras desconexión. Una asignación vencida no autoriza a repetir trabajo físico ya confirmado.
- [ ] **U04.3.** Crear terminal web móvil: inicio, siguiente tarea, instrucción, ubicación, artículo, cantidad, escaneo, confirmación y excepción. Entrada por usuario/PIN personal vinculado a dispositivo/almacén, límites de intentos y revocación.
- [ ] **U04.4.** Integrar lectores que actúan como teclado, lectura GS1 y cámara en dispositivos compatibles. Ofrecer un modo de demostración aislado con datos ficticios.
- [ ] **U04.5.** Implementar validación de códigos en servidor, foco de escaneo y confirmaciones idempotentes. Mostrar conexión y estado pendiente sin asumir éxito cuando falle la red.
- [ ] **U04.6.** Crear panel de turno con tareas pendientes, activas, bloqueadas y terminadas; asignación por capacidad/rol y prioridad. Incorporar proximidad cuando haya geometría fiable.

**Cierre:** dos terminales no ejecutan la misma tarea; códigos incorrectos se rechazan con explicación; una reconexión no duplica stock; las incidencias llegan a la oficina. No se presupone operación completa sin conexión: requeriría su propio diseño y conciliación.

## U05 · Recepción y ubicación guiadas

**Resultado:** desde el aviso de llegada hasta la mercancía admitida en su hueco.

- [ ] **U05.1.** Añadir aviso previo de entrada, vinculable a booking y albarán; recibido contra esperado por línea, con parciales y excesos.
- [ ] **U05.2.** Llevar la recepción a PDA: código, cantidad, lote, caducidad/serie exigida, fecha y responsable. Reutilizar importadores y revisión de propuestas de IA.
- [ ] **U05.3.** Registrar daño, evidencia y cuarentena; separar cantidades admitidas y retenidas. El circuito básico de cuarentena existe antes de activar recepciones guiadas.
- [ ] **U05.4.** Ampliar ubicaciones con tipo, capacidad, límites físicos y compatibilidad de familias. Proponer destino con reglas por cliente y motivo visible.
- [ ] **U05.5.** Crear tarea de ubicación y validar producto/unidad logística y destino. Permitir desvío autorizado o liberación de tarea cuando no se pueda colocar.

**Cierre:** recepción parcial reanudable; dañados fuera del disponible; restricciones físicas respetadas; recibir y ubicar no suman dos veces la mercancía. La evidencia queda accesible con los permisos correctos.

## U06 · Preparación, packing, salida y transporte

**Resultado:** primer circuito completo de pedido a carga verificada.

- [ ] **U06.1.** Preparación guiada inicial de un pedido: reserva, ubicación, lectura, cantidad, lote/serie y matrícula/cubeta cuando corresponda. Mantener palés, picos y unidades.
- [ ] **U06.2.** Gestionar faltantes y preparación parcial con tareas de revisión y saldo pendiente. Cancelar o modificar un pedido respeta el trabajo físico ya realizado.
- [ ] **U06.3.** Crear estación de packing activable por operativa: verificación, bultos, embalaje, peso, medidas, instrucciones del cliente y evidencia opcional.
- [ ] **U06.4.** Configurar agencias, transporte propio, contrato por cliente, zonas de expedición, servicios y cortes. Contemplar días laborables, festivos y zona horaria.
- [ ] **U06.5.** Registrar envío, etiquetas y seguimiento mediante una interfaz de transportista. El primer conector se activa en U10; una etiqueta de prueba no se presenta como válida para transporte real.
- [ ] **U06.6.** Verificar carga por matrícula; agrupar recogidas en manifiesto, registrar firma y enlazar albarán y DECA. Conservar la distinción entre expedido y entregado.
- [ ] **U06.7.** Añadir cuenta atrás y pedidos en riesgo al panel cuando los datos lo permitan. Preparar avisos al destinatario según destinatarios y configuración autorizados, con pruebas sin envíos reales no deseados.

**Cierre:** recorrido completo del piloto; lectura del bulto de otro camión rechazada; carga repetida sin duplicación; expedición parcial y documentos correctos. La entrega puede operar con transporte propio antes de incorporar agencias externas.

## U07 · Conteos, calidad y devoluciones

**Resultado:** resolver diferencias y retornos dentro del mismo historial operativo.

- [ ] **U07.1.** Ampliar sesiones existentes con conteo ciego, recuento y comparación. Tratar movimientos concurrentes para no ajustar contra una fotografía obsoleta.
- [ ] **U07.2.** Crear programación cíclica por zona/ABC y conteo generado por faltantes. Aprobar diferencias antes de publicar ajustes.
- [ ] **U07.3.** Completar casos de calidad: inspección, fotos, responsable, decisión, reprocesado/devolución/merma y liberación autorizada.
- [ ] **U07.4.** Crear devoluciones avisadas y sin aviso: identificación de cliente/pedido, llegada, contenido esperado/real y tratamiento de propietario desconocido.
- [ ] **U07.5.** Clasificar material y destino según reglas del cliente; reintegrar con lote, caducidad y serie, o mantener cuarentena. Registrar lo que falta y lo que llega de más.
- [ ] **U07.6.** Incorporar seguimiento, comunicaciones y decisión del cliente a los casos que correspondan; enlazar con el pedido original y documentos.

**Cierre:** contar no modifica existencias sin autorización; reintegro único; bloqueo efectivo hasta decisión; todo ajuste y destino conserva su evidencia.

## U08 · Portal del cliente y atención

**Resultado:** cada cliente puede seguir y gestionar sus operaciones con una interfaz específica.

- [ ] **U08.1.** Crear inicio propio con stock, pedidos activos, llegadas, devoluciones pendientes e incidencias; conservar funcionalidades actuales del cliente.
- [ ] **U08.2.** Añadir destinatarios, pedidos manuales/Excel, avisos de entrada, documentos y seguimiento. Validar importaciones con errores por fila y prevención de duplicados.
- [ ] **U08.3.** Habilitar devoluciones, revisión de evidencia y decisiones del propietario en los casos configurados. Preparar portal de devolución del comprador final cuando aplique, con acceso limitado a su operación.
- [ ] **U08.4.** Añadir solicitudes de servicios extra, conversaciones con adjuntos, responsables y estados de atención. Informes automáticos por cliente, periodicidad y destinatarios configurados.
- [ ] **U08.5.** Añadir equipo del cliente y permisos por acción; verificar 2FA para oficina/portal antes de ampliar accesos externos. Aislar búsquedas, descargas y enlaces compartidos.
- [ ] **U08.6.** Preparar la ampliación progresiva con facturas/estimador en U09 y tiendas/contratos propios en U10. Mostrar módulos conforme estén disponibles.

**Cierre:** recorridos de al menos dos clientes probados sin cruces de datos; un usuario delegado solo ve sus permisos; adjuntos y exportaciones mantienen el aislamiento.

## U09 · Servicios, tarifas y facturación 3PL

**Resultado:** cada importe se explica mediante una tarifa y una actividad verificable.

- [ ] **U09.1.** Definir servicios: recepción, almacenaje, preparación, transporte y extras. Decidir qué hecho produce el cargo y evitar que varios movimientos técnicos cobren el mismo servicio.
- [ ] **U09.2.** Registrar ejecución de extras —reetiquetado, packs, manipulación— como tareas con unidades/tiempo y evidencia, reutilizando operaciones diarias donde corresponda.
- [ ] **U09.3.** Implementar tarifas por cliente con vigencia, mínimos, redondeo, recargos y unidades. Definir si la ocupación factura cierre, máximo, media u otra base contractual.
- [ ] **U09.4.** Crear eventos y cargos sin duplicidades, conciliación con operaciones, borrador mensual y cierre de período. Las correcciones generan ajustes trazables.
- [ ] **U09.5.** Añadir simulador de tarifas, estimador de coste del portal, exportación contable y visor de cargos/documentos del cliente.
- [ ] **U09.6.** Concretar emisión fiscal: integración con el sistema de facturación utilizado por MAXIMO o módulo propio. Incluir series, PDF, impuestos, rectificaciones, pagos y registros exigidos. Verificar normativa y requisitos oficiales vigentes al implementarlo, incluida la solución Verifactu que corresponda.

**Cierre:** mes de ejemplo conciliado; recalcular no duplica cargos; cambiar una tarifa futura no altera un cierre; diferencia clara entre borrador y documento emitido. La parte fiscal tiene su propia validación y estimación antes de activarse.

## U10 · API y catálogo de conexiones

**Resultado:** pedidos, stock y expediciones intercambian información de forma recuperable.

- [ ] **U10.1.** Publicar API versionada de artículos, entradas, pedidos, devoluciones y stock, con claves revocables por cliente, permisos, límites e identificadores externos.
- [ ] **U10.2.** Implementar consultas incrementales y webhooks firmados, cola persistente, reintentos, visor de fallos y reenvío. Documentar ejemplos y contratos.
- [ ] **U10.3.** Seleccionar el primer conector según la operativa real y validar un ciclo completo. Registrar para cada conexión: pendiente, implementada en pruebas o comprobada con el servicio real.
- [ ] **U10.4.** Integrar transportistas con contrato propio o del cliente: etiqueta, anulación, seguimiento, devolución y gestión de respuestas ambiguas. Prevenir altas o cargos duplicados tras timeouts.
- [ ] **U10.5.** Integrar tiendas/marketplaces: catálogo, variantes, pedidos, cambios, anulaciones y sincronización de disponibilidad. Conciliar diferencias con trabajos periódicos.
- [ ] **U10.6.** Completar conexiones contables/ERP y acceso de clientes a sus conexiones. Guardar credenciales cifradas y fuera del repositorio.

**Catálogo objetivo para aproximar el alcance de la referencia:**

| Grupo | Cola de conexiones a estudiar e implementar |
|---|---|
| ERP/contabilidad | Sistema real de MAXIMO y formatos de sus clientes; Holded y Billin como extensiones si se desea cubrir ese catálogo |
| Tiendas | Shopify, WooCommerce, PrestaShop; después Magento, BigCommerce, Wix y VTEX |
| Marketplaces | Amazon, eBay, Temu, Mirakl y sus canales contratados; después Zalando, AliExpress y Miravia |
| Transporte | Agencias utilizadas por MAXIMO primero; catálogo objetivo GLS, SEUR, Correos Express, CTT Express, MRW, Nacex, UPS, DHL, DPD y Sendcloud según servicio/país |

Este catálogo es alcance a construir y verificar. Una integración genérica, un logo o una etiqueta de prueba no demuestran compatibilidad con todos los servicios de una marca. Cada conexión tendrá ticket, acceso de pruebas, contrato y estimación propios. El producto central no espera a terminar todo el catálogo.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

**Cierre de cada conector:** creación y anulación probadas, stock conciliado, reintentos sin duplicados y recuperación tras caída externa. Sin credenciales disponibles puede cerrarse la implementación de pruebas, pero la validación real seguirá pendiente y visible.

## U11 · Flujos avanzados y reposición

**Resultado:** adaptar cómo trabaja la nave al volumen y a cada cliente.

- [ ] **U11.1.** Añadir oleadas: agrupación por corte, zona, cliente y capacidad del carro; cubetas identificadas y clasificación posterior.
- [ ] **U11.2.** Implementar preparación por zonas, transferencia de cubeta y consolidación, con control de componentes aún pendientes.
- [ ] **U11.3.** Crear reserva/picking, mínimos y máximos, reposición por demanda y prioridad. Evitar dobles tareas cuando varios pedidos necesitan la misma reposición.
- [ ] **U11.4.** Implementar cross-docking con demanda identificada y tareas vinculadas desde recepción hasta expedición.
- [ ] **U11.5.** Crear plantillas de flujo: estándar, oleadas, zonas, caducidad, serie y cross-docking. Permitir configuración validada por cliente y versión.
- [ ] **U11.6.** Añadir editor de pasos opcionales —calidad, verificación, pesaje, consolidación, packing y manifiesto— sin permitir transiciones incoherentes. Los pedidos iniciados conservan su versión.
- [ ] **U11.7.** Cubrir expediciones B2B/FBA: unidades de embalaje, etiquetas del cliente, peso/medidas y comprobaciones cruzadas específicas del destinatario.

**Cierre:** cada plantilla completa su recorrido; una oleada incompleta no mezcla pedidos; las reposiciones cuadran; cambiar un flujo no altera tareas ya iniciadas.

## U12 · Nave 2D, 3D, calor y repetición del día

**Resultado:** navegar por una representación de la nave vinculada a existencias y actividad.

- [ ] **U12.1.** Levantar o importar medidas, pasillos, estanterías, niveles, huecos, muelles y zonas. Asociar coordenadas a las ubicaciones reales y versionar el plano.
- [ ] **U12.2.** Crear plano 2D con ocupación, filtros, búsqueda y ficha del hueco; separar geometría, capacidad y existencia.
- [ ] **U12.3.** Añadir vista 3D con giro, zoom, selección y capas. Reutilizar los mismos datos del plano y ofrecer alternativa ligera en dispositivos limitados.
- [ ] **U12.4.** Añadir colores por cliente, estado y ocupación; mapa térmico por métrica y período explícitos, conectado con ABC.
- [ ] **U12.5.** Incorporar replay de actividad y última ubicación de tarea conocida con fecha/hora. No representarla como localización continua medida.
- [ ] **U12.6.** Crear escenarios de distribución separados de la nave real y vistas multialmacén. Preparar distancias para optimizar recorridos.

**Cierre:** seleccionar un hueco devuelve las mismas existencias que Stock; todas las ubicaciones representadas tienen correspondencia; modificar un escenario no cambia mercancía; la interacción funciona con el tamaño real de la nave.

## U13 · Dirección y planificación

**Resultado:** medir servicio y costes, y comparar escenarios de trabajo con supuestos visibles.

- [ ] **U13.1.** Ampliar indicadores: cumplimiento de cortes y plazos, errores, incidencias, productividad por tarea, ocupación, mermas y coste de servir por cliente.
- [ ] **U13.2.** Integrar la previsión existente con reservas, demanda y reposición; mostrar confianza y calidad del histórico. Separar valor de mercancía de clientes y capital propio de MAXIMO.
- [ ] **U13.3.** Modelar turnos, recursos, equipos, velocidades, tiempos de manipulación, recorridos y restricciones. Obtener valores observados y etiquetar los supuestos.
- [ ] **U13.4.** Simular una jornada: demanda, tareas, recursos disponibles, colas y salidas. Mostrar cuellos de botella y pedidos que podrían incumplir su corte.
- [ ] **U13.5.** Comparar escenarios de personal, equipos y layout. Generar propuestas de dimensionamiento con causas y rangos, sin cambiar automáticamente la operación real.
- [ ] **U13.6.** Validar el modelo contra jornadas históricas y medir error; ajustar el panel del día con estimaciones útiles cuando exista muestra suficiente.

**Cierre:** indicadores trazables a sus datos, escenario reproducible y error de simulación medido frente a operaciones conocidas. Hasta esa validación, las recomendaciones se etiquetan como experimentales.

## U14 · Gamificación y arranque guiado

**Resultado:** completar la experiencia del equipo y facilitar nuevas altas.

- [ ] **U14.1.** Incorporar logros, progreso y objetivos opcionales de equipo. Contar una tarea una sola vez y equilibrar cantidad, calidad y correcciones.
- [ ] **U14.2.** Añadir repaso de incidencias del turno y ayuda contextual con mensajes concretos, usando datos operativos necesarios y permisos definidos.
- [ ] **U14.3.** Crear asistente de configuración: cliente, artículos, códigos, stock inicial, nave, dispositivos y flujo. Previsualizar importaciones y registrar errores por fila.
- [ ] **U14.4.** Preparar recorrido de demostración y guías breves para oficina, almacén, cliente y conductor. Mantener un almacén ficticio separado para formación.

**Cierre:** gamificación desactivable, sin alterar prioridades operativas ni premiar tareas duplicadas; un nuevo usuario completa su recorrido de formación.

## U15 · Consolidación y extensión

**Resultado:** cerrar la evolución completa con evidencia operativa y recuperación comprobada.

- [ ] **U15.1.** Ejecutar recorridos integrales por los perfiles y clientes activos: entrada, ubicación, reserva, preparación, carga, devolución, ajuste y facturación.
- [ ] **U15.2.** Probar carga y concurrencia con volúmenes representativos, reconexión de PDA, doble lectura, reintento de integración y trabajos programados. Corregir los límites que afecten al uso previsto.
- [ ] **U15.3.** Verificar permisos de extremo a extremo, 2FA, revocación, exportación completa de datos y documentos, copias y restauración en entorno aislado. La seguridad y los backups ya se trabajan desde U00; aquí se valida el conjunto.
- [ ] **U15.4.** Ampliar la activación del piloto al resto de clientes/naves, conciliando antes/después. Documentar instrucciones y responsables de excepciones.
- [ ] **U15.5.** Completar matriz de similitud: disponible, parcial, pendiente de datos o pendiente de validación externa. Registrar versiones desplegadas y evidencias de producción.

**Cierre:** los recorridos aplicables funcionan en producción, los saldos se concilian y las capacidades no verificadas siguen identificadas sin presentarse como terminadas.

## Comprobaciones comunes para cerrar cada cambio

| Tipo de cambio | Comprobación mínima pertinente |
|---|---|
| Interfaz | Revisión visual, navegación, permisos y formatos de pantalla afectados |
| Regla de negocio | Tests de estados válidos, errores y casos límite relevantes |
| Inventario/tareas | Transacciones, repetición y concurrencia con MySQL; conciliación |
| Migración | Compatibilidad y ensayo sobre copia de prueba; recuperación ensayada |
| Portal/API | Aislamiento entre clientes, permisos y acceso a documentos |
| Integración | Respuesta correcta, timeout, reintento, duplicado y anulación |
| Facturación | Trazabilidad de importes, redondeo, vigencia y cierre reproducible |
| Despliegue | Commit esperado, Forge terminado, migraciones/colas/scheduler y recorrido real pertinente |

Las comprobaciones de producción serán de lectura o acciones controladas necesarias para validar el cambio, sin inventar operaciones de negocio ni enviar comunicaciones de prueba a destinatarios reales. Un cambio visual no exige crear pruebas que se limiten a reflejar CSS; los módulos y reglas de negocio sí deben tener pruebas útiles.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

## Información que se resolverá cuando llegue su bloque

La falta de estos datos no impide comenzar U00–U02. Cada dato condiciona solo las tareas que lo necesitan.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

| Dato | Momento necesario | Cómo resolverlo |
|---|---|---|
| Operativa y cliente piloto | U00, antes de activar U05 | Revisar casos y preferencias ya existentes; concretar solo lo que falte |
| Códigos, embalajes, lote y vida útil | U03 | Catálogos y muestras representativas del cliente |
| Lectores, móviles, impresoras y cobertura | U04/U06 | Inventario de equipos y prueba real en nave |
| Capacidades y compatibilidades | U05 | Datos físicos y reglas operativas confirmadas |
| Cortes, transportistas y contratos | U06/U10 | Configuración real, contrato y cuentas de pruebas |
| Tarifas y método de ocupación | U09 | Condiciones comerciales vigentes y ejemplo conciliado |
| Sistema contable/fiscal | U09/U10 | Herramienta realmente utilizada y documentación vigente |
| Plano y medidas de nave | U12 | Plano disponible o medición validada |
| Tiempos y carga representativa | U13 | Eventos del piloto e histórico de jornadas reales |

## Anexo operativo · Procesos y permisos que deben conservarse

La siguiente fotografía de la base procede del informe U00 del 9 de diciembre. Sirve para diseñar las regresiones. Verificar el estado vigente antes de modificar cada proceso.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

| Área | Comportamiento actual y puntos de conservación |
|---|---|
| Entrada | `draft` / `pending_review` → `confirmed` o `cancelled`; confirmación transaccional, stock aplicado una vez, documento privado y revisión de extracción IA. La creación HTTP ya tiene token de idempotencia |
| Pedido | `draft`, `pending`, `preparing`, `sent`, `partially_fulfilled`, `completed`, `cancelled`; cantidades solicitadas y cantidades físicas reales pueden diferir; varias salidas por pedido |
| Salida | `draft` → `preparing` → `sent` → `completed`, con transiciones autorizadas y cancelación previa; carga real y asignaciones por partida. Enviar/aplicar por primera vez descuenta stock. Completar después no vuelve a descontar |
| Parciales | Saldo pendiente para viaje posterior o cierre explícito del resto con motivo. No eliminar la distinción entre pedido solicitado y cantidad realmente expedida |
| Stock | Cliente + artículo + lote + ubicación/estado y composición; palés completos, picos y palés de almacén. Traslado total o reparto de palés completos; los picos permanecen en origen en un reparto parcial |
| Discrepancias | Existe salida con saldo negativo controlado y trazabilidad. No imponer una nueva prohibición global que rompa esa excepción; futuras reservas deben distinguirla de la selección normal |
| Inventario físico | Sesiones y verificación de ubicaciones; detección de movimientos que obligan a revisar. Todavía no es un conteo ciego con ajuste aprobado como el de U07 |
| Transporte/DECA | Transporte propio, subcontratado o del cliente; datos de vehículo y carta de porte. Documento emitido se conserva; no regenerar o rectificar silenciosamente |
| TI Automotive | Tipo de vehículo y transporte completos, Excel de entradas, Word de salidas, referencias, conteo de vehículos y plantilla DECA específica |
| Friesland | Visibilidad de totales/ocupación configurable, lotes, importación de stock y cantidades reales por palé; conservar la composición física |
| Edelvives | Unidades requeridas y PDF de preparación configurables; conservar salidas parciales y documentación del pedido |
| Bookings/agenda | Solicitud, aprobación, planificación, ejecución, finalización, cancelación/rechazo; mantener calendario, errores de sincronización y permisos propios |
| Operaciones diarias | Agregación de servicios, palés y vehículos con anclas históricas; no convertir una fila agregada en varios cargos facturables en U09 |
| Trazabilidad | Movimientos inmutables e idempotentes dentro de transacciones; auditoría y actividad estimada separadas; alertas posteriores al commit |
| Exportaciones/documentos | CSV/Excel/PDF por ámbito permitido; adjuntos de entrada y DECA privados, enlaces firmados cuando corresponda; conservar permisos de descarga |

**Roles:** `cliente` (10), `almacen` (20), `administracion` (30), `superadmin` (40). La jerarquía no sustituye los filtros por cliente ni permisos particulares. Backups y regularizaciones tienen restricciones adicionales; actividad/auditoría/analítica no se abren al cliente. El portal de chóferes tiene acceso específico limitado y no equivale a un usuario de oficina. No ampliar privilegios al mover una opción de menú.

**Tareas programadas registradas en código:** snapshots de stock 02:15; exportación de base 02:30; poda de snapshots de 365 días 03:00; temporales de importación de 24 horas 03:15; evaluación de alertas 06:00. Mantener el worker y cron existentes. Un proceso instalado no demuestra por sí solo el éxito de la última ejecución; esa evidencia debe consultarse cuando se revise mantenimiento.

### Vocabulario y reglas de transición

Estas definiciones guían las siguientes entregas; no activan estados nuevos en U00.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

| Concepto | Definición acordada para el desarrollo | Momento / responsable |
|---|---|---|
| Existencia registrada | Mercancía contabilizada por cliente, artículo, lote, ubicación y estado; puede diferir del conteo real hasta resolver una incidencia | Confirmación de entrada, salida, ajuste o traslado mediante servicios transaccionales |
| Disponible elegible | Existencia activa permitida por estado, categoría y reglas aplicables; cuando haya reservas se descontarán las reservas activas que aún no hayan consumido stock | Cálculo común en U03; no descontar dos veces preparación/reserva |
| Reservado | Cantidad asignada a una demanda que sigue físicamente en almacén; actualmente no existe como subsistema general | U03: crear/liberar/consumir dentro de transacción; excepción autorizada y auditada |
| Preparado | Cantidad efectivamente recogida/verificada para una salida; no prueba de entrega al destinatario | Operario autorizado; mantener separación solicitada/real y palés/picos |
| Bloqueado | Mercancía no asignable por el flujo normal hasta decisión autorizada; conservar motivo e historial | Calidad/administración según permiso; U07 completa inspección/cuarentena |
| Expedido | Mercancía cuya salida se confirma y descuenta una sola vez; preservar `stock_applied_at` y la evidencia física de carga | Usuario operativo autorizado, con validación de transporte/documentos |
| Entregado | Confirmación posterior de recepción por el destinatario, con evidencia cuando se incorpore | No deducirlo de `sent`; `completed` actual tampoco garantiza por sí solo prueba externa de entrega |
| Cancelado/resto cerrado | No continuar la demanda pendiente; si hubo movimiento físico, resolverlo con reversión o circuito autorizado | No borrar el historial ni reponer automáticamente mercancía expedida |

Unidad base: unidades enteras del artículo. Palé/caja son agrupaciones, no conversiones universales. Conservar la cantidad real de cada partida/asignación: dos palés del mismo artículo pueden contener unidades diferentes. `warehouse_pallets` representa el contador operativo de ocupación existente; no sustituirlo automáticamente por `full_pallets`. Un lote solo identifica dentro de su cliente/artículo. La matrícula individual y los futuros embalajes corresponden a U03.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

### Piloto y matriz de pantallas

Piloto técnico elegido: dos clientes ficticios con patrón alimentación/editorial, lotes, palés/picos y expedición parcial con transporte propio. Para el piloto real de U05 se seleccionará cliente y nave a partir de la operativa vigente, verificando equipos, unidades y reglas; U00 no cambia la configuración de Friesland o Edelvives.

| Pantalla objetivo | Base aprovechable | Entrega responsable |
|---|---|---|
| Menú, cabecera y componentes | Layout/dashboard y navegación por rol existentes | U01 |
| Hoy y búsqueda global | Dashboard, agenda y búsquedas AJAX parciales | U02 |
| Tablas y ficha de pedido | Entradas, pedidos, salidas, documentos y parciales | U02; ampliación U05–U07 |
| Stock, lotes, matrículas y reservas | Partidas, ubicaciones, movimientos y reparto | U03 |
| PDA y panel de turno | Reglas de negocio existentes, sin motor general de tareas | U04 |
| Recepción/ubicación | Entradas y confirmación idempotente | U05 |
| Preparación/packing/carga | Asignaciones reales, salidas y DECA | U06 |
| Conteos/calidad/devoluciones | Sesiones de inventario e incidencias | U07 |
| Portal y atención | Acceso actual del cliente a stock, pedidos y documentos | U08 |
| Servicios/tarifas/facturas | Operaciones diarias; motor de cargos pendiente | U09 |
| Conexiones y API | Integraciones específicas existentes; API general pendiente | U10 |
| Oleadas, zonas y reglas de flujo | Requiere tareas y reservas de las entregas previas | U11 |
| Nave y replay | Catálogo de ubicaciones; geometría real pendiente | U12 |
| Dirección/simulación | Analítica/ABC/previsión existentes, eventos del piloto | U13 |
| Formación/arranque/logros | Perfiles y entorno ficticio | U14; validación U15 |

### 18 casos de aceptación

Los casos futuros se revisarán en su entrega. AC13 refleja la muestra inicial. La restauración integral posterior se detalla en el estado de U00.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

| ID | Resultado exigido | Evidencia U00 / ampliación |
|---|---|---|
| AC01 | Un cliente no consulta ni descarga operaciones del otro | Roles/documentos/stock en suites existentes |
| AC02 | Confirmar una entrada repetida no duplica stock | Entradas + concurrencia; creación idempotente remota conservada |
| AC03 | Mismo lote en clientes distintos no mezcla saldos | Concurrencia y muestra de dos clientes |
| AC04 | Mantener palés de tamaños diferentes y picos | ActualPalletQuantityPreparationTest |
| AC05 | Una salida parcial conserva el resto y el DECA correcto | PartialDispatchClosureWithDecaTest |
| AC06 | Repetir envío no repite consumo | Muestra persistente + suites de salida |
| AC07 | Repartir palés conserva unidades/picos y no duplica destino | StockRelocationTest, MySQL y SQLite |
| AC08 | Movimientos durante inventario obligan a revisar | StockInventorySessionTest |
| AC09 | Déficit controlado no consume otro lote ni duplica ajustes | GoodsDispatchNegativeStockTest en suite completa |
| AC10 | Corrección y permisos conservan auditoría y documentos | Suites de auditoría, DECA y movimientos |
| AC11 | Dos importaciones concurrentes no suman la misma fotografía | 3 casos MySQL de snapshots |
| AC12 | Dos workers no producen dos llamadas al proveedor | Caso MySQL con proveedor simulado |
| AC13 | Restaurar conserva tablas, cantidades y documentos | Manifiestos iguales de 46 tablas y 2 archivos |
| AC14 | El rediseño no oculta ni concede operaciones por error | Suite NavigationRenderingTest/RoleAccessTest; revisión visual en U01 |
| AC15 | Nueva PDA rechaza lote/hueco equivocado y doble ejecución | Requisito pendiente U03–U06; no cubierto por capacidades actuales |
| AC16 | Conteo/devolución no altera stock sin decisión válida | Requisito pendiente U07 |
| AC17 | Recalcular facturación no duplica cargos | Requisito pendiente U09 |
| AC18 | Webhook repetido o timeout no duplica pedido/envío | Requisito pendiente U10 |

## Coordinación del proyecto WMS en ChatGPT

### Registro compartido

| Registro | Estado al 12/12/2026 |
|---|---|
| Decisiones | Aplicación en español, identidad de MAXIMO, desarrollo sobre el WMS ya en producción, ejecución por entregas y prioridad de continuidad productiva. |
| DEC-001 · 12/12/2026 | Jorge establece este archivo como referencia principal de tareas, criterios de aceptación y coordinación. Los informes posteriores con evidencia actualizan los estados. Cada prompt de Codex comienza comprobando el relevo entre CASA y TRABAJO. |
| Propuestas | Todavía no se han registrado nuevas propuestas en el hilo maestro. |
| Incidencias | Los asuntos del mantenimiento de U00 conservan sus códigos originales. |
| Siguiente paso | Al cambiar entre CASA y TRABAJO, comprobar el estado local, actualizar las referencias de GitHub y cotejar el último commit compartido con Forge. Conservar los cambios pendientes. U01 solo se inicia por petición expresa de Jorge en otro chat. |

Identificar nuevas mejoras con `MEJ-001`, incidencias con `INC-001` y decisiones con `DEC-001`, usando el siguiente número libre de cada serie. Anotar fecha, área de origen, problema, propuesta, impacto en cada área, fase, prioridad, dependencias, responsable de validación, criterio de aceptación y estado. Si hay discrepancias, documentar las dos posiciones y el punto que necesita resolución.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

- **P0** · Incidencia crítica en producción. Atender antes de las nuevas entregas.
- **P1** · Impide trabajar correctamente.
- **P2** · Mejora operativa importante.
- **P3** · Optimización o propuesta futura.

Usar los estados pendiente, en análisis, en desarrollo, en pruebas, desplegado pendiente de validación, completado y verificado, o bloqueado. Registrar un bloqueo con su causa y la parte exacta que queda pendiente. Una tarea planificada, un encargo emitido o una prueba local no acreditan un despliegue.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

### Peticiones para el hilo maestro

| Petición | Respuesta esperada |
|---|---|
| ESTADO GENERAL / QUÉ NOS QUEDA | Tabla actualizada, cambios desde el último informe y pendientes por área. |
| GENERAR PROMPT UXX o UXX.X | Un único encargo autónomo para Codex con el alcance pedido. Si hay una dependencia sin resolver, identificarla antes de plantear la ejecución. |
| RESULTADO CODEX | Revisar el informe, comparar con criterios de cierre y actualizar el índice indicando la evidencia aportada y sus límites. |
| NUEVA MEJORA / NUEVA INCIDENCIA | Registrar la petición con prioridad, impacto, responsable y fase. |
| VALIDACIÓN ADMINISTRACIÓN / VALIDACIÓN ALMACÉN | Preparar pasos de prueba y resultado esperado para el área correspondiente, con datos ficticios cuando se requieran escrituras. |
| COMPARAR CON UBIKA | Distinguir lo observado en la referencia, lo propuesto, lo disponible en MAXIMO y lo pendiente de verificación. |
| RESUMEN PARA NUEVO CHAT / CAMBIO DE EQUIPO | Devolver el estado, la rama y el último commit compartido, los cambios solo locales y la siguiente acción. |
| SIGUIENTE PASO / CIERRE DE FASE | Evaluar criterios y evidencias. No adelantar otra entrega automáticamente. |

### Instrucción para redactar cada encargo de Codex

**Incluir siempre este bloque al principio del prompt, incluso en correcciones, subtareas o reanudaciones.**

> Antes de modificar archivos, identifica el equipo por la carpeta y el repositorio. CASA usa `D:\dev\WMS_LARAVEL` y TRABAJO usa `C:\DEV\WMS_LARAVEL_PORTATIL`. Si estás en una carpeta aislada, identifica su origen. Revisa el último informe de relevo, el área y la tarea en curso para evitar duplicidades. Comprueba los cambios pendientes, el remoto, la rama y el commit local. Actualiza las referencias remotas, comprueba el último commit compartido y compara la base local, GitHub y el despliegue de Forge. Indica qué está sincronizado, qué solo existe en cada equipo y qué no se ha podido verificar. Si falta trabajo del otro equipo, no lo sobrescribas ni lo reconstruyas por suposición. Conserva los cambios ajenos y aísla la tarea sobre la base correcta. Comprueba el entorno local de pruebas antes de usarlo. Al terminar, devuelve equipo, rama, commit publicado, estado de Forge, pendientes locales y siguiente acción para el otro equipo.

Preparar un único prompt que incluya el código y texto de las tareas solicitadas, sus dependencias, la decisión funcional, las pantallas y reglas afectadas, los criterios de aceptación y el equipo desde el que se retoma. Incluir el último informe disponible. Si se desconoce el equipo, pedir a Codex que lo identifique por la carpeta y el repositorio. Incorporar estas reglas al encargo:

1. Consultar `AGENTS.md`, `memory/projects/ubika-maximo.md`, el plan técnico y el último informe. Contrastar el estado real de la copia local, GitHub y Forge. Señalar qué fuentes faltan y cualquier diferencia que cambie el alcance.
2. Trabajar en una única entrega o subtarea por chat de Codex. Conservar los cambios de terceros. Proteger permisos, aislamiento multicliente, documentos, históricos, trazabilidad y particularidades de las operaciones existentes.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
3. Probar fuera de producción. Usar migraciones compatibles para la base de datos. Incluir pruebas de estados, errores y reglas nuevas. Para inventario, validar saldos, concurrencia y repetición con MySQL. Para cambios visuales, comprobar navegación, tamaños de pantalla y permisos. Describir cómo recuperar el estado anterior si el cambio falla.
4. Publicar las modificaciones autorizadas por GitHub → Forge → servidor. Evitar la edición directa de producción. Confirmar commit, despliegue terminado y resultado pertinente en producción sin operaciones comerciales ficticias ni mensajes a destinatarios reales.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
5. Actualizar el plan técnico y la memoria con lo realmente verificado. Devolver el informe siguiente, identificando los límites de las pruebas y la siguiente acción concreta. Evitar credenciales, datos personales, rutas de custodia, claves y archivos de producción en el informe. Detenerse al concluir el alcance solicitado.

### Informe para pegar en el hilo maestro al finalizar o cambiar de ordenador

```text
INICIO INFORME MAXIMO WMS

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Fecha y hora de Madrid · Área · Equipo de origen

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Entrega o tarea · Objetivo · Estado real

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Resumen de cambios y decisiones

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Tareas terminadas y evidencia de cada una
Tareas pendientes, bloqueo y acción necesaria
Pruebas, resultados y límites
Migraciones, inventario y conciliación cuando proceda

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Rama y último commit disponible en GitHub

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Versión y estado de Forge · Verificaciones de producción

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Trabajo previo conservado · Cambios solo locales y equipo
Validación de Administración · Pasos y resultado esperado

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Validación de Almacén · Pasos y resultado esperado

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Documentación actualizada y ubicación compartida o local

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Siguiente paso y equipo desde el que puede retomarse
FIN INFORME MAXIMO WMS

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
```

Si un campo no corresponde, indicarlo. Si no se comprobó, escribir «sin verificar». ChatGPT debe tratar el informe como evidencia comunicada, compararlo con la tarea, registrar las diferencias y devolver el estado actualizado en el hilo maestro.

### Procedencia de esta edición

Se han integrado las 91 tareas y criterios del plan técnico del 09/12, revisión 7 del 12/12, el informe de base, el mantenimiento, los informes de captura y restauración, la memoria técnica actualizada el 12/12, las rutas recogidas en `SESSION_LOG.md` y el registro inicial del hilo WMS. Las referencias siguientes permiten a Codex localizar la documentación técnica en el repositorio o en el equipo de origen si aún no está publicada.

- `memory/projects/ubika-maximo.md`
- `docs/research/UBIKA_WMS_PLAN_EJECUCION_2026-12-09.md`
- `docs/research/UBIKA_WMS_ESTUDIO_2026-12-09.md`
- `docs/research/UBIKA_U00_BASE_COMPROBADA_2026-12-09.md`
- `docs/research/UBIKA_U00_MANTENIMIENTO_2026-12-10.md`
- `docs/research/UBIKA_U00_I04_RECUPERACION_2026-12-10.md`
- `docs/research/UBIKA_U00_I04_COPIA_REAL_2026-12-11.md`
- `docs/research/UBIKA_U00_I04_RESTAURACION_2026-12-11.md`

## DEC-002 · Continuidad obligatoria · 12/12/2026

La continuidad entre Administración y Almacén, CASA y TRABAJO, cuentas y sesiones prevalece sobre intentar terminar una implementación con recursos insuficientes. Aplicar DEC-001 antes de modificar archivos.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

1. Controlar el contexto y los límites de uso que sean visibles. Reservar capacidad para guardar y documentar el estado y entregar el relevo. No afirmar que se conocen créditos o límites que la plataforma no expone.
2. Después de cada avance significativo, actualizar el resumen compartido, SESSION_LOG.md, la memoria técnica y el registro de la entrega. Registrar trabajo realizado, archivos modificados, decisiones, pruebas, resultados, pendientes y primera acción del siguiente usuario.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
3. Ante proximidad conocida al límite de contexto, tokens, créditos o disponibilidad, detener nuevas modificaciones en un punto seguro y priorizar el relevo.
4. Si el encargo queda interrumpido, guardar el trabajo, comprobar Git, identificar archivos y cambios pendientes, preservar íntegramente trabajos ajenos y publicar el avance parcial en una rama de desarrollo identificada cuando sea seguro y esté autorizado. Nunca incorporar código incompleto en main ni desplegarlo.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
5. Si no puede publicarse, indicar qué queda exclusivamente local, su carpeta exacta y cómo transferirlo. Actualizar los documentos de continuidad y generar el informe completo con la capacidad restante. Una interrupción no cierra la tarea.
6. No declarar completado lo inconcluso, exigir al siguiente usuario que reconstruya por suposición, repetir operaciones acreditadas, publicar secretos o datos de producción, ni comenzar otra entrega automáticamente.
7. Todo prompt de continuación comienza con DEC-001 e incorpora esta misma DEC-002. Dejar un prompt autónomo con el punto exacto de reanudación.

### Informe obligatorio en caso de interrupción

INICIO INFORME DE RELEVO MAXIMO WMS

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

Fecha y hora de Madrid

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Usuario o área

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Equipo de origen CASA / TRABAJO

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Entrega y subtarea

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Motivo de interrupción

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

ESTADO GENERAL

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

Objetivo original

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Trabajo completado, parcialmente completado y pendiente
Criterios de aceptación satisfechos y pendientes

ESTADO TÉCNICO

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

Carpeta utilizada y repositorio
Rama de desarrollo y commit de partida

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Último commit local y último commit publicado
Estado de GitHub y Forge

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Archivos modificados
Cambios sin commit y sin publicar
Trabajo disponible únicamente en local
Cambios ajenos preservados

PRUEBAS Y VALIDACIONES

Pruebas realizadas y resultados
Pruebas pendientes y estado del build
Errores detectados, limitaciones y riesgos pendientes

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

CONTINUIDAD

Decisiones adoptadas y documentación actualizada

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Archivos que debe consultar el siguiente usuario
Punto exacto donde se ha detenido el trabajo
Primera acción del siguiente usuario
Instrucciones para continuar

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Acciones que no deben repetirse
Bloqueos reales

PROMPT DE CONTINUACIÓN

Incluir un prompt autónomo que comience por el protocolo CASA/TRABAJO DEC-001 e incorpore DEC-002, con la tarea pendiente y su estado verificable.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

FIN INFORME DE RELEVO MAXIMO WMS

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

## Punto de control 2 · 12/12/2026

Forge cotejado al comenzar. 85616140 Deployed con 125f857, igual que main. DEC-002 publicada en rama de desarrollo en c1f973a.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Implementación provisional en config/wms.php, resources/views/layouts/dashboard.blade.php, resources/views/dashboard/index.blade.php, resources/css/u01.css, resources/js/app.js y vite.config.js. Se conservan 26 destinos con sus restricciones de rol. Navegación agrupada por trabajo real, salto a contenido y foco móvil. No hay migraciones ni cambios en cálculos, stock, correos o endpoints.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Regresiones de navegación y roles con el nuevo UbikaNavigationTest. 36 pruebas, 317 comprobaciones, 2,61 s, todas correctas en SQLite en memoria. Build Vite correcto. Detectada y corregida prioridad CSS antigua durante revisión visual.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Entorno ficticio de capturas disponible solo en 127.0.0.1:8011. SQLite independiente en storage/app/private/u01-visual.sqlite. Docker MySQL de U00 está apagado. No se arrancó ni se modificó producción. Capturas iniciales de dashboard, entradas y pedidos observadas en la sesión. Exportación de evidencia visual persistente pendiente.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Pendiente. Suite general, validación responsive y teclado completa, pantallas modelo Hoy/pedidos/ficha/PDA, documentación individual U01.1–U01.5 y filtros, revisión del diff, publicación e inspección de producción. Ninguna tarea U01 se da por cerrada.
Primera acción al retomar. Revisar este checkpoint y Git, ejecutar o recoger la suite pendiente y comprobar el diseño en el servidor ficticio. Evitar duplicar cambios existentes. No repetir U00 ni iniciar U02.

## Control vigente y DEC-002 reforzada · Almacén / CASA · 12/12/2026 21:27 Madrid

U01 autorizada y en recuperación; ninguna tarea U01 cerrada. origin/main está en `125f857`; el único commit de Administración en `codex/ubika-u01` es `c1f973a`, solo siete documentos. No están publicados los cambios técnicos ni capturas comunicados; su ubicación actual en TRABAJO está sin verificar. No duplicar implementación. CASA principal limpia en `59c25eb`, 18 commits detrás; worktree aislado `C:\Users\jorge\.codex\worktrees\u01-casa\WMS_LARAVEL`. Forge pide autenticación: estado actual sin verificar. No se toca producción ni se reabre U00. Se conservan 5/91 tareas cerradas, 86 pendientes y 1/16 entregas cerradas; los 16 criterios de cierre y 18 casos siguen intactos.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

DEC-002 reforzada: reutilizar `docs/research/UBIKA_U01_DISENO_2026-12-12.md` como informe vivo y resumen compartido. Publicar control inicial antes de código; actualizar tras avances y máximo diez minutos efectivos cuando sea posible; publicar antes de pruebas prolongadas, builds, revisiones extensas y despliegues. Cada control incluye fecha/hora Madrid, usuario/área/equipo, tarea, rama/commit, archivos, completado/pendiente, pruebas, cambios no publicados, bloqueos, primera acción y prompt autónomo DEC-001 + DEC-002. Reservar recursos para guardar/publicar sin esperar avisos; parciales solo en desarrollo, nunca incompletos en main ni producción. Norma permanente completa en AGENTS.md.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

Primera acción en TRABAJO: `git -C C:\DEV\WMS_LARAVEL_PORTATIL worktree list`; localizar el checkout U01, revisar/guardar cambios técnicos antes de integrar los controles de CASA y publicar mediante push normal a la misma rama. Seguir el prompt autónomo del informe vivo. No incorporar los seis archivos de correo/pruebas. Maestro revisión 3.4 y plan técnico revisión 8. Los estados anteriores de U01 sin iniciar son históricos y quedan sustituidos por este control. U02 no iniciada.
**Actualización 21:30 Madrid.** Control 2 guardado localmente en d7261bb; push Git rechazado por permisos de la cuenta local. Publicación de continuidad por el conector GitHub autenticado como maximoslu, sin cambiar credenciales ni main. Login y /up de producción devuelven HTTP 200; estado interno y SHA de Forge sin verificar. El control 3 del informe vivo documenta las cinco tareas bloqueadas, AC01/AC14 pendientes y archivos candidatos de recuperación. No se ha modificado código ni ejecutado suite/build U01. Copia compartible localizada en CASA, revisión previa 3.3 sin aportaciones exclusivas; actualizar a 3.4 y cotejar hash. El prompt del control 2 sigue vigente.

## Control 5 · 13/12/2026 08:00 Madrid · Administración / TRABAJO
Base publicada 4a3bd26, rama codex/ubika-u01. INC-001 cerrada. Dos fallos reproducidos en pruebas heredadas, 44 pruebas correctas y 2 fallidas. Ambos exigían agrupaciones anteriores, no revelaron pérdida de permiso. Actualizadas las expectativas de ClientGoodsReceiptDocumentTest (albaranes dentro de Entradas) y DecaModuleTest (DECA dentro de Pedidos y salidas), conservando pruebas de acceso y denegación por rol. Completadas etiquetas accesibles de perfil y salir en móvil. Configuración de navegación normalizada sin índices numéricos redundantes. Diff sin errores.
Archivos adicionales config/wms.php, layout dashboard y los dos tests citados. Ningún código de negocio. Pendientes suite general final, build, matriz visual y capturas persistentes, despliegue. Los resultados nuevos aún no se acreditan. Primera acción exacta ejecutar suite focalizada y general con informe JUnit persistente, después comprobar visual. Prompt del control 4 vigente con estos pendientes, no repetir recuperación INC-001 ni U00.

## Control 6 · 13/12/2026 08:02 Madrid · Administración / TRABAJO
Base 2607c76. Suite general completa, 1.053 pruebas superadas, 7.048 comprobaciones, 80,84 s. SQLite en memoria. Build Vite correcto, 65 módulos, 6,02 s. Resultados completos locales storage/logs/u01-final-tests.log, u01-final-tests.xml y u01-final-build.log, resumen acreditado aquí para CASA.
Forge consultado, main 125f857 en 85616140 Deployed. Filtros de pedidos comprobados, búsqueda vacía devuelve cero y Limpiar devuelve ocho ejemplos ficticios. Capturas actuales escritorio 1280×720. El API viewport no cambia el tamaño en esta sesión, medido en el DOM. Añadido tests/Support/u01-visual-harness.html para cargar las pantallas reales en marcos de dimensiones exactas y exportar evidencias capturadas por el navegador. Copia local en public/build, ignorada por Git y ajena al build productivo.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
Pendiente matriz visual completa, exportación de capturas, revisión de permisos visuales, diff y criterios individuales, publicación productiva y verificación. Primera acción exacta abrir localhost:8011/build/u01-visual-harness.html y validar cuatro tamaños con datos ficticios. No repetir la suite si no hay más cambios funcionales. Prompt del control 4 sigue vigente con este estado.

## Control 7 · 13/12/2026 · revisión responsive en curso

Las doce combinaciones de Hoy/Entradas/Pedidos con 1920×1080, 1366×768, 1024×768 y 390×844 se cargan sin desbordamiento horizontal de página. Las tablas conservan desplazamiento propio. Se detecta altura excesiva de métricas en móvil por flex-basis heredado de 22rem al cambiar el padre a columna. Pendiente corregir solo CSS, reconstruir y repetir las dos vistas afectadas. No se autoriza el cierre visual todavía. Captura Hoy1920 exportada a Downloads; restantes capturas en visor, pendientes de guardar en repositorio. Producción sin cambios, U02 no iniciada.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

## Control 8 · 13/12/2026 · corrección móvil publicada antes del build

resources/css/u01.css fija flex: 0 0 auto solo para métricas bajo 640px. Evita heredar la base vertical de 22rem al apilar la cabecera. La suite general anterior continúa acreditada con 1053 pruebas y 7048 aserciones; el cambio posterior es exclusivamente CSS. Pendiente build y comprobación visual focalizada. No hay cambios en producción.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).


## INC-002 · 13/12/2026 · Administración / TRABAJO

Cierre técnico verificado en main b0628fe, Forge 85646756. U02 sincronizada sin reaplicar el parche ni desplegar el buscador. Accesos históricos sin verificar. Consultar el control 7 de docs/research/UBIKA_U02_1_BUSCADOR_GLOBAL.md para evidencias, límites y relevo.

## U02.1-B · 13/12/2026 · Administración / TRABAJO

Endpoint autenticado GET /busqueda-global y proveedor Pedidos implementados en desarrollo. Pruebas focalizadas en c505712, 27 correctas y 263 aserciones en SQLite en memoria con datos ficticios. La empresa se toma de la cuenta autenticada y se aplica en SQL. INC-002 sigue intacta. U02.1 sigue abierta por proveedores restantes, interfaz y validación de cierre. U02.2 sigue pendiente. Detalle y relevo en el control 11 de docs/research/UBIKA_U02_1_BUSCADOR_GLOBAL.md.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

## U02.1-C · 13/12/2026 · Administración / TRABAJO

Cinco proveedores publicados y validados en desarrollo: Artículos y variantes, Lotes, Ubicaciones, Clientes y Documentos. Comprobación conjunta GlobalSearchTest y AjaxSearchTest sobre 132ecf4: 32 pruebas, 422 aserciones en SQLite en memoria. U02.1 sigue abierta por interfaz y verificación de cierre. Main b0628fe, Forge 85646756. U02.2 sigue pendiente. Ver control 19 de docs/research/UBIKA_U02_1_BUSCADOR_GLOBAL.md para evidencias, límites y relevo.

## U02.1-D · 13/12/2026 · Administración / TRABAJO

Diálogo de búsqueda integrado en la cabecera U01 y validado en desarrollo. Cuatro perfiles ficticios, escritorio y móvil 390 × 844, teclado, retorno del foco, menú U01 y navegación a un pedido autorizados. 68 pruebas y 739 aserciones, Vite 67 módulos. Capturas ficticias en docs/research/evidencias-u02. Consultar control 25 de docs/research/UBIKA_U02_1_BUSCADOR_GLOBAL.md. U02.1-E pendiente, U02.2 sin iniciar.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

## U02.1-E · 13/12/2026 · Administración / TRABAJO

Aceptación parcial, bloqueada para integración. MySQL 8.4.13 verifica compatibilidad, AC01/AC14 y 70 pruebas/750 aserciones. POST con CSRF evita registrar q en la URL y los errores SQL se sanean. Navegador valida errores, caída de red y respuesta tardía. Con 19.208 líneas de pedido el perfil Cliente supera 250 ms, p95 máxima 3.496,78 ms. Falta estabilizar el plan y verificar el tratamiento de cuerpos y trazas en la infraestructura. Control 30 y matriz de aceptación en docs/research/UBIKA_U02_1_BUSCADOR_GLOBAL.md. U02.2 sigue pendiente.

U02.2 · 14/12/2026 · Implementación publicada en codex/ubika-u02-2. Validación inicial SQLite superada. El control vivo de tablas y filtros recoge evidencias y continuación MySQL/navegador. Avance formal 11/91 hasta completar validación y despliegue.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

U02.3 en desarrollo en codex/ubika-u02-3. El panel Hoy y sus filtros se publican antes de contrastar cifras, perfiles, navegador y producción. Avance formal 12/91. Véase el informe vivo de U02.3.

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).
