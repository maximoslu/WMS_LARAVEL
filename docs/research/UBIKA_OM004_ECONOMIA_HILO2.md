# OM-004 · Incidencias económicas · Hilo 2

18/12/2026, 18:45 Madrid · Administración / TRABAJO. Rama
`codex/ubika-om004-incidencias-economia-hilo2` sobre `3bae75a89ecb1d732ab579ba752afe0934423f21`.
Orden cotejada en `32702e89418fc133cedfabf4c45dc1625898cc22`. Hilo Maestro conserva integración,
sesión y memoria comunes.

## Contrato de navegación para el Hilo Maestro

`logistics-billing.incidents` · GET `/operaciones-diarias/preliquidacion/incidencias`.
Admite `client_id`, `month=YYYY-MM`, `kind=rate|measurement|work_review|period_review` y `format=csv`.
Exportación y pantalla comparten cliente, período, filtro y permisos de Administración.
El enlace inicial está en Preliquidación y conserva cliente y mes.

La bandeja reutiliza `LogisticsBilling::preview` y el permiso operativo `TaskAccess`. Distingue tarifas
pendientes, mediciones sin acreditar, tareas cerradas por revisar e importes valorados aún en borrador.
Señala días de almacenaje pasados sin medición. Enlaza orígenes mediante las rutas existentes cuando el
actor tiene acceso. Los servicios cerrados se pueden revisar desde la bandeja con el POST existente.
Si el período ya está consolidado, se muestra la incidencia de servicio y se conserva su cierre.
El CSV protege referencias con prefijos de fórmula y omite la evidencia privada. El acceso al simulador
de OM-003 se conserva y sus escenarios quedan fuera de las incidencias, importes de borrador y CSV.

## Validación

- SQLite y MySQL 8.4 en `127.0.0.1:33772`, **5 pruebas y 160 aserciones por motor**.
  Foco `BillingIncidentsTest`, `BillingSimulationNavigationTest` y `LogisticsBillingCompletionTest`.
- El caso sintético acredita recepción sin tarifa, expedición sin bultos acreditados, dos días sin
  medición, borrador de 15,63 €, filtros y CSV, denegación por rol y cliente, y revisión por nave.
  Dos envíos de la misma revisión producen un solo cargo. El caso posterior de 10,20 € queda fuera
  de la bandeja al consolidarse. Sin asientos de inventario ni documentos fiscales generados.
- El primer foco MySQL detectó un código de nave duplicado por azar en el fixture. Se fijaron códigos
  distintos y el foco completo volvió a pasar en ambos motores.
- Pint dirigido y `git diff --check` conformes. Navegación y controles comprobados mediante HTTP/HTML.
  Inspección visual en el perfil Chrome autorizado, suite general y Vite pendientes del cruce conjunto.

## Estado y relevo

El worktree procede de `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. Se conservaron seis cambios versionados
y 3.865 archivos ajenos sin seguimiento del principal. El main local `39d4212` está 144 commits
detrás del main remoto `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. CASA no visible desde TRABAJO.
Forge `86145444` **Deployed** según cotejo de Hilo Maestro. Sin migraciones, integración en main,
despliegue, activaciones ni datos reales. Los resultados de prueba sintéticos quedan en el worktree.

Veredicto. Candidata conforme en laboratorio para revisión conjunta. Hilo Maestro puede enlazar
`logistics-billing.incidents` e incorporar únicamente este delta, con suite general, Vite y revisión
visual autorizada. Desde CASA, aplicar DEC-001, verificar origen, estado y remoto antes de recuperar
el SHA publicado en un worktree propio. Aplicar DEC-002, partir del foco acreditado y registrar el
resultado conjunto. Mantener DEC-003, sin producción ni activaciones.