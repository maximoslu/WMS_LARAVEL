# OM-002 · Piloto físico y calibración · Hilo 5

18/12/2026, 17:42 Madrid · Administración · TRABAJO. Rama `codex/ubika-om002-operativa-hilo5` sobre `89d27e397efb36a5833372e511aa4af84d27d813`. El acta posterior a `506e002` solo cambia continuidad y documentación. Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`, origin `maximoslu/WMS_LARAVEL`. Principal local `39d4212`, seis cambios versionados y 3.865 archivos ajenos sin seguimiento. OM-001 Hilo 5 limpio y sincronizado en `e69c640`. CASA es inaccesible desde esta sesión. Main GitHub `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. Forge `86145444` según cotejo de Hilo Maestro. El perfil Administración y el distintivo Trabajo aparecieron en la ventana nativa, pero el control no sostuvo esa ventana al abrir el selector. Se suspendió el cotejo propio antes de navegar a Forge. La validación funcional se realiza con pruebas locales HTTP y JavaScript. [Orden OM-002](https://github.com/maximoslu/WMS_LARAVEL/blob/a9185e91cb951785eff81d60ae5040a260a53562/docs/research/ORDEN_DIRECCION_OM002.md) · [Relevo OM-001](UBIKA_OM001_OPERATIVA_HILO5.md)

## Punto de control inicial

OM-002 pide un guion de campo ejecutable, criterios para las jornadas de U13.6 y verificación sintética del buscador, la PDA, etiquetas y continuidad. MySQL 8.4 independiente, loopback 33755, esquema `wms_om002_hilo5_test`. Puertos 19455 y 5205 libres en el preflight. El único cambio publicado de este punto es el expediente. Las pruebas nuevas de este hilo y la hoja de campo están pendientes.

**Continuación.** DEC-001, coteja equipo, Git común, remoto, pendientes, GitHub y Forge, y recupera solo esta rama en un worktree limpio. DEC-002, tras cada avance significativo y antes de pruebas prolongadas, actualiza este expediente propio con fecha, SHA, archivos, pruebas, limitaciones y próxima acción, y publica un punto seguro. Retoma por los controles sintéticos y después por el guion U15.4 y la calibración U13.6. Reserva cualquier activación a Dirección y la integración a Hilo Maestro.

## Guion de campo · U15.4

Usar una hoja por cliente, nave y perfil de la [matriz U15.4 de OM-001](UBIKA_OM001_OPERATIVA_HILO5.md#hoja-de-aceptación-física--u154). NIMBO y DELTA identifican los perfiles ficticios de los ensayos. El responsable de campo sustituye esas referencias por el alcance que Dirección apruebe expresamente. Un ensayo de unidades por lote y otro de palé identificado, cuando ambos apliquen, se registran por separado.

Antes de la ventana, Administración identifica SHA autorizado, ámbito, modalidad, documentos de control, responsable titular y suplente, hora de apertura y corte, y criterio de parada. Jefatura de turno asigna operador y contralector. Sistemas registra identificador de lector, versión, perfil del terminal, impresora, soporte y configuración que se prueba. Instalaciones aporta medidas acreditadas de los huecos. El responsable de Almacén documenta el itinerario autorizado, equipo, sentido y evidencia. El plano solo aporta geometría.

| Paso, operador y muestra | Secuencia de la prueba | Resultado exigido y evidencia |
| --- | --- | --- |
| 1. Apertura · Administración con Jefatura | En el ámbito autorizado registrar último ID de movimiento, unidades por SKU/lote/matrícula/ubicación, reservas activas, cargas abiertas y unidades retenidas. Elegir un pedido de control que siga el circuito tradicional. | Saldo inicial conciliado y pedido de control identificado. Registrar hora local y versión. Con diferencias sin explicar, el ámbito queda en revisión. |
| 2. Buscador · Operario y cuenta de control | Abrir Buscar desde el botón y con Ctrl+K en teclado. Escribir una referencia exacta y un prefijo. Buscar por artículo, lote y ubicación cuando la función y el rol lo admitan. Seleccionar con teclado y desde el resultado visible. Cerrar y volver al flujo. Usar cuentas sintéticas para probar una referencia de otro cliente. | El resultado exacto conduce a la ficha esperada, el área conserva su ámbito y la cuenta de otro cliente no ve el resultado ajeno. Registrar consulta sintética, enlace esperado y obtenido, rol, dispositivo, resultado y evidencia. |
| 3. Lector/PDA · Operario del turno | Administración provisiona el terminal del ámbito. Preparar una lectura por cada tipo usado en ese circuito — artículo, ubicación, lote y matrícula. Leer en la secuencia mostrada por el terminal. Cotejar el código capturado y confirmar la operación con la acción explícita de la pantalla. Probar lectura consecutiva, repetición y etiqueta de un hueco distinto. Si aplica GS1, incluir FNC1 y verificar ceros iniciales. Probar cámara o entrada manual solo si están previstas para ese puesto. | Identidades y cantidades coinciden. La lectura por sí sola conserva el saldo. El dato ajeno se rechaza, los ceros y separadores se conservan y no aparece un segundo acuse para el mismo comando. Guardar identificadores, resultado y hora. La lectura física de otros formatos requiere su propia evidencia. |
| 4. Etiqueta · Operario y responsable de equipos | Generar los PDF del documento de control. Imprimir una copia de cada formato en la impresora, soporte y escala previstos. Verificar texto y barcode, leer en el punto de emisión y en el de uso tras la manipulación prevista. Probar una reimpresión y retirar la copia anterior. Distinguir etiqueta de mercancía, matrícula WMS y etiqueta de bulto si el circuito las usa. | Lote, SKU, cantidad y código coinciden con la ficha aplicable. La impresora y el lector interpretan el formato y la escala. Se conserva una sola identificación vigente por unidad física. Registrar plantilla, estación, terminal, identificación de etiqueta y motivo de reimpresión. |
| 5. Continuidad · Dos terminales y Jefatura | Iniciar la acción física en el terminal asignado. En el ensayo autorizado, perder conexión antes y después del envío del comando, reabrir sesión y cotejar el comprobante por UUID. Intentar continuar desde el segundo terminal mientras la primera acción está sin conciliar. | El segundo terminal no repite la acción incierta. Después de la conciliación se puede recuperar el acuse original o recibir instrucción de reanudación. Una operación produce un movimiento como máximo. Registrar UUID, versiones, acuse, quién autorizó la recuperación y saldo resultante. |
| 6. Conciliación · Jefatura y Administración | Cotejar el pedido tradicional y el de ensayo. Comparar saldo, reservas, movimientos y documentos de entrada, salida, devolución y ajuste aplicables. Cuadrar el saldo como apertura más el delta del libro por ubicación, sin volver a sumar el albarán del mismo movimiento. Transferencias y bloqueos se revisan por su efecto específico en ubicación y disponibilidad. | El saldo final cuadra con el saldo inicial y los movimientos. No quedan duplicados ni reservas huérfanas en el ámbito. Registrar movimientos desde el último ID de apertura, diferencias y resolución. Los cargos y abonos se revisan conforme al contrato aplicable. |

**Acta por ámbito.** Registrar fecha y hora Madrid, SHA, cliente, nave, área, perfil, turno, pedido de control, operadores, equipos, resultado y evidencia de cada paso. Estados de cada paso: conforme, incidencia o pendiente. El equipo anota diferencias de cantidades y de identidad por separado. Incidencias de identidad, cantidad, acuse o aislamiento suspenden ese tramo de la prueba hasta que Jefatura y Administración concilien su estado. Las aplazadas llevan responsable y próxima acción.

| Firma requerida | Qué acredita | Firma, fecha y referencia |
| --- | --- | --- |
| Jefatura de Almacén | Ejecución física, equipo, relevo y conciliación del ámbito | Pendiente |
| Sistemas e Instalaciones | Lector, impresora, soportes, plantilla de etiqueta, dimensiones y rutas documentadas con Almacén | Pendiente |
| Administración | Ámbito, documentos, permisos y conciliación antes y después | Pendiente |
| Dirección | Decisión posterior sobre cliente, nave, perfil y ventana de activación | Pendiente |

La firma de las pruebas, el permiso de activar y la aprobación de despliegue son decisiones separadas. El guion preserva el circuito tradicional durante la aceptación. Ningún piloto queda abierto por esta hoja.

## Toma de jornadas y calibración · U13.6

**1. Congelar el escenario.** Guardar el ID y fecha de corte del escenario, SHA WMS, cliente, nave, artículo si aplica, modo (unidades o palés completos), equivalencia, turnos, recursos, tiempos declarados y evidencia de trazado y plano. Guardar entradas y salidas previstas, capacidad disponible, pico, cierre y fecha prevista de saturación, más cola al corte si se va a contrastar. Toda magnitud conserva unidad y fuente. Las medidas del plano y la longitud de una ruta recorrida se registran como campos distintos.

**2. Preparar la muestra.** El comparador nativo consulta los 30 días completos anteriores a hoy en Europe/Madrid. Usar días del mismo ámbito y operación comparable. Dentro del comparador, una jornada aporta al menos un `RECEIPT` y un `DISPATCH` de confianza exacta, con fecha `effective_at` dentro de su corte local y sin `backfill`. Si un original tiene reversión efectiva antes del cierre de la ventana, se excluye el original. En modo palés se excluye la jornada con movimientos no íntegros o que mezclen palé logístico y palé completo. Registrar el motivo de cada exclusión. Las devoluciones pueden aparecer como entradas físicas según su movimiento. Si se comparan jornadas de un proceso concreto, documentar su composición para evitar confundir entradas físicas con hechos de facturación. [Comparador del WMS](../../app/Services/CapacityPlanning/ObservedOperations.php)

**3. Tomar los datos.** Administración obtiene de las fuentes autorizadas las entradas, expediciones y saldos de cierre con su corte horario. Almacén registra ocupación de huecos por zona y altura, turno, personas y equipos presentes, lotes, bloqueos y esperas. Para cada ruta probada registra origen, destino, sentido, equipo, distancia recorrida, fecha y evidencia. El libro separa observación, configuración acreditada y supuesto. El tiempo de `OperationalTask.started_at` a `closed_at` mide tiempo transcurrido, incluidas esperas. Capturar tiempo neto de manipulación y recorrido por separado si se quieren ajustar esos parámetros. Los cortes salen de `DispatchManifest.cutoff_at` y la expedición observada de `GoodsDispatch.sent_at`, ligados por el manifiesto.

**4. Calcular y decidir.** Se necesitan al menos cinco días elegibles para que el WMS muestre MAE. Para cada día calcular `abs(entradas observadas - previstas)` y `abs(salidas observadas - previstas)`, y promediar cada columna en su unidad original. Anotar cantidad de días, errores firmados y MAE para detectar sesgo. Comparar por separado saldos y huecos ocupados al cierre, fechas de primera saturación y carga pendiente o expedida fuera del corte. Registrar su cobertura. El resultado actual del WMS contrasta las cantidades diarias declaradas con el histórico disponible. Para evaluar una previsión real, congelarla antes de la jornada y comparar después sus fechas con los hechos observados.

**5. Validar fuera de la muestra de ajuste.** Proponer tolerancias de entradas, salidas, saldo y corte antes de evaluar, y hacerlas aprobar por Administración y Almacén para el ámbito. Guardar versión anterior, cambio de supuestos, unidad, motivo y fuente. Contrastar la nueva versión en jornadas posteriores que no se usaron en el ajuste. Si hay observaciones insuficientes, sesgo persistente, más saturaciones de las previstas o discrepancias de saldo o pedidos fuera de tolerancia, mantener el resultado como escenario de laboratorio y volver a revisar su insumo. Con cobertura suficiente se presenta el contraste de ambos escenarios para decisión. El panel del día y los pedidos requieren su verificación específica antes de usarlos como criterio operativo.

Guardar una fila por jornada y ámbito. Las referencias autorizadas permiten llegar al detalle por lote/ubicación y a las observaciones de rutas. La plantilla se entrega vacía para completar únicamente tras la autorización de toma de datos.

```csv
fecha_local,cliente,nave,zona,perfil,sku,modo,turno,escenario_sha,hora_corte,entrada_prevista,entrada_observada,salida_prevista,salida_observada,saldo_cierre_previsto,saldo_cierre_observado,huecos_cierre_previstos,huecos_cierre_observados,pendientes_al_corte_previstos,pendientes_al_corte_observados,operarios,equipos,min_operativos,min_espera,referencia_ruta,distancia_medida_m,fuente_movimientos,fuente_saldo,incidencia,elegible,motivo_exclusion,responsable
```

En laboratorio, la fixture nativa usa cinco días elegibles y comprueba MAE de **2 palés de entrada** y **1 palé de salida**. Esos valores sólo pertenecen al ejemplo sintético. Las tolerancias, la muestra de jornadas reales, las referencias de trayecto y la validación del saldo y de pedidos quedan pendientes. [Prueba del histórico](../../tests/Feature/CapacityPlanningTest.php)

## Resultado y reproducción del ensayo sintético

| Control | Resultado sobre 89d27e3 |
| --- | --- |
| Buscador global y AJAX | Consultas por referencia, artículo, lote y ubicación donde admite el ámbito. Prioridad de coincidencia exacta y de prefijo, destinos autorizados y aislamiento con referencias compartidas. |
| PDA y lectura | Sesión vinculada a dispositivo, cliente y nave, PIN y caducidad de ensayo. El foco recoge recepción parcial, reposición y comprobantes. JavaScript coteja ceros iniciales, GS1, Enter, deduplicación, cámara simulada y alternativa manual. |
| Etiquetas | PDF de mercancía y lotes, dos posiciones A4 en los casos del diseño, y etiqueta de matrícula o packing según el flujo. El ensayo conserva cantidades y respeta permisos de consulta. La legibilidad de la etiqueta impresa y su lectura en el puesto quedan pendientes. |
| Continuidad | Dos terminales y Administración recuperan el acuse por UUID. Confirmar o reintentar conserva un único movimiento. La reasignación y la expiración protegen el paso físico aún incierto. |
| Capacidad e histórico | La fixture verifica exclusión del movimiento revertido dentro del cierre, cinco jornadas elegibles, MAE sintético de 2 entradas y 1 salida en palés, y corte contrastado con manifiesto. |

- PHP 8.4.22 y PHPUnit 11.5.55. SQLite en memoria **81 casos y 1.313 aserciones**. MySQL 8.4.13 propio **81 casos y 1.313 aserciones**. En ambos motores, cero fallos y cero omisiones.
- Node **44 de 44**. Vite **89 módulos**, compilado localmente con copia de las dependencias verificadas por los locks. PHP, JavaScript, pruebas, rutas, esquema y dependencias versionadas coinciden con la base. Diff conforme. No apareció un defecto reproducible en las pruebas ejecutadas y el delta es documental.
- El laboratorio no usó recursos de otras ramas. MySQL se ejecutó en `127.0.0.1:33755`, esquema sintético `wms_om002_hilo5_test`. Para reproducir, usar un esquema descartable propio y variables del proceso de ensayo, con correo en memoria y DECA desactivado. La prueba MySQL se inició sobre un esquema con cero tablas. No se levantaron servidores Laravel o Vite. El build local aporta el manifiesto para las vistas de las pruebas HTTP.

```powershell
$pruebas = @(
    'tests/Feature/AjaxSearchTest.php'
    'tests/Feature/GlobalSearchTest.php'
    'tests/Feature/MerchandiseLabelTest.php'
    'tests/Feature/LogisticUnitsTest.php'
    'tests/Feature/PdaIdentityTest.php'
    'tests/Feature/PdaTerminalTest.php'
    'tests/Feature/GuidedPdaReceiptTest.php'
    'tests/Feature/OperationalTaskAssignmentTest.php'
    'tests/Feature/U04ShiftAcceptanceTest.php'
    'tests/Feature/PdaPickingReplenishmentTest.php'
    'tests/Feature/CapacityPlanningTest.php'
    'tests/Feature/PackingStationTest.php'
)
npm run build
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
php vendor/bin/phpunit @pruebas --display-skipped
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
node --test tests/Unit/js/*.test.js
```

**Estado al cierre.** El piloto de U15.4 queda preparado y sin firma. La toma de jornadas, las tolerancias operativas y la validación del ajuste de U13.6 quedan abiertas. Main GitHub `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. Forge `86145444` según el cotejo directo de Hilo Maestro. La lectura propia se omitió por falta de un vínculo estable al perfil Chrome autorizado. CASA no es accesible en esta sesión. El laboratorio y sus artefactos ignorados quedan locales a TRABAJO. [Despliegue cotejado por Hilo Maestro](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86145444)

**Relevo.** DEC-001, identificar equipo, Git común, remoto y pendientes antes de recuperar el expediente por SHA en un worktree limpio. Cotejar GitHub y Forge con el perfil autorizado. DEC-002, tras cada avance significativo y antes de pruebas prolongadas, publicar el punto de control en el expediente de quien ejecuta, con fecha, SHA, archivos, evidencia, limitaciones y próxima acción. Hilo Maestro puede incorporar el expediente como delta documental. Almacén y Administración tienen que acordar la toma de jornadas y solicitar la ventana y el alcance del ensayo físico. Dirección decide la activación cuando reciba las firmas y conciliaciones.
