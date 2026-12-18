# MAXIMO WMS · Hilo Maestro · OM-003

## Punto de control

18/12/2026 18:15 Madrid · Administración · TRABAJO. [Orden OM-003 de Dirección Técnica](https://github.com/maximoslu/WMS_LARAVEL/blob/9f2d03e7d4169dbd9a8a19c205b43e24c0b4376a/docs/research/ORDEN_DIRECCION_OM003.md). Base `2fe438ebcafa8f35ef231a37a6d79dc56bc41a85`, punta de OM-002. Desde `2a39e17` sólo cambian plan, acta y continuidad. La rama `direccion/om003` contiene la orden y queda fuera de integración. Worktree `C:/Users/jorge/.codex/worktrees/ubika-om003-corte8-hilo-maestro/WMS_LARAVEL`, Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`, origin `maximoslu/WMS_LARAVEL`. Principal `39d4212`, seis modificaciones versionadas y 3.865 archivos ajenos sin seguimiento. CASA no es accesible. Chrome **Administración**, distintivo visible **Trabajo**, perfil confirmado por Jorge.

## P0 · PHP afectado y parche disponible

Forge marca `wms-production` como afectado. Su panel PHP muestra **8.4.28** instalada y predeterminada para sitio y CLI, y recomienda **8.4.29**. El aviso del equipo de PHP del 17/12 confirma que 8.2.37, 8.3.38, 8.4.29, 8.5.14 y 8.6.1 son versiones de seguridad. El aviso oficial previo indica severidad máxima crítica y que esos casos exigen configuraciones no predeterminadas o poco habituales. La versión afectada se ha confirmado. La configuración necesaria para cada vulnerabilidad y la explotación efectiva no se han acreditado. Jorge recibió el aviso inmediato. [Publicación oficial de PHP](https://www.php.net/index.php#2026-12-17-1) · [Aviso del equipo de seguridad de PHP](https://www.php.net/news/2026-12-16-1/upcoming-critical-php-security-release) · [Panel PHP de Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/php/settings)

| Componente | Evidencia propia y decisión |
| --- | --- |
| Servidor visible de la organización | `wms-production`, Ubuntu 24.04, MySQL 8.4. Dos sitios con PHP 8.4 en el mismo servidor. La actualización del servicio FPM afectaría a ambos. |
| PHP instalado y vivo | PHP CLI y binario FPM 8.4.28, php8.4-fpm `active`, tres procesos FPM. Paquetes CLI/FPM 8.4.28-3+debsuryorg24.04.1+1; candidato visto en APT 8.4.29-1+debsuryorg24.04.1+1. La consulta de paquetes CLI/FPM no mostró otra rama instalada. |
| Node | `/usr/bin/node` → `22.22.3`, paquete `22.22.3-1nodesource1`. No se vio proceso Node en esa muestra. El script visible usa `npm ci` y `npm run build`, sin selector de versión observado. El aviso CVE-2026-143945 aplica a Node 26 hasta 26.15.0 y se corrige en 26.15.1. Node 22 observado queda fuera de ese aviso. No se propone cambiarlo para esta ventana. [Aviso oficial Node.js](https://nodejs.org/en/blog/vulnerability/december-2026-json-parse-vulnerability) |
| Colas y scheduler | Un WMS Queue Worker gestionado por Supervisor y figura Running. Worker y scheduler usan `php8.4`. Comprobar trabajo pendiente y ejecución tras reinicio controlado en la ventana aprobada. |
| Espacio y respaldo | Filesystem de la aplicación con 37 GiB libres y uso al 24 %. No acredita cuota ni destino de copia, ni restauración actual. Se mantiene la última restauración real acreditada del 11/12. |
| Estado de aplicación | GitHub main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`, Forge `86145444` **Deployed**. El aviso anterior de comando personalizado seguía visible. El nuevo diagnóstico de versiones terminó y aportó resultados. El aviso previo no demuestra exposición de una URL. |

[Resultado de diagnóstico no mutante en Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15673801) · [Procesos en Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/processes/background-processes) · [Despliegue de producción](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86145444)

Los avisos y versiones se verificaron por dominios oficiales y por el panel autenticado, sin abrir enlaces de seguimiento. La autenticación de cada correo original por encabezados queda sin verificar. La rotación de una URL privada sólo se plantea si se confirma exposición y Dirección autoriza; no se consultó su valor.

### Ventana de parche independiente

**Propuesta de planificación:** primera franja de baja actividad confirmada por Almacén; como referencia, 18/12 de 20:30 a 21:15 Madrid si operadores, resguardo proporcional y autorización están listos. La duración es una reserva de agenda, no una previsión de interrupción. Los reinicios de FPM y del worker pueden causar una breve ventana de error o pausa de procesamiento; fijar límite y abortar si no se recupera. No es la ventana U00 de 19/12 ni una promoción de WMS.

1. Administración/IT verifican alcance autorizado, identificación de los dos sitios, operador, acceso de recuperación, paquete y extensiones 8.4 coherentes, espacio y resguardo previo recuperable. Registrar estado anterior de versión, FPM, worker, scheduler, salud, métricas básicas y prueba de los dos sitios. Acordar con Almacén franja, límite y modo de controlar trabajos en curso. El inventario y los paquetes son de lectura en esta orden.
2. En la ventana expresamente aprobada, actualizar sólo PHP 8.4 y sus extensiones coherentes desde el proveedor autorizado a 8.4.29 o posterior compatible de la misma rama. Comprobar la configuración antes de reinicios. Recuperar FPM y el worker de forma controlada y comprobar el scheduler. No introducir cambios de Node, base de datos, código, permisos o credenciales.
3. Verificar versiones CLI/FPM efectivas, servicio activo, HTTP 200 de salud, login y lectura protegida de WMS, sitio adicional, worker Running, scheduler, colas, errores y SHA sin cambio. Parar ante error de FPM, incompatibilidad de módulos, sitios fuera de servicio, regresión de cola/scheduler, integridad o superación del límite acordado. Mantener el release previo y usar el resguardo verificado si la recuperación de configuración no devuelve el servicio. Un rollback vulnerable es una medida de continuidad transitoria, con exposición controlada y decisión explícita de IT.
4. Si el resguardo o el retorno no se acreditan, mantener P0 abierto y elevar decisión urgente a Dirección. No condicionar la prioridad del parche al piloto ni al despliegue WMS. La restauración integral y la promoción siguen con autorización separada.

## Registro de ejecución OM-003

| Hilo | UUID | Turno | Rama aislada | MySQL loopback | Estado al cierre |
| --- | --- | --- | --- | --- | --- |
| 1 | 01a279ae-34f1-7ff1-9d9d-961c93e7029d | 01a28a21-e68f-73f3-b986-751ddbbe2040 | `codex/ubika-om003-operacion-hilo1` | 33761 | Integrado |
| 2 | 01a27a8e-02d8-7902-b64b-a3f990ba415b | 01a28a21-e802-7953-96c7-30c2abaabbaa | `codex/ubika-om003-economia-hilo2` | 33762 | Integrado |
| 4 | 01a27aa1-199d-7503-a501-6f4e53335d9d | 01a28a21-e36e-7e40-9ee3-9371958a9b49 | `codex/ubika-om003-seguridad-u00-hilo4` | 33764 | Integrado |
| 5 | 01a28335-0ef5-7110-9efb-dc8bf9a6ceca | 01a28a21-e50d-7a73-b625-928a666025b1 | `codex/ubika-om003-almacen-hilo5` | 33765 | Integrado |
| 6 | 01a28335-83c4-7a70-969c-37bc5648b823 | 01a28a21-e997-7e21-a3f9-02623de222f8 | `codex/ubika-om003-clientes-hilo6` | 33766 | Integrado |

Todos parten de `2fe438ebcafa8f35ef231a37a6d79dc56bc41a85`. Hilo 7 permanece reservado. Se cotejaron los cinco deltas, sus ancestros y las pruebas proporcionales al cambio.

## Base y producción

29/91 cerradas formalmente (31,87 %), 47/91 validadas en laboratorio (51,65 %), 14/91 parciales (15,38 %) y 1 pendiente (1,10 %). 90/91 integradas (98,90 %). OM-002 acredita suite Laravel 1.353/13.300, foco MySQL 54/1.581, Vite 89, Node 44 y el inventario de 38 migraciones respecto de main. [Cierre OM-002](UBIKA_HILO_MAESTRO_OM002.md) · [Inventario de migraciones](UBIKA_CORTE5_MIGRACIONES.md)

La **promoción WMS continúa NO-GO**. Respaldo actualizado, restauración real, piloto y promoción tienen autorizaciones independientes. La ventana propuesta 19/12 20:30–22:00 Madrid no está autorizada.

## Relevo DEC-001, DEC-002 y DEC-003

Desde CASA, cotejar carpeta, origin, rama, HEAD, ajenos, GitHub y Forge, y recuperar la punta publicada en worktree independiente. En TRABAJO mantener el principal y recoger resultados por UUID y turno. Primero revisar el P0 y el plan de parche sin ejecutarlo sin autorización. Consultar orden OM-003, expediente de partida, SESSION_LOG.md, memoria y maestro de 91 tareas antes de integrar. Conservar ámbito, permisos, Delivery, excepción TI-AUTOMOTIVE y flujos clásicos.

## Plan de publicación WMS separado del parche

Se conserva el despliegue actual mientras producción esté en **NO-GO**. El mantenimiento de PHP sólo cambia la rama 8.4 de servidor en su ventana. El despliegue WMS exige decisión separada después de acreditar backup U00 y restauración en recinto autorizado, mapa de afectados, ventana exclusiva, candidato de laboratorio y configuración por ámbito. La ventana propuesta 19/12 20:30–22:00 Madrid continúa sin autorización.

| Etapa | Control y responsable |
| --- | --- |
| Antes de autorizar | Hilo Maestro coteja que el SHA aprobado contiene los deltas necesarios, el diff de 38 migraciones respecto de `997556d`, orden y reversibilidad. IT confirma método de recuperación y mantenimiento. Administración acredita copia y restauración con U00 y acuerda con Almacén admisión, cola y criterios de parada. |
| Antes de publicar | Dirección da autorización expresa. Cotejar SHA GitHub/Forge, plan de migraciones, visibilidad de los dos sitios, configuración tradicional, alcances y ausencia de trabajos incompatibles. Mantener módulos avanzados apagados. No promover con deriva de código, esquema, entorno, copia o ventana. |
| Despliegue autorizado | Push e integración ordinarios a través de GitHub y Forge, con la mecánica aprobada del sitio y compilación del SHA fijado. Registrar tiempo, migraciones previstas y aplicadas, release activo, salud y errores. La rama de preparación no activa Forge. |
| Smoke posterior | Verificar `/up` 200, login y lectura protegida de Stock/pedidos/albaranes con acceso autorizado. Cotejar que las puertas de Admin/cliente mantienen su ámbito, que el portal y rutas de nuevo flujo dependen de la configuración aprobada y que los activos cargan. Confirmar worker, colas, cron y logs. En producción, evitar escrituras ficticias o pasos de PDA que alteren inventario. |
| Recuperación | Ante salud, esquema, permisos, saldos, activos o cola anómalos, detener la ampliación. Si el release anterior es compatible, volver al código anterior preservando el esquema aditivo; validar salud y circuito clásico. Si hubo escrituras del flujo nuevo, suspender el ámbito y conciliar antes de reabrir. No forzar reversión de UUID/vínculos cross-dock ni registros PACKING. Restauración integral separada con evaluación de operaciones posteriores a la copia. |

[Inventario de migraciones y guardas](UBIKA_CORTE5_MIGRACIONES.md) · [Retorno acreditado al código anterior con esquema 128](UBIKA_HILO_MAESTRO_OM001.md#sexto-corte-técnico-validado) · [Condiciones verificables U00](UBIKA_OM002_U00_TECNICA_HILO4.md)

## Cierre del octavo corte · 18/12/2026 · Administración / TRABAJO

Candidata `codex/ubika-om003-corte8-hilo-maestro`. Código de aplicación integrado en `d655ea28f8304c8fff1fb0c11f778b2539bcdcf0`, con ajuste exclusivo del dato de prueba en `0541d9c7c39e6eaea61970fe383ce79aa6eefebc`. El commit de cierre añade la matriz y la continuidad. Las cinco entregas son ancestros de la candidata. Cada expediente enlaza al SHA de su propietario.

| Hilo | Resultado comunicado y contraste del Maestro |
| --- | --- |
| 1 · Operación | HTTP de laboratorio con tres recepciones de 3, 3 y 2, salidas de 5 y 2, una serie y cero reservas finales. Verificados rechazo 422, idempotencia, trazabilidad y Delivery. Recorrido de 1 prueba y 172 aserciones y foco de 21/391, ambos por motor. Incorporado sólo el expediente. [Entrega 825a0dc](https://github.com/maximoslu/WMS_LARAVEL/blob/825a0dcab33b6a7a61f30239720a9569edca3f2b/docs/research/UBIKA_OM003_OPERACION_HILO1.md) |
| 2 · Economía | El simulador vuelve al resultado, conserva fecha, cantidad, ámbito y mes y separa el cálculo estimado. Foco de 4 pruebas y 135 aserciones por motor. Cotejados controlador, dos vistas y regresión, incluidos en el foco conjunto. Pendientes las fuentes de costes, el contrato de custodia y la homologación del emisor. [Entrega e4e041a](https://github.com/maximoslu/WMS_LARAVEL/blob/e4e041ad9a90bf34a6ad38d9cbfd97ff0deb2fab/docs/research/UBIKA_OM003_ECONOMIA_HILO2.md) |
| 4 · Seguridad y U00 | Corroboró versiones y precondiciones de custodia, copia y restauración. Se conserva la evidencia U00 sintética de OM-002. La cuenta, el recinto, el destino privado y su capacidad, la recuperación privada de la clave y la ventana real quedan por acreditar. Incorporado sólo el expediente. [Entrega 6c67a71](https://github.com/maximoslu/WMS_LARAVEL/blob/6c67a71a6ca96a3b1e5286e46b909731ef19741e/docs/research/UBIKA_OM003_SEGURIDAD_U00_HILO4.md) |
| 5 · Almacén | Al cambiar de nave se despejan plano y editor y se cancela la medición a medias, incluso ante demora o error de carga. Dos regresiones reproducidas sobre la base y resueltas en el delta, 46 casos Node y foco de 61 pruebas y 893 aserciones por motor. Incorporados JavaScript, ensayo y nuevo criterio de parada del piloto. [Entrega 7f98946](https://github.com/maximoslu/WMS_LARAVEL/blob/7f98946fc0739e4d208db75e580d5a6f0821f66c/docs/research/UBIKA_OM003_ALMACEN_HILO5.md) |
| 6 · Clientes | Chrome Administración/Trabajo con alta clásica, foco de teclado, portal, factura propia de delegada y redirección de comprador sin concesión. 30 pruebas y 664 aserciones por motor y humo MySQL/HTML de 4/55. Incorporados expediente y tres JPEG, con la autenticación de comprador acreditada por HTTP. [Entrega 48c7991](https://github.com/maximoslu/WMS_LARAVEL/blob/48c79916d1a5a68f958afe6b83e1ca1e198f2a34/docs/research/UBIKA_OM003_CLIENTES_HILO6.md) |

Hilo 7 permaneció reservado. Las capturas son de laboratorio. [Perfil tradicional](evidencias/om003-clientes-hilo6/perfil-tradicional-escritorio.jpg) · [Portal móvil](evidencias/om003-clientes-hilo6/portal-titular-movil.jpg) · [Acceso comprador](evidencias/om003-clientes-hilo6/acceso-comprador-movil.jpg)

### Verificación propia conjunta

- Laravel SQLite en cuatro bloques sin solape. **1.354 casos, 13.322 aserciones, un caso omitido previsto y cero fallos**. El contrato aislado de faltantes se omite si existe la tabla integrada. Se repitió sólo el bloque afectado tras fijar códigos distintos en dos ubicaciones del ensayo de pedido por unidades. La fábrica aleatoria había generado el mismo código en una nave. El cambio está limitado al ensayo.
- MySQL 8.4 aislado en loopback. **109 pruebas y 1.436 aserciones** en el foco de economía, plano, capacidad, Stock, Delivery, portal y cross-docking. El ensayo estabilizado pasó aparte con **1 prueba y 61 aserciones**. Cero fallos u omisiones. Los resultados de los hilos son ensayos independientes.
- Node **46/46**, Vite **89 módulos**, Pint en los archivos PHP afectados y revisión de diff conformes. El control de ejecución bloqueó el arranque de una demo adicional del Maestro. Plano y facturación quedan acreditados por regresiones JavaScript y HTTP. Clientes y portal cuentan con evidencia Chrome verificada por el Hilo 6.
- El corte añade **cero migraciones** frente a OM-002. Siguen previstas **38 respecto de main**, con el ciclo previo de MySQL **90 → 128 → 90 → 128** y la lectura clásica previa de **7 pruebas y 186 aserciones** sobre el esquema 128. No se repitió la restauración sintética ni el ciclo de migraciones al conservarse los archivos. [Inventario y ciclo acreditado](UBIKA_CORTE5_MIGRACIONES.md)
- Main sigue en `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6` y Forge **86145444 · Deployed** en el cotejo propio. Worktree de laboratorio exclusivo, principal de TRABAJO conservado con seis cambios versionados y 3.865 archivos ajenos sin seguimiento. Los registros de pruebas y datos sintéticos quedan en TRABAJO. CASA no es accesible para cotejar su trabajo local. [Despliegue cotejado](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86145444)

### Dictamen P0 y decisión pendiente

La comprobación complementaria mostró `php8.4-fpm.service` activo y una sola rama gestionada en el inventario de configuración PHP. Quedan fuera del inventario binarios externos a los paquetes y procesos observados. Forge cifra **15 correcciones y 5 críticas**, con condiciones de configuración específicas para las críticas, y confirma que su repositorio de PHP queda fuera de las actualizaciones automáticas de Ubuntu. Se mantiene la decisión de proponer **8.4.29** en una ventana separada de WMS, para los dos sitios y con recuperación proporcional acreditada. El SHA vigente y el estado del servicio se conservan. [Aviso oficial de Forge](https://laravel.com/forge/docs/knowledge-base/php-security-advisory-december-2026) · [Diagnóstico complementario de Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15674205)

**Veredicto**. Conforme para laboratorio. Publicación productiva **NO-GO** hasta acreditar respaldo U00 actualizado y restauración integral en recinto autorizado, las aceptaciones físicas o externas aplicables y la ventana exclusiva. Dirección debe decidir primero la ventana separada del parche PHP. Administración acredita custodia y destino de U00. Almacén confirma baja actividad y ejecutará aceptación de etiquetas, lectores, PDA y geometría sólo en su ámbito aprobado. Para retomar en CASA, recuperar la punta publicada en worktree independiente tras DEC-001, mantener DEC-002 de continuidad y DEC-003 de evidencia, y contrastar el expediente con el entorno propio.

### Matriz de las 91 tareas

Sin cambio de estado por estas correcciones. **29 cerradas formalmente (31,87 %), 47 validadas en laboratorio (51,65 %), 14 parciales (15,38 %) y 1 pendiente (1,10 %)**. La integración es un indicador independiente de **90/91 (98,90 %)**, incluidos los 14 tramos parciales.

| Tarea | Estado | Integrada en la candidata |
|---|---|---|
| U00.1 | Cerrada formalmente | Sí |
| U00.2 | Cerrada formalmente | Sí |
| U00.3 | Cerrada formalmente | Sí |
| U00.4 | Cerrada formalmente | Sí |
| U00.5 | Cerrada formalmente | Sí |
| U01.1 | Cerrada formalmente | Sí |
| U01.2 | Cerrada formalmente | Sí |
| U01.3 | Cerrada formalmente | Sí |
| U01.4 | Cerrada formalmente | Sí |
| U01.5 | Cerrada formalmente | Sí |
| U02.1 | Cerrada formalmente | Sí |
| U02.2 | Cerrada formalmente | Sí |
| U02.3 | Cerrada formalmente | Sí |
| U02.4 | Cerrada formalmente | Sí |
| U02.5 | Parcialmente construida | Sí, tramo parcial |
| U03.1 | Cerrada formalmente | Sí |
| U03.2 | Cerrada formalmente | Sí |
| U03.3 | Cerrada formalmente | Sí |
| U03.4 | Cerrada formalmente | Sí |
| U03.5 | Cerrada formalmente | Sí |
| U03.6 | Cerrada formalmente | Sí |
| U04.1 | Cerrada formalmente | Sí |
| U04.2 | Cerrada formalmente | Sí |
| U04.3 | Cerrada formalmente | Sí |
| U04.4 | Cerrada formalmente | Sí |
| U04.5 | Cerrada formalmente | Sí |
| U04.6 | Cerrada formalmente | Sí |
| U05.1 | Cerrada formalmente | Sí |
| U05.2 | Cerrada formalmente | Sí |
| U05.3 | Cerrada formalmente | Sí |
| U05.4 | Construida y validada en laboratorio | Sí |
| U05.5 | Construida y validada en laboratorio | Sí |
| U06.1 | Construida y validada en laboratorio | Sí |
| U06.2 | Construida y validada en laboratorio | Sí |
| U06.3 | Construida y validada en laboratorio | Sí |
| U06.4 | Construida y validada en laboratorio | Sí |
| U06.5 | Parcialmente construida | Sí, tramo parcial |
| U06.6 | Construida y validada en laboratorio | Sí |
| U06.7 | Parcialmente construida | Sí, tramo parcial |
| U07.1 | Construida y validada en laboratorio | Sí |
| U07.2 | Construida y validada en laboratorio | Sí |
| U07.3 | Construida y validada en laboratorio | Sí |
| U07.4 | Construida y validada en laboratorio | Sí |
| U07.5 | Construida y validada en laboratorio | Sí |
| U07.6 | Construida y validada en laboratorio | Sí |
| U08.1 | Construida y validada en laboratorio | Sí |
| U08.2 | Construida y validada en laboratorio | Sí |
| U08.3 | Construida y validada en laboratorio | Sí |
| U08.4 | Construida y validada en laboratorio | Sí |
| U08.5 | Construida y validada en laboratorio | Sí |
| U08.6 | Construida y validada en laboratorio | Sí |
| U09.1 | Construida y validada en laboratorio | Sí |
| U09.2 | Construida y validada en laboratorio | Sí |
| U09.3 | Construida y validada en laboratorio | Sí |
| U09.4 | Construida y validada en laboratorio | Sí |
| U09.5 | Construida y validada en laboratorio | Sí |
| U09.6 | Parcialmente construida | Sí, tramo parcial |
| U10.1 | Parcialmente construida | Sí, tramo parcial |
| U10.2 | Construida y validada en laboratorio | Sí |
| U10.3 | Parcialmente construida | Sí, tramo parcial |
| U10.4 | Parcialmente construida | Sí, tramo parcial |
| U10.5 | Parcialmente construida | Sí, tramo parcial |
| U10.6 | Parcialmente construida | Sí, tramo parcial |
| U11.1 | Construida y validada en laboratorio | Sí |
| U11.2 | Construida y validada en laboratorio | Sí |
| U11.3 | Construida y validada en laboratorio | Sí |
| U11.4 | Construida y validada en laboratorio | Sí |
| U11.5 | Construida y validada en laboratorio | Sí |
| U11.6 | Construida y validada en laboratorio | Sí |
| U11.7 | Construida y validada en laboratorio | Sí |
| U12.1 | Construida y validada en laboratorio | Sí |
| U12.2 | Construida y validada en laboratorio | Sí |
| U12.3 | Construida y validada en laboratorio | Sí |
| U12.4 | Construida y validada en laboratorio | Sí |
| U12.5 | Construida y validada en laboratorio | Sí |
| U12.6 | Parcialmente construida | Sí, tramo parcial |
| U13.1 | Parcialmente construida | Sí, tramo parcial |
| U13.2 | Construida y validada en laboratorio | Sí |
| U13.3 | Construida y validada en laboratorio | Sí |
| U13.4 | Construida y validada en laboratorio | Sí |
| U13.5 | Construida y validada en laboratorio | Sí |
| U13.6 | Parcialmente construida | Sí, tramo parcial |
| U14.1 | Construida y validada en laboratorio | Sí |
| U14.2 | Construida y validada en laboratorio | Sí |
| U14.3 | Construida y validada en laboratorio | Sí |
| U14.4 | Construida y validada en laboratorio | Sí |
| U15.1 | Parcialmente construida | Sí, tramo parcial |
| U15.2 | Construida y validada en laboratorio | Sí |
| U15.3 | Parcialmente construida | Sí, tramo parcial |
| U15.4 | Pendiente | No |
| U15.5 | Construida y validada en laboratorio | Sí |
