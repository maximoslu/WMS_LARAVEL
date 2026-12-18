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

El único delta de código U13 se aplicó sobre el cuarto corte de Hilo 3 `49568321b526b04628ce6f9acaaea88e6e632079`, que contiene U09 `7679c6bc56ebc117ff172f80a6e44341b7a89048`. Se conservó la acreditación previa de Atlas (34 operaciones, 30 días y 139,49 €).

Los importes U09 se consultan por cliente y mes de servicio. Un filtro de nave conserva la actividad operativa y muestra la facturación como no disponible para ese ámbito. Los borradores sin ninguna operación valorada muestran «No disponible», incluso si tienen operaciones pendientes de tarifa. La composición por servicio usa el nombre consolidado en U09. Si el neto conciliado difiere del cierre, el período se señala para revisión y queda fuera de los agregados conciliados.

La tendencia de actividad usa el mismo corte de reversión para todos los meses mostrados. La comparación anterior tiene su propio corte. Para una ubicación, el detalle usa `Location::fullDisplayLabel()` con la nave cargada. El contrato de capacidad acreditada quedó en `WarehouseCapacity::snapshot(Warehouse $warehouse)`, Hilo 5 `e8e313c`. U13 de Dirección consume `StockForecastService` con su cobertura y confianza existentes.

## Capturas del laboratorio

En Chrome, datos ficticios de septiembre a noviembre. 9.420 unidades recibidas, 7.392 expedidas, seis tareas, un corte cumplido de dos acreditados, 1.670,00 € netos conciliados y 3.670,00 € de cierre pendiente. Se verificaron filtros, detalle y descarga CSV a 1.440 y 390 px.

[Escritorio](evidencias/u13-direccion-hilo2/u13-direccion-escritorio.png) · [Facturación](evidencias/u13-direccion-hilo2/u13-direccion-facturacion.png) · [Móvil](evidencias/u13-direccion-hilo2/u13-direccion-movil.png)
