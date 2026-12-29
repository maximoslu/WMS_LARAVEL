# MASTER-2027 · F2 Formación práctica

## Punto de control DEC-002

- Base verificada `4fbc1b0d3c3ccad1086d91de08865dda0a76376a`. Worktree `master-2027-f2`, rama `codex/master-2027-f2`.
- Academia orientará al laboratorio `127.0.0.1:18102` en Servidor_MONGE. Formación conserva el entorno local o testing, la bandera y los permisos existentes. El desarrollo y sus pruebas usarán datos ficticios en un recinto propio.
- Alcance previsto. Conciliar un pedido ficticio con una expedición parcial desde Administración, Almacén y Cliente. Cada práctica comprobará decisiones sucesivas y permitirá reiniciar el avance propio. La validación verificará reintentos, aislamiento por recinto y ausencia de cambios en registros de operación.

## Recorrido entregado

El pedido ficticio `LAB-PED-010` solicita 10 unidades `LAB-CAJA` del lote `LAB-A` y el albarán `LAB-ALB-007` acredita 7. La práctica presenta dos decisiones según el rol y exige acertarlas en orden. Administración mantiene abiertas las 3 unidades pendientes. Almacén detecta una diferencia de lote y confirma la cantidad realmente cargada. El titular de cliente compara las cantidades de su pedido y su albarán. Un error muestra una indicación y conserva el paso. Al terminar aparecen el saldo conciliado y el número de correcciones.

**Reiniciar mi práctica** restablece el avance y las correcciones propios. Una respuesta o un reinicio de una pestaña anterior queda obsoleto. La práctica usa `training_progress` y las restricciones por recinto, rol y módulo de Expedición existentes.

## Repetición en el laboratorio permanente

Desde Servidor_MONGE, **Academia MAXIMO → Prácticas en el laboratorio** lleva a [la instancia 18102](http://127.0.0.1:18102/). Para habilitar la práctica allí, sincronizar la candidata en el checkout del laboratorio, fijar `WMS_TRAINING_LAB_ENABLED=true` en el mapa de entorno de su `bootstrap.php` y conservar `APP_ENV=testing`. Mantener la base ficticia `wms_qa_permanente` y reiniciar sólo el proceso de pruebas para aplicar la configuración. Seleccionar o configurar en **Formación → Asistente** un recinto ficticio con Expedición y usar las cuentas de ensayo con alcance asignado. La prueba dejó el enlace de Academia comprobado y el servicio 18102 intacto. Su respuesta HTTP sin autenticar remite al acceso y no acredita que el nuevo recorrido esté habilitado allí.

## Validación de la candidata

- `TrainingLabTest` y `AcademyTest` en SQLite. Nueve casos aprobados en la ejecución conjunta. La simulación de producción necesitaba un token CSRF válido para alcanzar la comprobación de entorno. Con el ajuste del montaje, el décimo caso pasó con 21 aserciones. Los POST de respuesta y reinicio devuelven 404 en el entorno de producción incluso con la bandera activa y CSRF válido.
- Chrome con base privada en `127.0.0.1:18129`. Los tres perfiles completaron sus dos comprobaciones. En Almacén a 390 px se comprobó la corrección, el reinicio y una respuesta abierta en otra pestaña antes del reinicio. Dos accesos ajenos devolvieron 404. La cuenta delegada de cliente recibió 403.
- La auditoría posterior encontró tres registros propios de formación y cero artículos, pedidos, albaranes, movimientos, partidas o trabajos de packing. Vite compiló 100 módulos. Pint y revisión del diff conformes. El proceso de 18129 quedó detenido.

## Validación integrada · 29/12/2026 15:09 Madrid

El árbol `2102d730e914d4148b49c5e1614e21607826e7e8` reúne F2, QA de caja serializada, I1 y las dependencias actualizadas. `TrainingLabTest|AcademyTest` pasó con **10 pruebas y 456 aserciones** en SQLite con ambas banderas de laboratorio desactivadas al iniciar y en MySQL privado 33187 con ambas activas al iniciar. El foco incluye la denegación de respuesta y reinicio en el entorno de producción con CSRF válido. Vite compiló 100 módulos.

El guion local `LAB/MASTER-2027-F2/verificar-f2-qa001.cjs` se verificó dos veces en 18129, con un acceso ficticio propio. Creó el espacio de QA001 desde Asistente en la primera ejecución y reutilizó el mismo en la segunda. Administración, Almacén y Cliente completaron sus dos comprobaciones. Se verificaron también la corrección, el reinicio, la respuesta obsoleta y el rechazo de un rol ajeno. La auditoría final muestra tres progresos completados y cero filas en las seis tablas de operación consultadas. Los recintos privados 18129 y 33187 quedaron detenidos.

El futuro ensayo de 18102 debe ejecutar el mismo guion con `--qa001` después de sincronizar la candidata y habilitar Formación en el proceso de pruebas. El guion verifica «PRUEBA — SIN VALIDEZ OPERATIVA» antes de leer el fichero privado de acceso, selecciona el cliente y la nave QA001 y usa los permisos ya asignados. Si el ámbito existente carece de Expedición, detiene el ensayo para conservar su configuración. Guarda comprobantes en `LAB/MASTER-2027-F2/evidencias-18102`. Este corte dejó 18102 intacto.

## Inventario práctico · Punto de control DEC-002

Servidor_MONGE, 29/12/2026. Base verificada `87795a53b5ea30799672cef7a846e44ccdf78ba1`, rama `codex/master-2027-f2-recuento` y worktree homónimo. Se mantiene la candidata previa como referencia de expedición parcial.

El caso de ensayo usa las magnitudes ficticias de QA-001. Almacén practica registrar su observación de 129 unidades y mantener independiente la segunda lectura. Administración concilia la diferencia de −8, decide ante la reserva de 130 y comprueba el motivo, titular del ajuste y saldo tras liberar 10 de forma autorizada. Inventario será una opción explícita del Asistente y una práctica de laboratorio con avance y reinicio propios. Los indicadores de cierres operativos conservan sus fuentes vigentes.

### Validación del recuento guiado

Funcional `d22b292570a06ee9b0239ad7b1e87fa88e7afbee`. Administración puede marcar **Inventario** en **Formación → Asistente** para el recinto ficticio con permisos de cliente y nave ya asignados. Almacén recibe un ejercicio de dos pasos con la lectura física y el segundo conteo independiente. Administración recibe tres comprobaciones sobre diferencia, reserva y aprobación motivada. Cliente queda fuera de esta actividad. El código de Formación conserva la bandera y el requisito de entorno local o testing.

- `TrainingLabTest|AcademyTest` en SQLite y MySQL privado 33187, 11 pruebas y 501 aserciones en cada motor. Vite compiló 100 módulos. Pint y revisión del diff conformes.
- Chrome en 18132. Se verificó que el recinto creado anteriormente no ofrecía recuento hasta activar Inventario. La activación conservó Ubicación y Expedición. Administración completó los tres pasos con corrección tras una decisión incompatible con la reserva. Almacén en pantalla de 390 px completó los dos pasos sin ver el saldo teórico ni la reserva. Se comprobó reinicio, respuesta obsoleta y denegación para rol, cliente y recinto ajenos.
- La auditoría dejó dos progresos completados y cero sesiones de recuento operativo, lecturas operativas, reservas, movimientos o partidas. Guion, capturas y conciliación en `LAB/MASTER-2027-F2-RECUENTO`. Los recintos privados 18132 y 33187 quedaron detenidos. El ensayo futuro en 18102 requiere sincronizar esta rama y marcar Inventario en el Asistente del recinto ficticio.

## Entrega conjunta · Expedición parcial e Inventario

Servidor_MONGE, 29/12/2026. `bf943240549bce11f803eff84d0f5ba690bb5243` integra `5478a28a` con la rama `codex/master-2027-f2-recuento`. Vite compiló 100 módulos. `TrainingLabTest|AcademyTest` en MySQL privado 33187, 11 pruebas y 501 aserciones, con Formación e Integraciones activas al iniciar las pruebas.

El guion conjunto está en `LAB/MASTER-2027-F2-CONJUNTA/verificar-f2-qa001.cjs`. Con `--qa001` se limita a 18102, comprueba el marcador de pruebas y lee el acceso ficticio del fichero privado del laboratorio. El Asistente selecciona el cliente y la nave QA001 exactos. Crea el recinto con Expedición e Inventario si falta. Si existe con Expedición, añade sólo Inventario cuando hace falta y comprueba el resto de la configuración. Después completa los tres guiones de Expedición y los dos de Inventario con sus cuentas de ensayo.

Chrome acreditó los dos recorridos de Asistente en bases SQLite privadas, `--ensayo-nuevo` en 18132 y `--ensayo-existente` en 18133. Cada ejecución completó cinco prácticas. En el recinto existente se conservaron el nombre, el dispositivo, Ubicación, Expedición, los reconocimientos y los datos ficticios cargados. Los otros recintos conservaron íntegros sus registros en ambas ejecuciones. La conciliación `LAB/MASTER-2027-F2-CONJUNTA/integridad.json` confirma cinco progresos y cero filas en las cinco tablas de operación consultadas por recinto. 18132, 18133 y 33187 quedaron detenidos.

Tras sincronizar esta candidata y habilitar Formación en el proceso ficticio de 18102, ejecutar el guion conjunto. 18102 queda pendiente de ese ensayo.

## Reubicación · Punto de control DEC-002

Servidor_MONGE, 29/12/2026 16:34 Madrid. Base de GitHub verificada `fd88ca95cf5fd76ec90a780d41fe8cca00562725`, rama `codex/master-2027-f2-reubicacion` y worktree homónimo. F1 contiene la guía «Reubicar mercancía». F2 contiene una comprobación general de «Ubicación y capacidad». El mandato del bloque 12 incluye Reubicación como recorrido práctico.

El ejercicio propone identificar una partida en origen, rechazar un destino cuya altura es insuficiente y conciliar el traslado de 80 unidades conservando lote y matrícula. Usa el módulo Ubicación y los ámbitos actuales de Almacén y Administración. Se comprobarán un error, el avance, la finalización, las respuestas aceptadas por intento, el reinicio y la respuesta tardía. El ensayo utilizará sólo un recinto ficticio con Formación habilitada.

Relevo. DEC-001 coteja la base de GitHub y conserva el recinto permanente. DEC-002 valida el foco de Formación y el guion Chrome, conserva sus evidencias y entrega la rama al coordinador para su integración.

## Reubicación · Validación DEC-002

Servidor_MONGE, 29/12/2026. La práctica «Reubicación de una partida» quedó en el módulo Ubicación en `913c90d64b6b147905af393614307939088ebcf6`. Sus tres decisiones cotejan LAB-LOTE-A y LAB-MAT-01 en LAB-A01, descartan LAB-B02 porque no admite la carga de 1,70 m y verifican en el comprobante ficticio que las 80 unidades conservan su lote y matrícula en LAB-C03. Las comprobaciones de una práctica guiada cuentan las respuestas válidas del intento actual y cuántas requirieron corrección. Reiniciar pone ambos contadores a cero e invalida los formularios del intento anterior.

`TrainingLabTest|AcademyTest` pasó en SQLite en memoria con 19 pruebas y 664 aserciones. Vite compiló 102 módulos. Pint y `git diff --check` pasaron. La regresión incluye acceso de Almacén y Administración, denegación a Cliente y a una nave ajena con Ubicación habilitada, retirada del módulo, correcciones, resultado, reinicio y formulario de revisión anterior.

Chrome completó ambos perfiles en un recinto SQLite ficticio con Formación habilitada en 18137. Almacén hizo cuatro comprobaciones con una corrección, reinició y volvió a completar en tres comprobaciones. Administración completó tres comprobaciones con progreso independiente. Cliente y la nave ajena recibieron 404. La conciliación comparó nueve tablas operativas y la configuración de los dos recintos antes y después. Las tablas permanecieron en cero y sólo se registraron dos progresos formativos. El servidor de ensayo quedó detenido y las peticiones externas estuvieron bloqueadas. El guion `browser-relocation.cjs`, los resultados `resultado.json` e `integridad.json` y las cuatro capturas de escritorio y móvil se guardan en `LAB/MASTER-2027-F2-REUBICACION`. La validación corresponde al recinto aislado. La rama queda entregada para integración.
