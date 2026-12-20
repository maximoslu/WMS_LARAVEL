# OM-016 · Almacén inteligente

## Punto de control inicial · 20/12/2026

Administración / Almacén · TRABAJO. Orden `6e7f0853d308a511d117a26596ecc08b7eaaff7b`, expediente de implantación `7a3d9fa5751d3cef49be024a7d8cde1ac759cab9`. Worktree aislado `C:/Users/jorge/.codex/worktrees/ubika-om016-almacen-inteligente/WMS_LARAVEL`, rama `codex/ubika-om016-almacen-inteligente` y base remota `50f61a1e099c48e461c7897374f1cac1ec75ecb8`. GitHub main cotejado en esa base. Forge 86297324 según el acta de implantación. Principal en `39d4212`, seis cambios seguidos y 3.865 archivos ajenos conservados. CASA pendiente de cotejo en su equipo.

El visor U12 conserva el plano vigente y las revisiones de escenario, con lectura actual de existencias desde el WMS. U13 modela capacidades y viajes bajo supuestos declarados. U11 mantiene reposición y tareas según los contratos operativos existentes. El cambio entre naves ya limpia selección y medidas. El cambio de escenario o revisión de la misma nave muestra una posible mezcla de geometrías si una medición queda a medias. Si falla la nueva consulta, el selector puede seguir indicando la revisión solicitada mientras el lienzo y el editor conservan la anterior. Se acreditarán las dos situaciones antes de modificar el visor. Almacén tendrá una ficha para calibrar geometría, capacidades y recorridos a partir de medidas acreditadas.

Estado inicial documental. Pruebas y corrección pendientes. Laboratorio ficticio reservado en 33846 y 19546. DEC-001, cotejar base, remoto, worktree y pendientes de cada equipo antes de tocar archivos. DEC-002, publicar controles seguros y conservar evidencia y relevo. DEC-003, operar solo en laboratorio aislado. Primera acción exacta, marcar el primer hueco en el plano vigente, seleccionar una distribución distinta y comprobar qué ocurre al pulsar un hueco de la nueva distribución o cuando esta no llega a cargarse.

## Reproducción y corrección

Chrome 159 reprodujo ambas situaciones en la base. En la misma nave ficticia, un hueco del plano vigente y otro del escenario produjeron 2,3 m mezclando dos revisiones. Un GET fallido de la versión 1 dejó visible el lienzo de la versión 2 y su editor. Ambas regresiones del JavaScript real fallaron antes del cambio. La corrección retira plano, ficha, reproducción y editor al seleccionar otra distribución o revisión. Conserva los selectores para que se pueda rehacer la consulta, invalida las medidas al cambiar de geometría y distingue el plano histórico, el vigente y el escenario. El resultado actual de ocupación se sigue leyendo del WMS.

Estado de este punto. Cinco pruebas unitarias del visor conformes después de la corrección. Pendientes Chrome de la candidata, focos SQLite/MySQL, huellas y ficha de calibración. DEC-001, conservar el worktree y los pendientes ajenos. DEC-002, recuperar este punto publicado antes de ampliar pruebas. DEC-003, continuar con MySQL y Laravel ficticios. Primera acción, contrastar en Chrome los 1,7 m correctos al medir dos huecos del escenario y comprobar que el GET fallido deja solo el resultado de error con la geometría y editor ocultos.

## Veredicto de laboratorio y evidencia

Candidata funcional `34fc8bd57b5bb707b827e2e27cfad91b7e7e4769`. Chrome 159 y PHP 8.4.29 con MySQL 8.4.13 propio. El trayecto aparente de 2,3 m entre revisiones desapareció. Al seleccionar de nuevo ambos huecos dentro del mismo escenario, la distancia ortogonal entre sus centros fue de 1,7 m. Un GET controlado con HTTP 503 al pedir la histórica 1 dejó visible el error, conservó la selección para reintentar y retiró el lienzo, la ficha y el editor. Tras restablecer la consulta, se mostró «Plano histórico · versión 1 · existencias actuales de la nave» y se conservó la edición deshabilitada. El rótulo de escenario y revisión acompaña al lienzo cuando el encabezado queda fuera de vista en móvil o en 3D.

- [Medición mezclada en la base](evidencias/om016-visual/base-mezcla-1366.jpg) · [Medición de una sola revisión](evidencias/om016-visual/medicion-valida-1366.jpg).
- [Plano anterior visible tras un fallo en la base](evidencias/om016-visual/base-fallo-1366.jpg) · [Error y controles sin geometría obsoleta](evidencias/om016-visual/revision-fallida-1366.jpg) · [Versión histórica recuperada](evidencias/om016-visual/version-historica-1366.jpg).
- [Lienzo móvil con revisión visible](evidencias/om016-visual/lienzo-390x844.jpg) · [Escenario 3D y ficha de ocupación](evidencias/om016-visual/escenario-3d-1920.jpg).

| Resolución de Chrome | Captura |
|---|---|
| 390×844 | [Móvil](evidencias/om016-visual/escenario-390x844.jpg) |
| 768×1024 | [Tableta](evidencias/om016-visual/escenario-768x1024.jpg) |
| 1024×768 | [Escritorio 1024](evidencias/om016-visual/escenario-1024x768.jpg) |
| 1366×768 | [Escritorio 1366](evidencias/om016-visual/escenario-1366x768.jpg) |
| 1440×900 | [Escritorio 1440](evidencias/om016-visual/escenario-1440x900.jpg) |
| 1536×864 | [Escritorio 1536](evidencias/om016-visual/escenario-1536x864.jpg) |
| 1920×1080 | [Escritorio 1920](evidencias/om016-visual/escenario-1920x1080.jpg) |

Sin desbordamiento horizontal en las siete resoluciones. En Norte ficticia la ficha A-01-01 enlazó al mismo hueco en Stock. Figuraban 73 unidades físicas, 10 reservadas, 63 disponibles y 41 % de un aforo ficticio acreditado de 180 unidades dentro del recinto. El denominador no proviene de la superficie dibujada ni de una proyección U13. El recorrido U15 vuelve a conciliar 141 físicas, 10 reservadas y 117 disponibles para NIMBO, y 480, 120 y 360 para DELTA. Chrome registró cero solicitudes de escritura durante la operación del visor y cero errores JS.

| Prueba | Resultado |
|---|---|
| Visor, acceso, ocupación, capacidad, oleadas y reposición | 37 pruebas y 509 aserciones conformes en cada motor, SQLite y MySQL aislados. |
| Recorrido U15 de ubicación, preparación, expedición y retorno | MySQL 1 prueba y 43 aserciones. |
| JavaScript | 50 pruebas, incluidas las dos nuevas regresiones reproducidas en rojo sobre la base. |
| Vite, Pint y diff | 89 módulos, Pint y diff conformes. Suite general delegada al Maestro en el corte conjunto. |
| Huellas antes y después de Chrome | 10 partidas, 3 reservas, 13 movimientos, 1 matrícula, 60 fichas de capacidad y 4 revisiones de plano, todas idénticas. |

El delta de aplicación se limita a `resources/js/warehouse-visual/index.js`, `resources/views/warehouse-visual/index.blade.php` y `resources/css/warehouse-visual.css`. Los ajustes de escena se consumen desde el visor y conservan el componente 2D/3D ya compartido. La corrección no cambia fuentes de saldo, permisos, contratos HTTP, motores de reposición ni esquema. El ensayo conserva la separación entre medidas ortogonales del plano, recorridos medidos y estimaciones U13.

## Ficha de calibración por nave

**Cabecera para completar.** Nave/código WMS ___ · zona y ámbito de clientes ___ · plano vigente/revisión ___ · escenario de contraste ___ · fecha y hora Madrid ___ · fuente y referencia privada ___ · instrumento y última comprobación ___ · responsable de medida ___ · segundo verificador ___ · firma Almacén ___ · firma Administración ___.

**Estados por dato.** Acreditado con valor, unidad y evidencia. Pendiente sin valor verificado. Desconocido si falta una fuente válida. No aplicable solo con motivo y aprobación registrados. Un campo vacío conduce a revisión manual si el criterio es necesario. El alcance por cliente y nave viene del catálogo autorizado y se coteja físicamente antes de configurar.

| Bloque | Recuperable del WMS | A acreditar en el recinto |
|---|---|---|
| Nave y origen | ID y código de nave, cliente, zonas y versión existente. | Punto fijo, orientación de ejes X/Y/Z, ancho, fondo, altura y cotas en mm, fecha y referencia del levantamiento. |
| Ubicación | Código completo nave/calle/hueco, zona, nivel y estado registrados. | Correspondencia con etiqueta visible, posición X/Y/Z desde origen, dimensiones libres y orientación permitida. |
| Límites | Capacidad y unidad acreditadas si ya existen, bloqueos y cuarentena. | Carga estructural de bastidor y suelo, peso, volumen útil, plazas logísticas, unidades cuando procedan, compatibilidad por familia, equipo, cliente y uso. Fuente estructural competente por separado de la medida geométrica. |
| Ocupación | Partidas, unidades con signo en Stock, matrículas, lote, series, reservas, movimientos y cuarentena dentro del ámbito. | Presencia real y estado por hueco en la misma hora de corte. Comprobar físicamente los huecos compartidos, con suma autorizada y ocultación de detalle de terceros. |
| Recorrido | Pares origen/destino y distancia ortogonal de referencia del plano. | Longitud por tramos transitables, pasos libres, obstáculos, giros, sentido, zonas peatonales, equipo, carga, tiempos de viaje y espera por separado. |
| Reposición | Fuente, destino, mínimo/objetivo, stock disponible y tarea vigente cuando existan. | Umbrales de trabajo, capacidad útil de destino, prioridades, horarios, responsable de excepciones y verificación de una misma tarea por necesidad. |

**Fila de campo reutilizable.** Nave ___ | Calle/hueco ___ | Tipo/uso ___ | X/Y/Z mm ___ | Ancho/fondo/alto útiles mm ___ | Orientación ___ | Carga máxima y unidad ___ | Plazas y unidad ___ | Familias/clientes ___ | Estado por dato ___ | Fuente y fecha ___ | Responsable ___ | Observado ___ | Reservado ___ | Diferencia ___ | Evidencia y resolución ___.

**Fila de recorrido reutilizable.** Nave ___ | Revisión ___ | Origen ___ | Destino ___ | Equipo/carga ___ | Tramos y restricciones ___ | Distancia ortogonal de referencia ___ | Metros transitables medidos ___ | Tiempo de viaje ___ | Tiempo de espera ___ | Estado/diferencia ___ | Evidencia y firma ___.

## Ensayo operativo y condiciones de aceptación

1. Administración y Almacén eligen un ámbito nominal por nave y una muestra que incluya hueco libre, reservado, ocupado, bloqueado, cuarentena y compartido si existe. Registran la hora de corte, los responsables y la versión de referencia. Se recupera el catálogo autorizado sin editar capacidades de producción.
2. Almacén coteja códigos y etiqueta, mide los puntos fijos y huecos representativos y registra equipo, restricciones y fuentes. Una segunda persona revisa discrepancias y cualquier límite estructural. Admite valores en blanco con estado explícito.
3. Preparar una revisión de escenario en el recinto de ensayo mediante la plantilla JSON existente en mm. Contrastar 2D, 3D, niveles y ubicaciones con un segundo operador. Seleccionar una revisión histórica y volver a vigente. Usar el caso ficticio conocido de 2,3 m mezclados frente a 1,7 m de referencia en el escenario para verificar que un cambio de revisión cancela la medición. La geometría estimada del escenario no acredita dimensiones reales.
4. Cotejar cada hueco de la muestra entre detalle, Stock y comprobación física al mismo corte. Separar físico, disponible, reservado, bloqueado y retenido. Revisar casos con reservas y datos de capacidad desconocidos con Administración. Registrar cada diferencia, el movimiento autorizado que la justifica o la suspensión del ensayo.
5. Medir a pie o con el equipo autorizado un tramo entre origen y destino, incluidas restricciones y espera. Comparar distancia de plano con metros transitables y tiempo real. Usar la longitud medida, su fuente y el equipo como insumos diferenciados en U13. Las jornadas de contraste mantienen sus conjuntos prospectivo y retrospectivo. Dirección y Almacén fijan tolerancias antes de emplear estimaciones para decidir.
6. Ensayar una reposición ficticia desde reserva hacia un destino acreditado. Preparar un caso bloqueado, cuarentena o exceso y verificar que se remite a revisión. Si se ensaya una tarea física, usa el circuito U11 autorizado y conserva una conciliación independiente. El visor y el escenario siguen sin crear operaciones.
7. Firmar conformidad si códigos, unidades, geometrías, capacidades, distancias, roles y conciliación se pueden seguir desde evidencia hasta WMS. Detener ante ubicación sin correspondencia, límite estructural sin acreditar, ocupación sin explicar o ruta insegura. El clásico conserva su uso durante cualquier preparación. Administración aprueba el ámbito, Almacén acredita medidas y procedimiento y Dirección autoriza de forma separada la activación del piloto.

## Relevo verificable

TRABAJO y worktree de OM-016 preservados, seis cambios seguidos y 3.865 archivos ajenos en el principal. Laravel y MySQL propios detenidos, puertos 19546 y 33846 libres. Se retiraron las credenciales efímeras del archivo local de ensayo. Guiones, logs y huellas sintéticas permanecen en la carpeta privada `lab`, fuera del repositorio. Main remoto cotejado en `50f61a1e099c48e461c7897374f1cac1ec75ecb8`. Forge 86297324 acreditado por el Maestro en la implantación consolidada. OM-016 pasa al laboratorio conjunto y queda abierta la aceptación física; el piloto necesita autorización separada. CASA no fue verificable. [Acta de implantación](https://github.com/maximoslu/WMS_LARAVEL/blob/7a3d9fa5751d3cef49be024a7d8cde1ac759cab9/docs/research/UBIKA_IMPLANTACION_CONSOLIDADA.md#acta-productiva--20122026--administración--trabajo).

DEC-001, recuperar desde CASA o TRABAJO el SHA remoto de esta rama después de cotejar equipo, origen y pendientes, conservando el principal. DEC-002, partir del expediente y mantener el control de continuidad antes de cambiar datos. DEC-003, conservar la prueba en laboratorio hasta aprobar el ámbito de campo. La primera acción siguiente es elegir con Almacén una nave concreta, copiar su catálogo por ámbito para la ficha y fijar punto de referencia, muestra y responsables sin guardar mediciones supuestas.
