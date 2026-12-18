# OM-005 · Cierre económico técnico · Hilo 2

18/12/2026, 19:10 Madrid · Administración / TRABAJO. Rama
`codex/ubika-om005-economia-hilo2` sobre `9f0813d44764de5c00d5c117f2926ac0b38ecffb`.
El corte probado `0fdedb32bb004b509d054bc47e1c51e92434344c` tiene el mismo código y pruebas.
Orden cotejada en `4f42aa68a40b9b94c0b603f97fa0d463d8763b83`.

## Límite para Hilo 6 e integración

Hilo 2 mantiene intercambio económico por fichero desde Administración y validación de costes
en Dirección. Se conservan `maximo.billing-settlement.v1` y `maximo.billing-reconciliation.v1`.
`logistics-billing.exchange.status` descarga el estado `maximo.billing-reconciliation-status.v1`.
`logistics-billing.exchange.payment` recibe un fichero `maximo.billing-payment.v1`, limitado al
documento, período, cliente y revisión. `executive.costs.validate` verifica
`maximo.cost-to-serve.v1` sin guardar datos ni actualizar indicadores.
El API v1, la autenticación y el portal de conexiones y los simuladores ERP/logísticos continúan
en Hilo 6. El tramo económico no requiere cambios en esas rutas, credenciales ni llamadas externas.

Punto de reanudación. Aplicar DEC-001, verificar origen, estado y remoto antes de escribir.
Aplicar DEC-002, publicar avances recuperables sólo en esta rama. Flujos disponibles, SQLite
dirigido 4 pruebas / 201 aserciones. Quedan foco ampliado de regresión, MySQL y carrera de cobros.
Mantener DEC-003, sin producción ni activaciones.
