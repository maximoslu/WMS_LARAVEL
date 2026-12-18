# OM-004 · Incidencias económicas · Hilo 2

18/12/2026, 18:43 Madrid · Administración / TRABAJO. Rama
`codex/ubika-om004-incidencias-economia-hilo2` sobre `3bae75a89ecb1d732ab579ba752afe0934423f21`.
Orden cotejada en `32702e89418fc133cedfabf4c45dc1625898cc22`. Hilo Maestro conserva integración,
sesión y memoria comunes.

## Contrato de navegación para el Hilo Maestro

`logistics-billing.incidents` · GET `/operaciones-diarias/preliquidacion/incidencias`.
Admite `client_id`, `month=YYYY-MM`, `kind=rate|measurement|work_review|period_review` y `format=csv`.
Exportación y pantalla comparten ámbito y filtro. El acceso natural está en Preliquidación.
No requiere migraciones. El POST existente de revisión conserva su permiso y acepta el retorno a la bandeja.

Estado del control. Bandeja implementada, con importes de borrador separados del simulador OM-003 y
exclusión de tareas ajenas al ámbito. SQLite focal, 2 pruebas y 72 aserciones. Quedan MySQL y
regresiones focalizadas. Casa no visible. Main remoto `997556d` y Forge `86145444` según cotejo de Maestro.

Para reanudar, aplicar DEC-001, verificar origen, estado y remoto antes de escribir.
Aplicar DEC-002 y publicar sólo avances recuperables en esta rama. Mantener DEC-003, sin producción
ni activaciones. Continuar desde las pruebas focalizadas en los dos motores y publicar su evidencia.
