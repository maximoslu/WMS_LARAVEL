# OM-012 · Almacén guiado y PDA

## Punto de control inicial · 20/12/2026, 11:29 Madrid

Administración / Almacén · TRABAJO. La rama `codex/ubika-om012-almacen-pda` parte exactamente de `3947f5f9af1fa2987ab704124aa622ecd39179d4`. `origin/main` estaba en `f18d2c585c1badbc84b8633d50441fb182f8dcca` en la apertura. Forge 86290232 procede del acta OM-009. El Hilo Maestro gestiona el cotejo y la promoción OM-010. El checkout principal en `39d4212` conserva seis cambios seguidos ajenos. CASA queda sin acceso desde TRABAJO.

El Benchmark 02 distingue PDA y adopción física (16), confirmación idempotente (17), picking y faltantes (18), packing y expedición (19–20), oleadas y reposición (21–23), cross-docking (24), recuentos, trazabilidad y devoluciones (27–29). Se reutilizan las pruebas y puertas existentes. El primer cotejo identifica señales de lectura contradictorias en la UI de recepción y rechazo ambiguo cuando el escáner repite una etiqueta. Se comprobarán con Chrome antes de modificar el código. Aprobación de usuarios, dispositivos, Wi-Fi, etiquetas, ubicaciones físicas y operación real siguen siendo condiciones del piloto.

**Estado.** Documento inicial. Worktree separado, dependencias copiadas desde la candidata OM-010 con los locks cotejados. Laboratorio previsto en loopback 33832/19532, sin producción ni datos reales. Pendiente acreditar y corregir lectura, comprobar el circuito, ejecutar la validación focal y general, y publicar las capturas con la matriz de siete resoluciones.

**Continuidad.** DEC-001, verificar origen y preservar los pendientes del checkout. DEC-002, recuperar este punto y mantener evidencia por resultado. La primera acción es ensayar una lectura de artículo ajeno y una repetición de serie en la recepción PDA ficticia.

## Validación de laboratorio · 20/12/2026, Administración / TRABAJO

- En la referencia de partida, una lectura de otro artículo mostraba «Código capturado» junto al escáner y dejaba el rechazo real bajo el formulario de recepción. En Chrome a 390×844, con el lector centrado y enfocado, el rechazo empezaba en la coordenada vertical 1386. El motivo ahora aparece en 456, a 9 px del lector y visible **sin otro gesto ni desplazamiento**. El campo queda enfocado, el código de artículo sigue vacío y la confirmación queda deshabilitada.
- Una lectura admitida indica que toca revisar unidades y estado físico. Una serie que ya está presente en la línea informa de la repetición sin duplicarla. Se mantiene la revisión de fechas y el reinicio existente de datos ligados al lote al cambiarlo. El escáner prepara el borrador. Durante las siete verificaciones visuales de rechazo y las lecturas válida y repetida, se observaron cero solicitudes de escritura y cero errores JavaScript.
- Tras revisar dos unidades, el foco pasa a «Confirmar entrada y contabilizar». En Chrome se interrumpió primero la solicitud antes de que llegara a PHP. La consulta devolvió comprobante vacío. Se reintentó con el mismo UUID y se interrumpió solo la respuesta, tras el HTTP 200 del servidor. La segunda consulta recuperó el comprobante original y mostró «Cerrar tarea» como siguiente acción. Dos intentos del navegador, una petición efectiva de confirmación, un movimiento +2 y dos unidades en `stock_pallets`. Las demás partidas, reservas y movimientos conservaron sus huellas.
- Se reejecutó el guion HTTP de OM-003/005, copiado en lectura y con SHA-256 `c68d16a8f4b2011818f4bc0064f001e47f0874dbf5fd39f7593052c4ea7c95ac`. Encadena entradas 3 + 3 + 2, reservas por procedencia, PDA, packing, manifiesto y salidas 5 + 2. Cierra con una serie física, cero reservas y libro `+3,+3,−5,+2,−2`. Comprueba rechazo por exceso y por serie ajena y reproducción sin duplicado. El foco de ubicación guiada y el balance de ubicación, preparación, expedición, ajustes y devolución se cubren por separado con los ensayos de puesta en hueco y el recorrido sintético U15. NIMBO conservó 141 físicas, 10 reservadas y 117 disponibles en el escenario conciliado, DELTA 480/120/360.
- Alcance de código en `resources/js/receipt-pda/terminal.js` y regresión en `tests/Unit/js/receipt-pda-terminal.test.js`. Se mantiene el formulario y el lector de 50 px, con botones principales de 52 px. El estado junto al lector usa el canal accesible ya asociado al campo. La fuente del saldo sigue siendo `stock_pallets`. La candidata usa las puertas, contratos de confirmación, permisos, API y migraciones de su base.

### Evidencia Chrome 159 de laboratorio

| Resolución | Rechazo visible bajo el escáner |
|---|---|
| 390×844 | [Antes](evidencias/om012-pda/base-390x844.jpg) · [Candidata](evidencias/om012-pda/candidata-390x844.jpg) |
| 768×1024 | [Candidata](evidencias/om012-pda/candidata-768x1024.jpg) |
| 1024×768 | [Candidata](evidencias/om012-pda/candidata-1024x768.jpg) |
| 1366×768 | [Candidata](evidencias/om012-pda/candidata-1366x768.jpg) |
| 1440×900 | [Candidata](evidencias/om012-pda/candidata-1440x900.jpg) |
| 1536×864 | [Candidata](evidencias/om012-pda/candidata-1536x864.jpg) |
| 1920×1080 | [Candidata](evidencias/om012-pda/candidata-1920x1080.jpg) |

En todas las resoluciones se examinó visualmente la pantalla y se cotejó que el ancho del documento coincidía con el viewport, que el motivo estaba visible y que el lector conservaba el foco con la entrada seleccionada. Laravel sirvió el build Vite con MySQL aislado y datos ficticios. El navegador bloqueó solicitudes externas. [Serie repetida](evidencias/om012-pda/serie-repetida-390x844.jpg) · [Comprobante tras la interrupción](evidencias/om012-pda/recuperacion-390x844.jpg).

### Benchmark 02 · correspondencia por capacidad

| ID | Situación acreditada en OM-012 | Diferencia abierta |
|---|---|---|
| 05 | Foco, estado anunciado y siete resoluciones en recepción. | Tiempo por operación, lector y accesibilidad física comparable. |
| 13 | Rechazo a la vista. Parciales, excesos y daños conservan el circuito probado. | Ensayo real de parcial, exceso, faltante y caída. |
| 14 | Foco MySQL para cuarentena, pruebas de retención y de alcance. | Validación de la liberación con responsables y mercancía autorizada. |
| 15 | Foco de ubicación, destinos erróneos y cuarentena. | Capacidades de huecos y recorrido medidos. |
| 16 | El artículo erróneo deja de aparecer como aceptado en la posición visible del lector. | Android, gatillo de lector y ritmo reales. |
| 17 | GS1 repetido en navegador sin duplicar, mismo UUID ante dos cortes y carreras MySQL. | Veinte dobles lecturas y cinco cortes por dispositivo, cámara/lector y etiquetas reales. |
| 18 | Regresiones de picking, faltantes y reserva. | Piloto con respaldo físico y circuito clásico disponible. |
| 19 | Packing incluido en recorrido HTTP y foco MySQL. | Pesos, impresora y bulto rechazado en puesto. |
| 20 | Manifiesto y dos salidas parciales en el recorrido HTTP. | Carga, firma y entrega con equipos y procedimiento acordados. |
| 21 | Se conserva el flujo existente de oleadas. | Automatización por cortes reales, alcance OM-014. |
| 22 | Regresiones del flujo de zonas, cubetas y oleadas en laboratorio. | Rendimiento multizona con dotación y cubetas físicas. |
| 23 | Foco de reposición y PDA en laboratorio. | Mínimos, prioridades y volumen de reposición real, alcance OM-014. |
| 24 | Cross-docking con series originales, picos y palés revalidado. | Piloto después del circuito estándar. |
| 25 | Se conserva el contrato de configuración por perfil. | Versiones, visibilidad y reglas acreditadas para cada perfil real. |
| 26 | Se conservan las plantillas y validaciones existentes. | Destinatario B2B y homologación externa de etiquetas. |
| 27 | Recuentos y ajuste en el foco MySQL y el circuito U15. | Conteo cíclico y aceptación por Almacén. |
| 28 | Libro, series y reservas conciliados con tres parciales. | Ensayo de campo y contraste comparable. |
| 29 | Conservada y comprobada la devolución con retención y decisión. | Grado B y alta de referencia reacondicionada sin requisito acreditado. |
| 55 | El recorrido ficticio y las capturas pueden reutilizarse en formación. | Medición de autonomía, tiempo y apoyo requerido en puesto. |
| 59 | Se conserva el alcance de las modalidades clásicas y el negativo exclusivo en el foco sintético. | Firma por perfil y nave, partidas reales y aceptación de Almacén/Administración. |
| 60 | El rechazo local y la serie duplicada quedan a la vista del operario. | Flujo de enlace etiqueta-producto y puesto mixto, equipo y datos de muestra autorizados. |

La mejora de interacción PDA queda acreditada en laboratorio. Las clasificaciones del Benchmark 02 y las tareas maestras conservan el estado anterior. OM-013 depende de las tarifas, evidencias de operación y aceptación económica. OM-014 depende de ventanas de corte, mínimos, rutas físicas y observación de carga. OM-015 depende de proveedor, etiquetas, sandbox y homologación de transportista, ERP y emisor.

### Punto de reanudación del piloto

Preparar un aviso ficticio con una línea de artículo y dos unidades, código GS1 de laboratorio, lote `00LOTE` y una ubicación acreditada en el ámbito piloto. Provisionar el dispositivo y un PIN en la misma nave. Abrir la recepción en Chrome, iniciar el paso, leer un artículo ajeno, repetir una serie válida y comprobar el motivo sin desplazar la pantalla. Revisar la línea y confirmar de forma explícita. Interrumpir primero la conexión antes del envío y luego después de que se persista la respuesta, conservando el UUID. Comparar partidas, reservas y libro antes y después. Probar primero en recinto aislado, llevar el guion a Android autorizado y registrar número de lecturas, reintentos, tiempo, gestos y discrepancias. El piloto requiere aprobación por nave y perfil, acceso individual, cotejo de saldos, vía clásica de retorno y firma de Almacén y Administración.

### Resultados y cierre del corte

| Verificación | Resultado |
|---|---|
| Laravel general, PHP 8.4.29 y SQLite | 1.392 aprobadas y 13.972 aserciones. Una omisión heredada de faltantes según el expediente OM-010. |
| MySQL 8.4.13 aislado, focos operativos y perfiles clásicos | 74 pruebas y 1.732 aserciones. Incluye la ubicación y disponibilidad exacta de EDELVIVES, expediciones parciales, y déficit exclusivo de TI-AUTOMOTIVE sin extenderlo a otro cliente. |
| Carreras InnoDB de recepción y exclusividad PDA | 2 pruebas y 23 aserciones. Los arneses se ejecutaron desde copias locales cambiando solo puerto del recinto y rutas a los workers. Se mantuvieron las guardas de loopback, esquema exacto y entorno de pruebas. |
| Recorrido HTTP OM-003/005 | 1 prueba y 172 aserciones por motor en SQLite y MySQL. |
| Conciliación del escenario sintético U15 | 1 prueba y 43 aserciones en MySQL. |
| JavaScript, Vite, Pint y diff | 48 pruebas conformes, 89 módulos de Vite, Pint y diff conformes. La nueva regresión se reprodujo en rojo en la base antes de pasar en la candidata. |

GitHub main se cotejó directamente en `3947f5f9af1fa2987ab704124aa622ecd39179d4`. El Maestro acreditó la promoción independiente OM-010 a Forge 86292287, PHP 8.4.29, 128 migraciones aplicadas y cero pendientes, 16 respuestas de salud HTTP 200 y conciliación de 7.014 filas en nueve tablas, con EDELVIVES y TI-AUTOMOTIVE coincidentes y puertas cerradas. OM-012 permanece en su rama de laboratorio. [Despliegue cotejado por el Maestro](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86292287).

El checkout principal y los cambios ajenos permanecen fuera del cruce. CASA sigue sin acceso desde esta sesión. Laravel y MySQL propios se detuvieron y quedaron libres los puertos 19532 y 33832. Se retiraron el estado de sesión y las credenciales efímeras del ensayo. Los guiones y medidas sintéticas permanecen en la carpeta local `lab`, fuera del repositorio. La siguiente acción de CASA es recuperar la rama publicada y cotejar su propio estado antes de preparar el piloto físico con Almacén.

## Aceleración · Recuperación de la vista tras confirmar · 20/12/2026

Administración / TRABAJO. Rama `codex/ubika-aceleracion-pda`, worktree aislado en `C:/Users/jorge/.codex/worktrees/ubika-aceleracion-pda/WMS_LARAVEL`. Base remota OM-012 `06b2e4fe8fe93f86e3949016c5510daa67a1e410`, main cotejado `3947f5f9af1fa2987ab704124aa622ecd39179d4`. Forge 86292287 según OM-010. Principal TRABAJO `39d4212`, seis cambios seguidos y 3.865 archivos ajenos conservados. CASA pendiente de cotejo en su equipo.

El flujo actual retira el UUID de confirmación al recibir el comprobante, antes de actualizar la ficha. Si falla esa lectura inmediata, el mensaje indica que la acción se guardó y conserva la ficha de edición anterior, sin acceso directo a la recuperación desde el propio mensaje. El ensayo utilizará una PDA ficticia en Chrome y recibo real en Laravel sobre MySQL local. Puertos exclusivos 19536 y 33836. Este punto contiene solo el expediente. Pendientes reproducción, corrección, regresiones y evidencia.

DEC-001 · Identificar CASA o TRABAJO y cotejar GitHub, el worktree y los pendientes antes de tocar archivos. DEC-002 · Recuperar la rama publicada y este expediente, preservar trabajo ajeno, publicar un punto antes de las pruebas prolongadas y registrar el relevo. DEC-003 · Usar un recinto ficticio exclusivo. Primera acción, dejar que Laravel confirme una entrada sintética y provocar un fallo solo al pedir el estado de la tarea. Comprobar si la ficha queda obsoleta y ofrece únicamente lectura en la recuperación.

**Punto funcional.** Chrome 159 y Laravel con MySQL reprodujeron el defecto en la base. El HTTP 200 de la confirmación acreditaba dos unidades y falló solo la lectura de la tarea. A 390×844, el envío anterior seguía al alcance del operario. La candidata conserva el UUID reconocido hasta refrescar la ficha y, si falla esa lectura, enfoca «Consultar estado». El formulario anterior queda oculto y la recuperación solo puede consultar el servidor. Chrome lo verificó antes y después de recargar la página, durante desconexión y reconexión y en las siete resoluciones. Un POST de confirmación y un movimiento +2. Las huellas de las demás partidas, reservas y movimientos coinciden. El operario cerró la tarea desde la ficha recuperada. Vite 89, Node 48 y diff conformes. Quedan suite Laravel, focos, carrera, regresión con respuesta de confirmación perdida y expediente visual.

**Continuación exacta.** DEC-001, cotejar el equipo y recuperar esta rama sin desplazar otros worktrees. DEC-002, partir de este punto publicado antes de continuar las pruebas y volcar las métricas y capturas al expediente. DEC-003, conservar las puertas y usar MySQL/Laravel ficticios. Primera acción, contrastar recuperación de UUID con el POST no recibido y después con respuesta perdida, y terminar validación de la vista refrescada.

### Evidencia de recuperación del terminal

Chrome 159, PHP 8.4.29 y MySQL 8.4.13 en loopback con datos ficticios. El corte controlado afectó únicamente la consulta GET de la ficha después de recibir el comprobante válido del POST. Antes del cambio, el operario seguía viendo «Confirmar entrada y contabilizar» habilitado en el formulario antiguo, incluso con la operación ya persistida. En la candidata, el navegador conserva la confirmación reconocida durante la recuperación, enfoca «Consultar estado» y oculta la acción de reenvío. La recarga conserva esa distinción en la misma sesión de pestaña. Si su almacenamiento está deshabilitado, la recuperación preparada en memoria dura hasta que se recarga la página.

| Resolución | Evidencia |
|---|---|
| 390×844 | [Base tras el fallo](evidencias/aceleracion-pda/base-390x844.jpg) · [Consulta de estado](evidencias/aceleracion-pda/candidata-390x844.jpg) |
| 768×1024 | [Consulta de estado](evidencias/aceleracion-pda/candidata-768x1024.jpg) |
| 1024×768 | [Consulta de estado](evidencias/aceleracion-pda/candidata-1024x768.jpg) |
| 1366×768 | [Consulta de estado](evidencias/aceleracion-pda/candidata-1366x768.jpg) |
| 1440×900 | [Consulta de estado](evidencias/aceleracion-pda/candidata-1440x900.jpg) |
| 1536×864 | [Consulta de estado](evidencias/aceleracion-pda/candidata-1536x864.jpg) |
| 1920×1080 | [Consulta de estado](evidencias/aceleracion-pda/candidata-1920x1080.jpg) |

En todas las resoluciones se revisó visualmente la pantalla, se verificó la ausencia de desplazamiento horizontal y se comprobó que el botón visible quedaba dentro del viewport. El botón mide 60 px de alto en móvil y 44 px en las demás resoluciones. Se comprobó el foco inicial y que desconectar y reconectar Chrome no muestra un reenvío. Tras recargar la página y volver a fallar el GET, un toque en «Consultar estado» recuperó la ficha al restablecer la consulta. La recuperación no repitió el POST. El cierre de tarea fue una acción posterior explícita. [Ficha recuperada](evidencias/aceleracion-pda/recuperada-390x844.jpg) · [Tarea cerrada](evidencias/aceleracion-pda/cerrada-390x844.jpg).

Se ensayó aparte el caso en que se pierde la respuesta de confirmación, sin cambiar el protocolo U04.5. El primer envío cortado antes de llegar al servidor devolvió comprobante vacío. El reintento reutilizó el UUID y Laravel guardó el comprobante. Se ocultó la respuesta y se consultó el comprobante persistido. Dos envíos del navegador y un solo POST de confirmación en Laravel. [Comprobante tras perder la respuesta](evidencias/aceleracion-pda/recuperacion-390x844.jpg).

Conciliación para la mejora, 2 → 4 físicas, libro 2 → 4 y 1 → 2 movimientos del artículo ficticio. Para la prueba separada de respuesta perdida, 4 → 6 físicas, libro 4 → 6 y 2 → 3 movimientos. En las dos comparaciones quedaron idénticas las huellas de las demás partidas, todas las reservas y todos los movimientos ajenos. El cambio está acotado a `resources/js/pda-terminal.js`. Los endpoints, las condiciones de idempotencia, las puertas y la fuente de saldo `stock_pallets` se conservan.

El guion reproducible de Chrome utiliza una tarea PDA de recepción pendiente con dos unidades, operario y dispositivo de la nave ficticia, y bloquea la navegación externa. Confirmar con el formulario, permitir HTTP 200 al POST y abortar las dos lecturas GET siguientes de esa tarea. Probar desconexión y reconexión, recargar la pestaña, permitir el GET solo al pulsar «Consultar estado», y comprobar que el único POST posterior corresponde al cierre de tarea. Comparar el saldo y el libro antes y después por artículo. Los dos guiones de navegador y los recuentos se conservaron en la carpeta privada `lab`, fuera del repositorio. La aceptación con PDA física, lector, cámara, etiquetas y datos de almacén autorizados sigue pendiente.

Los focos de recepción, terminal PDA, preparación, packing, ubicación, cuarentena, reposición y recuento pasaron 32 pruebas y 960 aserciones por motor en SQLite y MySQL. Las dos carreras MySQL de recepción y exclusividad PDA suman 23 aserciones, con las guardas originales de entorno y esquema y el puerto exclusivo adaptado en las copias del ensayo. Vite 89, Node 48, Pint y diff conformes. La suite general Laravel pasó 1.392 pruebas y 13.972 aserciones en SQLite, con una omisión heredada.

Laravel y MySQL propios detenidos, puertos 19536 y 33836 libres. Identidad de sesión y credenciales efímeras del ensayo retiradas. Principal TRABAJO cotejado de nuevo con seis archivos modificados y 3.865 sin seguimiento, todos ajenos a la rama. Main remoto directamente cotejado en `3947f5f9af1fa2987ab704124aa622ecd39179d4`. Forge 86292287 según el expediente OM-010. CASA pendiente de cotejo en su equipo.
