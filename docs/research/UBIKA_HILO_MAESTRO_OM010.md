# OM-010 · Estabilización y calidad visual del WMS

## Punto inicial · 20/12/2026, 10:52 Madrid

Administración / TRABAJO. Repositorio `maximoslu/WMS_LARAVEL`. El checkout principal sigue en `39d4212` con seis cambios y 3.865 archivos ajenos sin seguimiento. La rama `codex/ubika-om010-estabilizacion` parte de `f18d2c585c1badbc84b8633d50441fb182f8dcca` en un worktree separado. CASA no está accesible desde esta sesión. Main remoto y Forge **86290232** coinciden. PHP **8.4.29** cotejado en Forge. [Implantación OM-009](https://github.com/maximoslu/WMS_LARAVEL/blob/9f6aa783853358bcc8c74d9dbee3a1687bd9d6cc/docs/research/UBIKA_HILO_MAESTRO_OM009.md) · [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86290232)

Operación, clientes/economía y rendimiento trabajan en worktrees separados. El Maestro centraliza ajustes visuales y validación general. Se reutilizan las evidencias productivas OM-009 de **128 migraciones y cero diferencias**. Este control no acredita todavía los recorridos ni la revisión visual de OM-010.

**Reanudación.** DEC-001, identificar equipo, remoto, worktree y punta publicada y preservar los cambios ajenos. DEC-002, continuar desde esta rama y publicar checkpoints. Preparar laboratorio ficticio, medir Chrome antes de editar y priorizar problemas reproducibles de presentación. La implantación queda fuera de esta orden.


## Punto de control · pruebas y línea base visual

- Matriz operativa en MySQL 8.4.13, **419/3.360**. Se ejercitaron artículos, entradas, pedidos, preparación, carga, expedición, EDELVIVES, TI-AUTOMOTIVE, reservas y conciliación por partida.
- Clientes y economía en SQLite, **176/1.835**. Portal, roles, aislamiento, albaranes, documentos privados, DECA, informes y facturación. Auditoría de búsqueda, filtros, paginación, bandeja de 1.041 tareas, agenda y puertas avanzadas, **58/1.021 por motor**.
- Dos deltas validados e integrados. En Stock, los agregados internos medidos pasan de 9 a 4 consultas; resumen 59/437 por motor. En reposición automática de laboratorio, 20 reglas con un gestor inactivo pasan de 61 a 42 consultas totales, sin trabajos ni movimientos; regresión 3/45 por motor. Se conserva la revalidación central de cada regla.
- Chrome renderizó **126 casos de pantallas** y **39 casos suplementarios** del portal, menú, buscador y formularios. Todos respondieron 200. La primera pasada contabilizó como errores las conexiones de fuentes externas abortadas por el laboratorio. El arnés posterior excluye esos bloqueos deliberados y conserva fallos propios de JS y recursos locales.
- Se reprodujeron tres problemas de presentación. La marca UTF-8 de un componente crea una separación de 47 px antes de la ruta. En Stock a 390 px, las acciones ocupan 441 px y la cabecera 171 px. A 1920 px, el bloque de transporte de Entradas mide 255 px de ancho en una superficie de 1.636 px. Las correcciones visuales siguen locales mientras se ejecuta la comparación. Vite **89 módulos**, JavaScript **47 pruebas**, Pint y diff conformes.

**Siguiente comprobación.** En TRABAJO, validar el segundo render, revisar capturas comparadas y consolidar la suite Laravel. Forge sigue en la base OM-009. Los hilos de auditoría trabajaron con datos ficticios. El corte definitivo se publicará únicamente en la rama OM-010.
