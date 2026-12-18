# MAXIMO WMS · Cuarto corte y preparación de publicación

**18 de diciembre de 2026 · Administración · TRABAJO · Hilo 3**

La rama de integración parte de `b8a2384f51a9dba3495f3a8f097be54cd4f66ef4`. Reúne facturación y ajustes, portal con comprador y tienda, integraciones simuladas, oleadas, reposición y almacén visual. La promoción a producción queda condicionada al expediente de respaldo y a una autorización específica.

| Entrega | SHA cotejado en GitHub | Criterio de cruce |
|---|---|---|
| U09 | `7679c6bc56ebc117ff172f80a6e44341b7a89048` | Merge sobre el código del tercer corte y conservación del cierre documental |
| U10 | `1059bd762401b497243c158816a684261f917261` | Ancestro exacto de U08. Sus cambios se incorporan a través de ese historial |
| U08 | `0313156bcfd636c5bbf7e419e97035f23ecbdef9` | Contiene U10 y el código/presentación de U09 hasta `5c867b8`. Se conserva también el cierre U09 |
| U11 | `1bdeca31430036004b4cda31d33a400b62e6685e` | Delta sobre el tercer corte |
| U12 | `614d5e1a99c75069eb3d2dda3785db38836e22f2` | Historial compartido desde el segundo corte y delta visual independiente |
| Perfil logístico | `8b55c555e8cc27ccb3efa84dbe9497312c8ef6f9` | Delta de Hilo 6 sobre el corte 3. Dos columnas JSON nulas, sin migración masiva |

Se conservó la regresión pedido API → expedición → preliquidación → devolución del tercer corte, junto con los contratos nuevos de comprador, tienda y transportista simulado. Los conflictos afectaron importaciones y rutas, calendario de comandos, enlaces del portal y registros de continuidad. Se preservaron las rutas y el calendario de ambos recorridos.

## Compatibilidad antes de activar

Los perfiles siguientes son pistas de ensayo con datos ficticios. El perfil Delivery representa el circuito histórico con destino de entrega y albarán. Administración y Almacén deben confirmar su correspondencia con los requisitos contractuales reales de Delivery y de los demás clientes antes de autorizar un piloto.

| Perfil | Ejercicio del circuito existente | Confirmación comercial pendiente |
|---|---|---|
| Unidades | Unidades sueltas con saldo y ocupación separados | Unidad base, redondeo, reglas de conversión y excepciones vigentes |
| Unidades y lotes | Lote identificado y expedición en unidades | Trazabilidad/fecha obligatoria y FIFO/FEFO autorizado por cliente y artículo |
| Ubicaciones | Partida en calle de una nave, acceso y saldo tras expedición | Ámbito por nave, ubicación de origen y restricciones acreditadas |
| Huecos | Hueco con código, nave y ocupación física preservados | Catálogo, capacidad real y si existe obligación de escaneo |
| Palés completos | Línea por palé completo y descuento de sus unidades | Composición real, equivalencia de transporte y etiquetado |
| Palés, picos y unidades | Un pedido con esas tres líneas, asignaciones y saldo independiente por artículo | Reglas de coexistencia, picos permitidos y unidades residuales |
| Delivery | Pedido, preparación, expedición y albarán con destino de reparto | Dirección, proveedor, ventanas, comprobante, incidencias y eventos autorizados |

Las variantes de lote, calle y hueco son dimensiones de operación. Los tres modos comerciales existentes son palés, unidades y unidades con palés. El perfil central debe leer esos valores y sus excepciones, así como la nave, la preparación y los permisos vigentes. Toda divergencia observada entre el catálogo y lo que valida Almacén requiere revisión antes de editar el perfil. El lector central de Hilo 6 conserva las fuentes y prevalencias actuales. Una regla nula mantiene el circuito histórico y una capacidad nula remite al control nativo del módulo. La autorización de palés se registra por línea, con matrícula, motivo, actor y versión. No impone cambios en otras pantallas ni concede permisos automáticamente. [Contrato del perfil](PERFIL_LOGISTICO_CLIENTE_HILO6.md).

### Activación de módulos

| Módulo | Estado tras actualización | Cómo delimitar una futura activación |
|---|---|---|
| Pedido, reserva, preparación habitual, expedición, albarán y stock | Circuito existente y autorizaciones actuales | Validar la matriz antes de desplegar y volver a verificar en lectura después |
| Recepción/ubicación guiada, picking, oleadas y reposición | Banderas de laboratorio apagadas por defecto | Cliente y nave acreditados, operadores asignados, reglas físicas y aceptación del flujo |
| Packing avanzado/manifiestos | Usos avanzados según permisos y perímetro aplicable, sin configuración masiva | Activar voluntariamente el ámbito validado y verificar el circuito histórico de los demás clientes |
| Facturación U09 | Preparación interna explícita. Facturación de portal apagada por defecto | Primero revisión de tarifas y preliquidación, después permiso por cliente y documento compartido |
| Comprador, tienda, ERP y transportista U10 | Laboratorio explícito, permisos de conexión y ámbito por operación | Contrato e identidad acreditados, ensayo externo y permiso específico del cliente |
| Almacén visual U12 | Consulta interna por rol y nave. Plano sujeto a acreditación | Medir una nave y registrar geometría revisada. La edición escribe la revisión del plano |

Secuencia propuesta. Primero instalar con las opciones operativas avanzadas apagadas y cotejar clientes, permisos y colas. Después validar en modo de lectura el perfil vigente con cada cliente y nave pilotos. Habilitar un módulo y un ámbito cada vez con autorización de Dirección, Administración y Almacén. Durante el piloto medir exactitud de saldo, reservas, incidencias, disponibilidad y tiempo de ciclo. Si falla el cotejo, detener la ampliación, cerrar la admisión en ese ámbito y conciliar operaciones en curso antes de retirar una opción.

## Inventario, recuperación y condiciones de promoción

El inventario teórico de migraciones pendientes se calcula contra el árbol de `main` `5f85a0ad1ca80e5fb593cde2ab474a3879406e50`: **30 archivos**. De ellos, 9 son nuevos frente al tercer corte. Un mismo prefijo horario no identifica por sí solo una migración. Laravel usa el nombre completo. [Inventario exacto](UBIKA_CORTE4_MIGRACIONES.md)

Para una publicación autorizada, fijar los SHA nuevo y anterior, verificar el estado real de migraciones desde el mecanismo permitido, el espacio y los procesos, aprobar una ventana exclusiva y contrastar el inventario antes de ejecutar. Exigir restauración verificada de una copia reciente. Preparar con las banderas avanzadas desactivadas, cotejar el plan de migración, mantener la comprobación de salud y usar el mecanismo habitual de Forge. Registrar migraciones, SHA activo, salud, logs, cola y scheduler. Validar acceso habitual y ámbitos de clientes en solo lectura.

Abortar ante divergencia inesperada de SHA o esquema, inventario distinto del acreditado, permisos alterados, incompatibilidad de lectura o aumento sostenido de errores. Si la versión anterior es compatible con el esquema aplicado, volver a la release anterior conservando las adiciones y suspender las operaciones nuevas afectadas hasta conciliación. Si hay escrituras nuevas, preservar los datos, el historial y el punto de fallo. Una restauración integral requiere autorización separada y evaluación de las operaciones posteriores al respaldo. No ejecutar el `down` productivo para recuperar código. Las reversiones de facturación pueden detenerse al detectar documentos, tareas, publicaciones o ajustes.

### Respaldo U00

La última restauración acreditada corresponde al 11/12/2026. La política aprobada exige respaldo diario cifrado, retención de 14 diarias, 8 semanales y 6 mensuales y ensayo mensual. El laboratorio sintético demuestra compatibilidad del esquema. La acreditación de una copia reciente de producción y su restauración sigue pendiente.

1. Confirmar fecha y franja con Dirección y Almacén, operador de Administración y acceso mínimo temporal autorizado. Medir carga, espacio y capacidad de drenar los escritores y confirmar el límite de pausa antes de iniciar.
2. Acreditar carpeta corporativa privada `MAXIMO_WMS_BACKUPS` fuera del VPS, capacidad para la política de retención y permisos efectivos. Jorge debe verificar por canal privado que recupera la clave del destinatario autorizado en un segundo dispositivo.
3. Autorizar el recinto aislado de restauración y su custodia, con cifrado, red saliente bloqueada, base nueva, correo e integraciones anulados y sin trabajadores de producción. Si TRABAJO se usa para la restauración, acreditar estas condiciones antes de trasladar datos.
4. Ejecutar U00 durante la ventana concedida y verificar manifiesto, SHA-256, cobertura de base y adjuntos, versión y configuración recuperables, arranque y lecturas autorizadas. Presentar resultados agregados, tiempos y referencia no sensible a Dirección.

### Forge en solo lectura

Forge muestra `85939083` como último `Deployed` de `main` y lo enlaza al SHA `5f85a0ad1ca80e5fb593cde2ab474a3879406e50`. El aviso de comando personalizado tiene retorno de túnel 255 y un error de PHP que intenta resolver `IlluminateContractsConsoleKernel` en un comando en línea. El mensaje es compatible con pérdida de barras al interpretar el nombre cualificado. El log muestra que PHP llegó al release y emitió el SHA. Este aviso no acredita un fallo del despliegue ni justifica cambiar claves SSH. Para una futura verificación autorizada, usar un comando Artisan soportado y verificarlo primero en el laboratorio. [Detalle del despliegue](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85939083)

## Avance y relevo

El [maestro](../../MAXIMO_WMS_Plan_Ubika_2026-12-12.md) registra las 91 tareas individualmente. Se preservan **29 cierres formales**, con **32 validadas en laboratorio**, **11 parciales** y **19 pendientes**. Las 72 integradas incluyen once tramos parciales.

**DEC-001.** Desde CASA o TRABAJO, identifica la carpeta y el remoto, conserva ajenos y coteja SHA, Forge y los pendientes. **DEC-002.** Recupera el SHA publicado del cuarto corte en un worktree limpio con los expedientes, pruebas y capturas. **DEC-003.** Mantén la aceptación física y el respaldo como condiciones de publicación. La siguiente acción desde CASA es reproducir la regresión de su perfil autorizado con datos ficticios mientras Administración confirma acceso, destino, custodia, recinto y ventana U00.


## Evidencia del corte conjunto

El foco de compatibilidad combina siete perfiles históricos y el contrato de autorización de Hilo 6, **12 pruebas y 236 aserciones en SQLite y MySQL por motor**. Para Delivery, la prueba del perfil autorizado conserva 9.000 unidades solicitadas y expide 10.000 en dos palés tras autorización. El circuito histórico conserva la cantidad solicitada. Las pruebas verifican permisos, reservas previas a la expedición, descuento una sola vez, albarán y stock. Los ajustes comerciales reales siguen sujetos a aprobación individual.

El ensayo MySQL desde el árbol desplegado subió de **90 a 120 migraciones**, con las 11 tablas históricas comparadas idénticas en sus columnas preexistentes, **959 unidades, 77 reservadas y cero movimientos**. Las nuevas columnas de perfil y autorización permanecieron nulas. Las primeras reversiones detectaron que MySQL había sustituido índices implícitos de claves foráneas por índices compuestos. Se restauró un índice dedicado antes de retirar cada índice compuesto en los métodos de reversión de U06 y U10. Tras la corrección, la reversión de laboratorio y la reaplicación conservaron la huella de las 11 tablas. El inventario sigue siendo aditivo en el sentido de actualización. Para producción, recuperar código conservando la base según el procedimiento anterior.

Para reproducir el ensayo usar `git archive --format=zip -o storage/logs/corte4-main-migrations.zip 5f85a0a database/migrations` y extraerlo en `storage/logs/corte4-main-migrations`. El [arnés](../../tests/Support/verify-joint-release-upgrade.php) exige `APP_ENV=testing`, MySQL loopback en `33709`, esquema nuevo `wms_joint4_release_upgrade`, `DB_URL` y socket vacíos, y un worktree sin `.env`. Ejecutar `php tests/Support/verify-joint-release-upgrade.php` para crear el histórico ficticio sobre main, actualizar, revertir el lote y reaplicar. El arnés aborta si encuentra clientes en el esquema de partida.

### Capturas propias en Chrome

Las capturas usan datos ficticios del cuarto corte. La ficha de cliente se capturó tras integrar el perfil de Hilo 6. [Recorrido local en TRABAJO](http://127.0.0.1:19179/laboratorio/recorrido).

| Captura | Escena |
|---|---|
| [01-recorrido](evidencias/u05-u12-corte4-hilo3/01-recorrido.jpg) | Recorrido conjunto y accesos |
| [02-preparacion](evidencias/u05-u12-corte4-hilo3/02-preparacion.jpg) | Preparación, cola y controles U11 |
| [03-plano](evidencias/u05-u12-corte4-hilo3/03-plano.jpg) | Hueco seleccionado en el almacén visual U12 |
| [04-preliquidacion](evidencias/u05-u12-corte4-hilo3/04-preliquidacion.jpg) | Atlas 3PL con 34 operaciones y 139,49 € |
| [05-portal](evidencias/u05-u12-corte4-hilo3/05-portal.jpg) | Portal autorizado con accesos de facturación y tiendas en laboratorio |
| [06-integraciones](evidencias/u05-u12-corte4-hilo3/06-integraciones.jpg) | Cola ERP y etiqueta del transportista simulado |
| [08-perfil](evidencias/u05-u12-corte4-hilo3/08-perfil.jpg) | Cliente ficticio que conserva «Operativa actual» |


Las banderas globales sólo forman parte del control de despliegue. Antes de activar en producción un módulo que carezca de una autorización efectiva por cliente o nave, acreditar ese perímetro en el propio consumidor. El perfil central puede leer las capacidades ya resueltas y señalar las que debe comprobar cada servicio. Las oleadas, el cross-docking y los flujos personalizados quedan fuera de la activación desde la ficha. Las autorizaciones de palés siguen disponibles exclusivamente como acción explícita sobre un pedido y un ámbito acreditados.


### Ejecución de pruebas

- Laravel SQLite en cinco lotes sin solapamiento, **1.316 casos, 12.508 aserciones, cero fallos, una omisión prevista**. El contrato de faltantes con tabla simulada se omite al estar instalada la tabla real, cubierta por el cruce 126 + 9.
- MySQL aislado, **29 pruebas y 921 aserciones** de integración. Tras cruzar el perfil se repitieron 11 casos críticos con 597 aserciones y la matriz de perfiles con 12 casos y 236 aserciones. Dos carreras U10 en otro esquema, **2 pruebas y 24 aserciones**, verificaron pedido único y una etiqueta de transporte ante dos conexiones. El primer intento del arnés de carrera omitía la bandera explícita del simulador y quedó invalidado antes de la repetición limpia.
- Vite **85 módulos** y Pint de los **112 PHP del delta**, conformes. Se cotejaron los cinco SHA autorizados, el perfil de Hilo 6 y el diff versionado. Los seis cambios versionados ajenos y 3.865 archivos sin seguimiento del principal de TRABAJO se han preservado. CASA no estaba accesible.


### Parche de contraste móvil y estado productivo final

Hilo 7 publicó `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6` sobre el main inicial. Hilo 3 aplicó exclusivamente sus 18 líneas de `resources/css/u01.css` mediante el cherry-pick `8b60907`. El contrastado se limita a menos de 1.024 px. En la candidata conjunta, Chrome midió **6,037:1 de contraste mínimo** entre 36 textos de navegación comprobados a **360, 390 y 430 px** sobre la vista de Stock. Escape cerró el cajón. Vite volvió a compilar 85 módulos y el foco de navegación acabó con **6 pruebas y 212 aserciones**. [Captura de la candidata a 390 px](evidencias/u05-u12-corte4-hilo3/07-movil.jpg) · [Delta publicado por Hilo 7](https://github.com/maximoslu/WMS_LARAVEL/commit/997556d11d110c66f8d6fdd7e3eaebb74eefdfe6).

Forge mostró el mantenimiento de Hilo 7 como `86145444` en estado Deployed desde main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. El expediente del aviso PHP se refiere a la verificación anterior en `85939083`. La actualización aislada de la candidata y el inventario de 30 migraciones siguen siendo aplicables porque el mantenimiento productivo sólo cambió CSS. La rama conjunta se publica para laboratorio y el respaldo U00 continúa siendo requisito previo a su promoción. [Forge 86145444](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86145444).

El [cierre de Hilo 6](https://github.com/maximoslu/WMS_LARAVEL/blob/3f6ddca42b1be6fe21fe8e93c15d80159bca01b9/docs/research/PERFIL_LOGISTICO_CLIENTE_HILO6.md) añade documentación y evidencias al mismo código de perfil ya integrado. La validación funcional del perfil en oleadas, fraccionamiento y requisitos de destinatario queda para los siguientes cruces autorizados.


En el cierre, Hilo 2 reprodujo una intermitencia de la prueba de Delivery cuando la fábrica asignaba un nivel aleatorio al rol Administración. El fixture ahora usa el nivel nativo de Administración. El ajuste afecta a la prueba, conserva las autorizaciones de la aplicación y evita el 403 espurio por un rol incoherente.
