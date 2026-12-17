# U05 · Aceptación integral de entrada de mercancías

17/12/2026 · Administración · TRABAJO · Hilo 4 · GPT-6.2 Sol, razonamiento medio.

Código ficticio de laboratorio sobre `16a01240b6cf0c866d2c3b7cd381bbc9a7d2d025` de `codex/ubika-u05-integracion-hilo2`. Rama documental `codex/ubika-aceptacion-entrada-hilo4` en un worktree de `C:\DEV\WMS_LARAVEL_PORTATIL\.git`. GitHub main `5f85a0a`. Último Forge acreditado `85939083` según el relevo. El piloto sigue pendiente de autorización, acreditaciones y ensayos físicos.

Durante la revisión se publicó `d085d5f` en la rama conjunta. El diff desde `16a0124` solo cambia el informe, la memoria y el registro de sesiones. El control de Hilo 2 deja pendiente la reposición desde espera hacia un origen protegido. Este recorrido usa una unidad ya contabilizada en el origen.

## Matriz de aceptación

| Paso | Evidencia propia del Hilo 4 |
|---|---|
| 1. Aviso | Previsión de 100 unidades para `FORM-105`. Aviso y albaranes vinculados visibles en la aplicación. |
| 2. Parcial y reanudación | Primera entrada de 60. Recuperación del comprobante y continuación con una segunda entrada de 45. |
| 3. Exceso | El exceso de cinco se separa de la retención y requiere autorización de Administración. |
| 4. Totales | 105 recibidas, 100 admitidas y 5 retenidas. |
| 5. Daño | Caso retenido y evidencia privada vinculada al albarán. La zona segregada impide la liberación y la edición ordinaria conserva el origen. |
| 6. Identificación | Matrícula de la unidad admitida de 60. La unidad retenida queda fuera del traslado guiado ordinario. |
| 7. Disponible y ocupación | 100 disponibles. La partida retenida ocupa cinco unidades en cuarentena y tiene cero disponibles. |
| 8. Simulación | Con aforo 60 y ocupación simulada de 60, una unidad adicional recibe motivo de capacidad agotada. El formulario es una simulación sin escritura. |
| 9. Ubicación guiada | Se confirma el traslado íntegro de 60 desde ORIGEN al hueco 7. La recuperación de la confirmación no genera otro TRANSFER. |
| 10. Conciliación | Total físico 105. Tres RECEIPT y un TRANSFER de delta cero. Lotes, cantidades y matrícula según el cuadro inferior. |

Pruebas funcionales reutilizadas y reejecutadas en el SHA conjunto: `InboundNoticesTest`, `GuidedPdaReceiptTest`, `ReceiptQuarantineTest`, `LocationEligibilityTest`, `LocationCapacitySettingsTest`, `StockPutawayQuarantineTest` y `StockPutawayTest`. Se añadió al laboratorio una copia del caso integrado con aserciones antes y después sobre lote, destino, saldo, matrícula y partida retenida. El código y los tests versionados de la candidata permanecen intactos.

Resultado propio del foco: **51 pruebas y 669 aserciones** en SQLite en memoria y **51 pruebas y 669 aserciones** en MySQL 8.4.13 propio. El escenario persistente de las capturas ejecutó además una prueba y 27 aserciones en un esquema ficticio separado. Aprobada la aceptación funcional de entrada en laboratorio. El avance formal continúa en 29/91.

**Evidencia reutilizada de otros hilos.** Hilo 2 acreditó la conciliación administrativa con instrucción incierta, el cierre y dos carreras MySQL sobre el mismo árbol funcional. Hilo 3 acreditó ficha y capacidad en su rama administrativa. Hilo 1 documentó preparación del origen y reposición. [Informe del Hilo 2](UBIKA_U05_INTEGRACION_HILO2.md).

**Comprobaciones físicas pendientes.** Almacén debe acreditar medidas y ocupación inicial por nave, comprobar el etiquetado y la lectura con PDA real, validar el procedimiento ante pérdida de cobertura y ensayar reposición y retirada del perímetro cuando se autorice. El fraccionamiento y el traslado de retenidas quedan fuera del recorrido.

## Conciliación final del registro de formación

| Lote al recibir | Lote al conciliar | Cantidad | Origen → ubicación final | Matrícula al conciliar |
|---|---|---:|---|---|
| `0060` | `0060` | 60 | ORIGEN → 7 | `WMS-776244A1D345FA1C6953`, idéntica antes y después |
| `0040` | `0040` | 40 | ORIGEN → ORIGEN | Sin matrícula en este ensayo |
| `005` | `005` | 5 | CUARENTENA → CUARENTENA | Sin matrícula en este ensayo, retenida |

El libro registra RECEIPT de +60, +40 y +5, con sus lotes respectivos. El único TRANSFER mantiene `0060` y saldo 60 → 60. El total de 105 coincide con el saldo vigente. La partida `005` conserva la ubicación, el estado bloqueado y su caso de cinco unidades.

## Capturas reales de la aplicación en laboratorio

1. [Aviso de 105, 100 admitidas y cinco retenidas](evidencias/u05-entrada-hilo4/01-aviso-105-100-5.jpg).
2. [Albarán con daño, evidencia y lote retenido](evidencias/u05-entrada-hilo4/02-dano-y-lote-retenido.jpg).
3. [Simulación de capacidad agotada](evidencias/u05-entrada-hilo4/03-simulacion-capacidad.jpg).
4. [Stock final, 60 y 40 disponibles y cinco bloqueadas](evidencias/u05-entrada-hilo4/04-stock-ubicado-y-retenido.jpg).
5. [Traslado del lote 0060 en el libro](evidencias/u05-entrada-hilo4/05-conciliacion-de-movimientos.jpg).

Las imágenes proceden del sitio Laravel real servido en loopback con un cliente y una nave de formación. La captura del libro usa su filtro de fechas por defecto y muestra el traslado. El detalle de las tres entradas se cotejó directamente en el libro de la base ficticia. La confirmación guiada y la reanudación se ejecutaron con las pruebas funcionales.

## Candidata administrativa de Hilo 3

`codex/ubika-u05-4-admin-cuarentena-hilo3`, SHA vigente `7ea964b6d1763b00e784303186bee7fdb36fda85`. **Aceptación funcional propia 3/49 en SQLite y 3/49 en MySQL** sobre el test versionado. Se acreditan conservación de retención y ocupación, rechazos de edición, traslado ordinario y liberación en zona segregada, liberación comercial válida e histórico con uso pendiente.

El SHA anterior `44ca944` fallaba en la aserción de una tabla del piloto ausente intencionalmente en la release administrativa. Una copia diagnóstica pasó 1/22 por motor tras cambiar esa precondición. Hilo 3 publicó el ajuste del test en `7ea964b`. La reejecución anterior acredita este SHA sin adaptaciones del caso. [Informe administrativo del Hilo 3](https://github.com/maximoslu/WMS_LARAVEL/blob/7ea964b/docs/research/UBIKA_U05_4_ELEGIBILIDAD_UBICACIONES.md).
