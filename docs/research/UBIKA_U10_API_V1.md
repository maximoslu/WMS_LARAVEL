# U10 · API y conectores de laboratorio

## MASTER-2027 · I1 · 29/12/2026 14:19 Madrid

Dirección y Administración · Servidor_MONGE. Rama `codex/master-2027-i1` desde `54d52b8a`, cotejado con `main`. El cursor incremental de U10 ordena por ID y ya evita los empates de fecha. Si se publican cambios entre la lectura de la última página y su reintento, el mismo cursor puede devolver una página más larga o prolongar el drenado.

**DEC-001.** Cotejar `main`, Forge y laboratorio desde la raíz central. Conservar los worktrees concurrentes y la configuración de producción.

**DEC-002.** Primera acción, fijar un límite de ronda opcional en `/changes`, comprobar que pertenece al ámbito vigente y documentar su recuperación. Probar con dos conciliaciones intercaladas, cambios con la misma fecha y conexiones ficticias separadas. Ventana de suite pendiente.

La API sólo responde en `local` o `testing` con `WMS_INTEGRATIONS_LAB_ENABLED=true`. Para reproducirla, use un checkout sin `.env` ni configuración cacheada, una base ficticia aislada recién creada y un servidor ligado a `127.0.0.1`. Aplique `php artisan migrate` a esa base y prepare un usuario de Administración y un cliente ficticio con stock. [Contrato OpenAPI](UBIKA_U10_API_V1.openapi.json).

## Primer pedido desde un ERP simulado

1. Abra **Integraciones**. Cree una conexión para el cliente ficticio con permisos de artículos, existencias, pedidos y expediciones. Marque el permiso de eventos para recibir notificaciones firmadas. Copie los valores que se muestran al crear la conexión y guárdelos fuera del repositorio. La credencial caduca a los 30 días y puede revocarse en esa pantalla.
2. Consulte `GET /api/v1/items` y `GET /api/v1/stock/{item_id}` para obtener un identificador de artículo y su disponibilidad. Todas las peticiones llevan `Authorization: Bearer <token-de-laboratorio>`; el cliente viene de la credencial.
3. Envíe `POST /api/v1/orders` con `Content-Type: application/json` e `Idempotency-Key: demo-001-create`.

```json
{"external_id":"demo-001","service_level":"standard_24h","lines":[{"item_id":1,"line_type":"unit","quantity":12}]}
```

4. El `202` devuelve `id` y `Location`. Ejecute `php artisan integrations:work --limit=25` en la misma base de laboratorio. Consulte `GET /api/v1/operations/{id}`; `succeeded` indica que el WMS creó el pedido ordinario. Las líneas se verifican con el resolutor del WMS y se rechazan con `invalid_order_lines` si la modalidad, la referencia o la disponibilidad no lo permiten. El alta desde API deja auditoría de origen y suprime los avisos externos de alta en laboratorio.
5. Los operarios pueden trabajar con el pedido en las pantallas actuales. Consulte `GET /api/v1/orders/by-external/demo-001` para su estado actual, y `GET /api/v1/shipments?order_id={id}` para ver el estado del albarán y las fechas de salida y entrega registrada. El pedido por API por sí solo conserva stock y reservas.
6. Para simular transporte, cree una etiqueta con `POST /api/v1/shipments/{dispatch_id}/lab-label` y una clave de idempotencia. Procese la cola, lea el resultado de la operación y consulte `GET /api/v1/shipments/{dispatch_id}/lab-tracking`. La etiqueta es texto sin código de barras, con aviso de simulación. El seguimiento refleja el estado que ya consta en WMS.

## Idempotencia, errores y recepción de eventos

- Reenvíe la clave y el identificador con el mismo contenido para recuperar la misma operación. Un cambio de clave, identificador o contenido en una operación ya identificada devuelve `409`. Ambos identificadores se normalizan a minúsculas y se aíslan por conexión y tipo. Para transporte, el identificador externo es el ID de albarán y se permite una etiqueta simulada por conexión y albarán.
- Las consultas de colección ordenan por ID. Use `next_after_id` como `after_id` para recorrer la colección. Para detectar cambios, consuma los eventos. Las transiciones de albarán y las altas por API generan eventos en la misma transacción; el alta genera el evento en su conexión de origen. El campo `delivered_at` procede del acuse del manifiesto. El acuse confirmado genera shipment.delivered en el segundo corte.
- `GET /api/v1/lab-events` contiene las operaciones de evento, incluso pendientes. Guarde los ID de las pendientes y vuelva a consultarlos antes de dar por recibido el intervalo. Una entrega aceptada incluye el cuerpo exacto y los encabezados `X-WMS-Event-Id`, `X-WMS-Timestamp` y `X-WMS-Signature`. Verifique `sha256=` seguido de HMAC-SHA256 de `timestamp + "." + body` con la clave indicada al crear la conexión, compruebe la ventana de 300 segundos y deduplique por ID de evento. El receptor de laboratorio corre dentro del proceso, sin URL configurable ni peticiones de red a terceros.
- La opción **Simular un fallo en el primer intento** genera `connector_timeout` en un evento o una etiqueta. El trabajador espera 30 y 120 segundos entre intentos automáticos según corresponda. En un fallo temporal agotado, Administración puede devolver la operación una vez a la cola. Las peticiones invalidadas por reglas de negocio deben corregirse y enviarse como una nueva operación.
- El laboratorio registra el estado, el número de intentos y la causa por operación. La consulta de existencias es una lectura de los lotes oficiales y aplica la disponibilidad actual. La cifra registrada incluye stock oficial físicamente presente; no equivale al saldo contable de excepciones de déficit.

## Avisos de entrada y solicitudes de devolución

Las dos escrituras reutilizan la cola y la ruta `GET /api/v1/operations/{id}`. Envíe `Idempotency-Key` y un `external_id` por conexión y tipo. El alta en cola devuelve `202` con `Location`, y repetir una operación final devuelve `200` con el mismo identificador. Un cuerpo diferente con la misma identidad devuelve `409`. Ambas rutas toman el cliente de la conexión y comprueban la nave del emisor al procesar. El límite de las rutas v1 es de 120 solicitudes por minuto.

| Ruta | Permiso | Cuerpo | Resultado de la cola |
| --- | --- | --- | --- |
| `POST /api/v1/receipts` | `receipts.write` | `external_id`, `warehouse_id`, `expected_on` opcional y `lines` con `item_id`, `expected_units`. | `notice_reference` de un aviso nativo. Almacén registra la recepción física y aplica el stock en su circuito. |
| `POST /api/v1/returns` | `returns.write` | `external_id`, `warehouse_id`, `dispatch_id`, `reason` y `lines` con `movement_id`, `quantity`. | `return_reference` y estado `requested` de U07. Las partidas deben corresponder a esa expedición contabilizada y a una única nave de origen. Administración decide la autorización. |

Consulte `GET /api/v1/warehouses` con cualquiera de los dos permisos de escritura para obtener las naves compatibles con el cliente y autorizadas al emisor. `GET /api/v1/shipments/{dispatch}/return-options` requiere `returns.write` y devuelve los identificadores de partida, la nave de origen y las unidades aún solicitables. Ambas consultas admiten `after_id` y `limit`. El detalle de partidas exige al menos un movimiento de salida que acredite una nave de origen autorizada. Devuelve `404` para expediciones fuera de ámbito o sin ese origen acreditado. Si la expedición está dentro del ámbito y carece de partidas elegibles, devuelve `200` con una lista vacía.

Las operaciones fallidas quedan en la cola con `scope_unavailable`, `invalid_receipt_notice`, `invalid_return_request` o `connection_unavailable`. Este último se usa cuando se revoca o pierde vigencia la conexión antes de procesar. Los avisos y solicitudes no aplican stock ni emiten documentos de transporte. La solicitud del comprador por pedido conserva su ruta y contrato propios.

El envío HTTPS de eventos, la homologación con sistemas comerciales y la activación operativa requieren las condiciones y validaciones externas del [expediente OM-005](UBIKA_OM005_INTEGRACIONES_HILO6.md).

## Segundo corte: tiendas, sincronización y transporte

- Los contratos visibles son `u10-erp-v1`, `u10-shop-v1` y `u10-carrier-v1`. Administración crea credenciales revocables por alcance. Cada tienda de laboratorio tiene un código único por titular y un conjunto de variantes propio. La ficha de conexión muestra su contrato y la fecha de conciliación. El titular puede consultar si la conexión está disponible, caducada o revocada. Administración distingue cliente inactivo, emisor sin acceso y errores de cola dentro de su ámbito.
- `GET /api/v1/receipts` y `GET /api/v1/returns` consultan entradas definitivas y devoluciones del cliente. El permiso de conexión puede autorizar cada lectura por separado. Ambos incluyen la referencia externa cuando el WMS la conoce.
- Ejecute `php artisan integrations:reconcile --connection=<id>` en el laboratorio para publicar cambios observados y corregir diferencias con la tienda simulada. Cada 15 minutos la misma orden se programa cuando el laboratorio está habilitado. El conector consulta artículos, stock, pedidos, expediciones, entradas o devoluciones en `GET /api/v1/changes?after_id=<cursor>`, según los permisos de ambos niveles. Un `deleted: true` retira el elemento de la proyección. El cursor identifica cambios observados en conciliación. Los eventos operativos firmados registran altas, cambios de tienda, expedición y acuse.
- Para e-commerce, cree una conexión de tipo tienda con `shop.manage` y `orders.write`. Enlace una variante con `PUT /api/v1/shop/variants/{sku}` y `{"item_id":1,"line_type":"unit","simulated_available":999}`. El dato `simulated_available` representa el valor de prueba del canal. La conciliación publica unidades disponibles del WMS y conserva el valor discrepante. Los mapeos de SKU son estables. El pedido entra por `POST /api/v1/shop/orders`, con `external_id`, `service_level` y `lines:[{"sku":"var-a","quantity":12}]`. Reemplazar todas las líneas con revisión creciente requiere `POST /shop/orders/{external}/changes`; una preparación o reserva existente bloquea el cambio. Anule con `POST /shop/orders/{external}/cancel`, que aplica las reglas ordinarias del WMS. Use `Idempotency-Key` y consulte la misma cola de operaciones para las tres actuaciones.
- Para transporte simulado, `POST /shipments/{dispatch}/lab-label/cancel` anula la etiqueta antes de la expedición. `POST /shipments/{dispatch}/lab-return-label` admite `return_reference` de un expediente U07 autorizado de esa expedición. Consulte el seguimiento de retorno añadiendo `return_reference` al GET de seguimiento. El simulador conserva un único resultado por expedición y sentido o expediente de retorno. La opción de fallo puede perder la primera respuesta **después** de registrar el efecto simulado. El reintento reconcilia el efecto existente. Las etiquetas son texto marcado de prueba y el simulador carece de red y cargos.
- Titular y delegado consumen el catálogo mediante los contratos PHP que autorice el portal. El comprador final utiliza una credencial independiente por pedido. [Identidad y devoluciones del comprador](UBIKA_U10_BUYER_PORTAL.md).

Las homologaciones de agencia, marketplace y ERP contable requieren sus contratos oficiales y credenciales autorizadas. Los datos contables o fiscales de un proveedor real quedan fuera del ensayo.

## Rondas incrementales recuperables · I1

1. Abra una ronda con `GET /api/v1/changes?after_id=<último_id_confirmado>&limit=50`. La respuesta fija `through_id` en el último cambio visible al iniciar. Si la ronda está vacía, el límite y `next_after_id` conservan el cursor confirmado.
2. Guarde el `through_id` de la ronda y el `after_id` que usó en esa página antes de aplicarla. Procese los cambios en orden de `id`. Deduplique por conexión e ID si la aplicación de la página puede interrumpirse.
3. Sólo después de aplicar la página, confirme su `next_after_id`. Mientras `has_more` sea `true`, úselo como `after_id` en la siguiente llamada y envíe el mismo `through_id`. Para reintentar una página, repita su `after_id`, `through_id` y `limit`.
4. Cuando `has_more` sea `false`, inicie la siguiente ronda con el último `next_after_id` confirmado y omita `through_id` para descubrir las altas posteriores.

El límite de la ronda es inclusivo. Cambios con la misma fecha se ordenan por ID, y un cambio publicado después de ese límite espera a la ronda siguiente. La recuperación de las mismas filas presupone la misma conexión, permisos y límite de página. Un límite anterior a `after_id`, ajeno a la conexión o fuera de los temas autorizados devuelve `422`. Al cambiar de conexión o concesión de temas, revise la proyección y reinicie su cursor cuando necesite acceder al histórico bajo el nuevo ámbito. Las consultas antiguas sin `through_id` siguen siendo válidas y recalculan el límite en cada llamada.

### Validación I1 · 29/12/2026 14:26 Madrid

Código funcional `add79aa46a1f70252428a63805ecb996046e08a8`. OpenAPI 1.3.0 para las rutas API v1 existentes. Las respuestas de cambios se envían como privadas y no almacenables en caché. Se conserva el control de credencial, permisos por conexión y tema, bandera de laboratorio e idempotencia de escrituras. No requiere migraciones.

El foco SQLite de `IntegrationConnectorsTest`, `IntegrationLabTest` e `IntegrationBuyerAccessTest` pasó 12 pruebas y 347 aserciones. Se acreditaron cambios de artículos y expedición con fecha empatada, paginación, reintento, siguiente ronda, límites de otra conexión del mismo o distinto cliente y recorte de permisos. Se conservó la regresión de órdenes idempotentes, tienda, simuladores y comprador. Vite compiló 100 módulos. Pint y revisión del diff conformes.

El conector de prueba por HTTP local drenó 1, 2 y 3 con límite 3. Tras publicar 5 y 6, repitió la página con 2 y 3 y obtuvo la misma respuesta. La ronda siguiente recuperó 5 y 6. El ID 4 pertenecía a otro cliente. Una petición sin credencial devolvió 401 y un límite de otra conexión devolvió 422. La primera pasada del arnés tenía un artículo ficticio sin unidades por palé. Se corrigió el dato de ensayo y la ejecución completa pasó. Traza ficticia en el recinto local MASTER-2027 I1, que quedó detenido.

**DEC-001.** Cotejar el `main` vigente, Forge y el estado de la instancia permanente. Conservar configuración, datos y worktrees de las otras entregas. Utilizar la bandera únicamente bajo el entorno de laboratorio permitido.

**DEC-002.** Primera acción, integrar `add79aa4` en la secuencia del coordinador y repetir el foco del contrato en el árbol integrado. La reversión es de código y conserva los cambios ya observados y los cursores de ID. La homologación con clientes y emisores externos sigue pendiente de sus requisitos y accesos.
