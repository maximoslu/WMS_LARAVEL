# OM-006 · Preflight económico clásico · Hilo 2

18/12/2026, 19:41 Madrid · Administración / TRABAJO. Rama
`codex/ubika-om006-preflight-economia-hilo2` sobre `723d6a338a0693fd606165036bc1adc8f742c376`.
Orden cotejada en `08a880e46e4f3af6f864e9b70120fdb869b3033f`. Entre el código funcional probado
`0f714d0c53019659727eaf2f6513cf4d55c8a9a1` y la base sólo están el ajuste de buscador
`bff745ff74d9a1214b43e718c9260032cde6ff91` y cuatro documentos de continuidad.
El tramo económico OM-005 es ancestro. Este delta contiene sólo este expediente.

## Dictamen de economía

**Conforme en laboratorio para el circuito clásico.** En el escenario sin configuraciones optativas
la entrada confirmó 40 unidades y la expedición descontó 20. Quedaron 20 físicas. Operaciones,
Administración y los comandos programables ensayados dejaron cero operaciones y cierres facturables,
facturas externas, cobros, trabajos optativos, avisos y solicitudes de integración. El evaluador histórico
de alertas fue el único tipo de trabajo en cola y conservó el comportamiento de `main`.

Actualizar explícitamente Preliquidación recuperó hechos sin tarifa, con importe cero en el resumen
y sin valoración de la línea. El cierre y el fichero de intercambio quedaron bloqueados para ese
borrador. El cierre histórico de prueba de 12,34 € se pudo leer y exportar, conservó su estado y
su cobro previo de 2,00 €, y aceptó el reenvío del mismo documento sin duplicarlo. El PDF previo de
recepción y el de factura se recuperaron byte a byte. El portal apagado denegó el PDF aunque el
documento figuraba compartido. En el ensayo explícito con portal habilitado, sólo el titular de ese
cliente descargó el PDF. Administración de otro cliente y Almacén quedaron fuera del intercambio.
Dirección omite esos importes bajo filtro de nave y rechaza una nave de otro cliente.

## Scheduler y puertas de release

| Flujo | Puerta y comprobación |
| --- | --- |
| U09 y cobros | Ningún evento de facturación en `schedule:list`. Captura, cierre, importación de factura y cobro requieren acción de Administración, cliente y período válidos. El portal usa `WMS_CLIENT_BILLING_ENABLED`, de código `false`. |
| Informes de portal | El programador requiere una frecuencia guardada, usuario habilitado y acceso a informes. La notificación requiere `portal_notices_enabled`. Con un cliente clásico sin frecuencia registrada hubo cero informes y avisos. |
| Integraciones y avisos de expedición | `WMS_INTEGRATIONS_LAB_ENABLED` tiene valor de código `false` y el middleware exige entorno local o de pruebas. Los dos comandos de integración se negaron a operar en la configuración clásica del laboratorio y el filtro del scheduler falló cerrado. Las vistas previas de etiquetas/avisos requieren perfil cliente/nave de laboratorio. No se encolaron webhooks ni se realizaron peticiones externas. |
| Stock y tareas | Alertas requieren reglas activas para evaluar y mantienen la misma puesta en cola histórica en el movimiento. Recuentos sólo con regla activa o faltante guiado registrado que cumpla los controles del contador; reposición requiere puertas de picking y regla automática. Los comandos de alertas, recuento y reposición no generaron alertas ni tareas con la configuración del ensayo. |
| DECA | Configuración histórica independiente. `DECA_DISPATCH_ENABLED` tiene valor de código `true` tanto en `main` como en la candidata. El escenario clásico sin DECA se ensayó con `false`. Registrar el valor efectivo y conservar la decisión operativa actual antes de cualquier ventana. |

El listado del scheduler es del laboratorio. Antes de promover, el responsable de release debe cotejar en
lectura los estados efectivos de estas puertas, el cron y los workers previstos y la existencia agregada
de horarios de informes, reglas de alertas, recuento o reposición y trabajos pendientes. Las operaciones
previamente configuradas siguen su contrato histórico. Producción y la comprobación de su configuración
efectiva quedan fuera del ensayo.

## Decisiones externas de la parte optativa

- **Fiscal.** Dirección y Administración identifican emisor efectivo, edición y formato, y acuerdan con
  el emisor y la asesoría los requisitos y un recorrido autorizado de factura, rectificación y cobro.
  Mantener el intercambio neutral disponible para revisión administrativa.
- **ERP.** IT, proveedor y titular eligen el primer mapeo, transporte, ámbito, permisos, custodia
  y entorno de ensayo. Activar por ámbito sólo después de homologar el cruce.
- **Coste de servir.** Dirección y Administración entregan un mes por cliente con fuente y reparto
  acreditados para personal, equipos y otros costes. El validador de OM-005 comprueba el fichero
  declarado, mientras el indicador de coste real y el margen quedan sin dato acreditado.

Estas decisiones corresponden a módulos optativos. En el escenario clásico ensayado no se detectó
bloqueo económico. El GO conjunto conserva sus controles independientes.

## U13.6 · Entrada conciliada con Hilo 5

Propuesta provisional cotejada con Hilo 5. Dirección y Almacén decidirán si el objetivo es primera
salida o pedido completo al corte. La propuesta de partida es cumplimiento binario por pedido y
error de unidades por línea. Para cada emisión, congelar cliente, nave, pedido, línea, unidades
comprometidas y predichas, hora de emisión UTC, corte comprometido UTC, jornada Madrid, versión y
referencia de origen. Una replanificación crea otra versión con causa y hora. Las versiones
original y revisadas se evalúan por separado sobre observaciones trazables.

Administración concilia `GoodsDispatch.merchandise_request_id`, `GoodsDispatchLine.source_request_line_id`,
la nave del manifiesto, `sent_at` y los movimientos y reversos. Almacén aporta jornadas de carga
cerradas, faltantes y capacidad observados. Reservas y faltantes sólo pueden explicar una predicción
si existían al emitirla. Conservar causas de exclusión y cobertura por pedido y línea cuando falte
vínculo, corte o medida. Dirección aprueba la fecha de evaluación, cancelaciones, parciales,
reversiones, muestra temporal reservada y tolerancia. Hilo 5 conserva el contraste diario agregado
de plazas. Dirección conserva sus indicadores actuales y el histórico queda pendiente de acreditación.

## Evidencia y continuidad

SQLite y MySQL 8.4 aislado en `127.0.0.1:33792`, **2 pruebas y 83 aserciones por motor**.
Arnés focal y listado de scheduler en `storage/logs/Om006EconomicPreflightTest.php` y
`storage/logs/om006-schedule-list.log` del worktree de TRABAJO, ignorados en Git.
Para repetir el foco, usar el arnés con `storage/logs/bootstrap-om006.php` en la base desechable ya
identificada. Bootstrap mediante `migrate`. Igualdad de código, pruebas y configuración con la base
acreditada. Las pruebas económicas OM-005 de 11/409 por motor y su carrera MySQL se reutilizan.
No se repitieron la suite general ni Vite.

Repositorio Git común de `C:/DEV/WMS_LARAVEL_PORTATIL`. El principal local `39d4212` conserva
seis cambios versionados y 3.865 archivos ajenos sin seguimiento. CASA no visible desde TRABAJO.
GitHub `main` `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`, Forge `86145444` **Deployed** según
cotejo del Hilo Maestro. Sin cambios en producción, credenciales, despliegue o activaciones.

Desde CASA, aplicar DEC-001, verificar origen, estado y remoto antes de recuperar el SHA publicado
en un worktree exclusivo. Aplicar DEC-002, partir del foco acreditado y registrar el cotejo de perfiles
efectivos dentro del expediente conjunto. Mantener DEC-003, sin producción ni activaciones.