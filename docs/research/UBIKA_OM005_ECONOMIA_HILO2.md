# OM-005 · Cierre económico técnico · Hilo 2

18/12/2026, 19:03 Madrid · Administración / TRABAJO. Rama
`codex/ubika-om005-economia-hilo2` sobre `9f0813d44764de5c00d5c117f2926ac0b38ecffb`.
El corte probado `0fdedb32bb004b509d054bc47e1c51e92434344c` tiene el mismo código y pruebas.
Orden cotejada en `4f42aa68a40b9b94c0b603f97fa0d463d8763b83`.

## Límite con Hilo 6

Hilo 2 mantiene intercambio económico por fichero desde Administración, conciliación de facturas
externas y validación de costes en Dirección. Mantiene el contrato `maximo.billing-settlement.v1`
y su importación. Los endpoints API v1, autenticación de conexiones, portal de integraciones y
simuladores ERP/logísticos continúan en Hilo 6. El tramo económico no requiere cambios en esas rutas,
credenciales ni llamadas externas.

Punto de reanudación. Aplicar DEC-001, verificar origen, estado y remoto antes de escribir.
Aplicar DEC-002, publicar avances recuperables sólo en esta rama. Comprobar la actualización posterior
del cobro informado desde el emisor y la ausencia de validación de ficheros de coste. En este control
quedan pendientes código y pruebas. Mantener DEC-003, sin producción ni activaciones.
