# Ubicaciones completas

## 16/12/2026 09:49 Madrid · Ubicaciones completas · HILO 1 · Inicio

Administración / TRABAJO. Principal 39d4212 con seis cambios registrados y otros pendientes preservados. CASA sin acceso. GitHub main 79c56da y Forge 85932531 Deployed cotejados directamente. Worktree codex/ubicaciones-completas-hilo1 sobre 79c56da. U05.1 cerrada, avance 27/91. Laboratorio propio MySQL 33329 y entorno visual 8959. El selector de pedidos y el detalle de Stock leen texto o código corto. Primera acción: reproducir el resultado con dos naves y consolidar su presentación.


## Control de implementación · HILO 1

Para presentar una ubicación cargar `location.warehouse` en la consulta y usar `StockPallet::fullLocationLabel(): ?string`. Sobre la ubicación, cargar `warehouse` y usar `Location::fullDisplayLabel(): string`. La etiqueta usa los nombres registrados, con código como respaldo, preserva el texto histórico y evita repetir el prefijo de la nave. Los métodos no disparan consultas. En variantes de pedido, `location_label` es presentación y `location_text`, `stock_pallet_id` y `variant_key` conservan su contrato. Usar código e ID para escaneo, persistencia, filtros y elegibilidad. Los lectores PDA existentes conservan el contrato de despacho.

Candidata con selector, edición, detalle, preparación, carga y expedición, Stock y reubicación. Cambios de presentación, sin migraciones. Primera acción: ejecutar pruebas focalizadas y revisar visualmente la comparación con 79c56da. Ventana todavía sin tomar, main y Forge en la base acreditada.

## 16/12/2026 10:01 Madrid · Ubicaciones completas · HILO 1 · Validación visual

Chrome comparó 79c56da con la candidata a 1440 y 390 px con datos ficticios. El mismo código 7 distingue Nave Norte y Nave Sur en el selector y en el detalle de Stock. Se conservaron los selectores de edición de Stock y su circuito de ubicaciones; reubicaciones muestran la nueva etiqueta conservando los mismos ID. Pint y Vite 78 correctos. Suites SQLite y MySQL aisladas en curso. Base GitHub 79c56da y Forge 85932531 cotejados directamente. La ventana se tomará tras confirmar las suites.
