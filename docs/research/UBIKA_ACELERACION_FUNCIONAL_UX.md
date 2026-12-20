# Aceleración funcional y experiencia de usuario

## Control inicial · 20/12/2026 12:51 Madrid

Administración / TRABAJO. Este worktree deriva del repositorio común C:/DEV/WMS_LARAVEL_PORTATIL/.git, origin maximoslu/WMS_LARAVEL. Principal 39d4212 con seis cambios versionados ajenos y archivos no seguidos preservados. CASA no accesible desde esta sesión. Main de GitHub 3947f5f9af1fa2987ab704124aa622ecd39179d4 y Forge 86292287 Desplegado cotejados directamente.

La rama codex/ubika-aceleracion-ux parte de Transporte 0592a1f4ba69675b5a232d53d9b3c42237dd6bf4. OM-011 3048b658 y OM-012 06b2e4fe cotejadas en remoto y asignadas a worktrees derivados. El cruce Almacén–Transporte se trabaja en rama independiente sobre la misma base que la interfaz general. No se repiten la aceptación ni el despliegue de OM-010.

Siguiente control: capturar Stock y los recorridos de navegación del árbol inicial en Chrome/MySQL de laboratorio antes de comparar el modo de escritorio plegado. Los datos serán ficticios. Aún no hay cambios de producto, imágenes ni resultados de este corte.

Reanudar con DEC-001, identificando CASA/TRABAJO, origen, rama, HEAD, cambios, main remoto y Forge. Aplicar DEC-002 con checkpoints publicados y cambios ajenos preservados. Aplicar DEC-003 en laboratorio aislado y conservar esta rama fuera de main y Forge.

## Control previo a las pruebas · 20/12/2026 Madrid

Línea base inicial medida en Chrome real sobre MySQL con las cuentas de laboratorio. El comparador conserva los enlaces y reutiliza los mismos datos, roles, tamaños y URLs. Ya está implementado el plegado opcional de escritorio y el recuerdo local del estado de las secciones. El estado móvil sigue separado. Se ha preparado el arnés de regresión; en este control quedaban por ejecutar la matriz posterior, el foco MySQL, la suite, el build y el diff final. No hay migraciones.

## Auditoría de navegación

| Tarea observada | Hallazgo y decisión |
| --- | --- |
| Menú y tablas | El menú fijo consume 252 px desde 1024 px. El control de escritorio permite liberar ese ancho y volver a la navegación con una acción. Las secciones plegadas se recuerdan en el navegador. La sección de la página en curso se abre al navegar. La lista de destinos se sigue construyendo con los permisos existentes. |
| Hoy y accesos frecuentes | Hoy dispone de acciones rápidas, tarjetas por área e indicadores enlazados. La revisión no encontró favoritos personalizados. Las acciones frecuentes acreditadas ya tienen entradas directas. Con el menú plegado, abrirlo de nuevo añade una pulsación para usar esos enlaces laterales. |
| Buscador global | Disponible en cabecera, con teclado en escritorio y toque en móvil. La prueba busca un SKU ficticio y cierra con Escape sin perder la consulta de Stock. El foco MySQL comprueba búsqueda por ámbito y privacidad de documentos. |
| Filtros | Stock, pedidos y salidas emplean parámetros de URL para la consulta. La navegación atrás recupera el filtro probado. La selección de columnas se guarda en el navegador. El alcance acreditado cubre el regreso a la lista, sin trasladar la consulta de un cliente o una nave a otra pantalla. |
| Documentos relacionados | El pedido muestra las salidas y la documentación asociada. La prueba va del listado filtrado a la salida en dos pulsaciones pasando por el pedido. La lista también presenta enlace directo a la salida cuando existe. |
| Tablet y móvil | Se mantiene el panel superpuesto. Escape devuelve el foco al control de apertura. La preferencia de escritorio queda separada y se recupera al volver a ese ancho. |

El informe compara recorrido y geometría. No asigna un ahorro de tiempo sin cronometrar una jornada real.

### Resultado del laboratorio de navegación

Chrome 159 y MySQL 8.4.13 con roles efectivos Administración (30) y Almacén (20). El mismo cliente ficticio recibió 403 en la URL de Expediciones, y el módulo no apareció en su menú. Se conservaron los 29 enlaces de Administración y los 20 de Almacén en los siete formatos por versión, con igualdad por destino. A 1366 px el área de tabla pasó de 1048 a 1300 px, y a 1024 px de 706 a 958 px. Los cinco formatos de escritorio ganaron 252 px y el documento tuvo cero desbordamiento en los 14 casos. En tablet y móvil se usan las fichas responsivas.

- [Antes a 1366 × 768](evidencias/aceleracion-ux/antes-stock-1366.jpg) y [después a 1366 × 768](evidencias/aceleracion-ux/despues-stock-1366.jpg).
- [Antes a 1024 × 768](evidencias/aceleracion-ux/antes-stock-1024.jpg) y [después a 1024 × 768](evidencias/aceleracion-ux/despues-stock-1024.jpg).
- [Stock a 390 × 844](evidencias/aceleracion-ux/stock-390.jpg) y [matriz de los siete formatos por rol](evidencias/aceleracion-ux/medidas-chrome.csv).

Desde Hoy se abrió Pedidos en una acción a 1366 px y en tres a 390 px con la navegación lateral. Desde una lista filtrada se llegó a la salida del pedido con dos pulsaciones. Volver conservó el filtro. Se probó Ctrl+K en escritorio, el acceso táctil al buscador, Escape en móvil, la restauración del foco al cruzar el umbral y la preferencia tras recargar. [Arnés de comparación](../../tests/Support/ux-navigation-chrome.py).

Laravel SQLite completó 1393 pruebas y 13989 aserciones, con una omisión heredada. Foco MySQL 37 pruebas y 956 aserciones, incluidas navegación, buscador, permisos, preliquidación y conciliación. JavaScript 47/47, Vite 89 módulos, Pint de la clase que resuelve destinos y diff conformes. Las seis huellas de laboratorio de partidas, reservas, movimientos, matrículas, entradas y salidas coinciden durante el recorrido. La candidata de navegación no añade migraciones.

## Preparación económica

La ruta más corta es usar un mes en sombra del circuito U09 existente y homologar su intercambio neutral con el emisor, manteniendo el cierre revisado por Administración. El WMS puede regenerar el borrador a partir de fuentes acreditadas. La liberación comercial necesita una decisión de Administración y Dirección.

| Paso | Operación y evidencia | Responsable |
| --- | --- | --- |
| Fijar ámbito | Un cliente y un mes. Firmar vigencias, unidad facturable, mínimo, escalón, recargo y tratamiento de ocupación y servicios. Decidir expresamente cómo se valora una Entrada desde cliente y si su cargo es recepción ordinaria, extra aprobado o no facturable. | Administración y Dirección |
| Conciliar actividad | Comparar claves de origen y cantidades. Entradas confirmadas, días de ocupación materializados, picking entregado, packing entregado con tarifa y salida expedida. Comprobar dos albaranes de un pedido parcial y excluir salidas anuladas, extras sin aprobación y datos sin origen verificable. Una Entrada desde cliente sin expediente específico puede ser una recepción ordinaria para la regla actual. No automatizar su cargo hasta validar el acuerdo con casos del circuito vigente. | Almacén y Administración |
| Preparar costes y preliquidación | Cargar costes mediante el contrato existente y ejecutar la preliquidación en sombra. Revisar incidencias de evidencia y tarifa. Separar coste de servicio de precio al cliente. Repetir el cálculo y exigir una línea por origen y diferencia de 0,00 € respecto al control conciliado, o dejar documentado cada ajuste aprobado. | Administración |
| Cerrar y cotejar | Consolidar el mes sólo tras revisión. Conservar instantánea y huella, exportar el intercambio existente y homologar respuesta JSON, PDF e importes del emisor. Repetir la importación sin duplicar, conciliar el cobro y corregir diferencias mediante ajustes auditados fuera del cierre previo. | Administración, emisor e IT |
| Automatizar | Tras un mes conforme y el acuerdo de fuentes, programar la preparación del borrador acotado y su aviso de incidencias sólo si la operativa lo necesita. Antes de emitir, conservar aprobación separada y reglas de reversión. DECA conserva su flujo documental y no origina un cargo por sí solo. | Dirección e IT |

Referencias de implementación: [fuentes de actividad](../../app/Services/DailyOperations/BillingSources.php), [preliquidación y cierre](../../app/Services/DailyOperations/LogisticsBilling.php), [intercambio fiscal](../../app/Services/DailyOperations/BillingExchange.php), [importación de costes](../../app/Services/Executive/ExecutiveCostValidation.php) y [evidencia previa Atlas](UBIKA_U09_FACTURACION_HILO2.md). En esta orden la revisión no configura tarifas, emisor, agenda ni contabilidad.

## Resultados de ramas independientes

- **Portal OM-011.** Cierre `c9ab73af853a2eee93627997f376b5645cd0d643` sobre `3048b6589bb4dcceb89535cc2a858807d894a025`. El piloto omite rutas, enlaces y accesos indirectos de devoluciones específicas. La cita aprobada, el aviso y la confirmación de Almacén conservan el circuito de entrada. El aviso enlaza al PDF propio autorizado. El modo global histórico y las concesiones latentes se conservan. Chrome logró 21 estados y una descarga auditada en dos pulsaciones, con partidas, reservas y movimientos iguales. Suite 1397 pruebas aprobadas y 14084 aserciones, una omisión heredada, SQLite/MySQL 62/547 por motor, JavaScript 47, Vite 89, Pint y diff. El delta no añade migraciones. OM-011 conserva su columna optativa anterior. [Expediente, arnés y capturas](https://github.com/maximoslu/WMS_LARAVEL/blob/c9ab73af853a2eee93627997f376b5645cd0d643/docs/research/UBIKA_ACELERACION_PORTAL.md).
