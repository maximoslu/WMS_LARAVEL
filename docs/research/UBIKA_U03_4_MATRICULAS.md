# U03.4 · Matrículas de palés y bultos

## Control 1 · Inicio y modelo · 14/12/2026 13:19 Madrid · Administración / TRABAJO

Repositorio maximoslu/WMS_LARAVEL. GitHub main `ce805f1aacf0373294186e25ea38bf720561bc7b`, relevo U03.3 `9890c62b47bec45153a4e76ee3650b8e01c80217`. Forge 85723594 y SHA `ce805f1` acreditados en diagnóstico 15442321. Salud pública 200 en este control. Checkout principal `C:/DEV/WMS_LARAVEL_PORTATIL` en `39d4212`; se conservan los seis archivos ajenos y todos los restantes cambios previos. CASA sin comprobar. Worktree `C:/Users/jorge/.codex/worktrees/ubika-u03-4/WMS_LARAVEL`, rama `codex/ubika-u03-4`. MySQL ficticio `u03-4-mysql`, 8.4.13 en `127.0.0.1:33319/wms_u034_test`.

Modelo previsto. Una matrícula interna identifica contenido físicamente constatado. Las posiciones de U03.1 sirven de límite de conciliación. El registro conserva una instantánea de artículo, lote, fechas y series, su vínculo con la partida y los eventos de ciclo de vida. La matrícula permanece en el histórico tras retirar, dividir, agrupar o expedir. El saldo y los componentes físicos continúan en `stock_pallets`. La revisión debe cubrir las rutas que modifican existencias con y sin matrícula. Se requiere identificación explícita cuando una operación afecta mercancía matriculada.

Archivos de este control: ambos planes, sesión, memoria, informe de U03.4 y documentos del relevo anterior recuperados de GitHub. Revisados entorno, composición U03.1, catálogo, fechas y series U03.3, etiquetas anteriores, búsqueda y puntos de mutación. Pruebas funcionales y build pendientes. Avance formal 17/91 (18,68 %), U03 3/6. U02.5 y validaciones visuales quedan en seguimiento separado.

### Punto de reanudación

DEC-001. Identifica CASA (D:/dev/WMS_LARAVEL) o TRABAJO (C:/DEV/WMS_LARAVEL_PORTATIL), área y origen del checkout. Lee AGENTS.md, memoria, ambos planes y los informes vigentes de U03.3 y U03.4. Comprueba carpeta, cambios pendientes, rama, remoto, HEAD y fetch. Contrasta GitHub y Forge, preserva trabajo ajeno, verifica el entorno aislado y distingue lo que no se ha verificado.

DEC-002. Tras cada avance significativo y como máximo cada diez minutos de trabajo efectivo cuando sea posible, publica un control recuperable en desarrollo y actualiza resumen compartido, sesión, memoria e informe vivo. Publica también antes de operaciones prolongadas. Al 20 % de saldo visible prepara el relevo, al 10 % detén el desarrollo adicional y al 5 % emite el informe obligatorio. Si se interrumpe, preserva lo comprobado, publica lo seguro solo en desarrollo y documenta archivos, commits, bloqueos y primera acción. Mantén abierta la tarea hasta verificarla. Aplica DEC-003 para dimensionar el encargo y DEC-004 para resolver lo rutinario reutilizando evidencias.

Primera acción exacta. Implementar la migración aditiva y el registro transaccional sobre la composición de stock. Continuar con etiquetas, consulta, eventos y operaciones. Ejecutar validaciones en el laboratorio ficticio, integrar solo tras probar y comprobar el SHA activo por Forge. No iniciar U03.5.
