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

## Cobertura funcional

| Área | Evidencia y alcance |
| --- | --- |
| Artículos, entradas, pedidos, preparación, carga y expedición | Regresiones MySQL con altas, edición, reservas, packing, confirmación y transporte. Se conservó el tratamiento histórico de EDELVIVES y la excepción exclusiva de TI-AUTOMOTIVE. |
| Stock, inventarios, calidad, devoluciones y ubicación | Recuento, cuarentena, matrículas, traslados, bloqueos y saldo por partida en la matriz operativa. Ajustes de presentación en filtros y recuentos. El resumen de Stock reutiliza agregados dentro de la misma consulta autorizada. |
| Documentos, albaranes, DECA, informes y economía | Evidencia de permisos y de procesos clásicos, exportación, facturación y custodia con datos ficticios. El intercambio real y las homologaciones conservan sus pendientes. |
| Administración, usuarios, roles y portal | Aislamiento multicliente y acceso clásico comprobados en laboratorio. Se usaron perfiles autorizados ficticios para abrir las pantallas opcionales. Se probaron también las puertas cerradas por defecto. |
| Búsqueda, filtros y paginación | Focos por motor y recorrido real de teclado. El diálogo ajusta su altura al espacio descontando sus márgenes. Escape devuelve el foco. La búsqueda conserva el código, el orden y el ámbito. |
| Colas, agenda e integraciones | En el ejercicio con puertas cerradas no hubo trabajos ni movimientos. En la producción OM-009, Forge muestra el worker WMS en ejecución y `schedule:run` configurado cada minuto. El registro de cola vacía y sin fallos recientes corresponde a OM-009. |

## Correcciones de presentación

- La ruta de navegación elimina una fila de espaciado generada por una marca UTF-8. A 1024 px y al ampliar la interfaz, el nombre y el rol permanecen accesibles en la navegación y dejan espacio a las acciones de cabecera. Los títulos operativos y sus acciones usan filas independientes cuando el ancho es insuficiente.
- Stock organiza sus acciones en una cuadrícula compacta en móvil y adapta los filtros al ancho disponible. Los botones de Stock en pantalla estrecha mantienen 44 px de altura y admiten varias líneas.
- El bloque de transporte de Entradas ocupa la fila completa. Chrome verifica que el vehículo propio y el transportista externo aparecen según la modalidad elegida. Conserva los nombres de campos, el selector y la validación del servidor.
- Recuentos, Devoluciones, Calidad y Preliquidación conservan los filtros y acciones dentro de la pantalla. Las tablas anchas se desplazan dentro de su contenedor.
- La suite general inicial reveló que dos naves ficticias podían recibir el mismo código aleatorio. La prueba de integración ya declara el código de la nave excluida. El alcance comprobado y el código de aplicación se conservan.

## Reproducción visual

Preparar una instancia MySQL exclusiva en loopback con el esquema de la rama y los seeders `U15OperationalLabSeeder` y `U15OperationalReplaySeeder`. Para mostrar las rutas optativas de esta matriz, habilitar en esa instancia desechable las puertas de portal, preparación guiada y Dirección. Conservar configuración ordinaria de desactivación al probar compatibilidad de release.

Con Python y Playwright disponibles fuera del repositorio, pasar las cuentas sintéticas por `OM010_VISUAL_USER`, `OM010_VISUAL_CLIENT` y `OM010_VISUAL_PASSWORD`. Ejecutar `python tests/Support/om010-visual.py --url http://127.0.0.1:19530 --output <directorio-de-evidencias> --assert-layout`. El arnés usa Chrome instalado, contextos desechables y peticiones restringidas al puerto de laboratorio. Mide siete resoluciones al 100 %. Para 125 % y 150 % reduce el viewport CSS y aumenta el factor de escala a 1440 × 900. Se comprueba el reflujo equivalente de la interfaz, sin usar el control de zoom del menú de Chrome. El contraste medido cubre los textos seleccionados de cabecera, menú, acciones de Stock y buscador.

## Validación final · 20/12/2026, Administración / TRABAJO

- **Chrome 159 y Playwright 1.66.1.** 252 renderizados de 32 casos de pantalla e interacción. Todos respondieron HTTP 200. Cero desbordamientos de página, elementos fuera del contenedor previsto, solapamientos detectados o errores locales de JavaScript y carga. Pasaron 30 comprobaciones de interacción, incluidos los cuadros de búsqueda y descarga, el retorno de foco y el selector de transporte. La relación mínima de contraste medida fue **5,885:1** en la muestra instrumentada. La medición conserva el desplazamiento interior de las tablas anchas. Un favicon cancelado al navegar y las fuentes externas bloqueadas por el recinto se excluyen del recuento de fallos locales. [Matriz de mediciones](evidencias/om010-visual/matriz.csv).
- **Laravel y SQLite.** 1.392 aprobadas y 13.972 aserciones en 305,69 s, sin fallos. Una omisión heredada de `PickingShortageCountsTest`, que usa un esquema con el contrato de faltantes sin migrar. La ejecución inicial detectó la colisión del fixture de naves. Un arranque intermedio se detuvo por falta de las carpetas temporales de Laravel. La repetición sobre un almacenamiento local inicializado y con el fixture corregido produjo el resultado final.
- **MySQL 8.4.13.** 419 pruebas y 3.360 aserciones de operación clásica en 145,903 s en el Hilo de Operación. Tras consolidar la candidata se repitieron 102/1.075 en 73,17 s para Stock, búsquedas, transporte e integraciones y 7/220 en 52,14 s para devoluciones, cuarentena y economía. La matriz de rendimiento de 58/1.021 y los focos de 59/437 y 3/45 por motor corresponden a sus respectivos cambios y pueden solaparse con las demás cifras.
- **Conciliación y efectos.** Las sumas de comprobación de siete tablas de laboratorio coinciden entre el control previo y el posterior a la última matriz Chrome. Incluyen partidas, reservas, movimientos, matrículas, entradas, pedidos y expediciones. El esquema mantiene 128 migraciones. El foco de reposición midió cero trabajos y movimientos, y se conservaron los controles de permisos, alcance y módulos optativos.
- **Build y revisión.** JavaScript 47/47, Vite 89 módulos, Pint sobre los cinco PHP del diff de aplicación y pruebas, y `git diff --check` conformes. El árbol no añade migraciones ni cambios a los locks de dependencias, configuración de release o reglas de stock.

### Capturas comparativas

| Caso | Antes | Después | Medición o defecto acreditado |
| --- | --- | --- | --- |
| Stock móvil, 390 × 844 | [Antes](evidencias/om010-visual/stock-movil-antes.jpg) | [Después](evidencias/om010-visual/stock-movil-despues.jpg) | Cabecera 171 → 120 px. Acciones 441 → 246 px. Separación de la ruta 47 → 12 px. |
| Stock escritorio, 1024 × 768 | [Antes](evidencias/om010-visual/stock-1024-antes.jpg) | [Después](evidencias/om010-visual/stock-1024-despues.jpg) | Títulos y botones separados, filtros en cuatro columnas de tamaño útil. |
| Entradas, 1920 × 1080 | [Antes](evidencias/om010-visual/entrada-antes.jpg) | [Después](evidencias/om010-visual/entrada-despues.jpg) | Transporte 255 → 1.602 px de ancho y 360 → 119 px de alto. |
| Buscador, 150 % | [Antes](evidencias/om010-visual/buscador-150-antes.jpg) | [Después](evidencias/om010-visual/buscador-150-despues.jpg) | Borde inferior 628 → 584 px, viewport CSS de 600 px. |
| Recuentos móvil | [Antes](evidencias/om010-visual/recuentos-movil-antes.jpg) | [Después](evidencias/om010-visual/recuentos-movil-despues.jpg) | Filtros visibles y desplazamiento limitado a la tabla. |
| Preliquidación móvil | [Antes](evidencias/om010-visual/preliquidacion-movil-antes.jpg) | [Después](evidencias/om010-visual/preliquidacion-movil-despues.jpg) | Formularios y cabecera dentro del viewport. |

Las comparativas de Recuentos y Preliquidación usan el render intermedio que permitió detectar sus defectos, antes de aplicar sus correcciones específicas. El resto de líneas base se tomó sobre OM-009. Todas las capturas usan datos ficticios. Los nueve casos PDA esperaron a que apareciera el formulario de acceso y comprobaron su presentación con el aviso de separación de la sesión web. Los lectores y la operativa física quedan en la aceptación de Almacén. [Portal móvil](evidencias/om010-visual/portal-movil.jpg) · [Acceso PDA móvil](evidencias/om010-visual/pda-movil.jpg) · [Preparación](evidencias/om010-visual/picking-escritorio.jpg) · [Descarga al 150 %](evidencias/om010-visual/descarga-150.jpg).

## Continuidad

La candidata se publica en `codex/ubika-om010-estabilizacion`. El avance conserva **29 cerradas formalmente, 47 validadas en laboratorio, 14 parciales y 1 pendiente**. El indicador independiente de integración sigue en **90/91**. Esta intervención estabiliza funciones acreditadas y deja pendientes la aceptación física, homologaciones externas y los pilotos sujetos a decisión de Dirección.

Forge mantiene **86290232 · Desplegado** con `f18d2c585c1badbc84b8633d50441fb182f8dcca`. La pantalla de salud y el inicio de sesión responden en producción. La conciliación productiva de OM-009 sigue documentada por separado. OM-010 verificó sus efectos con datos ficticios y realizó comprobaciones productivas de lectura.

**Relevo para CASA.** Aplicar DEC-001, identificar equipo y repositorio, cotejar la rama y conservar cualquier pendiente antes de sincronizar. Aplicar DEC-002 desde el commit publicado de la rama aislada. Revisar este expediente y las imágenes a 390 y 1024 px sobre el mismo SHA. Dirección podrá evaluar la promoción en su propia ventana, manteniendo las puertas de OM-009 apagadas y cotejando la salud, el acceso clásico y el worker. La candidata mantiene el esquema de OM-009, por lo que un retorno de código puede reutilizar la release actualmente desplegada.

## Promoción autorizada y entregas paralelas · 20/12/2026, 11:35 Madrid

Administración / TRABAJO. Dirección autoriza exclusivamente la promoción de `3947f5f9af1fa2987ab704124aa622ecd39179d4`. Cotejados remoto, ascendencia y diff desde `f18d2c585c1badbc84b8633d50441fb182f8dcca`. El cambio carece de migraciones nuevas y de cambios a rutas, configuración, dependencias o reglas de escritura. Se conservan las pruebas del mismo árbol. El checkout principal `39d4212` conserva seis cambios y 3.865 archivos ajenos sin seguimiento. CASA sigue sin acceso desde TRABAJO.

Forge `86290232` muestra OM-009 desde `main`. El sitio usa publicación automática y prepara los activos en una release separada, con activación por enlace y reinicio de colas al final. Verificados salud y login HTTP 200, acceso invitado redirigido y API/comprador HTTP 404. La sesión autorizada abre Stock y Entradas con el circuito clásico. El paquete U00 `WMS-OM009-20261220T085320Z.tar.age` conserva 199.329.480 bytes y el descifrado autenticado termina correctamente sin extraer archivos persistentes. Se trata de la restauración acreditada anterior a las migraciones de OM-009. El retorno previsto de OM-010 restaura código y activos, preservando la base de datos vigente. [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86290232) · [Mecanismo de activación](https://laravel.com/forge/docs/sites/deployments#zero-downtime-deployments).

El control de integridad previo y posterior se limita a consultas de lectura y resultados agregados. Si la adquisición requiere parar operaciones, se verifica primero una ventana. Los comandos de Forge aparecieron en ejecución con la salida aún ausente. El Maestro mantiene `main` en OM-009 mientras termina de comprobar este canal.

OM-011 y OM-012 ya trabajan sobre `3947f5f9` desde worktrees exclusivos. Portal desarrolla el alcance del piloto por cliente. Almacén ensaya la recepción y continuidad del PDA y corrige defectos reproducibles de interacción. Las dos candidatas se publicarán en sus ramas de laboratorio.

**Reanudación.** Aplicar DEC-001 y DEC-002 antes de intervenir. Cotejar `origin/main`, la punta autorizada de OM-010, el estado activo de Forge, los comandos ya en ejecución y cada checkpoint de OM-011/012. La primera acción es cerrar el control previo de disponibilidad, cola y stock sin escrituras. La rama de implantación conserva este expediente y se mantiene separada de la punta exacta autorizada para producción.
