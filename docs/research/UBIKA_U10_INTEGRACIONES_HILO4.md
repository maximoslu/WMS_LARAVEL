# U10 · Integraciones · Hilo 4

Administración · TRABAJO · 17/12/2026. Candidata `codex/ubika-u10-integraciones-hilo4` sobre `70b793cfb742cc725f619135613cae7002fc7a5a`, confirmada por Hilo 3 y cotejada en GitHub. Este corte incluye el puente picking–packing–expedición de 126/135. La integración posterior de Hilo 3 se evaluará aparte.

## Matriz de entrega

| Tarea | Evidencia propia de laboratorio | Pendiente |
| --- | --- | --- |
| U10.1 · API por cliente | V1. Consultas de artículos, disponibilidad, pedidos y expediciones. Credencial Bearer revocable, con caducidad y permisos por operación. Alta mediante el resolutor y el servicio de creación compartido con la pantalla web. | Interfaces API de entradas y devoluciones. |
| U10.2 · Eventos y supervisión | Operaciones persistentes, reintentos, causas de fallo y panel. Eventos de alta y cambio de estado de albarán con HMAC-SHA256. Entrega al buzón simulado. | Entrega por HTTPS a destinos autorizados. Evento de acuse de entrega. |
| U10.3 · Primer conector | Recorrido HTTP de ERP ficticio con alta idempotente y lectura posterior de estado de pedido y salida WMS. | Catálogo de estados de proveedor y mapeo acordado con el primer cliente real. |
| U10.4 · Transporte | Adaptador simulado con etiqueta textual identificada y seguimiento del albarán WMS. | Cancelación, devoluciones, conciliación de respuestas inciertas y documentación autorizada de cada agencia. |
| U10.5 · Comercio | Contrato reutilizable de alta y lectura de pedidos externos, verificado por HTTP. | Conector específico y sincronización de catálogo, disponibilidad y devoluciones. |
| U10.6 · ERP y clientes | Credenciales por conexión y cliente, secreto de firma cifrado, registro de alta y revocación y seguimiento de operaciones. | Conexión con ERP o cliente real, políticas de credenciales para producción y aceptación del proveedor. |

[Manual de laboratorio](UBIKA_U10_API_V1.md) · [OpenAPI 3.1](UBIKA_U10_API_V1.openapi.json).

## Recorrido acreditado por HTTP y Chrome

1. El ERP ficticio Atlántico consultó 60 unidades disponibles de `ATL-CJ-060`. Dos peticiones de 12 unidades con la misma identidad externa `atl-001` devolvieron la operación 1. El trabajador creó `SOL-000001` una sola vez. [Cola y pedido](evidencias/u10-hilo4/01-cola-pedido-aceptado.png).
2. El pedido abrió la carga ordinaria `SAL-000001` desde Chrome con 12 unidades precargadas. El servicio de expedición existente confirmó las 12 y el ERP consultó el estado `sent`. El saldo físico y disponible bajó de 60 a 48 por esa expedición. La prueba focalizada acreditó un único movimiento de inventario al repetir el cambio de estado. [Pantalla de carga](evidencias/u10-hilo4/02-carga-operativa-12-unidades.png).
3. El primer intento de los dos eventos y la etiqueta quedó pendiente con `connector_timeout`. Tras el plazo, los eventos `order.accepted` y `shipment.status_changed` fueron aceptados con 202 en el segundo intento. La etiqueta de texto y el seguimiento de laboratorio recuperaron `LAB-1-1`. [Fallo transitorio](evidencias/u10-hilo4/03-reintento-programado.png) · [Resultado](evidencias/u10-hilo4/04-eventos-y-etiqueta-procesados.png).

## Verificación y relevo

- Código validado en `a3305c96d25f399f0c0df823120c92a61de52bf0`. Suite Laravel SQLite completa: 1.254 pruebas y 10.929 aserciones en cinco grupos disjuntos. Vite: 81 módulos. Pint de los PHP modificados, contrato JSON OpenAPI y revisión del diff conformes.
- U06 publicada en 6e101e8 sigue en la rama propia de expediciones. La base fijada de U10 contiene 1fcd6f5 y queda pendiente de cotejo el cruce posterior con 6e101e8.

- Foco final SQLite, incluida la previsión de pedidos: 10 pruebas y 251 aserciones. MySQL 8.4 aislado: 3 pruebas y 98 aserciones. La carrera MySQL de dos envíos y dos trabajadores acreditó una única operación y un único pedido, una ejecución y saldo sin movimiento de stock, 1 prueba y 16 aserciones.
- Se corrigió una consulta adicional en el menú, detectada por la prueba general de previsión. El acceso visible al panel reutiliza los permisos resueltos por la navegación. La primera respuesta API y su repetición informan de cero intentos antes del procesamiento.
- Main en GitHub `5f85a0ad1ca80e5fb593cde2ab474a3879406e50`. Forge `85939083` marcaba *Deployed from main* para ese SHA, observado en lectura. El panel de Forge mostraba un aviso de comando personalizado fallido cuya causa queda sin verificar. [Despliegue](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85939083).
- Worktree `C:/Users/jorge/.codex/worktrees/ubika-u10-integraciones-hilo4/WMS_LARAVEL`, enlazado a esta conversación y al Git de `C:/DEV/WMS_LARAVEL_PORTATIL`. El checkout principal conservó sus seis modificaciones versionadas y los demás pendientes locales en `39d4212`. El estado privado de CASA no era accesible.
- CASA: recuperar las referencias por fetch y comprobar la base y los pendientes antes de abrir un checkout aislado. Hilo 3: comparar esta rama con el siguiente SHA conjunto y volver a probar alta, transición de albarán y cola en ese cruce. Una conexión real requiere el contrato del proveedor y una autorización específica.

## Segundo corte · 18/12/2026 06:15 Madrid

Administración / TRABAJO. Rama codex/ubika-u10-corte2-hilo4 y base remota 91c69555ae579383c8bed78e35fabb125dfacd74. El ancestro 70b793cfb742cc725f619135613cae7002fc7a5a y el extremo U10 83a960c7428e526d4edd2adcceeaf70469e852bc se cotejaron con GitHub. Cherry-pick sólo de los tres commits U10, con coexistencia de los comandos de recuento y la cola y conservación de las entradas de ambos hilos en SESSION_LOG y memoria. Worktree originado en C:/DEV/WMS_LARAVEL_PORTATIL. Main 5f85a0a y Forge 85939083 cotejados directamente. CASA sin verificación y pendientes ajenos preservados.

Primer paso de continuación. DEC-001, cotejar origen CASA/TRABAJO, relevo, remoto, pendientes, HEAD y Forge. DEC-002, publicar controles de continuidad en rama propia y guardar evidencias. DEC-003, recuperar este corte sobre 91c6955, ejecutar IntegrationLabTest en SQLite y MySQL aislados y desarrollar primero el acceso del comprador por operación y su contrato con Hilo 6. Después completar el catálogo, eventos y adaptadores de laboratorio. Main y Forge se usan en lectura.
