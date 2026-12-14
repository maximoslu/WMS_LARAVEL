# U02.2 · Tablas y filtros

## Control 1 · Inicio · 14/12/2026 · Administración / TRABAJO

DEC-001. Checkout principal C:/DEV/WMS_LARAVEL_PORTATIL en 39d4212, seis archivos cotejados e intactos. Worktree aislado inc-002-trabajo/WMS_LARAVEL reutilizado en rama codex/ubika-u02-2 desde dbcb586, coincidente con desarrollo remoto. CASA local sin verificar. Main 16efe817 coincide con Forge 85691207 Deployed. U02.1 cerrada. Vendor y node_modules presentes, sin .env ni caché de configuración. Docker inicialmente apagado. No se usará la base local ordinaria ni la de producción.

Inventario inicial: Pedidos y Entradas ya tienen búsqueda, filtros y paginación; Salidas necesita filtros; Clientes ya tiene búsqueda/estado; Stock usa un constructor de vistas y exportación oficial propia. Mantener el contrato de existencias y documentos existentes. Crear controles reutilizables y una proyección CSV que derive de la consulta autorizada. Primera acción: implementar y probar Pedidos como primer listado, luego reutilizar en los otros cuatro listados. DEC-002 publicar antes de pruebas largas, preparar relevo al 20 %, detener desarrollo adicional al 10 % e informar de inmediato al 5 %. Sin U02.3.

## Control 2 · Pedidos y componente común antes de pruebas · 14/12/2026 · Administración / TRABAJO

Primer corte en desarrollo. OperationalTable parte de una consulta ya autorizada, calcula facetas sin el filtro de estado, permite orden de lista blanca y exporta CSV con la misma consulta. Blade, CSS y JS locales para pestañas, orden y columnas de presentación. Pedidos conecta esos controles y conserva su filtro y paginador. La prueba focalizada cubre dos empresas y CSV. Pint, sintaxis JS y diff locales correctos. Pendiente ejecutar y revisar el primer corte; continuar con Entradas, Salidas, Clientes y Stock, retorno desde fichas, visual, pruebas representativas y candidata. DEC-001 y DEC-002 del control 1. Producción sin cambios.

## Control 3 · Cinco listados conectados antes de validación · 14/12/2026 · Administración / TRABAJO

Primer corte: Pedidos aisló dos empresas, ordenó y exportó correctamente. Una aserción U01 encontró dos enlaces aria-current=page; los filtros usan ahora aria-current=true, dejando page para el menú. Entradas, Salidas, Clientes y Stock ya conectan controles y CSV filtrado en desarrollo. Stock conserva la exportación oficial, reutiliza la proyección/agrupación operativa y limita los filtros al ámbito actual. Volver/Cancelar toma filtros y página solo desde el mismo listado y origen. Se añaden pruebas de cuatro destinos y portal. Pint y diff comprobados, pendiente la ejecución. Próximo paso: suite focalizada SQLite, MySQL aislado, prueba de volumen, validación visual y corrección de fallos. El worktree es exclusivo de U02.2, base principal 16efe817/Forge 85691207. DEC-001 y DEC-002 de control 1. No integrar ni desplegar hasta validar.

## Control 4 · Antes de MySQL y navegador · 14/12/2026 · Administración / TRABAJO

Pruebas focalizadas SQLite de listados, navegación U01, Stock y buscador U02.1: 33 correctas y 593 aserciones. La variante Stock combinada con/sin existencias incluyó cada artículo una vez en pantalla y en el CSV (6 aserciones adicionales). U02.2 sigue en desarrollo; Main y Forge mantienen la base acreditada en el control 1. Siguiente paso: MySQL con datos ficticios y navegador, luego preparar candidata y validar conjunto. Los seis archivos ajenos se mantienen en el checkout principal. DEC-001 y DEC-002 de control 1.

## Control 5 · MySQL, escritorio y correcciones · 14/12/2026 · Administración / TRABAJO

MySQL 8.4.13, esquema ficticio u02_2_test en localhost:33310: cuatro pruebas focalizadas y 37 aserciones correctas, incluido Stock con/sin existencias. En escritorio se recorrieron los cinco listados. El clic en el selector de columnas no abrió el control inicial; se sustituyó por botón nativo con aria-expanded, pendiente comprobar interacción. El CSV de Pedidos evita cargar líneas, usuario y expediciones innecesarias. Se añade prueba explícita de 1.200 pedidos, páginas y CSV de más de un bloque. Se publican estos cambios antes de ejecutar la aceptación. Main/Forge siguen en la base; pasar luego a validación móvil, visual y candidata.

## Control 6 · Aceptación focalizada y evidencia antes de candidata · 14/12/2026 · Administración / TRABAJO

MySQL 8.4.13: cinco pruebas, 42 aserciones. Dos empresas y 1.200 pedidos ficticios en la prueba de volumen; segunda página de 12 filas, 300 filas autorizadas en CSV pese a pedir página 2, con filtros y orden conservados. Tiempo del caso 0,26 s en este laboratorio, incluyendo inserción y aserciones, sin extrapolar a producción. Se contrastaron en MySQL facetas/CSV de los cinco destinos, ámbito de cliente y Stock unido con y sin existencias. En Chrome: cinco listados de escritorio; Pedidos a 390 px, ocultación de Solicitante, persistencia tras recargar y restauración; botón de columnas de escritorio; pestaña Pendiente y Volver con el estado conservado. Evidencias ficticias en evidencias-u02/u02-2-pedidos-escritorio.jpg y evidencias-u02/u02-2-pedidos-movil.jpg. La base compartida dbcb586 coincide con main 16efe817 en app, resources y tests. Siguiente punto: candidata separada solo con esos cambios, suite general y build, revisión GitHub/Forge y despliegue si todo es correcto.

## Control 7 · Corrección antes de la candidata definitiva · 14/12/2026 · Administración / TRABAJO

Primer corte de candidata local 3ab8883: Vite correcto; suite 1.076 correctas y 4 fallos en StockOverviewTest. Los controles reflejaban parámetros ignorados por el servidor en el portal (empresa ajena o ubicación). Producción permanece en 16efe817/85691207. La corrección limita enlaces y formularios nuevos a los filtros efectivos servidos por cada listado, reutiliza en Stock los parámetros normalizados de su paginador y filtra parámetros internos al regresar desde una ficha de cliente. Las consultas y CSV siguen usando el ámbito autorizado del servidor. Pint y diff correctos. Siguiente paso: comprobar las cuatro regresiones y el alcance, validar de nuevo en el laboratorio y construir una candidata definitiva.
