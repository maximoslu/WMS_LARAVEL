# OM-010 · Estabilización y calidad visual del WMS

## Punto inicial · 20/12/2026, 10:52 Madrid

Administración / TRABAJO. Repositorio `maximoslu/WMS_LARAVEL`. El checkout principal sigue en `39d4212` con seis cambios y 3.865 archivos ajenos sin seguimiento. La rama `codex/ubika-om010-estabilizacion` parte de `f18d2c585c1badbc84b8633d50441fb182f8dcca` en un worktree separado. CASA no está accesible desde esta sesión. Main remoto y Forge **86290232** coinciden. PHP **8.4.29** cotejado en Forge. [Implantación OM-009](https://github.com/maximoslu/WMS_LARAVEL/blob/9f6aa783853358bcc8c74d9dbee3a1687bd9d6cc/docs/research/UBIKA_HILO_MAESTRO_OM009.md) · [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86290232)

Operación, clientes/economía y rendimiento trabajan en worktrees separados. El Maestro centraliza ajustes visuales y validación general. Se reutilizan las evidencias productivas OM-009 de **128 migraciones y cero diferencias**. Este control no acredita todavía los recorridos ni la revisión visual de OM-010.

**Reanudación.** DEC-001, identificar equipo, remoto, worktree y punta publicada y preservar los cambios ajenos. DEC-002, continuar desde esta rama y publicar checkpoints. Preparar laboratorio ficticio, medir Chrome antes de editar y priorizar problemas reproducibles de presentación. La implantación queda fuera de esta orden.


## Punto de control · pruebas y línea base visual

- Matriz operativa en MySQL 8.4.13, **419/3.360**. Se ejercitaron artículos, entradas, pedidos, preparación, carga, expedición, EDELVIVES, TI-AUTOMOTIVE, reservas y conciliación por partida.
- Clientes y economía en SQLite, **176/1.835**. Portal, roles, aislamiento, albaranes, documentos privados, DECA, informes y facturación. Auditoría de búsqueda, filtros, paginación, bandeja de 1.041 tareas, agenda y puertas avanzadas, **58/1.021 por motor**.
- Dos deltas validados e integrados. En Stock, los agregados internos medidos pasan de 9 a 4 consultas; resumen 59/437 por motor. En reposición automática de laboratorio, 20 reglas con un gestor inactivo pasan de 61 a 42 consultas totales, sin trabajos ni movimientos; regresión 3/45 por motor. Se conserva la revalidación central de cada regla.
- Chrome renderizó **126 casos de pantallas** y **39 casos suplementarios** del portal, menú, buscador y formularios. Todos respondieron 200. La primera pasada contabilizó como errores las conexiones de fuentes externas abortadas por el laboratorio. El arnés posterior excluye esos bloqueos deliberados y conserva fallos propios de JS y recursos locales.
- Se reprodujeron tres problemas de presentación. La marca UTF-8 de un componente crea una separación de 47 px antes de la ruta. En Stock a 390 px, las acciones ocupan 441 px y la cabecera 171 px. A 1920 px, el bloque de transporte de Entradas mide 255 px de ancho en una superficie de 1.636 px. Las correcciones visuales siguen locales mientras se ejecuta la comparación. Vite **89 módulos**, JavaScript **47 pruebas**, Pint y diff conformes.

**Siguiente comprobación.** En TRABAJO, validar el segundo render, revisar capturas comparadas y consolidar la suite Laravel. Forge sigue en la base OM-009. Los hilos de auditoría trabajaron con datos ficticios. El corte definitivo se publicará únicamente en la rama OM-010.

## Cobertura funcional

| Área | Evidencia y alcance |
| --- | --- |
| Artículos, entradas, pedidos, preparación, carga y expedición | Regresiones MySQL con altas, edición, reservas, packing, confirmación y transporte. Se conservó el tratamiento histórico de EDELVIVES y la excepción exclusiva de TI-AUTOMOTIVE. |
| Stock, inventarios, calidad, devoluciones y ubicación | Recuento, cuarentena, matrículas, traslados, bloqueos y saldo por partida en la matriz operativa. Ajustes de presentación en filtros y recuentos. El resumen de Stock reutiliza agregados dentro de la misma consulta autorizada. |
| Documentos, albaranes, DECA, informes y economía | Evidencia de permisos y de procesos clásicos, exportación, facturación y custodia con datos ficticios. El intercambio real y las homologaciones conservan sus pendientes. |
| Administración, usuarios, roles y portal | Aislamiento multicliente y acceso clásico comprobados en laboratorio. Se usaron perfiles autorizados ficticios para abrir las pantallas opcionales. Se probaron también las puertas cerradas por defecto. |
| Búsqueda, filtros y paginación | Focos por motor y recorrido real de teclado. El diálogo ajusta su altura al espacio descontando sus márgenes. Escape devuelve el foco. La búsqueda conserva el código, el orden y el ámbito. |
| Colas, agenda e integraciones | En el ejercicio con puertas cerradas no hubo trabajos ni movimientos. En la producción OM-009, Forge muestra el worker WMS en ejecución y `schedule:run` configurado cada minuto. El registro de cola vacía y sin fallos recientes corresponde a OM-009. |

## Correcciones de presentación

- La ruta de navegación elimina una fila de espaciado generada por una marca UTF-8. A 1024 px y al ampliar la interfaz, el nombre y el rol permanecen accesibles en la navegación y dejan espacio a las acciones de cabecera. Los títulos operativos y sus acciones usan filas independientes cuando el ancho es insuficiente.
- Stock organiza sus acciones en una cuadrícula compacta en móvil y adapta los filtros al ancho disponible. Los botones de Stock en pantalla estrecha mantienen 44 px de altura y admiten varias líneas.
- El bloque de transporte de Entradas ocupa la fila completa. Chrome verifica que el vehículo propio y el transportista externo aparecen según la modalidad elegida. Conserva los nombres de campos, el selector y la validación del servidor.
- Recuentos, Devoluciones, Calidad y Preliquidación conservan los filtros y acciones dentro de la pantalla. Las tablas anchas se desplazan dentro de su contenedor.
- La suite general inicial reveló que dos naves ficticias podían recibir el mismo código aleatorio. La prueba de integración ya declara el código de la nave excluida. El alcance comprobado y el código de aplicación se conservan.

## Reproducción visual

Preparar una instancia MySQL exclusiva en loopback con el esquema de la rama y los seeders `U15OperationalLabSeeder` y `U15OperationalReplaySeeder`. Para mostrar las rutas optativas de esta matriz, habilitar en esa instancia desechable las puertas de portal, preparación guiada y Dirección. Conservar configuración ordinaria de desactivación al probar compatibilidad de release.

Con Python y Playwright disponibles fuera del repositorio, pasar las cuentas sintéticas por `OM010_VISUAL_USER`, `OM010_VISUAL_CLIENT` y `OM010_VISUAL_PASSWORD`. Ejecutar `python tests/Support/om010-visual.py --url http://127.0.0.1:19530 --output <directorio-de-evidencias> --assert-layout`. El arnés usa Chrome instalado, contextos desechables y peticiones restringidas al puerto de laboratorio. Mide siete resoluciones al 100 %. Para 125 % y 150 % reduce el viewport CSS y aumenta el factor de escala a 1440 × 900. Se comprueba el reflujo equivalente de la interfaz, sin usar el control de zoom del menú de Chrome. El contraste medido cubre los textos seleccionados de cabecera, menú, acciones de Stock y buscador.

## Validación final · 20/12/2026, Administración / TRABAJO

- **Chrome 159 y Playwright 1.66.1.** 252 renderizados de 32 casos de pantalla e interacción. Todos respondieron HTTP 200. Cero desbordamientos de página, elementos fuera del contenedor previsto, solapamientos detectados o errores locales de JavaScript y carga. Pasaron 30 comprobaciones de interacción, incluidos los cuadros de búsqueda y descarga, el retorno de foco y el selector de transporte. La relación mínima de contraste medida fue **5,885:1** en la muestra instrumentada. La medición conserva el desplazamiento interior de las tablas anchas. Un favicon cancelado al navegar y las fuentes externas bloqueadas por el recinto se excluyen del recuento de fallos locales. [Matriz de mediciones](evidencias/om010-visual/matriz.csv).
- **Laravel y SQLite.** 1.392 aprobadas y 13.972 aserciones en 305,69 s, sin fallos. Una omisión heredada de `PickingShortageCountsTest`, que usa un esquema con el contrato de faltantes sin migrar. La ejecución inicial detectó la colisión del fixture de naves. Un arranque intermedio se detuvo por falta de las carpetas temporales de Laravel. La repetición sobre un almacenamiento local inicializado y con el fixture corregido produjo el resultado final.
- **MySQL 8.4.13.** 419 pruebas y 3.360 aserciones de operación clásica en 145,903 s en el Hilo de Operación. Tras consolidar la candidata se repitieron 102/1.075 en 73,17 s para Stock, búsquedas, transporte e integraciones y 7/220 en 52,14 s para devoluciones, cuarentena y economía. La matriz de rendimiento de 58/1.021 y los focos de 59/437 y 3/45 por motor corresponden a sus respectivos cambios y pueden solaparse con las demás cifras.
- **Conciliación y efectos.** Las sumas de comprobación de siete tablas de laboratorio coinciden entre el control previo y el posterior a la última matriz Chrome. Incluyen partidas, reservas, movimientos, matrículas, entradas, pedidos y expediciones. El esquema mantiene 128 migraciones. El foco de reposición midió cero trabajos y movimientos, y se conservaron los controles de permisos, alcance y módulos optativos.
- **Build y revisión.** JavaScript 47/47, Vite 89 módulos, Pint sobre los cinco PHP del diff de aplicación y pruebas, y `git diff --check` conformes. El árbol no añade migraciones ni cambios a los locks de dependencias, configuración de release o reglas de stock.

### Capturas comparativas

| Caso | Antes | Después | Medición o defecto acreditado |
| --- | --- | --- | --- |
| Stock móvil, 390 × 844 | [Antes](evidencias/om010-visual/stock-movil-antes.jpg) | [Después](evidencias/om010-visual/stock-movil-despues.jpg) | Cabecera 171 → 120 px. Acciones 441 → 246 px. Separación de la ruta 47 → 12 px. |
| Stock escritorio, 1024 × 768 | [Antes](evidencias/om010-visual/stock-1024-antes.jpg) | [Después](evidencias/om010-visual/stock-1024-despues.jpg) | Títulos y botones separados, filtros en cuatro columnas de tamaño útil. |
| Entradas, 1920 × 1080 | [Antes](evidencias/om010-visual/entrada-antes.jpg) | [Después](evidencias/om010-visual/entrada-despues.jpg) | Transporte 255 → 1.602 px de ancho y 360 → 119 px de alto. |
| Buscador, 150 % | [Antes](evidencias/om010-visual/buscador-150-antes.jpg) | [Después](evidencias/om010-visual/buscador-150-despues.jpg) | Borde inferior 628 → 584 px, viewport CSS de 600 px. |
| Recuentos móvil | [Antes](evidencias/om010-visual/recuentos-movil-antes.jpg) | [Después](evidencias/om010-visual/recuentos-movil-despues.jpg) | Filtros visibles y desplazamiento limitado a la tabla. |
| Preliquidación móvil | [Antes](evidencias/om010-visual/preliquidacion-movil-antes.jpg) | [Después](evidencias/om010-visual/preliquidacion-movil-despues.jpg) | Formularios y cabecera dentro del viewport. |

Las comparativas de Recuentos y Preliquidación usan el render intermedio que permitió detectar sus defectos, antes de aplicar sus correcciones específicas. El resto de líneas base se tomó sobre OM-009. Todas las capturas usan datos ficticios. Los nueve casos PDA esperaron a que apareciera el formulario de acceso y comprobaron su presentación con el aviso de separación de la sesión web. Los lectores y la operativa física quedan en la aceptación de Almacén. [Portal móvil](evidencias/om010-visual/portal-movil.jpg) · [Acceso PDA móvil](evidencias/om010-visual/pda-movil.jpg) · [Preparación](evidencias/om010-visual/picking-escritorio.jpg) · [Descarga al 150 %](evidencias/om010-visual/descarga-150.jpg).

## Continuidad

La candidata se publica en `codex/ubika-om010-estabilizacion`. El avance conserva **29 cerradas formalmente, 47 validadas en laboratorio, 14 parciales y 1 pendiente**. El indicador independiente de integración sigue en **90/91**. Esta intervención estabiliza funciones acreditadas y deja pendientes la aceptación física, homologaciones externas y los pilotos sujetos a decisión de Dirección.

Forge mantiene **86290232 · Desplegado** con `f18d2c585c1badbc84b8633d50441fb182f8dcca`. La pantalla de salud y el inicio de sesión responden en producción. La conciliación productiva de OM-009 sigue documentada por separado. OM-010 verificó sus efectos con datos ficticios y realizó comprobaciones productivas de lectura.

**Relevo para CASA.** Aplicar DEC-001, identificar equipo y repositorio, cotejar la rama y conservar cualquier pendiente antes de sincronizar. Aplicar DEC-002 desde el commit publicado de la rama aislada. Revisar este expediente y las imágenes a 390 y 1024 px sobre el mismo SHA. Dirección podrá evaluar la promoción en su propia ventana, manteniendo las puertas de OM-009 apagadas y cotejando la salud, el acceso clásico y el worker. La candidata mantiene el esquema de OM-009, por lo que un retorno de código puede reutilizar la release actualmente desplegada.

## Promoción autorizada y entregas paralelas · 20/12/2026, Administración / TRABAJO

Administración / TRABAJO. Dirección autoriza exclusivamente la promoción de `3947f5f9af1fa2987ab704124aa622ecd39179d4`. Cotejados remoto, ascendencia y diff desde `f18d2c585c1badbc84b8633d50441fb182f8dcca`. El cambio carece de migraciones nuevas y de cambios a rutas, configuración, dependencias o reglas de escritura. Se conservan las pruebas del mismo árbol. El checkout principal `39d4212` conserva seis cambios y 3.865 archivos ajenos sin seguimiento. CASA sigue sin acceso desde TRABAJO.

Forge `86290232` muestra OM-009 desde `main`. El sitio usa publicación automática y prepara los activos en una release separada, con activación por enlace y reinicio de colas al final. Verificados salud y login HTTP 200, acceso invitado redirigido y API/comprador HTTP 404. La sesión autorizada abre Stock y Entradas con el circuito clásico. El paquete U00 `WMS-OM009-20261220T085320Z.tar.age` conserva 199.329.480 bytes y el descifrado autenticado termina correctamente sin extraer archivos persistentes. Se trata de la restauración acreditada anterior a las migraciones de OM-009. El retorno previsto de OM-010 restaura código y activos, preservando la base de datos vigente. [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86290232) · [Mecanismo de activación](https://laravel.com/forge/docs/sites/deployments#zero-downtime-deployments).

El control de integridad previo y posterior se limita a consultas de lectura y resultados agregados. Forge tardó en mostrar la salida de los comandos y se esperó al resultado antes de publicar `main`.

OM-011 y OM-012 ya trabajan sobre `3947f5f9` desde worktrees exclusivos. Portal desarrolla el alcance del piloto por cliente. Almacén ensaya la recepción y continuidad del PDA y corrige defectos reproducibles de interacción. Las dos candidatas se publicarán en sus ramas de laboratorio.

**Reanudación.** Aplicar DEC-001 y DEC-002 antes de intervenir. Cotejar `origin/main`, la punta autorizada de OM-010, el estado activo de Forge, los comandos ya en ejecución y cada checkpoint de OM-011/012. La primera acción es cerrar el control previo de disponibilidad, cola y stock sin escrituras. La rama de implantación conserva este expediente y se mantiene separada de la punta exacta autorizada para producción.

## Implantación verificada · 20/12/2026, 11:37 Madrid

La promoción fue un avance directo de `main` desde `f18d2c5` al SHA exacto `3947f5f9af1fa2987ab704124aa622ecd39179d4`. Forge **86292287 · Desplegado** se disparó una sola vez por GitHub. El build transformó 89 módulos, Laravel informó de que no había migraciones pendientes y el script activó la release antes de reiniciar los workers. Se conservó la disponibilidad en los 16 sondeos consecutivos de salud entre 11:35:32 y 11:36:35, todos HTTP 200. No se utilizó mantenimiento ni se detuvo el servicio manualmente. [Candidata exacta en GitHub](https://github.com/maximoslu/WMS_LARAVEL/commit/3947f5f9af1fa2987ab704124aa622ecd39179d4) · [Forge 86292287](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86292287).

| Control | Resultado |
| --- | --- |
| SHA y recuperación | `git rev-parse HEAD` en el directorio activo devuelve `3947f5f9af1fa2987ab704124aa622ecd39179d4`. Forge confirmó la presencia de la release OM-009 con `vendor` y manifiesto de activos. El paquete U00 pre-OM-009 volvió a autenticarse en TRABAJO. El retorno de código puede hacerse por GitHub y Forge preservando el esquema y los archivos vigentes. [Release anterior](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15741308). |
| Stock y operaciones | Dos lecturas consistentes y sin escrituras compararon **9 tablas y 7.014 filas** de partidas, reservas, movimientos, matrículas, series, entradas, pedidos, expediciones y ubicaciones. Todas coinciden, incluida la huella de partidas de EDELVIVES y TI-AUTOMOTIVE por separado. [Antes](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15741235) · [Después](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15741356). |
| Esquema, puertas y servicios | PHP 8.4.29, 128 migraciones, cero pendientes y cero trabajos pendientes, reservados o fallidos. Worker en ejecución y `schedule:run` configurado cada minuto. Las puertas avanzadas comprobadas siguen apagadas y DECA conserva el valor efectivo previo. [Procesos](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/processes/background-processes) · [Agenda](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/processes/scheduler). |
| Accesos y presentación | Con la sesión autorizada se abrieron Stock, Entradas, Pedidos y Albaranes, con recursos de la nueva release y sin desbordamiento de página en el escritorio observado. En Stock se midieron 12 px entre cabecera y ruta y no hubo solapamiento entre título y acciones. Salud y acceso público respondieron 200. Stock invitado redirige al acceso y API y comprador permanecen en 404. La captura de producción no se obtuvo por tiempo de espera del navegador. Se conservan las capturas reproducibles con datos ficticios del mismo SHA. |

Los controles productivos fueron de lectura. La aceptación física y comercial de los recorridos avanzados sigue en su circuito específico. La implantación de OM-010 no altera las clasificaciones individuales del plan maestro.

## Alcance de las brechas y dependencias futuras

Benchmark 02 compara 60 capacidades, con 24 equivalencias de alcance acotado, 20 ventajas de Ubika y 16 comparaciones abiertas. La evidencia de laboratorio se asigna a una capacidad concreta sin cambiar su categoría competitiva hasta disponer de una comparación equivalente. [Matriz de referencia](https://github.com/maximoslu/WMS_LARAVEL/blob/67491a123dcc0d949a48fdee1b2e936e9ed651e7/docs/research/UBIKA_MATRIZ_COMPETITIVA_02.csv).

| Capacidad | Entrega y comprobación |
| --- | --- |
| 30 portal clásico y móvil; 31 autoservicio | OM-011. Verificar recorrido clásico, apertura de un único cliente, retirada efectiva del acceso y conservación de la información. |
| 33 casos, informes y extras; 34 equipo y marca blanca | OM-011. Acreditar solicitudes, informes, equipo y delegación dentro del cliente. El alcance de marca requiere decisión separada. |
| 41 informes y cuadros; 50 avisos | OM-011. Cotejar ámbito, programación, preferencias y destinatarios. Mantener el origen de tarifas en OM-013. |
| 11 matrícula; 12 aviso y recepciones parciales; 13 recepción guiada; 14 cuarentena; 15 huecos; 16 PDA; 17 escaneo y repetición | OM-012. Seguir las unidades hasta una ubicación autorizada, observar los errores en el punto de lectura y conciliar saldo y evidencia. El lector real y GS1 requieren pruebas físicas. |
| 18 picking y faltantes; 19 packing; 20 expedición; 27 recuentos; 28 trazabilidad; 29 devoluciones | OM-012. Ejercitar las interfaces existentes y comprobar que parciales, reintentos, cantidades y reservas conservan sus contratos. |
| 59 particularidades de clientes; 60 lectura continua y etiquetas | OM-012. Casos sintéticos representativos, sin extrapolar a la aceptación bilateral ni a prerrequisitos de impresión y lectura física. |
| 01–03 experiencia; 05 productividad; 06 aislamiento; 09 stock disponible; 10 trazabilidad de artículo; 35 documentos privados; 51 roles | Controles transversales con alcance real por perfil. Registrar tiempos, pulsaciones, correcciones y ayudas requeridas por recorrido, con el mismo conjunto de datos y dispositivo. |

- **OM-013.** U09.1–5 y capacidades 36–37. Acordar contrato, versión y vigencia de tarifas, criterios de ocupación y costes; conciliar un mes de preliquidación sombra. OM-011 utiliza el estimador y sus permisos existentes. Emisión fiscal y homologación externa corresponden a OM-015.
- **OM-014.** U11.1–3 y capacidades 21–23. Requiere el circuito de OM-012 y parámetros acreditados de zonas, cortes, cubetas, reservas, demanda y mínimos/máximos. Los ensayos de OM-012 ejercitan las funciones existentes. Su ampliación requiere autorización posterior.
- **OM-015.** U10.1–6, U09.6 y capacidades 32, 38–40 y 46–49. Dirección elige proveedor, canal y sandbox. IT y Administración validan el contrato, el emisor fiscal, la operación idempotente y la conciliación. Los simuladores conservan la clasificación de laboratorio.

### Criterio individual sobre las diferencias que afectan al piloto

| ID | Resultado que puede acreditar MAXIMO en estas entregas | Evidencia que aún debe aportarse |
| --- | --- | --- |
| 04 | OM-012 puede ejercer los filtros de turno y la recuperación del contexto. | Control de prioridad por corte real y muestra de jornadas, antes de cambiar el panel Hoy. |
| 05 | OM-011 y OM-012 pueden medir acciones, foco y correcciones por recorrido en el mismo fixture. | Comparación con el mismo escenario y operarios representativos; el benchmark público carece de esas mediciones. |
| 16 | OM-012 puede acreditar lector integrado, confirmación visible y adaptación móvil. | Uso en PDA/lector físico, red de la nave, condiciones de trabajo y aceptación de Almacén. |
| 17 | OM-012 puede demostrar que una lectura duplicada o un reintento conservan el comprobante y el saldo. | Matriz GS1 y repetición con el lector físico del piloto; el arnés de Chrome cubre el sistema y la interfaz. |
| 18 | OM-012 puede demostrar confirmación, parcial, faltante y retorno al clásico en laboratorio. | Piloto con autorización, reserva previa y conciliación física. |
| 29 | OM-012 puede cotejar la decisión de devolución y calidad sobre el circuito acreditado. | Definición operativa de nuevos grados y reasignaciones si fueran necesarios. |
| 31 | OM-011 puede acotar un piloto a un cliente y detener nuevos accesos por revocación. | Alcance y responsable designados, prueba con titular y delegado reales y autorización de apertura. |
| 34 | OM-011 puede acreditar delegación y cierre por cliente. | Requisitos contractuales de marca blanca y administración de identidad. |
| 35 | OM-011 puede comprobar que la descarga se mantiene privada y respeta el ámbito. | Comparación externa de documentación y DECA en el mismo caso de operación parcial. |
| 37 | OM-011 puede comprobar el acceso y resultado sintético del estimador existente, con puerta propia. | Tarifas, mínimos y redondeos aprobados en OM-013. |
| 50 | OM-011 puede acreditar preferencias, informes programados y supresión de ejecuciones fuera del piloto. | Canal y destinatarios reales autorizados, con medición de entrega. |
| 59 | OM-012 puede cotejar la casuística con perfiles ficticios de cargas parciales, palés, picos y unidades. | Aceptación de los circuitos específicos de EDELVIVES y TI-AUTOMOTIVE en la nave y turno acordados. |
| 60 | OM-012 puede comprobar la asociación de líneas y etiquetas con lecturas repetidas o rechazadas. | Ensayo de lectura continua con lector e impresora físicos y comparación equivalente. |

## OM-012 · Candidata de laboratorio

`codex/ubika-om012-almacen-pda`, `06b2e4fe8fe93f86e3949016c5510daa67a1e410`, verificada en GitHub. El cambio funcional se limita a la interacción del lector de recepción y su regresión. A 390 px, el motivo del rechazo aparece a 9 px del escáner, conserva el foco y mantiene la confirmación inactiva. La serie repetida conserva una sola copia. Tras dos cortes de conexión, la recuperación usa el mismo UUID y deja una confirmación, un movimiento de +2 y dos unidades en `stock_pallets`. Las demás partidas, reservas y movimientos mantienen sus huellas. El escenario HTTP con entradas 3+3+2 y salidas 5+2 pasó con 172 aserciones por motor.

Almacén acreditó Chrome en siete resoluciones, diez imágenes, Laravel SQLite 1.392 aprobadas y 13.972 aserciones con una omisión heredada, MySQL 74/1.732 y dos carreras InnoDB 2/23, JavaScript 48, Vite 89, Pint y diff. El Maestro verificó la referencia remota y el diff del alcance de aplicación. El siguiente paso es autorizar un piloto de una nave, perfil y turno, con Android, lector/cámara, etiquetas GS1, cotas y responsables. [Expediente y capturas](https://github.com/maximoslu/WMS_LARAVEL/blob/06b2e4fe8fe93f86e3949016c5510daa67a1e410/docs/research/UBIKA_OM012_ALMACEN_PDA.md).

## OM-011 · Candidata de laboratorio

`codex/ubika-om011-portal`, `3048b6589bb4dcceb89535cc2a858807d894a025`, verificada en GitHub. Administración puede seleccionar un cliente y retirar su permiso con auditoría. La baja corta nuevas solicitudes y ejecuciones desde la petición siguiente, incluso en sesión abierta. Una operación en curso puede terminar de forma consistente. Se conserva el acceso clásico y se pausan programaciones e invitaciones sin modificar su caducidad. La reversión y reaplicación del único booleano aditivo se ensayó en MySQL. Coincidieron las huellas de partidas, reservas y movimientos en toda la prueba.

Administración acreditó 49 combinaciones de pantallas y resoluciones Chrome con siete capturas. Desde Inicio, Stock, Pedidos y Albaranes se abren en una acción por destino y el PDF propio se descarga en dos, tanto en 1440 px como en 390 px. Suite Laravel con 1.395 aprobadas, una omisión heredada y 14.022 aserciones. La cuarta prueba nueva y las vistas consolidadas se cubrieron después en foco final 31/395 por motor, con controles de permisos, PDF y DECA. JavaScript 47, Vite 89, Pint y diff conformes. Para el piloto, Dirección debe designar cliente, alcance, titular responsable, informes autorizados y fecha. Antes de abrir cualquier puerta de autoservicio, configurar el modo acotado y verificar la retirada sobre la sesión y la agenda. [Expediente, capturas, reversión y 60 capacidades](https://github.com/maximoslu/WMS_LARAVEL/blob/3048b6589bb4dcceb89535cc2a858807d894a025/docs/research/UBIKA_OM011_PORTAL.md).

## Cierre coordinado

Las dos ramas de laboratorio descienden del SHA productivo de OM-010. El cálculo de cruce por Git sobre ambos SHA finales no produjo conflictos. Cada una conserva sus pruebas y autorización separadas. Sus cuatro puertos de laboratorio están libres y los worktrees están limpios. El tablero conserva 29 cierres formales, 47 validaciones de laboratorio, 14 parciales, 1 pendiente e integración de 90/91. Los resultados acreditan mejoras propias y preparación de pilotos. El contraste bilateral y la aceptación operativa siguen pendientes.

**Relevo.** DEC-001, verificar primero `D:/dev/WMS_LARAVEL`, remoto, rama, HEAD y pendientes locales en CASA. DEC-002, recuperar únicamente las ramas indicadas y sus expedientes en worktrees separados. Administración propone el cliente para Portal. Almacén propone nave, turno, lector y responsables para PDA. Dirección decide su alcance y momento. OM-013, OM-014 y OM-015 conservan el mapa de dependencias y esperan sus respectivas órdenes de desarrollo.
