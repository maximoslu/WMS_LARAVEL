# U03.1 · Identidad física y conciliación de mercancía

## Control 1 · Modelo compatible definido · 14/12/2026 11:49 +01:00 · Almacén / TRABAJO

DEC-001. TRABAJO, maximoslu/WMS_LARAVEL, principal C:/DEV/WMS_LARAVEL_PORTATIL en 39d4212 con seis archivos ajenos de correo y pruebas y otros cambios preservados. CASA no accesible. Worktree aislado C:/Users/jorge/.codex/worktrees/ubika-u03-1/WMS_LARAVEL, rama codex/ubika-u03-1. Base local y GitHub 9d0e7e516797448b7aba2f84cbe60e539fd6d02b, cotejada en Forge 85708662 Deployed. Relevo 81befb183d75e05fe8d8e255fb86106367c272d7. U03.1 modifica la lectura de partidas en Trazabilidad por lote y no depende del contador, la aceptación productiva ni las acciones de U02.5.

Modelo. stock_pallets conserva el saldo canónico. StockBatchIdentity ya contiene cliente, artículo, lote normalizado, ubicación física o texto heredado, capacidad del palé, estado, categoría y motivo de bloqueo. La fila identifica la partida concreta y evita fusionar filas coexistentes, incluso si comparten esa clave. La composición de lectura relaciona cada partida compatible con los puestos de palé completo y los índices de pico ya registrados. Una huella de composición acota el identificador de cada puesto a la partida y a su estado observado. Son posiciones reconstruidas, sin evidencia para identificarlas como objetos etiquetados o seguir un palé específico al cambiar de partida.

warehouse_pallets se conserva como medida separada, incluso con fracciones, valores nulos o negativos. Ante una composición que exceda el saldo o tenga componentes contradictorios, se retiene el saldo como no desglosado. Si la composición es consistente pero parcial, se conserva el residuo; un déficit o una partida histórica no se convierte en unidades físicas. El valor pallet_code no se presume serial único. Los vínculos históricos de InventoryMovement, GoodsReceipt y allocations de salida permanecen en la partida original.

Conversión inicial reproducible al leer. No requiere migraciones, backfill, movimientos, copias de existencias ni cambios de DECA. Al regenerar sobre el mismo estado se obtienen las mismas referencias. Una reversión del release retira la lectura sin restaurar ni tocar datos. Una futura materialización requerirá evidencia individual, unicidad en el ámbito del cliente y reconciliación transaccional sobre la partida antes de cambiar su estado; queda fuera del alcance de U03.1 junto con matrículas, reservas y selección.

DEC-002/003/004. Saldo inicial comunicado 37 %, sin medición automática. Avance formal 14/91, U02.5 pendiente. Próxima acción: implementar proyección de lectura en la trazabilidad existente, probar con MySQL ficticio, comparar filas y movimientos antes/después, validar suite y build, e integrar solo si se verifica la candidata. Antes de pruebas prolongadas, publicar el código y sus pruebas.

### Prompt de continuidad

DEC-001. Identifica CASA (D:/dev/WMS_LARAVEL) o TRABAJO (C:/DEV/WMS_LARAVEL_PORTATIL) y el origen del worktree. Lee AGENTS.md, memoria y los controles vigentes de U03.1 y U02.5. Comprueba cambios locales, rama, remoto, GitHub y Forge, y verifica el laboratorio ficticio antes de usarlo. Conserva los cambios ajenos.

DEC-002. Publica controles recuperables en desarrollo y actualiza ambos planes, memoria, registro e informe vivo. Si el saldo visible baja al 20 %, prepara relevo; al 10 %, detén desarrollo adicional; al 5 %, emite el informe. Si interrumpes, guarda, verifica Git, publica lo seguro solo en desarrollo y documenta claramente el estado y la primera acción. No marcar completado sin evidencia.

DEC-003. Indica modelo y nivel de razonamiento adecuados en el siguiente encargo. DEC-004. Resuelve comprobaciones rutinarias con accesos autorizados y reutiliza pruebas acreditadas. Continúa por el último control de U03.1. No iniciar U03.2 ni adelantar matrículas.

## Control 2 · Modelo implementado · 14/12/2026 11:53 +01:00 · Almacén / TRABAJO

Código 1341373a61a9dc90010d1d013e5228ea0ddeea53 en codex/ubika-u03-1. StockPhysicalComposition proyecta posiciones con referencia derivada de lote, variante, ubicación, estado, fila y composición. Las posiciones se materializan en memoria por iteración perezosa. Trazabilidad por lote muestra las existencias registradas y el desglose por partida con residuos identificados, sin nueva ruta ni nuevo permiso. Se corrigió una llamada preexistente a loadedUnits() que impedía abrir la trazabilidad con salidas expedidas; el historial usa ahora loadedUnitsTotal(), ya empleado por el flujo operativo.

SQLite focalizada: 4 pruebas y 79 aserciones. Caso de cliente ajeno y mismo lote, dos filas con la misma identidad agregada y código heredado repetido, distintas capacidades y ubicaciones, estado bloqueado y partida histórica, desglose incompleto y contradictorio, déficit y métrica fraccionaria. Confirma la entrada y valida su movimiento. Expide ocho palés de trece con el proceso existente y verifica el saldo de 1.200 unidades, la carga de 800, el vínculo a la salida y el DECA inalterado al consultar. La lectura no actualiza filas ni crea movimientos. Primera pasada detectó la llamada de trazabilidad y la repetición final focalizada pasó.

Siguiente acción: probar la candidata independiente sobre MySQL 8.4 aislado en localhost:33316, suite general y build en ejecución separada del almacenamiento temporal MySQL. Después, revisar el diff de código y cotejar GitHub y Forge antes de publicar main. Sin código ni datos tocados en producción. Aplicar DEC-001, DEC-002, DEC-003 y DEC-004 del control 1.

## Control 3 · Candidata verificada para publicación · 14/12/2026 11:56 +01:00 · Almacén / TRABAJO

Candidata independiente codex/ubika-u03-1-release en 8d5a610033c94ad18d9e5dbab103bc42562463bc. Diff de cinco archivos de proyección, trazabilidad y pruebas. Sin cambios de rutas, esquema, entidades de inventario, reglas de movimiento, datos, DECA, dependencias ni configuración. Candidata idéntica en código y pruebas a desarrollo. MySQL Community 8.4.13 en localhost:33316, 41 pruebas y 327 aserciones; suite general SQLite 1.089 pruebas y 7.724 aserciones; Vite 69 módulos. git diff --check correcto.

En la reconciliación multicliente las 6 filas de 225 unidades se mantuvieron intactas (1.350 registradas, 1.125 activas). Para las tres partidas activas del mismo cliente y lote, el desglose representa 605 de las 675 unidades y acota el residuo a 70 en la variante cuya composición es incompleta. No se asignaron posiciones a la partida histórica, al déficit ni a composiciones incompatibles. En la entrada confirmada de 225 uds. hay dos posiciones de 100 y un pico de 25. En la salida parcial se expidieron 800 uds. y quedaron 1.200, con el movimiento de -800 y el DECA sin cambios por la consulta. La relectura preserva referencias en estado idéntico. Si se revierte, basta un git revert de la entrega por el circuito GitHub → Forge; no hay migración inversa ni restauración de inventario.

Primera acción: cotejar main tras fetch, integrar solo 8d5a610033c94ad18d9e5dbab103bc42562463bc mediante avance directo, supervisar Forge y verificar la ruta desplegada sin consultar datos reales. Avance formal 14/91 hasta verificar el release. DEC-001, DEC-002, DEC-003 y DEC-004 del control 1.

## Control 4 · U03.1 completada y desplegada · 14/12/2026 11:58 +01:00 · Almacén / TRABAJO

GitHub main y Forge 85715188 coinciden en 8d5a610033c94ad18d9e5dbab103bc42562463bc. Despliegue automático por avance directo sin force push. Comprobación técnica en producción: Forge Commands 15438373 confirmó el SHA del directorio current, la ruta traceability.lots.index y la salida U03.1 OK con una partida construida en memoria. No se consultaron saldos ni datos reales.

La trazabilidad relaciona cada partida registrada con el rango de posiciones de palé completo y los índices de pico observados. La referencia de cada posición está acotada a la huella de composición y a la fila. El saldo sigue en stock_pallets; el contador decimal de palés de almacén conserva su significado propio. Se exponen residuos, déficits, historiales y datos contradictorios sin inventar etiquetas. La cronología usa las cantidades efectivas de las salidas existentes y conserva los vínculos a los movimientos y documentos emitidos.

MySQL 8.4.13 aislado: 41 pruebas y 327 aserciones. Se conciliaron saldos antes y después por cliente, artículo, lote, ubicación, estado, categoría, actividad y variante. Se compararon además filas completas, huellas reejecutadas, referencias sin duplicar, movimientos históricos, entrada confirmada y expedición parcial con DECA. Suite general SQLite: 1.089 pruebas y 7.724 aserciones. Vite: 69 módulos.

Recuperación. Ante una regresión, revertir el commit de aplicación 8d5a610033c94ad18d9e5dbab103bc42562463bc con git revert sobre una rama que parta del main vigente, validar el diff y desplegar mediante Forge. No ejecutar una migración inversa, reconstruir movimientos ni restaurar datos para este cambio: la composición no se guarda. Volver a consultar la partida recalcula su composición desde la fuente. Las partidas sin desglose completo requieren observación física antes de construir una matrícula en la entrega futura que corresponda.

DEC-001. TRABAJO, maximoslu/WMS_LARAVEL. Principal 39d4212 con cambios ajenos preservados. Worktree aislado ubika-u03-1/WMS_LARAVEL. Rama de release codex/ubika-u03-1-release y relevo codex/ubika-u03-1. CASA no comprobada desde este equipo. Quedan en TRABAJO la base ficticia de MySQL, las dependencias copiadas y la compilación local.

Avance 15/91 (16,48 %). U02.5 mantiene la aceptación productiva pendiente; U02 4/5 y 2/16 entregas cerradas. Infraestructura histórica en seguimiento separado.

DEC-002. Siguiente acción para CASA: hacer fetch sin tocar cambios locales, comparar main con Forge 85715188 y leer los controles 1–4. Para futuras sesiones seguir DEC-001, DEC-002, DEC-003 y DEC-004 del control 1 con este cierre como estado vigente. No repetir el despliegue ni iniciar U03.2 sin encargo.
