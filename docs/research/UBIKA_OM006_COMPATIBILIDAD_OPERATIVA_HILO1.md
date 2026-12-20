# OM-006 · Guía de aceptación de la operación clásica · Hilo 1

18/12/2026, Madrid · Administración / Almacén · TRABAJO. Candidata `723d6a338a0693fd606165036bc1adc8f742c376` frente a main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. El código funcional es el de `0f714d0c53019659727eaf2f6513cf4d55c8a9a1`, con ajuste de prueba `bff745ff`. Orden `08a880e`.

## Guía para Almacén y Administración

Usar un cliente y una nave de prueba por perfil. Dar de alta un artículo, confirmar la entrada en su ubicación, crear y reservar el pedido, preparar y confirmar la carga. Después de expedir, descargar el albarán y comprobar stock, reserva y movimientos. Repetir la solicitud de salida sobre la expedición ya registrada y confirmar que no aparece otro descuento. Para rectificar o ajustar, usar el circuito autorizado y conciliar el saldo anterior, la reversión y el nuevo saldo antes de dar el caso por aceptado.

| Perfil | Resultado esperado y obtenido en ambas referencias |
| --- | --- |
| Unidades | 40 → 35 al expedir 5. |
| Unidades y lotes | 40 → 35, con el lote original en el movimiento. |
| Ubicaciones | 40 → 20 al expedir un palé, con la ubicación de calle conservada. |
| Huecos | 40 → 20 al expedir un palé, con el hueco conservado. |
| Palés completos | 40 → 20 al expedir un palé entero de 20. |
| Palés, picos y unidades | En sus tres líneas, 40 → 20, 47 → 40 y 40 → 35 respectivamente. |
| Delivery clásico | Un palé de 20 y destino en el albarán. Aplicar los casos comerciales de 9.000 sólo con la modalidad autorizada. |

En las siete variantes se verificaron reserva previa, descarga del PDF, saldo final y rechazo al consultar el pedido desde otro cliente. En la candidata, Delivery autorizada reserva y expide 10.000 o 9.700 desde 9.000 solicitadas según los dos palés reales del ensayo. Los perfiles exacto y mixto conservan 9.000. Sin disponibilidad suficiente, el circuito devuelve 422 sin reserva. TI-AUTOMOTIVE conserva su autorización exclusiva: comprobar saldo cero y negativo y confirmar que un cliente distinto no puede utilizarla.

## Evidencia y decisión

- MySQL 8.4.13 propio en `127.0.0.1:33791`, esquemas separados. **Main (90 migraciones) y candidata (128), 16 pruebas / 291 aserciones cada una.** Siete perfiles 7/186, canario de alta/entrada 1/35, y ocho casos de TI-AUTOMOTIVE, rectificación y reversión de entradas y salidas, reubicación y regularización 8/70. Se reutiliza el ensayo OM-001 de main sobre 128, 7/186, porque el esquema de la candidata coincide en migraciones.
- INC-003. En ambas referencias se comprobó el alta en Artículos (302), alta rápida en Entradas (201), reintento de la misma referencia (200, mismo ID) y confirmación de dos palés de 12 (un solo movimiento de 24). La espera original no se reprodujo. El HTTP y la causa del incidente original siguen sin acreditar. Si reaparece, registrar hora Madrid, ruta y estado HTTP de ese intento. El canario temporal y los registros detallados quedan en `laboratorio` de TRABAJO.
- Candidata, foco adicional 5/126. Delivery comercial, devolución anunciada con contabilización tras decisión autorizada y controles del modo clásico. El RMA guiado queda sujeto a su propia configuración. Las verificaciones de equipos, navegación PDA y etiquetas físicas corresponden al ensayo de Almacén.
- **Conforme en laboratorio, sin bloqueo operativo reproducido.** El delta contiene sólo esta guía. La decisión externa de este frente es confirmar por perfil los operadores, naves y recuentos que firmarán Almacén y Administración. Hilo Maestro consolida el preflight y la decisión de publicación.
- GitHub main `997556d` cotejado. Forge `86145444` en estado Deployed según el Hilo Maestro. Principal de TRABAJO `39d4212`, con seis archivos modificados y 3.865 sin seguimiento preservados. CASA sin cotejo. Desde CASA, aplicar DEC-001 y recuperar este expediente en un worktree propio.
