# OM-005 · Cierre económico técnico · Hilo 2

18/12/2026, 19:13 Madrid · Administración / TRABAJO. Rama
`codex/ubika-om005-economia-hilo2` sobre `9f0813d44764de5c00d5c117f2926ac0b38ecffb`.
Orden cotejada en `4f42aa68a40b9b94c0b603f97fa0d463d8763b83`. El commit probado
`0fdedb32bb004b509d054bc47e1c51e92434344c` tiene el mismo código y las mismas pruebas que la base.
Su árbol Git es `c4d241be439f4f65d04fa6bba91dda4620f972f7`. OM-004 ya es ancestro de la base.

## Dictamen de las tareas asignadas

| ID | Fragmento fiel del maestro | Cierre técnico | Dependencia externa, responsable y acción mínima |
| --- | --- | --- | --- |
| U09.6 | «Concretar emisión fiscal […] Incluir series, PDF, impuestos, rectificaciones, pagos y registros exigidos.» | Sí, para intercambio y conciliación neutral. Estado exportable y actualización posterior de cobro mediante JSON. Se conserva la factura original y su importación repetible. | Dirección y Administración deben identificar el emisor efectivo, edición y mecanismo autorizado. El emisor y la asesoría deben confirmar requisitos fiscales aplicables, registros y un ensayo de extremo a extremo con factura, rectificación y cobro. Afecta a emisión externa optativa. |
| U10.6 | «Completar conexiones contables/ERP y acceso de clientes a sus conexiones. Guardar credenciales cifradas y fuera del repositorio.» | Sí, para el intercambio económico por fichero, conciliación y entrega de estado por cliente y mes. Se reutilizan las conexiones y el acceso de titular acreditados en laboratorio. | IT, proveedor ERP y titular del cliente deben fijar el mapeo, transporte, ámbito, permisos, custodia y entorno de ensayo. Afecta a integraciones optativas. |
| U13.1 | «Ampliar indicadores: cumplimiento de cortes y plazos, errores, incidencias, productividad por tarea, ocupación, mermas y coste de servir por cliente.» | Sí, para validar y totalizar en céntimos el fichero mensual de costes declarados. Los indicadores acreditados se conservan. | Dirección y Administración deben aprobar fuente, cobertura y reparto de costes de personal/equipos y cotejar un mes por cliente. Hasta entonces los costes reales y márgenes siguen como dato no disponible. Afecta al análisis de Dirección. |

Las tres dependencias afectan a la activación del tramo correspondiente. El circuito clásico queda
independiente de ficheros de cobro, integraciones ERP y datos de coste.

## Contrato de integración

- Hilo 2 mantiene la conciliación económica por fichero y los costes declarados. Los contratos
  `maximo.billing-settlement.v1` y `maximo.billing-reconciliation.v1` conservan sus rutas y formato.
  HTTP API v1, autenticación, portal de conexiones y simuladores ERP/logísticos siguen en Hilo 6.
  Este delta prescinde de llamadas externas y de credenciales.
- `logistics-billing.exchange.status` descarga `maximo.billing-reconciliation-status.v1` con
  cliente, mes, `exchange_id`, estado y documento. Si hay documento se devuelven identidad,
  importes en céntimos, `pdf_sha256` y `payment_revision`, inicialmente nula.
- `logistics-billing.exchange.payment` recibe un JSON de hasta 64 KiB con
  `format=maximo.billing-payment.v1`, moneda EUR, `exchange_id`, `document_id`, `operation_id`
  UUID, `previous_operation_id` (nulo en el primer registro), `expected_paid_cents`,
  `paid_cents`, `observed_on=YYYY-MM-DD` y `reference`. Acumulado entre cero y total,
  en céntimos enteros y distinto del actual. Se admite una corrección declarada con revisión vigente.
  La fecha de observación no se imputa a caja. Los reenvíos exactos conservan un solo evento.
  Una revisión obsoleta devuelve 409 y requiere descargar el estado actual. Factura, PDF, serie,
  base e impuestos quedan protegidos por el registro original.
- `executive.costs.validate` utiliza la selección existente de cliente y un solo mes sin filtrar
  por nave. El JSON `maximo.cost-to-serve.v1` contiene `client_id`, `month=YYYY-MM`,
  `currency=EUR`, `source_reference`, `allocation_basis` y de 1 a 200 líneas con
  `source_line` única, `activity` y `cost_cents` como entero no negativo. El formulario
  muestra una plantilla para el ámbito actual. Rechaza divisiones de ámbito, moneda o mes distintos,
  referencias repetidas, magnitudes inválidas y campos ajenos al contrato. La validación no guarda
  el fichero, publica costes reales ni calcula margen.

## Evidencia y continuidad

SQLite y MySQL 8.4 aislado en `127.0.0.1:33782`, **11 pruebas y 409 aserciones por motor**.
Foco `BillingExchangeContractTest`, `ExecutiveCostValidationTest`, `ExecutiveDashboardTest`,
`LogisticsBillingCompletionTest`, `BillingIncidentsTest` y `BillingSimulationNavigationTest`.
El cobro sintético pasó de 100 a 600 y 1.200 céntimos con dos eventos y la factura de 1.210 céntimos
se mantuvo con el mismo PDF. Un fichero de 7.501 y 3.199 céntimos se validó por 107,00 € declarados.
El cuadro posterior conservó «No disponible» para costes reales y margen.

Carrera MySQL de dos conexiones. Con la primera conciliación de 400 céntimos dentro de una transacción,
se observó la espera de la segunda por el bloqueo del cliente mediante `performance_schema.data_lock_waits`.
Tras confirmar la primera, la segunda recibió 409, se mantuvieron los 400 céntimos y hubo un evento
de auditoría. El arnés reproducible `storage/logs/om005-race.php` permanece ignorado en el worktree
de TRABAJO. Pint dirigido y `git diff --check` conformes. La evidencia de pantallas es HTTP/HTML.
Chrome visual, suite general y Vite quedan para los controles conjuntos.

El worktree procede de `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. El principal conserva seis cambios
versionados y 3.865 archivos ajenos sin seguimiento. Main remoto
`997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`, Forge `86145444` según cotejo de Hilo Maestro.
CASA no visible. Sin migraciones, promoción, despliegue, activaciones ni datos reales.

Veredicto. Candidata conforme en laboratorio para el décimo corte. Hilo Maestro incorpora sólo este
delta y ejecuta los controles conjuntos. Desde CASA, aplicar DEC-001, verificar origen, estado y remoto
antes de recuperar el SHA publicado en un worktree propio. Aplicar DEC-002, partir del foco acreditado y
registrar el resultado conjunto y las dependencias externas. Mantener DEC-003, sin producción ni activaciones.