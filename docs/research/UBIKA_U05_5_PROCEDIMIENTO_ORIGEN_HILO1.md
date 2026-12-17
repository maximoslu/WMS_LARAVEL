# Ubicación guiada · Preparación y reposición del origen

17/12/2026 · Administración · TRABAJO · HILO 1 · Perfil GPT-6.2 Sol / alto. Propuesta para Dirección, Almacén y HILO 2. Candidata analizada `e749307de470462a43a9261c8f8179dfa32da321`. Procedimiento de trabajo, pendiente de ensayo de jornada y autorización.

**Decisión propuesta.** Recibir en una zona de espera ordinaria y reponer el origen protegido en ciclos mediante un traslado interno autorizado. La candidata admite un origen ya abastecido antes de protegerlo, pero no ofrece el traslado de reposición ni la retirada operativa del perímetro. Puede ensayarse la primera tanda con datos ficticios. La jornada repetible y la activación comercial quedan pendientes.

## Procedimiento de turno

| Momento | Acción en Almacén | Comprobación antes de seguir |
| --- | --- | --- |
| Apertura | El encargado delimita, para un cliente y una nave, tres zonas identificables en WMS y físicamente: espera ordinaria, origen protegido y destinos aptos. Deja la cuarentena segregada. Cuenta lo que quedó del turno anterior y comprueba PDA, etiquetas y equipo. | Dirección ha autorizado el ensayo. Administración ha acreditado ámbito, ubicaciones y límites aplicables. Almacén firma conciliación de partida, plazas libres, plantilla del turno y custodia de las incidencias. Una diferencia sin explicar o una orden físicamente incierta en el ámbito impide abrir el ciclo afectado. |
| Recepción y contabilización previa | Cotejar albarán, artículo, cantidades y lote, caducidad o series cuando sean exigibles. Registrar la mercancía en su ubicación física de espera. Separar admitidas, pendientes de revisión y retenidas. Contabilizar una vez mediante Entradas o la recepción PDA autorizada, según el circuito vigente. | RECEIPT aplicado y vinculado a la línea y partida admitida. Daños y retenciones siguen su propio circuito. El exceso pendiente de autorización queda fuera de la cola de ubicación. |
| Etiquetado y espera | Asociar la matrícula a la unidad íntegra y escanearla junto a la etiqueta de la ubicación. Cotejar físicamente artículo, lote, series y cantidad. Ordenar las unidades listas por antigüedad de espera, salvo prioridad autorizada y anotada. Identificar las unidades con incidencias y mantenerlas fuera de la cola. | Cada fila de la lista de turno recoge ciclo, matrícula, partida/RECEIPT, cantidad, ubicación actual, estado, hora y responsable. La lista sirve de control de turno. El saldo y la ubicación registrada se cotejan en WMS. |
| Carga y reposición por ciclos | El encargado pausa nuevas salidas del origen para el corte de reposición, cuenta las unidades pendientes y calcula plazas residuales con los límites acreditados. Selecciona solo unidades listas. Para un origen previamente protegido, la reposición futura debe confirmar matrícula y origen/destino del traslado espera → origen. Reabrir tras cuadrar el manifiesto con el WMS. | Cada unidad repuesta necesita un único traslado con comprobante y saldo global invariable. El origen contabilizado coincide con el lugar físico antes de liberar la tarea de ubicación. Si falta espacio acreditado, la unidad sigue en espera. Mientras ese traslado no exista, la candidata solo permite preparar y conciliar una tanda *antes* del alta de protección, en laboratorio. |
| Ubicación | Tomar la tarea. Leer matrícula y series aplicables, obtener la instrucción y trasladar al destino asignado. Leer el código de destino y confirmar. Si el destino resulta impracticable antes de mover, avisar al encargado para que Administración tramite el desvío previsto. | Un comprobante TRANSFER de delta cero por paso confirmado y ubicación final coincidente. Si se pierde la respuesta, consultar el comprobante y conservar la misma operación. Si la ubicación física es incierta, detener esa unidad y mantener su plaza hasta cotejo en origen o destino y resolución autorizada. |
| Cierre y relevo | Parar nuevas instrucciones y contar por matrícula en espera, origen y destino. Cotejar confirmaciones, reservas y ocupación. Dejar las unidades pendientes en su ubicación registrada, con motivo, hora y responsable del siguiente turno. El encargado firma el inventario de cierre y entrega el relevo. | El cierre puede dejar unidades listas en espera u origen, identificadas y contadas. Una acción física sin resolver conserva su protección y se releva como incidencia abierta, sin declarar conciliado el ámbito afectado ni retirar el perímetro. Administración resuelve discrepancias por el circuito autorizado. |

**Cuadre por ciclo.** En el origen, saldo inicial por matrícula + traslados confirmados desde espera − traslados confirmados a destino = saldo final registrado. Comparar por matrícula, partida, cantidad y ubicación con el recuento físico. Las unidades en tránsito incierto se registran aparte como excepción que explica una diferencia, con la última ubicación WMS y sus evidencias. Conciliar saldos y ocupación física por separado, con reservas vigentes y sin compensar diferencias entre matrículas.

**Ejemplo ficticio de jornada.** Se reciben seis matrículas de diez unidades admitidas cada una. A y B forman la primera tanda acreditada. Una vez ubicadas, se repone con C y D. Tras ubicarlas, se repone con E y F. Si E se ubica y F queda intacta en el origen al cierre, el parte registra 50 unidades ubicadas y 10 pendientes, 60 en total y seis RECEIPT. Se esperan cuatro traslados de reposición y cinco de ubicación, cada uno vinculado a su matrícula. El caso debe ensayarse también con falta de espacio, fallo de respuesta, unidad retenida y relevo al turno siguiente.

## Responsabilidades

| Actividad | Operario | Encargado de Almacén | Administración |
| --- | --- | --- | --- |
| Entrada, identificación y espera | Cuenta, etiqueta y escanea. Registra diferencias. | Coteja segregación y valida lista de unidades listas. | Resuelve excesos, revisión documental y discrepancias de contabilización. |
| Apertura, cupo y reposición | Ejecuta y coteja cada movimiento aprobado. | Decide tanda y orden dentro del ámbito acreditado. Firma recuentos de corte. | Valida ámbito y capacidad documentados. Gestiona permisos y revisión de excepciones. |
| Destino, incidencia y cierre | Confirma solo lo observado y reporta incidencias. | Verifica físicamente origen o destino y firma el relevo. | Autoriza desvío o conciliación, conserva comprobantes y valida el cierre administrativo. |

Dirección autoriza el ensayo y decide si sus resultados permiten proponer una activación posterior.

## Qué soporta la candidata y qué debe resolver HILO 2

| Área | Soporte en el SHA conjunto | Requisito pendiente y criterio de aceptación |
| --- | --- | --- |
| Recepción, etiqueta y espera | Recepción aplicada, cuarentena segregada, matrícula y trazabilidad. El expediente de espera puede prepararse como registro de turno. | **Cola de unidades listas.** Mostrar ámbito, ubicación, antigüedad, motivo de exclusión y estado. Distinguir pendiente de aplicar, dañada/retenida, incompatible, reservada según la política aprobada o ya en tarea. Gestionar una sola tarea vigente por unidad. La acción actual de laboratorio abre una tarea a partir de un RECEIPT y una matrícula. |
| Reposición del origen | La unidad debe corresponder al RECEIPT admitido y a una partida íntegra en el origen registrado. La entrada y el alta ordinarias quedan bloqueadas allí tras protegerlo. | **Reposición trazable por unidad.** Movimiento espera → origen que preserve el RECEIPT y la matrícula originales y registre origen real, destino, operador y comprobante. Enlazar la tarea de ubicación con ese nuevo origen sin perder la procedencia de la recepción. Aplicar capacidad residual, ocupación, ámbito y exclusión de cuarentena. Validar de nuevo al confirmar. Una relectura recupera el comprobante sin duplicar movimientos. Dos operarios ante la última plaza producen una única admisión. |
| Ubicación y excepciones | El candidato de laboratorio valida matrícula y series, retiene un destino exclusivo, confirma con el código leído y devuelve evidencia. Hay desvío autorizado y conciliación con comprobación en origen o destino. | **Continuidad de turno.** Vista por zonas y matrículas con pendientes, confirmadas e inciertas. Permitir detener nuevas instrucciones y reanudar tras conciliación sin perder asignaciones ni comprobantes. Si se pretende retirar la protección, requiere una operación autorizada y ensayada que conserve historial y compruebe el cierre de acciones físicas. |
| Ensayo de jornada | Evidencia previa de HILO 2 para traslado individual y concurrencia de destino. El circuito guiado se limita a `local/testing` con habilitación de laboratorio. | **Aceptación de jornada.** Demostrar dos reposiciones sucesivas, última plaza disputada, recuperación de respuesta, segregación, sobrante trazable al cierre y reanudación al día siguiente. Validar con PDA y lector físicos bajo autorización. |

Fuentes funcionales [informe de integración](UBIKA_U05_INTEGRACION_HILO2.md) · [matriz física de Almacén](UBIKA_U05_4_MATRIZ_ALMACEN.md) · [servicio de ubicación](../../app/Services/Stock/StockPutaway.php).

## Indicadores de aceptación

| Indicador | Cálculo o registro |
| --- | --- |
| Tiempo en espera y reposición | Minutos desde RECEIPT aplicado hasta entrada confirmada al origen, y desde el comienzo del corte hasta la reapertura. Registrar mediana y máximo. |
| Tiempo de ubicación y rendimiento | Minutos desde instrucción hasta comprobante. Matrículas confirmadas por hora efectiva del ciclo. Registrar por separado pausas e incidencias. |
| Incidencias | Casos por cada 100 matrículas tratadas, separados por lectura, capacidad, diferencias, retención y respuesta incierta. Registrar tiempo hasta resolución y casos abiertos al cierre. |
| Exactitud y arrastre | Matrículas con ubicación y cantidad coincidentes / matrículas cotejadas. Unidades ubicadas, pendientes en espera, pendientes en origen e inciertas. Registrar duplicados de RECEIPT/TRANSFER y variaciones globales no explicadas. |

Para declarar conciliada la jornada se exige coincidencia por matrícula y cantidad, cero movimientos duplicados y cero diferencias sin explicar. Dirección y Almacén fijarán objetivos de tiempo y rendimiento tras el primer ensayo. Sin medidas acreditadas ni prueba física de jornadas consecutivas, conservar la decisión de activación en NO GO.

## Cotejo y relevo

DEC-001. TRABAJO `C:/DEV/WMS_LARAVEL_PORTATIL`, remoto `maximoslu/WMS_LARAVEL`. Principal `39d4212`, sin commits exclusivos y 143 por detrás de GitHub, con seis cambios versionados y pendientes sin seguimiento preservados. Worktree documental aislado, con origen en el mismo repositorio y base `e749307`. El worktree de HILO 2 y su rama remota coinciden. Main `5f85a0ad1ca80e5fb593cde2ab474a3879406e50` y Forge `85939083` verificados directamente. El expediente y los remotos consultados no muestran un avance posterior de CASA sobre este proceso. Su carpeta no es accesible desde TRABAJO, por lo que su trabajo privado sigue sin verificar. Revisión documental de interfaces y contratos. Sin ejecución de pruebas ni uso de laboratorio. [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85939083).

DEC-002 y DEC-003. Desde CASA, cotejar el estado local y recuperar este documento. Con Almacén, recorrer la apertura, dos reposiciones, incidencia y relevo de fin de turno mediante tarjetas y mercancía ficticia, sin escribir en WMS. HILO 2 convierte los fallos del ensayo en criterios de reposición y cierre. Dirección decide si autoriza el siguiente ensayo integrado. La decisión formal de avance sigue en 29/91.


## Cierre de jornada y retirada · 17/12/2026

El SHA conjunto publicado `16a01240b6cf0c866d2c3b7cd381bbc9a7d2d025` añade el cierre funcional por cliente y nave y la conciliación administrativa. El cierre no retira la protección. Para pausa, relevo, recuento final, unidades pendientes, retirada y aceptación, abre la [hoja operativa imprimible con matriz](UBIKA_U05_5_CIERRE_Y_RETIRADA_HILO1.html). Incluye el caso de seis matrículas, dos turnos, dos reposiciones y una desconexión. La reposición WMS sigue en Hilo 2 y la retirada operativa requiere desarrollo y ensayo propios.


## Contrato de implementación · 17/12/2026

El [contrato funcional de reposición y retirada](UBIKA_U05_5_CONTRATO_REPOSICION_Y_RETIRADA_HILO1.md) concreta el cruce dirigido desde espera ordinaria hasta origen protegido, la relación con la recepción y con la tarea posterior, y las condiciones de cierre y retorno a la operativa. El guion de 60 unidades y el parte de relevo sirven como entrada del ensayo. El contrato fija los criterios que debe validar Hilo 2 sobre la candidata conjunta `d085d5f`.
