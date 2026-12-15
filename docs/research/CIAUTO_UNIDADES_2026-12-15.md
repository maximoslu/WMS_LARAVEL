# CIAUTO-UNIDADES · Gestión de mercancía por unidades

## Control 1 · 15/12/2026 13:31 Madrid · Administración / TRABAJO

Rama de desarrollo `codex/ciauto-unidades` desde `d8c1c621c73b5d589964068957715fab6b6ecf73`. Forge muestra el despliegue [85767625](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85767625) finalizado en ese SHA. La carpeta principal de TRABAJO sigue en `39d4212`, con seis archivos modificados y archivos sin seguimiento preservados. U04.1 permanece publicada en su propia rama en `acdda6e`. CASA no se puede inspeccionar desde TRABAJO. Avance formal Ubika 20/91 según su último relevo.

Autorizado desplegar y convertir únicamente referencias P de CiAuto. Pendientes identificación por ID, diagnóstico, implementación, pruebas aisladas, copia, conciliación y validación. PHP tiene PDO SQLite y MySQL. Aún no hay resultados de pruebas de esta intervención. Saldo no visible.

DEC-001. Identifica CASA o TRABAJO, revisa AGENTS.md, memoria y relevo. Comprueba carpeta, estado, rama, HEAD, remoto y SHA activo en Forge. Preserva todos los cambios previos y U04.1. Continúa en `codex/ciauto-unidades` sobre el main vigente.

DEC-002. Guarda y publica controles y trabajo parcial solo en desarrollo. Actualiza informe, registro, memoria y resumen compartido. Prepara relevo al 20 %, detén el desarrollo al 10 % y entrega el informe al 5 % si el saldo está visible. Primera acción: verificar aislamiento de pruebas y trazar dependencias entre cantidades, ocupación, matrículas, reservas y documentos antes de editar reglas. No iniciar U04.1.

## Control 2 · 15/12/2026 13:38 12a15ri15 · Administración / TRABAJO

Primer bloque en desarrollo desde el control publicado 225dff9. Migración aditiva, configuración administrativa de cliente, excepciones de artículo y diagnóstico de solo lectura con huella. La aplicación conserva cantidades, ocupación e historial durante la simulación. Todavía faltan operativa integral y ejecución transaccional. En Forge, la búsqueda por nombre y código devolvió como única coincidencia TI AUTOMOTIVE, código TIAUTO, ID 4. La consulta de identidad es 15494650. La identificación como CiAuto requiere cotejo explícito antes de cualquier cambio si la denominación sigue siendo ambigua. El diagnóstico agregado corregido 15494718 aún no ha mostrado salida en Forge.

Entorno independiente verificado. PHP con PDO SQLite y MySQL, dependencias instaladas desde los ficheros de bloqueo y MySQL 8.4.13 disponible solo en 127.0.0.1:33317, contenedor maximo-ciauto-mysql y base ficticia wms_ciauto_test. El worktree carece de .env real. Se preparó un bootstrap local que migra de forma aditiva mediante migrate. Primera acción exacta: ejecutar las pruebas de configuración y diagnóstico, y revisar la semántica de líneas de pedido y asignaciones antes de cambiar producción. No se modificaron datos de producción.

## Control 3 · 15/12/2026 13:46 12a15ri15 · Administración / TRABAJO

El recuento productivo base está en Forge 15494833. Mantener el detalle de inventario y los datos de negocio en Forge. En el laboratorio se validaron configuración, permisos, auditoría, simulación y una entrada sin ocupación ficticia con 4 pruebas y 38 aserciones en SQLite y MySQL 8.4.13. Vite inicial compiló 69 módulos. Se corrigió la prueba que heredaba picos aleatorios del factory. Se incorporaron variantes de pedido por unidades, preparación parcial y conversión con copia privada, huella y auditoría. Estas últimas adiciones tienen pruebas escritas pendientes de ejecución. La primera pasada de preparación llegó a la aplicación de stock y detectó una importación PHP ausente que ya se corrigió.

Primera acción exacta. Ejecutar regresiones focalizadas en los dos motores con el bootstrap de prueba aditivo, corregir cualquier defecto y ejecutar la suite y el build finales. Revisar importadores, reubicaciones, ocupación, facturación, flujo visual y operaciones abiertas. En Forge solo se han hecho lecturas. El corte y la conversión siguen pendientes.

## Control 4 · 15/12/2026 13:50 12a15ri15 · Administración / TRABAJO

Jorge confirmó que CiAuto es TI AUTOMOTIVE (TIAUTO, ID interno 4). Ya pasan 6 pruebas y 67 aserciones en cada motor, con cobertura de entrada, preparación, conversión, copia, discrepancia, exclusiones y reintento. Se ajustaron importación, conteo operativo de ocupación y reparto de unidades sueltas. Se publica antes de lanzar la suite. Primera acción exacta: ejecutar las regresiones, comprobar el laboratorio visual y conciliar operaciones abiertas y partidas ambiguas mediante Forge. Mantener el avance formal de Ubika y U04.1 separados. Sin escrituras productivas.

## Control 5 · 15/12/2026 14:01 12a15ri15 · Administración / TRABAJO

Suite SQLite 1.122 / 8.096 superada en ejecución aislada. El bloque focalizado posterior sobre el código final pasó 9 / 99, incluida importación con capacidad variable y discrepancias, conservación de pedido y reserva, reversión ante un fallo simulado y reintento. El ensayo concurrente MySQL ejecutó dos instancias con un único registro de conversión y saldo y ocupación idénticos. Vite compiló 69 módulos. Revisión de navegador en ficha de cliente, edición de artículo y selección del artículo en Entradas.

La primera suite lanzada en paralelo compartía el directorio de pruebas de documentos. La repetición aislada resolvió los fallos DECA. La regresión MySQL inicial incluyó incompatibilidades de tipos devueltos en pruebas de facturación y una descripción de prueba demasiado larga. Se reprodujeron en la base d8c1c62. Se corrigió la regresión visual de texto de la reubicación y se verificó con 42 pruebas y 377 comprobaciones en SQLite.

Forge 15494833 identifica el saldo de partida y 15494928 comprueba que no hay reservas ni matrículas activas, ni líneas de pedido, entrada o salida abiertas en el alcance examinado. Consultar el detalle productivo en Forge. Primera acción exacta: ejecutar la regresión final MySQL y el build sobre esta rama, revisar el diff y verificar copia y recuperación antes de la ventana controlada. Si el resto de criterios pasa, integrar exclusivamente esta rama y supervisar Forge. Sin escrituras productivas.

## Control 6 · 15/12/2026 14:05 12a15ri15 · Administración / TRABAJO

Suite de release SQLite 1.123 / 8.108. Regresión MySQL 8.4.13 295 / 2.262. La regresión MySQL omitió dos casos heredados incompatibles con ese motor: el fixture con descripción fuera de la columna y el ensayo que crea un trigger con sintaxis exclusiva de SQLite. La suite SQLite incluyó ambos. Tras ajustar atribución de auditoría a la ejecución autenticada de Forge, pasaron 9 / 102 en cada motor. Vite 69 módulos y revisión visual en el laboratorio. Conversión concurrente MySQL y reintento con una auditoría, cantidades y ocupación iguales.

Copia predespliegue verificada en Forge mediante 15495671 y 15495706. El gzip reside en almacenamiento privado, con acceso solo a Forge. Se comprobó la lectura, el cliente y el alcance. Las cifras productivas y la huella de la copia se conservan en Forge. Primera acción exacta: verificar que main sigue en d8c1c62, integrar la rama de CiAuto y cotejar el SHA activo, las dos migraciones y la simulación. Ejecutar solo en ventana breve con mantenimiento reversible y huella actual. Usar referencia de auditoría Forge en vez de atribuir la operación a una cuenta web de otra persona.

## Control 7 · 15/12/2026 14:08 12a15ri15 · Administración / TRABAJO

Revisión de los importadores específicos de TI Auto. El Excel de entradas conserva las capacidades y cantidades físicas informadas por el documento. El Word de salidas ahora crea líneas por unidades en las referencias configuradas y habilita la elección de partida por lote y ubicación. Los albaranes y PDF de preparación muestran las unidades sin etiquetarlas como pico. Se comprobó el recorrido focalizado en SQLite. El resto de referencias conserva el comportamiento histórico. Primera acción exacta: ejecutar las pruebas de la nueva revisión y cotejar la rama y Forge antes de integrar la intervención.

## Control 8 · 15/12/2026 14:14 12a15ri15 · Administración / TRABAJO

Main y SHA activo 45ff3c1b85bcbfd51014aaf2c9ad1d75954ea7db. Forge 85846818 terminó y activó el mismo SHA. Las dos migraciones aparecen ejecutadas en el lote 60. /up y /login HTTP 200. Suite general SQLite 1.124 / 8.121, MySQL 306 / 2.344, regresión visual posterior 89 / 765 y Vite 69 módulos.

La simulación de solo lectura 15496168 acredita las partidas compatibles y detecta composición contradictoria en parte del alcance. Aplicar solo al subconjunto conciliado. Se aíslan los artículos con alguna partida contradictoria para conservar una sola modalidad por referencia. La copia privada previa está verificada y la conversión conserva una copia del plan exacto. Primera acción exacta: cotejar el desglose productivo, activar mantenimiento solo durante la operación, ejecutar con huella de simulación y verificar salud, saldos y exclusiones tras salir del mantenimiento. No repetir el despliegue. U04.1 permanece en acdda6e.

## Control 9 · 15/12/2026 14:19 12a15ri15 · Administración / TRABAJO

Cierre técnico de la parte conciliada. Main y Forge en 45ff3c1b85bcbfd51014aaf2c9ad1d75954ea7db. Forge [85846818](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85846818), migraciones lote 60 y salud y acceso HTTP 200 al salir de mantenimiento. U04.1 permanece publicada en acdda6e. Sin cambios en la carpeta principal de TRABAJO.

La [simulación 15496168](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15496168) y la [conversión 15496314](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15496314) documentan el alcance, el saldo, la ocupación, las operaciones abiertas, las partidas excluidas, la huella de la copia y la coincidencia del catálogo y stock fuera del alcance. La conversión terminó con variación física cero. Quedaron en operativa histórica las referencias que contienen al menos una partida con saldo negativo. La copia previa se verificó en 15495706. La huella de la copia transaccional se cotejó en 15496487. La verificación productiva posterior confirmó una variante disponible por unidad y resolvió una solicitud de una unidad con cero errores, en solo lectura.

Validación técnica de Administración: ficha, permisos, auditoría y excepciones. Validación técnica de Almacén: entrada, búsqueda, preparación, expedición parcial y reubicación con datos ficticios. La comprobación de catálogo real se ejecutó en solo lectura. Queda la aceptación funcional con una operación real por los responsables.

## Registro de incidencias y mejoras

**CIAUTO-UNIDADES** · Prioritaria · Administración y Almacén. Mejora implantada en producción para el alcance conciliado. Incidencia pendiente: partidas con saldo negativo en referencias P. Se conservó su operativa histórica por referencia completa. Almacén y Administración deben conciliar dichas partidas contra su documentación y saldo lógico antes de una nueva simulación. Evidencia y detalle restringidos a Forge. Sin cambios en el cómputo de las 91 tareas Ubika.

## Prompt de continuidad

DEC-001. Identifica CASA o TRABAJO y el origen del worktree. Lee AGENTS.md, memoria y relevo. Comprueba carpeta, estado, rama, HEAD, remoto y SHA activo en Forge. Mantén los cambios previos de TRABAJO y U04.1 en su rama.

DEC-002. Publica el punto de control en la rama de desarrollo y actualiza informe, registro, memoria y resumen compartido. Prepara relevo al 20 %, detén desarrollo al 10 % y entrega el informe al 5 % cuando el saldo esté visible. Conserva cualquier cambio ajeno y las pruebas ya acreditadas.

Primera acción exacta. Consultar el control 9 y el comando 15496314. Conciliar las referencias P excluidas con Almacén y dejar constancia de la primera operación real por unidades. No repetir la conversión ya aplicada ni activar automáticamente U04.1. Si existe un nuevo encargo de Dirección, partir del main desplegado y repasar el relevo de acdda6e.

## Control 10 · Administración / TRABAJO

Segunda intervención autorizada. Main y Forge cotejados en 45ff3c1. Rama codex/ciauto-negativo aislada. Primera acción: conservar los déficits y reutilizar el registro existente de salida.

## Control 11 · TRABAJO

Excepción temporal y conversión aditiva terminadas en desarrollo. SQLite focalizado 3 / 36. Primera acción: ejecutar suite general, MySQL, concurrencia y Vite, y cotejar la simulación antes de convertir. Producción sin cambios.

## Control 12 · 15/12/2026 14:30 Madrid · Administración / TRABAJO

Rama de desarrollo e9532dd. MySQL 8.4 aislado pasó 106 pruebas y 865 aserciones. Se excluyó el caso heredado cuya descripción excede la columna MySQL y que sí ejecuta SQLite. Dos procesos de salida concurrentes y un reintento sobre el mismo stock ficticio dejaron saldo -3 con delta -8. Vite compiló 69 módulos. Suite general SQLite en curso tras preparar el manifiesto. Main y Forge siguen en 45ff3c1 / 85846818. Primera acción exacta: verificar el resultado SQLite, publicar y cotejar el despliegue. Simular con --include-deficits y ejecutar con la huella en mantenimiento breve. Mantener todos los negativos y conciliar ocupación y exclusiones.

## Control 13 · 15/12/2026 14:38 Madrid · Administración / TRABAJO

Cierre técnico completo. GitHub main 336a5b8 y Forge [85849208](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85849208) activos. La migración del permiso se aplicó. La [auditoría 15497198](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15497198) acredita la conversión de las 17 referencias pendientes y 85 partidas, incluidas las 49 negativas. Se conservaron -10.683 unidades de déficit. El saldo neto P se mantuvo en 128.934 unidades, con ocupación de 2.760 palés. Ajustes de regularización 0. La copia privada fue cotejada, el stock y el catálogo fuera de alcance conservaron su huella y /up y /login devolvieron HTTP 200.

La [comprobación 15497225](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15497225) verificó una petición productiva de una unidad con déficit en solo lectura, sin crear una salida. SQLite 1.127 / 8.157, MySQL 106 / 865, ensayo MySQL de dos salidas concurrentes con reintento y Vite 69 módulos. Se excluyó en MySQL la prueba heredada de descripción demasiado larga, ejecutada en SQLite. U04.1 permanece en acdda6e. Sin cambios en la carpeta principal de TRABAJO.

DEC-001. Identifica el equipo y conserva los cambios previos. Comprueba carpeta, rama, HEAD, referencias remotas y Forge. Lee este cierre y el resumen compartido.
DEC-002. Publica el punto de avance y actualiza informe, registro y memoria. No repitas la conversión acreditada ni inicies U04.1 sin encargo.
Primera acción para CASA o TRABAJO: cotejar el SHA activo y conservar la excepción hasta terminar el inventario físico. Administración puede desmarcar «Permitir salidas por unidades con déficit» en la ficha de TIAUTO. Queda para Almacén documentar la primera salida real y la futura conciliación física.

## Control 14 · Pedidos por unidades · Administración / TRABAJO

Main 336a5b8 y Forge 85849208 cotejados. Rama aislada codex/ciauto-pedidos. Primera acción: separar demanda de pedido y asignación de preparación, conservando el flujo de palés.

## Control 15 · Pedidos por unidades · TRABAJO

PMBE0004ABF73 se guarda en una línea de 1.800 unidades desde el portal y se edita en Administración. Preparación ficticia de dos lotes y expedición parcial verificadas. Primera acción: ejecutar regresiones, build y revisión visual, y desplegar solo si pasan.

## Control 16 · 15/12/2026 16:09 Madrid · Administración / TRABAJO

Validación de pedidos por unidades finalizada en el worktree ciauto-pedidos. SQLite general 1.128 pruebas y 8.197 aserciones. MySQL 8.4 aislado 170 pruebas y 1.364 aserciones. El caso heredado cuya descripción excede la columna MySQL se ejecutó en SQLite. Vite compiló 69 módulos. En el portal local, PMBE0004ABF73 con dos partidas mostró una opción, admitió 1.800 unidades en una línea, guardó una edición a 1.750 y reabrió el borrador corregido a 1.800. La prueba automatizada cubrió Administración, portal, permisos y preparación parcial de 1.100 unidades de dos lotes. Se guardaron dos capturas del entorno ficticio.
Primera acción pendiente: integrar en main si sigue en 336a5b8, cotejar el despliegue Forge y verificar buscador y validación en producción en solo lectura.

## Control 17 · 15/12/2026 16:12 Madrid · Administración / TRABAJO

Entrega de pedidos por unidades desplegada y verificada. GitHub [8366d3d](https://github.com/maximoslu/WMS_LARAVEL/commit/8366d3d5948435f08fcb3232efc9544983de26a1) en main. Forge [85861059](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85861059) figura Desplegado, con 69 módulos de Vite y sin migraciones pendientes. /up y /login HTTP 200 después de activar la release.

La [comprobación productiva 15501003](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15501003) ejecutó una transacción MySQL de solo lectura y verificó PMBE0004ABF73: una opción, modalidad por unidades, excepción de TIAUTO activa y una línea válida de 1.800 unidades sin partida, lote ni errores. Los pedidos ficticios y la preparación parcial se probaron en bases locales aisladas. Sin pedidos ficticios en producción ni cambios en existencias o históricos.

Suite SQLite 1.128 / 8.197, focalizada final 80 / 652, MySQL 8.4 aislado 170 / 1.364 y Vite 69 módulos. La prueba heredada con una descripción demasiado larga se ejecutó en SQLite. El navegador confirmó la legibilidad del desplegable y el guardado y reapertura de una sola línea en el portal. Capturas locales ciauto-buscador.jpg y ciauto-pedido.jpg en el directorio de visualizaciones de esta conversación.

DEC-001. Cotejar equipo, carpeta, cambios pendientes, rama, HEAD, main y Forge. TRABAJO principal sigue en 39d4212 con sus cambios previos. U04.1 permanece en acdda6e.
DEC-002. Continuidad publicada en codex/ciauto-pedidos, informe CiAuto, SESSION_LOG.md, memoria y resumen compartido. Primera acción para CASA o TRABAJO: consultar esta evidencia antes del primer pedido real por unidades que tramiten Administración o el cliente, y mantener el seguimiento del inventario físico y del permiso de déficit. La corrección técnica está cerrada.

## Control 18 · 15/12/2026 16:24 Madrid · Administración / TRABAJO

Ajuste final de ergonomía en main c7d2319. El diff de producción contiene el JavaScript, CSS y Blade del formulario compartido. Se comprobó creación y edición desde el portal y Administración, selección por ratón y Enter, valor inicial seleccionado, escritura directa de 1800, adición con Enter sin enviar el pedido y retorno del foco. El mensaje de búsqueda no queda visible tras una selección válida. Capturas locales de escritorio y edición a 390 px con datos ficticios. Suite general SQLite 1.128 / 8.197, focalizada 80 / 652 y Vite 69 módulos.

Forge 85862990 inició el despliegue. Primera acción exacta: verificar activación, comprobar /up y /login y cotejar el JavaScript servido frente al generado por Forge. TRABAJO principal 39d4212 con sus pendientes preservados. U04.1 permanece en acdda6e.

## Control 19 · 15/12/2026 16:26 Madrid · Cierre de ergonomía de pedidos

GitHub [c7d2319](https://github.com/maximoslu/WMS_LARAVEL/commit/c7d2319e7be8da724a2106899c25ce451399df67) activo en main. Forge [85862990](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85862990) Desplegado, 69 módulos y ninguna migración pendiente. /up HTTP 200. /login carga app-C3uSKK5i.js, cuyo SHA-256 coincide con el build local. El JS y CSS de la release devuelven HTTP 200. El flujo interactivo se verificó en el entorno local con datos ficticios. Capturas ciauto-final-escritorio.jpg y ciauto-final-movil.jpg en las visualizaciones de esta conversación.

DEC-001. Antes de trabajar, identificar el equipo y cotejar carpeta, rama, HEAD, main y Forge. Preservar el directorio principal de TRABAJO en 39d4212 con sus pendientes.
DEC-002. Continuidad publicada en codex/ciauto-ergonomia, informe, memoria, registro y resumen compartido. Primera acción para CASA o TRABAJO: cotejar esta release cuando se revise el próximo pedido real. La corrección está cerrada y U04.1 permanece en acdda6e.
