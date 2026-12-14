# U03.3 · Caducidad, consumo preferente y números de serie

## Control 1 · Desarrollo abierto · 14/12/2026 · Administración / TRABAJO

GitHub main `e8b61838f23c9956a0fde33836f9a6ea977375e4` y relevo previo `20737216756207e6fd2e32214151421858923cce` confirmados tras fetch. Los ocho documentos de continuidad se recuperaron a partir del relevo. Checkout principal `C:/DEV/WMS_LARAVEL_PORTATIL` en `39d4212`; sus seis archivos de correo y pruebas y todos los demás pendientes se han preservado. CASA sin comprobar. Worktree `C:/Users/jorge/.codex/worktrees/ubika-u03-3/WMS_LARAVEL`, rama `codex/ubika-u03-3`.

Salud pública HTTP 200. La consulta nueva de Forge por HTTPS redirigió a autenticación. Último diagnóstico acreditado 15439709, Forge 85718043, SHA activo `e8b6183`. MySQL ficticio `u03-3-mysql`, MySQL 8.4.13 en `127.0.0.1:33318/wms_u033_test`.

Implementación en desarrollo. Caducidad y consumo preferente independientes por artículo. La partida conserva una fecha o el estado desconocido; los registros históricos sin metadatos conservan su identidad de agrupación. La confirmación aplica los requisitos nuevos y la vida útil mínima. Se incorporaron campos y lectura en la ficha de entrada, stock y lotes. La implementación todavía debe pasar pruebas y revisión de flujos alternativos antes de integrarse. El circuito de números de serie sigue pendiente.

Avance formal 16/91 (17,58 %), U03 2/6. U02.5 mantiene su aceptación productiva pendiente.

## Control 2 · Circuitos conectados · 14/12/2026 · Administración / TRABAJO

Las series corresponden a unidades físicas. El registro de series en existencias es único por artículo de cliente, conserva los ceros y compara sin distinguir mayúsculas. La salida requiere confirmar qué series se cargan y guarda las series retiradas en el movimiento. La reubicación parcial exige las series de cada destino. Una entrada con series informa todas sus unidades. El catálogo descriptivo de códigos o embalajes no cambia la identidad física.

Protecciones. Una foto Excel que carece de fechas y series se rechaza si reemplazaría saldo controlado. Una regularización cuantitativa genérica no puede descontar ni crear unidades dentro de una partida serializada sin identificar las unidades. La consolidación operativa conserva las fechas y evita consolidar automáticamente partidas serializadas preexistentes.

La referencia de Composer inicialmente resolvió clases de U03.2 por un enlace de vendor. Se corrigió copiando localmente las dependencias y comprobando la ruta de la clase con ReflectionClass. Las ejecuciones hechas antes de esa corrección no acreditan U03.3. La primera comprobación correcta validó el circuito de series y detectó una comparación de fixture en la prueba de histórico, corregida para comparar dos lecturas del mismo modelo.

## Control 3 · Punto recuperable y validación · 14/12/2026 · Administración / TRABAJO

El punto de control `2d96e5bae86efd06ef75a17ddd8dffda461559ac` está en GitHub en `codex/ubika-u03-3`. Forge 85718043 consultado en sesión autorizada, estado Deployed y SHA base `e8b6183`. GitHub main coincide. No se ha actualizado producción en este control.

Laboratorio MySQL 8.4.13 con ambas migraciones aplicadas sobre datos ficticios. El primer intento paralelo compartió archivos temporales con SQLite. Separados los directorios, las regresiones MySQL pasaron 159 pruebas y 1.490 aserciones. Se excluyeron un fixture de descripción PDF superior al ancho MySQL y un fixture que crea un trigger con sintaxis SQLite. Ambos pasan en la suite general SQLite, que con almacenamiento separado pasó 1.095 pruebas y 7.870 aserciones. Se repite la verificación para el ajuste final del alta rápida y de la visibilidad de campos. Vite final compiló 69 módulos. La política del navegador denegó el acceso a la URL ficticia de localhost, por lo que queda sin comprobación visual móvil.

Conciliación cubierta: el lote común conserva 300 unidades en tres partidas, incluidas las 50 unidades históricas con sus valores originales. La entrada de 125 mantiene un palé completo, un pico de 25 y dos palés de almacén. Una expedición de una serie deja dos unidades, un palé completo y un palé de almacén. Una serie ajena provoca rollback. Una serie duplicada en el mismo artículo se rechaza; la misma serie puede existir para otro cliente. La recepción, las fechas desconocidas y el mínimo de vida útil se comprobaron por las rutas de entrada. Stock y movimientos antiguos no se reescribieron durante los ensayos.

Primera acción exacta. Recoger las pruebas finales en el worktree de U03.3, comparar los archivos operativos y preparar el avance de main desde `e8b6183`. La validación productiva debe acreditar el despliegue, las dos migraciones y el SHA de `current` por Forge. Avance formal 16/91 hasta completar esa comprobación.

### Punto de reanudación

DEC-001. Identifica CASA (D:/dev/WMS_LARAVEL) o TRABAJO (C:/DEV/WMS_LARAVEL_PORTATIL) y el origen del worktree. Lee AGENTS.md, memoria, ambos planes y los informes vigentes de U03.2 y U03.3. Comprueba carpeta, cambios pendientes, rama, remoto, HEAD y fetch. Contrasta GitHub y Forge, preserva trabajo ajeno, verifica el entorno aislado y distingue el estado no verificado de CASA o Forge.

DEC-002. Tras cada avance significativo actualiza el resumen compartido, SESSION_LOG.md, memoria e informe vivo. Publica controles recuperables en desarrollo. Al 20 % de saldo visible prepara el relevo, al 10 % detén el desarrollo nuevo y al 5 % emite el informe obligatorio. Si se interrumpe, guarda y verifica Git, publica lo seguro solo en desarrollo, identifica los archivos y cambios locales, pruebas, pendientes y primera acción. Mantén abierta la tarea hasta verificarla. Aplica DEC-003 para dimensionar el siguiente encargo y DEC-004 para resolver lo rutinario sin repetir evidencias acreditadas.

Continúa únicamente U03.3 desde el control vigente. Ejecuta las pruebas de caducidad en el laboratorio, completa el circuito de números de serie y las comprobaciones de ajustes, importación, reubicación y expedición. Se requiere selección explícita de unidades serializadas en operaciones parciales. Ejecuta suite, MySQL y build sobre la candidata final y verifica por Forge después de integrar exclusivamente U03.3. No inicies U03.4.
