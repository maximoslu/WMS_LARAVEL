# U09 · Contrato de consulta para el portal

Administración / TRABAJO · Hilo 2 · 18/12/2026. Versión 1. Contrato entre U09 y el portal del Hilo 6. El código de consulta y las pantallas se publican en la rama U09. Hilo 6 incorporó el gate y los controladores desde el código 6571e75.

| Método en `App\Services\DailyOperations\ClientBilling` | Resultado |
| --- | --- |
| `liquidations(User $actor): array` | Meses consolidados y compartidos, con `month` (YYYY-MM), `total_cents`, `currency` y `reviewed_at`. |
| `liquidation(User $actor, string $month): array` | Un mes compartido con `rows`. Cada fila contiene `date`, `service`, `unit`, `quantity_milli` y `cents`. |
| `invoices(User $actor): array` | Documentos externos conciliados y compartidos. Cada fila contiene `public_id`, `month`, `series`, `number`, `issued_on`, `net_cents`, `tax_cents`, `total_cents`, `paid_cents`, `due_on`, `rectifies` y `currency`. |
| `invoicePdf(User $actor, string $publicId): StreamedResponse` | Descarga privada del PDF existente, acreditado y compartido. |
| `estimate(User $actor, string $date, array $items): array` | Escenario sin efectos. Cada elemento es `service_code`, `unit`, `quantity_milli` entero positivo. Devuelve `currency`, `date`, `rows`, `total_cents` y `complete`. Cada fila expone cantidad medida y facturable, precio de cuatro decimales, importe en céntimos o incidencia. Total completo nulo cuando falta una tarifa o no coincide su unidad. |

Autorización por usuario activo, rol cliente y cliente activo. El cliente se obtiene del usuario autenticado. Titular con identidad de portal. Para delegación, el usuario necesita el permiso explícito `billing`; el registro de rutas delegadas del Hilo 6 conserva ese mismo alcance. Las consultas de otra empresa o de documentos internos devuelven 404. La ausencia de permiso devuelve 403. No se exponen notas de revisión, evidencias operativas, rutas de almacenamiento ni snapshots internos. La factura conserva el identificador de su emisor externo y su PDF.

Rutas propias bajo `/mi-portal/facturacion`. Nombres `client-portal.billing.index`, `client-portal.billing.liquidation`, `client-portal.billing.pdf` y `client-portal.billing.estimate`. El estimador usa POST con sesión y CSRF. También se puede llamar al servicio desde vistas del portal. El grupo usa `EnsureClientPortalAccess` y la capacidad `client-portal.billing`. La bandera es `config('wms.client_billing_enabled')`, variable `WMS_CLIENT_BILLING_ENABLED`, deshabilitada por omisión. Las listas muestran hasta 36 liquidaciones y 100 facturas compartidas.

La moneda de la candidata es EUR. Cantidades en milésimas, precios en diezmilésimas de euro e importes en céntimos. La URL de PDF utiliza un UUID público opaco. La estimación consulta la tarifa vigente en la fecha del escenario. La revisión de un período conserva los precios históricos, con visibilidad separada de su consolidación. En U09.6 el programa externo sigue siendo el emisor fiscal. El portal refleja documentos previamente conciliados y compartidos.
