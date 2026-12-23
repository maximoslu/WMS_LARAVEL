# OM-020.2 · Corrección del reinicio y de la altura útil

23/12/2026 · Administración / TRABAJO. Base de trabajo `691b738ab4e8bece1f0028b394945b3cce8e753f` (Forge 86476508).

## Catálogo y stock

- El reinicio automático requiere un borrador guardado. La previsualización indica la nave, la revisión, el catálogo a retirar, los códigos a crear y las partidas afectadas. Una revisión nueva o cambios en el catálogo, las partidas o los bloqueos invalidan el token de confirmación.
- Las calles de almacenamiento en suelo, las zonas de suelo, los huecos individuales y las posiciones de estantería del borrador generan ubicaciones. Las calles de circulación y de acceso a estantería no generan ubicaciones. Se usa MAXIMO por defecto y se conservan los nombres y los códigos personalizados del borrador. Una duplicidad detiene la previsualización.
- Se retira el catálogo anterior de la nave, incluidas las ubicaciones inactivas de ese catálogo, conservando los IDs históricos. Se desvinculan las partidas y los valores por defecto del artículo. Las partidas quedan sin hueco de la misma nave, con las demás columnas intactas. Se crean exclusivamente las ubicaciones previstas y se cotejan códigos, IDs y estado activo antes de completar la transacción.
- Inventario incluye las partidas sin hueco en el filtro de su nave. Stock y Reubicaciones identifican esa nave y Reubicaciones ofrece el catálogo vigente. Una reubicación posterior a un hueco limpia la marca de partida sin ubicación.
- El plano 2D conserva los nombres. El visor 3D dibuja la altura útil de calles y zonas de suelo y muestra su nombre. Un cero representa altura sin medir y aparece como superficie plana.

## Dirección y Almacén

En **Naves → Diseñador → Nave 23**, comprobar el tipo de calle, aplicar las medidas acreditadas y guardar el borrador. En ventana exclusiva de esta nave y con respaldo recuperable, abrir **Reiniciar ubicaciones → Crearlas desde el último borrador guardado → Previsualizar reinicio**. Cotejar revisión, códigos y partidas afectadas. La confirmación requiere Superadministración, código de nave y conformidad de la ventana exclusiva. Si aparecen reservas u operaciones pendientes, resolverlas por su circuito habitual y repetir la previsualización. El botón conserva el respaldo cifrado interno para `wms:locations:recover`. El comando comprueba el estado antes de aplicar, rechaza una revisión superada y preserva los movimientos posteriores.

La operación real queda reservada a Dirección. No hay migración, activación de PDA ni cambio de automatizaciones para este parche.
