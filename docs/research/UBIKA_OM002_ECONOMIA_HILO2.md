# OM-002 · Economía y Dirección · Hilo 2

18/12/2026 · Administración · TRABAJO. Orden de Dirección `a9185e91cb951785eff81d60ae5040a260a53562`. Base conjunta acreditada `89d27e397efb36a5833372e511aa4af84d27d813`. Su diferencia frente a `506e002` se limita al acta y a documentos de continuidad.

DEC-001. Worktree `C:/Users/jorge/.codex/worktrees/ubika-om002-economia-hilo2/WMS_LARAVEL`, Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`, remoto `maximoslu/WMS_LARAVEL`. Principal de TRABAJO `39d4212`, seis cambios versionados y 3.865 archivos ajenos sin seguimiento conservados. CASA queda por cotejar. GitHub main `997556d` confirmado. Forge `86145444` acreditado en lectura por Hilo Maestro. Laboratorio en contenedor propio por `127.0.0.1:33752` y esquema `wms_om002_economia_h2`. Laravel 19452 y Vite 5202 quedan libres para el laboratorio. Comprobaciones por PHPUnit.

DEC-002/003. Se conserva el relevo OM-001 `f335821`, con SQLite/MySQL 6/177 por motor y NIMBO MySQL 1/43. Pendiente del tramo OM-002, ampliar solo las pruebas de liquidación de custodia y manipulación y las discrepancias, reintentos y ámbito del intercambio neutral. Se conservan Atlas y NIMBO como evidencia acreditada. El expediente se actualiza al verificar el resultado.

## Liquidación y custodia

`ReturnServiceSettlementTest` reutiliza el arnés de devoluciones con dos unidades retenidas. El albarán de retorno no genera otro cargo automático de recepción. Administración revisa la manipulación tras el cierre de la tarea y registra la custodia con evidencia explícita. Los dos conceptos quedan pendientes de tarifa y bloquean el cierre hasta recibir las versiones ficticias correspondientes. La liquidación cierra en 28,63 € de ensayo. Incluye 3,00 € de la expedición original, 20,63 € de manipulación con mínimo, incremento y recargo y 5,00 € de custodia. Repetir el alta, la aprobación y el cierre conserva un cargo por origen y una sola auditoría de cierre. El saldo disponible sigue en cuatro unidades, las dos de la devolución siguen retenidas y el libro de movimientos conserva el mismo número de asientos.

## Intercambio neutral y conciliación

El adaptador del emisor recibe `maximo.billing-settlement.v1` de un período consolidado. El fichero conserva cliente, mes, moneda EUR, importes en céntimos enteros y la huella `exchange_id`. La respuesta `maximo.billing-reconciliation.v1` devuelve esa huella, la identificación externa del documento y los importes, con el PDF por separado. La huella coteja el cierre exportado. La emisión y las obligaciones fiscales corresponden al emisor efectivo.

`BillingExchangeContractTest` verifica la huella dentro del cliente y mes correctos y distingue 403 por rol, 404 por cliente ajeno o documento rectificado ajeno, 422 por formato, moneda, huella o importes incorrectos y 409 cuando se reutiliza un identificador externo o cambia el PDF de un documento ya conciliado. Un reintento idéntico conserva un documento y una auditoría. Un saldo negativo exige enlazar un documento anterior del mismo cliente, conserva los importes enteros con signo y mantiene la visibilidad privada hasta la compartición explícita. El fichero de salida permanece inmutable.

## Validación y próxima acción

- SQLite focal 3 pruebas y 128 aserciones. MySQL aislado 3 pruebas y 128 aserciones. Pint de las dos pruebas y `git diff --check` conformes.
- Delta de expediente y pruebas. Se conserva la aplicación de `89d27e3`. Atlas 34/30/139,49 y NIMBO 162/24 con 141 físicas, 117 disponibles y 2 retenidas se reutilizan del cruce acreditado OM-001.
- Dirección debe definir qué custodia se contrata, su unidad y su criterio de medición. Queda por identificar el emisor fiscal efectivo y su edición, aprobar el formato y mapeo de identificadores, impuestos, rectificaciones y pagos, y acreditar un viaje de ida y vuelta con el PDF en su entorno de prueba. Los costes y las valoraciones requieren sus fuentes acreditadas.

DEC-001/002/003. Desde CASA, cotejar el estado privado, main y Forge, conservar pendientes y recuperar esta rama en un worktree limpio sobre `89d27e3`. La primera acción del Hilo Maestro es cruzar el delta de las dos pruebas y su expediente. Mantener el avance formal y las aprobaciones de producción.
