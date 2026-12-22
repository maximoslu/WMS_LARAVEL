# OM-020.2 · Reinicio de ubicaciones de una nave

22/12/2026 · Administración / TRABAJO. Candidata `codex/ubika-om020-2` sobre `5e152489e9c6ad0275e2af7cfa0ce173010c03cd`. El procedimiento se ensayó con datos ficticios. El primer reinicio real queda en manos de Dirección para Nave 23. [Relevo OM-020.1](https://github.com/maximoslu/WMS_LARAVEL/blob/ed378fbe9fda6c71f2fe6a42d629d49588804776/docs/research/WMS_OM020_1_IMPLANTACION.md)

## Procedimiento para Dirección y Almacén

1. Abrir **Naves → Diseñador → Nave 23** con una cuenta de Superadministración general. Abrir y guardar el borrador vigente con la geometría contrastada.
2. Detener operaciones, importaciones e integraciones de esa nave. Revisar la vigencia del punto U00 si fuera necesaria la recuperación completa del sitio.
3. Pulsar **Reiniciar ubicaciones**. Elegir **Crearlas automáticamente desde el plano actual** o **Crearlas posteriormente** y pulsar **Previsualizar reinicio**.
4. Revisar la lista de códigos que se retiran y, cuando proceda, la de los nuevos. Cotejar el número de partidas afectadas, las que ya están sin hueco y las ubicaciones por defecto que se limpiarán. Si hay bloqueos por reservas, tareas, entradas pendientes, expedición, packing, cuarentena, inventario o ubicaciones piloto protegidas, resolverlos y volver a revisar.
5. Escribir el código exacto que muestra la pantalla y confirmar que las operaciones de esa nave están detenidas. Pulsar **Confirmar reinicio**. La previsualización tiene una vigencia de 15 minutos. Si cambian las operaciones, el stock, el catálogo o el plano, la ejecución exige una nueva revisión.
6. Registrar el identificador de respaldo que muestra el resultado. Revisar en Stock las partidas sin ubicación y su nave, y en el diseñador la geometría y los códigos activos. Si se eligió **Crearlas posteriormente**, usar después **Revisar publicación** para crear las ubicaciones desde el plano. Reetiquetar y reubicar mediante el circuito ordinario cuando Almacén verifique el hueco físico.

## Integridad y recuperación

Las ubicaciones se retiran del catálogo operativo manteniendo el ID, código original y referencias históricas. Sus códigos pueden reutilizarse en filas nuevas del mismo ámbito. El reinicio conserva la geometría y elimina del nuevo borrador los vínculos anteriores. La nueva generación usa la nomenclatura MAXIMO. Las revisiones previas permanecen accesibles para consulta.

En la nave seleccionada, las partidas vinculadas pasan a tener hueco y texto vacíos, con la nave conservada en su propia referencia de stock. Quedan intactas las cantidades, el cliente, artículo, lote, caducidad, matrícula, series, movimientos y documentos emitidos. Se limpian las referencias por defecto a las ubicaciones retiradas. Las partidas históricas que ya carecían de referencia de nave conservan su estado. Las demás naves quedan fuera de la operación. Las rutas de PDA y sus automatizaciones conservan su configuración.

En la misma transacción se guarda un respaldo cifrado de las ubicaciones, partidas, referencias por defecto y versión del plano. El visor no lo publica. Ante un fallo de la transacción se revierten los cambios y no queda un reinicio parcial. Para una recuperación supervisada, IT coteja el identificador con `php artisan wms:locations:recover <referencia>`. En una copia aislada de ensayo con la custodia habitual de Laravel, `--apply` recupera los vínculos originales si siguen verificándose las precondiciones. La escritura de ese comando se limita al recinto de ensayo. Si la nave avanzó después del reinicio, conciliar los movimientos posteriores y usar el procedimiento U00 en un recinto aislado antes de planificar la recuperación productiva.

## Esquema y verificación

La migración `2026_12_22_130000_support_warehouse_location_reset` añade la nave independiente de la partida sin hueco y el identificador de generación del catálogo. La unicidad del código rige por nave y generación. El motor bloquea nuevas asignaciones de stock a ubicaciones retiradas. La migración no ejecuta el reinicio ni cambia las asignaciones existentes. En MySQL aislado se comprobó la actualización de 131 a 132 migraciones, la reversión de la ampliación antes de usarla y su reaplicación. Después de un reinicio, se conserva la ampliación del esquema para mantener el historial y la nave de las partidas.

En Chrome de laboratorio, Nave 23 retiró una ubicación antigua y creó dos posiciones MAXIMO. Su partida de 80 unidades conservó la nave y quedó sin hueco. La partida de 30 unidades de Nave 19 conservó su ubicación. El libro quedó con cero movimientos. Las pruebas HTTP también comprobaron ambos modos, la reserva aparecida entre revisión y ejecución, permisos, código de confirmación, referencias históricas y restauración en recinto aislado.

El último U00 restaurable se comprobó en el acta de OM-020 y su copia cifrada se revalidó por tamaño, huella y descifrado autenticado. [Acta U00](https://github.com/maximoslu/WMS_LARAVEL/blob/caba5be515ca80149afc9f97cdb4525b7b82bc9e/docs/research/WMS_OM020_IMPLANTACION.md) · [Control precorte](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15843309)
