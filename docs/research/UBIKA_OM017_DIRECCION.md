# OM-017 · Cuadro de mando de Dirección

## 20/12/2026 14:55 Madrid · Control inicial

Administración / TRABAJO. Orden `6e7f0853d308a511d117a26596ecc08b7eaaff7b`. Worktree `C:/Users/jorge/.codex/worktrees/ubika-om017-direccion/WMS_LARAVEL`, Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`, origin `maximoslu/WMS_LARAVEL`. Rama `codex/ubika-om017-direccion` y base `50f61a1e099c48e461c7897374f1cac1ec75ecb8`, cotejada con GitHub main tras fetch. Forge `86297324` desplegado según relevo. Principal `39d4212` con seis cambios versionados ajenos preservados. CASA pendiente de cotejo por falta de acceso.

U13 ya lee movimientos, manifiestos, eventos, saldo localizado e histórico de Operaciones diarias. El universo de manifiestos se filtra por fechas planificadas, pero en la base el indicador histórico incorpora marcas de salida posteriores al fin del mes. El detalle de incidencias de entrega conserva el ámbito del manifiesto sin verificar que el albarán enlazado corresponda al mismo cliente. U14 es formación de laboratorio y sus prácticas no acreditan actividad real. El panel existente será el único punto de entrada de OM-017.

Archivo inicial, este expediente. Falta reproducir, corregir y ensayar las dos condiciones. Puertos propios 33847 y 19547 disponibles. PHP 8.4.29 y dependencias locales pendientes de preparar. Sin acceso a registros productivos.

DEC-001. Cotejar equipo, carpeta, cambios ajenos, rama, HEAD, GitHub y Forge. TRABAJO es `C:/DEV/WMS_LARAVEL_PORTATIL` y CASA es `D:/dev/WMS_LARAVEL`.
DEC-002. Continuar desde el último control de `codex/ubika-om017-direccion` en worktree independiente. Registrar archivos, pruebas y límites en este expediente, sin modificar resúmenes compartidos que actualiza el Maestro.
DEC-003. Datos ficticios, pruebas SQLite/MySQL y Chrome. No promover, desplegar ni empezar otra entrega. Primera acción exacta, reproducir un albarán de noviembre expedido en diciembre y una incidencia enlazada a cliente distinto.

## Diagnóstico y corrección

- En noviembre, el código base contaba tres salidas con evidencia, aunque la tercera llegó a las 00:00 Madrid del 1 de diciembre. La candidata registra tres planificadas, dos expedidas al cierre y una con corte vencido sin salida acreditada. El cumplimiento es 1 de 2 (50,0 %). La tarjeta, el detalle y el CSV consumen la misma clasificación. En un período abierto se excluyen marcas posteriores a la consulta.
- La unión de las incidencias de entrega sólo comprobaba el cliente del manifiesto. En la prueba con un albarán de otro cliente asociado al manifiesto, el total de la base era dos. La candidata verifica que albarán y manifiesto pertenezcan al mismo cliente y obtiene una incidencia en el ámbito. La prueba incluye otra nave del mismo cliente y comprueba el identificador de origen en el detalle.
- Las horas de salida y corte del detalle se expresan en Madrid. En móvil se apilan los campos de cada expediente y el enlace de origen se ve completo sin deslizar la tabla.

| Indicador | Fuente y alcance |
|---|---|
| Actividad | Movimientos acreditados de entrada y salida, excluidas reversiones al cierre. Cliente, nave y período. Conteo documental por origen, independiente de unidades. |
| Productividad | Tareas operativas cerradas por tipo. El tiempo entre inicio y cierre incluye pausas y se informa el número de tareas con ambos extremos. Las prácticas U14 quedan en su registro de formación. |
| Ocupación | Ubicaciones con saldo registrado actual y, por cliente, el cierre calculado de Operaciones diarias con su cobertura. El histórico no se distribuye entre naves. El aforo acreditado y las proyecciones conservan su circuito U13 de escenarios. |
| Rotación y previsión | Consumo de salidas del servicio nativo de previsión, por artículo y cliente en todas sus naves. Se muestran ventanas de 7, 30 y 90 días con cobertura suficiente y las hipótesis de reposición que ya admite el servicio. El período del panel no vuelve histórica esa consulta. El ranking de Trazabilidad denominado Rotación ordena volumen de movimientos. La razón de rotación requiere saldos medios comparables. |
| Incidencias | Eventos de tareas, incidencias de entrega con igualdad de cliente y merma documentada. Filtros de cliente, nave y período. |
| Plazos | Manifiestos vigentes por fecha planificada, con evidencia de salida hasta el cierre u hora actual. Las asignaciones antiguas, las anulaciones históricas y las expediciones sin manifiesto requieren sus expedientes; el panel no reconstruye estados de los que carece de historia. |

Los cambios se concentran en el controlador y el servicio de Dirección, vistas propias y regresiones. Sin rutas, migraciones, cambios en permisos, economía, Almacén inteligente, configuración, producción ni operaciones de stock. La rentabilidad sigue pendiente de fuentes de coste acreditadas.

## Validación reproducible

- La reproducción previa sobre `50f61a1e` dio los dos fallos previstos. Foco final `ExecutiveDashboardTest.php` y `ExecutiveCostValidationTest.php`, 5 pruebas y 122 aserciones en SQLite y MySQL 8.4.13 por motor. Incluye autorización clásica, CSV, período de Madrid, focos de fuente/nave, visibilidad de hipótesis y regresión económica ya existente. La suite general corresponde al Maestro.
- PHP 8.4.29. `npm run build` transformó 89 módulos. Pint de los tres PHP modificados y revisión de diff conformes. Las evidencias visuales proceden del código `c19310276f71438c5ef0fb54b30650ae5c0e48c5`.
- Chrome 159 en un perfil exclusivo con datos ficticios. El perfil autorizado de laboratorio abrió el panel, mantuvo cliente y nave, llegó con teclado al manifiesto y distinguió el histórico de los indicadores a fecha de consulta. La vista por artículo mostró consumo a 7/30 días con cobertura acreditada en la muestra y ventana de 90 días sin histórico suficiente.

| Resolución | Ancho útil y contenido (px) | Borde de cabecera y título del detalle (px) |
|---|---:|---:|
| 1.920 × 1.080 | 1.905 / 1.905 | 67 / 672 |
| 1.536 × 864 | 1.521 / 1.521 | 67 / 456 |
| 1.440 × 900 | 1.425 / 1.425 | 67 / 492 |
| 1.366 × 768 | 1.351 / 1.351 | 67 / 339 |
| 1.024 × 768 | 1.009 / 1.009 | 76 / 318 |
| 768 × 1.024 | 768 / 768 | 178 / 584 |
| 390 × 844 | 390 / 390 | 128 / 158 |

- [Panel de escritorio](evidencias/om017-direccion/indicadores-escritorio.jpg).
- [Detalle móvil y foco en el manifiesto](evidencias/om017-direccion/manifiestos-movil.jpg).

## 20/12/2026 15:05 Madrid · Relevo de cierre

GitHub main `50f61a1e099c48e461c7897374f1cac1ec75ecb8` verificado con el remoto. Forge `86297324` desplegado según el expediente del Maestro. CASA no accesible. El checkout principal de TRABAJO conserva sus pendientes. Laboratorio propio MySQL 33847, Laravel 19547 y Chrome detenidos. El esquema ficticio y el perfil Chrome quedan en almacenamiento local del worktree, fuera del control de versiones.

DEC-001. Antes de cruzar, verificar equipo y rama `codex/ubika-om017-direccion` y separar cualquier pendiente local de CASA.
DEC-002. El código a incorporar es `c19310276f71438c5ef0fb54b30650ae5c0e48c5`. El commit posterior contiene este expediente y las capturas. Dirección debe aprobar las fuentes y conciliar un mes cerrado real en lectura. El Maestro centraliza la suite conjunta y el relevo.
DEC-003. Cotejar panel y CSV con datos ficticios del corte, conservar los límites de las fuentes y los escenarios separados. Implantación y activaciones quedan fuera de OM-017.
