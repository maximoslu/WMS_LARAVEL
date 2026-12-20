# U09 · Servicios y preliquidación logística · Hilo 2

17/12/2026 · Administración / TRABAJO. DEC-001 cotejado. Base confirmada por Hilo 3 `70b793cfb742cc725f619135613cae7002fc7a5a`. Rama `codex/ubika-u09-facturacion-hilo2`. El worktree deriva de `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. Principal `39d4212` con cambios ajenos preservados. GitHub main `5f85a0a`, último Forge acreditado 85939083. CASA sin verificación directa.

DEC-002. Control anterior a código. La actividad diaria existente será fuente de almacenaje y conciliación. Las recepciones confirmadas, los comprobantes de preparación y las salidas efectivas aportan las demás mediciones. Próxima acción, implementar el catálogo, tarifas y cierre auditable en la rama, probar en SQLite y MySQL aislados y publicar el relevo. DEC-003. Candidata de laboratorio, emisión fiscal fuera del alcance autorizado.

## Funcionamiento

Administración abre **Actividad facturable → Preliquidación logística**, elige cliente y mes, actualiza desde operaciones, concilia incidencias y consolida con una nota. El CSV sale de la preliquidación consolidada. El catálogo inicial define recepción, almacenaje, preparación y expedición. Administración puede añadir servicios y registrar partes con evidencia. Los perfiles de tarifa se crean por cliente y servicio. Su vigencia comienza en la fecha registrada y termina al empezar la siguiente versión. El precio admite cuatro decimales. Cantidades, mínimos e incrementos admiten tres decimales. El recargo se aplica antes de redondear a céntimos por operación.

| Actividad | Origen | Regla frente a duplicados |
| --- | --- | --- |
| Recepción | Entrada confirmada, por ID de albarán y fecha de recepción | Un registro por documento. El palé se mide con el servicio de Operaciones diarias. |
| Almacenaje | Medición diaria del cliente, por ID de jornada | Palés de apertura más entradas del día, según el cálculo histórico existente. Día sin medición exige conciliación cuando existe tarifa de almacenaje. |
| Preparación | Comprobante de picking cerrado, por ID de tanda/UUID | Solo unidades efectivamente preparadas de esa tanda. Capturar o reintentar un escaneo no genera un cargo. |
| Expedición | Albarán enviado o completado, por ID y primera fecha de salida acreditada | Los bultos requieren entrega activa al albarán. Un cambio posterior a completado no cobra otra salida. |
| Extra | Parte administrativo con UUID y evidencia, o línea manual de Operaciones diarias | Un cargo por origen. Las líneas derivadas de la operativa quedan fuera del alta manual enlazada. |

Un bloqueo MySQL por cliente serializa escritura de tarifas, captura, extras y consolidación. Las restricciones únicas conservan una operación por origen y una preliquidación por mes. Las medidas ausentes y operaciones sin tarifa quedan pendientes, incluida la expedición por bulto sin evidencia de packing. La revisión exige el mismo desglose que vio Administración. El cierre conserva las cantidades, la versión y reglas de tarifa, los importes, el usuario y el motivo. El catálogo inicial no contiene precios.

## Noviembre ficticio · Atlas 3PL

| Servicio | Cantidad facturable | Importe |
| --- | ---: | ---: |
| Recepción | 8 palés × 2,50 € | 20,00 € |
| Almacenaje | 240 palés·día × 0,2750 € | 66,00 € |
| Preparación | 126 unidades × 0,1250 € | 15,75 € |
| Expedición | 2 bultos × 3,40 € | 6,80 € |
| Reetiquetado | 1,25 h medidas, 1,50 h facturables × 18,75 € y 10 % | 30,94 € |
| **Preliquidación** | **34 operaciones con importe y 30 días cotejados** | **139,49 €** |

La preparación y el packing se generaron con los servicios de la candidata. El ejemplo usa un documento de expedición finalizado en la base sintética. La facturación toma las medidas como lectora. Las pruebas compararon inventario y movimientos antes y después de la preliquidación y comprobaron que una tarifa nueva no cambia el cierre.

## Alcance

U09.1 y U09.3 cubiertas en laboratorio para la medición definida. U09.2 registra partes de extras, incluida la referencia opcional a Operaciones diarias. El despacho y control horario de tareas de extras queda pendiente. U09.4 cubre conciliación, reintentos y cierre. Queda el circuito de ajustes posteriores al cierre. U09.5 incorpora CSV administrativo de la preliquidación, con simulador, estimador y visor del cliente pendientes. U09.6 queda pendiente de su encargo fiscal. La regla de ocupación usada es la medición histórica existente. Las variantes contractuales de máximo o media requieren validación aparte.

## Evidencias en Chrome

[Tarifas pendientes](evidencias/u09-facturacion-hilo2/antes-de-tarifar.jpg) · [Preliquidación y desglose](evidencias/u09-facturacion-hilo2/preliquidacion-mensual.jpg) · [Cierre y exportación](evidencias/u09-facturacion-hilo2/preliquidacion-consolidada.jpg) · [Consulta a 390 px](evidencias/u09-facturacion-hilo2/consulta-390.jpg).

## Control de validación · 17/12/2026 16:28 Madrid

Administración / TRABAJO. Código `af77d85c0e47836d81f9f5fa86688686df1eb842`. Chrome acreditó el ciclo y la exportación. SQLite focal 2/68, MySQL focal 3/80 y concurrencia MySQL 1/5. Vite 81, Pint y diff conformes. Cuatro bloques de la suite general conformes y último bloque SQLite en curso. Primera acción DEC-002, recuperar su resultado, registrar cierre y comunicar al Hilo 3. Forge 85939083 cotejado en lectura con main `5f85a0a`.

## Cierre de laboratorio · 17/12/2026 16:30 Madrid

Código probado `af77d85c0e47836d81f9f5fa86688686df1eb842`. Base conjunta exacta confirmada por Hilo 3 `70b793cfb742cc725f619135613cae7002fc7a5a`. La suite Laravel en SQLite terminó con 1.253 pruebas y 10.901 aserciones en cinco bloques sin solapamiento. SQLite focal 2/68, MySQL focal 3/80 y concurrencia MySQL 1/5. Chrome acreditó detección de tarifa, alta de extra, consolidación, exportación y consulta a 390 px. Vite 81, Pint de PHP modificado y diff conformes. Migración aditiva `2026_12_17_140000_create_logistics_billing.php` probada en los dos motores. Los datos y arneses de navegador de ensayo permanecen en el laboratorio de TRABAJO. Servidor y contenedor propios detenidos.

DEC-001. TRABAJO en el worktree `C:/Users/jorge/.codex/worktrees/ubika-u09-facturacion-hilo2/WMS_LARAVEL`, derivado de `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. La carpeta principal sigue en `39d4212`, a 143 commits de main con seis modificaciones versionadas y diez entradas sin seguimiento preservadas. CASA sin verificación directa. Rama U09 publicada y candidata packing `48a51bf9b45df82afba762456c991def8de3e007` preservada. GitHub main `5f85a0ad1ca80e5fb593cde2ab474a3879406e50` y [Forge 85939083 Deployed](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85939083) cotejados directamente. La entrega queda en su rama de desarrollo.

Relevo. DEC-001, identifica CASA o TRABAJO, coteja cambios, remoto, rama, HEAD, main y Forge y preserva los trabajos ajenos. DEC-002, recupera `codex/ubika-u09-facturacion-hilo2` desde origin en un worktree limpio, lee este informe y registra el nuevo control. DEC-003, repite el mes Atlas 3PL con importes sintéticos sobre la candidata conjunta que indique Hilo 3. Incorpora solo el tramo U09 sobre la base `70b793c`. Mantén las preliquidaciones históricas y registra la siguiente decisión sobre ajustes posteriores al cierre y reglas de ocupación antes de cualquier uso comercial.

## Cruce del 18/12/2026 · Hilo 2

DEC-001. TRABAJO, worktree de U09 con origen en C:/DEV/WMS_LARAVEL_PORTATIL/.git. Hilo 3 confirmó 91c69555ae579383c8bed78e35fabb125dfacd74. La fusión conservó ambas entradas de SESSION_LOG.md y memoria. El nuevo parámetro de operario de GuidedPicking::confirm exigió adecuar el fixture, sin cambios de cantidades ni tarifas. Atlas SQLite y MySQL 2/68 por motor, 34 operaciones, 30 días y 139,49 €. Main 5f85a0a y Forge 85939083 cotejados directamente en la vista de despliegues.

DEC-002. Se publica primero el [contrato para Hilo 6](UBIKA_U09_CONTRATO_PORTAL.md). Siguiente acción, implementar ajustes, tareas de extras y conciliación externa de laboratorio, probar el visor y estimador multicliente y registrar resultados. DEC-003. Rama propia y laboratorio. Se conserva el programa externo como emisor fiscal.

## Alcance del cierre del 18/12/2026

| Tarea | Evidencia y decisión |
| --- | --- |
| U09.1 | Recepción confirmada, medición diaria de almacenaje, comprobante por tanda de preparación y salida efectiva. Un cargo por origen, con unidades alternativas acreditadas y extras explícitos. |
| U09.2 | Alta del parte sobre una tarea operativa de cliente y nave, asignación/confirmación/cierre por el circuito existente y revisión de Administración de la cantidad o tiempo y su evidencia. Se conserva el extra manual y el enlace voluntario a Operaciones diarias. Hilo 1 confirmó que U11 carece de un parte facturable definido y que sus movimientos internos no se deben cobrar por inferencia. |
| U09.3 | Tarifas por cliente y servicio, versión por fecha, mínimo, incremento, recargo y céntimo exacto. Almacenaje medido por palés de apertura más entradas del día, reutilizando la medida histórica. Máximo o media requieren una regla contractual distinta. |
| U09.4 | Conciliación mensual, incidencias, reintentos, corrección o anulación de extras en borrador y ajuste posterior por diferencia con tarifa histórica. El ajuste conserva el cargo original y exige la última cuantía conciliada. |
| U09.5 | CSV de revisión, simulador de Administración y estimador de portal. El cliente consulta las liquidaciones y documentos compartidos. El permiso delegado `billing` queda pactado con Hilo 6 para su registro de rutas. La bandera `WMS_CLIENT_BILLING_ENABLED` está deshabilitada por omisión. |
| U09.6 | Conciliación en laboratorio con una factura ya emitida por un emisor ficticio. Se cotejan base, impuesto, total, serie, número, vencimiento, cobrado, rectificación vinculada y PDF de origen. Se conserva la huella del archivo, se rechazan duplicados y la visibilidad al cliente requiere una acción separada. Pendiente certificar la entrega y retorno con la edición del emisor que use MAXIMO. |

## Contrato de conciliación externa

Exportar un período consolidado, entregar el desglose al programa emisor y registrar la referencia del documento que este devuelve o emite. El importe neto externo debe igualar exactamente la preliquidación. Una diferencia se revisa antes de compartir. U09 conserva el PDF como adjunto privado y el importe cobrado importado como dato de conciliación. Series, fiscalidad, rectificaciones formales, cobros y registros fiscales permanecen bajo la responsabilidad del emisor. El WMS conserva un vínculo entre un período y un documento conciliado. Un documento rectificativo puede vincular el original del mismo cliente.

La AEAT describe la generación y custodia o remisión de registros por el sistema informático que expide la factura. El proveedor publica posibilidades de integración para sus ediciones en la nube. Quedan por acreditar la edición, licencia, modalidad aplicable e interfaz habilitada de MAXIMO con un entorno de prueba de su emisor. [AEAT · Requisitos del SIF](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/cuestiones-generales-objeto.html) · [Software DELSOL · API publicada](https://www.sdelsol.com/api/)

## Evidencias del segundo corte

Atlas conservó 34 operaciones, 30 días y 139,49 €. El único cambio del fixture fue enviar el operario exigido por `GuidedPicking::confirm`. La prueba visual añadió una factura externa ficticia de 168,78 €, una corrección posterior de 10,31 € y una estimación de 1,50 € para 12 unidades de preparación. El ajuste vive en diciembre. El cierre de noviembre conserva 139,49 €. En una copia separada, se registró además un abono de 41,25 € que dejó diciembre en −30,94 €, con el reintento sin duplicado.

[Atlas sin variación](evidencias/u09-cierre-hilo2/atlas-13949.jpg) · [Conciliación externa](evidencias/u09-cierre-hilo2/conciliacion-externa.jpg) · [Ajuste posterior](evidencias/u09-cierre-hilo2/ajuste-posterior.jpg) · [Portal](evidencias/u09-cierre-hilo2/portal-facturacion.jpg) · [Estimador](evidencias/u09-cierre-hilo2/estimador-portal.jpg) · [Portal a 390 px](evidencias/u09-cierre-hilo2/portal-390.jpg).

## Cierre de laboratorio · 18/12/2026 06:40 Madrid

Administración / TRABAJO / Hilo 2. Candidata `codex/ubika-u09-facturacion-hilo2`. Ancestro original `70b793cfb742cc725f619135613cae7002fc7a5a`, entrega anterior `63d456d4b63318b36b06f20fe883cc51bb7692e8` y base confirmada por Hilo 3 `91c69555ae579383c8bed78e35fabb125dfacd74`. Código funcional `6571e75ed01570936cfad786fec7e26404f98a20` y candidato visual validado `5c867b85415bd88236b53869e3cc619bb5858a1e`. El corte añadió conflictos solo en SESSION_LOG.md y memoria. Las entradas de ambas ramas se conservaron.

La suite Laravel SQLite contabilizó 1.269 casos, 11.402 aserciones y una omisión prevista del contrato simulado de recuento en picking al estar instalada su tabla real. Los demás casos terminaron sin fallos. Foco de Atlas y cierre U09 4/134 por motor en SQLite y MySQL. Carrera MySQL 1/5. Chrome 1440 y 390 px, Vite 82 módulos, Pint de archivos PHP modificados y git diff conformes. Migración aditiva `2026_12_18_060000_complete_logistics_billing.php` probada en ambos motores. Atlas mantuvo 34 operaciones, 30 días y 139,49 €. El contenedor MySQL y el servidor de navegador propios quedaron detenidos.

DEC-001. Worktree `C:/Users/jorge/.codex/worktrees/ubika-u09-facturacion-hilo2/WMS_LARAVEL`, origen `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. Principal TRABAJO en `39d4212` a 143 commits de main con seis modificaciones versionadas y diez entradas sin seguimiento preservadas. Arneses y bases sintéticas locales en storage/logs del worktree. CASA sin verificación directa. GitHub main `5f85a0ad1ca80e5fb593cde2ab474a3879406e50` y [Forge 85939083 Desplegado](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85939083) cotejados directamente. El cambio está publicado solo en la rama de desarrollo.

DEC-002/003. Desde CASA, conservar cambios locales, hacer fetch y recuperar la rama en un worktree limpio. Hilo 3 puede incorporar el delta U09 desde `91c6955` a su candidata de laboratorio y repetir Atlas, un ajuste y la descarga de un PDF compartido. Hilo 6 confirmó que su rama consume los controladores y el gate de `6571e75`. Antes de promover, falta acreditar la edición de facturación externa que usa MAXIMO y su circuito de ida y vuelta en un entorno de prueba.

## Cierre económico U09, U13.1–U13.2 y U15.1 · 18/12/2026 · Hilo 2

DEC-001. Administración / TRABAJO. Worktree aislado `C:/Users/jorge/.codex/worktrees/ubika-cierre-economico-hilo2/WMS_LARAVEL`, Git común de `C:/DEV/WMS_LARAVEL_PORTATIL`. Base conjunta `0bce6d86e1946e6de5775f3e0cc43893ec62a526` publicada por Hilo 3. Incluye U09 `7679c6b`, U11 `6578c37` y U13 `011c3a0`. GitHub main `997556d` y Forge `86145444` cotejados directamente. CASA sin verificación directa. MySQL propio de laboratorio en loopback 33728.

DEC-002/003. Hallazgos iniciales. Packing solo se usaba hasta ahora como unidad de expedición. Ya existe la tarea de extras y su revisión, que también sirve para actuaciones personalizadas contratadas. Los expedientes citan Software DELSOL como referencia técnica y no acreditan el proveedor, edición ni formato real de MAXIMO. El siguiente paso es probar el intercambio neutral con un emisor ficticio y el recorrido operativo. Mantener el principal y las dos candidatas de origen, usar solo el delta de este cierre y publicar únicamente tras validarlo.

### Fuentes y exclusiones

| Servicio | Hecho y clave |
| --- | --- |
| Recepción | Entrada confirmada, `receipt:<id>`. La reintegración de una devolución U07 queda vinculada al expediente y se excluye del cargo automático de recepción. Una manipulación contratada de la devolución se registra como extra revisado. |
| Almacenaje | Medición diaria acreditada, `storage:<id>`. Se conserva la fórmula de palés de apertura más entradas del día. |
| Preparación | Comprobante de tanda cerrada, `picking:<id>`, por unidades o movimiento. |
| Embalaje | Trabajo confirmado y entregado, `packing:<id>`, con bultos activos o un movimiento por tanda. Se captura únicamente si existe una tarifa del cliente con inicio anterior o igual a la fecha del hecho. La migración solo añade el servicio al catálogo. |
| Expedición | Albarán enviado o completado, `dispatch:<id>`, con sus unidades acreditadas. Cuando ambos servicios están contratados, el cargo de embalaje remunera el trabajo y el de expedición remunera la salida. |
| Personalizados U11 | Parte único revisado de `BillingWork` o cargo explícito de Administración con evidencia. Las oleadas, los traslados y las comprobaciones intermedias no generan un extra. |

Cada movimiento económico conserva el origen y se serializa por cliente. Se aplica la última tarifa vigente en la fecha del hecho, con mínimo, incremento, recargo y céntimo exacto. Los estados de borrador conservan las incidencias de importe pendiente. El cierre se conserva. Los ajustes posteriores aplican la tarifa histórica y guardan la diferencia y el motivo.

### Intercambio neutral y homologación

`logistics-billing.exchange` descarga la liquidación consolidada `maximo.billing-settlement.v1`, en EUR y con importes en céntimos. La salida contiene ámbito, período, referencias, cantidades, precios y la huella de la liquidación. Sirve de entrada al adaptador del emisor. `logistics-billing.exchange.import` recibe un JSON `maximo.billing-reconciliation.v1` y el PDF por separado. Campos de retorno obligatorios `format`, `exchange_id`, `currency`, `issuer`, `external_key`, `series`, `number`, `issued_on`, `net_cents`, `tax_cents`, `total_cents` y `paid_cents`. Admite `due_on` y `rectifies` opcionales. La huella debe corresponder al mismo ámbito y cierre. `BillingDocuments` valida importes, conserva PDF y auditoría, rechaza duplicados y mantiene la compartición como acto explícito.

Pendiente de Dirección acreditar el producto y edición efectivos, formato y transporte admitidos, mapeo de identificadores y líneas, tratamiento de impuestos, rectificaciones y cobros, y un ejemplo de ida y vuelta en su entorno de prueba. Hasta entonces este JSON es un contrato interno de intercambio. El portal conserva `ClientBilling`, la compartición y el permiso `billing`.

### Dirección y simulación

La previsión utiliza el saldo pendiente del circuito de cumplimiento también para pedidos parcialmente servidos, cuenta una vez las reservas activas y excluye las salidas revertidas del histórico. La reposición orientativa usa demanda descubierta, consumo estimado, plazo y stock de seguridad indicados. Se muestran por separado valor de mercancía de clientes y capital propio de MAXIMO. Las cifras de conciliación U09 no acreditan ingresos contables, costes ni márgenes. `WarehouseCapacity::snapshot()` sigue a cargo del Hilo 5. Para proyectar coste de servir faltarían costes horarios, costes de equipo y criterios de imputación aprobados por cliente y período.

### Aceptación económica y cierre de candidata

Código probado `5d07a8f2dc846b85ea90e74eb0350ab734f192b8` sobre el quinto corte `0bce6d86e1946e6de5775f3e0cc43893ec62a526`. El caso sintético registra 800 unidades de entrada, embarca 126 con manifiesto firmado y conserva 9 pendientes, de las que 3 siguen reservadas. Con la tarifa ficticia firmada de embalaje genera 35 orígenes, un cargo de embalaje de 4,13 € y una conciliación neutral. Repetir la expedición y la importación no duplica el descuento ni el documento. Una unidad de devolución vuelve a existencias y no origina otra recepción facturable. El acuerdo ficticio abona 3,40 € en diciembre sin cambiar el cierre de noviembre. La regresión Atlas conserva 34 operaciones, 30 días y 139,49 €. El ensayo de previsión muestra 14 unidades de demanda cubiertas por reservas, 6 sin cubrir y una sugerencia de 17 bajo los supuestos ficticios, descartando la salida revertida.

Suite Laravel SQLite en cinco lotes sin solapamiento, 1.336 casos, 12.898 aserciones, cero fallos y una omisión prevista por la tabla real de faltantes. Foco económico SQLite 2/43. MySQL aislado 8/225 y carrera 1/8 con bloqueo observado de dos conexiones y un único cargo por cada origen. Migración de catálogo aditiva aplicada en ambos motores. Vite 88, Pint y diff conformes. No se repitió el cruce de Hilo 3. Forge 86145444 coincide con main 997556d. El principal de TRABAJO queda en 39d4212 con seis cambios versionados ajenos y 3.865 archivos sin seguimiento preservados. La base ficticia y los registros detallados permanecen en TRABAJO. CASA queda por cotejar.

DEC-001. En CASA, verificar carpeta, origen, rama, HEAD, remoto y Forge antes de modificar. DEC-002. Recuperar `codex/ubika-cierre-economico-hilo2` en worktree independiente y coordinar con Hilo 3 solo el delta sobre `0bce6d8`. DEC-003. Reutilizar las pruebas de Atlas y exigir homologación con el emisor real, acreditación de costes y aceptación integral de perfiles antes de la activación. Mantener el avance formal de Ubika.
