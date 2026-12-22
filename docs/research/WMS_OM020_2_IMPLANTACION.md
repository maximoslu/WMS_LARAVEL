# OM-020.2 · Acta de implantación

22/12/2026 · Administración / TRABAJO. [Procedimiento para Dirección y Almacén](WMS_OM020_2_REINICIO_UBICACIONES.md)

## Despliegue

GitHub `main` y `codex/ubika-om020-2` apuntan a `c69ec6de30c9f4eea58ce8022fba5be23eba2ad0`. La promoción fue por avance rápido desde `5e152489e9c6ad0275e2af7cfa0ce173010c03cd`. Forge muestra la release `86473851` como **Desplegada** con ese commit. El log acredita la migración `2026_12_22_130000_support_warehouse_location_reset`, 96 módulos Vite, activación y reinicio de los workers. Forge muestra el proceso del WMS en ejecución y su agenda cada minuto instalada. Se confirmó el SHA activo y el paso de 131 a 132 migraciones. [Registro del esquema](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15843635) En el dominio operativo, salud y acceso respondieron HTTP 200 en 10 comprobaciones cada uno. [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86473851) · [Commit de aplicación](https://github.com/maximoslu/WMS_LARAVEL/commit/c69ec6de30c9f4eea58ce8022fba5be23eba2ad0)

Antes de promover se revalidó la copia U00 del 21/12/2026 a las 15:22:54 Madrid por tamaño, huella y descifrado autenticado. Su restauración aislada ya estaba acreditada sobre el esquema de 131 migraciones. Se registraron huellas de stock, reservas, movimientos, matrículas, series, ubicaciones, revisiones y artículos antes del cambio, excluyendo las dos columnas nuevas para poder comparar los mismos datos. [Acta U00](https://github.com/maximoslu/WMS_LARAVEL/blob/caba5be515ca80149afc9f97cdb4525b7b82bc9e/docs/research/WMS_OM020_IMPLANTACION.md) · [Comando previo](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15843309)

Después del despliegue coinciden las seis huellas de reservas, matrículas, series, ubicaciones, revisiones y artículos. El prefijo del libro de movimientos conserva exactamente la huella previa. La lectura consistente final cotejó cuatro partidas modificadas y cuatro movimientos auditados durante la ventana de comprobación: tres regularizaciones manuales y un traslado con delta de unidades cero. Las cuatro cantidades actuales coinciden con el libro. Ninguna partida modificada quedó sin movimiento asociado. El despliegue no registró ubicaciones retiradas ni partidas desvinculadas. Las cuatro puertas efectivas de PDA guiada, picking, oleadas y reposición siguen apagadas. [Cotejo posterior](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15843587) · [Auditoría de movimientos](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15843964) · [Configuración efectiva](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15843855)

## Verificación del diseñador

En Chrome con la sesión habilitada de Superadministración se abrió el Diseñador de **NAVE 23** en producción. La previsualización devolvió **50 ubicaciones que se retirarían y 53 partidas que se quedarían sin hueco**. La opción automática propuso **37 nuevas ubicaciones MAXIMO**. La opción posterior propuso **0**. Ambas previsualizaciones permitieron avanzar a la confirmación sin mostrar bloqueos en el momento del cotejo. Se cerró el cuadro de diálogo sin confirmar. No hubo reinicio real, reconstrucción de ubicaciones ni activaciones de PDA por esta intervención. El estado operativo se volverá a comprobar cuando Dirección realice su previsualización.

En laboratorio, la partida de Nave 23 conservó **80 unidades, el ID y la nave** tras el reinicio. La partida de Nave 19 conservó **30 unidades y su hueco**. El libro registró cero movimientos. Las pruebas ejercitaron la recuperación del respaldo, la reserva aparecida después de previsualizar, una entrada pendiente y el rechazo de otro rol o código de nave.

| Comprobación | Resultado |
| --- | --- |
| Suite Laravel en SQLite | 1.421 casos, 14.756 aserciones, 1 omisión heredada |
| Foco final con entradas pendientes y código de confirmación | 5 pruebas y 87 aserciones en SQLite |
| Foco MySQL 8.4.13 aislado | 46 pruebas y 508 aserciones |
| Esquema MySQL aislado | 131 → 132, reversión y reaplicación conformes |
| JavaScript, Vite, Pint y diff | 55/55, 96 módulos y controles conformes |

TRABAJO se identificó por el Git común de `C:/DEV/WMS_LARAVEL_PORTATIL` y el remoto `maximoslu/WMS_LARAVEL`. Principal `39d4212a` y pendientes ajenos preservados. Candidata en worktree independiente y sin cambios pendientes. Laboratorio propio detenido. CASA no verificable desde TRABAJO. Avance formal de 29/79 vigentes y 29/91 históricos.

Dirección decide qué opción usar cuando Almacén confirme la ventana exclusiva. Abrir **Naves → Diseñador → NAVE 23 → Reiniciar ubicaciones**, previsualizar de nuevo y cotejar cantidades y códigos. Si el ámbito coincide y siguen cerradas las operaciones, escribir **23** y confirmar personalmente. Para CASA, cotejar el SHA publicado y recuperar este acta en un worktree separado.
