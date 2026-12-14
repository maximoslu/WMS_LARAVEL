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

## Control 3 · Candidata verificada · 14/12/2026 12:21 Madrid · Administración / TRABAJO

Pruebas sobre `f9fa01c73fd31d3d3714c5f860fcdfadae4af838`. MySQL aislado 8.4.13, 65 pruebas y 733 aserciones. Suite general SQLite, 1.092 pruebas y 7.809 aserciones. Build Vite, 69 módulos. Artefactos locales en `storage/logs/u032-{mysql,suite,build}.*`; configuración y datos ficticios aislados. La prueba móvil a 390 × 844 comprobó cinco bloques sin desbordamiento horizontal, adición y eliminación de filas, conservación del EAN y guardado. La prueba de escritorio también pasó la comprobación de desbordamiento.

Conciliación: una entrada confirmada conserva 225 unidades (dos palés de 100 y un pico de 25), el movimiento y el documento al añadir un embalaje de 300. La expedición de 800 deja 1.200 unidades. Al configurar un embalaje de 600, se preservan partida, movimiento de -800, pedido, línea expedida, salida y documento DECA. El paletizado de catálogo queda como dato descriptivo. Migración aditiva aplicada en MySQL y SQLite sin reconstruir datos históricos.

GitHub y el último despliegue Forge `85715188` coinciden en `8d5a610`. Checkout principal y todos sus pendientes preservados. Primera acción exacta: verificar equivalencia de archivos ejecutables y avanzar main al commit de release indicado a continuación. Esperar Push to deploy y confirmar migración, SHA de current y comportamiento en memoria en Forge Commands antes de cerrar. Avance formal 15/91. Sigue vigente el prompt del control 1.
Release probado: e8b61838f23c9956a0fde33836f9a6ea977375e4.

## Control 4 · U03.2 desplegada y verificada técnicamente · 14/12/2026 12:27 Madrid · Administración / TRABAJO

GitHub `main`, la rama `codex/ubika-u03-2-release` y el directorio activo de Forge coinciden en `e8b61838f23c9956a0fde33836f9a6ea977375e4`. [Forge 85718043](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85718043) muestra Desplegado por Push to deploy, migración finalizada, activación y reinicio del worker. [Diagnóstico 15439709](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15439709) confirmó el SHA de `current` y `2026_12_14_120000_add_item_catalog` aplicada en lote 55. [Diagnóstico 15439801](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15439801) devolvió `EAN OK 00123457` con un objeto en memoria. Los sondeos suplementarios del buscador y de la ruta Artisan no devolvieron salida utilizable. La comprobación de búsqueda autenticada y de guardado de fichas se realizó en el laboratorio ficticio.

La URL pública de salud y el inicio de sesión respondieron 200. La ruta de alta sin sesión redirigió al inicio de sesión. El CSS y JavaScript enlazados por la página publicada respondieron 200 e incluyen los controles de U03.2. No se crearon artículos ni se editaron existencias en producción.

U03.2 conserva las referencias alternativas, EAN y otros códigos como texto. La clave normalizada impide códigos duplicados para un cliente. Una variante comercial se identifica por nombre, con vínculo opcional al embalaje definido en su ficha. Los pesos se indican en kg y las dimensiones en mm por unidad. Los embalajes alternativos pueden informar unidades por caja, cajas por palé y unidades por palé. Familia y requisitos son opcionales. Se mantienen los snapshots y las fuentes de stock existentes. Véase la conciliación y las pruebas del control 3.

Recuperación ante una regresión. Preparar un revert del commit de aplicación sobre el main vigente y desplegar mediante GitHub y Forge. La migración añade campos y tabla compatibles con la versión anterior. Conservar el esquema y los datos de catálogo durante un revert de código para mantener lo introducido después del despliegue.

Avance formal **16/91 (17,58 %)**, U03 **2/6**. U02.5 mantiene la aceptación productiva pendiente. Los seis archivos ajenos de correo y pruebas y todos los demás cambios del checkout principal quedan preservados. Allí sigue `39d4212`; CASA no ha sido comprobada. Artefactos locales ignorados por Git: dependencias, build, base ficticia y logs. El servidor de la revisión visual se detuvo. Saldo restante no visible.

Siguiente acción para CASA. Actualizar las referencias sin tocar sus cambios locales, comprobar que `origin/main` y Forge coinciden con este control y leer el relevo de `codex/ubika-u03-2`. No repetir el despliegue acreditado. U03.3 queda para un encargo explícito de Jorge precedido de DEC-001 y DEC-002.
