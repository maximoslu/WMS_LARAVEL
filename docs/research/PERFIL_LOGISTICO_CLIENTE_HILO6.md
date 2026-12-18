# Perfil logístico por cliente · Hilo 6

18/12/2026 · Administración · TRABAJO. Hilo 3 confirmó b8a2384f51a9dba3495f3a8f097be54cd4f66ef4. Worktree derivado de C:/DEV/WMS_LARAVEL_PORTATIL/.git. Principal 39d4212 con seis cambios versionados ajenos y archivos sin seguimiento. CASA no accesible. Forge 85939083 cotejado en lectura, Deployed desde main 5f85a0a y /up HTTP 200.

## Auditoría inicial

| Área | Fuente operativa existente | Alcance del perfil |
| --- | --- | --- |
| Mercancía | Client::merchandiseManagementModeForSku, Item::effectiveMerchandiseManagementMode, units_per_pallet y catálogo de artículo | Mantener precedencia por artículo, prefijo y cliente. Cajas y otras presentaciones pertenecen al catálogo. |
| Almacenamiento | Warehouse, Location con zona y coordenadas, ubicación por defecto del artículo y capacidades de ubicación | Nave, zona, ubicación y hueco se administran en su origen. El perfil permite consultar la ubicación predeterminada y el ámbito disponible. |
| Trazabilidad | Lotes físicos, catálogo shelf_life, matrículas LogisticUnit, stock_rotation_policy | Reutilizar FIFO/FEFO y las restricciones por artículo. No introducir interruptores globales paralelos. |
| Preparación | WmsLineType, unidades requeridas, validación de StockReservations y consumo del albarán | Falta una regla comercial explícita, versionada y con autorización. No alterar la política de déficit. |
| Módulos | Configuraciones de despliegue, rutas y perfiles operativos por cliente/nave | Mostrar su fuente y disponibilidad. Cross-docking y procesos personalizados pendientes en esta base. |

La creación inteligente de pedidos mediante texto pegado o Excel queda como mejora futura. El objetivo es identificar artículos y cantidades, aplicar el perfil logístico y generar un borrador revisable. Esta entrega no ejecuta IA, correo automático ni servicios externos.

## Relevo

DEC-001. Identificar equipo, Git común, pendientes, remoto, SHA, GitHub y Forge de solo lectura. Recuperar la candidata confirmada y evitar duplicar trabajos ajenos.

DEC-002. Preservar el informe vivo y anotar alcance, controles, SHA y primera acción antes de cada tramo largo. Mantener el principal y producción fuera del trabajo. Primera acción exacta tras la auditoría, publicar el lector central probado y ensayar la regla comercial con mercancía ficticia.

## Contrato de lectura y autorización

**App\Services\Logistics\ClientLogisticsProfile::resolve(Client $client, ?Item $item = null, ?Warehouse $warehouse = null, ?ClientDeliveryRecipient $recipient = null): array** devuelve schema_version, version, ámbito, merchandise, storage, traceability, preparation, capabilities y sources. El artículo prevalece sobre la regla del cliente y su prefijo. units_per_pallet y presentations proceden del catálogo. article_measurements describe el artículo, no el palé físico. sources fecha las fuentes de cliente y artículo. El ámbito de nave y destinatario se valida; no introduce excepciones por destinatario ni reglas B2B/FBA inexistentes.

Una capacidad nula carece de resolución común; el consumidor conserva su propio control operativo. En esta base se consultan directamente la activación de reservas, la bandera de picking guiado de laboratorio, el perfil de packing por cliente y nave, la bandera de facturación del portal y la disponibilidad de integraciones de laboratorio. Un estado de despliegue no sustituye permisos ni ámbito. Los módulos mantienen sus propias configuraciones. Oleadas, cross-docking y flujos personalizados quedan sin activar desde esta ficha. Hilo 1 mantiene su rama U11 independiente.

**PreparationQuantity::plan(array $profile, int $requestedUnits, ?int $manualUnits = null): array** calcula una propuesta sin tocar el inventario. Los valores de regla son exact, whole_pallets, round_up, round_down y manual; preparation nulo representa el comportamiento histórico. max_difference_units es un límite absoluto. Los redondeos y el palé completo exigen una equivalencia vigente y no admiten fraccionamiento.

**PalletPreparationAuthorization::authorize(User $actor, MerchandiseRequest $order, int $lineId, int $warehouseId, array $codes, string $reason, string $operationKey, ?int $manualUnits = null): array** requiere Administración, alcance de cliente y nave, y pedido pendiente sin preparación ni reservas anteriores en la línea. Usa matrículas de palés homogéneos sin series y llama al servicio nativo de reservas dentro de la misma transacción. Persiste versión, cantidades solicitada y autorizada, motivo, actor, fecha y palés seleccionados en MerchandiseRequestLine::logistics_authorization. La repetición idéntica no duplica reservas. Un resultado incompatible o falta de stock revierte toda la operación. El control de carga conserva las matrículas de esta autorización y la cantidad expedida se calcula sobre albaranes aplicados. La autorización se conserva al editar el perfil. Una línea ya autorizada queda protegida contra edición ordinaria o fraccionamiento.

El contrato de planificación se puede consumir en pedidos, reservas, recepción, stock, picking, packing, expedición, facturación, API y portal. Esta rama integra la ficha de cliente y la autorización explícita de palés de un pedido, con reserva y expedición nativas. La adopción por otros módulos y nuevas variantes operativas corresponde a sus hilos. Las dos columnas JSON son aditivas, inicialmente nulas y sin reescritura de clientes, pedidos históricos o excepciones de déficit.

## 18/12/2026 07:47 Madrid · Punto verificado del contrato

Foco SQLite y MySQL 22 pruebas y 186 aserciones por motor. Delivery ficticio conserva 9.000 solicitadas y autoriza dos matrículas homogéneas de 5.000. Dos reservas sin descontar stock, reintento sin duplicado y 10.000 expedidas por el circuito nativo de albarán. Otro perfil histórico mantiene 9.000 sin regla de redondeo. La misma validación comprueba incompatibilidad con unidades, autorización limitada por ámbito y rechazo de una selección de palés insuficiente. Vite 82 módulos y alta real en Chrome con datos ficticios. [Captura del alta Delivery](evidencias/perfil-logistico-hilo6/alta-reglas-delivery.jpg).

DEC-001/002. Primera acción exacta. Recuperar la punta de codex/perfil-logistico-cliente-hilo6, leer el contrato anterior y comprobar el cruce propio en laboratorio. Suite Laravel general en curso. Candidata fuera de main y Forge.
