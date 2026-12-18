# OM-003 · Recorrido operativo de extremo a extremo · Hilo 1

18/12/2026, 18:15 Madrid · Administración · TRABAJO. Rama aislada `codex/ubika-om003-operacion-hilo1` desde el séptimo corte `2fe438ebcafa8f35ef231a37a6d79dc56bc41a85`, árbol `5740584907eb52cf99b5c416c967ac52a6eae4dc`. Contiene el delta U11 `38bf29e`. Se cotejó la orden `9f2d03e` y la igualdad de código, recursos, rutas, esquema y pruebas respecto de `2a39e17`.

## Recorrido independiente

Pedido ficticio de siete unidades, un SKU serializado y un lote. Se usaron las rutas HTTP de Laravel, con usuarios de Administración y Almacén y un dispositivo con PIN de laboratorio.

1. Desde el formulario de entradas, admitir dos recepciones de tres y repetir cada confirmación. Se registra un movimiento por recepción. En la misma partida, reservar dos series de OM003-A y tres de OM003-B. El exceso de cada vínculo devuelve 422 sin reserva ni vínculo nuevo.
2. Asignar la primera tanda a PDA. Verificar que la sesión web no da acceso al terminal. Con sesión PDA, rechazar una serie de OM003-B durante el paso de OM003-A. La versión y el registro de confirmación quedan iguales. Cotejar el recibo persistente y repetir el UUID de cada confirmación válida.
3. En packing, registrar un bulto de cinco y entregarlo a expedición. Escanear el bulto dos veces. Firmar de forma ficticia y solicitar dos veces la salida desde el manifiesto. El pedido queda parcial con dos unidades pendientes de entrada y ningún faltante físico.
4. Admitir una tercera recepción de dos series y preparar el resto con otro UUID y manifiesto. El segundo comprobante enlaza con el primero. Quedan siete unidades expedidas, cero reservadas y la serie deliberadamente no asignada de OM003-A en stock. El libro registra `+3, +3, −5, +2, −2`, con tres consumos de reserva asociados a sus series.

## Validación, alcance y relevo

- Recorrido HTTP **1 prueba / 172 aserciones** por motor en SQLite y MySQL 8.4.13 propio (`127.0.0.1:33761/wms_om003_h1)). El guion temporal y los registros detallados quedan en `laboratorio` de este worktree, archivo `Om003OperationalJourneyTest.php`, SHA-256 `c68d16a8f4b2011818f4bc0064f001e47f0874dbf5fd39f7593052c4ea7c95ac`. La secuencia anterior reproduce el escenario desde las pantallas.
- Regresiones **21 pruebas / 391 aserciones** por motor, con `CrossDockingReceiptsTest|CrossDockingTest|CommercialHandlingTest|AutomaticUnitDispatchLoadingTest`. Picos con y sin matrícula, procedencia ambigua rechazada y cobertura de Delivery 9.000 → 10.000, 9.000 → 9.700 y 9.000 exactas, junto a la carga clásica. Diff conforme. Se reutilizan la suite y el build acreditados del séptimo corte.
- **Conforme en laboratorio.** El delta contiene este expediente. La comprobación de pantallas se hizo por HTML de Laravel, ya que el perfil autorizado de Chrome no se pudo seleccionar en esta sesión. Queda aceptación física de Almacén con el dispositivo y las etiquetas reales, y se mantiene el rechazo de procedencia ambigua.
- GitHub main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. Forge `86145444` según el cotejo del Hilo Maestro. Principal de TRABAJO en `39d4212`, 144 commits por detrás de GitHub, con seis archivos modificados y 3.865 sin seguimiento preservados. Estado local de CASA sin cotejo. Desde CASA, aplicar DEC-001 y recuperar este expediente en un worktree propio. Hilo Maestro puede consolidar la evidencia sin integrar cambios de aplicación.
