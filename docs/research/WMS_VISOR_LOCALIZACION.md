# MASTER-2027 · Bloque 11 · Localización en Almacén visual

2026-12-29 14:23:19 +01:00 Madrid · Servidor_MONGE · Dirección, Administración y Almacén.

DEC-001. Main cotejado en b85ee3abd18b3ad39612825511ceff0e918c93ad. Rama codex/master-2027-visor en WORKTREES/master-2027-visor. Los demás árboles quedan fuera de esta entrega.

DEC-002. Punto inicial. C1 y OM-020 ya acreditan la capa de capacidad, la vigencia del plano y los filtros de cliente, SKU, lote y matrícula. La vista solo muestra un contador de coincidencias y atenuación por color. Primera actuación concreta. Exponer las ubicaciones coincidentes con código y nombre, centrar el plano vigente o de estudio seleccionado en el hueco representado y abrir su ficha. Para huecos sin coordenadas, abrir la ficha del inventario autorizado. Cubrir teclado, móvil, solicitudes obsoletas, alcance por cliente y selección 2D/3D en datos ficticios. Los dispositivos físicos conservan su circuito ALM-001.

## Validación de la entrega

2026-12-29 14:31:33 +01:00 Madrid · Servidor_MONGE · codex/master-2027-visor.

Los filtros existentes muestran un selector de ubicaciones coincidentes con código y nombre. **Localizar ubicación** abre la ficha, selecciona el nivel y centra el hueco representado en 2D o 3D con el zoom elegido. Para una ubicación sin coordenadas en el plano seleccionado, el selector avisa y la acción abre su ficha. Las existencias consultadas son las actuales. La cámara utiliza las coordenadas del plano seleccionado, con la revisión y escenario indicados en el visor. El ámbito de cliente y nave viene de VisualAccess y de las coincidencias ya calculadas por VisualInventory.

Chrome con Laravel real y datos ficticios verificó el filtro por teclado, la matrícula visible en 3D, la selección automática del nivel desde Todos en 2D, tres coincidencias del SKU y una ficha sin coordenadas. Una matrícula de un cliente ajeno en la misma nave devolvió cero coincidencias. Cambiar a otra nave retiró el resultado anterior y permitió localizar su propio hueco sin plano. En la primera captura a 390 px, el botón de un resultado largo quedó recortado. Se apilaron los controles y se hizo visible el aviso de coordenadas. La repetición comprobó que ambos controles caben en pantalla. El recinto conservó una revisión, cinco partidas de 10 unidades, dos matrículas y cero movimientos.

- SQLite. 23 pruebas y 441 aserciones de visor, diseñador, catálogo y capacidad operativa.
- JavaScript. 63 pruebas. El foco acredita conservación del zoom, selección del nivel, acceso por teclado y descarte de una respuesta que llega tras cambiar de nave.
- Vite. 100 módulos. Pint y revisión del diff conformes. La entrega carece de migraciones.
- Evidencias. LAB/MASTER-2027-VISOR, incluidos recorrido-visor.txt, conciliacion-visor.json, capturas a 1366 y 390 píxeles y el foco PHP.

DEC-001. Cotejar main y Forge. DEC-002. Abrir la rama codex/master-2027-visor y revisar el delta con el coordinador. Primera acción exacta. Ejecutar WarehouseVisualTest y las regresiones de diseñador, catálogo y capacidad en la candidata MySQL aislada. La medición física y revisión operativa de las naves conserva los expedientes C1, OM-020 y ALM-001.
