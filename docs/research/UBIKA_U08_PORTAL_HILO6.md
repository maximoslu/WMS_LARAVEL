# U08 · Portal del cliente · Hilo 6

## 17/12/2026 · Inicio · Administración / TRABAJO

Worktree aislado de maximoslu/WMS_LARAVEL, rama codex/ubika-u08-portal-hilo6, base conjunta af365bb5e21a215058dc53fc6e19ae3f466767a3 verificada en GitHub. Main remoto 5f85a0ad1ca80e5fb593cde2ab474a3879406e50, ancestro a 47 commits de la conjunta. El informe de Hilo 2 acredita Forge 85939083 en ese main. Consulta actual de Forge redirige a acceso y /up devuelve 200. Principal TRABAJO 39d4212 con seis archivos versionados y demás pendientes ajenos preservados. CASA sin acceso directo.

Revisados el maestro, memoria, registro de sesión y relevo U05.5. La base ya ofrece stock por partida, alta manual y consulta de pedidos, booking y albaranes. Los avisos de entrada U05 son administrativos. Siguiente paso: construir inicio de cliente y acceso a los recorridos U08 con pruebas ficticias. PHP 8.4.22 con PDO SQLite y MySQL; dependencias instalándose en el worktree. Pruebas pendientes. Fuera de la ventana de producción.

> DEC-001. Identifica CASA/TRABAJO por carpeta y repositorio, preserva cambios, coteja rama, SHA, GitHub y Forge y usa el worktree aislado.
>
> DEC-002. Lee este informe, SESSION_LOG.md, el maestro y la memoria. Mantén publicados los puntos probados en la rama. Primera acción exacta: revisar el contrato de avisos y los alcances de cliente antes de construir el inicio. Mantén U08 fuera de main y Forge.

## 17/12/2026 11:02 Madrid · Inicio y recorridos funcionales

Inicio de cliente en dashboard con el total físico solo si el cliente ya tenía permiso, pedidos pendientes/en preparación/parciales, citas de entrada o mixtas de los próximos siete días, incidencias con albarán y últimos movimientos de entrada/salida del libro. Se conservan el resumen de Hoy, Stock, pedidos, mensajería y las descargas existentes. Destinatarios de entrega con alta, edición, eliminación y traslado de la dirección al formulario existente. El portal muestra avisos administrativos propios y permite comunicar una llegada mediante Booking. U08.3, importación Excel y U08.5 continúan pendientes.

Pruebas de portal SQLite: 3 pruebas, 88 aserciones. Dos clientes con documentos, stock, pedidos, agenda y movimientos distintos. Edición y eliminación de destinatarios y preselección de direcciones ajenas rechazadas. Vite: 80 módulos. Próximo control: suite completa, foco MySQL, Pint y evidencia Chrome. Se publican solo cambios de esta rama. Consulte SESSION_LOG.md para los comandos y el punto de reanudación.

## 17/12/2026 11:10 Madrid · Regresión de agenda y captura

Restaurados la agenda semanal propia y los avisos por módulo en el nuevo inicio. La agenda semanal conserva las reservas operativas de toda la semana, incluidas las salidas y las citas pasadas vigentes. El indicador de llegadas conserva su propio intervalo de siete días hacia delante. Regresión dirigida: 5 pruebas, 14 aserciones. MySQL 8.4.13 en Docker de uso exclusivo: 3 pruebas, 88 aserciones. Suite Laravel final en curso.

Chrome autenticado con dos clientes ficticios. Escritorio 1440 px y móvil 390 px, agenda expandida y sin desbordamiento. Evidencias [Atlas](evidencias/u08-portal-hilo6/portal-escritorio-atlas.jpg) y [Litoral](evidencias/u08-portal-hilo6/portal-movil-litoral.jpg). Stock, seguimiento, alta manual, destinatarios, avisos y albaranes respondieron correctamente en ambas sesiones.

## 17/12/2026 · Validación de acceso y cotejo de Forge

La candidata protege las nuevas rutas para cuentas activas de cliente y excluye las desactivadas del resumen nuevo y de la reutilización de destinatarios, incluso con una sesión previa. SQLite y MySQL 8.4.13 verifican el caso añadido: 3 pruebas y 91 aserciones en cada motor. La revisión de 2FA, equipo y permisos delegados se mantiene en U08.5. La vista de despliegues autenticada de Forge mostró 85939083 en estado Deployed, desde main, con SHA corto 5f85a0a, coincidente con GitHub. No se ejecutó ningún comando ni despliegue en Forge.

## 17/12/2026 11:28 Madrid · Cierre de la candidata

**Entrega.** U08.1 verificada en laboratorio. El inicio muestra palés almacenados cuando ese total está habilitado para el cliente, pedidos activos, llegadas previstas para los próximos siete días, incidencias con albarán y las últimas entradas y salidas del libro. Conserva la agenda semanal, los avisos sin leer y los indicadores de Hoy. El laboratorio carece de un circuito de devoluciones publicable y el portal omite su indicador.

**Primer tramo de U08.2.** Reutiliza stock por referencia y partida, alta manual, estados del pedido, agenda y albaranes de entrada y salida. La agenda de destinatarios permite guardar, editar y quitar direcciones. Al crear un pedido desde un destinatario se copia la dirección al formulario. Los pedidos guardados conservan su propia dirección. El portal muestra avisos de entrada registrados por Administración sin exponer sus notas y enlaza la solicitud de cita existente. La creación de avisos operativos con líneas sigue en Administración. Excel queda pendiente, incluidos los errores por fila y la prevención de duplicados. U08.5 conserva 2FA y permisos delegados.

**Demostración.** Entra como Atlas Distribución para consultar 84 palés, tres pedidos activos, dos llegadas y una incidencia. Abre un pedido, consulta el lote desde Stock y descarga el albarán propio desde la incidencia. En Destinatarios, crea un pedido con una dirección ya guardada. En Avisos de entrada, abre la solicitud de cita. Repite con Litoral Suministros, que tiene 35 palés, dos pedidos, una llegada y ninguna incidencia comunicada. Las cifras proceden de datos ficticios persistidos por los modelos de aplicación. [Atlas, escritorio](evidencias/u08-portal-hilo6/portal-escritorio-atlas.jpg) · [Litoral, móvil](evidencias/u08-portal-hilo6/portal-movil-litoral.jpg).

**Pruebas.** Laravel general en SQLite: 1.239 pruebas en la pasada de integración. La repetición sobre el código final en cinco lotes sin solapamiento dio 1.239 pruebas y 10.491 aserciones, sin errores ni fallos. Foco final U08: 3 pruebas y 91 aserciones en SQLite y otras 3 y 91 en MySQL 8.4.13. Se acreditaron filtros de stock, pedidos y avisos, documentos directos, destinatarios ajenos y cuentas desactivadas. Vite 80 módulos. Pint de los PHP de U08 y diff del alcance conformes. Pint global señala tres archivos de la base sin cambios en U08: ConfirmGoodsDispatchLoadingRequest.php, UpdateMerchandiseRequestLinesRequest.php y GoodsDispatchWorkflowService.php.

**Estado compartido.** Código publicado 858c7a768871b54be3e028a003070dd060323532 en codex/ubika-u08-portal-hilo6. Main en GitHub 5f85a0ad1ca80e5fb593cde2ab474a3879406e50 y [Forge 85939083](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85939083) cotejados directamente, estado Deployed desde main. La salud pública respondió HTTP 200. La conjunta af365bb5e21a215058dc53fc6e19ae3f466767a3 añade 47 commits a ese main y es la base exacta de U08. La rama U08 queda fuera de main y Forge.

**Estado de TRABAJO.** Worktree C:/Users/jorge/.codex/worktrees/ubika-u08-portal-hilo6/WMS_LARAVEL, Git común C:/DEV/WMS_LARAVEL_PORTATIL/.git. Principal en 39d4212, 143 commits por detrás de main remoto y con los mismos seis archivos modificados y pendientes sin seguimiento que al inicio. CASA no es accesible desde TRABAJO. Código, pruebas, registro y capturas están en GitHub. Solo los artefactos descartables del laboratorio, datos ficticios, guiones y logs quedan bajo storage/logs del worktree. El servidor de demostración y el MySQL dedicado están detenidos. El entorno de demostración de TRABAJO se puede recuperar ejecutando storage/logs/u08-lab.ps1 desde el worktree.

### Relevo autónomo

> DEC-001. Identifica el equipo antes de editar. CASA usa D:/dev/WMS_LARAVEL y TRABAJO usa C:/DEV/WMS_LARAVEL_PORTATIL. En un checkout aislado identifica su Git común. Lee este registro, SESSION_LOG.md, memory/projects/ubika-maximo.md y el maestro. Comprueba los pendientes, remoto, rama, SHA, GitHub y Forge de solo lectura y valida el entorno de pruebas. Conserva los cambios de ambos equipos y no reconstruyas lo ausente por suposición.
>
> DEC-002. Mantén un punto de control con fecha de Madrid, alcance, rama, SHA, archivos, decisiones, pruebas, pendientes y primera acción. Actualiza el registro, la sesión, la memoria y el resumen compartido después de cada avance significativo y antes de tareas largas. Reserva capacidad para el relevo. Si la sesión se interrumpe, detén ediciones en un punto seguro y publica solo el avance recuperable de la rama; si queda local, indica ruta y forma de transferirlo. Conserva el trabajo ajeno, emite el informe de relevo completo y evita repetir controles acreditados, exponer datos o iniciar otra entrega. U08 sigue fuera de main y Forge.
>
> Primera acción en CASA: ejecutar git fetch origin codex/ubika-u08-portal-hilo6, cotejar el SHA publicado y abrir la referencia en un worktree limpio. Revisar las dos capturas y contrastar el recorrido con Dirección y Almacén. Si Jorge encarga continuar U08.2, definir el contrato de Excel, sus errores por fila y la identidad de duplicado antes de implementar. Mantener devoluciones y 2FA en sus entregas asignadas.

## 17/12/2026 12:52 Madrid · Reapertura U08.2 · Hilo 6

Administración / TRABAJO. Worktree de C:/DEV/WMS_LARAVEL_PORTATIL/.git, ee6ccdb local y remoto, limpio. Principal 39d4212 con seis cambios versionados ajenos y otros pendientes. CASA inaccesible. GitHub main 5f85a0a y Forge 85939083 Deployed cotejados directamente, /up HTTP 200. PHP con PDO SQLite/MySQL y Zip, Node 22; sin .env ni caché de configuración. Hilo 5 a872fee publica inventarios, sin contrato de devoluciones disponible en esa rama. Primera acción: construir Excel con preparación de borradores, validación de filas y confirmación idempotente. Abrir la interfaz de devoluciones solo como punto de entrada informativo mientras falta U07.4–U07.6.

> DEC-001. Comprueba equipo, remoto, base, Forge, trabajo ajeno y laboratorio. Recupera esta rama desde GitHub.
>
> DEC-002. Preserva el worktree, publica cada bloque validado, actualiza informe, sesión y memoria y reserva capacidad para el relevo. U08 sigue fuera de main y Forge.

## 17/12/2026 13:25 Madrid · Autoservicio y contrato de devoluciones

Excel agrupa por código de pedido de cliente y crea borradores tras previsualizar y confirmar. El navegador confirmó 3 filas de Atlas como 2 borradores. La regresión focal verificó las filas físicas, los duplicados por empresa, el stock ajeno y la revocación del token. Los avisos reutilizan el modelo y escritor de U05 y exigen cita propia, aprobada o planificada, con nave válida. Acreditado reintento sin entradas ni stock, y rechazo de artículo y cita ajenos. El centro agrupa incidencias comunicadas y notificaciones. Informes de stock reutilizados y exportación propia de movimientos físicos de 30 días.

Hilo 5 comunicó y publicó ClientReturns list/detail, código 0bf0ad0 y evidencia 551c06b. Se incorpora su candidata como dependencia trazable de la rama U08 para ensayar listado y detalle, y se preserva el alta en WMS interno. Siguiente control: unión de ramas solo en U08, foco integrado, suite, Vite, capturas y SHA a Hilo 3.

## 17/12/2026 13:34 Madrid · Cierre de autoservicio U08 · Hilo 6

**U08.2 implementada y acreditada en laboratorio.** Plantilla XLSX, previsualización, errores con número físico de fila, detección de líneas repetidas y de códigos ya usados por la misma empresa. La confirmación vuelve a validar el catálogo y el stock, y crea todos los borradores del fichero en una única transacción o devuelve los errores. El código externo se guarda con restricción única por cliente. El formulario habitual permite revisar el borrador y enviarlo. La importación admite palés completos y unidades según el modo del artículo, con límite de 500 filas. Los avisos aceptan catálogo propio activo y cantidades enteras para una cita propia aprobada o planificada con nave válida. El reintento conserva el aviso. La operación registra previsión, sin confirmar entrada ni cambiar stock.

**U08.3 y U08.4 avanzadas.** Listado y detalle de devoluciones del cliente consumen ClientReturns de Hilo 5. Contrato 6f024eb y dependencia integrada como ancestro 551c06b7244baffce2bdd0e5afe75cfd44c38d57, exclusivamente en la rama U08. El portal muestra estados y comunicaciones publicados por ese circuito. El alta desde el portal sigue pendiente del contrato de escritura. Incidencias y comunicaciones agrupa notas de entrada con albarán y avisos propios. Dos informes existentes de stock (Excel/PDF), un Excel propio de entradas y salidas de 30 días y tres indicadores reales (pedido expedido, entrada confirmada e incidencia comunicada). Las conversaciones con adjuntos, el informe periódico y la revisión de 2FA, equipo y permisos delegados siguen abiertos.

**Recorrido en Chrome.** Atlas cargó tres filas de Excel, confirmó dos borradores y registró AV-000003 con 96 + 48 unidades para una cita aprobada. En DEV-ATLAS-021 consultó el estado En inspección y el aviso habilitado al cliente. Litoral vio DEV-LITORAL-004 y obtuvo 404 al acceder al UUID de Atlas. [Excel de escritorio](evidencias/u08-portal-hilo6/u082-excel-escritorio.jpg) · [Aviso móvil](evidencias/u08-portal-hilo6/u082-aviso-movil.jpg) · [Detalle de devolución](evidencias/u08-portal-hilo6/u082-devolucion-atlas.jpg).

**Pruebas.** Laravel SQLite, cinco lotes sin solapamiento y con directorios de almacenamiento separados: 1.256 pruebas y 10.838 aserciones, sin errores ni fallos. Foco integrado MySQL 8.4.13 propio: 16 pruebas y 414 aserciones. Incluye repetición de Excel, acceso entre empresas, cambio de stock entre previsualización y confirmación, alta de previsión sin efectos físicos, informe de movimientos con celdas de texto y exclusión de comunicaciones privadas. Vite 81 módulos. Pint de todos los PHP que cambiaron desde ee6ccdb y comprobación del diff conformes. Las capturas, correos en memoria, bases y cuentas de las pruebas son del laboratorio.

**Publicación.** Código 1899ab1a48c41a384ff5b244925e6ca9c6eb40d9 sobre ee6ccdb5a951db5a00e59a0d9d701851f5ed9212, en codex/ubika-u08-portal-hilo6. Main 5f85a0ad1ca80e5fb593cde2ab474a3879406e50 y Forge 85939083 Deployed se cotejaron de solo lectura y /up respondió 200. Candidata fuera de main y Forge. TRABAJO principal 39d4212 con seis cambios versionados ajenos y otros pendientes preservados. CASA carece de acceso directo. Solo quedan en TRABAJO guiones, informes de prueba, dependencias y SQLite ficticio bajo storage/logs del worktree, con el servidor y el MySQL de uso exclusivo detenidos tras validar.

> DEC-001. Identifica CASA por D:/dev/WMS_LARAVEL o TRABAJO por C:/DEV/WMS_LARAVEL_PORTATIL. En un checkout aislado identifica su Git común. Antes de editar, comprueba los pendientes, remoto, rama, SHA, GitHub y Forge de solo lectura. Recupera el registro, el resumen compartido, SESSION_LOG.md, la memoria y el plan. Conserva el trabajo ajeno y comprueba el laboratorio.
>
> DEC-002. Preserva capacidad de relevo. Actualiza el resumen compartido, sesión, memoria y registro con fecha de Madrid, alcance, archivos, decisiones, pruebas, pendientes y primera acción. Publica puntos seguros en la rama antes de controles largos. Si se interrumpe, detén cambios en punto seguro, documenta Git y lo local, no alteres el trabajo ajeno y emite el informe de relevo completo. Evita repetir pruebas acreditadas y no abras otra entrega por tu cuenta.
>
> Primera acción de CASA y Hilo 3. Ejecutar git fetch origin codex/ubika-u08-portal-hilo6, cotejar el SHA publicado y revisar en un worktree limpio el cruce con su candidata 70b793c. El historial de U08 ya incluye 551c06b de Hilo 5, que no debe volver a copiarse por parche. Ensayar Excel con un cliente ficticio, el aviso con dos artículos y la lectura de un expediente propio y uno ajeno. Alta de devoluciones, 2FA y permisos delegados solo con encargo, contrato y validación. Mantener fuera de main y Forge.

## 17/12/2026 16:04 Madrid · Apertura del cierre U08.3–U08.6

Administración / TRABAJO. Worktree de C:/DEV/WMS_LARAVEL_PORTATIL/.git, 4ca2e22 local/remoto, limpio al abrir. Principal 39d4212 con seis cambios versionados ajenos y otros pendientes. CASA inaccesible. GitHub main 5f85a0a y /up HTTP 200. Último Forge acreditado 85939083. Consulta de cierre en preparación. PHP PDO SQLite/MySQL y Windows Node verificados, sin .env ni caché de configuración.

Hilo 5 confirma que publicará requestOptions y request con ámbito, cupo e idempotencia. Primera acción exacta: implementar atención privada, informes y permisos con referencias a la misma infraestructura del portal, y preparar 2FA opcional reutilizando autenticación de Laravel.

> DEC-001. Identifica equipo, checkout, pendientes y remoto. Consulta contrato, informe, memoria y Forge de solo lectura antes de cambiar nada.
>
> DEC-002. Preserva capacidad de relevo y publica puntos seguros en la rama. Actualiza sesión, memoria, informe y resumen compartido. Si interrumpes, documenta archivos, pruebas, SHA, pendientes y primera acción. Mantén fuera de main y Forge la candidata.

## 17/12/2026 16:13 Madrid · Atención, informes, equipo y 2FA

Primer foco SQLite 4/90. Caso con adjunto privado, respuesta y asignación administrativa, informes Excel y programación al buzón privado, preferencias, alta y revocación de delegado y doble factor optativo con recuperación de un solo uso. Hilo 5 entrega contrato de alta 138cf5e verificado en su rama. Primera acción exacta: integrar solo en U08 y conectar selección de expedición, cantidades, reintento y seguimiento. Decisión del propietario desde portal queda sujeta al contrato de Hilo 5. Suite, MySQL integrado, Vite y navegador pendientes.

## 17/12/2026 · Candidata de portal U08 · Hilo 6

**Origen.** Administración, TRABAJO. Worktree C:/Users/jorge/.codex/worktrees/ubika-u08-portal-hilo6/WMS_LARAVEL, Git común en C:/DEV/WMS_LARAVEL_PORTATIL/.git. Rama codex/ubika-u08-portal-hilo6 sobre 4ca2e2216fb99ba111af27e571364e2115f44b59. Integrados en la candidata el alta 138cf5e y la conformidad f42e340 de Hilo 5. El circuito U07 sigue gestionando los estados, el cupo, la autorización, la inspección y el stock.

| Tarea | Estado y evidencia de la candidata |
| --- | --- |
| U08.1 | Inicio por titular con stock conforme a la visibilidad vigente, pedidos, llegadas, devoluciones pendientes, incidencias y últimos movimientos. Conserva los flujos anteriores de cliente. |
| U08.2 | Destinatarios, pedido manual, plantilla Excel con previsualización, errores por fila y deduplicación, confirmación transaccional, avisos con artículos y cantidades, seguimiento y documentos ya autorizados. Recorrido acreditado en el tramo previo. |
| U08.3 | Solicitud de partidas expedidas, seguimiento, mensajes, evidencia compartida de forma explícita en una conversación vinculada y respuesta de conformidad en los expedientes configurados. La evidencia operativa interna permanece en U07. El comprador final espera un vínculo de identidad y autorización por operación de U10. |
| U08.4 | Incidencias, consultas y solicitudes de servicios, estados, asignación e historial. Adjuntos privados. Excel de stock, movimientos y actividad. Frecuencia diaria, semanal o mensual, con entrega a la cuenta autenticada y aviso en su buzón según preferencias. |
| U08.5 | Alta ficticia por invitación de uso único, permisos por acción y revocación. 2FA TOTP optativa por cuenta con recuperación de un solo uso y revocación. El acceso externo y las cuentas reales siguen sujetos a validación expresa. |
| U08.6 | Las ampliaciones requieren módulo habilitado, ruta registrada y permiso. Facturas y estimador esperan U09. Tienda y contratos propios esperan U10. |

**Recorrido visible.** Atlas abrió un caso privado. Administración se lo asignó, cambió el estado a En atención y respondió. Atlas recibió el aviso en su buzón y leyó la respuesta en la vista de 390 × 844. Programó el informe semanal y generó un Excel en el acto. Litoral obtuvo 404 al acceder al caso y al informe de Atlas. En el recorrido de Compras se solicitaron 2 unidades de RET-DEMO-01 de la expedición SAL-000001, apareció el estado Solicitada y se abrió una conversación vinculada. Administración compartió un PDF generado para el laboratorio, que apareció para el titular como descarga privada.

[Cliente escritorio](evidencias/u08-portal-hilo6/u083-cliente-caso.jpg) · [Cliente móvil](evidencias/u08-portal-hilo6/u083-cliente-movil.jpg) · [Administración](evidencias/u08-portal-hilo6/u083-administracion-caso.jpg) · [Informes](evidencias/u08-portal-hilo6/u083-informes.jpg) · [Alta de devolución](evidencias/u08-portal-hilo6/u083-devolucion.jpg) · [Adjunto autorizado](evidencias/u08-portal-hilo6/u083-evidencia-devolucion.jpg).

**Pruebas de cierre.** Laravel SQLite en cinco lotes sin solapamiento, 1.269 pruebas y 11.105 aserciones. Foco final SQLite 12/229, con el ciclo 2FA comprobado por separado para cliente y Administración. MySQL 8.4.13 propio en 127.0.0.1:33686, 16/345. Alta idempotente, conformidad, flujo U07, evidencia compartida, solicitudes, informes, permisos y aislamiento. La ejecución manual de la orden programada en el laboratorio de Atlas generó un informe y cero en la repetición. El buzón privado recibió «Informe periódico disponible». Vite compiló 81 módulos. Pint de los PHP modificados y git diff --check conformes.

**Código y servicios.** Código validado 6c4093e1b575b5df0f7cdef913dc7bc96a4d9048. PHP local 8973 y contenedor MySQL detenido. Registros, SQLite y datos sintéticos ignorados por Git. Sin correo externo, cambios de cuentas reales ni modificación de credenciales.

**GitHub y Forge.** GitHub main 5f85a0ad1ca80e5fb593cde2ab474a3879406e50 coincide con el despliegue Forge 85939083 Deployed que muestra la consola en modo lectura. /up HTTP 200. La rama candidata se mantiene aislada. El principal de TRABAJO conserva 39d4212, seis cambios versionados ajenos y archivos sin seguimiento. La carpeta de CASA no está accesible en TRABAJO. El estado pendiente de sus archivos no se puede cotejar desde aquí.

**Relevo.** Revisar con Dirección y Almacén el alcance de los permisos, informes y operativa real. Hilo 3 debe contrastar el cruce con su rama de integración U05–U08 y comprobar que el ancestro funcional de Hilo 5 es f42e340 para evitar reintroducirlo por parche. Hilo 5 publicó después 5b9fe0f con documentación y evidencias adicionales. Segundo corte de Hilo 3 comprobado en GitHub en 91c69555ae579383c8bed78e35fabb125dfacd74. Para U08.3 con comprador final, acordar primero el contrato de identidad y operación con U10. Candidata fuera de main y Forge.

> DEC-001. Identifica CASA por D:/dev/WMS_LARAVEL o TRABAJO por C:/DEV/WMS_LARAVEL_PORTATIL. En un checkout aislado identifica su Git común, comprueba los pendientes, remoto, rama, SHA, GitHub y Forge en modo lectura. Recupera el resumen compartido, SESSION_LOG.md, la memoria y el plan. Conserva el trabajo ajeno y comprueba el laboratorio antes de usarlo.
>
> DEC-002. Preserva capacidad de relevo. Actualiza informe, sesión, memoria y resumen con fecha de Madrid, alcance, pruebas, archivos, decisiones, pendientes y primera acción. Publica puntos seguros en la rama autorizada y preserva los trabajos ajenos. Si se interrumpe, entrega el informe de relevo con los SHA y los archivos exclusivamente locales. Evita repetir pruebas acreditadas y no abras otra entrega automáticamente.
>
> Primera acción para CASA. Ejecuta git fetch origin codex/ubika-u08-portal-hilo6, compara la punta con Hilo 3 y abre un worktree limpio. Consulta el informe y repite únicamente las pruebas que cambie el cruce. Ensaya U08 con dos clientes ficticios. Mantén fuera de main y Forge el resultado hasta autorización y aceptación conjunta.

## 18/12/2026 06:13 Madrid · U08.3 y U08.6 · Apertura

Administración / TRABAJO. Worktree de C:/DEV/WMS_LARAVEL_PORTATIL/.git, rama codex/ubika-u08-portal-hilo6 y base limpia local/remota 0e43168e53a3ed7d19f7bdf400fe9c9315890bbf. Checkout principal 39d4212 con seis cambios versionados ajenos y archivos sin seguimiento. CASA D:/dev/WMS_LARAVEL inaccesible. GitHub main 5f85a0a y Forge 85939083 Deployed cotejados directamente, /up HTTP 200. PHP SQLite y MySQL, Node y dependencias disponibles en el worktree, sin .env ni caché de configuración.

En curso. U09 reserva ClientBilling para liquidaciones, facturas, documentos y estimación. Se ha solicitado a U10 el contrato de tiendas, contratos, sincronización e identidad de comprador por operación. Primera acción exacta: preparar la navegación y autorización común, con dependencias ocultas hasta instalar rutas y habilitarlas. Después consumir las implementaciones publicadas en laboratorio y probar los perfiles ficticios. Código y pruebas de este ciclo pendientes.

> DEC-001. Identifica equipo y Git común, revisa relevo, remoto, pendientes, SHA, GitHub y Forge, conserva cambios ajenos y comprueba el laboratorio.
>
> DEC-002. Versiona el informe vivo y sus avances, preserva el trabajo ajeno, actualiza resumen y memoria y publica puntos seguros con las pruebas que correspondan. Mantén fuera de main y Forge esta rama. Retoma desde el último SHA probado y evita reproducir contratos ausentes.

## 18/12/2026 06:19 Madrid · Navegación y permisos U08.6

Se prepara el catálogo de extensiones para el titular y el delegado. El equipo solo puede asignar permisos de módulos habilitados y con ruta instalada. La navegación del delegado respeta permisos explícitos. El primer foco Laravel SQLite y MySQL aislado 7/148 por motor, Vite 81, Pint y diff. El foco SQLite tras adaptar la bandera de U09 también 7/148. U09 publicó el contrato de consulta b74e77c, ruta client-portal.billing.index, gate client-portal.billing y WMS_CLIENT_BILLING_ENABLED apagada por omisión. U10 adelantó BuyerOperationAccess por operación y permisos order.read / returns.request. Primera acción DEC-001 y DEC-002. Esperar las referencias funcionales publicadas, incorporar únicamente en worktree de U08 y comprobar exposiciones y retornos. Borrador de comprador sin ruta pública y sin publicar mientras se verifica el contrato.

## 18/12/2026 06:34 Madrid · U09 consumida por U08

El código U09 6571e75 se incorporó mediante linaje común 91c6955 a la candidata U08 en 546a27b. Se preservan las rutas, gate, cálculo, documentos y vistas de Hilo 2. El acceso visible utiliza la navegación común anterior, con WMS_CLIENT_BILLING_ENABLED, ruta instalada y gate, incluido el permiso delegado billing. Foco integrado SQLite 11/282 conforme. En Chrome la delegada de Atlas consultó LAB/006, liquidación de noviembre por 28,13 € y estimación por 28,13 € para el escenario ficticio. Litoral consultó LAB/007 y recibió 404 con el enlace al PDF de Atlas. [Captura de facturación y estimador](evidencias/u08-portal-hilo6/u086-facturacion-delegada.jpg).

DEC-001/002. Primera acción exacta. Recuperar el consumidor U10 guardado en el worktree propio después de incorporar el SHA funcional publicado de Hilo 4. Probar catálogo y sincronización, delegación de solo lectura y comprador por operación con devolución idempotente y seguimiento. MySQL U09 y validación general posteriores a este punto. Candidata fuera de main y Forge.

## 18/12/2026 06:46 Madrid · U08.3 y U08.6 funcionales en laboratorio

Administración / TRABAJO. Candidata aislada sobre 0e43168. Consume U09 código 6571e75 y presentación 5c867b8, y U10 funcional 1059bd762401b497243c158816a684261f917261. La base conjunta 91c6955 es ancestro de las dependencias integradas. GitHub main 5f85a0a y Forge 85939083 Deployed se comprobaron directamente. No se integró main ni se activaron conexiones externas.

| Tarea | Estado individual |
| --- | --- |
| U08.1 | Validada en laboratorio. Inicio por cliente, stock según permiso, pedidos, llegadas, incidencias, devoluciones y movimientos. |
| U08.2 | Validada en laboratorio. Destinatarios, pedidos, Excel con duplicados y errores por fila, avisos con líneas, seguimiento y documentos. |
| U08.3 | Validada para titular y comprador ficticio. El comprador consulta una sola operación, solicita devolución de su expedición y sigue su propio registro. Administración vincula un expediente U07 existente y el portal lee el estado que tiene ese expediente. |
| U08.4 | Validada en laboratorio. Casos y adjuntos privados, historial, notificaciones e informes bajo demanda y periódicos. |
| U08.5 | Validada en laboratorio. Equipo delegado y 2FA optativa. El permiso de facturación y el permiso de consulta de tiendas se asignan explícitamente cuando el módulo está disponible. |
| U08.6 | Validada en laboratorio. Facturas conciliadas y documentos compartidos, liquidaciones y actividad, estimación con tarifas por empresa y fecha. Catálogo de tiendas de laboratorio, contrato aplicable, configuración de titular y sincronización de pedidos. |

**Contratos y permisos.** ClientBilling de U09 determina el cliente desde la cuenta y aplica conciliación y compartición para documentos y liquidaciones. Un delegado con billing consulta facturación y estimación. U10 devuelve el catálogo y estado por conexión autorizada, y admite al titular cambiar nombre y sincronización simulada. BuyerOperationAccess revalida el código por operación y capacidad. BuyerOperations autoriza lectura, solicitud e historial. BuyerReturnReview enlaza el expediente y U07 gobierna la autorización y posteriores decisiones. El código se entrega al formulario por POST, queda cifrado en sesión y se valida cada vez. La emisión y revocación verificadas pertenecen a la simulación U10.

**Recorrido en Chrome.** La delegada de Atlas consultó factura LAB/006 y estimó 28,13 €. Litoral consultó LAB/007 y recibió 404 con el PDF ajeno. Atlas renombró su tienda simulada y consultó el contrato u10-shop-v1 y atlas-web-0006 como Procesado. Litoral vio su tienda y obtuvo 404 al acceder a la de Atlas. El comprador de Atlas presentó un código limitado a atlas-web-0006, solicitó la devolución de SAL-000002 y vio Pendiente de revisión. Después del enlace y autorización por Administración en el laboratorio, vio Autorizada. Variación de inventario, cero movimientos. El segundo código abrió litoral-web-0006 sin acceso a la compra ni a la solicitud anterior.

[Tienda de Atlas en escritorio](evidencias/u08-portal-hilo6/u086-tienda-atlas-escritorio.jpg) · [Delegada de facturación](evidencias/u08-portal-hilo6/u086-facturacion-delegada.jpg) · [Litoral en móvil](evidencias/u08-portal-hilo6/u086-facturacion-litoral-movil.jpg) · [Solicitud del comprador](evidencias/u08-portal-hilo6/u086-comprador-pendiente-movil.jpg) · [Seguimiento autorizado en móvil](evidencias/u08-portal-hilo6/u086-comprador-autorizada-movil.jpg).

**Pruebas de cierre.** Laravel SQLite en cinco lotes sin solapamiento. 1.293 pruebas conformes, 12.011 aserciones y una omisión prevista del contrato simulado de faltantes al estar instalada la tabla real de picking. Foco de SQLite y MySQL aislado 23/646 por motor. Carreras MySQL de U10 2/24 con bandera de laboratorio explícita en un esquema exclusivo. Vite 82 módulos. Pint de los PHP de U08 y git diff --check conformes.

**Publicación y continuidad.** Código 0fbf3c6ab84dcff7f5106f660ab0edd8ef141816 en codex/ubika-u08-portal-hilo6. La carpeta principal de TRABAJO conserva 39d4212 y sus cambios ajenos. El estado local de CASA queda sin cotejo. Solo permanecen localmente registros y datos sintéticos ignorados por Git. Servidor 8986 y MySQL aislado detenidos. La facturación refleja documentos externos y los conectores siguen en modo de laboratorio. Pendiente aceptación conjunta del corte de Hilo 3 y cualquier autorización de uso real.

> DEC-001. Identifica equipo y Git común, comprueba los pendientes, remoto, rama, SHA, GitHub y Forge de solo lectura. Lee el relevo, sesión, memoria y plan. Preserva el trabajo ajeno y utiliza solo los servicios de laboratorio.
>
> DEC-002. Versiona este informe vivo y registra fecha de Madrid, alcance, resultados y pasos restantes. Publica el punto probado en la rama propia, preserva los trabajos ajenos y evita repetir controles acreditados. Si se interrumpe, registra el punto exacto y los cambios exclusivamente locales.
>
> Primera acción para CASA. Recupera la punta de codex/ubika-u08-portal-hilo6 en un worktree limpio. Coteja su linaje con Hilo 3 y repite el cruce solo donde cambie la base, con una factura compartida por cliente y dos códigos de comprador de operaciones distintas. Mantén fuera de main y Forge el resultado hasta autorización y aceptación conjunta.
