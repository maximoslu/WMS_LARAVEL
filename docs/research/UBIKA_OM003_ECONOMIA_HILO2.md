# OM-003 · Revisión económica · Hilo 2

18/12/2026, 18:19 Madrid · Administración / TRABAJO. Rama
`codex/ubika-om003-economia-hilo2`, base `2fe438ebcafa8f35ef231a37a6d79dc56bc41a85` del cierre OM-002.
La orden de Dirección se cotejó en `9f2d03e7d4169dbd9a8a19c205b43e24c0b4376a`.
El Hilo Maestro coordina la revisión conjunta.

## Hallazgo reproducido y corregido

El enlace «el simulador de U09» abría el inicio de Preliquidación. Tras calcular, la página volvía al
inicio y mostraba el resultado junto a campos restablecidos. La regresión en la base falló por ausencia
del destino `#simular-tarifa`. Ahora el enlace de Dirección y el cálculo vuelven al simulador,
el resultado conserva fecha, servicio, unidad y cantidad y se identifica como escenario estimado.
Su contexto se limita al cliente y período de la consulta. La estimación no escribe operaciones ni períodos.

Delta funcional limitado a `LogisticsBillingController::simulate`,
`resources/views/daily-operations/billing-controls.blade.php` y `resources/views/executive/finance.blade.php`.
La regresión `BillingSimulationNavigationTest` comprueba además que el resultado no aparece en otro período.

## Recorrido sintético y resultados

- Desde devoluciones se accedió a expediente, expedición de origen y recepción de retorno. Dos unidades
  quedaron retenidas. La disponibilidad siguió en cuatro y el número de movimientos permaneció constante
  durante toda la revisión económica.
- Desde Operaciones diarias se accedió a Preliquidación. La única expedición apareció sin tarifa y el
  intercambio del borrador rechazó la descarga. Con una tarifa ficticia expresa de 7,50 € por movimiento,
  se consolidó 7,50 €. La recepción de retorno quedó fuera del cargo automático. CSV y JSON conservaron
  el importe.
- Dirección mostró 7,50 € como consolidado pendiente y enlazó al período. El JSON y un PDF de ensayo
  conciliaron 750 céntimos. La cantidad pasó a conciliada y costes, margen e ingresos contables siguieron
  como dato no disponible.
- El portal rechazó el PDF antes de compartirlo. Tras compartir exclusivamente el documento desde
  Administración, el titular descargó bytes idénticos al original. La preliquidación siguió privada.

Foco en SQLite y MySQL 8.4 aislado, **4 pruebas y 135 aserciones por motor**, incluyendo
`BillingSimulationNavigationTest`, `ExecutiveDashboardTest` y el recorrido HTTP/HTML de laboratorio
`storage/logs/Om003EconomyJourneyTest.php`. El último arnés y los logs son locales e ignorados.
Para reproducir el recorrido se usó `Tests\Support\ReturnFixture`, un expediente de 2 unidades con
inspección y evidencia ficticia, una tarifa DISPATCH de 7,50 € desde 18/11/2026, período 2026-11
y conciliación del JSON con un PDF de ensayo. Pint dirigido y `git diff --check` conformes.
Atlas, NIMBO y los cargos de manipulación y custodia de OM-002 conservan la evidencia previa.
La suite general y Vite quedan en la candidata conjunta del Hilo Maestro.

## Estado y relevo

Worktree aislado descendiente de `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. Conservados los seis cambios
versionados y 3.865 archivos sin seguimiento del principal. El main local `39d4212` está 144 commits
detrás del main remoto `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. CASA no visible desde TRABAJO.
Último Forge acreditado por Hilo Maestro en OM-002, `86145444` en estado Deployed.
No se pudo identificar el selector de Chrome Administración / Trabajo porque la ventana candidata estaba
minimizada. La evidencia es de contenido, navegación y descargas HTTP. Quedan pendientes el render
visual en Chrome autorizado y la verificación directa de Forge por este hilo.

Veredicto. Corrección conforme en laboratorio para revisión conjunta. El emisor fiscal efectivo,
las fuentes acreditadas de costes y el aspecto visual siguen pendientes. Sin promoción, despliegue,
operaciones reales ni activaciones. Hilo Maestro debe incorporar únicamente el delta económico de
esta rama y ejecutar los controles conjuntos. Desde CASA, aplicar DEC-001, verificar origen, estado,
main, Forge y rama publicada, y recuperar en worktree propio. Aplicar DEC-002, reutilizar la evidencia
anterior y continuar desde los controles afectados. Mantener DEC-003, sin producción ni activaciones.