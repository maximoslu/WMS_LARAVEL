# OM-005 · Almacén y preparación del piloto · Hilo 5

18/12/2026 · Administración · TRABAJO. Base exacta `9f0813d44764de5c00d5c117f2926ac0b38ecffb` cotejada con GitHub. Frente al commit probado `0fdedb32bb004b509d054bc47e1c51e92434344c` cambian únicamente el maestro, el diario, la memoria y el acta de OM-004. La rama de Dirección `direccion/om005` contiene la orden y queda fuera de integración. [OM-005](https://github.com/maximoslu/WMS_LARAVEL/blob/4f42aa68a40b9b94c0b603f97fa0d463d8763b83/docs/research/ORDEN_DIRECCION_OM005.md)

## Decisión por tarea

| ID y criterio del maestro | Tramo técnico terminado | Evidencia verificable | Dependencia externa, responsable y acción mínima | Impacto sobre el circuito clásico |
|---|---|---|---|---|
| U02.5 «Integrar alertas y un acceso a resolución. Medir carga de consultas y acordar límites de respuesta con el volumen real; usar estados vacíos y explicaciones cuando falte información.» | **Sí** para alertas, acceso, estados y medición reproducible. | Foco de alertas y buscador, benchmark MySQL con consultas exactas, comunes y ausentes. | Administración e IT acuerdan muestra representativa de producción, objetivo de respuesta por rol y franja de carga para verificarlo. | Sin bloqueo acreditado. El límite definitivo sigue pendiente para el buscador común. |
| U12.6 «Crear escenarios de distribución separados de la nave real y vistas multialmacén. Preparar distancias para optimizar recorridos.» | **Sí** para escenarios, comparación, medición geométrica e importación previa. | JSON por nave y en mm, resolución de códigos WMS y validación de volúmenes. El ensayo guardó un escenario separado y dejó intacto el plano vigente. | Instalaciones entrega el levantamiento con referencia, fecha y dimensiones. Almacén recorre y acredita itinerario, sentido y equipos. | Módulo optativo. Una distancia entre centros aporta geometría y requiere evidencia de campo para usarla como recorrido transitable. |
| U13.6 «Validar el modelo contra jornadas históricas y medir error; ajustar el panel del día con estimaciones útiles cuando exista muestra suficiente.» | **No** para el criterio completo. El contraste diario de saldos y carga al corte queda operativo. | CSV del escenario y de la nave, referencias por día, error de ocupación y carga pendiente, mínimo de cinco días. El caso sintético acredita MAE de 2 y 1 plazas, respectivamente. | Almacén y Administración aportan jornadas cerradas, conciliadas y separadas de la muestra de ajuste. Dirección fija tolerancias. La predicción por pedido y el ajuste del panel se deciden con esa evidencia. | Módulo optativo. El panel del día conserva sus fuentes actuales. |
| U15.4 «Ampliar la activación del piloto al resto de clientes/naves, conciliando antes/después. Documentar instrucciones y responsables de excepciones.» | **Sí** para preparar y ejecutar el guion cuando se autorice. El cierre formal requiere la ampliación efectiva. | Guion de campo de OM-002, criterio de parada de OM-003 y acta de ejecución por ámbito en este expediente. | Jorge autoriza primer ámbito y ventana. Almacén, Instalaciones, Sistemas y Administración ejecutan y firman por perfil antes de proponer ampliación. | Activación optativa por ámbito. El control clásico se mantiene en el acta de cada ventana. |

## U02.5 · Mediciones del servicio

El arnés `tests/Support/ubika-u02-search-bench.php` crea ocho perfiles ficticios de catálogo y 12.008 artículos, 36.008 partidas, 3.208 ubicaciones, 9.608 pedidos, 19.208 líneas y 5.616 documentos de entrada/salida. Trabaja sobre MySQL 8.4.13 propio. Para cada par rol/término toma dos calentamientos y quince muestras con `hrtime`. Calcula p50/p95 y contabiliza consultas, grupos y tiempo SQL por tabla. Mide el servicio en loopback. La aceptación en puesto deberá incluir red, navegador y escritura.

| Rol | Coincidencia común p50/p95 ms · consultas | Referencia p50/p95 ms · consultas | Ausente p50/p95 ms · consultas |
|---|---:|---:|---:|
| Cliente | 58,10 / 65,04 · 9 | 48,47 / 51,03 · 7 | 45,86 / 48,75 · 6 |
| Almacén | 165,26 / 271,71 · 12 | 142,62 / 157,60 · 9 | 136,02 / 153,11 · 8 |
| Administración | 178,75 / 229,06 · 13 | 144,16 / 237,27 · 10 | 141,38 / 174,26 · 9 |
| Superadmin | 178,51 / 250,49 · 13 | 138,96 / 244,50 · 10 | 141,33 / 174,04 · 9 |

Pedidos y lotes concentran el coste SQL. En Administración sin resultados, el promedio por invocación fue 66,28 ms en pedidos y 34,81 ms en lotes. La alternativa experimental de pedidos por subconsulta independiente mantuvo los grupos y el número de consultas de la muestra, y empeoró p95 en diez de doce combinaciones. Por ejemplo, Administración sin coincidencias pasó de 174,26 a 330,27 ms. Se descartó la alternativa. La consulta del buscador queda igual a la base.

**Reproducción.** En el worktree de laboratorio y con dependencias verificadas por los locks, migrar un esquema descartable `wms_om005_hilo5_search` en MySQL loopback `33785`. Usar variables de proceso de prueba y una clave de aplicación sintética. El arnés verifica entorno, host, puerto, esquema y fixture.

```powershell
php artisan migrate --no-interaction
php tests/Support/ubika-u02-search-bench.php
php tests/Support/ubika-u02-search-bench.php --measure-fixture
```

## U12.6 y U13.6 · Uso de los nuevos controles

1. En **Almacén visual**, elegir la nave ficticia y descargar el JSON del plano o su plantilla. Completar `geometry.width`, `depth`, `height` y `source`. Las medidas están en milímetros. En cada hueco, usar `location_code` de esa nave, además de tipo, cotas y dimensiones. El JSON conserva el código de nave. **Validar para un escenario** comprueba medidas, códigos, límites y solapes. Guardar exige dar nombre a un escenario nuevo. Comparar dos naves o medir entre huecos sigue usando el visor existente.
2. En **Planificar capacidad**, guardar un escenario y abrir **Contrastar cierres y cortes con CSV** para la nave. Descargar la plantilla y completar las dos cantidades y una referencia por jornada. Dejar vacías las jornadas sin datos. El CSV usa `;` y conserva escenario, nave y fecha. El informe compara contra la proyección guardada. Distingue ensayo sintético de mediciones declaradas. Aplica el mínimo de cinco jornadas a cada grupo por separado según el escenario se guardara antes de la fecha o en la misma fecha o después. En el ensayo, tres jornadas de cada grupo dieron muestra insuficiente en ambos. La carga pendiente se mide en plazas con el mismo alcance de la simulación. El CSV se procesa en la petición.
3. Para calibrar en campo, completar la toma de OM-002 para al menos cinco jornadas comparables, conservar un conjunto de fechas para validación y consignar la procedencia de cierres y cortes. El error describe esa muestra. Una estimación por pedido exige identificación, corte y resultado de cada pedido. [Guion de calibración OM-002](UBIKA_OM002_OPERATIVA_HILO5.md)

**Límite técnico por pedido y ajuste de Hoy.** `CapacityProjection` emite plazas agregadas por nave y día, `StockForecastService` prevé posición por artículo y `MerchandiseRequestForecastService` lista borradores. Hoy cuenta estados y expediciones registrados. La salida actual carece de un pronóstico por identidad de pedido que pueda enfrentarse a resultados observados. Un pareado ficticio de predicciones inventadas mediría la fórmula y no acreditaría un modelo de pedidos.

| Pieza pendiente | Entrada, unidad y emparejamiento | Responsable y siguiente acción |
|---|---|---|
| Definición operativa | Acordar si se predice primera salida o pedido completo al corte. Registrar cliente, nave, pedido y línea si se divide la demanda, fecha de emisión UTC, corte comprometido UTC y fecha local Madrid. Medir unidades de mercancía por línea o cumplimiento binario por pedido según la definición acordada. | Dirección y Almacén fijan el objetivo y el tratamiento de expediciones parciales, cancelaciones y cambios de corte. |
| Resultado observado | Vincular `GoodsDispatch.merchandise_request_id`, `GoodsDispatchLine.source_request_line_id` y la expedición del manifiesto. Tomar `GoodsDispatch.sent_at` y el corte aplicable de `DispatchManifest.cutoff_at`. Conciliar cantidades de varias expediciones por el ID de línea y la nave del manifiesto. Registrar exclusiones y orígenes sin resolver. | Administración y Almacén entregan una muestra conciliada con cortes trazables. Conservar emitido y observado con referencias y hora. |
| Validación y panel | Congelar la predicción antes del corte. Evaluar sobre fechas reservadas y comparables con cobertura explícita. Si se adopta despacho completo, comprobar todas las unidades del pedido en el ámbito y valorar acierto por pedido. Para cantidad, calcular error por línea en sus unidades. Mostrar la estimación aparte de pendientes, preparados y expedidos efectivos. | Hilos 2 y 5 cruzan fuentes cuando exista criterio acordado. Dirección acepta la cobertura y tolerancia antes de ajustar Hoy. |

## U15.4 · Acta ejecutable por cliente, nave y perfil

Completar un acta por ámbito a partir de la matriz de OM-001. Adaptar los pasos de OM-002 al circuito autorizado. Para la prueba ficticia pueden usarse NIMBO (unidades y lotes) y DELTA (palé identificado). Iniciar otro perfil exige su propio saldo, equipo y autorización. [Matriz de OM-001](UBIKA_OM001_OPERATIVA_HILO5.md) · [Guion de OM-002](UBIKA_OM002_OPERATIVA_HILO5.md#guion-de-campo--u154) · [Parada de OM-003](UBIKA_OM003_ALMACEN_HILO5.md)

| Puerta | Responsable | Evidencia a completar | Motivo de parada |
|---|---|---|---|
| Apertura | Dirección y jefatura de turno | SHA, fecha/hora, cliente, nave, perfil y módulos autorizados. Operario, contralector, suplente, punto de retorno y pedido clásico de control. | Falta autorización, responsable o alcance inequívoco. |
| Conciliación previa | Administración y Almacén | ID del último movimiento, saldo por SKU/lote/matrícula/ubicación, reservas, retenido y documentos abiertos. Identificar excepciones autorizadas. | Diferencia sin explicar o falta de trazabilidad. |
| Material y recorrido | Sistemas, Instalaciones y Almacén | Identificador del lector y la impresora, plantilla, escala y soporte. Acreditar lectura y reimpresión en el puesto. Registrar dimensiones, aforo, itinerario, sentido, equipo y evidencia de formación. | Etiqueta ilegible, formato ambiguo, equipo o ruta sin acreditar. |
| Ejecución | Operario y contralector | Captura del pedido de control, comando, acuse e ID de movimiento. Registrar cada cambio esperado. Reintento controlado en el ámbito autorizado y cotejo de un solo movimiento. | Saldo cruzado, pérdida de evidencia, acuse duplicado o riesgo físico. |
| Cierre y propuesta | Administración y jefatura de turno | Diferencia esperada frente a observada, reserva, retenido, estado del pedido clásico, incidencias, resolución y firma. Elevar el acta a Dirección. | Diferencia sin resolución. Suspender ampliación y preservar evidencias. |

**Acta por completar:** fecha/ventana ___ · cliente/nave/perfil ___ · versión y módulos ___ · responsables ___ · lector/impresora/etiqueta ___ · referencia de medidas/ruta ___ · conciliación previa ___ · acuses y movimientos ___ · conciliación final ___ · excepciones y resolución ___ · decisión y firma ___.

## Laboratorio, publicación y relevo

- Worktree `C:/Users/jorge/.codex/worktrees/ubika-om005-almacen-piloto-hilo5/WMS_LARAVEL`, Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. Origin `maximoslu/WMS_LARAVEL`. Principal TRABAJO `39d4212` con seis cambios versionados y 3.865 archivos ajenos sin seguimiento. CASA no es accesible. Forge `86145444` **Deployed** según el cotejo del Hilo Maestro en Chrome Administración/Trabajo, con main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`.
- Laravel **61 pruebas y 879 aserciones** por motor en SQLite y MySQL 8.4.13 propio. Foco `GlobalSearchTest`, `AjaxSearchTest`, `WarehouseVisualTest`, `CapacityPlanningTest`, `UbikaTodayDashboardTest`, `UbikaOperationalAlertsTest`, `PutawayPilotLifecycleTest` y `PilotLocationProtectionTest`. Node **47/47**, Vite **89 módulos**, Pint en 7 PHP y diff conformes. El laboratorio MySQL se detuvo al terminar. Las salidas JSON completas del benchmark y las dependencias copiadas están ignoradas y son reproducibles.
- Evidencia de esta entrega: servicio MySQL, prueba HTTP de Laravel, interacción del visor en Node y build Vite. Pendientes las capturas visuales en el perfil autorizado, la prueba física, la autorización de piloto y la calibración real.
- DEC-001 y DEC-002 de relevo. Cotejar equipo, Git, cambios ajenos, base y SHA remoto. Recuperar la rama `codex/ubika-om005-almacen-piloto-hilo5` sobre el noveno corte en worktree independiente. Hilo Maestro ejecuta la suite del décimo corte. Desde CASA, la primera acción de Almacén es cotejar esta hoja y solicitar a Dirección el ámbito y la ventana antes de registrar mediciones o activar un perfil.
