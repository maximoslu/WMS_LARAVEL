# MOB-06 · Borradores de solicitud de mercancía

Prototipo aislado sobre `c1e5c518`. Conserva `StoreMerchandiseRequestRequest`, `StockLinePayloadResolver` y `MerchandiseRequestCreationService` como fuentes de validación y creación. La solicitud se guarda como borrador por su titular. La variante usa el cliente del WMS y verifica la misma cuenta al entregar su comprobante.

El POST admite hasta 50 líneas y una clave de idempotencia. Crear borrador y guardar comprobante comparten transacción y correlación de auditoría. El GET recupera el comprobante tras un nuevo acceso de la misma cuenta y con su cliente vigente. El control previo de catálogo, disponibilidad y cantidades está en el validador canónico. La recuperación de un comprobante existente no depende de la disponibilidad posterior de la línea.

**Comprobación** · SQLite efímero, 4 pruebas y 37 aserciones. Titular, cliente ajeno, otro titular del mismo cliente, delegado, permiso desactivado, campos reservados, selección de stock, replay estable, clave con contenido diferente y cambio posterior del catálogo. La prueba ejecuta Notification y Queue simuladas y verifica cero entregas y reservas.

**Siguiente integración** · OpenAPI propuesto 1.7.0-lab.1. El indicador de laboratorio `WMS_MOBILE_LAB_PORTAL_DRAFTS` permanece apagado. Montar la migración aditiva exclusivamente en el recinto marcado y completar dos solicitudes concurrentes, pérdida de respuesta y conciliación del borrador y comprobante antes de habilitar una pantalla. El envío del pedido seguirá el circuito WMS, con sus validaciones y efectos ratificados por Dirección.
