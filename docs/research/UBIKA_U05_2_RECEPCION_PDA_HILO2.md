# U05.2 · Preparación de recepción PDA

## 16/12/2026 · 09:08 Madrid · Inicio de preparación U05.2 · HILO 2

Administración / TRABAJO. GPT-6.2 Sol, alto, perfil del hilo. DEC-001 cotejado. Repositorio maximoslu/WMS_LARAVEL, principal C:/DEV/WMS_LARAVEL_PORTATIL en 39d4212 con seis cambios versionados y demás pendientes ajenos preservados. CASA sin acceso. Candidata aislada codex/ubika-u05-2-hilo2 desde 7414d1d65e6204fd0f047ea504fe94ecaa75583c. GitHub main y Forge 85923777 Desplegado cotejados directamente. Avance acreditado 26/91, U04 6/6. Node 22.20.0. Laboratorio previsto en loopback 18552, con datos ficticios. U05.1 pertenece a HILO 1 y su contrato aún no consta publicado.

> DEC-001. Identifica equipo y área, comprueba el worktree, GitHub y Forge, y conserva cambios ajenos. Coteja el último informe de HILO 1.
>
> DEC-002. Publica el punto inicial y los avances significativos en la rama propia, preferiblemente cada diez minutos efectivos y antes de pruebas prolongadas. Actualiza informe, sesión, memoria y expediente compartido. Reserva margen para el relevo.
>
> DEC-003. GPT-6.2 Sol, alto. Primera acción exacta: crear captura, revisión y confirmación de laboratorio sobre el contrato PDA U04. Reusar GS1 y recuperación por UUID. Mantener el contrato U05.1 y el circuito U05.3 como dependencias. Publicar solo en la rama de preparación.


## 16/12/2026 · Preparación funcional y contrato previo U05.1

Componentes en resources/js/receipt-pda, demostración independiente en tests/Support/receipt-pda-demo y pruebas Node. El terminal de laboratorio hereda estilos PDA y reutiliza bindScanInput, createPdaScanAdapter, decodeBarcode y mayHaveCommitted. Captura y revisión editan el borrador. Una confirmación explícita puede llamar al adaptador ficticio una sola vez. El UUID se registra antes del envío y una consulta o reenvío conserva exactamente ámbito, línea y datos. Un cliente, nave, operario o dispositivo distinto queda bloqueado. Fechas de etiqueta GS1 se muestran en AAMMDD y se introducen como fechas confirmadas por el operario, conservando las reglas definitivas de interpretación para el servidor. El resumen de recepción muestra admitido separado de recibido.

HILO 1 publicó el contrato previo de U05.1 en 24db86b. Este documento orienta el futuro adaptador; la entrega U05.1 sigue pendiente de acreditación. No hay rutas, controladores, modelos, migraciones ni servicios de inventario añadidos a la preparación. El servidor de demostración atiende solo recursos permitidos en 127.0.0.1:18552, sin base de datos ni API.

### Contrato de integración esperado

| Frontera | Fuente y adaptación requerida |
| --- | --- |
| Tarea y ámbito | El terminal U04 suministra sesión vigente, cliente, nave, operario, dispositivo y toma exclusiva. Adaptar los identificadores del contexto a valores opacos de texto. La línea y los identificadores permitidos proceden de una vista autorizada. Mantener `pda:scan` con `detail.raw` y un único consumidor de Enter en el campo. |
| Aviso y línea esperada | Usar `InboundNotices::findFor` y `summary` con el ámbito del operador según 24db86b. Relacionar por `item_id`. Adaptar `expected_units`, `received_units`, `pending_units`, `admitted_units` y `excess_units`. Mostrar solo valores autorizados disponibles. No convertir lo recibido pendiente de revisión en stock admitido. |
| Borrador | `mountReceiptStep` recibe contexto y línea para presentación. Los datos se revisan localmente, incluyendo lote, fechas, cantidad y series por unidad. Los requisitos provienen del artículo y las reglas vigentes. El exceso con pendiente conocido requiere la autorización de Administración del contrato previo. El servidor conserva la decisión sobre exceso, fechas, lote y existencias. |
| Recuperación | `createReceiptFlow` recibe un almacén de pendientes y un adaptador de confirmación y consulta. Sus nombres y objeto son internos de UI, no una API U05.1. La integración usa el UUID, la versión, el ámbito y el comprobante autenticado de U04. Reutiliza el registro de pendientes y evita un segundo flujo de reintento. El adaptador solo devuelve un recibo tras cotejar el comando original y el mismo paso. |
| Importación y stock | Usar la revisión de Entradas existente. `GoodsReceiptController::applyAi` aplica una propuesta revisada a la entrada y deja su confirmación al circuito existente. Excel/importaciones alimentan esa misma revisión. Tomar la condición de revisión del servidor. `GoodsReceiptConfirmationService` y `GoodsReceiptStockApplicationService` siguen siendo autoridades del stock. |
| Activación | U05.1 requiere cierre acreditado e integración de su vista, permisos y datos esperados. U05.3 debe acordar el tratamiento de daños, evidencia y la separación de admitidos y retenidos. La activación real queda condicionada a ambas dependencias. |

Primera acción exacta. Pasar Node focalizado y recorrer la demostración en Chrome a 320, 390 y 768 px. Verificar Enter, foco, pérdida de respuesta, ámbito y cantidades. Guardar capturas reproducibles. Avance acreditado 26/91.
