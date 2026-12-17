# U06 · Transporte y verificación de carga

17/12/2026 · Administración · TRABAJO · Hilo 4 · GPT‑6.2 Sol, razonamiento alto. Base conjunta `af365bb5e21a215058dc53fc6e19ae3f466767a3`. El checkout aislado comparte el repositorio `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. GitHub main `5f85a0a` y Forge `85939083` cotejados directamente. Checkout principal TRABAJO `39d4212`, 143 commits por detrás de main, con seis archivos versionados modificados y demás pendientes ajenos preservados. CASA sin verificación directa. [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85939083)

## Alcance del primer tramo

El foco previo en `af365bb` obtuvo 2 pruebas y 216 aserciones en SQLite y MySQL 8.4.13. Se acreditaron reapertura firmada, bloqueo ordinario hasta la reapertura, conservación de la custodia y revalidación de compromisos. El primer intento se repitió tras compilar Vite para renderizar la vista de retirada.

Implementados el panel paginado de pendientes, servicios de transporte propio y agencias por cliente y nave, zona de expedición, corte con zona horaria, laborables y festivos configurados, asignación por vehículo, manifiesto, lectura PDA, firma nominativa, expedición y acuse de entrega. El panel señala cortes vencidos y muestra los minutos restantes en la última hora para expediciones asignadas pendientes. La matrícula sale de asignaciones confirmadas del albarán. El manifiesto acredita las lecturas en el vehículo. El descuento y la emisión documental permanecen en el flujo vigente.

Cotejado el lector de packing del Hilo 2 publicado en el código `35ddae9`, acreditado en `afd943e`. El manifiesto toma el conjunto de bultos internos `PKG` entregados y vinculados al albarán. Comprueba los contenidos por línea de pedido antes de admitirlos. Un perfil de packing activo exige esa entrega para una salida de pedido. Si el ámbito opera por matrículas, se verifica que cubran toda la cantidad preparada de su partida. [Contrato del Hilo 2](https://github.com/maximoslu/WMS_LARAVEL/blob/afd943e8e97931fcff5ce31d0596729008d0eaa9/docs/research/UBIKA_U06_3_PACKING_HILO2.md)

## Recorrido acreditado

| Estado | Acción y efecto |
|---|---|
| Preparado | Guardar las asignaciones del albarán y elegir vehículo, servicio y fecha. Si se emite DECA, completar el peso real al asignar o conservar el peso ya registrado. |
| Carga parcial | Leer en la PDA registrada para el mismo cliente y nave. Una repetición recupera la lectura y conserva el progreso. Un bulto de otro vehículo se rechaza. Si faltan lecturas, la firma y la salida quedan bloqueadas. |
| Cargado | El transportista indica su nombre y el usuario autenticado registra la conformidad. Se guarda la firma una sola vez. Las lecturas y la firma carecen de efecto sobre el saldo. |
| Expedido | Administración ejecuta la salida habitual. El servidor comprueba el manifiesto firmado y el transporte del albarán, registra el descuento vigente una única vez y enlaza el albarán PDF y el DECA emitido si corresponde. Una salida de pedido que cubre solo parte de lo solicitado conserva el resto pendiente. |
| Entregado | Administración registra quién recibe la mercancía y cuándo. Este acuse conserva el movimiento de salida original. |

El recorrido Chrome de `LAB-2401` registró dos lecturas, rechazó un código `PKG` de `LAB-2402`, firmó, expidió y registró el acuse. El saldo del primer lote cambió de 30 a 10 por un solo movimiento de −20 al expedir. El segundo manifiesto quedó con una de dos lecturas, sin firma ni salida. El segundo lote y la tercera salida pendiente conservaron 30 unidades cada uno. El ensayo de DECA usó almacenamiento ficticio en el foco automatizado. [Cuadre del laboratorio](evidencias/u06-expedicion-hilo4/05-cuadre-ficticio.json)

## Pruebas de cierre

| Comprobación | Resultado |
|---|---:|
| Retirada y reapertura U05.5 sobre `af365bb` | 2 pruebas / 216 aserciones por motor |
| Manifiesto, PDA, expedición parcial y acuse en SQLite | 4 / 110 |
| MySQL 8.4.13 propio, manifiesto, DECA y regresión de remanente | 25 / 283 |
| Cruce real con el servicio y esquema de packing `35ddae9` en laboratorio separado | 1 / 26 por motor |
| Suite Laravel / SQLite en cinco bloques sin solapamiento | 1.240 / 10.510 |
| Vite, Pint en archivos PHP tocados y revisión de diff | 81 módulos, conformes |

El caso de packing entregó dos bultos de 6 y 4 unidades al mismo albarán de un pedido de 20. Se rechazó el alta antes de recibir el packing y la firma con solo un bulto leído. Tras las dos lecturas, la expedición descontó 10 y conservó el remanente. Se ejecutó el lector de Hilo 2 y su migración de laboratorio sobre un arnés local, sin incorporar su rama. [Salidas focalizadas y suite](evidencias/u06-expedicion-hilo4/06-resultados-focalizados.txt)

## Evidencias y límites

- [Panel administrativo y configuración de transporte](evidencias/u06-expedicion-hilo4/03-panel-expediciones.jpg)
- [PDA con carga parcial y rechazo de un bulto ajeno](evidencias/u06-expedicion-hilo4/01-pda-bulto-vehiculo-ajeno.jpg)
- [PDA con carga completa firmada](evidencias/u06-expedicion-hilo4/02-pda-carga-firmada.jpg)
- [Manifiesto entregado y albarán enlazado](evidencias/u06-expedicion-hilo4/04-manifiesto-entregado.jpg)

El ensayo cruzado incorporó solo el lector y el esquema publicados del Hilo 2 en un laboratorio. La integración con el picking del Hilo 1 sigue pendiente. La conciliación de cargas ya escaneadas que deban cambiar de vehículo queda para un siguiente tramo. El panel actual alerta de cortes para expediciones ya asignadas. Quedan pendientes la interfaz autónoma del transportista, el seguimiento de agencia, los avisos a destinatarios y el ensayo con lector físico. Los conectores y las etiquetas de agencia corresponden a U10.

## Reanudación

DEC-001. Desde CASA, identificar checkout y preservar pendientes antes de recuperar las candidatas con fetch. Cotejar main, Forge y el expediente. DEC-002. Fijar el SHA de picking, packing y expedición antes de reproducir el recorrido de extremo a extremo. Registrar reservas, movimientos, evidencias y bloqueos. DEC-003. Mantener el cruce en laboratorio y el piloto U05.5 inactivo. Sin integración en main, despliegue ni comunicación externa.

## Continuación operativa

Base 1fcd6f5 publicada y cotejada en TRABAJO. Main 5f85a0a y Forge 85939083 por último relevo. Hilo 3 conserva el cruce de picking y packing en su rama. Se inicia el tramo propio de conciliación y reasignación, entregas asignadas al transportista y control de cortes. Se reutiliza el foco previo de U05.5. DEC-001/002/003. Siguiente paso: verificar la reasignación de una lectura previa y el acuse tras incidencia en laboratorio.

El primer foco SQLite cubrió seis casos y 162 aserciones. La reasignación conserva las lecturas originales en auditoría, exige conciliarlas y reinicia el recuento en destino. El transportista autorizado ve únicamente las expediciones asignadas y registra incidencias y firma tras la salida. Pendientes las pruebas de cierre, capturas y cotejo final de Forge.

### Cierre de la continuación

- **U06.4.** Reasignación entre manifiestos abiertos del mismo cliente y nave. Administración declara el motivo, coteja los códigos ya leídos y confirma la descarga en origen. La auditoría enlaza ambos manifiestos y conserva los códigos, actor, fecha y dispositivo de lectura. El destino exige lecturas nuevas. Si una carga ya está firmada, el control bloquea la reasignación.
- **U06.5.** Vista móvil independiente de las pantallas de almacén. Reutiliza cuentas internas activas de Almacén habilitadas en el ámbito y solo muestra salidas expedidas asignadas al transportista. Registra el detalle de incidencias y el acuse nominativo del receptor. El envío a destinatarios, las cuentas externas y los conectores de agencia quedan fuera de este tramo.
- **U06.6.** Carga, expedición y entrega conservan sus propios efectos. Las lecturas, la reasignación, las incidencias y la firma de entrega conservan el stock. El descuento sigue en la expedición vigente. Se reutiliza `PackingStation` del Hilo 2 para obtener los bultos.
- **U06.7.** El panel filtra cargas pendientes, en curso y completadas. Muestra expediciones que han superado el corte, las que vencen en la próxima hora y el indicador expedidas en plazo / total. El cálculo usa el corte del manifiesto asignado. Un pedido aún sin vehículo queda en pendientes hasta disponer de una hora de corte.

### Recorrido ficticio y capturas

Se concilió en Chrome una matrícula ya leída en `LAB-2401` y se reasignó `SAL-000001` a `LAB-2403`. La vista de destino mostró **0/2**. El guion del laboratorio releyó ambas, firmó y expidió mediante el servicio habitual. Desde la vista móvil se registró «Destinatario ausente» y se firmó el segundo intento. Quedaron una reasignación auditada, una incidencia, una entrega y un solo movimiento −20. El saldo del lote pasó de 30 a 10. [Cuadre](evidencias/u06-expedicion-hilo4/cont-05-cuadre.json)

- [Conciliación y reasignación](evidencias/u06-expedicion-hilo4/cont-01-conciliacion.jpg)
- [Panel de estados y cortes](evidencias/u06-expedicion-hilo4/cont-02-panel.jpg)
- [Incidencia del transportista](evidencias/u06-expedicion-hilo4/cont-03-incidencia.jpg)
- [Entrega firmada y seguimiento a 390 px](evidencias/u06-expedicion-hilo4/cont-04-entrega.jpg)

**Pruebas de esta continuación.** SQLite focalizado 6/162, MySQL aislado 27/335 y cruce con packing 1/26 por motor. Suite Laravel 1.242/10.562 en cinco bloques disjuntos, Vite 81 módulos, Pint de PHP tocados y diff conformes. El primer bloque que falló por búsqueda global pasó al repetirlo sin cambios en dicho módulo. El primer intento MySQL detectó un identificador de clave foránea demasiado largo y se repitió con el nombre explícito corregido. Se reutilizó la aceptación previa de retirada U05.5. [Resultados](evidencias/u06-expedicion-hilo4/cont-06-pruebas.txt)

GitHub main `5f85a0a` y Forge `85939083` cotejados directamente en solo lectura. El checkout principal de TRABAJO conserva sus pendientes y CASA queda sin acceso directo. El cruce del comprobante de picking hasta packing y el albarán permanece en el expediente del Hilo 3. Desde CASA, fijar los SHA de las dos ramas, cotejar el contrato de bultos y repetir el recorrido integrado en un laboratorio aislado.
