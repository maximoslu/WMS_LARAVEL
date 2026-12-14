# Plan de ejecución: MAXIMO con Ubika como referencia

## U04.1 · Diseño y criterios publicados · 14/12/2026 · Almacén / CASA

Contrato, estados, permisos, integración y matriz T01–T08 en codex/ubika-u04-1. Implementación pendiente. Avance formal 20/91 y U04 0/6. [Diseño y relevo](UBIKA_U04_1_TAREAS_OPERATIVAS.md).

## U03.6 · Desplegada y verificada técnicamente · 14/12/2026 · Almacén / CASA

Avance vigente 20/91 (21,98 %), U03 6/6. Main y SHA activo d8c1c62, Forge 85767625, diagnóstico 15460175 y migración lote 59. SQLite 1.114/8.009, MySQL 321/2.615, ensayos concurrentes FIFO y FEFO y Vite 69 módulos. Cero clientes con política activa. [Informe vivo y relevo](UBIKA_U03_6_ROTACION.md).

## U03.5 · Desplegada y verificada técnicamente · 14/12/2026 · Almacén / CASA

Avance al cierre de U03.5 19/91 (20,88 %), U03 5/6 (83,33 %). Main y SHA activo 52fde39, Forge 85765338. Migración aditiva en lote 58 y verificación mediante los diagnósticos 15459355 y 15459376. Activación operativa pendiente de conciliación, cero clientes activados. SQLite 1.109/7.972, MySQL 299/2.485, dos ensayos concurrentes y Vite 69 módulos. [Informe vivo y relevo](UBIKA_U03_5_RESERVAS.md).

## U03.4 · Desplegada y verificada técnicamente · 14/12/2026

Avance al cierre de U03.4 18/91 (19,78 %), U03 4/6 (66,67 %). Main `f604da8`, Forge 85755153, diagnóstico 15454022. U02.5 y las validaciones visuales pendientes conservan su seguimiento.

## U03.3 · Desplegada y verificada técnicamente · 14/12/2026

Avance al cierre de U03.3 17/91 (18,68 %), U03 3/6.

Main `ce805f1`, Forge `85723594`, diagnóstico `15442321`. Suite general 1.095 pruebas y 7.870 aserciones. [Informe vivo y relevo de U03.3](UBIKA_U03_3_CONTROLES_FISICOS.md).

## U03.2 · Completada y desplegada · 14/12/2026

Avance al cierre de U03.2 16/91 tareas (17,58 %). U03 2/6.

Main `e8b6183`, Forge `85718043`. MySQL aislado 65 pruebas y 733 aserciones. Suite general 1.092 pruebas y 7.809 aserciones. [Informe vivo y relevo de U03.2](UBIKA_U03_2_CATALOGO.md)

## U03.1 · Completada y desplegada · 14/12/2026

[Informe vivo y relevo de U03.1](UBIKA_U03_1_IDENTIDAD_FISICA.md)

Avance al cierre de U03.1: 15/91 tareas (16,48 %). U02.5 conserva la aceptación productiva pendiente.

## U02.5 · Desplegada y técnicamente validada, aceptación productiva pendiente · 14/12/2026

[Informe vivo y relevo de U02.5](UBIKA_U02_5_ALERTAS.md)

## Control 7 · U02.4 completada con ajuste visual desplegado · 14/12/2026 · Almacén / TRABAJO

[Informe vivo y relevo de U02.4](UBIKA_U02_4_FICHA_PEDIDO.md)

Avance vigente: 14/91 tareas (15,38 %). U02: 4/5 (80 %).

## U02.3 · Cerrada · 14/12/2026 08:52 Madrid · Administración / TRABAJO

Panel Hoy desplegado y verificado. Main fab0b6d, Forge 85696959. Avance 13/91 tareas (14,29 %) y 2/16 entregas cerradas. Suite 1.082 pruebas y 7.581 aserciones; MySQL 8.4 y Vite correctos. Los asuntos históricos de colas, alias Forge y exportadores SQL continúan en seguimiento. [Evidencia y relevo](UBIKA_U02_3_PANEL_HOY.md). U02.4 queda para otro encargo.

## U02.2 · Cerrada · 14/12/2026 08:17 Madrid · Administración / TRABAJO

Pedidos, Entradas, Salidas, Stock y Clientes desplegados y verificados en producción. Main 795fcac, Forge 85694572. Avance 12/91 tareas (13,19 %) y 2/16 entregas cerradas. Suite 1.080 pruebas y 7.489 aserciones; MySQL 8.4 y Vite correctos. Los asuntos históricos de colas, alias Forge y exportadores SQL continúan en seguimiento. [Evidencia y relevo](UBIKA_U02_2_TABLAS_FILTROS.md). El próximo encargo requiere DEC-001, DEC-002 y autorización explícita para su alcance.


## U02.1 · Cerrada · 14/12/2026 07:46 Madrid · Administración / TRABAJO

Buscador operativo en Forge 85691207 y main 16efe817. Criterios originales acreditados en control 51. La revisión de la ruta, controlador y servicios confirma ejecución síncrona sin trabajos en cola. Avance 11/91 (12,09 %), 2/16 entregas cerradas. U02.2 sigue pendiente. Los contadores generales de cola y los dos asuntos de privacidad quedan como seguimiento de infraestructura. Ver control 53.


## U02.1 · Producción verificada funcionalmente · 14/12/2026 07:09 Madrid · Administración / TRABAJO

Buscador desplegado y operativo en main 16efe817, Forge 85691207. Se abrió por botón y Ctrl+K en sesión autorizada del dominio corporativo; una consulta no sensible devolvió resultados y abrió un destino autorizado. /up y /login HTTP 200, sin migraciones pendientes, worker Running, scheduler instalado cada minuto. Forge Commands terminó sin salida utilizable para contadores de cola y fallidos. U02.1 desplegada y verificada funcionalmente, comprobación operativa de contadores pendiente. Avance formal 10/91 y 2/16 hasta cierre. U02.2 sigue pendiente. Ver control 51 del informe vivo.

## U02.1-E · Estado en CASA · 13/12/2026

El [control 49 de U02.1](UBIKA_U02_1_BUSCADOR_GLOBAL.md) cierra la sesión de Almacén en CASA. Buscador global sin desplegar. Main b0628fe y Forge 85646756 conservados; candidata independiente 16efe817 verificada. Antes de integrar, Administración debe cerrar la privacidad del alias Forge y de los exportadores SQL. Se conservan todas las evidencias. Avance 10/91 tareas y 2/16 entregas; U02.2 pendiente.


## Cierre vigente de U01 · 13/12/2026 · Almacén / CASA

U01 cerrada y verificada el 13/12/2026 a las 09:18 de Madrid. GitHub main y release activa de Forge en `7cc66e0267e4ce6ff203b6b8e4f07673c894aa28`. Despliegue automático [85638613](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85638613) correcto en 52 s. Hoy, Entradas y Pedidos cargaron con U01 en sesión autorizada de lectura. /up y /login HTTP 200, 75 migraciones aplicadas, 0 pendientes, 0 trabajos pendientes o fallidos, worker activo y scheduler instalado con cinco tareas. U01.1–U01.5 cerradas. Avance global 10/91 tareas y 2/16 entregas cerradas (10,99 % por tareas). U02 sin iniciar. El [informe vivo de U01](UBIKA_U01_DISENO_2026-12-12.md) recoge preparación, reversión y verificación productiva. Los controles anteriores se conservan como historial.


Fecha inicial 09/12/2026 · Revisión 10 del 13/12/2026 · U00 y U01 cerradas · 10 de 91 tareas terminadas; U02–U15 pendientes

Base: [estudio funcional y técnico](UBIKA_WMS_ESTUDIO_2026-12-09.md).

Consultar el [plan maestro](../../MAXIMO_WMS_Plan_Ubika_2026-12-12.md), la [memoria](../../memory/projects/ubika-maximo.md) y el [informe de U00](UBIKA_U00_BASE_COMPROBADA_2026-12-09.md). **Relevo CASA / TRABAJO.** Revisar el último informe de Administración y Almacén, identificar carpeta y rama, actualizar las referencias de GitHub y cotejar el commit compartido con Forge antes de modificar archivos. Conservar los cambios locales y aislar el trabajo sobre la base correcta. CASA sigue sin comprobar. En TRABAJO quedaron seis archivos de correo y pruebas al margen de esta entrega.

## Objetivo y forma de ejecutar

Reproducir con el mayor grado práctico de similitud la organización de pantallas, facilidad de uso y capacidades observadas de Ubika, mediante implementación propia sobre MAXIMO. Mantener Laravel, MySQL, Forge y las particularidades operativas existentes. Todo en español; el multidioma queda excluido.

La referencia visual se aplicará a oficina, portal y PDA: lateral permanente, buscador superior, panel del día, pestañas por estado, tablas consistentes y tareas guiadas. La marca y los contenidos serán de MAXIMO. El funcionamiento interno de Ubika que no se pudo comprobar se considera requisito objetivo por validar, no funcionalidad demostrada.

Cada entrega tiene un código `U00`–`U15`. Sus tareas se pueden ejecutar individualmente: `U03.2`, por ejemplo. Una casilla marcada significa que existe evidencia de cierre; redactar el plan no marca las mejoras como terminadas.

**Regla de cierre de una entrega de software:** implementación → pruebas apropiadas → revisión → GitHub → Forge → verificación en producción. La autorización de despliegue existente se aplica cuando se ejecute cada entrega. No se vuelve a pedir una aprobación genérica de despliegue. Los bloqueos reales se documentan; no se sustituye el despliegue por dejar código solo en local.

Los documentos de definición se cierran cuando están guardados y verificables. Las reglas que afecten a existencias se activarán gradualmente por cliente/proceso, después de reconciliar datos. Los avances visuales y los nuevos módulos se desplegarán en entregas utilizables.

## Orden, dependencias y esfuerzo inicial

Estimaciones propias de planificación, no compromisos de fecha. Son jornadas efectivas de ingeniería con comprobaciones de cada entrega, para una persona dedicada y con programación asistida. No equivalen al tiempo de una sesión del asistente. Excluyen esperas de terceros, cambios de alcance y carga manual de datos. Se recalibrarán tras U02 y tras el primer piloto completo U06.

| Orden | Entrega | Requiere | Jornadas estimadas |
|---|---|---|---:|
| U00 | Base comprobada y definición operativa | — | 2–4 |
| U01 | Diseño y navegación | U00 | 3–5 |
| U02 | Buscador, tablas y panel Hoy | U01 | 4–7 |
| U03 | Identidad física, lotes y reservas | U00; antes de activar la PDA | 8–14 |
| U04 | Motor de tareas y terminal PDA | U01, U03 | 6–10 |
| U05 | Recepción y ubicación guiadas | U04 | 5–9 |
| U06 | Preparación, packing y expedición | U04, U05 | 8–14 |
| U07 | Inventarios, calidad y devoluciones | U05, U06 | 7–12 |
| U08 | Portal completo y atención al cliente | U02, U06, U07 | 6–10 |
| U09 | Servicios, tarifas y facturación | U03, U05–U08 | 12–20 |
| U10 | API, webhooks y conexiones | U03, U05–U08; U09 para facturas | 6–10 + conectores |
| U11 | Oleadas, zonas, reposición y flujos | U04–U07 | 8–14 |
| U12 | Plano 2D, almacén 3D y replay | U03–U06 y plano real | 8–14 |
| U13 | Dirección y simulación | U09, U11, U12 e histórico válido | 12–20 |
| U14 | Gamificación y puesta en marcha guiada | U04, U08, U11 | 4–7 |
| U15 | Validación integral y extensión | Entregas aplicables anteriores | 3–6 |

Total de referencia del núcleo: **102–176 jornadas, aproximadamente 20–35 semanas de dedicación**. Cada conector externo se presupuestará por separado; reserva inicial orientativa de 3–10 jornadas por conector corriente, revisable al estudiar su documentación, contrato y pruebas. Los conectores complejos pueden excederla. La emisión fiscal de U09 también se reestimará al concretar su solución.

Hitos de uso:

- **Tras U02:** oficina visualmente próxima a la referencia, con datos existentes reales.
- **Tras U06:** primer cliente/proceso capaz de completar entrada → ubicación → preparación → carga mediante PDA.
- **Tras U10:** gestión 3PL con portal, facturación e integración seleccionada.
- **Tras U15:** alcance avanzado validado, incluidos flujos, nave y planificación.

El orden de presentación es el recomendado para ejecutarlo paso a paso. Las dependencias permiten adelantar un bloque cuando convenga; no autorizan cambios simultáneos incompatibles sobre el mismo inventario.

## U00 · Preparar una base comprobada

**Resultado:** saber exactamente qué versión vamos a ampliar, cómo funciona hoy y cómo validar cada mejora.

- [x] **U00.1.** Inventariar versiones local, GitHub y Forge al comenzar la ejecución. Identificar cambios previos y trabajar en una rama `codex/` aislada cuando proceda, sin mezclarlos.
- [x] **U00.2.** Preparar un entorno de prueba con MySQL y datos ficticios representativos de clientes, lotes, palés, picos y salidas parciales. Comprobar el procedimiento de recuperación en ese entorno.
- [x] **U00.3.** Documentar los recorridos actuales y sus estados. Inventariar permisos, exportaciones, adjuntos, colas, tareas programadas y particularidades de cada cliente activo, incluidos desarrollos específicos existentes.
- [x] **U00.4.** Definir el vocabulario operativo: existencia física, disponible, reservado, preparado, bloqueado, expedido y entregado; momento exacto de cada cambio y responsable de sus excepciones.
- [x] **U00.5.** Crear una matriz de pantallas objetivo y un conjunto de casos de aceptación. Elegir un proceso piloto representativo y registrar los datos pendientes de la sección final.

**Cierre:** entorno aislado utilizable, reconciliación de ejemplo reproducible, línea base de pruebas documentada y reglas de unidades/estados decididas. Las incidencias preexistentes se distinguen de las nuevas.

**Evidencia U00 (09/12/2026):** 1.047 tests de suite completa; 267 regresiones MySQL; 10 pruebas de concurrencia; 75 migraciones en MySQL vacío; recuperación coincidente de 46 tablas y 2 documentos. Corrección exclusiva de una aserción de test incompatible con el tipo devuelto por `SUM` en MySQL. No cambian reglas productivas. Consultar el informe para el alcance exacto, publicación y límites de la comprobación de producción.

### Mantenimiento de U00 antes de U01

[Informe de mantenimiento](UBIKA_U00_MANTENIMIENTO_2026-12-10.md). Publicaciones documentales verificadas el 12/12 en GitHub y Forge, `483c0ff` en `85595951` y `b1afb6e` en `85596098`. Revisión 3.2 publicada en `dfbd80b`, Forge `85615858` verificado. El informe de relevo identifica el commit de esta revisión y su despliegue.

- [x] **U00-I01.** Seis archivos pendientes preservados y comprobados por huella.

- [x] **U00-I02.** PHP 8.4.28 instalado y verificado mediante Forge.
- [x] **U00-I03.** Dependencias corregidas, auditorías sin avisos, regresión y despliegue verificados.
- [x] **U00-I05.** Diagnóstico productivo legible: versiones, migraciones, colas y últimas copias.
- [x] **U00-I04.** Copia integral y restauración verificadas. El 12/12/2026 a las 19:59:43 de Madrid se verificó la coincidencia de la clave y el responsable confirmó su custodia independiente del PC. Jorge confirmó personalmente el acceso desde otro dispositivo. [Evidencias de recuperación](UBIKA_U00_I04_RESTAURACION_2026-12-11.md).

## U01 · Replicar la organización visual

**U01 cerrada y verificada en producción el 13/12/2026.** AC01 y AC14 acreditados. Ver control vigente.

**Resultado:** oficina, portal y PDA comparten un diseño reconocible y consistente.

- [x] **U01.1.** Definir componentes y estilos: lateral oscuro, superficie clara, tarjetas, tipografía legible, espaciado, botones, filtros y estados con texto y color. Preparar pantallas modelo de Hoy, pedidos, ficha y PDA.
- [x] **U01.2.** Reorganizar el menú: Hoy, Entradas, Pedidos y salidas, Stock, Nave, Devoluciones, Clientes, Facturación, PDA, Conexiones y Configuración. Mostrar cada destino cuando exista y esté permitido.
- [x] **U01.3.** Mantener acceso a bookings, calendario, DECA, importadores y operaciones diarias dentro del nuevo mapa de navegación.
- [x] **U01.4.** Unificar cabecera, filtros de cliente/almacén, migas de navegación, avisos y acciones. Definir qué filtros se conservan al cambiar de pantalla.
- [x] **U01.5.** Aplicar el diseño al dashboard y a una pantalla real de entradas y pedidos. Validar escritorio, pantalla estrecha, teclado y móvil; extender luego los componentes compartidos.

**Cierre:** comparación visual documentada con la referencia, sin rutas perdidas ni permisos ampliados por el rediseño. Las pantallas reales conservan su funcionamiento.

## U02 · Buscador, tablas y centro de control

**Resultado:** encontrar información y actuar sobre el trabajo del día desde una misma estructura.

- [x] **U02.1.** Crear búsqueda global de artículos, lotes, ubicaciones, clientes, pedidos y documentos. Añadir atajo de teclado, resultados agrupados y enlaces a acciones permitidas.
- [x] **U02.2.** Unificar las tablas: pestañas por estado y contadores, búsqueda, filtros, orden, paginación, columnas seleccionables y exportación con los mismos criterios.
- [x] **U02.3.** Implementar Hoy con pendientes, preparados, expedidos, próximas llegadas/salidas e incidencias disponibles. Cada cifra abre su listado explicativo; no se confunden avisos sin leer con pedidos pendientes.
- [x] **U02.4.** Crear la ficha operativa de pedido: líneas, cantidades solicitadas/reales, estados, expediciones parciales, documentos, DECA y cronología.
- [ ] **U02.5.** Integrar alertas y un acceso a resolución. Medir carga de consultas y acordar límites de respuesta con el volumen real; usar estados vacíos y explicaciones cuando falte información.

**Cierre:** búsqueda aislada por permisos; contadores y listados coinciden; filtros sobreviven a la vuelta desde una ficha; las exportaciones no incluyen clientes ajenos. El riesgo por corte se ampliará cuando existan datos suficientes en U06/U13.

## U03 · Identidad física y disponibilidad fiable

**Resultado:** representar qué mercancía concreta se puede mover y reservar.

- [x] **U03.1.** Definir la relación entre partidas agregadas actuales y unidades logísticas individuales. Diseñar migraciones compatibles y un procedimiento de conversión que mantenga los saldos.
- [x] **U03.2.** Ampliar artículos con códigos alternativos/EAN, embalajes, unidad/caja/palé, pesos, medidas, familia y requisitos opcionales. Conservar la conversión usada en documentos históricos.
- [x] **U03.3.** Añadir caducidad y consumo preferente donde apliquen, requisitos de vida útil y número de serie opcional. Resolver fechas desconocidas y lotes compartidos entre ubicaciones sin inventar información.
  - Verificada técnicamente en producción. [Informe vivo y validaciones](UBIKA_U03_3_CONTROLES_FISICOS.md).
- [x] **U03.4.** Crear matrículas persistentes de palé/bulto, etiquetas y relaciones de contenido. Resolver división, agrupación y movimientos conservando su historia.
  - [Evidencia y relevo de U03.4](UBIKA_U03_4_MATRICULAS.md).
- [x] **U03.5.** Implementar reservas: creación, modificación, liberación, consumo y caducidad si corresponde. Compartir la misma definición de disponible entre oficina, portal, previsión y futura API.
- [x] **U03.6.** Añadir políticas de selección FIFO/FEFO y excepciones autorizadas. Preparar LIFO solo para operativas que lo requieran. Integrar todas las mutaciones con el libro de movimientos existente.

**Cierre:** saldo antes/después conciliado; dos pedidos concurrentes no reservan la misma disponibilidad; bloqueo/caducidad impiden asignación normal; una repetición no duplica movimientos. Verificar con MySQL y conservar el circuito explícito de discrepancias físicas.

## U04 · Motor de tareas y PDA

**Resultado:** el operario recibe una instrucción concreta y el sistema controla su ejecución.

- [ ] **U04.1.** Crear tareas y pasos con cliente, nave, operación origen, prioridad, estado, responsable y marcas de tiempo. Definir inicio, pausa, incidencia, liberación, reasignación y cierre.
- [ ] **U04.2.** Implementar toma exclusiva y recuperación tras desconexión. Una asignación vencida no autoriza a repetir trabajo físico ya confirmado.
- [ ] **U04.3.** Crear terminal web móvil: inicio, siguiente tarea, instrucción, ubicación, artículo, cantidad, escaneo, confirmación y excepción. Entrada por usuario/PIN personal vinculado a dispositivo/almacén, límites de intentos y revocación.
- [ ] **U04.4.** Integrar lectores que actúan como teclado, lectura GS1 y cámara en dispositivos compatibles. Ofrecer un modo de demostración aislado con datos ficticios.
- [ ] **U04.5.** Implementar validación de códigos en servidor, foco de escaneo y confirmaciones idempotentes. Mostrar conexión y estado pendiente sin asumir éxito cuando falle la red.
- [ ] **U04.6.** Crear panel de turno con tareas pendientes, activas, bloqueadas y terminadas; asignación por capacidad/rol y prioridad. Incorporar proximidad cuando haya geometría fiable.

**Cierre:** dos terminales no ejecutan la misma tarea; códigos incorrectos se rechazan con explicación; una reconexión no duplica stock; las incidencias llegan a la oficina. No se presupone operación completa sin conexión: requeriría su propio diseño y conciliación.

## U05 · Recepción y ubicación guiadas

**Resultado:** desde el aviso de llegada hasta la mercancía admitida en su hueco.

- [ ] **U05.1.** Añadir aviso previo de entrada, vinculable a booking y albarán; recibido contra esperado por línea, con parciales y excesos.
- [ ] **U05.2.** Llevar la recepción a PDA: código, cantidad, lote, caducidad/serie exigida, fecha y responsable. Reutilizar importadores y revisión de propuestas de IA.
- [ ] **U05.3.** Registrar daño, evidencia y cuarentena; separar cantidades admitidas y retenidas. El circuito básico de cuarentena existe antes de activar recepciones guiadas.
- [ ] **U05.4.** Ampliar ubicaciones con tipo, capacidad, límites físicos y compatibilidad de familias. Proponer destino con reglas por cliente y motivo visible.
- [ ] **U05.5.** Crear tarea de ubicación y validar producto/unidad logística y destino. Permitir desvío autorizado o liberación de tarea cuando no se pueda colocar.

**Cierre:** recepción parcial reanudable; dañados fuera del disponible; restricciones físicas respetadas; recibir y ubicar no suman dos veces la mercancía. La evidencia queda accesible con los permisos correctos.

## U06 · Preparación, packing, salida y transporte

**Resultado:** primer circuito completo de pedido a carga verificada.

- [ ] **U06.1.** Preparación guiada inicial de un pedido: reserva, ubicación, lectura, cantidad, lote/serie y matrícula/cubeta cuando corresponda. Mantener palés, picos y unidades.
- [ ] **U06.2.** Gestionar faltantes y preparación parcial con tareas de revisión y saldo pendiente. Cancelar o modificar un pedido respeta el trabajo físico ya realizado.
- [ ] **U06.3.** Crear estación de packing activable por operativa: verificación, bultos, embalaje, peso, medidas, instrucciones del cliente y evidencia opcional.
- [ ] **U06.4.** Configurar agencias, transporte propio, contrato por cliente, zonas de expedición, servicios y cortes. Contemplar días laborables, festivos y zona horaria.
- [ ] **U06.5.** Registrar envío, etiquetas y seguimiento mediante una interfaz de transportista. El primer conector se activa en U10; una etiqueta de prueba no se presenta como válida para transporte real.
- [ ] **U06.6.** Verificar carga por matrícula; agrupar recogidas en manifiesto, registrar firma y enlazar albarán y DECA. Conservar la distinción entre expedido y entregado.
- [ ] **U06.7.** Añadir cuenta atrás y pedidos en riesgo al panel cuando los datos lo permitan. Preparar avisos al destinatario según destinatarios y configuración autorizados, con pruebas sin envíos reales no deseados.

**Cierre:** recorrido completo del piloto; lectura del bulto de otro camión rechazada; carga repetida sin duplicación; expedición parcial y documentos correctos. La entrega puede operar con transporte propio antes de incorporar agencias externas.

## U07 · Conteos, calidad y devoluciones

**Resultado:** resolver diferencias y retornos dentro del mismo historial operativo.

- [ ] **U07.1.** Ampliar sesiones existentes con conteo ciego, recuento y comparación. Tratar movimientos concurrentes para no ajustar contra una fotografía obsoleta.
- [ ] **U07.2.** Crear programación cíclica por zona/ABC y conteo generado por faltantes. Aprobar diferencias antes de publicar ajustes.
- [ ] **U07.3.** Completar casos de calidad: inspección, fotos, responsable, decisión, reprocesado/devolución/merma y liberación autorizada.
- [ ] **U07.4.** Crear devoluciones avisadas y sin aviso: identificación de cliente/pedido, llegada, contenido esperado/real y tratamiento de propietario desconocido.
- [ ] **U07.5.** Clasificar material y destino según reglas del cliente; reintegrar con lote, caducidad y serie, o mantener cuarentena. Registrar lo que falta y lo que llega de más.
- [ ] **U07.6.** Incorporar seguimiento, comunicaciones y decisión del cliente a los casos que correspondan; enlazar con el pedido original y documentos.

**Cierre:** contar no modifica existencias sin autorización; reintegro único; bloqueo efectivo hasta decisión; todo ajuste y destino conserva su evidencia.

## U08 · Portal del cliente y atención

**Resultado:** cada cliente puede seguir y gestionar sus operaciones con una interfaz específica.

- [ ] **U08.1.** Crear inicio propio con stock, pedidos activos, llegadas, devoluciones pendientes e incidencias; conservar funcionalidades actuales del cliente.
- [ ] **U08.2.** Añadir destinatarios, pedidos manuales/Excel, avisos de entrada, documentos y seguimiento. Validar importaciones con errores por fila y prevención de duplicados.
- [ ] **U08.3.** Habilitar devoluciones, revisión de evidencia y decisiones del propietario en los casos configurados. Preparar portal de devolución del comprador final cuando aplique, con acceso limitado a su operación.
- [ ] **U08.4.** Añadir solicitudes de servicios extra, conversaciones con adjuntos, responsables y estados de atención. Informes automáticos por cliente, periodicidad y destinatarios configurados.
- [ ] **U08.5.** Añadir equipo del cliente y permisos por acción; verificar 2FA para oficina/portal antes de ampliar accesos externos. Aislar búsquedas, descargas y enlaces compartidos.
- [ ] **U08.6.** Preparar la ampliación progresiva con facturas/estimador en U09 y tiendas/contratos propios en U10. Mostrar módulos conforme estén disponibles.

**Cierre:** recorridos de al menos dos clientes probados sin cruces de datos; un usuario delegado solo ve sus permisos; adjuntos y exportaciones mantienen el aislamiento.

## U09 · Servicios, tarifas y facturación 3PL

**Resultado:** cada importe se explica mediante una tarifa y una actividad verificable.

- [ ] **U09.1.** Definir servicios: recepción, almacenaje, preparación, transporte y extras. Decidir qué hecho produce el cargo y evitar que varios movimientos técnicos cobren el mismo servicio.
- [ ] **U09.2.** Registrar ejecución de extras —reetiquetado, packs, manipulación— como tareas con unidades/tiempo y evidencia, reutilizando operaciones diarias donde corresponda.
- [ ] **U09.3.** Implementar tarifas por cliente con vigencia, mínimos, redondeo, recargos y unidades. Definir si la ocupación factura cierre, máximo, media u otra base contractual.
- [ ] **U09.4.** Crear eventos y cargos sin duplicidades, conciliación con operaciones, borrador mensual y cierre de período. Las correcciones generan ajustes trazables.
- [ ] **U09.5.** Añadir simulador de tarifas, estimador de coste del portal, exportación contable y visor de cargos/documentos del cliente.
- [ ] **U09.6.** Concretar emisión fiscal: integración con el sistema de facturación utilizado por MAXIMO o módulo propio. Incluir series, PDF, impuestos, rectificaciones, pagos y registros exigidos. Verificar normativa y requisitos oficiales vigentes al implementarlo, incluida la solución Verifactu que corresponda.

**Cierre:** mes de ejemplo conciliado; recalcular no duplica cargos; cambiar una tarifa futura no altera un cierre; diferencia clara entre borrador y documento emitido. La parte fiscal tiene su propia validación y estimación antes de activarse.

## U10 · API y catálogo de conexiones

**Resultado:** pedidos, stock y expediciones intercambian información de forma recuperable.

- [ ] **U10.1.** Publicar API versionada de artículos, entradas, pedidos, devoluciones y stock, con claves revocables por cliente, permisos, límites e identificadores externos.
- [ ] **U10.2.** Implementar consultas incrementales y webhooks firmados, cola persistente, reintentos, visor de fallos y reenvío. Documentar ejemplos y contratos.
- [ ] **U10.3.** Seleccionar el primer conector según la operativa real y validar un ciclo completo. Registrar para cada conexión: pendiente, implementada en pruebas o comprobada con el servicio real.
- [ ] **U10.4.** Integrar transportistas con contrato propio o del cliente: etiqueta, anulación, seguimiento, devolución y gestión de respuestas ambiguas. Prevenir altas o cargos duplicados tras timeouts.
- [ ] **U10.5.** Integrar tiendas/marketplaces: catálogo, variantes, pedidos, cambios, anulaciones y sincronización de disponibilidad. Conciliar diferencias con trabajos periódicos.
- [ ] **U10.6.** Completar conexiones contables/ERP y acceso de clientes a sus conexiones. Guardar credenciales cifradas y fuera del repositorio.

**Catálogo objetivo para aproximar el alcance de la referencia:**

| Grupo | Cola de conexiones a estudiar e implementar |
|---|---|
| ERP/contabilidad | Sistema real de MAXIMO y formatos de sus clientes; Holded y Billin como extensiones si se desea cubrir ese catálogo |
| Tiendas | Shopify, WooCommerce, PrestaShop; después Magento, BigCommerce, Wix y VTEX |
| Marketplaces | Amazon, eBay, Temu, Mirakl y sus canales contratados; después Zalando, AliExpress y Miravia |
| Transporte | Agencias utilizadas por MAXIMO primero; catálogo objetivo GLS, SEUR, Correos Express, CTT Express, MRW, Nacex, UPS, DHL, DPD y Sendcloud según servicio/país |

Este catálogo es alcance a construir y verificar. Una integración genérica, un logo o una etiqueta de prueba no demuestran compatibilidad con todos los servicios de una marca. Cada conexión tendrá ticket, acceso de pruebas, contrato y estimación propios. El producto central no espera a terminar todo el catálogo.

**Cierre de cada conector:** creación y anulación probadas, stock conciliado, reintentos sin duplicados y recuperación tras caída externa. Sin credenciales disponibles puede cerrarse la implementación de pruebas, pero la validación real seguirá pendiente y visible.

## U11 · Flujos avanzados y reposición

**Resultado:** adaptar cómo trabaja la nave al volumen y a cada cliente.

- [ ] **U11.1.** Añadir oleadas: agrupación por corte, zona, cliente y capacidad del carro; cubetas identificadas y clasificación posterior.
- [ ] **U11.2.** Implementar preparación por zonas, transferencia de cubeta y consolidación, con control de componentes aún pendientes.
- [ ] **U11.3.** Crear reserva/picking, mínimos y máximos, reposición por demanda y prioridad. Evitar dobles tareas cuando varios pedidos necesitan la misma reposición.
- [ ] **U11.4.** Implementar cross-docking con demanda identificada y tareas vinculadas desde recepción hasta expedición.
- [ ] **U11.5.** Crear plantillas de flujo: estándar, oleadas, zonas, caducidad, serie y cross-docking. Permitir configuración validada por cliente y versión.
- [ ] **U11.6.** Añadir editor de pasos opcionales —calidad, verificación, pesaje, consolidación, packing y manifiesto— sin permitir transiciones incoherentes. Los pedidos iniciados conservan su versión.
- [ ] **U11.7.** Cubrir expediciones B2B/FBA: unidades de embalaje, etiquetas del cliente, peso/medidas y comprobaciones cruzadas específicas del destinatario.

**Cierre:** cada plantilla completa su recorrido; una oleada incompleta no mezcla pedidos; las reposiciones cuadran; cambiar un flujo no altera tareas ya iniciadas.

## U12 · Nave 2D, 3D, calor y repetición del día

**Resultado:** navegar por una representación de la nave vinculada a existencias y actividad.

- [ ] **U12.1.** Levantar o importar medidas, pasillos, estanterías, niveles, huecos, muelles y zonas. Asociar coordenadas a las ubicaciones reales y versionar el plano.
- [ ] **U12.2.** Crear plano 2D con ocupación, filtros, búsqueda y ficha del hueco; separar geometría, capacidad y existencia.
- [ ] **U12.3.** Añadir vista 3D con giro, zoom, selección y capas. Reutilizar los mismos datos del plano y ofrecer alternativa ligera en dispositivos limitados.
- [ ] **U12.4.** Añadir colores por cliente, estado y ocupación; mapa térmico por métrica y período explícitos, conectado con ABC.
- [ ] **U12.5.** Incorporar replay de actividad y última ubicación de tarea conocida con fecha/hora. No representarla como localización continua medida.
- [ ] **U12.6.** Crear escenarios de distribución separados de la nave real y vistas multialmacén. Preparar distancias para optimizar recorridos.

**Cierre:** seleccionar un hueco devuelve las mismas existencias que Stock; todas las ubicaciones representadas tienen correspondencia; modificar un escenario no cambia mercancía; la interacción funciona con el tamaño real de la nave.

## U13 · Dirección y planificación

**Resultado:** medir servicio y costes, y comparar escenarios de trabajo con supuestos visibles.

- [ ] **U13.1.** Ampliar indicadores: cumplimiento de cortes y plazos, errores, incidencias, productividad por tarea, ocupación, mermas y coste de servir por cliente.
- [ ] **U13.2.** Integrar la previsión existente con reservas, demanda y reposición; mostrar confianza y calidad del histórico. Separar valor de mercancía de clientes y capital propio de MAXIMO.
- [ ] **U13.3.** Modelar turnos, recursos, equipos, velocidades, tiempos de manipulación, recorridos y restricciones. Obtener valores observados y etiquetar los supuestos.
- [ ] **U13.4.** Simular una jornada: demanda, tareas, recursos disponibles, colas y salidas. Mostrar cuellos de botella y pedidos que podrían incumplir su corte.
- [ ] **U13.5.** Comparar escenarios de personal, equipos y layout. Generar propuestas de dimensionamiento con causas y rangos, sin cambiar automáticamente la operación real.
- [ ] **U13.6.** Validar el modelo contra jornadas históricas y medir error; ajustar el panel del día con estimaciones útiles cuando exista muestra suficiente.

**Cierre:** indicadores trazables a sus datos, escenario reproducible y error de simulación medido frente a operaciones conocidas. Hasta esa validación, las recomendaciones se etiquetan como experimentales.

## U14 · Gamificación y arranque guiado

**Resultado:** completar la experiencia del equipo y facilitar nuevas altas.

- [ ] **U14.1.** Incorporar logros, progreso y objetivos opcionales de equipo. Contar una tarea una sola vez y equilibrar cantidad, calidad y correcciones.
- [ ] **U14.2.** Añadir repaso de incidencias del turno y ayuda contextual con mensajes concretos, usando datos operativos necesarios y permisos definidos.
- [ ] **U14.3.** Crear asistente de configuración: cliente, artículos, códigos, stock inicial, nave, dispositivos y flujo. Previsualizar importaciones y registrar errores por fila.
- [ ] **U14.4.** Preparar recorrido de demostración y guías breves para oficina, almacén, cliente y conductor. Mantener un almacén ficticio separado para formación.

**Cierre:** gamificación desactivable, sin alterar prioridades operativas ni premiar tareas duplicadas; un nuevo usuario completa su recorrido de formación.

## U15 · Consolidación y extensión

**Resultado:** cerrar la evolución completa con evidencia operativa y recuperación comprobada.

- [ ] **U15.1.** Ejecutar recorridos integrales por los perfiles y clientes activos: entrada, ubicación, reserva, preparación, carga, devolución, ajuste y facturación.
- [ ] **U15.2.** Probar carga y concurrencia con volúmenes representativos, reconexión de PDA, doble lectura, reintento de integración y trabajos programados. Corregir los límites que afecten al uso previsto.
- [ ] **U15.3.** Verificar permisos de extremo a extremo, 2FA, revocación, exportación completa de datos y documentos, copias y restauración en entorno aislado. La seguridad y los backups ya se trabajan desde U00; aquí se valida el conjunto.
- [ ] **U15.4.** Ampliar la activación del piloto al resto de clientes/naves, conciliando antes/después. Documentar instrucciones y responsables de excepciones.
- [ ] **U15.5.** Completar matriz de similitud: disponible, parcial, pendiente de datos o pendiente de validación externa. Registrar versiones desplegadas y evidencias de producción.

**Cierre:** los recorridos aplicables funcionan en producción, los saldos se concilian y las capacidades no verificadas siguen identificadas sin presentarse como terminadas.

## Comprobaciones comunes para cerrar cada cambio

| Tipo de cambio | Comprobación mínima pertinente |
|---|---|
| Interfaz | Revisión visual, navegación, permisos y formatos de pantalla afectados |
| Regla de negocio | Tests de estados válidos, errores y casos límite relevantes |
| Inventario/tareas | Transacciones, repetición y concurrencia con MySQL; conciliación |
| Migración | Compatibilidad y ensayo sobre copia de prueba; recuperación ensayada |
| Portal/API | Aislamiento entre clientes, permisos y acceso a documentos |
| Integración | Respuesta correcta, timeout, reintento, duplicado y anulación |
| Facturación | Trazabilidad de importes, redondeo, vigencia y cierre reproducible |
| Despliegue | Commit esperado, Forge terminado, migraciones/colas/scheduler y recorrido real pertinente |

Las comprobaciones de producción serán de lectura o acciones controladas necesarias para validar el cambio, sin inventar operaciones de negocio ni enviar comunicaciones de prueba a destinatarios reales. Un cambio visual no exige crear pruebas que se limiten a reflejar CSS; los módulos y reglas de negocio sí deben tener pruebas útiles.

## Información que se resolverá cuando llegue su bloque

La falta de estos datos no impide comenzar U00–U02. Cada dato condiciona solo las tareas que lo necesitan.

| Dato | Momento necesario | Cómo resolverlo |
|---|---|---|
| Operativa y cliente piloto | U00, antes de activar U05 | Revisar casos y preferencias ya existentes; concretar solo lo que falte |
| Códigos, embalajes, lote y vida útil | U03 | Catálogos y muestras representativas del cliente |
| Lectores, móviles, impresoras y cobertura | U04/U06 | Inventario de equipos y prueba real en nave |
| Capacidades y compatibilidades | U05 | Datos físicos y reglas operativas confirmadas |
| Cortes, transportistas y contratos | U06/U10 | Configuración real, contrato y cuentas de pruebas |
| Tarifas y método de ocupación | U09 | Condiciones comerciales vigentes y ejemplo conciliado |
| Sistema contable/fiscal | U09/U10 | Herramienta realmente utilizada y documentación vigente |
| Plano y medidas de nave | U12 | Plano disponible o medición validada |
| Tiempos y carga representativa | U13 | Eventos del piloto e histórico de jornadas reales |

## Cómo pedir la siguiente ejecución

Antes de generar cualquier encargo, incorporar el protocolo de relevo del plan maestro.

> **Relevo CASA / TRABAJO.** Revisar el último informe de Administración y Almacén, identificar carpeta y rama, actualizar las referencias de GitHub y cotejar el commit compartido con Forge antes de modificar archivos. Conservar los cambios locales y aislar el trabajo sobre la base correcta. CASA sigue sin comprobar. En TRABAJO quedaron seis archivos de correo y pruebas al margen de esta entrega. U00 está cerrada. Consultar el último informe de relevo antes de empezar otra entrega.

También se puede pedir `Ejecuta U03.2` para una tarea acotada. El orden inicial recomendado es **U00 → U01 → U02**, seguido de **U03 → U04 → U05 → U06** para alcanzar el primer recorrido físico completo.

Al cerrar cada entrega se registrará: tareas terminadas, commit/PR, pruebas ejecutadas, resultado del despliegue, verificación y pendientes. El plan puede evolucionar con el piloto, conservando los identificadores para mantener el seguimiento.

## DEC-002 · Continuidad obligatoria

Aplicar la norma completa de AGENTS.md y del plan maestro. Registrar cada avance significativo, reservar recursos para el relevo y publicar avances incompletos solo en rama de desarrollo. [Registro U01](UBIKA_U01_DISENO_2026-12-12.md).

## Control vigente y DEC-002 reforzada · Almacén / CASA · 12/12/2026 21:27 Madrid

U01 autorizada y en recuperación; ninguna tarea U01 cerrada. origin/main está en `125f857`; el único commit de Administración en `codex/ubika-u01` es `c1f973a`, solo siete documentos. No están publicados los cambios técnicos ni capturas comunicados; su ubicación actual en TRABAJO está sin verificar. No duplicar implementación. CASA principal limpia en `59c25eb`, 18 commits detrás; worktree aislado `C:\Users\jorge\.codex\worktrees\u01-casa\WMS_LARAVEL`. Forge pide autenticación: estado actual sin verificar. No se toca producción ni se reabre U00. Se conservan 5/91 tareas cerradas, 86 pendientes y 1/16 entregas cerradas; los 16 criterios de cierre y 18 casos siguen intactos.

DEC-002 reforzada: reutilizar `docs/research/UBIKA_U01_DISENO_2026-12-12.md` como informe vivo y resumen compartido. Publicar control inicial antes de código; actualizar tras avances y máximo diez minutos efectivos cuando sea posible; publicar antes de pruebas prolongadas, builds, revisiones extensas y despliegues. Cada control incluye fecha/hora Madrid, usuario/área/equipo, tarea, rama/commit, archivos, completado/pendiente, pruebas, cambios no publicados, bloqueos, primera acción y prompt autónomo DEC-001 + DEC-002. Reservar recursos para guardar/publicar sin esperar avisos; parciales solo en desarrollo, nunca incompletos en main ni producción. Norma permanente completa en AGENTS.md.

Primera acción en TRABAJO: `git -C C:\DEV\WMS_LARAVEL_PORTATIL worktree list`; localizar el checkout U01, revisar/guardar cambios técnicos antes de integrar los controles de CASA y publicar mediante push normal a la misma rama. Seguir el prompt autónomo del informe vivo. No incorporar los seis archivos de correo/pruebas. Maestro revisión 3.4 y plan técnico revisión 8. Los estados anteriores de U01 sin iniciar son históricos y quedan sustituidos por este control. U02 no iniciada.
## U02.1-B · 13/12/2026 · Administración / TRABAJO

Endpoint autenticado GET /busqueda-global y proveedor Pedidos implementados en desarrollo. Pruebas focalizadas en c505712, 27 correctas y 263 aserciones en SQLite en memoria con datos ficticios. La empresa se toma de la cuenta autenticada y se aplica en SQL. INC-002 sigue intacta. U02.1 sigue abierta por proveedores restantes, interfaz y validación de cierre. U02.2 sigue pendiente. Detalle y relevo en el control 11 de docs/research/UBIKA_U02_1_BUSCADOR_GLOBAL.md.

## U02.1-C · 13/12/2026 · Administración / TRABAJO

Cinco proveedores publicados y validados en desarrollo: Artículos y variantes, Lotes, Ubicaciones, Clientes y Documentos. Comprobación conjunta GlobalSearchTest y AjaxSearchTest sobre 132ecf4: 32 pruebas, 422 aserciones en SQLite en memoria. U02.1 sigue abierta por interfaz y verificación de cierre. Main b0628fe, Forge 85646756. U02.2 sigue pendiente. Ver control 19 de docs/research/UBIKA_U02_1_BUSCADOR_GLOBAL.md para evidencias, límites y relevo.

## U02.1-D · 13/12/2026 · Administración / TRABAJO

Diálogo de búsqueda integrado en la cabecera U01 y validado en desarrollo. Cuatro perfiles ficticios, escritorio y móvil 390 × 844, teclado, retorno del foco, menú U01 y navegación a un pedido autorizados. 68 pruebas y 739 aserciones, Vite 67 módulos. Capturas ficticias en docs/research/evidencias-u02. Consultar control 25 de docs/research/UBIKA_U02_1_BUSCADOR_GLOBAL.md. U02.1-E pendiente, U02.2 sin iniciar.

## U02.1-E · 13/12/2026 · Administración / TRABAJO

Aceptación parcial, bloqueada para integración. MySQL 8.4.13 verifica compatibilidad, AC01/AC14 y 70 pruebas/750 aserciones. POST con CSRF evita registrar q en la URL y los errores SQL se sanean. Navegador valida errores, caída de red y respuesta tardía. Con 19.208 líneas de pedido el perfil Cliente supera 250 ms, p95 máxima 3.496,78 ms. Falta estabilizar el plan y verificar el tratamiento de cuerpos y trazas en la infraestructura. Control 30 y matriz de aceptación en docs/research/UBIKA_U02_1_BUSCADOR_GLOBAL.md. U02.2 sigue pendiente.

U02.2 · 14/12/2026 · Implementación publicada en codex/ubika-u02-2. Validación inicial SQLite superada. El control vivo de tablas y filtros recoge evidencias y continuación MySQL/navegador. Avance formal 11/91 hasta completar validación y despliegue.

U02.3 en desarrollo en codex/ubika-u02-3. El panel Hoy y sus filtros se publican antes de contrastar cifras, perfiles, navegador y producción. Avance formal 12/91. Véase el informe vivo de U02.3.

U03.2 abierta el 14/12/2026 por Administración / TRABAJO. Avance formal 15/91. Consultar docs/research/UBIKA_U03_2_CATALOGO.md en codex/ubika-u03-2.

U03.2 control 2 · Implementación focalizada publicada en desarrollo. SQLite 3 pruebas y 69 aserciones. Pendientes MySQL, suite, build, revisión visual y verificación productiva. Avance 15/91. Véase el informe vivo de U03.2.

U03.2 control 3 · Candidata validada con MySQL 65/733, suite SQLite 1.092/7.809, Vite 69 módulos y revisión móvil. Avance 15/91 hasta verificación en producción. Véase el informe vivo U03.2.
