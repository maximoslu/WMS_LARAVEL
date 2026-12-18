# MAXIMO WMS · U15.1 operativa y preparación U15.4

18/12/2026 · Administración · TRABAJO · Hilo 5.

Base conjunta de laboratorio `0bce6d86e1946e6de5775f3e0cc43893ec62a526`, cotejada con Hilo 3 y GitHub. Este worktree procede de `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. El checkout principal local estaba en `39d4212` con seis cambios versionados y archivos sin seguimiento de otros trabajos. GitHub main y Forge coinciden en `997556d` (despliegue `86145444`). CASA queda sin acceso directo. [Cierre del quinto corte](UBIKA_CORTE5_PUBLICACION.md)

El laboratorio recorre unidades por lote y palés identificados. La aceptación con lectores físicos, clientes y naves reales queda pendiente. U15.4 prepara la extensión por ámbito y U13.6 conserva pendiente la calibración real.

## Laboratorio U15.1

`U15OperationalLabSeeder` prepara dos naves dedicadas, 36 huecos en Norte y 24 en Sur. La geometría, capacidades, alturas, los clientes NIMBO y DELTA y los recursos son ficticios. NIMBO recibe unidades por lote y DELTA trabaja con palés de 120 unidades. Se generan lotes con caducidad, una matrícula nativa de palé, dos cuentas de Almacén para los turnos, dos dispositivos de laboratorio, un proveedor ficticio y pedidos con reservas. Los turnos Mañana y Tarde sirven para el ensayo de relevo. El registro de PDA representa dispositivos de demostración.

`U15OperationalReplaySeeder` ejecuta la preparación tradicional, expedición, retorno mixto y recuento en Norte sobre el mismo lote de la carga. El escenario compara además ambos planos con las restricciones de sus naves. Las pruebas funcionales de los otros tramos usan sus propias partidas aisladas y ejercitan los controladores y los servicios integrados de la candidata.

| Recorrido | Evidencia y conciliación |
| --- | --- |
| 1. Recepción y ubicación | NIMBO +162 y DELTA +480, con albarán, lote, caducidad y ubicación. `GuidedPdaReceiptTest` comprueba la separación entre llegada física y admisión. `StockPutawayTest` comprueba ocupación del último hueco, transferencias, reservas y un único acuse de confirmación. |
| 2. Reserva y preparación tradicional | NIMBO reserva 24 del lote `LAB-NIMBO-1` con 100 físicas. Confirmar la carga conserva las 100. Tras expedición y recuento, el pedido del turno de tarde reserva 10 sobre las 73 físicas de ese hueco. DELTA mantiene un palé de 120 reservado y su matrícula. |
| 3. Preparación avanzada, oleada y consolidación | `PickingWavesTest` separa dos cubetas, rechaza cruce de pedido y lecturas de otra ubicación y acredita traspasos 12 + 6. Dos unidades pendientes quedan fuera del traspaso. Dos trabajos de packing, reservas y saldo físico conservados, cero movimientos. |
| 4. Packing, carga y expedición | `PackingStationTest` y `DispatchManifestTest` exigen cuadrar bultos y carga, probar faltante parcial y confirmar salida una sola vez. En NIMBO el saldo de la partida 100 → 76 produce un único movimiento −24 incluso tras repetir el envío. |
| 5. Devolución, inspección y reincorporación | Solicitud de siete contra la expedición, seis recibidas. Inspección conserva el saldo previo. Cuatro conformes vuelven a disponible en B-03-01, dos dañadas quedan en cuarentena en B-06-01 con evidencia privada. Unidades retenidas elegibles 0. La repetición de solicitud y retención conserva el expediente y sus movimientos. |
| 6. Recuento, discrepancia y ajuste | Dos personas cuentan 73 contra 76. El saldo se mantiene hasta la aprobación. Se aplica una sola vez el ajuste −3. `BlindInventoryCountTest` comprueba que un cambio de stock invalida una observación antigua. |
| 7. Reposición y cross-docking | `PdaPickingReplenishmentTest` confirma una vez el traslado de 13, origen 30 → 17, destino 0 → 13, reservas conservadas y movimiento global 0. `CrossDockingTest` confirma una recepción +6, reserva 6 y expedición −6 del mismo lote tras packing y manifiesto, con dos movimientos y saldo 0. |
| 8. Correspondencia con 2D y 3D | Chrome abre A-01-01. Plano y enlace de stock muestran artículo `U15-NIMBO-01`, lote `LAB-NIMBO-1`, 73 registradas, 10 reservadas. La tabla de stock muestra 63 disponibles. Norte muestra 25 libres, 3 ocupadas, 1 reservada, 4 bloqueadas y 3 en cuarentena. |
| 9. Simulación y planificación | Chrome guarda 200 palés iniciales, +20 entradas y −10 salidas por jornada durante 10 jornadas. Pico 310 antes de salidas, cierre 300. Norte ofrece 25 huecos y quedan 285 sin encaje. Sur ofrece 0 para el supuesto NIMBO por alcance de la nave y configuración física. El cálculo de trabajo usa 2 operarios y 1 equipo ficticios, sin tiempo de recorrido por falta de medición validada. `CapacityPlanningTest` coteja ausencia de efectos operativos. |
| Preliquidación U15.1 | `LogisticsBillingTest`, escenario Atlas de Hilo 2, 34 conceptos, 30 días verificados y 139,49 €. Revisión, cierre y exportación conservan stock y movimientos. Un movimiento de devolución por sí solo no genera un cargo de recepción sin hecho WMS elegible. El ajuste de un cargo de la expedición exige revisión explícita. |

**Saldo de NIMBO al cierre.** 162 iniciales admitidas −24 expedidas +4 reincorporadas +2 retenidas −3 por ajuste = **141 físicas**. 12 bloqueadas y 2 retenidas están fuera de la elegibilidad. Quedan 127 elegibles, 10 reservadas y 117 disponibles sin carga pendiente. El bloqueo aporta un movimiento con delta 0. DELTA conserva 480 físicas, 120 reservadas y 360 disponibles.

**Límites de la evidencia.** Cross-docking acredita una recepción por línea y unidades sueltas en este corte. Hilo 1 prepara el delta para varias recepciones por línea y palés. Las pruebas de cubetas, manifiesto, reposición y Atlas son casos funcionales aislados. El caso persistente permite visitar el retorno, la partida ajustada y el plano, con trazabilidad de una sola expedición de NIMBO. La aceptación física y la extensión real siguen pendientes.

### Incidencias para Hilo 3

- **U11 · cobertura de una línea con dos recepciones.** En el quinto corte, crear un pedido de seis unidades, publicar y asignar proceso cross-docking y admitir dos entradas de tres unidades del mismo artículo y lote en la misma ubicación. El WMS conserva una partida física de seis con dos movimientos de entrada. Al llamar dos veces a `picking.processes.crossdock.link`, una por cada ID de movimiento, cada petición devuelve 422. Quedan 0 enlaces, 0 unidades reservadas para esa línea y 6 físicas. Reproducido en SQLite, 1 caso y 8 aserciones. Hilo 1 mantiene la ampliación de varias entradas por línea y palés.
- **U07 × U09 · tratamiento económico de devolución.** En el recorrido NIMBO, `BillingSources::operations` incluye tres hechos de recepción, 162 de la entrada de origen, 4 del albarán de reincorporación y 2 del albarán de la retención. La salida original aporta 24. No aparece abono automático de la expedición. El quinto corte considera fuente facturable cada nuevo albarán confirmado de retorno. Hilo 2 prepara excluir los dos albaranes de retorno de la recepción automática, con ajuste o servicio adicional revisado cuando proceda según contrato. Tras integrar el delta, ejecutar `U15OperationalLabTest` con `WMS_U15_RETURN_RECEIPTS_BILLING=excluded`: deben quedar 162 y 24 como hechos automáticos y mantenerse el saldo físico de 141, incluidas las 2 en cuarentena.
- Se corrigió la carga de demo para respetar los campos reales de línea de pedido y la comprobación de cuarentena para seguir su relación con el albarán. Los servicios operativos de la candidata no se editaron.


### Capturas de Chrome sobre MySQL local
- [Plano 2D](evidencias/u15-hilo5/01-plano-2d-nimbo.jpg)
- [Plano 3D](evidencias/u15-hilo5/02-plano-3d-nimbo.jpg)
- [Stock filtrado por ubicación](evidencias/u15-hilo5/03-ficha-stock-nimbo.jpg)
- [Escenario de 200 palés](evidencias/u15-hilo5/04-capacidad-200-pales.jpg)
- [Retorno con reincorporación y retención](evidencias/u15-hilo5/05-devolucion-mixta-nimbo.jpg)

### Reproducción

1. Abrir la rama en un worktree limpio con los paquetes de los locks instalados y compilar con `npm run build`. Preparar un MySQL 8.4 nuevo en loopback con esquema vacío `wms_u15_demo` y credenciales sintéticas propias. Verificar el puerto y destino antes de migrar.
2. En la sesión del proceso establecer `APP_ENV=testing`, una `APP_KEY` de ensayo, `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT` del laboratorio, `DB_DATABASE=wms_u15_demo` y los datos de acceso del laboratorio. Dejar `DB_URL` y `DB_SOCKET` vacíos. Establecer `MAIL_MAILER=array`, `QUEUE_CONNECTION=sync`, `CACHE_STORE=array`, `DECA_DISPATCH_ENABLED=false`, y `WMS_U15_DEMO_PASSWORD` con una contraseña sintética de al menos 16 caracteres. La preparación se hizo sin archivo .env.
3. Ejecutar `php artisan migrate --force`, `php artisan db:seed --class=U15OperationalLabSeeder --force`, `php artisan db:seed --class=U15OperationalReplaySeeder --force` y `php vendor/bin/phpunit tests/Integration/U15OperationalLabTest.php`. El escenario usa la fecha del laboratorio para recepción y caducidades relativas. Los IDs y claves de idempotencia se generan al ejecutar.
4. Con `SESSION_DRIVER=file` y una cookie exclusiva, iniciar `php artisan serve --host=127.0.0.1 --port=19435 --no-reload`. Acceder con `admin-u15@example.test` y la contraseña de ensayo. Abrir Almacén visual, seleccionar A-01-01 y seguir el enlace a Stock. En Devoluciones, abrir el expediente de NIMBO. En Planificar capacidad, seleccionar NIMBO, ambas naves y los supuestos de 200/20/10 por 10 jornadas.
5. Ejecutar la campaña en otro esquema descartable MySQL y SQLite en memoria. Lista reproducible de pruebas funcionales en el bloque de verificación. Las pruebas de carrera de devoluciones usan su esquema y puerto pactados en un contenedor separado.


## U15.4 · Preparación del piloto

Todos los identificadores de esta tabla corresponden al laboratorio. Cada fila representa una propuesta que Almacén y Administración deberán evaluar por separado en la nave real candidata.

| Perfil | Cliente ficticio | Nave ficticia | Circuito base | Avance condicionado |
| --- | --- | --- | --- | --- |
| Unidades por lote, caducidad y reserva | U15-NIMBO | U15-NORTE | Recepción, preparación tradicional, albarán y ajuste autorizado | Tras conciliación y formación, ensayar ubicación guiada, picking por zona y cubeta, packing y carga con manifiesto. |
| Palés identificados y composición controlada | U15-DELTA | U15-SUR | Preparación por palé en el circuito autorizado del cliente | Con altura, carga, huecos, matrículas y tolerancia acreditadas, ensayar reserva por matrícula y política vigente de redondeo. |
| Tránsito por unidades | U15-NIMBO | U15-NORTE | Entrada confirmada y expedición ordinaria | Activar cross-docking tras acreditar muelle segregado, lote, cantidad disponible, enlace recepción-pedido y lectura de carga. |
| Devoluciones | U15-NIMBO y U15-DELTA | Norte y Sur, con cuarentena segregada | Recepción de devolución e inspección bajo autorización | Exigir evidencia privada, tope por expedición y decisión por destino. Conservar en cuarentena hasta resolución autorizada. |

### Condiciones físicas a documentar

| Evidencia | Responsable | Comprobación antes de abrir |
| --- | --- | --- |
| Lectura | Almacén | Registrar terminal y perfil. Escanear artículo, ubicación, lote y matrícula en la nave. Probar etiquetas dañadas, desconexión y repetición. Verificar el último acuse antes de repetir una acción física. |
| Impresión | Almacén e informática | Probar impresora y consumible en muelle y preparación. Verificar código, contraste, adhesión, tamaño y lectura tras manipulación. Retirar copias sobrantes y reconciliar la relación matrícula-partida. |
| Huecos y equipos | Responsable de instalaciones | Levantar planta, altura útil por nivel, peso, volumen, orientación, tipo de mercancía, capacidad y zonas restringidas. Conservar fecha, responsable y evidencia de acreditación. |
| Ruta | Prevención y Almacén | Recorrer origen y destino con el equipo autorizado. Comprobar anchura, giros, cruces peatonales, puertas, gálibo, zonas de espera y desvío seguro. Registrar sentido, equipo, alcance, fecha y referencia de la medida. |
| Turnos y formación | Jefatura de turno | Dos operarios diferenciados para recuentos, responsable de devolución, sustituto y escalado. Repetir lectura errónea, falta parcial, desconexión, retención y cierre de turno en el simulador antes del ensayo físico. |

### Secuencia de activación y conciliación

1. Administración autoriza explícitamente cliente, nave, perfil y alcance. Almacén asigna responsables, equipos y un turno de observación. Confirmar convivencia con los pedidos tradicionales. Abrir una ventana de control por alcance.
2. El responsable de turno registra el corte e identifica existencias por artículo, lote, matrícula y ubicación, reservas activas, cargas preparadas, viajes y retenciones abiertas. Administración guarda el saldo y el último ID de movimiento, la lista de pedidos vivos y la preliquidación aún abierta. Cotejar con el recuento físico y resolver cualquier diferencia previa al alta.
3. Ejecutar un documento acotado y conservar IDs de operación, línea, pedido, albarán, movimiento, manifiesto y devolución. Cada responsable firma el acuse de su tramo y valida el impacto esperado. Las tareas y las reservas de preparación no aumentan el saldo físico.
4. Conciliar el nuevo saldo como saldo inicial más entradas y devoluciones contabilizadas, menos expediciones, más ajustes autorizados. Los traslados mantienen el total de la nave y deben conservar contrapartida por ubicación. Confirmar el remanente de reserva, pérdida de elegibilidad por bloqueo/cuarentena y la no duplicidad de albarán, movimiento y cargo.
5. Con un resultado incierto, el operario para el tramo y comunica al jefe de turno. Antes de reintentar, comprobar el acuse de operación, escaneo, partida y contador de movimientos. Con diferencia física, realizar segundo recuento y elevar a Administración. Con diferencia documental o económica, Administración e Hilo 2 revisan la fuente y el abono procedente. Con una etiqueta o una ruta insegura, el responsable de turno mantiene el área cerrada. Registrar decisión, evidencia, responsable y hora.
6. Si el ámbito requiere volver al circuito tradicional, dejar de generar tareas avanzadas para ese alcance. Conciliar primero tareas activas, reservas, matrículas y mercancía en tránsito. La reanudación requiere validación de Administración y de Almacén.

### U13.6 · Cuaderno para calibración autorizada

| Captura por jornada completa (Europe/Madrid) | Fuente y trazabilidad |
| --- | --- |
| Alcance, fecha local, tipo de jornada, turno, operarios y equipos efectivos | Aprobación, parte de turno y listado de jornadas excluidas con motivo. Mantener el supuesto del escenario con fecha de corte y versión. |
| Unidades de entrada y salida por cliente y nave | Libro nativo por tipo exacto `RECEIPT` y `DISPATCH`, `effective_at` UTC entre límites de Madrid. Excluir el original si tiene reversión efectiva antes del cierre de consulta. Conservar el ID del movimiento y el intervalo. |
| Tarea y tiempo transcurrido | `OperationalTask.started_at` / `closed_at`. Registrar esperas, pausas, incidencias y tipo de operación por separado. El tiempo transcurrido incluye esperas. |
| Corte y expedición | `DispatchManifest.cutoff_at` y `GoodsDispatch.sent_at` unidos por el vínculo nativo de manifiesto y expedición. |
| Distancia de recorrido | Medición con equipo, condiciones, sentido y evidencia. Una distancia en planta solo describe geometría. |
| Saldo por ubicación al cierre | Exportación por alcance y hora, lote, matrícula, unidades, reservas y estado. El saldo administrativo calculado por cliente tiene cobertura distinta. |

Recoger al menos cinco jornadas completas comparables para el contraste disponible. Cruzar previsión congelada con eventos exactos, calcular error absoluto medio de entradas y salidas y conservar el número de días y las exclusiones. Validar de forma específica saldos y pedidos antes de calibrar el panel. El ensayo sintético deja las observaciones reales y los resultados de calibración pendientes.

## Punto de control · 18/12/2026 16:32 Madrid

Rama `codex/ubika-u15-operativa-hilo5`, desde el SHA del quinto corte. MySQL 8.4.13 propio en loopback con esquema de demostración vacío, .env ausente y servicio web independiente previsto. Matriz y preparación guardadas. Se está validando la primera carga sintética para ejecutar los recorridos y recoger saldos y capturas. El código de la carga queda local hasta que funcione en el laboratorio.

**Reanudación.** DEC-001, identifica CASA o TRABAJO por ruta y remoto, conserva todos los pendientes, coteja GitHub y Forge en lectura y abre un worktree limpio de `codex/ubika-u15-operativa-hilo5` sobre el quinto corte publicado. DEC-002, tras cada avance significativo y antes de pruebas prolongadas, actualiza este informe, SESSION_LOG.md, memoria y resumen compartido, y publica un punto seguro con SHA, pruebas, limitaciones y siguiente acción. Continúa por el ensayo MySQL vacío, la carga de demo, los nueve recorridos y la aceptación del piloto aún física. Conserva la operativa tradicional y el límite de scope del Hilo 5.
Punto de control de las 16:49 de Madrid. Carga, recorrido, cinco capturas y reproducciones de cruce en el worktree de Hilo 5. Código y capturas aún locales. MySQL foco 73/1.757, conciliación 1/43 y concurrencia de devoluciones 3/17. Límite cross-docking SQLite 1/8. Se esperan los resultados finales de la suite completa y Vite independiente antes de publicar código.

## Verificación y cierre · 18/12/2026 Madrid

| Control | Resultado |
| --- | --- |
| Suite Laravel, SQLite en memoria, cuatro grupos del mismo conjunto de 134 archivos | 1.334 casos, 12.855 aserciones, cero fallos. Una omisión prevista de la tabla simulada de faltantes, porque el corte incorpora su productor real. |
| Foco en MySQL 8.4.13 propio, esquema de pruebas aparte | 73 casos, 1.757 aserciones. |
| Conciliación de la demo MySQL con HTTP y fuentes U09 | 1 caso, 43 aserciones. Ambos seeders rechazaron repetir la carga sobre la demo poblada y el balance se conservó. |
| Carrera de devoluciones en MySQL 8.4.13 independiente | 3 casos, 17 aserciones. Impide doble reincorporación y conserva un solo albarán al repetir. |
| Límite de dos entradas cross-docking | 1 caso, 8 aserciones en SQLite sobre el quinto corte, más el recorrido positivo del foco MySQL. |
| Vite en el worktree, dependencias locales independientes | 88 módulos compilados. |
| Pint y diff | Pint sobre los tres archivos PHP del delta. Revisión de `git diff --check` y alcance contra la base. |

El foco de 73 casos pasó a `php vendor/bin/phpunit` estos archivos de una sola vez. La demostración y la carrera usan sus comandos y esquemas específicos.

```text
tests/Feature/GuidedPdaReceiptTest.php
tests/Feature/StockPutawayTest.php
tests/Feature/StockReservationTest.php
tests/Feature/AutomaticUnitDispatchLoadingTest.php
tests/Feature/GuidedPickingTest.php
tests/Feature/PickingWavesTest.php
tests/Feature/PackingStationTest.php
tests/Feature/DispatchManifestTest.php
tests/Feature/MixedReturnTest.php
tests/Feature/BlindInventoryCountTest.php
tests/Feature/PdaPickingReplenishmentTest.php
tests/Feature/CrossDockingTest.php
tests/Feature/WarehouseVisualTest.php
tests/Feature/CapacityPlanningTest.php
tests/Feature/LogisticsBillingTest.php
tests/Feature/ShiftBoardTest.php
tests/Feature/TrainingLabTest.php
```

**Estado Git y Forge.** Base de código escogida por Hilo 3 `0bce6d86e1946e6de5775f3e0cc43893ec62a526`. Su rama también publicó `e1b1afc7e270867e7aa4b6e185b96d52b10690c8`, con cambios de documentación de recuperación y sesión. La presente rama conserva la base validada. GitHub main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6` y Forge `86145444` cotejados en lectura. El checkout principal de TRABAJO queda en `39d4212aa38f457ef4b88ab3c1904c1e709c2ef0`, con seis cambios versionados y 3.865 archivos ajenos sin seguimiento. La base de datos sintética, sus archivos privados y los artefactos de Vite son locales al laboratorio de TRABAJO. CASA no es accesible desde esta sesión.

**Relevo.** DEC-001, identifica CASA o TRABAJO por ruta, origen y Git común, conserva todos los pendientes, coteja GitHub y Forge en lectura y recupera `codex/ubika-u15-operativa-hilo5` en un worktree limpio. DEC-002, tras cada avance significativo y antes de pruebas prolongadas, actualiza este informe, SESSION_LOG.md, la memoria y el resumen compartido, y publica un punto seguro con SHA, pruebas, limitaciones y próxima acción. Hilo 3 puede cotejar primero los dos cruces en laboratorio: repetir NIMBO con el delta económico de Hilo 2 y repetir el caso cross-docking 3+3 sobre el futuro delta de Hilo 1. Almacén conserva pendiente el piloto físico con aprobación independiente y la toma de jornadas autorizadas para U13.6. Mantener el circuito tradicional durante la preparación.

[Historial de Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86145444) · [Rama de desarrollo](https://github.com/maximoslu/WMS_LARAVEL/tree/codex/ubika-u15-operativa-hilo5)
