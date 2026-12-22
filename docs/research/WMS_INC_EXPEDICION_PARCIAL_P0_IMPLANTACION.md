# P0 · Implantación del desbloqueo de expediciones parciales

2026-12-22 13:37 Madrid · Administración / TRABAJO

## Producción

- Base anterior `c69ec6de30c9f4eea58ce8022fba5be23eba2ad0`, Forge 86473851.
- Parche `691b738ab4e8bece1f0028b394945b3cce8e753f` en la rama `codex/inc-pedidos-expedicion-parcial` y en `main` mediante avance directo. [Forge 86476508, Deployed](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86476508).
- El despliegue activó la release y reinició los workers. Forge informó que no había migraciones pendientes y tanto salud como acceso devolvieron HTTP 200.
- En la ficha real del pedido se comprobaron en lectura siete palés expedidos, tres pendientes y editables, el albarán previo listado y el acceso habilitado a «Preparar siguiente viaje». La comprobación no guardó cantidades ni confirmó salidas.

## Corrección y cobertura

El editor tomaba el albarán expedido como si fuera el albarán abierto. La generación del segundo albarán también podía tratar su cantidad planificada como carga física. El parche calcula el pendiente según lo servido, usa únicamente la salida abierta para la edición y protege lo ya cargado y lo expedido.

- Recorrido ficticio 10 → 7 → 3 con dos transportes y dos albaranes, comprobación de reservas y movimientos exactos, reintento sin duplicación, DECA y roles autorizados.
- Suite Laravel dividida en seis bloques, 1.424 casos cubiertos y una omisión heredada. Tras ajustar la aserción del destino de redirección de un reintento, se repitió el fichero afectado en SQLite, 7 pruebas y 184 aserciones. MySQL aislado, 32 pruebas y 515 aserciones. Vite, 96 módulos. Pint y revisión del diff conformes.

## Relevo

Almacén puede abrir la gestión del pedido, ajustar las cantidades pendientes si procede y preparar el siguiente viaje. La confirmación de salida corresponde a la carga física. Ante una incidencia crítica de la release, Forge permite regresar a 86473851 sin revertir esquema ni restaurar datos; cualquier salida efectuada entretanto debe conservarse y conciliarse.

Trabajo aislado. El checkout principal de TRABAJO conserva seis ficheros modificados y 3.865 entradas ajenas sin seguimiento. CASA no estaba accesible en esta sesión. El avance formal de Ubika se mantiene.
