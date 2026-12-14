# U03.4 · Matrículas de palés y bultos

## Control 1 · Inicio y modelo · 14/12/2026 13:19 Madrid · Administración / TRABAJO

Repositorio maximoslu/WMS_LARAVEL. GitHub main `ce805f1aacf0373294186e25ea38bf720561bc7b`, relevo U03.3 `9890c62b47bec45153a4e76ee3650b8e01c80217`. Forge 85723594 y SHA `ce805f1` acreditados en diagnóstico 15442321. Salud pública 200 en este control. Checkout principal `C:/DEV/WMS_LARAVEL_PORTATIL` en `39d4212`; se conservan los seis archivos ajenos y todos los restantes cambios previos. CASA sin comprobar. Worktree `C:/Users/jorge/.codex/worktrees/ubika-u03-4/WMS_LARAVEL`, rama `codex/ubika-u03-4`. MySQL ficticio `u03-4-mysql`, 8.4.13 en `127.0.0.1:33319/wms_u034_test`.

Modelo previsto. Una matrícula interna identifica contenido físicamente constatado. Las posiciones de U03.1 sirven de límite de conciliación. El registro conserva una instantánea de artículo, lote, fechas y series, su vínculo con la partida y los eventos de ciclo de vida. La matrícula permanece en el histórico tras retirar, dividir, agrupar o expedir. El saldo y los componentes físicos continúan en `stock_pallets`. La revisión debe cubrir las rutas que modifican existencias con y sin matrícula. Se requiere identificación explícita cuando una operación afecta mercancía matriculada.

Archivos de este control: ambos planes, sesión, memoria, informe de U03.4 y documentos del relevo anterior recuperados de GitHub. Revisados entorno, composición U03.1, catálogo, fechas y series U03.3, etiquetas anteriores, búsqueda y puntos de mutación. Pruebas funcionales y build pendientes. Avance formal 17/91 (18,68 %), U03 3/6. U02.5 y validaciones visuales quedan en seguimiento separado.

## Control 2 · Modelo y circuitos implementados · 14/12/2026 13:27 Madrid · Administración / TRABAJO

Registro aditivo de matrículas, eventos y asignación a expediciones. El alta se confirma por observación de palé/pico en la ficha de partida. La etiqueta imprime el identificador interno con barras Code 39. La ficha de trazabilidad y el buscador resuelven el código, con acceso por cliente. Se registra la composición original y el vínculo entre matrículas resultantes y retiradas. La división física genera dos picos y conserva cantidad, fechas, series y el dato de palés de almacén. La agrupación permite varias posiciones de una misma partida.

Implementadas las selecciones de matrícula para las cargas y los repartos entre ubicaciones, y el historial de reubicación y expedición. Las operaciones que alterarían contenido identificado sin selección quedan protegidas. La mercancía histórica sin alta conserva el circuito anterior. La migración no rellena registros. La posición física se comprueba por partida bajo bloqueo de fila y el alta/reagrupación usa una clave de operación con huella de la petición. El modelo, servicios, controladores, rutas, vistas y pruebas están en desarrollo. Main y Forge permanecen en U03.3.

Primera acción exacta. Ejecutar Pint, comprobar pruebas focalizadas de U03.4 en SQLite y MySQL aislados, verificar lectura de etiqueta con un decodificador y ensayar dos solicitudes concurrentes. Completar regresiones, suite y build con directorios de almacenamiento separados. Aplicar el prompt de reanudación. Saldo restante no visible.

## Control 3 · Prueba focalizada y build · 14/12/2026 13:31 Madrid · Administración / TRABAJO

El control de implementación `f220707` está en GitHub. Se corrigieron referencias de espacio de nombres en las vistas de matrícula y se comprobó el acceso a la consulta, gestión y etiqueta. SQLite focalizado pasó 4 pruebas / 54 aserciones. El SVG de prueba se rasterizó y un decodificador ZXing independiente leyó el valor exacto `WMS-0123456789ABCDEF1234` como Code 39. Vite compiló 69 módulos. Se añadió ensayo concurrente reproducible en `tests/Support/run-logistic-units-concurrency-mysql.php`.

Primera acción exacta. Tratar este control como candidata, ejecutar suite general y regresión MySQL con almacenes temporales separados, ejecutar el ensayo concurrente y cotejar los archivos que se integrarán. Main `ce805f1`, Forge 85723594. Avance formal 17/91 hasta producción.

## Control 4 · Candidata protegida contra cambios concurrentes · 14/12/2026 · Administración / TRABAJO

El alta ahora confirma la referencia de composición que vio el operario. Si la partida cambió, exige volver a observarla. La conciliación por alias de lote vuelve a bloquear y comprobar las partidas antes de consolidar. La importación, baja y consolidación preservan las matrículas activas. La prueba focalizada de la candidata pasa 4 pruebas / 56 aserciones, incluido el rechazo de una composición antigua. Pint correcto. Vite final 69 módulos.

Las ejecuciones largas iniciadas sobre el árbol anterior vieron ese cambio de validación mientras ya corrían. Sus conteos (1.098/7.901 y 306/2.554 antes del único fallo por faltar la nueva referencia) no acreditan el árbol final. Suite y MySQL se lanzaron sobre la candidata estable con almacenamiento separado. Pendientes resultados, integración y diagnóstico. Avance 17/91. Primera acción exacta: recoger ambas ejecuciones y el ensayo concurrente; si pasan, comparar árbol y publicar el release por avance directo.

### Punto de reanudación

DEC-001. Identifica CASA (D:/dev/WMS_LARAVEL) o TRABAJO (C:/DEV/WMS_LARAVEL_PORTATIL), área y origen del checkout. Lee AGENTS.md, memoria, ambos planes y los informes vigentes de U03.3 y U03.4. Comprueba carpeta, cambios pendientes, rama, remoto, HEAD y fetch. Contrasta GitHub y Forge, preserva trabajo ajeno, verifica el entorno aislado y distingue lo que no se ha verificado.

DEC-002. Tras cada avance significativo y como máximo cada diez minutos de trabajo efectivo cuando sea posible, publica un control recuperable en desarrollo y actualiza resumen compartido, sesión, memoria e informe vivo. Publica también antes de operaciones prolongadas. Al 20 % de saldo visible prepara el relevo, al 10 % detén el desarrollo adicional y al 5 % emite el informe obligatorio. Si se interrumpe, preserva lo comprobado, publica lo seguro solo en desarrollo y documenta archivos, commits, bloqueos y primera acción. Mantén abierta la tarea hasta verificarla. Aplica DEC-003 para dimensionar el encargo y DEC-004 para resolver lo rutinario reutilizando evidencias.

Primera acción exacta. Implementar la migración aditiva y el registro transaccional sobre la composición de stock. Continuar con etiquetas, consulta, eventos y operaciones. Ejecutar validaciones en el laboratorio ficticio, integrar solo tras probar y comprobar el SHA activo por Forge. No iniciar U03.5.
