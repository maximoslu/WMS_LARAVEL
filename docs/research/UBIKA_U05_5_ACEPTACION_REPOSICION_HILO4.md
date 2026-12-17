# U05.5 · Aceptación independiente de la reposición

17/12/2026 · Administración · TRABAJO · Hilo 4.

**Estado.** Matriz preparada. Ejecución pendiente de un SHA estable que incluya la reposición. La punta conjunta `88455dcf62e71511be65dd6ee744424dfa937de4` añade preparación documental. Su base `d085d5f` documenta el rechazo del traslado de espera ordinaria a origen protegido. El diagnóstico del Hilo 2 obtuvo 1 prueba y 10 aserciones por motor, con 100 unidades en espera, un RECEIPT y cero TRANSFER. [Último relevo del Hilo 2](https://github.com/maximoslu/WMS_LARAVEL/blob/88455dcf62e71511be65dd6ee744424dfa937de4/docs/research/UBIKA_U05_INTEGRACION_HILO2.md#17122026--preparación-de-reposición-y-retirada--hilo-2)

**Contrato.** Hilo 1, `382004feaa8823b8c204f86d717911ebb9ab117b`, con ensayo de jornada `6d28e41`. La espera sigue recibiendo por el circuito ordinario. La reposición cruza desde una espera acreditada hacia el origen protegido con autorización de ámbito, partida, paso, origen, destino y UUID. Su TRANSFER enlaza la entrada original con la tarea que utilizará el nuevo origen. El traslado confirmado y su comprobante se registran una sola vez. Una orden con resultado físico desconocido conserva la plaza hasta conciliación. El cierre funcional conserva el perímetro. La retirada técnica se acepta en una entrega separada. [Contrato del Hilo 1](https://github.com/maximoslu/WMS_LARAVEL/blob/382004feaa8823b8c204f86d717911ebb9ab117b/docs/research/UBIKA_U05_5_CONTRATO_REPOSICION_Y_RETIRADA_HILO1.md) · [Ensayo de dos turnos](https://github.com/maximoslu/WMS_LARAVEL/blob/6d28e41a9de235518f0a8fabdcbab07152a737c2/docs/research/UBIKA_U05_5_CIERRE_Y_RETIRADA_HILO1.html)

## Datos y criterios de aceptación

Cliente y nave ficticios. Seis matrículas A–F de 10 unidades completas, con identidad persistente de partida, lote y series cuando procedan. Inicialmente A y B están admitidas y contabilizadas en origen O. C, D, E y F están admitidas y contabilizadas en espera ES. El origen tiene dos plazas acreditadas y cada destino D1–D5 admite una matrícula. El control de cuarentena usa una partida ficticia aparte, excluida del denominador de 60. Su ocupación y su saldo se concilian en su propia ubicación.

| Caso | Acción de laboratorio | Resultado exigido |
|---|---|---|
| 1. Recepción única | Contabilizar las seis unidades logísticas y recuperar la confirmación de entrada con su UUID original. | Seis RECEIPT para las seis matrículas, suma +60, ningún asiento extra al repetir. |
| 2. Admisión | Consultar matrículas de espera y preparar C/D con cupo libre. Cotejar como controles una recepción revertida, ámbitos ajenos y un origen incorrecto. | Elegibilidad solo para un RECEIPT admitido y vigente del cliente, nave y recorrido acreditados. El comprobante permite una sola tarea operativa con O como origen y conserva el vínculo con aquel RECEIPT. |
| 3. Retenida | Consultar reposición e intentar seleccionar la partida de cuarentena por su identidad. | Rechazo antes de instruir. Disponible cero, ubicación y ocupación conservadas, cero plaza y TRANSFER para esa partida. |
| 4. Unidad completa | Autorizar C de ES a O. Intentar además una cantidad parcial sobre la misma matrícula. | El traslado válido mueve 10 unidades con su identidad completa. El intento parcial se rechaza sin modificar contenido, series, lote o reservas. |
| 5. Aforo insuficiente | Intentar reposición con O lleno o con un límite aplicable sin acreditar. En un control MySQL independiente, competir con dos operarios por una plaza libre. | Sin aforo válido, cero instrucciones y cambios. La propuesta carece de efecto sobre el cupo. Por la última plaza, una sola instrucción visible tras guardar su compromiso. La confirmación convierte compromiso en ocupación dentro de la misma transacción, sin duplicar la plaza. |
| 6. Dos tandas | Colocar A/B. Reponer C y D sucesivamente y colocar C/D. Reponer E y F sucesivamente y colocar E. | Máximo de una instrucción pendiente por origen receptor, aunque tenga capacidad residual. Cuatro traslados por reposición y cinco por ubicación. F queda identificada en O bajo custodia. |
| 7. Confirmación repetida | Simular fallos antes de guardar y después de persistir. Repetir con el mismo UUID y contenido una vez comprobado el estado. | Si se guardó, mismo comprobante y cero movimientos extra. Si falló antes, sin escritura parcial y con un único resultado al recuperar. Si hay incertidumbre física, se concilia antes de una acción nueva. Se rechaza un contenido distinto con el mismo UUID. |
| 8. Incidencia física | Tras instruir D hacia D4, simular desconexión antes de confirmar. Registrar resultado desconocido. Comprobar después D en D4. | Se conserva una plaza y una instrucción pendiente. El cierre se rechaza hasta conciliar. En destino se registra un único TRANSFER. Variante aislada: si se encuentra en origen, se resuelve con cero traslados. |
| 9. Relevo | Entregar y recibir el parte de D con última posición, destino, cantidad, incidencia y UUID. Firmar por turno y reconciliar antes de reanudar. | Parte y asignación trazables. El corte operativo conserva el historial y los pendientes. El cierre definitivo exige cero plazas, órdenes inciertas y permisos temporales. |
| 10. Conciliación | Cotejar cada matrícula antes y después y comparar reservas comerciales por identificador, cantidad y vínculo. | Mismo lote, matrícula, series, reservas y cantidad por unidad. Los TRANSFER mueven ocupación y tienen delta global cero. Saldo 60, cero duplicados y un solo cierre autorizado. |

## Cuadre esperado del escenario de referencia

| Hito | Espera ES | Origen O | Destinos confirmados | TRANSFER acumulados |
|---|---:|---:|---:|---:|
| Entradas contabilizadas | 40 | 20 | 0 | 0 |
| A/B ubicadas | 40 | 0 | 20 | 2 |
| Tanda C/D y ubicación de C | 20 | 10 | 30 | 5 |
| D incierta, antes de conciliar | 20 | 10 registrados | 30 | 5 |
| D conciliada en D4 | 20 | 0 | 40 | 6 |
| Tanda E/F y ubicación de E | 0 | 10 | 50 | 9 |
| Cierre con F en custodia | 0 | 10 | 50 | 9 |

En el corte con D incierta hay 50 verificadas físicamente y 10 pendientes de cotejo. El WMS conserva las 60 registradas y la plaza D4 reservada hasta la resolución. En el cierre final se exigen 60 conciliadas, 50 ubicadas y 10 en custodia firmada en O, seis RECEIPT, nueve TRANSFER de delta cero y ninguna diferencia sin justificar. La ocupación física y las reservas comerciales se cotejan por separado.

## Ejecución pendiente y evidencias

Sin pruebas nuevas de reposición en esta entrega. Al publicarse la revisión estable, fijar SHA de código y pruebas, comprobar que el worktree carece de `.env` real y configuración compilada, y preparar SQLite en memoria y MySQL desechable en loopback. Sembrar únicamente los datos ficticios. Ejecutar el foco de reposición y sus cruces de recepción, cuarentena y cierre en ambos motores. Verificar la carrera de última plaza con dos conexiones MySQL. Guardar comandos, recuento de pruebas, SHA, comprobantes, inventario por matrícula y capturas reales de cada tanda y del relevo. Registrar cualquier discrepancia para el Hilo 2 con esperado, observado y reproducción. Almacén debe acreditar señalización, límites, cupo inicial, lector y custodia en un ensayo físico autorizado.

La [aceptación previa de entrada](UBIKA_U05_ACEPTACION_ENTRADA_HILO4.md) conserva capturas reales del aviso, cuarentena, stock y traslado guiado, como referencia de esos circuitos. Las capturas de las dos tandas quedan pendientes del laboratorio de reposición. La [captura administrativa de Forge](evidencias/u05-reposicion-hilo4/01-forge-ultimo-despliegue.jpg) muestra el último despliegue en el momento del cotejo. El aviso general de comando personalizado en esa página carece de diagnóstico en esta revisión.

## Estado administrativo y continuidad

GitHub main `5f85a0ad1ca80e5fb593cde2ab474a3879406e50` y Forge `85939083` cotejados directamente en solo lectura. El Hilo 3 conserva `7ea964b6d1763b00e784303186bee7fdb36fda85` como candidata administrativa con cuarentena segregada. Su validación en laboratorio consta en el relevo y la ventana de despliegue es exclusiva del Hilo 3. En el historial consultado, el último despliegue seguía en `5f85a0a`. [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85939083) · [Informe administrativo](https://github.com/maximoslu/WMS_LARAVEL/blob/7ea964b6d1763b00e784303186bee7fdb36fda85/docs/research/UBIKA_U05_4_ELEGIBILIDAD_UBICACIONES.md)

Worktree documental aislado de TRABAJO sobre `39466a0`, remoto `maximoslu/WMS_LARAVEL`. Checkout principal `39d4212` con seis cambios versionados y demás pendientes ajenos preservados. CASA sin verificación directa.

DEC-001. En CASA o TRABAJO identifica checkout, rama y remoto, preserva los pendientes y coteja GitHub, Forge y el expediente. DEC-002. Fija el SHA estable de reposición cuando el Hilo 2 lo publique y documenta cada resultado y el relevo. DEC-003. Acota la ejecución a la matriz y conserva el piloto inactivo. Si todavía falta candidata, conserva los resultados como pendientes.
