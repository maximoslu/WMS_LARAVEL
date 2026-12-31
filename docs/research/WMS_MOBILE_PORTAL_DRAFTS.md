# MOB-06 · Borradores de solicitud de mercancía

Prototipo aislado sobre `c1e5c518`. Conserva `StoreMerchandiseRequestRequest`, `StockLinePayloadResolver` y `MerchandiseRequestCreationService` como fuentes de validación y creación. La solicitud se guarda como borrador por su titular. La variante usa el cliente del WMS y verifica la misma cuenta al entregar su comprobante.

El POST admite hasta 50 líneas y una clave de idempotencia. Crear borrador y guardar comprobante comparten transacción y correlación de auditoría. El GET recupera el comprobante tras un nuevo acceso de la misma cuenta y con su cliente vigente. El control previo de catálogo, disponibilidad y cantidades está en el validador canónico. La recuperación de un comprobante existente no depende de la disponibilidad posterior de la línea.

**Comprobación** · SQLite efímero, 4 pruebas y 37 aserciones. Titular, cliente ajeno, otro titular del mismo cliente, delegado, permiso desactivado, campos reservados, selección de stock, replay estable, clave con contenido diferente y cambio posterior del catálogo. La prueba ejecuta Notification y Queue simuladas y verifica cero entregas y reservas.

**MySQL y HTTPS** · Corte `f028d014`, cohorte `PDA7FB0A5C`. Dos peticiones simultáneas con la misma clave llegaron a procesos Laravel distintos y devolvieron el mismo comprobante. Se descartó la respuesta de otra creación y se recuperó su comprobante tras un nuevo acceso del titular. El cliente ajeno recibió 404. La auditoría encontró dos borradores, dos comprobantes y cero reservas. El lanzador restauró el Backend `21264e7d` y comprobó el 404 operativo en ambos procesos.

**Variantes de stock** · La consulta propuesta usa `StockVariantCatalog`, el mismo catálogo de pedidos que la web. Devuelve como máximo 15 variantes y los campos de selección necesarios. La capacidad `portal.drafts.create` se anuncia solo al titular si el piloto está habilitado. El foco SQLite ampliado aprobó 4 pruebas y 43 aserciones, incluido catálogo de otro cliente.

**Siguiente integración** · OpenAPI propuesto 1.7.0-lab.1. El indicador `WMS_MOBILE_LAB_PORTAL_DRAFTS` vuelve a estar apagado. Repetir con `PortalDraftWindow`, una cohorte nueva y el SHA de la rama del recinto. Antes de habilitar la pantalla, incorporar el consumidor de variantes y sus pruebas. El envío del pedido seguirá el circuito WMS, con sus validaciones y efectos ratificados por Dirección.

## Cancelación de un pedido existente .62

Servidor_MONGE · Portal de clientes · Rama `codex/mobile-fase3/portal-order-cancellation`, base .60 `771a907c`. DEC-001 y DEC-002. Contrato .72 de 220 operaciones, pin `87529a9f`.

El opt-in `WMS_MOBILE_LAB_PORTAL_ORDER_CANCELLATION` anuncia `portal.orders.cancel` al titular del cliente vigente. Web acredita el rol Cliente de la misma empresa y deniega la ruta de cancelación a las cuentas delegadas. El corte móvil admite pedidos pendientes sin reservas activas, expediciones ni preparación operativa. El contexto sella el pedido y las líneas. El POST vuelve a examinarlos bajo bloqueo antes de aplicar la cancelación canónica.

El pedido conserva sus líneas e inventario. Su comprobante registra la misma auditoría de cancelación de WMS, se guarda de forma atómica y se recupera exclusivamente por el titular ejecutor con su cliente vigente. La migración aditiva `2026_12_31_045000_create_mobile_portal_order_cancellation_receipts.php` exige el recinto MySQL identificado o SQLite en memoria para pruebas.

La transición de estado Web sin expedición coteja el estado que leyó al obtener el bloqueo del pedido. Si otra operación ya modificó el estado o abrió una expedición, solicita volver al detalle antes de cambiarlo. Una prueba intercala la cancelación tras la lectura original y verifica que la transición anterior no la sobrescribe.

SQLite aprobó 98 pruebas y 1042 aserciones de cancelación, gestión Web, reservas, picking y perímetro. También pasaron Pint y la generación Swagger, Hey API y Ajv del contrato. La cohorte coordinada verificará el recorrido HTTPS/MySQL.

El opt-in autónomo `-PortalOrderCancellation` prepara tres pedidos con líneas de 12 unidades y dos clientes sintéticos. La titular A puede cancelar su pedido pendiente y recuperar el acuse. Su delegada recibe 403 y la titular B, que puede consultar el pedido pendiente de su propia empresa, recibe 404 para el pedido y el acuse de A. El segundo pedido de A permanece en preparación y su contexto no ofrece una precondición de cancelación.

El callback `test-portal-order-cancellation-consumer.ps1` recibe el manifiesto `MAXIMO_LAB_PORTAL_ORDER_CANCELLATION_*`. El auditor coteja un pedido cancelado, un acuse y su auditoría canónica. Compara los pedidos de control, líneas, artículos, inventario, reservas, expediciones y avisos. El cierre archiva dos clientes, desactiva tres cuentas y revoca sus sesiones. El lanzador selecciona la migración de acuses solo para este modo.

El foco con ambas cohortes .60 y .62 aprobó 9 pruebas y 285 aserciones en SQLite. El plan pasó con el callback Firefox, omitió la migración al ejecutar sin el opt-in y rechazó mezclar la cancelación con la apertura de Atención. Queda la ejecución coordinada sobre HTTPS/MySQL.
