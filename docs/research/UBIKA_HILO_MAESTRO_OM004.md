# MAXIMO WMS · Hilo Maestro · OM-004

## Punto de control

18/12/2026, Administración, TRABAJO. [Orden OM-004 cotejada en GitHub](https://github.com/maximoslu/WMS_LARAVEL/blob/32702e89418fc133cedfabf4c45dc1625898cc22/docs/research/ORDEN_DIRECCION_OM004.md). Base exacta `3bae75a89ecb1d732ab579ba752afe0934423f21`, con `d655ea28` y `0541d9c` como ancestros. La rama de Dirección contiene sólo la orden. Noveno corte `codex/ubika-om004-corte9-hilo-maestro`, worktree `C:/Users/jorge/.codex/worktrees/ubika-om004-corte9-hilo-maestro/WMS_LARAVEL` con Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. Principal `39d4212` con seis cambios versionados y 3.865 archivos ajenos sin seguimiento. CASA no es accesible. Chrome Administración, distintivo Trabajo. GitHub main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6` y Forge `86145444` **Deployed** cotejados directamente. [OM-003](UBIKA_HILO_MAESTRO_OM003.md) · [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86145444)

## P0 · Ventana separada para PHP 8.4

**Decisión de Jorge.** Autorizó reservar el **18/12/2026 de 20:30 a 21:15 Madrid** para parchear PHP 8.4 en los dos sitios y realizar las recargas estrictamente necesarias de FPM y del worker. **Ejecución condicionada.** Sigue pendiente que Almacén confirme baja actividad y ausencia de trabajos incompatibles y que IT acredite operador, acceso de recuperación y referencia de un resguardo restaurable para ambos sitios. La ejecución se mantiene bloqueada hasta comprobar estos puntos y abrir la franja. Reservar 45 minutos de agenda, con **cinco minutos consecutivos de indisponibilidad no planificada** como umbral propuesto para activar recuperación. El intervalo de 45 minutos no se toma como predicción de caída. [Inventario OM-003](UBIKA_HILO_MAESTRO_OM003.md#p0--php-afectado-y-parche-disponible) · [Aviso oficial de Forge](https://laravel.com/forge/docs/knowledge-base/php-security-advisory-december-2026)

Con main y Forge sin deriva se reutiliza el inventario de OM-003. PHP 8.4.28 CLI/FPM con candidato 8.4.29, dos sitios sobre FPM 8.4, worker y scheduler con php8.4. La actualización incluye las extensiones PHP 8.4 instaladas para mantener revisiones coherentes. Node 22.22.3 queda fuera de CVE-2026-143945. El parche no cambia Node, el SHA de WMS, la base ni los permisos. [Diagnóstico previo](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15673801) · [Aviso oficial de Node.js](https://nodejs.org/en/blog/vulnerability/december-2026-json-parse-vulnerability)

| Orden | Responsable | Marcar conforme antes de avanzar |
| --- | --- | --- |
| 1 · Abrir ventana | Jorge e IT, con Almacén | Registrar autorización, operador, suplente, verificador de cada sitio y responsable de parar. Almacén confirma baja actividad y ausencia de trabajos incompatibles. Comprobar que nadie está desplegando ni manteniendo paquetes. |
| 2 · Preparar recuperación | IT | Comprobar acceso de recuperación por el canal corporativo desde una segunda sesión autorizada. Identificar referencia, fecha, cobertura y procedimiento de retorno del resguardo de servidor, paquetes, extensiones y configuración. Verificar que el operador puede usarlo y que la recuperación contempla los datos vigentes de ambos sitios. Una instantánea que sobrescriba datos requiere decisión de recuperación separada. |
| 3 · Registrar base | IT y Administración | Confirmar los dos sitios en Forge y sus comprobaciones esperadas. Registrar release/HTTP, FPM y PHP CLI, paquetes/extensiones en uso, worker y scheduler, cola pendiente/activa/fallida, espacio e inodos y errores recientes. Confirmar procedencia firmada del candidato y coherencia de la rama. Si hay tarea crítica en ejecución o bloqueo de APT, aplazar. |
| 4 · Aplicar en ventana | IT | Usar el mecanismo gestionado de Forge para actualizar la rama PHP 8.4 tras verificar el alcance mostrado y el objetivo 8.4.29. Registrar inicio y salida. Confirmar configuración de FPM antes de devolver tráfico. Si el mecanismo ya recargó FPM y está operativo, evitar recargas redundantes. Recargar ordenadamente sólo el worker PHP persistente cuando pueda terminar su trabajo actual. Inspeccionar qué tipo de scheduler existe y verificar la siguiente ejecución ordinaria. |
| 5 · Verificar y cerrar | IT y Administración | Confirmar CLI/FPM corregidos y activos y PHP/extensiones coherentes. Verificar `/up` 200, login y lectura protegida WMS con los permisos habituales, y salud y lectura esperada del segundo sitio. Verificar nuevo proceso del worker con php8.4 y avance normal de cola, scheduler y logs, sin crear pedidos ni operaciones ficticias en producción. Cotejar SHA y Forge sin cambio. Registrar tiempos, resultados y responsables. |
| 6 · Parar y recuperar | Responsable de guardia | Detener ante candidato inesperado, fallo FPM, caída de un sitio, deterioro de cola o scheduler, error repetido o cinco minutos consecutivos de indisponibilidad. Preservar trabajos y evidencias. Recuperar primero servicio/configuración de PHP con runtime corregido usando el punto acreditado. Si la única recuperación exige volver al runtime afectado, elevar a Dirección y mantener la exposición controlada hasta su decisión. |

**U00 integral · precondiciones independientes.** La última restauración real acreditada es del 11/12. OM-002 acreditó SQL y discos privado/público en una instancia sintética. El destino propuesto es la carpeta corporativa restringida `MAXIMO_WMS_BACKUPS` en Google Drive. Siguen pendientes del expediente:

| Responsable | Evidencia mínima |
| --- | --- |
| Administración y propietario del almacenamiento | Carpeta privada identificada, sin enlaces públicos, grupo mínimo de lectura/escritura confirmado y espacio efectivo para la retención aprobada de 14 diarias, 8 semanales y 6 mensuales. Dimensionar desde metadatos agregados autorizados de BD y ambos discos, con margen para generación y transferencia. Los 37 GiB del filesystem de la aplicación no acreditan esta cuota. |
| Jorge, custodio independiente | Disponibilidad de la clave por canal privado, segunda vía de recuperación operativa y apertura de muestra ficticia cifrada al destinatario aprobado. Registrar resultado y huella pública o referencia interna, sin clave privada ni frase de paso. |
| Administración e IT | Acceso temporal limitado con operador y caducidad aprobados para la extracción real. Acreditar recinto de TRABAJO con almacenamiento cifrado, espacio y aislamiento, sin correo, webhooks ni ruta de escritura hacia producción. Confirmar procedimiento, comprobantes agregados, eliminación controlada y ventana propia. |
| Dirección y Almacén | Autorizar específicamente copia real y ensayo de restauración. Publicación WMS requiere copia actual y restauración integral acreditadas, aceptación aplicable y autorización de promoción. |

No se actualizó PHP ni se inició copia, acceso temporal, pausa, piloto, main o despliegue. [Procedimiento U00 sintético](UBIKA_OM002_U00_TECNICA_HILO4.md) · [Restauración real del 11/12](UBIKA_U00_I04_RESTAURACION_2026-12-11.md)

## Coordinación funcional

Los cinco turnos entregaron sobre la misma base, cada uno en su worktree y MySQL de loopback. Hilo 7 permanece reservado.

| Hilo | Encargo | Rama | Turno | Puerto |
| --- | --- | --- | --- | --- |
| 1 | Excepciones de pedidos/preparación | `codex/ubika-om004-excepciones-pedidos-hilo1` | `01a28a37-1359-7c72-9522-19de42085ae6` | 33771 |
| 2 | Incidencias económicas | `codex/ubika-om004-incidencias-economia-hilo2` | `01a28a37-1499-7700-b6f2-7548085c80aa` | 33772 |
| 4 | P0 y portabilidad por titular | `codex/ubika-om004-tecnica-portabilidad-hilo4` | `01a28a37-11f6-7743-8ef8-9888b4f290af` | 33774 |
| 5 | Bandeja de Almacén/PDA | `codex/ubika-om004-bandeja-almacen-hilo5` | `01a28a37-172c-73d2-9f5c-606a670a2996` | 33775 |
| 6 | Resumen de configuración y seguimiento | `codex/ubika-om004-configuracion-clientes-hilo6` | `01a28a37-15e7-7763-8584-cd0cdf65e070` | 33776 |

Operación y Almacén reutilizan los estados nativos y el identificador de tarea con URL autorizada. Las bandejas son de lectura. Administración conserva las puertas nativas y los perfiles tradicionales. Economía separa estimación de importes acreditados. Portabilidad sintética usa ámbitos de titular y no comparte datos de terceros. El Maestro conserva rutas y navegación, prepara la validación conjunta y mantiene los estados de las 91 tareas.

## Noveno corte · entregas integradas

Los cinco deltas son ancestros de `0fdedb32bb004b509d054bc47e1c51e92434344c`, SHA del árbol de aplicación probado. El commit de cierre consolida la evidencia y la continuidad. Motor GPT-6.2 Sol, razonamiento alto, verificados en los metadatos de Codex.

| Hilo | Resultado y evidencia de su propietario |
| --- | --- |
| 1 | Preparación guiada → Excepciones, con filtros por cliente, nave y tipo. Distingue faltantes sin conciliar, bloqueos y pasos físicos sin asignación, entradas por vincular y matrículas ambiguas con evidencia persistida. Enlaces al pedido, tarea, Inventario y Procesos. SQLite y MySQL 35/986 por motor. [Entrega fcf2cda](https://github.com/maximoslu/WMS_LARAVEL/blob/fcf2cda74c8552f8b929ae99dc9e829b857a4db8/docs/research/UBIKA_OM004_EXCEPCIONES_HILO1.md) |
| 2 | Preliquidación → Incidencias, con tarifas o mediciones pendientes y servicios por revisar. Filtra por cliente, mes y tipo, enlaza orígenes autorizados y exporta el CSV filtrado. Las estimaciones conservan su circuito separado. SQLite y MySQL 5/160 por motor. [Entrega fd26af7](https://github.com/maximoslu/WMS_LARAVEL/blob/fd26af73297725dec78d269021df1a0c01907d14/docs/research/UBIKA_OM004_ECONOMIA_HILO2.md) |
| 4 | Checklist independiente de P0 y arnés U15.3 de portabilidad por titular. ZIP con manifiesto y SHA-256, aislamiento de terceros, rechazo de documentos alterados y restauración en recinto sintético de 24 unidades, 9 reservadas, lote, matrícula, serie y cuatro documentos. SQLite 7/47 y MySQL 7/40 en Hilo 4. Quedan la entrega real, custodia y alcance comercial. [Entrega 543b813](https://github.com/maximoslu/WMS_LARAVEL/blob/543b813c95a8bfd64adbe3abd65f0a354c1c3a7a/docs/research/UBIKA_OM004_TECNICA_PORTABILIDAD_HILO4.md) |
| 5 | Panel de turno con pendientes y excepciones, filtro por nave, orden nativo y retorno con filtros y página. PDA con excepciones de su sesión, regreso al filtro y foco y descarte de respuestas obsoletas. SQLite y MySQL 48/1.399 por motor, Node 46 y Vite 89 en el hilo. [Entrega 6b89941](https://github.com/maximoslu/WMS_LARAVEL/blob/6b8994136d684d216833c369760e8224fc823b51/docs/research/UBIKA_OM004_BANDEJA_ALMACEN_HILO5.md) |
| 6 | Vista previa al crear o editar cliente, con modalidad, rotación, dependencias y aviso de incompatibilidad. Seguimiento del titular con pedidos activos y hasta tres expediciones de pedidos propios mediante rutas nativas. SQLite y MySQL 29/625 por motor. Chrome Administración/Trabajo comprobó escritorio, móvil, aviso dinámico y apertura del pedido. [Entrega cc41f35](https://github.com/maximoslu/WMS_LARAVEL/blob/cc41f35771784059c334f6b61a64fd944e7cee93/docs/research/UBIKA_OM004_CONFIGURACION_CLIENTES_HILO6.md) |

Desde `/laboratorio/recorrido`, Administración puede abrir Excepciones de preparación, Incidencias de preliquidación, Configuración logística de cliente y las dos colas del turno. Se conserva la autorización del laboratorio. El foco de navegación verifica los cinco enlaces y respuestas 200 con Administración, 403 para el cliente y 404 con el laboratorio desactivado. Los enlaces de portal se mantienen bajo la sesión titular autorizada. [Ficha de cliente en Chrome](evidencias/om004-clientes-hilo6/ficha-escritorio.jpg) · [Seguimiento en Chrome móvil](evidencias/om004-clientes-hilo6/seguimiento-movil.jpg)

El cruce automático de `routes/web.php` conservó ambos bloques y sus roles, sin conflictos manuales. Hilo 7 permaneció reservado. Las pruebas visuales propias de los hilos acreditan Clientes/Portal. Preparación, Economía y Almacén cuentan con comprobaciones conjuntas HTTP/HTML y focos del propietario. La homologación física, el piloto, U00 real y la publicación WMS siguen pendientes.

## Verificación conjunta y relevo

- Laravel SQLite en cuatro bloques sin solape. **1.364 casos y 13.548 aserciones**, con cero fallos y una omisión prevista del contrato aislado de faltantes cuando ya está instalada la tabla integrada.
- MySQL 8.4.13 propio en loopback. **53 pruebas y 1.276 aserciones**, con cero fallos u omisiones. Incluyó las tres bandejas, navegación, perfiles, portal, Delivery, circuitos habituales y cross-docking. En el preflight faltaba el manifiesto de Vite en este worktree nuevo. Se compiló la aplicación y se ejecutó el foco final sobre el árbol integrado.
- Portabilidad U15.3 fuera de la configuración habitual de PHPUnit. Repetición propia en SQLite **7/47**. MySQL aislado **7/40** acreditado por Hilo 4 en el recinto previsto por el arnés.
- Node **46/46**, Vite **89 módulos**, Pint en **18 archivos PHP** y diff completo conformes. Las capturas son de Chrome con los datos ficticios del Hilo 6. El Maestro cotejó las capturas y verificó navegación, roles y HTTP en el corte conjunto.
- **Cero migraciones OM-004**. Se conservan las **38** del corte anterior respecto de main. No se modificaron los motores de stock y reservas, la excepción temporal de TI-AUTOMOTIVE ni la activación de perfiles. MySQL propio detenido. Worktree aislado. Los resultados desglosados y bases sintéticas permanecen en TRABAJO. El principal mantiene `39d4212`, seis cambios versionados y 3.865 archivos ajenos sin seguimiento. CASA no es accesible para cotejo.

**Decisión P0.** Franja 20:30–21:15 Madrid reservada con autorización condicional de Jorge, quien reiteró que deben verificarse los tres requisitos. Almacén debe confirmar baja actividad y ausencia de trabajos incompatibles. IT debe identificar al operador, acreditar el acceso de recuperación y aportar un resguardo restaurable para ambos sitios. La intervención permanece sin ejecutar. U00 real y promoción WMS siguen **NO-GO** hasta su autorización y acreditación independiente. No hubo respaldo, pausa, reinicio, cambios de paquetes, main ni despliegue. Los pendientes físicos, la aceptación de Almacén y la homologación externa siguen abiertos.

**Primer paso en CASA.** Aplicar DEC-001, cotejar carpeta, origin, rama, HEAD, ajenos, GitHub y Forge. Recuperar la punta publicada de `codex/ubika-om004-corte9-hilo-maestro` en worktree independiente. Mantener DEC-002 de continuidad y DEC-003 de evidencia. Usar este expediente, el maestro vigente y las referencias P0. Dirección conserva la decisión en la ventana PHP. La siguiente acción de Almacén e IT es acreditar los tres controles antes de abrirla.

## Matriz de las 91 tareas

**29 cerradas formalmente (31,87 %), 47 construidas y validadas en laboratorio (51,65 %), 14 parciales (15,38 %) y 1 pendiente (1,10 %)**. La integración es un indicador independiente de **90/91 (98,90 %)**, incluidos los 14 tramos parciales. Las nuevas pantallas y el arnés de portabilidad mejoran el corte. Los criterios originales abiertos conservan su estado, incluido el tramo de U15.3 que exige recuperación real.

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
