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

## Contrato de la candidata U05.2

- `GET /terminal-pda/api/tareas/{id}` entrega `step.receipt` para el albarán vinculado al aviso y la asignación vigente. Devuelve cada línea real y el resumen U05.1 por artículo. La presentación usa `Location::fullDisplayLabel()` cuando esté disponible en la base. En la base anterior usa `Location::displayLabel()` con la nave precargada. El identificador de escaneo permanece intacto.
- `POST /terminal-pda/api/tareas/{id}/comandos` usa asignación, versión, `step_id`, `operation_key` y `receipt_lines`. Cada línea indica ID, artículo cotejado, cantidad entera, lote, fechas ISO, series y estado físico. Hay que iniciar el paso, revisar todas las líneas y pulsar la confirmación explícita. El servidor resuelve el aviso, el albarán, cliente y nave desde la tarea. Impide que el terminal de Almacén autorice un exceso.
- `confirm_step` ejecuta la confirmación existente y registra la prueba U04 en una única transacción. Un 422 de `excess_reason` mantiene intacto el saldo. `review_receipt` guarda la recepción física para Administración con su propio UUID, mantiene el paso en curso y emite comprobante con `mode=receipt_review`. Administración usa Entradas para autorizar y aportar el motivo. El PDA puede recuperar posteriormente la evidencia del movimiento en el paso original.
- `GET /terminal-pda/api/tareas/{id}/comprobantes/{uuid}` recupera el resultado definitivo para el operario y ámbito correspondientes. Una respuesta incierta se resuelve consultando el UUID y, si falta el comprobante y continúa vigente la asignación, con la misma operación. La pérdida de dispositivo, usuario o ámbito reinicia los borradores visibles. El terminal conserva únicamente el reintento pendiente en el ámbito original.
- Dependencia U05.3. [Candidata HILO 4 en da48b05](https://github.com/maximoslu/WMS_LARAVEL/blob/da48b05/docs/research/UBIKA_U05_3_CUARENTENA_HILO4.md). La línea dañada segregada debe tener composición real y evidencia privada. Registrar su caso confirmado con UUID propio antes de intentar contabilizar. Un rechazo de exceso conserva ese caso pendiente. Tras la autorización, comprobar 105 recibidas, 100 admitidas y 5 retenidas, y que las retenidas quedan fuera del stock disponible. Hasta acreditar el circuito conjunto, el terminal bloquea la mercancía dañada y la activación permanece cerrada.

## 16/12/2026 · Evidencias de la candidata · HILO 2

Corte de código `631a2f077a515c7b72798dfb4f763f3acce033dc`. Node 44/44, Vite 80 módulos, Pint de PHP modificado y diff contra main conformes. MySQL sintético 8.4.13 18 pruebas y 504 aserciones, incluida la regresión de tareas operativas. La carrera MySQL observa dos transacciones esperando el bloqueo mientras la primera está abierta. El mismo UUID recupera exactamente el comprobante y otro UUID recibe conflicto. Resultado 1 prueba y 9 aserciones, un movimiento y 60 unidades.

Chrome en el terminal Laravel real con datos ficticios. A 320, 390 y 768 px no hubo desbordamiento horizontal. GS1 con FNC1 tecleado como Ctrl+] conservó `00012345600012` y `00LOTE`; Enter capturó 60 y mantuvo foco. Code 39 `*PDA-LAB-00*` cotejó la segunda parcial. El estado dañado bloqueó el botón de confirmación. Cuando el lector empezó sobre el botón enfocado, el primer carácter pasó al campo de captura y Enter dejó el paso en 0 de 1. La alternativa manual quedó disponible en un navegador sin detector nativo. Al salir desapareció el borrador visible.

Caso 100 → 60 → 45 en Chrome. El segundo albarán quedó pendiente sin desdoblar la contabilización: 105 recibidas, 60 admitidas, 0 pendientes frente al aviso y 5 de exceso. La base del navegador confirmó un único movimiento y 60 unidades de stock. En las pruebas de integración, la autorización aparte de un exceso conforme completa una sola contabilización por cada albarán. La retención de 5 por daño queda pendiente de la validación conjunta con U05.3.

La primera suite general detectó una regresión en la conciliación administrativa U04. Se restauró ese comportamiento y MySQL focalizado lo confirmó. Suite general SQLite repetida sobre el corte corregido. Resultados y primer paso se registrarán en el cierre de este informe. No se asignó ventana a HILO 2. Forge sigue en `85932531` para main `79c56da` en la última comprobación directa.

## 16/12/2026 · Relevo de candidata validada · HILO 2

Candidata de U05.2 recuperable y validada sobre `631a2f077a515c7b72798dfb4f763f3acce033dc`. SQLite general final en verde, 1.175 pruebas y 9.454 aserciones. La reconciliación administrativa U04 pasa después de corregir la regresión del primer recorrido. El foco MySQL, la carrera con procesos competidores, el build y Chrome quedan acreditados en el control anterior. Los ensayos con lector, cámara y terminal físicos quedan pendientes. Los puertos propios 18552 y 33452 quedaron cerrados. Los registros sintéticos permanecen en `storage/logs/u052-*.log` del worktree.

Main GitHub `79c56da571aa2b5fd5e75ee3613cfa5ac21a2808` coincide con [Forge 85932531](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85932531). La rama de desarrollo queda sincronizada y limpia. TRABAJO principal `39d4212` conserva seis cambios versionados y demás pendientes ajenos. El contenido exclusivamente local de CASA queda sin verificar.

HILO 1 seguirá acreditando su cambio de ubicaciones sobre la rama `eca67c2` antes de usar su primera ventana. HILO 4 ha publicado [evidencia de laboratorio en a47c06b](https://github.com/maximoslu/WMS_LARAVEL/blob/a47c06b/docs/research/UBIKA_U05_3_CUARENTENA_HILO4.md) para el circuito U05.3, cuya acreditación compartida y despliegue siguen pendientes. Falta integrar ese adaptador y acreditar conjuntamente exceso, retención y disponibilidad. HILO 2 no adquirió ventana. La recepción guiada y los pilotos permanecen desactivados en producción. U05.2 continúa abierta. Avance acreditado 27/91 (29,67 %).

### Prompt de continuación

DEC-001. Identifica CASA o TRABAJO y el origen del worktree. Lee el expediente y los informes de HILO 1 y HILO 4. Actualiza referencias, compara GitHub con Forge y preserva los trabajos ajenos. Recupera `codex/ubika-u05-2-hilo2` desde el último commit de relevo.

DEC-002. Lee el contrato y las pruebas de este informe. Publica el punto de reanudación, los avances significativos y sus pruebas en esta rama, SESSION_LOG.md, memoria y expediente. Conserva los resultados acreditados. Si se interrumpe el trabajo, deja la candidata recuperable y registra los pendientes exactos.

DEC-003. HILO 2, GPT-6.2 Sol extra alto si está disponible. Primera acción exacta cuando U05.3 y el relevo de HILO 1 estén acreditados: consumir el adaptador de cuarentena sobre la base común, dividir la segunda recepción en líneas reales de 40 y 5 unidades, registrar la evidencia de la línea segregada y validar el caso 100 → 60 → 45 con exceso y pérdida de respuesta. Tras autorización debe haber 105 recibidas, 100 admitidas y 5 retenidas fuera de disponibilidad. Validar de nuevo el SHA integrado y respetar la ventana exclusiva. Mantener pilotos inactivos y no iniciar otra entrega.

## 16/12/2026 · Integración sobre cuarentena desplegada · HILO 2

Reentrada tras el cierre de HILO 4. Main `516281708ee074986234ebc8ee005353a220a303` y [Forge 85936771](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85936771), Desplegado, cotejados directamente. Las ventanas de HILO 1 y HILO 4 quedaron liberadas en el expediente. Base integrada y publicada en `751acc9`. TRABAJO principal `39d4212`; cambios ajenos preservados. CASA sin verificación directa. Avance formal 28/91.

U05.2 usa `Location::fullDisplayLabel()` con la nave precargada. En la PDA, `POST /terminal-pda/api/tareas/{id}/danos` guarda evidencia privada de una línea segregada mediante `ReceiptQuarantine::record`. Verifica sesión, asignación, versión, cliente, nave y paso físico. El registro tiene UUID propio, se confirma antes de intentar contabilizar y deja el caso pendiente. La línea queda con su composición registrada y la confirmación existente U05.3 crea la partida bloqueada. En un 422 de exceso, Administración sigue autorizando desde Entradas. La recuperación de ese caso usa el mismo UUID o el estado de la línea en el terminal. La condición registrada de daño es obligatoria para confirmar esa línea. Contabilizar o autorizar el exceso conserva la retención.

Código candidato `cff24e981a0877b19191ce1bd4243b1dc9ecd6fa`. SQLite focal 21/643, MySQL focal 21/643, carrera MySQL 1/9 y Node 44. En Chrome, tras registrar la evidencia de 5 unidades en un segundo albarán de 45, quedaron pendientes de retención sin incrementar el stock. El flujo guardó 105 recibidas, 60 admitidas y exceso de 5 a la espera de autorización. Se corrigió el filtro de repetición al cambiar de línea, para que dos líneas del mismo artículo puedan escanearse de forma consecutiva. Pendientes del control: confirmar la lectura corregida en Chrome, completar SQLite general, cotejar el saldo posterior a la autorización y validar la ventana propia. Mantener `WMS_PDA_GUIDED_RECEIPTS` desactivada en producción.

## 16/12/2026 10:51 Madrid · Cierre técnico y verificación productiva

Administración / TRABAJO. U05.2 desplegada técnicamente. GitHub main y release activo `5f85a0ad1ca80e5fb593cde2ab474a3879406e50`. [Forge 85939083](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85939083) acreditado como desplegado. El [control de solo lectura 15539791](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15539791) registró el SHA exacto, la ruta `pda.tasks.damage` y `PDA_GUIADA=INACTIVA`. Salud, login y terminal PDA respondieron 200. Sesión, cola y detalle PDA sin sesión respondieron 401. El módulo JS servido coincidió byte a byte con Vite. Cero abonos, recepciones y cambios de saldo productivo durante la verificación. Pilotos inactivos.

SQLite general sobre el código final: 1.180 pruebas, 9.622 aserciones. Focos SQLite y MySQL 8.4.13: 21 pruebas y 643 aserciones por motor. Carrera MySQL con espera de bloqueos: 1 prueba y 9 aserciones. Node 44, Pint y diff conformes. Vite 80 módulos. En Chrome se enviaron evidencia privada sintética y dos lecturas del mismo Code 39 en líneas distintas. Enter se mantuvo como captura, independiente de confirmar. Se cubrieron GS1, ceros iniciales, FNC1, lote, fechas, recuperación por UUID, ámbito y propuestas revisadas. Quedan pendientes los ensayos con hardware físico.

Caso ficticio. Tras recibir 60, el segundo albarán registró otras 45, cinco con evidencia en una línea segregada. Antes de autorización: 105 recibidas, 60 admitidas, 5 de exceso y 5 pendientes de retención. Después: 105 recibidas, 100 admitidas y 5 retenidas, con 100 unidades disponibles. La autorización se ejerció por el servicio real de Entradas en el laboratorio. El PDA recuperó el comprobante existente; tres líneas produjeron tres movimientos y el cotejo posterior conservó ese mismo recuento. El flujo conserva la autorización de liberación de U05.3.

DEC-001. TRABAJO principal `C:/DEV/WMS_LARAVEL_PORTATIL` sigue en `39d4212`; sus seis cambios versionados y demás pendientes ajenos se preservaron. CASA queda sin verificar. Todo el código propio está publicado. Laboratorios 18552 y 33452 detenidos. DEC-002. HILO 2 tomó la ventana a las 10:47 y la liberó a las 10:51 en el expediente compartido. El cierre documental queda en la rama `codex/ubika-u05-2-hilo2`. Avance acreditado 29/91 (31,87 %), U05 3/5. DEC-003. GPT-6.2 Sol, extra alto. Primera acción CASA: verificar el mismo SHA y release preservando sus pendientes. Ensayar lector, PDA y cámara reales solo con encargo autorizado de validación operativa. La activación productiva permanece pendiente de autorización separada.
