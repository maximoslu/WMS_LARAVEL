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

El contrato de planificación se puede consumir en pedidos, reservas, recepción, stock, picking, packing, expedición, facturación, API y portal. Esta rama integra la ficha de cliente y la autorización explícita de palés de un pedido, con reserva y expedición nativas. Hilo 1 confirmó su adopción en U11 para cantidades físicas y Hilo 5 confirmó el uso del lector en U13 para simulación. Hilo 3 publicó el cuarto corte consolidado en 608c691f47ce0995c135d1b8117003f65172099f. Se confirmó mediante Git que contiene el código de esta entrega. Hilo 3 comunicó 12 pruebas y 236 aserciones por motor con siete perfiles, suite de 1.316 casos y 12.508 aserciones con una omisión prevista, y actualización 90→120 con reversión y reaplicación. Las dos columnas JSON son aditivas, inicialmente nulas y sin reescritura de clientes, pedidos históricos o excepciones de déficit.

## 18/12/2026 07:47 Madrid · Punto verificado del contrato

Foco SQLite y MySQL 22 pruebas y 186 aserciones por motor. Delivery ficticio conserva 9.000 solicitadas y autoriza dos matrículas homogéneas de 5.000. Dos reservas sin descontar stock, reintento sin duplicado y 10.000 expedidas por el circuito nativo de albarán. Otro perfil histórico mantiene 9.000 sin regla de redondeo. La misma validación comprueba incompatibilidad con unidades, autorización limitada por ámbito y rechazo de una selección de palés insuficiente. Vite 82 módulos y alta real en Chrome con datos ficticios. [Captura del alta Delivery](evidencias/perfil-logistico-hilo6/alta-reglas-delivery.jpg).

DEC-001/002. Primera acción exacta. Recuperar la punta de codex/perfil-logistico-cliente-hilo6, leer el contrato anterior y comprobar el cruce propio en laboratorio. La candidata queda fuera de main y Forge.

## Matriz de laboratorio

| Caso | Perfil ficticio | Resultado |
| --- | --- | --- |
| A | Solo unidades | Mantiene demanda exacta de 9.000 y rechaza configurar redondeo por palé en este modo. |
| B | Unidades y lotes | Reutiliza lotes, requisitos de trazabilidad y rotación de sus fuentes nativas. |
| C | Ubicación y hueco | Devuelve el identificador de la ubicación predeterminada del artículo. Zona y coordenadas siguen en el modelo de Ubicaciones. |
| D | Palé completo, Delivery ficticio | Solicita 9.000, autoriza 10.000 sobre dos matrículas de 5.000 y aplica 10.000 al expedir el albarán. Tolerancia comercial de 1.000. |
| E | Palés, picos y unidades | Conserva la modalidad mixta histórica y la representación de picos del circuito nativo de reservas. |
| F | Avanzado | Picking guiado y packing cotejados con sus configuraciones de laboratorio. Oleadas pendientes del cruce con U11 de Hilo 1. |

Chrome verificó el alta ficticia y la reapertura de la edición. Persisten el redondeo superior, la tolerancia de 1.000 y el fraccionamiento desactivado. [Captura de edición](evidencias/perfil-logistico-hilo6/edicion-perfil-delivery.jpg).

Quedan pendientes la granularidad de almacenamiento configurable por cliente y los conmutadores individuales de módulos que carecen de configuración de cliente acreditada. Los orígenes nativos son visibles en la ficha. Las capacidades de cross-docking, procesos personalizados y B2B/FBA requieren un contrato operativo previo. La autorización comercial de esta rama admite palés completos homogéneos sin series. La ampliación operativa para fraccionamiento autorizado y requisitos de destinatario queda en U11. La revisión de oleadas con Hilo 1 mantiene el caso F abierto.

## Validación final

Suite Laravel en SQLite por clases disjuntas, 1.289 casos, 1.288 aprobados y 11.809 aserciones. Una omisión prevista en PickingShortageCountsTest, cuyo contrato aislado requiere que falte la fuente nativa. Foco de perfiles, permisos, compatibilidad y stock, 22 pruebas y 186 aserciones por motor en SQLite y MySQL 8.4.13 aislado. Vite compiló 82 módulos. Pint de los PHP modificados y git diff --check conformes.

El laboratorio HTTP y el contenedor MySQL se detuvieron. Registros y bases ficticias quedan en almacenamiento local ignorado de TRABAJO. Las dos capturas de Chrome y la guía de validación se publican con el código. Los cambios ajenos del principal permanecen en 39d4212. Durante la validación original, main remoto 5f85a0a y Forge 85939083 correspondían a producción.

## Control posterior · Fixture de Administración

Hilo 3 detectó que un fixture de perfil podía generar un nivel por debajo del umbral de acceso. Los dos casos de Administración en ClientLogisticsProfileTest fijan el nivel nativo de su rol. El archivo coincide con el cuarto corte 608c691. El cambio se limita a pruebas. Foco repetido en SQLite y MySQL aislado, 4 pruebas y 46 aserciones por motor. Pint y diff conformes. MySQL detenido al cierre.

Forge 86145444 se cotejó en estado Deployed desde main 997556d. Git mostró que el delta productivo frente a 5f85a0a contiene únicamente el CSS de contraste móvil de Hilo 7. /up respondió HTTP 200.

## Continuidad de CASA y TRABAJO

DEC-001. Identifica el equipo y checkout, coteja cambios ajenos, remoto y ramas, actualiza referencias y verifica main y Forge en lectura. Esta entrega parte de b8a2384f51a9dba3495f3a8f097be54cd4f66ef4. El código publicado es 8b55c555e8cc27ccb3efa84dbe9497312c8ef6f9 en codex/perfil-logistico-cliente-hilo6. Descarga la punta de esa rama y úsala en un worktree aislado. CASA no se pudo inspeccionar desde TRABAJO.

DEC-002. Preserva los cambios ajenos. Registra avances, evidencias y bloqueos en el relevo compartido, SESSION_LOG.md, memoria y este expediente. El perfil ya figura en el cuarto corte publicado. Para continuar, compara en un laboratorio aislado el cuarto corte 608c691 con el siguiente delta U11 de Hilo 1. Usa dos matrículas ficticias de 5.000 con pedido de 9.000 y verifica la cantidad en picking, packing y albarán. Revisa la permanencia del comportamiento anterior en el cliente por unidades y completa el caso F con oleadas reales del cruce. Main y Forge quedan fuera del encargo.
