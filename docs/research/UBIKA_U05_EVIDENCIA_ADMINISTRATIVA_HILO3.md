# U05 · Evidencia administrativa para Dirección

## Control inicial · 16/12/2026 16:43 Madrid

Administración · TRABAJO · HILO 3. Worktree documental desde `C:\DEV\WMS_LARAVEL_PORTATIL\.git`, rama `codex/ubika-u05-evidencia-hilo3` sobre el SHA conjunto `5d4d95ae227f8bdb8b5c1d61ded541c6cf55e59c`, publicado por HILO 2. Referencia administrativa `83328ed`, relevo `5102d43`. GitHub main `5f85a0a` y último Forge `85939083` cotejados directamente. El principal sigue en `39d4212` con cambios ajenos preservados. CASA sin verificación local. Avance formal 29/91.

DEC-001. Coteja equipo, worktree, Git, GitHub y Forge y preserva los trabajos ajenos. DEC-002. Publica el punto de control y las evidencias en la rama documental. DEC-003. Reserva recursos para el informe. GPT-6.2 Sol medio. Primera acción: construir y probar el árbol conjunto en laboratorio sintético y capturar la ficha, impresión, elegibilidad, revisión manual y PDA real. Quedan fuera del alcance los cambios de aplicación, integración y despliegue.


## Hoja ejecutiva para Dirección

| Estado | Evidencia y decisión |
| --- | --- |
| DESPLEGADO | U05.2 y U05.3 en GitHub main `5f85a0ad1ca80e5fb593cde2ab474a3879406e50` y Forge `85939083` (Deployed). Cotejo directo en solo lectura. Avance formal 29/91. |
| VALIDADO EN LABORATORIO | U05.4 administrativa y compatibilidad con la PDA integrada sobre `5d4d95ae227f8bdb8b5c1d61ded541c6cf55e59c`. Ficha, impresión, elegibilidad, revisión manual y traslado sintético confirmado. |
| PENDIENTE DE ALMACÉN | Acreditar capacidad, unidades, dimensiones, peso, volumen, familias y restricciones aplicables. Conciliar ocupación física y compartida. Validar etiquetas, PDA, lector y cámara reales. Acordar reposición del origen protegido, retirada del perímetro y actuación con pérdida de cobertura. [Matriz de Almacén](UBIKA_U05_4_MATRIZ_ALMACEN.md). |
| PENDIENTE DE AUTORIZACIÓN | Dirección aprueba el SHA definitivo y la ventana de una release administrativa inactiva. Administración firma permisos, auditoría y fichas. Almacén firma mediciones y procedimiento físico antes de una eventual activación, que requiere autorización independiente. |

## Capturas reales en Chrome

Las seis capturas proceden de Chrome sobre la aplicación del SHA conjunto, servida localmente en `127.0.0.1:8955` con MySQL 8.4.13 aislado y 93 migraciones. Los nombres de nave y calle son ejemplos del fixture, al igual que el cliente, operario, matrícula, series, familias y valores físicos. La PDA se probó en Chrome de escritorio introduciendo los códigos por teclado.

| Captura | Criterio observable |
| --- | --- |
| [01 · Ficha de ubicación](evidencias/u05-conjunto-hilo3/01-ficha.jpg) | Etiqueta completa «Nicaragua 8 - Calle 9», acreditación y «Activación operativa inactiva». |
| [02 · Ficha imprimible](evidencias/u05-conjunto-hilo3/02-impresion.jpg) | «Nicaragua 8 - Calle 8». Medidas desconocidas en blanco en la vista imprimible. |
| [03 · Elegibilidad y motivo](evidencias/u05-conjunto-hilo3/03-elegibilidad.jpg) | La simulación presenta «Ubicación elegible» y explica ámbito, uso, familia y límites acreditados. |
| [04 · PDA, destino instruido](evidencias/u05-conjunto-hilo3/04-pda-destino.jpg) | Instrucción vigente «Nicaragua 8 - Calle 7», matrícula y series de ensayo, código de destino y confirmación explícita. |
| [05 · PDA, paso confirmado](evidencias/u05-conjunto-hilo3/05-pda-confirmacion.jpg) | «Instrucciones completadas», un paso confirmado de uno. El cierre de tarea sigue como acción separada. |
| [06 · Revisión manual](evidencias/u05-conjunto-hilo3/06-revision-manual.jpg) | «Falta acreditar la capacidad de la ubicación». El dato ausente deriva a revisión manual. |

## Validación técnica

- **HILO 3, ejecución propia.** SQLite focalizado, 42 pruebas y 308 aserciones. Clases `LocationCapacitySettingsTest`, `LocationEligibilityTest`, `LocationReceiptCompatibilityTest`, `FullLocationPresentationTest`, `StockPutawayTest` y `StockPutawayQuarantineTest`. Se utilizó `tests/Support/bootstrap-u041-additive.php`. El foco ejercita alcance administrativo por cliente y nave, registro de auditoría, ocupación compartida sin exponer partidas ajenas y ausencia de efectos de impresión y simulación en stock, movimientos y reservas. Vite compiló 80 módulos.
- **HILO 3, Chrome y cotejo MySQL propio.** La PDA confirmó el destino de ensayo. El saldo quedó en cuatro unidades distribuidas en dos partidas, con dos RECEIPT, un TRANSFER de delta cero enlazado a la única instrucción confirmada y cero reservas comerciales. Al intentar preparar la ficha del destino protegido, el trigger bloqueó la escritura con `WMS_PILOT_LOCATION_PROTECTED`. La demostración administrativa empleó otra calle del mismo laboratorio. Acreditar antes de proteger el perímetro. Pendiente el lector y la cámara físicos.
- **Evidencia reutilizada de HILO 2.** Suite Laravel SQLite 1.229 pruebas y 9.978 aserciones, foco 66 pruebas y 899 aserciones por motor, carrera MySQL 1 prueba y 8 aserciones y migraciones limpias y aditivas con 23 triggers MySQL. Entre su árbol funcional probado `d31af01eded71cb5fcdb681e80f72b4d9b9d32f2` y el SHA conjunto solo cambian este expediente integrador, SESSION_LOG y memoria. El diff de `83328ed` al SHA conjunto no modifica la ficha de capacidad, la simulación ni sus pruebas focales. [Evidencia de HILO 2](UBIKA_U05_INTEGRACION_HILO2.md).

## Preparación de la release inactiva

1. Dirección debe aprobar expresamente el SHA a desplegar. El SHA técnico revisado es `5d4d95ae227f8bdb8b5c1d61ded541c6cf55e59c`. Esta rama documental aporta las evidencias. HILO 2 conserva la integración y cotejará SHA y base vigentes antes de la ventana.
2. En la ventana, preservar SHA anterior, copia de base de datos restaurable y permisos DDL para los triggers. Revisar `migrate:status` y ensayar la actualización contra copia sintética. Desde el main de referencia la candidata aporta `2026_12_16_100000_create_location_capacity_settings`, `2026_12_16_110000_create_stock_putaways` y `2026_12_16_153700_protect_pilot_locations`.
3. Exigir perímetro piloto vacío, ausencia de instrucciones y permiso de escritura, `WMS_PDA_GUIDED_RECEIPTS=false` y `WMS_PUTAWAY_LABORATORY=false`. El traslado guiado solo habilita su UI y circuito en `local` o `testing` con configuración de laboratorio. En el SHA revisado la acreditación administrativa no activa el circuito de traslado.
4. Verificar SHA activo, Forge, salud, rutas autorizadas y alcance de cuenta, impresión y estado visible «Activación operativa inactiva» por lecturas autorizadas. Verificar ausencia de filas de piloto o intenciones en el entorno destino. Las comprobaciones que requieran escrituras se hacen en laboratorio.
5. Abortar ante SHA distinto, migración o trigger fallido, perímetro no vacío, aparición de controles operativos, fallo de salud o fuga de ámbito. Conservar evidencia, volver al release previo y comprobar salud, cola y scheduler según el procedimiento Forge. Mantener el esquema aditivo si el release previo lo admite. La retirada de esquema o restauración de base requiere revisión expresa del impacto sobre acreditaciones o escrituras posteriores.

## Relevo

Candidata administrativa `83328ed4231c58823f475225624b1816aeaa1ec9`, lista de aceptación previa `5102d43503f03911b7b97a4b958a1307bbafdc2c`. El checkout principal de TRABAJO estaba en `39d4212`, 143 commits por detrás de GitHub main y con seis modificaciones versionadas y archivos sin seguimiento ajenos. El checkout CASA no estaba accesible. Verificar allí estado, remoto y divergencias por DEC-001 antes de validar la ficha y las mediciones. HILO 2 debe tomar este índice como aceptación de laboratorio para el SHA conjunto. [Forge de referencia](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85939083).
