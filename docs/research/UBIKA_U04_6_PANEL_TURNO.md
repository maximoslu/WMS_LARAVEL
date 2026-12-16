# U04.6 · Preparación del panel de turno — Hilo 3

Madrid: 15/12/2026 17:52

## Control 1 · Administración / TRABAJO

DEC-001. GitHub main 2fc3a60056a2ef34da6860756a01608e479e0c9c y Forge 85871771 completado desde main, con verificación propia. Encargo U04.6 recuperado en 7d62bb7. TRABAJO principal sigue en 39d4212 con seis cambios versionados y archivos sin seguimiento preservados. Estado local de CASA sin comprobar. Worktree de Hilo 3 vinculado en C:/Users/jorge/.codex/worktrees/ubika-u04-6-hilo3/WMS_LARAVEL.

DEC-002. Se autoriza la preparación de consultas y una demostración navegable de escritorio. Avance acreditado de partida 22/91. Primera acción técnica: reutilizar TaskAccess para consultas de Administración, controlar ámbitos cliente/nave y probar con datos sintéticos. Puertos exclusivos 18446 (HTTP) y 33446 (MySQL), ambos en loopback. Rama de preparación, sin integración en main ni despliegue. Saldo no visible.

DEC-003. Principal GPT-6.2 Sol alto: consultas, permisos, laboratorio, integración y publicación de rama. Vista en worktree independiente con razonamiento medio. Pruebas focalizadas en otro worktree con razonamiento alto. Cada participante modifica archivos distintos. Asignación automática, capacidad, proximidad, escrituras, PDA y escaneo quedan pendientes de la integración U04.3–U04.5.

## Control 2 · Consultas y laboratorio

El controlador requiere Administración activa y las consultas parten de TaskAccess. Los seis estados y la vigencia comparten filtros e instante de consulta. La carga recoge tareas abiertas por operario. El router local de demostración utiliza la consulta real con SQLite ficticio y se limita a loopback. La ruta de acceso normal del WMS devuelve 404 en el router de demostración. MySQL 8.4.13 escucha en el puerto exclusivo 33446 y se aplicaron 86 migraciones de forma aditiva.

Próxima acción: integrar la vista y las pruebas focalizadas, ejecutar la matriz SQLite/MySQL y comprobar navegación y capturas. U04.6 continúa en preparación.

Madrid: 15/12/2026 17:56.

## Control 3 · Preparación funcional verificada

### Panel y contrato

- Administración activa y Superadmin según las reglas vigentes de U04.1 y U04.2. Se reutilizan TaskAccess::actor y TaskAccess::visible. Para Administración se exige un par habilitado de cliente y nave, también en naves compartidas. Superadmin mantiene su alcance habitual de clientes y naves compatibles y activos. El catálogo del filtro solo lista valores de tareas visibles. Responder a un identificador ajeno devuelve una selección vacía, sin mostrar datos del otro ámbito.
- Los seis estados son excluyentes. Pendiente es la tarea pendiente sin responsable. Asignada es la pendiente con responsable. Las otras cuatro categorías reflejan en curso, pausa, incidencia y cierre. La vigencia usa la fecha de caducidad de U04.2 en un único instante de consulta. Si la fecha coincide con el instante, la toma se considera vencida. Las tareas cerradas figuran sin toma. El panel solo expone el vencimiento y el estado de vigencia.
- El tiempo mostrado son minutos transcurridos desde el primer inicio hasta el cierre o la consulta e incluye pausas. Una tarea bloqueada muestra el motivo del último evento de incidencia. La carga suma tareas abiertas por operario. Incluye activas, bloqueadas y tomas vigentes o vencidas del filtro aplicado. El alcance temporal se limita a ese cálculo de actividad. El calendario de turnos queda pendiente de la integración.
- La lista se ordena por prioridad, fecha de alta e ID. Los totales cubren toda la selección. Tareas y carga tienen paginadores independientes de 30 filas. Las consultas y agregaciones se ejecutan en la base de datos. El controlador y la vista se incorporarán al circuito web cuando se autorice la integración.
- La demostración registra su única vista en un router de laboratorio, reconoce solo loopback y usa una copia SQLite de datos ficticios. El router sirve el logo de MAXIMO y el favicon. Las solicitudes al router se limitan a la demostración y sus recursos estáticos. El cambio funcional consta de consultas, controlador y vista, con el esquema de U04.1 y U04.2.

### Evidencias

| Comprobación | Resultado |
| --- | --- |
| SQLite en memoria | 6 pruebas y 202 aserciones |
| MySQL 8.4.13 en Docker local, puerto 33446 | 6 pruebas y 202 aserciones. 86 migraciones aplicadas con migrate |
| Permisos, consistencia y volumen | Actores anónimos e inactivos, Administración, Almacén, cliente y Superadmin. Ámbitos cruzados, filtros manipulados, vencimiento en el instante exacto, motivo vigente y consultas sin escrituras. Cola ficticia de 1.041 tareas con orden y consulta acotada. Paginación separada con 61 responsables |
| Chrome de prueba, 1440 × 980 | 44 tareas ficticias en dos páginas, filtro de cuatro bloqueadas, motivo desplegable, carga filtrada, limpieza de filtros y logo cargado. Sin errores JS. HTTP 404 para acceso a la ruta de login del WMS y 405 para POST al panel |
| Validación de cambios | Pint en los cinco archivos PHP, plantilla Blade renderizada y git diff --check |

[Captura del resumen y filtros](evidencias/u046-panel/01-resumen.png) · [Captura de incidencias y carga filtrada](evidencias/u046-panel/02-incidencias-carga.png)

### Reproducción en un worktree limpio

Preparar dependencias de Composer desde el repositorio. La demostración y las pruebas arrancan solo con su configuración aislada. El archivo SQLite se genera en storage/framework/cache y queda fuera de Git.

~~~powershell
php tests/Support/u046-board-demo.php --seed
php -S 127.0.0.1:18446 -t public tests/Support/u046-board-demo.php
~~~

Abrir http://127.0.0.1:18446/panel-turno. El filtro Estado → Bloqueadas muestra cuatro tareas. Abrir la primera incidencia, ir a Carga de trabajo y comprobar los responsables. Limpiar para volver a la lista completa. En SQLite de demostración los vencimientos y el tiempo evolucionan con el reloj local. Las pruebas PHP congelan el instante.

~~~powershell
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
php vendor/bin/phpunit --bootstrap tests/Support/bootstrap-u046-synthetic.php tests/Feature/ShiftBoardTest.php
~~~

Para repetir en MySQL, usar otro terminal y el contenedor dedicado wms-u046-hilo3-mysql. Si existe, arrancarlo con docker start wms-u046-hilo3-mysql. Si aún no existe, crearlo con el comando siguiente para la base ficticia. El bootstrap comprueba el host, el puerto y el nombre de la base antes de aplicar migraciones.

~~~powershell
docker run --name wms-u046-hilo3-mysql --publish 127.0.0.1:33446:3306 --env MYSQL_ALLOW_EMPTY_PASSWORD=yes --env MYSQL_ROOT_HOST=% --env MYSQL_DATABASE=wms_u046_synthetic --detach mysql:8.4
docker exec wms-u046-hilo3-mysql mysql -uroot -N -e 'SELECT VERSION();'
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'mysql'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '33446'
$env:DB_DATABASE = 'wms_u046_synthetic'
$env:DB_USERNAME = 'root'
$env:DB_PASSWORD = ''
php vendor/bin/phpunit --bootstrap tests/Support/bootstrap-u046-synthetic.php tests/Feature/ShiftBoardTest.php
docker stop wms-u046-hilo3-mysql
~~~

### Estado y primera acción

Preparación publicada en codex/ubika-u04-6-hilo3. El avance formal sigue en 22/91 (24,18 %), U04 2/6. Main seguía en 2fc3a60 durante la verificación. Forge 85871771 fue cotejado al iniciar. U04.6 sigue abierta. El worktree principal de TRABAJO conserva los seis archivos versionados y demás cambios locales previos. Los datos sintéticos, dependencias y cachés del laboratorio quedan locales y se pueden regenerar. El estado local de CASA queda por comprobar.

Pendientes para el encargo de integración: U04.3–U04.5 verificadas, navegación y autorización productivas, asignación por capacidad, rol y prioridad, concurrencia de adjudicación, proximidad con geometría acreditada si existe, y validación de cierre con dos terminales, código incorrecto, reconexión e incidencia en oficina. El siguiente responsable debe comparar la rama de preparación con el main que resulte de U04.5 y revisar el contrato de consulta antes de modificar rutas o integrar escrituras.

### Texto de relevo para la integración cuando se autorice

> DEC-001. Antes de modificar archivos, identifica el equipo por la carpeta y el repositorio. CASA usa D:/dev/WMS_LARAVEL y TRABAJO usa C:/DEV/WMS_LARAVEL_PORTATIL. Si estás en una carpeta aislada, identifica su origen. Revisa el último informe de relevo, el área y la tarea en curso para evitar duplicidades. Comprueba los cambios pendientes, el remoto, la rama y el commit local. Actualiza las referencias remotas, comprueba el último commit compartido y compara la base local, GitHub y el despliegue de Forge. Indica qué está sincronizado, qué solo existe en cada equipo y qué no se ha podido verificar. Si falta trabajo del otro equipo, conserva sus archivos y pide el relevo verificado. Aísla la tarea sobre la base correcta y comprueba el entorno local de pruebas. Al terminar, devuelve equipo, rama, commit publicado, estado de Forge, pendientes locales y siguiente acción para el otro equipo.
>
> DEC-002. Lee AGENTS.md y reserva capacidad para este relevo. Publica controles en la rama de desarrollo y anota archivos, pruebas, resultados, pendientes y primera acción en el informe, SESSION_LOG.md, memoria y resumen compartido. Con saldo visible o comunicado, prepara el relevo al 20 %, detén desarrollo al 10 % y entrega el informe inmediato al 5 %. Si se interrumpe el trabajo, conserva los cambios ajenos, publica el avance revisado en la rama y aplica el formato de relevo del proyecto. Mantén fuera de main el código incompleto.
>
> DEC-003. Principal GPT-6.2 Sol alto. Distribuye consultas, permisos y reglas al carril técnico, vista al carril de interfaz y volumen, permisos y concurrencia al de pruebas, en worktrees separados y con un único responsable de integrar y desplegar. Alcance exclusivo U04.6. Primera acción: verificar que U04.3, U04.4 y U04.5 estén cerradas, cotejar su main con Forge, leer este informe de la rama codex/ubika-u04-6-hilo3 y comparar el contrato de lectura publicado contra la base vigente. Reutiliza el panel y sus pruebas. Cierra la asignación y el recorrido con dos terminales solo con encargo autorizado y con evidencias. No adelantes U05.

Madrid: 15/12/2026 18:00. Administración / TRABAJO.

## Control 4 · Candidata de integración · Administración / TRABAJO

DEC-001. Recuperado 89cf7ea limpio en el worktree de Hilo 3. GitHub main ac1b7dc y Forge 85874659 cotejados directamente. U04.3 cerrada. U04.4 consta como preparación publicada; U04.5 queda en Hilo 1. Avance acreditado 23/91. Conservar también los registros de main. TRABAJO principal 39d4212 con seis cambios versionados y demás pendientes preservados. CASA sin verificación propia.

DEC-002. Publicar candidata funcional en la rama existente y registrar resultados. Reserva de puertos 18446 y 33446 para el laboratorio de U04.6. Primera acción: integrar navegación y comandos de Administración reutilizando las barreras del motor, y contrastar las fuentes de capacidad y distancia. Promoción condicionada a los cierres de U04.4 y U04.5 y a una ventana exclusiva. Saldo no visible.

DEC-003. Principal GPT-6.2 Sol alto. Consultas, comandos y unión en el worktree de Hilo 3. Vista y pruebas en carriles aislados. El relevo DEC-001/002/003 anterior conserva el protocolo para continuar desde CASA o TRABAJO. Este control fija el punto de partida sobre ac1b7dc, sin incorporar código de las entregas pendientes.

Madrid: 16/12/2026 06:11.

## Control 5 · Panel administrativo y comandos integrados

La navegación de Nave abre el panel con autenticación y rol mínimo de Administración. Los ámbitos del motor protegen listado, detalle y escrituras. La pantalla de gestión presenta carga abierta por operario habilitado para el par cliente y nave, y solicita motivo al reasignar. Los cambios se delegan a TaskCommands con la versión y UUID originales. El panel verifica vigencia y pasos físicos inciertos bajo el mismo bloqueo de tarea. Conserva los recibos existentes.

La capacidad admite límites por cliente, nave y operario acompañados de una referencia acreditada. El parámetro queda vacío en la candidata. La recomendación exige límites acreditados para el conjunto elegible y plazas libres. La asignación manual sigue disponible en los estados autorizados. Las ubicaciones de la base no aportan distancias acreditadas. U04.4 y U04.5 conservan su circuito.

SQLite y MySQL 8.4.13 pasaron la focalizada ShiftBoardTest y OperationalTasksTest, 21 pruebas y 496 aserciones cada uno. Próxima acción: verificar el recorrido del navegador, capturas y carrera multiproceso en MySQL. Publicación de candidata en la rama de Hilo 3. Avance formal 23/91.

Madrid: 16/12/2026 06:18.

## Control 6 · Candidata verificada para la ventana de integración

La candidata reutiliza el panel de 89cf7ea y añade las tres rutas de Administración bajo /gestion/panel-turno, accesibles desde Nave. Las consultas y agregaciones comparten los filtros. Los contadores cubren todas las páginas y el listado conserva prioridad, antigüedad e ID como orden estable. La incidencia y el paso físico pendiente se consultan en la propia página de tareas. Las opciones de asignación y sus cargas se obtienen mediante una única consulta agrupada por operario dentro del par habilitado.

El formulario obliga a seleccionar a un operario de Almacén habilitado. El cambio de responsable exige motivo. El motor revalida el rol y ámbito del destino, registra el evento y conserva el recibo del UUID. El panel verifica versión, toma vigente y acción física iniciada bajo bloqueo de la fila. Una tarea bloqueada requiere resolver su incidencia. El panel no contiene acciones de confirmación de inventario ni de resolución física.

config/shift_board.php admite por cliente, nave y operario un máximo de tareas abiertas y una referencia acreditada. El dato es consultivo. Si todas las capacidades elegibles están acreditadas, la recomendación favorece menor ocupación relativa, luego menos tareas abiertas e ID. Un cupo cero o lleno queda fuera de la recomendación. Falta acreditar capacidades reales en este proyecto y el parámetro queda vacío. La interfaz mantiene la vía manual autorizada. Las ubicaciones existentes no acreditan distancias entre puntos de trabajo y la interfaz señala esa limitación. El tiempo del panel sigue siendo tiempo transcurrido desde el inicio registrado.

### Pruebas y capturas de la candidata

- SQLite y MySQL 8.4.13, 21 pruebas y 496 aserciones cada uno entre ShiftBoardTest y OperationalTasksTest. El laboratorio MySQL quedó con 88 migraciones aplicadas mediante migrate. Las pruebas incluyen 1.041 tareas, paginación con 61 responsables, ámbitos cruzados, CSRF, versiones, reintentos, incertidumbre física y capacidad con y sin parámetros.
- Dos carreras en MySQL 8.4.13 con procesos independientes. Dos gestores y UUID distintos produjeron una asignación y un 409. Dos envíos con el mismo UUID devolvieron el mismo recibo y un solo evento. Para reproducir, con las variables del MySQL dedicado de esta guía, ejecutar php tests/Support/run-shift-board-concurrency-mysql.php.
- Chrome con 44 tareas ficticias a 1440 × 980. Filtro de bloqueadas, bloqueo de formulario ante incidencia, POST sin token rechazado, asignación, reasignación con motivo y aviso de operación guardada. Pint y revisión del diff correctos.
- [Panel](evidencias/u046-panel/03-candidata-panel.png) · [Asignación manual](evidencias/u046-panel/04-asignacion-manual.png) · [Tarea con incidencia bloqueante](evidencias/u046-panel/05-bloqueo.png).
- La demostración se inicia con los comandos anteriores (puerto 18446). La URL de la candidata es http://127.0.0.1:18446/gestion/panel-turno. Gestionar una tarea ficticia pendiente y comprobar la reasignación desde su detalle. El SQLite dedicado, la clave local de sesión de la demostración y las dependencias del laboratorio quedan bajo storage/framework/cache en TRABAJO. El contenedor MySQL dedicado usa el puerto 33446.

### Relevo de integración

Candidata publicada en codex/ubika-u04-6-hilo3. Cotejo de partida main ac1b7dc y Forge 85874659. U04.3 cerrada. U04.4 queda en Hilo 2 y U04.5 en Hilo 1. Faltan sus cierres acreditados y una ventana exclusiva antes de integrar U04.6. Avance acreditado 23/91 (25,27 %), U04 3/6. CASA sigue sin contraste local. TRABAJO conserva los seis cambios versionados y demás pendientes de su copia principal 39d4212.

> DEC-001. Antes de modificar archivos, identifica el equipo por la carpeta y el repositorio. CASA usa D:/dev/WMS_LARAVEL y TRABAJO usa C:/DEV/WMS_LARAVEL_PORTATIL. Si estás en una carpeta aislada, identifica su origen. Revisa el último informe de relevo, el área y la tarea en curso para evitar duplicidades. Comprueba los cambios pendientes, el remoto, la rama y el commit local. Actualiza las referencias remotas, comprueba el último commit compartido y compara la base local, GitHub y el despliegue de Forge. Indica qué está sincronizado, qué solo existe en cada equipo y qué no se ha podido verificar. Conserva los cambios ajenos y aísla la tarea sobre la base correcta. Comprueba el entorno local de pruebas antes de usarlo. Al terminar, devuelve equipo, rama, commit publicado, estado de Forge, pendientes locales y siguiente acción para el otro equipo.
>
> DEC-002. Lee AGENTS.md y el control 6. Publica el punto inicial y los avances significativos con fecha Madrid, rama, archivo, pruebas, resultados y siguiente acción. Actualiza informe vivo, sesión, memoria y resumen compartido. Aplica 20 % preparar, 10 % detener y 5 % informar cuando el saldo sea visible o el usuario lo comunique. Si hay interrupción, deja los cambios revisados y el relevo autónomo en desarrollo.
>
> DEC-003. Principal GPT-6.2 Sol alto. Coordina cambios, vista y pruebas en carriles aislados. Responsable único de integración y Forge. Primera acción exacta en CASA o TRABAJO: verificar en el resumen compartido los cierres de U04.4 y U04.5 y la ventana exclusiva. Consultar el contrato y pruebas publicados en codex/ubika-u04-6-hilo3. Actualizar la candidata con main vigente a través de un worktree limpio. Validar el recorrido conjunto con dos terminales, código incorrecto, reconexión y recepción de incidencia en oficina. Ejecutar suite general, MySQL, build y revisión del diff antes de promover. Conservar los pilotos desactivados y verificar Forge y el estado productivo. Actualizar el plan solo tras acreditar el cierre de U04.6.

Madrid: 16/12/2026 06:22. Administración / TRABAJO.

## Control 7 · Aceptación integral autorizada · Administración / TRABAJO

DEC-001. Candidata 117f2076e1c693a49984f20df5073a878ea96cef recuperada limpia en su worktree de TRABAJO. Referencias actualizadas. GitHub main ac1b7dc y Forge 85874659 cotejados directamente. U04.4 4554e37 y U04.5 f546991 publicadas en desarrollo. Sus relevos las mantienen abiertas. TRABAJO principal 39d4212 con seis cambios versionados y demás pendientes preservados. Estado local de CASA no verificable desde TRABAJO.

DEC-002. Se autoriza la prueba de aceptación en laboratorio de U04.6. Primera acción: preparar una prueba con dos terminales, código inválido, pérdida simulada de respuesta, recibo, saldo, incidencia y resolución en oficina. Ejecutar contra las capacidades disponibles y aislar la comprobación que requiere el comprobante consultable de U04.5. Usar solo datos ficticios. El despliegue depende de los dos cierres productivos y la ventana exclusiva. Avance acreditado 23/91. Saldo no visible.

DEC-003. Perfil de trabajo GPT-6.2 Sol alto si está disponible. Hilo 3 conserva candidato, pruebas y documentación de aceptación. U04.4 y U04.5 mantienen sus ramas y sus responsables. El relevo DEC-001/002/003 del control 6 sigue vigente para la futura integración. Este control fija el punto de reanudación exacto en 117f207 sobre ac1b7dc.

Madrid: 16/12/2026 06:54.

### Guion ejecutable de aceptación

La prueba U04ShiftAcceptanceTest usa dos operarios, dos dispositivos y dos sesiones de navegador distintas autenticadas con PIN. También ejerce Administración con ámbito y otra cuenta sin habilitación. El escenario normal se ejecuta en SQLite y MySQL. La variante del grupo u04-integral requiere el adaptador de escaneo y la ruta de comprobantes. Si falta uno de esos componentes, PHPUnit la omite y la opción --fail-on-skipped impide dar por superada la puerta de cierre.

| Paso | Comprobación esperada |
| --- | --- |
| 1–2. Toma A y competidor B | Una sola toma y un solo evento. B recibe 404 en el terminal después de que la tarea quede asignada a A y no puede consultar su comprobante |
| 3. Código ajeno | 422, misma versión, sin evento de confirmación ni movimiento. Tras el rechazo, el EAN original conserva sus dos ceros iniciales |
| 4–5. Retirada y pérdida de respuesta | Ejecutar una salida ficticia con 200 unidades iniciales, un palé de 100 y un único apunte de inventario. Entregar la solicitud de confirmación al servidor y descartar la respuesta en la prueba |
| 6–7. Recuperación | Consultar el comprobante por el UUID original en la variante integral y comparar con el resultado del evento inmutable. Repetir el envío con el mismo UUID y comprobar que el recibo coincide, el saldo queda en 100 y solo existe un movimiento |
| 8. Incidencia en oficina | Filtrar Bloqueadas y comprobar el motivo. El operario recibe 403 en el panel y Administración sin el par habilitado recibe 404 |
| 9. Resolución y relevo | Denegar reasignación mientras la incidencia siga abierta. Administración documenta la revisión con el comando operativo de resolución. Denegar mientras la toma sea vigente, comprobar que aparece en Vencidas al cumplir la caducidad y reasignar con motivo. B toma la tarea pausada y conserva autor, confirmación y movimiento de A |

Para reproducir el recorrido en la base disponible, seleccionar el esquema de aceptación en lugar del de las carreras. Crear primero wms_u046_acceptance en el contenedor dedicado wms-u046-hilo3-mysql (loopback 33446). Usar el bootstrap aditivo documentado, con APP_ENV testing. Con SQLite, usar memoria. Los ensayos de carreras crean filas ficticias que se conservan en su propio esquema wms_u046_synthetic.

~~~powershell
php vendor/bin/phpunit --bootstrap tests/Support/bootstrap-u046-synthetic.php --filter '(U04ShiftAcceptanceTest|ShiftBoardTest|OperationalTasksTest)'
~~~

En la candidata conjunta, la puerta de cierre por API es este comando. Debe pasar con cero omisiones después de acreditar U04.4 y U04.5.

~~~powershell
php vendor/bin/phpunit --bootstrap tests/Support/bootstrap-u046-synthetic.php --group u04-integral --fail-on-skipped
~~~

El recorrido de navegador conjunto se hace en laboratorio con dos contextos independientes y la oficina en un tercero. Usar lector simulado por teclado para enviar el código erróneo, el EAN con ceros y un GS1 ficticio del conjunto de U04.4. Cotejar que la lectura no confirma por sí sola. En la primera confirmación física, el interceptor del navegador debe enviar el POST una vez al laboratorio y cortar la entrega de su respuesta al cliente después del commit. Al reconectar, el terminal debe consultar el comprobante con el mismo UUID y mostrar el resultado original. Cotejar el aviso de estado pendiente, el motivo recibido en oficina y el apunte único en el libro. El código de prueba PHP descarta la respuesta después del POST y verifica el contrato HTTP. La interrupción del transporte y su representación en pantalla quedan para este recorrido de navegador. La aceptación con PDA, lector y cámara reales se registra aparte.

### Resultado del control 7 y relevo

- SQLite y MySQL 8.4.13 finalizaron cada uno con 22 pruebas superadas y 559 aserciones. La variante integral con lectura dedicada del comprobante quedó omitida en ambos motores por las dependencias abiertas. La prueba base confirmó un solo movimiento, saldo final de 100 unidades, un recibo recuperado por reenvío del UUID y el relevo de A a B tras resolución y vencimiento.
- Las dos carreras MySQL se repitieron correctamente. Dos gestores produjeron una asignación y un conflicto 409. Dos envíos con el mismo UUID devolvieron el mismo recibo y un solo evento. La primera pasada MySQL de la focalizada encontró cinco registros ficticios previos de concurrencia en el esquema de carreras. Se repitió sobre wms_u046_acceptance con migraciones aditivas y las 22 pruebas pasaron.
- La focalizada incluye los estados, prioridades, carga, filtros, ámbitos, auditoría, vencimientos y contadores de ShiftBoardTest. La cola de 1.041 tareas y los 61 responsables mantienen orden, paginación independiente y cantidad acotada de consultas. Pint y revisión del diff superados. El MySQL exclusivo quedó detenido.
- En la comprobación de dependencias, U04.4 y U04.5 seguían publicadas en desarrollo y abiertas. Producción seguía en ac1b7dc y Forge 85874659. U04.6 se publica como candidata de Hilo 3, con avance acreditado 23/91 (25,27 %), U04 3/6. La promoción, suite general, build final y controles productivos corresponden a la ventana tras los cierres de Hilo 2 y Hilo 1.

> DEC-001. Antes de modificar archivos, identifica el equipo por la carpeta y el repositorio. CASA usa D:/dev/WMS_LARAVEL y TRABAJO usa C:/DEV/WMS_LARAVEL_PORTATIL. Si estás en una carpeta aislada, identifica su origen. Revisa el último informe de relevo, el área y la tarea en curso para evitar duplicidades. Comprueba los cambios pendientes, el remoto, la rama y el commit local. Actualiza las referencias remotas, comprueba el último commit compartido y compara la base local, GitHub y el despliegue de Forge. Indica qué está sincronizado, qué solo existe en cada equipo y qué no se ha podido verificar. Conserva los cambios ajenos, aísla la tarea sobre la base correcta y comprueba el entorno local de pruebas. Al terminar, devuelve equipo, rama, commit publicado, estado de Forge, pendientes locales y siguiente acción para el otro equipo.
>
> DEC-002. Lee AGENTS.md y el control 7. Conserva las evidencias del panel y las 22 pruebas por motor de la base ac1b7dc. Registra el punto inicial y cada avance significativo en el informe vivo, sesión, memoria y resumen compartido. Publica el progreso revisado en la rama. Con saldo visible o comunicado, prepara relevo al 20 %, detén desarrollo al 10 % y entrega el informe al 5 %. Si hay interrupción, deja el relevo autónomo y preserva los trabajos ajenos.
>
> DEC-003. Principal GPT-6.2 Sol alto si está disponible. Hilo 3 es titular de U04.6. Primera acción exacta en CASA o TRABAJO: verificar en los relevos y Forge los cierres productivos de U04.4 y U04.5, y confirmar la liberación de la ventana por HILO 1. Actualizar codex/ubika-u04-6-hilo3 sobre el main acreditado. Ejecutar U04ShiftAcceptanceTest con el grupo u04-integral y --fail-on-skipped, además del recorrido de navegador, focalizadas, suite general, MySQL aislado, build, Pint y diff. Con la ventana exclusiva y todos los controles conformes, publicar a través de GitHub y Forge. Verificar SHA activo, salud, autorizaciones, cola y scheduler solo mediante lecturas. Mantener pilotos desactivados, PDA, lector y cámara físicos pendientes, y capacidad y geometría sin valores no acreditados. Actualizar a 26/91 solo al verificar U04.4, U04.5 y U04.6. U05 conserva su encargo separado.

Madrid: 16/12/2026 06:59. Administración / TRABAJO.

## Control 8 · Ventana exclusiva y candidata conjunta

Administración / TRABAJO. HILO 1 liberó la ventana con U04.5 verificada. Se cotejaron 31cec50 / Forge 85923047 y el cierre de U04.4 en 6a2eb6b / Forge 85922078. HILO 3 registra la toma de ventana en el expediente. Avance acreditado 25/91. El trabajo de U04.6 se integra en su rama sobre 31cec50. Se conservaron ambas caras de los conflictos documentales. Los módulos de escaneo y confirmación quedan según la base ya desplegada. La carpeta principal 39d4212 conserva sus pendientes y CASA queda sin acceso.

Primera acción: ejecutar el grupo u04-integral sin omisiones, focalizadas, SQLite general, regresión MySQL, Node, Vite, navegador y diff. PHP y MySQL aislados con migración aditiva. El criterio de promoción y comprobaciones de solo lectura consta en el relevo DEC-001/002/003 anterior. Saldo no visible.

Madrid: 16/12/2026 07:18.

## Control 9 · Evidencia conjunta antes de promover

Árbol de aplicación c2d72b0 sobre el cierre acreditado 31cec50. API u04-integral sin omisiones, 1 prueba y 67 aserciones. MySQL 8.4.13 321 pruebas y 3.064 aserciones, incluido el caso de aceptación. Dos carreras de oficina superadas. Node 32/32 y Vite 77 módulos. Pint y revisión del diff frente a 31cec50 correctos. SQLite general en ejecución. Avance acreditado 25/91 y ventana reservada a HILO 3.

Chrome con dos contextos de PDA a 390 px y un tercero de oficina a 1440 px, datos ficticios. A tomó la tarea. B recibió 404 y el código incorrecto 422. Enter capturó GS1 sin confirmar. En la retirada, el POST llegó al servidor y la prueba cortó la respuesta después del commit. La pantalla mostró estado pendiente. Consultar estado recuperó por GET el UUID original y la misma respuesta. Se acreditó un movimiento y 100 unidades restantes antes y después del relevo. La incidencia llegó al filtro Bloqueadas. Oficina denegó el cambio hasta resolverla y vencer la toma, y aplicó la reasignación autorizada. El vencimiento se simuló en la base ficticia.

[Recuperación en PDA](evidencias/u046-panel/06-recuperacion-pda.png) · [Incidencia recibida en oficina](evidencias/u046-panel/07-incidencia-integrada.png).

Primera acción: recoger la suite general y resolver cualquier fallo antes de confirmar la publicación. Cotejar aún la base 31cec50 / 85923047 y la ventana. Después del despliegue, comprobar SHA, salud, autorizaciones, cola, scheduler y ausencia de pilotos mediante lecturas.

Madrid: 16/12/2026 07:23.

## Control 10 · Comprobaciones aprobadas y promoción U04.6

SQLite general 1.170 pruebas y 9.274 aserciones, sin fallos ni omisiones. La primera pasada arrancó en paralelo a Vite y obtuvo un fallo de manifiesto en Accesos. La repetición completa con el manifiesto disponible aprobó las 1.170 pruebas sobre el mismo árbol funcional. API estricta 1/67 sin omisiones, MySQL 321/3.064, dos carreras, navegador, Node 32/32, Vite 77, Pint y diff acreditados. MySQL y servidor de navegador detenidos. Se verifican ventana de HILO 3 y base 31cec50 / Forge 85923047. Se promueve por avance rápido desde la candidata de desarrollo. Avance formal 25/91 hasta la comprobación en producción.

Primera acción tras la promoción: verificar despliegue completado y SHA activo en Forge, comprobaciones públicas y autorización en lectura, cola, scheduler y recuentos de habilitaciones. Al acreditar U04.6, actualizar ambos planes y el expediente a 26/91 y liberar la ventana. Hardware, capacidades y geometrías quedan pendientes de aceptación.

Madrid: 16/12/2026 07:29.

## Control 11 · Cierre técnico y productivo de U04 · HILO 3

Administración / TRABAJO. U04.6 desplegada y verificada por avance rápido desde 31cec50 hasta 7414d1d65e6204fd0f047ea504fe94ecaa75583c. [GitHub main](https://github.com/maximoslu/WMS_LARAVEL/commit/7414d1d65e6204fd0f047ea504fe94ecaa75583c) · [Forge 85923777, Desplegado](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85923777). Forge ejecutó la activación del sitio y no encontró migraciones pendientes. U04.4 quedó acreditada previamente en 6a2eb6b / 85922078 y U04.5 en 31cec50 / 85923047.

El [diagnóstico de solo lectura 15533438](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15533438) comprobó el SHA en el directorio current, tres rutas con autenticación y rol mínimo Administración, seis programas Laravel, conexión de cola database y cero trabajos pendientes o fallidos. También devolvió cero tareas, pasos, eventos, ámbitos habilitados, PDA activas y sesiones PDA activas. Se comprobaron el [worker en ejecución](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/processes/background-processes) y el [scheduler instalado cada minuto](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/processes/scheduler). /up, /login y /terminal-pda devolvieron 200. Las dos consultas del panel sin sesión devolvieron 401. Se mantuvieron desactivados los pilotos y la verificación productiva se hizo en lectura.

SQLite general 1.170 pruebas y 9.274 aserciones. El primer pase encontró el manifiesto sin terminar y la repetición completa con el build instalado pasó. MySQL 8.4.13 321 pruebas y 3.064 aserciones, grupo integral SQLite 1/67 sin omisiones, dos carreras MySQL, Node 32/32, Vite 77 módulos, Pint y diff comprobados. Chrome verificó el envío confirmado con pérdida de respuesta posterior al commit, la recuperación del mismo UUID, la incidencia en oficina y la reasignación tras revisión y vencimiento, con saldo 100 y un solo movimiento. Las pruebas usaron datos ficticios. El laboratorio propio está detenido.

Avance acreditado **26/91 (28,57 %), U04 6/6**. Las pruebas de PDA, lector y cámara físicos quedan pendientes de aceptación de Almacén y Administración. Cupos y distancias quedan pendientes de acreditar. El panel mantiene la asignación manual autorizada. U05 conserva su encargo separado. HILO 3 libera la ventana exclusiva tras verificar la release.

DEC-001. TRABAJO principal C:/DEV/WMS_LARAVEL_PORTATIL en 39d4212 con seis cambios versionados y demás pendientes ajenos preservados. Worktree U04.6 independiente. CASA sin verificación propia. Los datos ficticios, preparación del navegador y dependencias de laboratorio quedan locales en el worktree de TRABAJO, bajo storage/framework/cache y en su contenedor MySQL. GitHub conserva código, prueba reproducible, capturas e informe.
DEC-002. Se actualizan el plan maestro, plan de ejecución, memoria, registro y expediente compartido en el cierre documental. Saldo no visible.
DEC-003. Primera acción para CASA o TRABAJO: hacer fetch preservando su copia, cotejar 7414d1d / Forge 85923777 y leer control 11 de codex/ubika-u04-6-hilo3. La siguiente intervención de aceptación usa el circuito acordado con ambos equipos y los datos ficticios. La eventual habilitación de un piloto requiere su circuito operativo.

### Relevo para aceptación física

> DEC-001. Antes de modificar archivos, identifica el equipo por la carpeta y el repositorio. CASA usa D:/dev/WMS_LARAVEL y TRABAJO usa C:/DEV/WMS_LARAVEL_PORTATIL. Si estás en una carpeta aislada, identifica su origen. Revisa el último informe de relevo, el área y la tarea en curso para evitar duplicidades. Comprueba los cambios pendientes, el remoto, la rama y el commit local. Actualiza las referencias remotas, comprueba el último commit compartido y compara la base local, GitHub y el despliegue de Forge. Indica qué está sincronizado, qué solo existe en cada equipo y qué no se ha podido verificar. Conserva los cambios ajenos, aísla la tarea sobre la base correcta y comprueba el entorno local de pruebas. Al terminar, devuelve equipo, rama, commit publicado, estado de Forge, pendientes locales y siguiente acción para el otro equipo.
>
> DEC-002. Lee AGENTS.md y el control 11. Actualiza el informe, la sesión, la memoria y el expediente con archivos, pruebas, resultados y primera acción. Publica el progreso revisado en la rama y conserva el relevo autónomo. Con saldo visible o comunicado prepara relevo al 20 %, detén desarrollo al 10 % y entrega el informe al 5 %.
>
> DEC-003. Verifica primero GitHub main 7414d1d y Forge 85923777. Reutiliza el recorrido conjunto y su evidencia. Cuando Dirección encargue la aceptación física, coordina Administración y Almacén para probar PDA, lector y cámara en su circuito autorizado y registrar equipo, fechas y resultados. Conserva pendientes los cupos y geometrías hasta su acreditación. Termina en la aceptación de U04.

Madrid: 16/12/2026 07:33.
