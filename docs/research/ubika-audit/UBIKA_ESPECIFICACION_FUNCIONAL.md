# UBIKA-AUDIT-02 · Especificación funcional consolidada

Referencia Ubika de demo y contraste MAXIMO en `721ffe5`. El [inventario](UBIKA_INVENTARIO_FUNCIONAL.md) enumera controles. La [matriz](UBIKA_MATRIZ_COMPARATIVA.md) desglosa identificadores, responsables, dependencias, prioridades y plan. Cada ficha agrupa funciones que comparten estados. **Observado** significa que la pantalla mostró el control. **Probado** significa que se ejecutó el caso citado. **Declarado** procede de ayuda o documentación. **Pendiente** señala la parte sin evidencia. Las propuestas son contratos para una implementación propia futura.

## Reglas comunes y diagrama

- Distinguir ámbito autenticado, preferencia visible, nave del pedido, nave de la tarea y ubicación física. Una preferencia no concede derechos.
- Mantener separados los estados del documento, de la tarea y del material. Para MAXIMO, el físico se lee del libro y no se descuenta por una preparación no expedida. El disponible aplica reservas, bloqueos y preparado con su solape real.
- Una tarea adquirida exige versión y sesión. Tras pérdida de respuesta, consultar el comprobante antes de volver a contabilizar. La aceptación de una pareja de lecturas en la demo no acredita su protocolo interno.
- En MAXIMO, planos, catálogo, ubicaciones seguras y stock son objetos separados. La capacidad sin medidas o unidades acreditadas va a revisión.
- Fijar fechas, zona horaria, ámbito, unidad, corte e identificador en cada dato exportado. No usar una marca temporal sola para saltar a otra ventana paginada.

```mermaid
flowchart LR
  A[Pedido creado] --> B[Picking y saldo pendiente]
  B --> C[Packing completado]
  C --> D[Bulto en zona]
  D --> E[Manifiesto pendiente de firma]
  E --> F[Firma de ensayo]
  F --> G[Manifiesto en tránsito y pedido enviado]
  G --> H[Entrega, pendiente de acreditar]
  B --> I[Falta física, abre incidencia y recuento]
  B --> J[Soltar tarea, conserva lo recogido en B3]
```

El diagrama resume A, B3 y C4. En Ubika se midió el descuento en B. La transición de 7/10 a primer viaje sin declarar falta sigue pendiente.

## EF-01 · Recepción, embalaje y ubicación · P1

- **Objetivo, perfil y pantalla.** Contabilizar lo recibido y enviarlo al hueco correcto. Almacén y Administración en recepción, artículo y PDA. Depende de cliente, nave, referencia y unidades logísticas.
- **Entradas, validaciones y configuración.** ASN o albarán, cantidad, EAN, lote/caducidad según SKU, serie según ficha, palé y destino. La estantería por palés rechazó un artículo sin equivalencia. La ficha admite unidades por caja y palé, dimensiones, peso, códigos y atributos de trazabilidad. «Procesos y PDA» declara pasos alternativos para entradas parciales y cross-dock.
- **Acciones, estados y efectos.** Esperado → recibido parcialmente → completado. En oficina, el último cotejo cerró los albaranes C4; las unidades se contabilizaron en playa de la nave del albarán. Ubicar movió partida con delta cero. Documentos e historial conservaron referencia y destino.
- **Excepción, recuperación y evidencia.** E03 mostró que escribir −1 pudo producir +1 en el cotejo PDA. E22/E23/E36 verifican cierre y traslado. No se repitió el error en producción. La recuperación propuesta conserva comprobante por operación, rechazo de negativos en servidor y ninguna salida de stock al cancelar una entrada sin recepción.
- **MAXIMO y aceptación.** Conservar `GoodsReceiptConfirmationService`, `StockAvailability` y `LocationEligibility`. Ensayar negativo, exceso, faltante y reintento por canal con dos naves. Igualar movimientos, partida y saldo antes/después de un traslado. AUD-02.01–04, 02.08, 03.03.

## EF-02 · Picking, toma de trabajo y continuidad física · P1

- **Objetivo, perfil y pantalla.** Ofrecer una tarea pertinente a un operario autorizado. Requiere identidad, nave, tipo, versión y trabajo pendiente. Ubika ofrece perfiles elegibles en PDA y puesto fijo declarado en configuración.
- **Acciones, estados y efectos.** Toma → línea y hueco → lectura → preparada/falta → packing. En B3 las 7 lecturas descontaron 7 físicas y dejaron 3 de la línea sin recoger. Salir liberó la tarea y mantuvo 7/10. Recargar mostró la referencia suspendida y permitió retomar. La falta abre incidencia y recuento. El embalado hizo un control independiente de cantidad.
- **Excepción, recuperación y evidencia.** E19–E21/E24/E32/E35. Dos terminales obtuvieron pedidos distintos. Administración mostró Nave 1 y recibió pedido y hueco de Nave 2, que coincidía con su preferencia de oficina. Se soltó sin escanear. Pendientes carrera por una única tarea controlada, tiempo de expiración, caída de red y repetición con respuesta incierta. El PIN fijo se probó sólo en el alcance nominal.
- **MAXIMO y aceptación.** Conservar `PdaTaskController`, `TaskCommands::acquire`, `PdaConfirmation` y comprobante UUID. Una acción para tomar la siguiente, nave de trabajo explícita, dos terminales, una toma, liberación segura y recuperación tras pérdida de respuesta. Validar qué criterio decide tipo/plazo/zona en el mismo conjunto. AUD-03.01–06.

## EF-03 · Caducidad, rotación y retirada · P1

- **Objetivo, perfil y pantalla.** Proponer lote elegible y reconstruir origen/destino. Administración y operario. Requiere regla, dos partidas comparables, ingreso y vencimientos conocidos.
- **Acciones, validaciones y efectos.** Ubika permite FIFO, FEFO, LIFO y activar trazabilidad por artículo/técnica. C4 priorizó el vencimiento aun con FIFO en la técnica avanzada. C3 permitió otro lote válido con advertencia. Retirada lista unidades expedidas por pedido, origen de entrada y retorno. El informe de retirada no sustituye al saldo actual.
- **Recuperación y evidencia.** E08/E18/E22–E26/E31/E33/E36. Mantener el histórico si se cambia la propuesta. Pendientes prueba controlada con cada técnica, bloqueo por vencimiento, motivo/revisor de excepción y series sueltas.
- **MAXIMO y aceptación.** `StockRotationPolicy` ordena FIFO por recepción/ID y FEFO por vencimiento válido seguido de recepción/ID. `StockRotationTest` acredita motivo de excepción en albarán clásico autorizado. `GuidedPicking` exige coincidencia con el lote y las reservas de su plan. Probar fechas contrapuestas y reglas clásicas/dirigidas por separado. Conciliar retirada por lote neto e historial. AUD-02.05–06.

## EF-04 · Parciales, documentos, manifiestos y entrega · P1

- **Objetivo, perfil y pantalla.** Preparar y entregar varios viajes preservando líneas, remanente, documentos y transporte. Oficina, packing, expedición, portal y API. Datos: pedido/línea, cantidad, bulto, modo, fecha y referencia de viaje.
- **Validación y estados.** Empaquetar no equivale a firmar. C4 verificó 1/1, un bulto, manifiesto, firma y pedido Enviado. A figuraba Expedido en zona y Listo para enviar en detalle antes de firmar. La firma de ensayo cambió ambos casos a Enviado sin nuevo descuento. Se estudió reparto propio. Recogida por cliente figuró en la ficha de otro pedido y no se ejecutó.
- **Excepción, recuperación y evidencia.** E19/E20/E25/E26/E35. B3 bloquea editar líneas ya iniciadas y sólo expuso falta física en la PDA. Reservas de ese pedido, sus dos viajes y recepción de entrega quedan abiertos. Si la interfaz queda incierta tras confirmación, cotejar documentos existentes antes de repetir.
- **MAXIMO y aceptación.** `PartialDispatchClosureWithDecaTest` acredita 10 palés de 100 uds, 7+3, reservas 300→0, dos documentos y transportes, −700 y −300, sin modificar la primera tanda. `DispatchManifestWorkflow` distingue verificación, firma, salida y entrega. Aceptación: transporte propio y recogida, dos albaranes y DECA, libro único, reintento y permisos. AUD-08.01–03/06.

## EF-05 · Inventario, cuarentena y reingreso · P1

- **Objetivo y ámbito.** Proteger disponibilidad y conservar existencias, composición, lote y origen. Administración y control de inventario en calidad, catálogo, recuento, devoluciones y libro.
- **Datos, validaciones y transiciones.** Seleccionar partida y motivo para retener, luego aceptar/liberar o tomar otra decisión autorizada. En C4 se retuvieron 2 y el portal mostró 4 físicas, 1 disponible y 1 reservada. Liberar dejó 4/3/1. La devolución vinculada al pedido pasó Solicitada → Inspeccionada → Reingresada y entró 1 unidad al lote NUE con su caducidad.
- **Efectos y recuperación.** E31/E36. Libro +2+2−1+1=4. Traslados, retención y liberación no alteraron físico. Aviso de devolución y calificación son estados independientes del reingreso o reembolso. Conteos ciegos, aprobación, división, grupos, merma y ajustes se levantaron como opciones. Falta su ensayo completo.
- **MAXIMO y aceptación.** `ReceiptQuarantine`, `StockInventorySessionService`, `LogisticUnits`. Conservar Entradas desde cliente para devoluciones. Un recuento sin aprobación no regulariza, una liberación restaura disponible sin doble ingreso, una recomposición mantiene partida y matrícula trazables. AUD-02.07/10/11, 08.04.

## EF-06 · Configuración multicliente y precedencia · P2

- **Objetivo, interfaz y prerrequisitos.** Cambiar el modo de trabajo sin desfigurar lo ya iniciado. Administración en Clientes, Flujos de trabajo, Procesos y PDA, ficha del artículo y portal. Requiere ámbito y responsable de cambio.
- **Datos y validaciones.** Alta comercial pide nombre. Referencia y datos fiscales opcionales. Asignación por cliente, defecto del almacén, técnica editable y atributos del artículo. En Ubika hay plantillas de picking simple, lotes/caducidad, oleada, zonas, serie y cross-dock. La ficha principal ofrece embalajes, características de trazabilidad, tarifas/avisos por pestañas y accesos al portal.
- **Comportamiento y recuperación.** E21/E23/E33/E36. Con stock existente se guardó una equivalencia de un artículo propio y se cotejaron las partidas. No se modificó técnica global ni se probó reconfigurar un cliente con pedidos ya adquiridos. Debe quedar claro qué campos se congelan, qué validaciones se vuelven a ejecutar y cómo se revierte sin perder historial.
- **MAXIMO y aceptación.** `ClientLogisticsProfile` acota cliente/artículo/nave/destinatario. `OrderProcesses` conserva versión de plantilla en pedido. `PalletPreparationAuthorization` guarda snapshot por autorización y reserva. Probar un pedido antes y otro después del cambio, mantener saldos, scope y circuito clásico. AUD-01.04/05, 04.05.

## EF-07 · Geometría, capacidad y recomendación · P1

- **Objetivo, perfil e interfaz.** Diseñar y revisar ubicaciones reales, con naves, medidas, pasillos, zonas, calles y accesos. Administración en almacenes, operación en PDA y supervisión en visor. Mantener catálogo distinto de ocupación.
- **Acciones, configuración y estados.** El asistente describe siete pasos y creación de fila antes de publicar layout. Muestra capacidad teórica en palés, huecos con código y ocupación por nave. El visor localizó los dos lotes del ensayo en H2/H3. La elegibilidad del rack exigió unidades/palé.
- **Límites y evidencia.** E06/E09/E23/E33/E36. Dimensiones de diseño, códigos, remontado, familias y tolerancias requieren medición/ensayo adicional. La ruta de recuperación al abandonar el asistente de alta queda pendiente. No se guardó ningún plano.
- **MAXIMO y aceptación.** `WarehouseDesigner` versiona borrador y rechaza huérfanos comprometidos. `WarehouseLocationReset` revalida bloqueos y preserva IDs históricos y nave de partidas. Las medidas y capacidad se acreditan antes de recomendar. Cotejar plano activo y catálogo, simular sin stock real y comprobar cliente ajeno a la operación. AUD-04.01–03/06.

## EF-08 · Calor, replay y simulación · P2

- **Objetivo, roles y entradas.** Visualizar actividad y estimar decisiones de plantilla. Dirección y Almacén. Nave, periodo, técnica, pedidos, equipo, operadores y escenarios. Diferenciar cantidad observada de cálculo.
- **Acciones y resultado.** Cambiar ventana térmica modificó el pico. Replay avanzó a la acción 2/39 e iluminó el hueco correspondiente. Dos escenarios de 20 pedidos mostraron 1:15:21 y 57:04 con 2 y 3 operarios. También cambiaron picks y trabajo suelo/altura. El contraste no aísla efecto causal ni acredita representatividad.
- **Excepciones y evidencia.** E33/E36. El mapa declara demanda repartida más histórico; no se atribuye fórmula interna. Sigue pendiente reconstrucción de ocupación al pasado, distancia real y precisión de los tiempos.
- **MAXIMO y aceptación.** `VisualActivity` declara unidad eventos o valor absoluto del delta, límites de ventana y eventos; `WarehouseCapacity` simula sin mutar el libro. Documentar fuente, periodo, limitaciones, repetición con el mismo conjunto y trazabilidad del escenario. AUD-04.04, 06.02.

## EF-09 · Oficina, portal y experiencia · P2

- **Objetivo, perfiles e interfaz.** Resolver pedidos y documentos en menos pasos, sin alterar contrato clásico o permisos. Recorridos Inicio → Pedidos/Stock → detalle, y albarán desde el detalle. El portal distingue horario, estado, tracking y preparación parcial.
- **Acciones y datos.** Crear y cancelar un pedido antes de preparar, consultar existencia y disponible, lotes y fecha, abrir albarán. En B3 el cliente vio En preparación y 7/10; en C4 vio Enviado y recibió el ASN en su propia cuenta. El pedido propio creado se vio en oficina y luego se canceló desde el portal. Tras la cancelación, la referencia no reapareció en el filtro Cancelado y GET dio 404. La persistencia interna del historial queda sin verificar.
- **Efectos y límites.** E01/E10/E26/E28/E30/E34/E35/E37. Sin PDF descargado verificado, comparación multiempresa negativa ni tres mediciones equivalentes. El control de tiempo aislado vale sólo como observación instrumental. Delegación, notificaciones y permisos profundos necesitan un guion aparte.
- **MAXIMO y aceptación.** `ClientPortalDashboard`, puertas global/cliente y delegados por acción, búsqueda acotada y filtros persistentes propios. Tres pasadas comparadas, dos acciones hacia pedido/documento, conservar contrato de 62 rutas, comprobar titular/delegada y evidencias en móvil real. AUD-01.01–04/06, 05.01–06.

## EF-10 · Importación por tabla, Excel y correo · P2

- **Objetivo, perfil y datos.** Convertir lista de líneas en pedido validado sin escrituras durante la vista previa. Oficina, y portal en un circuito propio. Cliente, referencia, SKU, cantidad entera positiva, unidad y destinatario. Diferenciar CSV/XLSX de interpretación de texto.
- **Validación y transición.** Tabla → vista previa → corrección → confirmación → listado. En XLSX, un SKU inválido excluyó las dos filas del pedido A y permitió importar el pedido B. En tabla, un duplicado idéntico apareció como dos líneas. Vista previa rechazó 0, negativo, decimal, vacío y SKU ausente. El palé se convirtió usando su equivalencia.
- **Excepción y recuperación.** E29/E34. El lector de texto convirtió número de calle o CP en cantidad. Detectar líneas sin origen inequívoco y mostrar el texto del que se derivó cada cantidad. En la prueba se corrigió antes de confirmar. El histórico mostró opción Deshacer, no ejecutada.
- **MAXIMO y aceptación.** `OrderWorkbook` exige plantilla, SKU propio, enteros, filas no repetidas y reválida en confirmación. Separar esto del importador de stock y los formatos específicos TI. Aceptación: datos falsos no interpretados, confirmación atómica por pedido, referencia recuperable y sólo una confirmación material. AUD-05.02, 07.03.

## EF-11 · Indicadores y facturación de referencia · P2/P3

- **Objetivo e inputs.** Conciliar una cifra de dirección con la población que representa. Periodo, cliente, nave, unidad y zona horaria. Rendimiento no equivale a horas efectivas.
- **Acciones y resultado.** SLA C4 en muestra de un día/Nave 2: 24 h laborables, Enviado/A tiempo. El informe describe intervalo desde entrada comercial hasta salida, laborables según calendario. Queda por resolver redondeo en un intervalo de pocos minutos. La factura demo consultada por API sumó 2.333,37 + 490,01 = 2.823,38 €. La primera auditoría concilió una variación de un palé medio en el simulador.
- **Efectos, evidencia y límites.** E11/E28/E33/E36. No se programó envío ni se emitió factura. En MAXIMO `ExecutiveOperations` mide población de albaranes ligados a manifiestos no anulados y corte, y excluye algunas salidas clásicas. Conserva tiempos brutos, distintos de horas efectivas.
- **Aceptación.** Publicar población, exclusiones, fecha, unidad, pausas, exportación y redondeo. Factusol único emisor, prefacturación futura aplazada. AUD-06.01–05.

## EF-12 · API, incremental y reintentos · P3

- **Objetivo, roles y datos.** Integración externa autorizada por cliente. Endpoints documentados de productos, existencias, avisos, pedidos, retornos y facturas. Sin crear permisos ni claves nuevas en ensayo. Webhooks sólo documentados.
- **Validaciones y acciones.** GET por ID externo, SKU o rango. POST aviso por referencia y líneas. Aviso repetido 409 con un solo esperado. Delta estrictamente posterior a fecha UTC en el caso observado. Offset y `hasMore` para drenar todas las páginas desde el mismo corte antes de guardar el cursor.
- **Errores y recuperación.** E12/E26–E28/E31. Dos envíos con mismo milisegundo hacen insuficiente un cursor de fecha si se avanza a mitad de página. Dedupe por identidad/versionado, confirmar perfil compatible y vigilar cambios durante paginación. Ningún webhook ni reintento por caídas se ejecutó.
- **MAXIMO y aceptación.** La API MAXIMO está limitada a laboratorio y usa ámbito, bloqueo por conexión y huella de carga. El reconciliador produce instantáneas y tombstones. Ensayar empate de timestamps/IDs, replay, borrados lógicos, duplicación de evento, failover y reanudación. AUD-07.01–02/05.

## Complemento AUD-03 · interacción, recuento y formación

### EF-13 · Preferencias y recuperación visual

E39/E40 acreditan persistencia de columna en el puesto y dos problemas de foco en el flujo observado de Ubika. Aceptación propia: botón inicial, foco al abrir, navegación confinada si es diálogo modal, Escape cuando sea seguro, retorno de foco y preferencia recuperable. Auxiliares visibles sin apilar hasta ocultar la tarea. [Design System](MAXIMO_WMS_DESIGN_SYSTEM_PROPUESTA.md) · [Control visual](MAXIMO_WMS_CONTROL_CALIDAD_VISUAL.md).
### EF-14 · Recuento ciego y compra separada del libro

Administración crea una tarea por ubicación cubierta por el SKU de su nave; el controlador no ve esperado al contabilizar. E43 acredita creación y prioridad observada, sin confirmar diferencia. La compra E44 en borrador no es un asiento. Aceptación propia: tarea recuperable, alcance de nave explícito, aprobación segregada de diferencias y libro intacto hasta la operación autorizada.
### EF-15 · Ayuda por perfil y Academia

E41 acredita ayuda buscable en oficina y FAQ para titulares. Propuesta propia: catálogo versionado, fichas por operación y nueve itinerarios con objetivos y evaluación, además de un entorno aislado para ejercicios transaccionales. El progreso interno no debe servir como autorización de inventario. [Academia](MAXIMO_WMS_ACADEMIA_PROPUESTA.md).

## Preguntas para el proveedor

1. ¿Cómo se crean dos expediciones comerciales para un pedido sin registrar falta, y cómo se representa el remanente por línea en oficina, portal y API?
2. ¿La firma hace la salida comercial en todos los modos o sólo en reparto propio? ¿Cuándo aparece entregado y qué evidencia lo cierra?
3. ¿Qué prevalece entre la rotación de técnica, el lote por artículo y el vencimiento? ¿Puede una excepción exigir motivo y aprobación, y dónde se consulta?
4. ¿Qué filtra el trabajo de Administración según la cabecera de nave, la nave activa de oficina y el PIN? ¿Cuál es la vigencia de la toma y cómo se acredita una respuesta perdida?
5. ¿Puede el lector de correo exigir coordenada de origen para cantidad y marcar como ambiguos el código postal, números de dirección y referencias? ¿Qué agrupación se aplica a dos líneas idénticas?
6. ¿Se garantiza un cursor estable por fecha e identidad cuando varios pedidos cambian juntos o una escritura cae entre páginas? ¿Cuál es el mecanismo para detectar anulaciones o borrados?
7. ¿Qué operaciones congela la técnica al asignarse y qué ocurre si se cambia con reserva, preparación o stock existente?
8. ¿Cómo se calculan pico térmico, conjunto activado, rutas reproducidas, horas laborables, pausas y redondeos? ¿Se puede exportar la población que alimenta cada indicador?
9. ¿Qué identificadores enlazan una devolución con el lote y albarán? ¿Cuándo se conserva la caducidad y qué pasa si la entrada original no está en la misma nave?
10. ¿Qué validaciones aplica el asistente de plano al abandonar un alta, publicar sobre ubicaciones ocupadas y recuperar una revisión?

Las preguntas están preparadas para Dirección. No se contactó al proveedor. [Guion de futuras entregas](UBIKA_BACKLOG_MEJORAS.md).
