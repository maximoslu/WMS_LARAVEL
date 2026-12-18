# OM-008 · Verificación final de clientes y portal · Hilo 6

## Punto de control · 18/12/2026, 22:14 Madrid

Administración / TRABAJO. Worktree aislado de `C:/DEV/WMS_LARAVEL_PORTATIL`, Git común de ese repositorio, remoto `maximoslu/WMS_LARAVEL`. Rama `codex/ubika-om008-6-hilo6` sobre `f1d3fac3c6a86c4130220b5268c4765dc7fe8b3f`. Entre esa referencia y el código y pruebas `48efe560152032b3756beb21cf685746c2fe5555` sólo cambian cuatro documentos de continuidad. Orden `754cbcf4d4fa6361f7e0180378664231812eb971` y cierre OM-007 `8c38d809750933e4038cd4d0db2edd603308d982` consultados por separado.

Principal local en `39d4212`, con seis entradas modificadas y diez sin seguimiento en la salida condensada, preservadas. GitHub main `997556d`. Forge **86145444 · Desplegado** según cotejo de lectura de OM-007. CASA no accesible en esta sesión. MySQL sintético exclusivo en `127.0.0.1:33816`. La intervención productiva de OM-007 está cancelada.

Se conserva la aceptación visual, los siete perfiles y el cierre de U08 acreditados en OM-006. Pendiente el foco final de alta/edición, identidad, documentos y efectos externos, con un control adicional de puertas de laboratorio en modo producción simulado. Único archivo de este punto: el expediente. Ningún código de aplicación ha cambiado.

## Verificación final del frente · 18/12/2026, 22:18 Madrid

La candidata se comparó con `48efe560` en la aplicación, configuración, migraciones, vistas, rutas, dependencias y pruebas versionadas. El diff de esos ámbitos es vacío. Los nuevos resultados se limitan a la comprobación de release y aprovechan el recorrido visual y la matriz acreditados en OM-006. [Aceptación anterior](UBIKA_OM006_ACEPTACION_CLIENTES_HILO6.md)

| Control | Evidencia focal |
| --- | --- |
| Alta y edición | Dos pruebas de `ClientLogisticsProfileTest`. Se conservan modalidad y regla histórica al editar y se rechaza una combinación incompatible. El alta distingue la operativa y las puertas de laboratorio. |
| Portal clásico y documentos | `ClientPortalTest::test_two_clients…` y cuatro pruebas de `ClientGoodsReceiptDocumentTest`. Titulares separados en pedidos, stock y documentos, albarán propio accesible, ajeno denegado y enlaces firmados protegidos por ámbito y vencimiento. |
| Identidad y revocación | Tres casos de `PortalClosureTest`: delegación y revocación, e inscripción 2FA, recuperación de un solo uso y retirada por rol. `IntegrationBuyerAccessTest` comprueba identidad por operación, límites y revocación. |
| U08 cerrado | Dos pruebas de `ClientPortalReleaseGateTest`. La cuenta histórica conserva el circuito clásico. Las escrituras, las invitaciones y el consumidor de informes quedan cerrados. Los pendientes conservan sus filas y fechas. |
| API, compra, integraciones y efectos externos | `Om008PortalIsolationTest` en modo producción simulado. Las puertas verificadas nacen apagadas. Al forzar las tres banderas de laboratorio sólo en memoria, API, compra e integraciones de portal siguen devolviendo 404. Inicio, pedido manual, stock y albaranes se mantienen visibles. El consumidor y conciliador de integración se rechazan, los filtros del scheduler excluyen los dos trabajos y una operación sintética vencida conserva estado y cero intentos. El ensayo bloquea HTTP no simulado y acredita cero correos, notificaciones, trabajos y peticiones externas. |

**Resultados.** SQLite y MySQL completaron **14 pruebas y 316 aserciones por motor**, sin fallos ni omisiones. La suite general corresponde al corte del Maestro.

**Reproducción.** Ejecutar el mismo foco sobre SQLite en memoria y MySQL 8.4.13 en el contenedor exclusivo `maximo-om008-hilo6`, esquema `wms_om008_hilo6` en `127.0.0.1:33816`. Dejar sin definir `WMS_CLIENT_PORTAL_SELF_SERVICE_ENABLED`, `WMS_PORTAL_INTEGRATIONS_ENABLED`, `WMS_BUYER_PORTAL_ENABLED` y `WMS_INTEGRATIONS_LAB_ENABLED` al arrancar. Para el control extra, usar etiquetas de aplicación y configuración `production` en el proceso de prueba, un titular ficticio y una conexión sintética con una operación vencida. Tomar los estados del cuadro como aserciones. El script auxiliar y los JUnit completos quedan en `storage/logs` del worktree de TRABAJO. Laravel 12.77.0 y PHP CLI 8.4.22 del laboratorio. Dependencias copiadas desde la candidata de OM-006 con el mismo lock y activos de entradas idénticas. Pint del perímetro y `git diff --check` conformes.

**Límite y siguiente acción.** El frente queda validado en laboratorio sobre el código del corte citado. Este expediente no acredita la aceptación de Administración/cliente en producción ni una lectura actual de los valores efectivos de las puertas. Hilo Maestro integra la evidencia y ejecuta el cierre conjunto. IT y Administración deben registrar el estado efectivo de puertas y la aceptación del ámbito de salida en sus actas autorizadas. Último estado acreditado de Forge en OM-007: 86145444, main `997556d`. [Cierre OM-007](https://github.com/maximoslu/WMS_LARAVEL/blob/8c38d809750933e4038cd4d0db2edd603308d982/docs/research/UBIKA_HILO_MAESTRO_OM007.md)

### Continuación

DEC-001. Cotejar carpeta, Git común, pendientes, referencia remota, main y último estado acreditado de Forge. DEC-002. Preservar el principal y los cambios ajenos, recuperar la referencia publicada en un worktree separado y cotejar el foco acreditado y los compromisos de aceptación con Hilo Maestro. La aceptación productiva y las comprobaciones efectivas dependen de sus propias autorizaciones y actas.
