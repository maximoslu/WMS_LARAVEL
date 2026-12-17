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
