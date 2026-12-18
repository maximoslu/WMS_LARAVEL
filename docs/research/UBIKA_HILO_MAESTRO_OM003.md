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

| Hilo | UUID | Turno | Rama aislada | MySQL loopback | Estado inicial |
| --- | --- | --- | --- | --- | --- |
| 1 | 01a279ae-34f1-7ff1-9d9d-961c93e7029d | 01a28a21-e68f-73f3-b986-751ddbbe2040 | `codex/ubika-om003-operacion-hilo1` | 33761 | Asignado |
| 2 | 01a27a8e-02d8-7902-b64b-a3f990ba415b | 01a28a21-e802-7953-96c7-30c2abaabbaa | `codex/ubika-om003-economia-hilo2` | 33762 | Asignado |
| 4 | 01a27aa1-199d-7503-a501-6f4e53335d9d | 01a28a21-e36e-7e40-9ee3-9371958a9b49 | `codex/ubika-om003-seguridad-u00-hilo4` | 33764 | Asignado |
| 5 | 01a28335-0ef5-7110-9efb-dc8bf9a6ceca | 01a28a21-e50d-7a73-b625-928a666025b1 | `codex/ubika-om003-almacen-hilo5` | 33765 | Asignado |
| 6 | 01a28335-83c4-7a70-969c-37bc5648b823 | 01a28a21-e997-7e21-a3f9-02623de222f8 | `codex/ubika-om003-clientes-hilo6` | 33766 | Asignado |

Todos parten de `2fe438ebcafa8f35ef231a37a6d79dc56bc41a85`. Hilo 7 permanece reservado. Sólo se integrarán deltas pendientes, con pruebas proporcionales al cambio y control de ancestros.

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
