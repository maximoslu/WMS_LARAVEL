# UBIKA-AUDIT · Flujos operativos y conciliación

Las cifras son ejemplos de la demo, en unidades. El stock visible de Catálogo se midió con la misma referencia antes y después. Los movimientos de traslado anotan una cantidad trasladada, que no debe sumarse como entrada neta.

## A · Cliente sencillo · recepción y ubicación acreditadas

Albarán ficticio sin código de barras, Nave 3. Oficina → Recepción permitió ver previsto, recibido y pendiente. PDA → Nave 3 → Recepción → Siguiente tarea abrió el cotejo, con SKU o cantidad escrita y sugerencia de playa. El pedido de salida posterior queda pendiente de prueba para este caso.

| Paso | ENV-TAP38 | ENV-FIL500 | ENV-ESQ100 | Evidencia |
| --- | ---: | ---: | ---: | --- |
| Antes | 960 | 2.700 | 60.000 | Albarán con 144/216/3.000 previstas y cero recibidas. |
| Cantidad escrita `-1` y Coteja | 961 | 2.700 | 60.000 | En oficina la primera línea pasó a 1 recibida y 143 pendientes. El libro registró +1. |
| Cotejo de lo restante, antes del cierre | 1.104 | 2.916 | 63.000 | Atajos para apuntar 143/216/3.000. Líneas completas con albarán aún abierto. |
| Cerrar recepción | 1.104 | 2.916 | 63.000 | El terminal confirmó creación de tareas de ubicación. El libro ya contenía las entradas. |
| Ubicar la primera línea | 1.104 | 2.916 | 63.000 | Traslado 144 de playa a calle sugerida, sin nuevo asiento de entrada. Las otras dos líneas quedan para ubicación. |

El teatro de prueba de cantidades usa `-1` sólo como entrada operativa inválida. El resultado fue una unidad positiva, conservada en el libro como parte de las 144 previstas. El saldo quedó conciliado al completar 143 restantes. Este hallazgo corresponde a la demo. Su causa interna queda sin confirmar y no implica una incidencia en MAXIMO.

En la tarea de carretillero, la PDA mostró **144 unidades / 6 palés**, capacidad sugerida de 32 palés más y dos escaneos. El código erróneo de artículo fue rechazado. Tras aceptar el SKU, borrar el destino precargado y escribir un hueco inexistente rechazó el segundo escaneo. El destino correcto completó la tarea desde la entrada manual. Esto no acredita una cámara ni lector físico.

## B · Cliente mixto · traslado acreditado y salida parcial pendiente

En Nave 4, la PDA asignó cinco unidades de MAT-CEM25 desde playa a N4-C01. La ficha de calles mostró para esa calle **10 de fondo × 2 alturas, 19/20 ocupadas**, un palé libre con esa referencia. En una primera pasada, al alternar sesión oficina/PDA en el mismo Chrome, la propia calle sugerida fue rechazada como inexistente. Se soltó la tarea y la oficina confirmó **5.413** unidades intactas. En una sesión PIN independiente, la misma tarea, EAN y destino se aceptaron. Libro: un traslado de cinco unidades y **5.413** antes y después. La relación causal entre sesiones, preferencia de nave y rechazo no quedó demostrada.

Separadamente, el rol picker de Nave 1 ofreció una primera línea de 160 unidades/4 palés y un origen de código N3. El encabezado seguía en Nave 1. La tarea se devolvió a la cola mediante la salida confirmada y se dejó sin preparación física. Esto plantea un cotejo de relación nave de tarea, expedición y origen. Por sí solo no demuestra un error de ámbito ni prueba el pedido mixto anunciado en la guía.

**B2, punto de continuación.** En oficina, filtrar Distribuciones Ejemplo y Nave 1, identificar un pedido de palé y cajas sueltas y registrar su referencia de auditoría. Anotar antes físico, reservado, preparado y disponible por línea y ubicación. Contrastar con la siguiente tarea en el PIN de Nave 1 antes de confirmar. Si el primer pedido de la cola es otro, soltarlo mediante el flujo normal. Hacer dos tandas y usar transporte propio de laboratorio, comprobar saldo y documentos por viaje, con packing, carga, salida y cierre separados. Comparar conservar el remanente con el acta MAXIMO P0 (7 + 3).

## C · Cliente avanzado · trazabilidad histórica acreditada

En Informes → Retirada de lote, periodo 24/11–24/12 y lote ficticio L261120, el resultado enlazó un albarán de origen con cuatro referencias y mostró **20 pedidos / 400 unidades** de ALI-ARROZ1 expedidas, con fecha, pedido y destinatario en el ámbito de la demo. En ese informe, el arroz figuraba con 576 unidades de entrada. La resta 576−400 sólo describe el tramo mostrado. No equivale por sí sola a saldo físico actual. Caducidades del portal mostró filas con lote, ubicación, cantidad y vencimiento, ordenadas por fecha según su descripción.

**C2, punto de continuación.** Seleccionar un artículo trazado y usar dos lotes nuevos y distinguibles. Registrar una entrada cuya fecha de recepción y vencimiento tengan órdenes opuestos. Configurar sólo dentro del ámbito autorizado del caso, conforme al perfil pactado. Comprobar qué lote propone la tarea, si hay una excepción con motivo y cómo se refleja en salida e informe. Distinguir FIFO (antigüedad de entrada) de FEFO (vencimiento). El informe estableció rastreo histórico, no una prueba causal de la selección FIFO/FEFO ni una expedición nueva.

## Criterios para MAXIMO en los tres casos

- `GoodsReceiptConfirmationService` e `InventoryMovementService` conservan la contabilización al confirmar. `StockAvailability` separa elegible, reserva, preparado y solape. Conservar físico sin descuento antes de expedir. Una reubicación debe mover ubicación con delta global cero, preservando la identidad.
- Un escaneo inválido debe conservar cantidades y libro. Probar `-1`, cero, exceso, lugar inexistente, lote ajeno al pedido y reintento tras desconexión. Asegurar respuestas legibles en el móvil y rechazo servidor en los puntos de escritura.
- Para un informe por lote, cotejar origen, partida, documentos, cantidades por destino y reversión. Medir a igual ámbito, fechas y universo antes de comparar cifras.
