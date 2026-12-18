# U13 · Cuadro de mando de Dirección · Hilo 2

U13.1 indicadores ejecutivos y U13.2 histórico y demanda. El Hilo 5 prepara U13.3–U13.6 y conserva el modelo de capacidad física, recursos y escenarios. Períodos mensuales de Madrid y comparación con el período anterior de igual duración.

- La actividad de recepción y expedición procede del libro de movimientos. Las reversiones se excluyen al cierre consultado. Cada albarán y cada recepción se cuentan por identificador de origen.
- La ocupación registrada actual y las observaciones históricas se muestran con sus ámbitos y fechas. El histórico usa el saldo calculado de cierre de Operaciones diarias y cuenta con cobertura por cliente. La acreditación física de capacidad tiene un contrato propio.
- La productividad mide tareas cerradas y minutos transcurridos entre inicio y cierre, incluidas las pausas. Los plazos se contrastan con horas límite de manifiestos y marcas efectivas de expedición.
- U09 aporta borradores, cierres y facturas externas conciliadas. Los céntimos netos de cada estado se agregan por separado. El importe informado como pagado se atribuye al período de servicio, sin inferir fechas de cobro.
- Los costes, márgenes y capital propio se muestran como no disponibles cuando el WMS carece de un origen acreditado. La homologación con el emisor fiscal efectivo queda pendiente.
- La previsión usa el servicio de demanda existente. El plazo indicado por el usuario es una hipótesis de consulta y se muestra en su ámbito real.

Administración accede a `executive.index` y `executive.export`. Los documentos y expediciones se consultan en sus circuitos de origen. Sin cambios de esquema ni escrituras funcionales.

## Base y conciliación

El delta se validó primero sobre `49568321b526b04628ce6f9acaaea88e6e632079` y se trasladó sin cambios al cuarto corte definitivo de Hilo 3 `608c691f47ce0995c135d1b8117003f65172099f`, que contiene U09 `7679c6bc56ebc117ff172f80a6e44341b7a89048`. Se conservó la acreditación previa de Atlas (34 operaciones, 30 días y 139,49 €).

Los importes U09 se consultan por cliente y mes de servicio. Un filtro de nave conserva la actividad operativa y muestra la facturación como no disponible para ese ámbito. Los borradores sin ninguna operación valorada muestran «No disponible», incluso si tienen operaciones pendientes de tarifa. La composición por servicio usa el nombre consolidado en U09. Si el neto conciliado difiere del cierre, el período se señala para revisión y queda fuera de los agregados conciliados.

La tendencia de actividad usa el mismo corte de reversión para todos los meses mostrados. La comparación anterior tiene su propio corte. Para una ubicación, el detalle usa `Location::fullDisplayLabel()` con la nave cargada. El contrato de capacidad acreditada quedó en `WarehouseCapacity::snapshot(Warehouse $warehouse)`, Hilo 5 `e8e313c`. U13 de Dirección consume `StockForecastService` con su cobertura y confianza existentes.

## Capturas del laboratorio

En Chrome, datos ficticios de septiembre a noviembre. 9.420 unidades recibidas, 7.392 expedidas, seis tareas, un corte cumplido de dos acreditados, 1.670,00 € netos conciliados y 3.670,00 € de cierre pendiente. Se verificaron filtros, detalle y descarga CSV a 1.440 y 390 px.

[Escritorio](evidencias/u13-direccion-hilo2/u13-direccion-escritorio.png) · [Facturación](evidencias/u13-direccion-hilo2/u13-direccion-facturacion.png) · [Móvil](evidencias/u13-direccion-hilo2/u13-direccion-movil.png)

## Validación de cierre

- Primera suite SQLite en cinco lotes sobre `4956832`, 1.317 casos y 12.477 aserciones. Una omisión prevista por la tabla real de faltantes y un fallo del fixture de Delivery. El nivel aleatorio del usuario podía quedar por debajo de Almacén, de modo que el formulario recibía 403. El Hilo 3 fijó el nivel de Administración en `608c691`.
- SQLite final 15 pruebas y 210 aserciones, incluido el bloque de reproducción de Delivery y el cuadro de mando. MySQL aislado 6 y 94, incluidas las 2 pruebas U13 con 48 aserciones. Chrome 1.440 y 390 px, Vite 85 módulos, Pint y diff conformes. Las capturas corresponden al corte definitivo.
- `git range-diff` confirmó que el delta funcional U13 se conservó al aplicar la base final. Código probado `55cdfab83403ff7db28ace009e00e434627bd61a`. Los commits siguientes registran evidencia y continuidad.
- GitHub `main` y Forge coincidían en `997556d` y [86145444](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86145444). Las dos tareas figuran como candidatas de laboratorio.

DEC-001. Desde CASA, cotejar carpeta, rama local, remotos y Forge, conservando pendientes. DEC-002. Recuperar la candidata U13 en worktree independiente y revisar el delta con Hilo 3. DEC-003. Reutilizar la aceptación de Atlas y los ensayos acreditados. Contrastar fuentes de costes y conciliación con Dirección antes de atribuir rentabilidad. Mantener la homologación fiscal y la calibración U13.3–U13.6 en sus expedientes.

## Continuación económica sobre el quinto corte

La demanda pendiente reutiliza `MerchandiseRequestFulfillmentService::summary()` e incluye pedidos parcialmente servidos. La previsión usa salidas exactas vigentes en el histórico, resta una vez las reservas del artículo y muestra la demanda cubierta y descubierta. La reposición orientativa se calcula con el consumo de referencia, el plazo supuesto y el stock de seguridad introducido. Con confianza insuficiente se muestra la limitación sin proponer una cantidad.

El valor de mercancía de clientes y el capital propio de MAXIMO se informan por separado. Ambos requieren fuentes acreditadas. La capacidad y los escenarios del Hilo 5 conservan su propio contrato. Para presupuestar el coste de servir, la base de un escenario debe incluir período, cliente, nave, actividad, tiempo observado o supuesto, tarifa de recurso aprobada y criterio de reparto. Estas hipótesis no alimentan ingresos contables, costes reales ni márgenes. [Contrato económico y evidencias](UBIKA_U09_FACTURACION_HILO2.md).
