# U03.2 · Artículos, EAN y embalajes

## Control 1 · Inicio · 14/12/2026 12:09 Madrid · Administración / TRABAJO

GitHub main y base del worktree coinciden en `8d5a610033c94ad18d9e5dbab103bc42562463bc`. Relevo U03.1 en `811e4b2f8ff921e82f293d733ceb5716b9cd11eb`, control 4. Forge `85715188` es la última evidencia del servidor; consulta independiente pendiente. El checkout principal queda en `39d4212` con los seis archivos de correo/pruebas y todos los demás cambios previos fuera del alcance. CASA no comprobada.

Rama `codex/ubika-u03-2`, worktree `C:/Users/jorge/.codex/worktrees/ubika-u03-2/WMS_LARAVEL`. Se recuperan del relevo los documentos de continuidad. Avance formal 15/91. U02.5 mantiene su aceptación productiva pendiente. Primer paso técnico: ampliar la ficha y las consultas existentes con referencias e identificadores de catálogo y conversiones descriptivas. Preparar MySQL 8.4 aislado, sin reutilizar saldos ni credenciales productivas.

### Prompt de continuidad

DEC-001. Identifica CASA (D:/dev/WMS_LARAVEL) o TRABAJO (C:/DEV/WMS_LARAVEL_PORTATIL) y el origen del worktree. Lee AGENTS.md, memoria, ambos planes y los controles vigentes de U03.1 y U03.2. Comprueba cambios pendientes, rama, remoto, HEAD y fetch; compara la base local con GitHub y Forge. Preserva todo trabajo ajeno, verifica el entorno aislado antes de probar y documenta qué estado queda sin verificar.

DEC-002. Actualiza el resumen compartido, SESSION_LOG.md, la memoria y ambos planes con cada avance significativo. Publica controles recuperables en desarrollo antes de validaciones prolongadas. Reserva capacidad para el relevo. Al 20 % visible prepara el relevo; al 10 % detén el desarrollo; al 5 % emite el informe. Si hay interrupción guarda y verifica Git, publica lo seguro solo en desarrollo y documenta archivos, commits, pruebas, pendientes y primera acción. Mantén abierto lo que carezca de evidencia. Aplica también DEC-003 (modelo y razonamiento adecuados en el siguiente encargo) y DEC-004 (autonomía técnica y no repetir evidencias). Continúa únicamente U03.2 por su último control.

## Control 2 · Implementación y prueba focalizada · 14/12/2026 · Administración / TRABAJO

Referencia principal existente y códigos de catálogo independientes en `item_codes`. El valor se conserva como texto, con clave normalizada y unicidad por cliente. Los códigos pueden señalar una variante comercial por nombre y un embalaje de la ficha. Las variantes físicas siguen identificadas por las partidas de U03.1. Los embalajes, pesos en kg, medidas en mm, familia y requisitos se guardan en `items.catalog`. El producto unidades/caja × cajas/palé se deriva de datos declarados. Los metadatos de catálogo no se usan para recalcular cantidades operativas.

SQLite focalizada: 3 pruebas, 69 aserciones. Se guardó un EAN-8 con ceros iniciales, se comprobó el ámbito de cliente y las colisiones con SKU y se validaron las conversiones, el vínculo de embalajes y los flujos de búsqueda. Pint focalizado y diff correctos. La ejecución preliminar de regresiones anterior al build falló en ocho vistas por falta del manifiesto Vite; se comprobarán con el build final. MySQL 8.4.13 disponible en `127.0.0.1:33317/wms_u032_test`, contenedor ficticio dedicado `u03-2-mysql`. La URL pública de salud respondió HTTP 200; Forge sin autenticar redirige. Último SHA activo acreditado `8d5a610`, según informe U03.1.

Archivos del cambio: migración `add_item_catalog`, modelos Item e ItemCode, servicio SaveItemCatalog, peticiones/controladores de artículos, proveedores de búsqueda, ficha y estilos, pruebas ItemCatalogTest y dos regresiones de trazabilidad. Pendientes: build, suite general, MySQL y revisión visual. Aplicar el prompt del control 1 antes de reanudar. Primera acción exacta: ejecutar el build de la candidata, la regresión MySQL y la suite general con el manifiesto generado. Main todavía en la base; no hay cambios de producción. Avance formal 15/91.
