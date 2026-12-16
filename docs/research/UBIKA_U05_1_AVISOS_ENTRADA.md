# U05.1 · Avisos previos de entrada

## Contrato de integración para HILO 2

- Booking sigue siendo la cita existente. Sus campos client_id y warehouse_id delimitan la relación. Solo se admite una cita de entrada o mixta del mismo ámbito, si se conoce. El aviso admite proveedor opcional según el maestro existente.
- App\Models\InboundNotice identifica un aviso mediante id, client_id y warehouse_id. Tablas inbound_notices e inbound_notice_lines. Las líneas se identifican por item_id del catálogo del cliente y expected_units en unidades enteras. Hay una línea esperada por artículo. GoodsReceipt recibe inbound_notice_id opcional. Un aviso reúne varios albaranes y cada albarán pertenece como máximo a un aviso. Las líneas reales conservan GoodsReceiptLine::item_id y quantity_units. Históricos y entradas sin aviso conservan su circuito.
- App\Services\GoodsReceipts\InboundNotices expone findFor(User $actor, int $clientId, int $warehouseId, int $noticeId): InboundNotice, summary(InboundNotice $notice): Collection y link(User $actor, InboundNotice $notice, GoodsReceipt $receipt): GoodsReceipt. Usar findFor antes de leer en un contexto PDA. El futuro adaptador debe aportar el ámbito establecido por su sesión, además de la identidad del operador. El servicio verifica el rol y la habilitación cliente/nave existente. La vinculación es explícita e idempotente para el mismo par. U05.1 usa rutas web de Administración /avisos-entrada, /avisos-entrada/{inboundNotice} y /avisos-entrada/{inboundNotice}/entradas. Este contrato se consume en servidor.
- summary devuelve por artículo item_id, expected_units, received_units, pending_units, excess_units y admitted_units. Recibido contabiliza albaranes pendientes de revisión y confirmados. Borradores y cancelaciones quedan fuera. Admitido refleja stock aplicado por el circuito existente. Un artículo sin línea esperada cuenta como exceso. Un exceso nuevo requiere autorización expresa de Administración dentro del ámbito y motivo antes de aplicar stock. La confirmación conserva GoodsReceiptConfirmationService y GoodsReceiptStockApplicationService como autoridades del inventario.
- Identidad externa de aviso opcional y única por cliente, origen e identificador fiable. Repetir el mismo contenido recupera el aviso. La reutilización con contenido distinto produce un conflicto. Las referencias de albarán, booking y textos libres no actúan como claves externas por sí solos. El token existente de GoodsReceipt sigue identificando el alta de un albarán.

## 16/12/2026 09:09 Madrid · Control 1 · Contrato previo a código

Administración / TRABAJO. DEC-001 cotejado. Base GitHub 7414d1d y Forge comunicado 85923777, acreditado por HILO 3. La consulta directa redirigió a inicio de sesión. Cierre U04 26/91 y ventana liberada. Principal 39d4212 con seis cambios versionados y demás pendientes preservados. CASA sin acceso. Worktree nuevo codex/ubika-u05-1-hilo1. Revisados Booking, GoodsReceipt, GoodsReceiptLine, servicios de inventario y f03efab.

## 16/12/2026 09:23 Madrid · Control 2 · Candidata funcional

U05.1 implementada en la rama propia. Vincular un borrador registra la llegada y lo deja pendiente de revisión. Stock se aplica por el circuito existente y el exceso requiere autorización de Administración con motivo. SQLite focalizado 3/84, dos carreras MySQL 2/15, build Vite 78. El caso 100/60/45 y control de cliente y nave funcionan con datos ficticios. El laboratorio propio usa 33328. Suite general, regresiones MySQL, actualización sobre históricos, revisión del diff y cotejo final de Forge en curso.

## 16/12/2026 09:28 Madrid · Control 3 · Reintentos y actualización

U05.1: actualización MySQL desde el esquema previo con albarán histórico de 15 unidades, enlace nulo y saldo conservados. Chrome verificó 100 previstas, 105 recibidas, 0 pendientes, 5 de exceso y 60 admitidas antes de la autorización, junto a albaranes, tamaño 390 px y edición de filas. La prueba MySQL de booking esperaba BK-000001 en un esquema reutilizado que ya había avanzado la secuencia. Se repite en esquema aislado. El reintento externo recupera el aviso aunque cambie la cita. La lectura actual bajo bloqueo conserva unicidad concurrente, con 2 pruebas/19 aserciones. Se volverán a contrastar las suites en el SHA actualizado.

## Control 4 · 16/12/2026 09:43 Madrid · Cierre productivo U05.1

Administración / TRABAJO. Candidata 79c56da571aa2b5fd5e75ee3613cfa5ac21a2808 integrada en main desde 7414d1d y desplegada como 85932531. U04 mantiene 6/6 y el avance acreditado pasa a 27/91 (29,67 %). Ventana HILO 1 liberada tras la comprobación productiva. [GitHub](https://github.com/maximoslu/WMS_LARAVEL/commit/79c56da571aa2b5fd5e75ee3613cfa5ac21a2808) · [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85932531).

### Resultado y evidencias

- Avisos por cliente y nave, con proveedor y booking opcionales y varios albaranes por aviso. Líneas esperadas por artículo, consulta de parciales, pendientes, exceso y admitido. Las referencias externas fiables se cotejan por cliente y origen con unicidad en MySQL. Un reintento recupera el aviso aunque cambie la cita. Las altas, cambios, vínculos y autorizaciones quedan auditados.
- Caso ficticio de 100 unidades con albaranes de 60 y 45. La pantalla mostró 105 recibidas, 0 pendientes y 5 de exceso. Hubo 60 admitidas antes de que Administración autorizase el exceso con motivo. Tras autorizar, 105 admitidas y dos movimientos, uno por albarán. Repetir el envío conservó las cifras. Las entradas históricas conservaron su relación opcional y sus saldos.
- Producción en lectura. Forge registró 2026_12_16_090000_create_inbound_notices como DONE. /up, /login y /terminal-pda devolvieron 200. Las rutas de avisos y la sesión PDA devolvieron 401 sin sesión. El JavaScript de aplicación servido coincide por SHA-256 con el build. Pilotos y recepción guiada siguen desactivados. La prueba de recepción se ejecutó en laboratorio.
- SQLite general 1.173 pruebas y 9.363 aserciones y focalizadas 6 pruebas y 288 aserciones. MySQL 311 pruebas y 2.339 aserciones y casos de navegación y avisos del commit productivo 6 pruebas y 288 aserciones. Dos carreras independientes, 19 aserciones. Se comprobó tanto la competencia por la cantidad pendiente como la identidad externa concurrente. La primera regresión de MySQL en un esquema reutilizado encontró un booking cuyo contador ya había avanzado. La repetición en el laboratorio aislado pasó.
- Vite 78 módulos, Pint y diff comprobados. Chrome verificó la navegación en Entradas, albaranes, filas editables y 390 px. La migración aditiva en MySQL conservó una entrada previa de 15 unidades, la clave de aviso nula y el saldo. Captura en conversaciones/evidencias_u051_hilo1/estado-parcial-exceso.png.

### Relevo

TRABAJO principal C:/DEV/WMS_LARAVEL_PORTATIL en 39d4212, seis cambios versionados y demás pendientes ajenos preservados. Worktree aislado C:/Users/jorge/.codex/worktrees/ubika-u05-1-hilo1/WMS_LARAVEL. Candidata y registro publicados en codex/ubika-u05-1-hilo1. Laboratorio propio 127.0.0.1:33328 y servidor visual 127.0.0.6:8958 detenidos. CASA D:/dev/WMS_LARAVEL sin acceso desde TRABAJO. Contrato publicado antes de programar en 24db86b y actualizado con el registro del borrador como llegada pendiente de revisión.

> DEC-001. En CASA o TRABAJO, identifica el checkout y el área, haz fetch preservando los pendientes y coteja main 79c56da con Forge 85932531. Lee el expediente y el contrato U05.1.
>
> DEC-002. HILO 2 puede consumir el contrato publicado dentro de su encargo y comprobar su candidata en un laboratorio aislado. Registra controles y el relevo. El aviso y la confirmación existente conservan la separación entre llegada y admisión de stock.
>
> DEC-003. La intervención HILO 1 concluye en U05.1. Mantén la recepción guiada y los pilotos desactivados.
