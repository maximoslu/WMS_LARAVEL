
# INC-004.1 · Optimización de ubicaciones, diseñador y capacidad operativa

30/12/2026 10:15:07 +01:00 Madrid · Servidor_MONGE · Dirección, Administración y Almacén · P1.

Continuación de aceptación de INC-004. Base 7d944782a6e3dc21b5a8102a5f84ee0109556254, Forge de referencia 87036786. Clon base limpio, rama de trabajo codex/inc-004-1, laboratorio 18102 en la base. Dirección comunica la creación de una calle y 31 partidas en SIN UBICAR de Nave 23. Se conserva esa configuración. Alcance: tabla, panel, nomenclatura, capacidad, diagnóstico de Nave 38, validación y despliegue.

DEC-001. Cotejar los cortes y preservar los worktrees. DEC-002. Publicar puntos de control en la rama y validar con datos ficticios. Primera acción: verificar Forge y línea base en 18102 e integrar sobre los contratos C1 de capacidad y el ciclo de vida de INC-004.

## Entrega verificada · 30/12/2026 · Servidor_MONGE

Ubicaciones usa filas de 52 px en escritorio, un menú contextual accesible y un resumen por nave con acceso a SIN UBICAR. El diseñador presenta identificación, medidas, capacidad y acciones geométricas. Acepta coma decimal. Calcula superficie y volumen geométrico a partir de las medidas. Las calles de almacenamiento tienen una ubicación. Los pasillos de circulación solo forman parte del plano. Los códigos de ejemplo son `N23-CALLE-1`, `N23-ZONA-2` y `N23-E03-02-04`. Los códigos personalizados y la identidad de las ubicaciones vinculadas se conservan salvo cambios explícitos revisados.

La ficha C1 vinculada por ID registra el máximo acreditado o pendiente y las dimensiones geométricas separadas. Ocupación por matrículas activas con piezas físicas completas y recuentos explícitos de palés completos. Las plazas comprometidas proceden de una instrucción física ya asignada. La disponibilidad descuenta ocupación y compromiso. Las reservas de salida conservan la ocupación hasta retirar mercancía. Los datos no acreditados quedan señalados como pendientes. El límite se revalida en servidor bajo bloqueo y las reducciones que superan la disponibilidad requieren confirmación de Dirección.

La Nave 38 activa ID 9 tiene 56 ubicaciones y 40 ocupadas. Los cinco registros históricos conservan su identidad y se distinguen en los selectores. Su plano está pendiente de publicar. Las comprobaciones productivas, incluida Nave 23, fueron de lectura.

Laravel SQLite 1.578 pruebas aprobadas, 20.226 aserciones y una omisión prevista. MySQL 189 pruebas y 1.953 aserciones. La carrera InnoDB acreditó espera de fila y rechazo de la reubicación cuando otra entrada llenó la última plaza. JavaScript 69/69, Vite 105 módulos, Pint y diff conformes. Chromium a 1920, 1440, 1366, 1280, 768 y 390 px, con menús y coma decimal verificados. El flujo de 18102 admitió 18 + 6 palés en una calle de 24 y conservó las 240 unidades al confirmar un máximo de 20. El recinto cerró con 692 unidades ficticias y quedó sincronizado con main. Expediente, capturas y conciliaciones en DOCUMENTATION/INC-004.1.md y LOGS/INC-004.1 de Servidor_MONGE.

[GitHub main](https://github.com/maximoslu/WMS_LARAVEL/commit/3b90ebea2bd6cb7301f438ad74a0fffe9d4f0b05) · [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/87086806)
