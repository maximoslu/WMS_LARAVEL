# OM-020.1 · Acta de implantación del diseñador MAXIMO

22/12/2026 · Administración / TRABAJO. Relevo para Administración y Almacén. [Issue #2](https://github.com/maximoslu/WMS_LARAVEL/issues/2)

## Versión activa

- Código en `main` y `codex/ubika-om020-1` con SHA `5e152489e9c6ad0275e2af7cfa0ce173010c03cd`. Avance rápido desde `17413a40aa2b560d51c1da49d0e4802de99f9a5f` a las 12:28 Madrid, por push normal. [Commit promovido](https://github.com/maximoslu/WMS_LARAVEL/commit/5e152489e9c6ad0275e2af7cfa0ce173010c03cd)
- Forge `86469698` confirma el despliegue y el SHA activo. Release anterior `86380612`. PHP CLI y FPM `8.4.29`, FPM activo, un worker de cola y agenda instalada cada minuto. El despliegue reinició los workers, compiló 95 módulos de Vite y no aplicó migraciones. El esquema conserva 131 migraciones. [Despliegue actual](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86469698) · [Release anterior](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86380612)
- Monitor de HTTP con 25 respuestas 200 en salud y 25 en acceso. Sesión autorizada de Administración abrió el diseñador y el plano de Nave 23. Forge muestra un aviso general de problemas cuya causa no se ha atribuido a esta entrega. Las comprobaciones de HTTP, SHA y diseñador fueron conformes.

## Respaldo y conciliación

El respaldo U00 capturado el 21/12/2026 a las 15:22:54 Madrid ya tenía un ensayo de restauración aislada acreditado con 131 migraciones, 128 tablas, 22.132 filas y 929 archivos. Antes de promover OM-020.1 se cotejaron 228.264.552 bytes, SHA-256 `4e43c1f3eaad25fed3edffcc998b01c2b5a94cd70943d6a3f7e2b8912a7482eb` y descifrado autenticado en privado. La copia y la identidad permanecen bajo custodia separada. Se reutilizó ese ensayo sobre el mismo esquema, sin una nueva captura ni restauración real. [Acta de recuperación U00](https://github.com/maximoslu/WMS_LARAVEL/blob/caba5be515ca80149afc9f97cdb4525b7b82bc9e/docs/research/WMS_OM020_IMPLANTACION.md)

La comparación de filas completas ordenadas por identificador devolvió siete huellas iguales en el conjunto de todos los clientes, incluidos EDELVIVES y TI-AUTOMOTIVE.

| Tabla | Antes y después |
| --- | --- |
| `stock_pallets` | Igual |
| `stock_reservations` | Igual |
| `inventory_movements` | Igual |
| `logistic_units` | Igual |
| `stock_serials` | Igual |
| `locations` | Igual |
| `warehouse_plan_revisions` | Igual |

Las cuatro puertas de PDA avanzada, picking, oleadas y reposición siguen apagadas en la configuración efectiva. [Control previo](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15841789) · [Control posterior](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15841893)

## Evidencias y uso por nave

La release incorpora generación y personalización de códigos MAXIMO, calles de suelo, calles de estanterías y pasillos diferenciados en 2D y 3D, selección múltiple, duplicación, Supr y deshacer. Publicar sincroniza plano y catálogo en una transacción. Los cambios de nombre o código de ubicaciones existentes requieren revisar y confirmar las equivalencias por ID. El diseñador permite localizar y reparar vínculos huérfanos y asociar códigos existentes de forma individual o por parejas.

- SQLite Laravel completo **1.416 pruebas y 14.677 aserciones**, con una omisión heredada. MySQL 8.4.13 aislado **150 pruebas y 1.072 aserciones**. Node **55/55**, Vite **95 módulos**, Pint y diff conformes.
- Chrome con datos ficticios trasladó un vínculo huérfano, creó 29 ubicaciones y confirmó dos equivalencias. Las 80 unidades conservaron su ubicación interna, se mantuvieron ambos ID y no se generaron movimientos. [Guía, procedimiento y capturas](WMS_OM020_1_CATALOGO.md)
- Nave 23 en producción muestra **Vínculos por resolver · 1**. Almacén debe confirmar el hueco físico antes de trasladar ese vínculo. El despliegue no publicó planos, renombró ubicaciones ni modificó stock real. Las cuatro naves pueden aplicar el estándar tras comprobar su prefijo, medidas, etiquetas y equivalencias.

## Relevo

TRABAJO se identificó por el Git común de `C:/DEV/WMS_LARAVEL_PORTATIL` y el remoto `maximoslu/WMS_LARAVEL`. Principal `39d4212a` y sus pendientes ajenos preservados. La candidata está en un worktree separado. El acta se publica en `codex/ubika-om020-1-acta` para dejar trazabilidad sin volver a desplegar. CASA y sus pendientes locales no se pudieron verificar desde TRABAJO. Laboratorio propio detenido.

Primera acción de Almacén y Administración: abrir **Naves → Diseñador → Nave 23 → Vínculos por resolver**, localizar el elemento, identificar el hueco en planta y confirmar la equivalencia por ID. Revisar la publicación antes de confirmar y aplicar la misma secuencia por separado en cada nave. Desde CASA, cotejar el SHA activo y recuperar el acta en un worktree limpio después de revisar los pendientes propios.

Avance formal de **29/79 vigentes** y **29/91 históricos**. La validación en laboratorio y la implantación se registran por separado de la aceptación física de las naves.
