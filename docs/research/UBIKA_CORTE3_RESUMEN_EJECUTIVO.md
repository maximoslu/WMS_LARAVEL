# MAXIMO WMS · Tercer corte conjunto U05–U10

**18 de diciembre de 2026 · Administración · TRABAJO · Hilo 3**

El recorrido de laboratorio reúne recepción y ubicación, preparación, packing, expedición y transporte, inventarios, calidad, devoluciones, portal, preliquidación logística e integraciones simuladas. El corte parte de `91c69555ae579383c8bed78e35fabb125dfacd74`. [Referencias exactas y guía de reproducción](UBIKA_U05_U08_INTEGRACION_HILO3.md#tercer-corte-u05u10--18122026--administración--trabajo--hilo-3)

## Avance de las 91 tareas

| Estado | Tareas | Porcentaje |
|---|---:|---:|
| Cerradas formalmente | 29 | 31,87 % |
| Construidas y validadas en laboratorio | 19 | 20,88 % |
| Parcialmente construidas | 13 | 14,29 % |
| Pendientes | 30 | 32,97 % |
| **Total** | **91** | **100 %** |

**Integración conjunta · 61/91 (67,03 %)**, incluidos los tramos parciales. Los porcentajes por estado están redondeados. El laboratorio conserva los 29 cierres formales anteriores. [Las 91 tareas, una por fila](../../MAXIMO_WMS_Plan_Ubika_2026-12-12.md#control-vigente--18122026--tercer-corte-u05u10-en-laboratorio)

## Operaciones de ejemplo

- El pedido de 135 unidades conserva las tandas de 126 y 9, sus comprobantes y sus albaranes. La vista de historial mantiene acceso a los trabajos de packing.
- La devolución conserva el vínculo con el movimiento de salida y la inspección. El portal ofrece conversaciones privadas, informes y equipo delegado por acción.
- Atlas ficticio reúne 34 operaciones de recepción, ocupación, preparación, expedición y servicios extra en 30 días. Su preliquidación es de **139,49 €**.
- La integración ERP del laboratorio muestra operaciones de pedido y eventos, junto al reintento de una etiqueta simulada. La prueba conjunta enlaza el pedido de API con una salida de 12 unidades, una operación de preliquidación de **3,00 €** y una devolución idempotente sobre esa misma salida.


## Verificación y capturas

Laravel SQLite **1.285 casos, 11.763 aserciones, 0 fallos y 1 omitido**. El caso omitido usa una tabla simulada de faltantes. Con la tabla real integrada, el cruce 126 + 9 acredita un recuento en la partida exacta del faltante de 3, cero en el reintento y el faltante sin ubicación en revisión. Foco de integración **18 casos y 615 aserciones por motor**, tanto en SQLite como en MySQL 8.4.13. Vite **82 módulos**, Pint **109 archivos PHP del diff** y revisión del diff conformes.

La prueba de las dos tandas verifica dos UUID, dos trabajos de packing, dos albaranes y reservas agotadas al expedir ambas tandas. El encolado, packing y traspaso al albarán conservan el saldo. Las salidas físicas contabilizan **−126 y −9** una sola vez. La demostración deja la segunda expedición preparada para que Dirección pueda recorrerla. El ensayo de actualización en MySQL aplicó seis migraciones aditivas, de **105 a 111**, y conservó íntegra una partida histórica de **137 unidades** con cero movimientos. El esquema limpio de la demostración también aplicó las 111.

Las capturas proceden de Chrome en el entorno de este corte. [Abrir la demostración en TRABAJO](http://127.0.0.1:19178/laboratorio/recorrido). Para abrirla en otra máquina, seguir la [guía del laboratorio](UBIKA_U05_U08_INTEGRACION_HILO3.md).

| Captura | Evidencia |
|---|---|
| [Recorrido](evidencias/u05-u10-corte3-hilo3/01-recorrido.jpg) | Portada del laboratorio y accesos de extremo a extremo |
| [Preparación](evidencias/u05-u10-corte3-hilo3/02-picking.jpg) | Tandas de 126 y 9, ambas accesibles desde preparación |
| [Devolución](evidencias/u05-u10-corte3-hilo3/03-devolucion.jpg) | Devolución ficticia en inspección con trazabilidad al pedido |
| [Equipo delegado](evidencias/u05-u10-corte3-hilo3/04-equipo.jpg) | Cuenta delegada para informes y ámbito del cliente de ensayo |
| [Informes](evidencias/u05-u10-corte3-hilo3/05-informes.jpg) | Historial privado y descarga del informe generado |
| [Atención privada](evidencias/u05-u10-corte3-hilo3/06-comunicaciones.jpg) | Conversación con Administración y devolución vinculada |
| [Preliquidación](evidencias/u05-u10-corte3-hilo3/07-preliquidacion.jpg) | Atlas 3PL · 34 operaciones y 139,49 € |
| [Integraciones](evidencias/u05-u10-corte3-hilo3/08-integraciones.jpg) | Etiqueta simulada procesada en el segundo intento |
| [Expedición](evidencias/u05-u10-corte3-hilo3/09-expedicion.jpg) | Segundo manifiesto de 9 unidades preparado para el recorrido |

## Límites de la candidata

Quedan pendientes la aceptación física y el piloto U05.4–U05.5, las funcionalidades parciales identificadas en el plan maestro y la recuperación acreditada del respaldo para una futura ventana de producción. Los eventos, las etiquetas y la preliquidación son de laboratorio. GitHub main continúa en `5f85a0ad1ca80e5fb593cde2ab474a3879406e50` y Forge en el despliegue `85939083` comprobado en lectura. El ámbito de esta candidata es el laboratorio.
