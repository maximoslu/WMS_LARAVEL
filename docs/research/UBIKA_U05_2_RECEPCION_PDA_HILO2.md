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


## 16/12/2026 · Cierre de la preparación independiente · HILO 2

Administración / TRABAJO. Preparación funcional publicada. El avance acreditado permanece en 26/91 (28,57 %) y U05 conserva 0/5. La base cotejada es GitHub main 7414d1d65e6204fd0f047ea504fe94ecaa75583c y [Forge 85923777](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85923777), Desplegado. Worktree C:/Users/jorge/.codex/worktrees/ubika-u05-2-hilo2/WMS_LARAVEL. Principal TRABAJO 39d4212 con seis cambios versionados y demás pendientes ajenos preservados. CASA sin verificación local.

**Node 43/43.** Once pruebas propias y 32 del contrato PDA existente. Cobertura de Code 39, GS1 con ceros y ASCII 29, lote, fechas requeridas, series por unidad, duplicados, exceso, propuesta sin revisar, toma, confirmación explícita, UUID ante pérdida antes y después del registro ficticio y aislamiento por cliente, nave, operario y dispositivo. Solo Node y navegador en esta fase. Suite general, MySQL y build corresponden a la candidata futura integrada.

**Chrome.** 320, 390 y 768 px sin desbordamiento horizontal. A 320 px la revisión con campos vacíos enfocó el código de artículo y mostró cuatro errores. A 390 px Enter en lectura GS1 conservó GTIN 00012345600012, lote 00LOTE y cantidad 30, el foco siguió en el lector, la repetición rápida se omitió y el resumen mantuvo 40 recibidas hasta la acción explícita. El fallo posterior al registro dejó respuesta pendiente y UUID recuperable. Tras cambiar de dispositivo o caducar la sesión, la vista ocultó datos y acciones, y limpió el borrador visible. A 768 px, tras recargar y consultar el comprobante desde el dispositivo original, hubo 70 recibidas, 30 pendientes y 55 admitidas en el simulador, sin repetir la parcial. Exceso sin autorización y propuesta sin revisar dejaron la confirmación deshabilitada.

| Evidencia | Captura |
| --- | --- |
| Validación y foco a 320 px | [01-revision-320.jpg](evidencias/u052-pda/01-revision-320.jpg) |
| Respuesta pendiente a 390 px | [02-respuesta-pendiente-390.jpg](evidencias/u052-pda/02-respuesta-pendiente-390.jpg) |
| Parcial recuperada a 768 px | [03-parcial-recuperado-768.jpg](evidencias/u052-pda/03-parcial-recuperado-768.jpg) |

Reproducción desde el worktree de HILO 2.

```powershell
node --test tests/Unit/js/*.test.js
node tests/Support/receipt-pda-demo/server.mjs 18552
```

Abrir http://127.0.0.1:18552/. Una etiqueta reproducible es `(01)00012345600012(10)00LOTE(30)30(17)271231`. Introducir caducidad 2027-12-31, pulsar «Revisar datos», simular pérdida de la próxima respuesta, confirmar y consultar el comprobante. Los recursos fuera de la lista permitida devuelven 404. El laboratorio se detuvo. Lectores, teclado y respuestas usados en la validación fueron simulados.

**Dependencias.** Contrato previo [U05.1 en 24db86b](https://github.com/maximoslu/WMS_LARAVEL/blob/24db86b9b74191c1b697fbb41c30f717a9da4b33/docs/research/UBIKA_U05_1_AVISOS_ENTRADA.md) cotejado. HILO 1 conserva la implementación y su acreditación. La confirmación real, las decisiones de daño, la evidencia y la separación de admitidos y retenidos quedan condicionadas al circuito U05.3. La rama publica preparación aislada y capturas. U05.2 permanece abierta.

> DEC-001. Identifica equipo y área, comprueba los trabajos ajenos, haz fetch y coteja main con Forge. Lee U05.1, U05.3, el contrato de U04 y este registro en codex/ubika-u05-2-hilo2. Conserva la preparación publicada.
>
> DEC-002. Publica el punto inicial y tras avances significativos, preferiblemente cada diez minutos de trabajo efectivo y antes de suites o integración. Actualiza informe, sesión, memoria y expediente compartido. Registra pruebas, pendientes y primera acción.
>
> DEC-003. Perfil HILO 2 GPT-6.2 Sol, alto. Primera acción exacta cuando exista autorización: cotejar el contrato acreditado de U05.1 con la interfaz y mapear su resumen en un adaptador aislado. Confirmación real tras acordar U05.3, permisos, pruebas y aceptación de laboratorio integrado.

## 16/12/2026 · Integración en laboratorio · HILO 2

DEC-001. Administración / TRABAJO. Worktree existente `C:/Users/jorge/.codex/worktrees/ubika-u05-2-hilo2/WMS_LARAVEL`, rama `codex/ubika-u05-2-hilo2`. Preparación recuperada en `1886121b7e649c6d011016898e0cdbe8bc3d2296`. Base local integrada y publicada en `a2512e0283b3334eac8bc00bd64b6f72286c2d51`. GitHub main y [Forge 85932531](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85932531) cotejados directamente en `79c56da571aa2b5fd5e75ee3613cfa5ac21a2808`. El checkout principal TRABAJO sigue en `39d4212` con pendientes ajenos preservados. CASA queda sin acceso directo.

El terminal reutiliza el lector PDA y el UUID U04, toma exclusiva y autorización del aviso U05.1. El paso físico iniciado exige un cotejo explícito para cada línea real del albarán. Un único comando confirma mediante GoodsReceiptConfirmationService y enlaza su movimiento con el paso. La acción `review_receipt` conserva cantidades revisadas en pendiente de revisión sin contabilizar, para que Administración autorice el exceso en el circuito U05.1. El terminal opera con usuarios de Almacén. Se bloquean propuestas sin revisar, documentos con incidencias y mercancía declarada dañada. Para cambios de cantidad con composición explícita de palés y picos, almacén tramita el cambio en Entradas. `WMS_PDA_GUIDED_RECEIPTS` queda desactivada por defecto.

Dependencias. U05.1 acreditada con su contrato en `48fce85`. HILO 4 ha publicado [el contrato previo de cuarentena](https://github.com/maximoslu/WMS_LARAVEL/blob/5b090294087cbdc61c7bcfee6c94c8e6a3beba48/docs/research/UBIKA_U05_3_CUARENTENA_HILO4.md) en `5b09029`. Su circuito básico sigue en ejecución. HILO 1 publicó [ubicaciones completas](https://github.com/maximoslu/WMS_LARAVEL/blob/7da0413/docs/research/WMS_UBICACIONES_COMPLETAS_HILO1.md) en `7da0413`. La base usa la presentación existente de Location y mantiene el código de escaneo. Reutilizar fullDisplayLabel cuando llegue a la base acreditada.

DEC-002/003. Perfil efectivo GPT-6.2 Sol, extra alto. Primera acción exacta desde este control: ejecutar GuidedPdaReceiptTest y las pruebas propias de PDA en las bases sintéticas. SQLite y MySQL sobre el mismo corte, MySQL HILO 2 en 127.0.0.1:33452. Conservar evidencia antes de cualquier solicitud de ventana. Avance formal 27/91.
