# U02.2 · Tablas y filtros

## Control 1 · Inicio · 14/12/2026 · Administración / TRABAJO

DEC-001. Checkout principal C:/DEV/WMS_LARAVEL_PORTATIL en 39d4212, seis archivos cotejados e intactos. Worktree aislado inc-002-trabajo/WMS_LARAVEL reutilizado en rama codex/ubika-u02-2 desde dbcb586, coincidente con desarrollo remoto. CASA local sin verificar. Main 16efe817 coincide con Forge 85691207 Deployed. U02.1 cerrada. Vendor y node_modules presentes, sin .env ni caché de configuración. Docker inicialmente apagado. No se usará la base local ordinaria ni la de producción.

Inventario inicial: Pedidos y Entradas ya tienen búsqueda, filtros y paginación; Salidas necesita filtros; Clientes ya tiene búsqueda/estado; Stock usa un constructor de vistas y exportación oficial propia. Mantener el contrato de existencias y documentos existentes. Crear controles reutilizables y una proyección CSV que derive de la consulta autorizada. Primera acción: implementar y probar Pedidos como primer listado, luego reutilizar en los otros cuatro listados. DEC-002 publicar antes de pruebas largas, preparar relevo al 20 %, detener desarrollo adicional al 10 % e informar de inmediato al 5 %. Sin U02.3.
