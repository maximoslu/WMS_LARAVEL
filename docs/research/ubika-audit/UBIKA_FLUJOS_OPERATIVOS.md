# UBIKA-AUDIT · Flujos operativos y conciliación

Las cifras son ejemplos de la demo, en unidades. El stock visible de Catálogo se midió con la misma referencia antes y después. Los movimientos de traslado anotan una cantidad trasladada, que no debe sumarse como entrada neta.

## A · Cliente sencillo · desde recepción hasta expedición

Albarán ficticio sin código de barras, Nave 3. Oficina → Recepción permitió ver previsto, recibido y pendiente. PDA → Nave 3 → Recepción → Siguiente tarea abrió el cotejo, con SKU o cantidad escrita y sugerencia de playa. La salida posterior se probó con un pedido propio de dos unidades.

| Paso | ENV-TAP38 | ENV-FIL500 | ENV-ESQ100 | Evidencia |
| --- | ---: | ---: | ---: | --- |
| Antes | 960 | 2.700 | 60.000 | Albarán con 144/216/3.000 previstas y cero recibidas. |
| Cantidad escrita `-1` y Coteja | 961 | 2.700 | 60.000 | En oficina la primera línea pasó a 1 recibida y 143 pendientes. El libro registró +1. |
| Cotejo de lo restante, antes del cierre | 1.104 | 2.916 | 63.000 | Atajos para apuntar 143/216/3.000. Líneas completas con albarán aún abierto. |
| Cerrar recepción | 1.104 | 2.916 | 63.000 | El terminal confirmó creación de tareas de ubicación. El libro ya contenía las entradas. |
| Ubicar la primera línea | 1.104 | 2.916 | 63.000 | Traslado 144 de playa a calle sugerida, sin nuevo asiento de entrada. Las otras dos líneas quedan para ubicación. |

El caso de prueba de cantidades usa `-1` sólo como entrada operativa inválida. El resultado fue una unidad positiva, conservada en el libro como parte de las 144 previstas. El saldo quedó conciliado al completar 143 restantes. Este hallazgo corresponde a la demo. Su causa interna queda sin confirmar y no implica una incidencia en MAXIMO.

En la tarea de carretillero, la PDA mostró **144 unidades / 6 palés**, capacidad sugerida de 32 palés más y dos escaneos. El código erróneo de artículo fue rechazado. Tras aceptar el SKU, borrar el destino precargado y escribir un hueco inexistente rechazó el segundo escaneo. El destino correcto completó la tarea desde la entrada manual. Esto no acredita una cámara ni lector físico.

### Salida con transporte propio

En `AUD-A-20261224`, dos confirmaciones de una unidad en picking desde `N3-C17` dejaron dos movimientos SALIDA −1 y bajaron ENV-TAP38 de **1.104 a 1.102** antes de packing. La estación completó 2/2, primero mediante la opción sin etiqueta y después con el recuento de la unidad restante. Se formó un bulto con referencia de transporte propia de la demo. La zona de expedición lo mostró como **Expedido → MAN-0052, falta firma**, con un bulto. El detalle del pedido, tras recarga, seguía mostrando **Listo para enviar**. Las dos vistas se comprobaron por separado. En la segunda fase una firma sintética llevó MAN-0052 a Firmado/en tránsito y el pedido a Enviado. La diferencia de estados separa en este caso la asignación del bulto al manifiesto y la salida comercial firmada. No se observó otro descuento atribuible al manifiesto.

## B · Cliente mixto · traslado, picking e incidencia acreditados

En Nave 4, la PDA asignó cinco unidades de MAT-CEM25 desde playa a N4-C01. La ficha de calles mostró para esa calle **10 de fondo × 2 alturas, 19/20 ocupadas**, un palé libre con esa referencia. En una primera pasada, al alternar sesión oficina/PDA en el mismo Chrome, la propia calle sugerida fue rechazada como inexistente. Se soltó la tarea y la oficina confirmó **5.413** unidades intactas. En una sesión PIN independiente, la misma tarea, EAN y destino se aceptaron. Libro: un traslado de cinco unidades y **5.413** antes y después. La relación causal entre sesiones, preferencia de nave y rechazo no quedó demostrada.

Separadamente, el rol picker de Nave 1 ofreció una primera línea de 160 unidades/4 palés y un origen de código N3. El encabezado seguía en Nave 1. La tarea se devolvió a la cola mediante la salida confirmada y se dejó sin preparación física. Esto plantea un cotejo de relación nave de tarea, expedición y origen. Por sí solo no demuestra un error de ámbito ni prueba el pedido mixto anunciado en la guía.

**B2, salida mixta.** Pedido propio `AUD-B-20261224`, Distribuciones Ejemplo, DIS-ACEI1, **85 unidades** como un palé y 10 unidades. Tras una confirmación la PDA dejó 1/85 y el libro registró SALIDA −1 en N1-E03-A1-H1, con físico **6.311 → 6.310** antes de packing. La toma rápida de las 84 restantes se rechazó porque se repartían entre ubicaciones. Se registró el faltante sólo en el pedido de prueba. Éste quedó en incidencia de picking, con reposición pendiente y sin etiqueta habilitada. El desenlace acredita el manejo observado de este faltante.

**B3, segunda fase.** `AUD02-B3-20261224`, 10 unidades. Tras el alta seguían 6.310 físicas. Picking desde N1-E03-A1-H1 dejó 7/10, siete registros y 6.303 físicas. Hubo 3 pendientes de recoger y 0 expedidas en el punto de parada. El portal mostró En preparación, 7/10, físico agregado 6.303, 6.186 disponibles y 117 reservadas del artículo. Esos dos últimos totales abarcan otros pedidos y no se atribuyen a B3. Recarga y liberación conservaron el avance. La acción visible para continuar con menos abría una incidencia de falta con recuento y se canceló. Quedan por acreditar dos viajes, documentos y cierre del remanente con el mismo pedido. MAXIMO acredita ese escenario en `PartialDispatchClosureWithDecaTest`: 700 y 300 unidades de salida, dos albaranes y DECA, primera tanda intacta.

## C · Cliente avanzado · lote, caducidad y excepción comprobados

En Informes → Retirada de lote, periodo 24/11–24/12 y lote ficticio L261120, el resultado enlazó un albarán de origen con cuatro referencias y mostró **20 pedidos / 400 unidades** de ALI-ARROZ1 expedidas, con fecha, pedido y destinatario en el ámbito de la demo. En ese informe, el arroz figuraba con 576 unidades de entrada. La resta 576−400 sólo describe el tramo mostrado. No equivale por sí sola a saldo físico actual. Caducidades del portal mostró filas con lote, ubicación, cantidad y vencimiento, ordenadas por fecha según su descripción.

**C2, entrada trazada y ubicación.** En `ENT-C-HOY`, Nave 2, el cotejo de pasta rechazó primero lote vacío y después caducidad vacía, con cero unidades recibidas en ambos controles. Con datos completos se incorporaron +720 leche, +320 pasta y +120 cacao. Los saldos quedaron en **9.120 / 3.840 / 2.280**. La ubicación posterior movió un palé de leche de 120 unidades a `N2-E02-A2-H3`, dejó 600 en playa y mantuvo el físico total.

**C3, aviso FEFO.** En `AUD-C-20261224`, la PDA propuso `L260925`, con caducidad anterior y origen `N2-E04-A3-H2`. Se escaneó el lote válido `L261218` del mismo artículo. La pantalla avisó que debía salir antes el prioritario y permitió continuar. Packing contó la unidad mediante emulación de lector por teclado y dejó el pedido listo. El libro registró SALIDA −1 desde `N2-E02-A2-H3`; físico de leche **9.120 → 9.119**. La última consulta fiable de expedición seguía en Listo. Quedan por confirmar su cierre y firma.

**C4, segunda fase.** Artículo propio `AUD02-C4-LOTE`, dos lotes de dos unidades. ANT entró primero y vence el 18/06/2027. NUE entró después y vence antes, el 18/02/2027. Después de ubicar ANT en H2 y NUE en H3, la PDA propuso NUE. La técnica avanzada mostraba FIFO y lote/caducidad activado. El ensayo acredita una selección FEFO para este artículo y esta configuración. Queda por comprobar la precedencia bajo técnicas explícitas alternativas y si la excepción deja motivo auditado. La prueba de C3 con aviso no bloqueante no resuelve esa auditoría.

| Fase C4 | Físico | ANT / NUE | Hecho registrado |
| --- | ---: | --- | --- |
| Recepciones A y B | 4 | 2 / 2 en playa | +2, +2, ambos albaranes Completado. |
| Ubicar | 4 | 2 en H2 / 2 en H3 | Dos traslados sin delta. La estantería exigió informar unidades/palé. |
| Picking, packing, firma | 3 | 2 / 1 | Salida −1 en picking. Un bulto C4, MAN-0053 firmado, pedido Enviado / SHIPPED. Sin segundo descuento. |
| Reingreso tras inspeccionar | 4 | 2 / 2 | Una devolución del mismo pedido y lote, sin reembolso. |
| Retener y liberar ANT | 4 | 2 / 2 | Bloqueo y liberación de dos unidades, delta cero. Disponible 1→3 con una reserva en el control de portal. |

## Continuidad AUD-03

B3 se conserva en 7/10, sin reescaneo ni cierre forzado. El ajuste visible de reparto de pedidos entre naves no demuestra una segunda expedición parcial del mismo pedido. Para C4 se reutilizó el stock de dos lotes para un recuento preventivo. Desde Nave 1 no se observó alta de tareas por su SKU; desde Nave 2 se crearon dos tareas de recuento en H2/H3. La PDA de inventario ofreció antes un trabajo anterior, que se soltó sin contar. No hubo ajustes y las dos tareas propias quedan en cola. El nuevo PO de una unidad se dejó en Borrador sin envío ni recepción. Portal confirmó 4 físicas, 2 disponibles y 2 reservadas. E43–E45.

## Criterios para MAXIMO en los tres casos

- `GoodsReceiptConfirmationService` e `InventoryMovementService` conservan la contabilización al confirmar. `StockAvailability` separa elegible, reserva, preparado y solape. Conservar físico sin descuento antes de expedir. Una reubicación debe mover ubicación con delta global cero, preservando la identidad.
- Un escaneo inválido debe conservar cantidades y libro. Probar `-1`, cero, exceso, lugar inexistente, lote ajeno al pedido y reintento tras desconexión. Asegurar respuestas legibles en el móvil y rechazo servidor en los puntos de escritura.
- Para un informe por lote, cotejar origen, partida, documentos, cantidades por destino y reversión. Medir a igual ámbito, fechas y universo antes de comparar cifras.
