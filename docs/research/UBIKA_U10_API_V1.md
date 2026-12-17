# U10 · API y conectores de laboratorio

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
- Las consultas de colección ordenan por ID. Use `next_after_id` como `after_id` para recorrer la colección. Para detectar cambios, consuma los eventos. Las transiciones de albarán y las altas por API generan eventos en la misma transacción; el alta genera el evento en su conexión de origen. El campo `delivered_at` procede del acuse del manifiesto. El acuse, por sí mismo, no emite un evento de integración en esta entrega.
- `GET /api/v1/lab-events` contiene las operaciones de evento, incluso pendientes. Guarde los ID de las pendientes y vuelva a consultarlos antes de dar por recibido el intervalo. Una entrega aceptada incluye el cuerpo exacto y los encabezados `X-WMS-Event-Id`, `X-WMS-Timestamp` y `X-WMS-Signature`. Verifique `sha256=` seguido de HMAC-SHA256 de `timestamp + "." + body` con la clave indicada al crear la conexión, compruebe la ventana de 300 segundos y deduplique por ID de evento. El receptor de laboratorio corre dentro del proceso, sin URL configurable ni peticiones de red a terceros.
- La opción **Simular un fallo en el primer intento** genera `connector_timeout` en un evento o una etiqueta. El trabajador espera 30 y 120 segundos entre intentos automáticos según corresponda. En un fallo temporal agotado, Administración puede devolver la operación una vez a la cola. Las peticiones invalidadas por reglas de negocio deben corregirse y enviarse como una nueva operación.
- El laboratorio registra el estado, el número de intentos y la causa por operación. La consulta de existencias es una lectura de los lotes oficiales y aplica la disponibilidad actual. La cifra registrada incluye stock oficial físicamente presente; no equivale al saldo contable de excepciones de déficit.

## Entregas posteriores

Quedan abiertos el alta de entradas y devoluciones por API, los conectores con especificaciones autorizadas de agencias, ERP y comercios concretos, el catálogo externo de estados, el envío HTTP real de eventos, y la conciliación de cancelaciones, devoluciones y respuestas inciertas de un proveedor. La activación operativa requiere una decisión aparte.
