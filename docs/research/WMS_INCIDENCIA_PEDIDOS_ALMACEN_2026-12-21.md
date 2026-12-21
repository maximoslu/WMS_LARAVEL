# Incidencia de producción · Alta de pedidos desde Almacén

21/12/2026 · Administración / TRABAJO. Relevo OM-018 en GitHub `e5145b7124a56af4feb0450528815e8674cf77b9` y Forge `86305694`. El checkout principal `39d4212a` conserva sus cambios ajenos. El trabajo se hizo desde un worktree limpio con origen `maximoslu/WMS_LARAVEL`. CASA no se pudo consultar desde este equipo.

## Causa y corrección

OM-018 aplicaba el `client_id` histórico de cualquier usuario como si fuera el ámbito de una cuenta del portal. En la cuenta activa de Almacén eso ocultaba el selector, ignoraba el cliente elegido en la búsqueda y fijaba el cliente del alta. La prueba de regresión reprodujo el selector ausente y el control productivo de lectura confirmó el mismo resultado. [Control previo en Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15779564).

El parche restablece el alcance del rol interno Almacén para seleccionar clientes activos en Pedidos. El formulario, la búsqueda y la validación del alta aplican la misma distinción por rol. Cliente conserva su ámbito de portal en los tres puntos. Se mantienen los roles y permisos existentes, la validación de disponibilidad y las reglas de stock. La entrega sólo cambia el controlador, la validación del alta y el test. Sin migraciones, cambios de credenciales ni de `.env`.

## Evidencia

- El recorrido ficticio abrió el selector con una cuenta Almacén que conservaba un `client_id` histórico, eligió EDELVIVES, encontró su artículo con dos palés disponibles y creó el pedido de un palé atribuido al operario. El stock físico siguió en 200 unidades. La búsqueda excluyó la referencia del segundo cliente.
- Regresión focalizada en SQLite con los roles internos y el portal, 89 pruebas y 884 aserciones. Vite compiló 89 módulos. Pint y revisión del diff conformes. PHP 8.4.29.
- En MySQL 8.4.13 aislado, 76 pruebas y 657 aserciones del alta de pedidos y del portal. El esquema ficticio se conservó en el contenedor detenido.
- Suite completa Laravel, 1.411 pruebas aprobadas, 14.556 aserciones y una omisión.

## Despliegue y retorno

**Candidata de código** `97ae07fbfb37742b8c43af12736a4bcf55cc708d`, rama `codex/inc-pedidos-almacen`.

El SHA se promovió a `main` mediante avance rápido y se desplegó en [Forge 86347828](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86347828). Forge confirmó compilación, activación y esquema sin migraciones pendientes. La release anterior `86305694` es la referencia de retorno del código.

En la release activa, el control de lectura ejecutó el formulario y la búsqueda con la cuenta Almacén existente. El HTML generó el selector, EDELVIVES apareció y quedó seleccionado, y la búsqueda devolvió una referencia con disponibilidad. La sesión de Administración también seleccionó EDELVIVES en Chrome. El esquema permaneció en 131 migraciones y `/up` y `/login` respondieron 200 en 41 muestras desde antes de la promoción hasta después de la activación. En producción sólo se hicieron lecturas. El alta efectiva se probó en laboratorio. [Verificación de Almacén en Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15779929).

Almacén puede recargar Pedidos → Nuevo pedido y seguir con sus encargos reales. CASA debe cotejar `origin/main` y preservar sus pendientes antes de sincronizar. El principal de TRABAJO conserva los seis cambios versionados ajenos y sus archivos sin seguimiento.
