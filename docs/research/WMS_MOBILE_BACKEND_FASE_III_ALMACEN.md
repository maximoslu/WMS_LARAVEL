# MOB-MASTER-2027 · Fase III · Almacén

## Alta supervisora de comprobación documental de una entrada

Servidor_MONGE · MOB-07 · Administración y Almacén · Rama `codex/mobile-fase3/receipt-task-creation`, base .49 `6ec943b5` y producto .51 `ba2c6563`. DEC-001 y DEC-002. Continuar en este árbol aislado para componer la cohorte sintética.

OpenAPI 1.8.0-lab.62, 197 operaciones, `9dddb4c8`, SHA-256 `74032f4a6d1b5f3fea85d3275d14441f10539e75e88d9a4ca1f8c18fe46351f2`. El opt-in `WMS_MOBILE_LAB_TASK_SUPERVISOR_CREATION` anuncia `tasks.supervisor.create` a Administración en sus parejas vigentes. La consulta reutiliza las candidatas de Turno y comprueba la nave de las líneas con destino. El alta revalida el origen bloqueado y crea la tarea `recepcion`, ocurrencia `comprobacion`, con un paso documental obligatorio y la prioridad de WMS. La pareja, el creador y la procedencia Mobile quedan ligados al evento canónico de alta que sirve de comprobante.

La regresión SQLite en memoria pasó 42 pruebas y 948 aserciones, incluido el recorrido de alta, consulta, recuperación y cierre documental en PDA. Se verificaron la tarea Web abierta, dos solicitudes ordenadas con claves distintas sobre la misma entrada, la prioridad urgente al consultar la cola, la retirada de ámbito y la reversión de la tarea, el paso y el evento ante un fallo. El terminal PDA completa el paso mediante toma, renovación, inicio, confirmación y cierre de WMS. La comprobación preserva el estado de la entrada, los movimientos y los avisos. Pint y revisión YAML conformes. La primera acción siguiente es conciliar una sola alta y un solo acuse en la ventana HTTPS/MySQL sintética.


## Reinspección conforme de una devolución retenida

Servidor_MONGE · MOB-07 · Almacén · Rama `codex/mobile-fase3/return-reinspection`. Producto .48 `2ccb74f8`, base .47 `3efbffe2` e integración `546b70bc` con descarga .46, ajuste CORS `19a12890` y retención .43 ratificada.

DEC-001. Mantener el trabajo en el árbol aislado y conservar las bases compartidas. DEC-002. Cotejar la línea, su cuarentena y el acuse antes de abrir una ventana sintética coordinada.

OpenAPI 1.8.0-lab.60, 190 operaciones, pin `a0e5047b`, SHA-256 `b8a27eb3ba9c7af1c6a7feb14dad1a3c188a5bdcc3211b733f0816e756b069f3`. El opt-in `WMS_MOBILE_LAB_RETURN_REINSPECTION` anuncia `returns.reinspect` a Almacén con pareja vigente. La cola reúne líneas no conformes en retención activa, en expedientes en inspección o cerrados. El comando verifica la evidencia privada y la precondición bajo bloqueo, conserva las observaciones originales y registra una inspección conforme con un acuse propio.

Foco SQLite en memoria con 2 pruebas y 105 aserciones. Regresión de devoluciones Web/Mobile y perímetro LAB con 73 pruebas y 2.409 aserciones. Pint y revisión YAML conformes. Se acreditan las dos unidades que permanecen retenidas, el lote y la composición originales, el PDF y el acuse de retención íntegros, los conflictos tras una revisión Web y la reversión de la reinspección si falla el evento. El operario recupera el acuse desde otra sesión y después de una liberación Web, mientras conserva el ámbito. La primera acción siguiente es conciliar un único evento y acuse de reinspección en HTTPS/MySQL con un expediente sintético cerrado y existencias intactas.


### Cohorte HTTPS/MySQL de reinspección

Candidata `29b009d1` en `codex/mobile-fase3/return-reinspection-fixture`. Bases literales .48 `383eefc1`, .47 `2227e525` y .46 `209c7cfa`. El pin .60 conserva su huella. DEC-001 y DEC-002. La prueba HTTPS se realiza en la ventana coordinada con una clave de cohorte nueva y retorno al estable `21264e7d`.

El lanzador acepta `-AgendaBlind -ReturnReinspection -ConsumerScript` y entrega el manifiesto `supervisorReturn` mediante `MAXIMO_LAB_FIXTURE_FILE`. Prepara dos expedientes de tres unidades esperadas y dos retenidas en sus respectivas parejas. El caso principal queda cerrado y ambos conservan el PDF sintético, la cuarentena y el acuse previo. La reinspección deja un evento y un acuse nuevos por el operario, con cero entradas, movimientos o trabajos de cola. El operario del mismo ámbito puede consultar la línea y el PDF. La recuperación del acuse queda ligada al autor. Se comprueba también el alcance de la pareja ajena y del Portal.

SQLite con 1 prueba y 60 aserciones de cohorte. Regresión conjunta de devoluciones, evidencia, Agenda .47 y perímetro con 27 pruebas y 1.086 aserciones. El modo Plan aceptó el callback de Mobile y rechazó la reinspección sin cohorte o combinada con otra devolución. La auditoría y el cierre comprueban cinco cuentas, cinco ámbitos y dos clientes sintéticos retirados. La siguiente acción es ejecutar una ventana real con el bundle Mobile limpio y conciliar el acuse recuperado, los bytes del PDF y la huella de inventario.

## Descarga privada de evidencia de devolución en Mobile

Servidor_MONGE · MOB-07 · Almacén y Administración · Rama `codex/mobile-fase3/return-evidence-read`. Producto `b2982b5b`, base .45 `2ed7a766` y .43 ratificada `21fb62d1`.

DEC-001. Mantener el trabajo en el árbol aislado y conservar las bases compartidas. El ensayo HTTPS pertenece a una ventana coordinada.

DEC-002. Comprobar el alcance de la identidad, los bytes vigentes y el pin antes de integrar el consumidor.

OpenAPI 1.8.0-lab.58, 183 operaciones, `f18be1d7`, SHA-256 `e912e59795e876f58fbf981ceb9be2e97047e62474d031535fc20f2b1a32dae0`. El opt-in `WMS_MOBILE_LAB_RETURN_EVIDENCE_READ` anuncia `returns.evidence.read` a los roles internos que autoriza `ReturnAccess` en sus parejas vigentes. La descarga devuelve el adjunto actual con nombre genérico. Se comprueban archivo privado, MIME real, tamaño máximo de 10 MiB y coincidencia de los bytes con la evidencia registrada. La respuesta PHP impide la caché y fija `nosniff`. El proxy de laboratorio configura `no-store` en la respuesta HTTPS.

SQLite aditivo en memoria. Foco 1 prueba y 86 aserciones. Regresión de descarga, inspección, devoluciones Web y perímetro 18 pruebas y 406 aserciones. Foco de descarga, retención y perímetro sobre la integración `4ad2685c` con 13 pruebas y 343 aserciones. Se acreditan acceso de Almacén y Administración, denegación del Portal y fuera de pareja, sustitución de evidencia, archivo alterado o ausente, MIME incorrecto, límite de tamaño y retirada de sesión o ámbito. Las consultas conservan stock, eventos, acuses y cola. La siguiente acción es integrar el enlace desde el acuse de inspección o una fila de la cola de retención con evidencia registrada y cotejar contenido en una ventana HTTPS con datos sintéticos.

## Retención de una línea de devolución en cuarentena acreditada

31/12/2026, 05:16 Madrid · MOB-07 · Administración · Servidor_MONGE. Rama `codex/mobile-fase3/return-hold`. Producto `207e417a`, integración `55fef34f` con las bases ratificadas .42 `b5a97842` y .41 `a76572ff`.

DEC-001. Mantener el trabajo en el árbol aislado y conservar las bases compartidas. La cohorte sintética se ejecuta en una ventana separada.

DEC-002. Fijar primero el contrato y conciliar la entrada, la retención, el acuse y las existencias. Reanudar desde el producto y la huella exacta del contrato.

OpenAPI 1.8.0-lab.55, 177 operaciones, `ab199f13`, SHA-256 `fe5820f92abe382280965737463585cf88a181fa0832507c21a50a8280f31b43`. El opt-in `WMS_MOBILE_LAB_RETURN_HOLD` anuncia `returns.hold` a Administración en sus parejas vigentes. La cola selecciona líneas inspeccionadas y trazadas con evidencia disponible. El comando canónico revalida el destino activo acreditado de cuarentena y vincula la evidencia de inspección existente. El acuse conserva la entrada, el movimiento bloqueado y la retención originales mientras la identidad mantiene la pareja.

Se acreditó una entrada única de 2 de 3 unidades, un movimiento de +2 bloqueadas y cero incremento disponible. La prueba también cubre destino ajeno o sin acreditación, evidencia ausente o alterada, reintento con UUID, cambio de sesión, cierre posterior y reversión de entrada, cuarentena, stock, auditoría y acuse al fallar el evento. Foco SQLite aditivo con 2 pruebas y 93 aserciones. Tras integrar la base ratificada, la regresión de devoluciones Web/Mobile, Agenda y perímetro LAB pasó 78 pruebas y 2.514 aserciones. Pint y revisión YAML conformes. La primera acción siguiente es integrar la cohorte sintética y conciliar evidencia, cuarentena y movimiento bajo MySQL y Firefox.

## Inspección no conforme de una devolución con evidencia privada

31/12/2026, 04:48 Madrid · MOB-07 · Almacén · Servidor_MONGE. Rama `codex/mobile-fase3/return-inspection-evidence`. Base .38 literal `223b1f0b`, producto `17f33842` y foco final `1c9b00a4`.

DEC-001. Mantener el trabajo en el árbol aislado y conservar la base compartida. La cohorte sintética se ejecuta en una ventana separada.

DEC-002. Fijar primero el contrato de carga y comprobar la transacción completa, incluido el archivo privado. Reanudar desde el producto y la huella exacta del contrato.

OpenAPI 1.8.0-lab.51, 164 operaciones, `29e9d73f`, SHA-256 `4eb08940bb374305fb95716735a58b2febbc7206b2624ed33237a0b95c08e58f`. El opt-in `WMS_MOBILE_LAB_RETURN_INSPECTION_EVIDENCE` anuncia `returns.inspect.evidence` a Almacén en sus parejas vigentes. Comparte la cola de líneas pendientes con la inspección conforme. El POST recibe texto JSON de inspección y un archivo JPEG, PNG o PDF. El motivo, las observaciones y la clasificación pasan por el comando WMS. El acuse acredita que consta evidencia y devuelve la clasificación original para la misma identidad incluso tras otra revisión Web.

La idempotencia liga la intención a los bytes del archivo, y el acuse omite la ruta y la huella privada. Se probaron un PDF sintético, MIME falso, límites, descarga WMS solo con ámbito, recuperación desde una sesión nueva, retirada de ámbito, reversión al fallar el evento y el registro de acuse, reintento de commit y agotamiento de los reintentos. La limpieza solo actúa en archivos escritos por la solicitud y coteja el vínculo persistido ante un fallo de commit. La inspección conserva stock y recepciones.

El máximo del comando WMS es de 10.240 KiB. La configuración PHP CLI consultada declara 2 MiB por archivo y 8 MiB por petición, por lo que la cohorte usará un PDF pequeño. Foco SQLite aditivo con 4 pruebas y 119 aserciones. Regresión de devoluciones e integración de Agenda con 55 pruebas y 1.829 aserciones. Pint y revisión YAML conformes. La primera acción siguiente es integrar la cohorte y cotejar el PDF por sus bytes, el acuse recuperado y el inventario íntegro en MySQL y Firefox.

## Cierre de una devolución con todas las líneas resueltas

31/12/2026, 04:33 Madrid · MOB-07 · Administración · Servidor_MONGE. Rama `codex/mobile-fase3/return-closure`. Base .37 y fixture literal `cb114b45`, integración `b11b75ab` y producto verificado `52464d88`.

DEC-001. Mantener el trabajo en el árbol cedido e incorporar el fixture exacto de la base compartida. La ventana queda coordinada con la cohorte sintética de devoluciones.

DEC-002. Comprobar el alcance, el acuse y las dos secuencias Web y Mobile. Reanudar desde el producto y la huella exacta del contrato.

OpenAPI 1.8.0-lab.50, 162 operaciones, `77b647f6`, SHA-256 `8d20f0888d44d5b5d4d00d9f0907f225b72d16d50906583551197ced1c952504`. El opt-in `WMS_MOBILE_LAB_RETURN_CLOSURE` anuncia `returns.close` a Administración en sus parejas vigentes. La cola reúne devoluciones llegadas a inspección, con al menos una línea y ninguna pendiente, esperada o inspeccionada sin resolución. En la precondición se cotejan la referencia, la expedición y las líneas. El acuse del actor de cierre enlaza el evento WMS y permanece recuperable en otra sesión con la misma pareja.

El foco registra un cierre con rechazo y faltante, excluye una línea añadida sin resolver y acredita que una retención conforme a WMS sigue activa. Un fallo del evento revierte el cierre y el acuse. Si un canal completa el cierre, el otro recibe conflicto y conserva el único evento original. Se verifican la denegación de otro actor, la retirada de ámbito y los errores de validación. La prueba compara existencias, retención, entradas, líneas, unidades logísticas y movimientos antes y después de cerrar. Foco SQLite aditivo con 3 pruebas y 104 aserciones. Regresión final de devoluciones e integración de Agenda con 50 pruebas y 1.658 aserciones. Pint y revisión YAML conformes. La primera acción siguiente es integrar la cohorte sintética y acreditar un único evento y acuse y el inventario íntegro en MySQL y Firefox.

## Reincorporación de una línea conforme de devolución

31/12/2026, 04:25 Madrid · MOB-07 · Administración · Servidor_MONGE. Rama `codex/mobile-fase3/return-reintegration`. Base .36 y fixture literal `64d3bd27`, integración `ffe9be98`, producto `6f909c7b` y verificación `b55919e5`.

DEC-001. Mantener el trabajo en el árbol cedido e incorporar el fixture exacto de la base compartida. La ventana queda coordinada con la cohorte sintética de devoluciones.

DEC-002. Comprobar la secuencia Web y Mobile, el acuse por la misma identidad y la reversión de la transacción completa. Reanudar desde el producto y la huella exacta del contrato.

OpenAPI 1.8.0-lab.49, 159 operaciones, `3392eaac`, SHA-256 `743b1fd45ca227cd2b19ec4faeadf73f054d7ee9b80b99fe65a424dffb61b1ad`. El opt-in `WMS_MOBILE_LAB_RETURN_REINTEGRATION` anuncia `returns.reintegrate` a Administración en sus parejas vigentes. La cola selecciona líneas conformes y anuncia precondición cuando consta la conformidad del titular si WMS la exige. La ubicación se coteja en el comando de devolución canónico, que confirma una entrada y contabiliza un movimiento por la línea. El acuse enlaza la entrada, el movimiento y el destino en su pareja.

La prueba reincorpora 2 de 3 unidades, conserva una entrada, un evento y un movimiento de +2, y recupera el mismo acuse después del cierre. Acredita los conflictos Web/Mobile en ambos órdenes, el destino bloqueado o ajeno y la revocación del ámbito. Si falla el evento, se revierten la entrada, sus líneas, las unidades logísticas, el inventario, la auditoría y el acuse. Regresión aditiva SQLite en memoria con 46 pruebas y 1.493 aserciones. Foco final con 2 pruebas y 92 aserciones. Pint y revisión YAML conformes.

El ensayo de dos procesos Web y Mobile espera un bloqueo real en la fila de devolución. Conserva la guarda del MySQL local aislado en 33685 y se omite en SQLite. Pendiente de ejecución junto con la cohorte MySQL/Firefox. La primera acción siguiente es integrar esa cohorte y acreditar el acuse y el movimiento único de +2 en la ventana coordinada.

## Inspección conforme de una línea de devolución recibida

31/12/2026, 04:12 Madrid · MOB-07 · Almacén · Servidor_MONGE. Rama `codex/mobile-fase3/return-inspection`. Base .35 con fixture literal `794ca66a`, integración `37b196a1` y verificación ampliada `d62c5186`.

DEC-001. Mantener el trabajo en el árbol cedido e incorporar el fixture exacto de la base compartida. La ventana queda coordinada con la cohorte sintética de devoluciones.

DEC-002. Comprobar la compatibilidad con los acuses anteriores y verificar las dos secuencias Web y Mobile. Reanudar desde el producto y la huella exacta del contrato.

OpenAPI 1.8.0-lab.48, 155 operaciones, `51a468af`, SHA-256 `364bc76b16c5ef9b8e6e5ddee587d121b38ac36806c742367523dfe7c72744e1`. El opt-in `WMS_MOBILE_LAB_RETURN_INSPECTION` anuncia `returns.inspect` a Almacén en las parejas exactas vigentes. La cola selecciona líneas pendientes con recepción positiva. La inspección registra motivo y observaciones de WMS, clasifica como conforme y conserva el expediente en inspección, pendiente de destino. El acuse del operador conserva la clasificación original después de un cambio de expediente.

La prueba enlaza recepción Mobile de 2 de 3 unidades con inspección de la misma línea, lote, capacidad 10, cero palés completos y pico de 2. Coteja acuses separados, reversión ante un fallo del evento, actualización previa en Web, aislamiento de la otra pareja y retirada de ámbito. Las existencias, recepciones y avisos permanecen intactos. Regresión aditiva SQLite en memoria con 42 pruebas y 1.293 aserciones. Foco ampliado Mobile y Web con 13 pruebas y 519 aserciones. Pint y revisión YAML conformes. La primera acción siguiente es integrar la cohorte sintética y acreditar un único evento y acuse de inspección en MySQL y Firefox.

## Decisión del titular de una devolución

31/12/2026, 04:02 Madrid · MOB-06 · Portal de clientes · Servidor_MONGE. Rama `codex/mobile-fase3/portal-return-decision`. Base .34 con fixture literal `26920851`. Producto `0ae6eb09`.

DEC-001. Conservar el circuito en el árbol cedido e integrar el fixture de la base compartida. La ventana queda coordinada con la cohorte sintética del titular.

DEC-002. Fijar primero el contrato de la base combinada, comprobar el flujo Web y guardar prueba del recibo antes de integrar la cohorte. Reanudar desde el producto y la huella exacta del contrato.

OpenAPI 1.8.0-lab.47, 152 operaciones, `ec622bbc`, SHA-256 `0649994e8a2a61ad008f2957140249a7c551f09ab4000ed5b18b380fdb69783a`. El opt-in `WMS_MOBILE_LAB_PORTAL_RETURN_DECISION` reserva la acción al titular con autoservicio general vigente. El contexto muestra la referencia y la expedición y solo entrega precondición cuando la regla de devoluciones WMS admite la decisión. El titular registra conformidad o disconformidad citando un motivo. La actuación queda en el histórico compartido del expediente y conserva las líneas, recepción, stock y avisos.

El mismo titular puede recuperar el acuse en otra sesión mientras conserve acceso al cliente. El acuse conserva la decisión original tras otra decisión Web o el cierre del expediente. El foco prueba delegación, piloto, cliente ajeno, otro titular del mismo cliente, cuenta desactivada, cambio de referencia, UUID repetido y fallo del evento dentro de la transacción. SQLite aditiva en memoria con 11 pruebas y 433 aserciones en el foco Mobile y Web, y 40 pruebas y 1.210 aserciones en la regresión de devoluciones e integración de Agenda. Pint y revisión YAML conformes. La primera acción siguiente es integrar la cohorte sintética, comprobar que el expediente sigue en inspección y que solo existe un evento de decisión y su acuse.

## Registro de unidades de una devolución en inspección

31/12/2026, 03:56 Madrid · MOB-07 · Almacén · Servidor_MONGE. Rama `codex/mobile-fase3/return-receiving`. Base .33 exacta `27ab1c8c`. Producto `c566d668`.

DEC-001. Mantener el trabajo en la rama cedida y conservar la base compartida. La ventana queda coordinada con la cohorte sintética de devoluciones.

DEC-002. Fijar primero el contrato y repetir la regresión combinada cuando entre el resultado final del fixture de Agenda. Reanudar desde el producto y la huella exacta del contrato.

OpenAPI 1.8.0-lab.46, 149 operaciones, `92fc99db`, SHA-256 `253eba652ebbadc1c4adf4d2b19395641df115cda44a9bb9cf124e8703a6c93a`. El opt-in `WMS_MOBILE_LAB_RETURN_RECEIVING` habilita a Almacén en sus parejas vigentes. La cola muestra líneas de solicitudes del portal ya llegadas a inspección. Una captura positiva deja la línea pendiente de inspección y cero unidades registra un faltante. El mismo comando WMS conserva las existencias, el histórico de inventario y los avisos.

La precondición liga la línea, el despacho y la referencia de la devolución a la captura. El acuse conserva la cantidad y el estado del evento original para el operador que lo registró. SQLite aditiva en memoria acreditó un acuse por línea, rechazo de otra identidad incluso con la misma pareja, retirada de ámbito, decisión Web previa y reversión del registro al fallar el evento. Regresión combinada Agenda, Calendar, autorización, llegada y recepción de devolución con 78 pruebas y 898 aserciones. Pint y revisión YAML conformes. Pendiente el ensayo MySQL/Firefox de la cohorte y la integración del ajuste de la cola sintética de Agenda.

## Aprobación de una solicitud de Agenda

31/12/2026, 03:50 Madrid · MOB-05 · Administración · Servidor_MONGE. Rama `codex/mobile-fase3/booking-approval`. Base .32 exacta `2c91dd6c`, merge `147ec9f9`, producto `1e44bd30`.

DEC-001. Mantener el trabajo en el árbol de la rama y conservar la base compartida. La ventana queda coordinada con la cohorte sintética de Agenda.

DEC-002. Fijar primero el contrato y registrar la última comprobación antes de integrar la cohorte y el consumidor. Reanudar desde el producto y la huella exacta del contrato.

OpenAPI 1.8.0-lab.45, 146 operaciones, `371c8ded`, SHA-256 `6301ff85f6042b5660bbdeec7455febd5365b81c41ea47334f54bc0e201585a3`. La capacidad `bookings.approve` requiere el opt-in `WMS_MOBILE_LAB_BOOKING_APPROVAL` del recinto agrupado y una pareja activa. Una aprobación exige que la solicitud corresponda a un usuario Cliente de la pareja. El comprobante histórico conserva el hecho aprobado por la misma identidad mientras mantiene su ámbito, incluso después de una cancelación canónica o de que cambie el titular solicitante.

Web y Mobile comprueban la transición bajo el mismo bloqueo de fila de la reserva. Mobile coteja también la precondición de horario, muelle y palés, y registra el UUID, un evento `booking_approved` y un acuse en la misma transacción. El servicio canónico programa tras commit la notificación de base de datos al solicitante. El foco comprueba ambas secuencias Web y Mobile, el estado original del comprobante, el ámbito ajeno, la desactivación del aprobador y la recuperación por el mismo autor.

Regresión aditiva SQLite en memoria con 67 pruebas y 488 aserciones. Incluye Agenda Mobile, gestión Web de reservas, Calendar y autorización/llegada de devoluciones del portal. Pint y revisión YAML conformes. Pendiente el ensayo de la cohorte en MySQL y Firefox dentro de la ventana coordinada. La primera acción es combinar el fixture de aprobación sobre `1e44bd30` y comprobar el alcance de la Administración, un único recibo y la notificación de base de datos al solicitante en la cohorte.

## Registro de llegada de una devolución autorizada

31/12/2026, 03:17 Madrid · MOB-07 · Rama `codex/mobile-fase3/return-arrival` en Servidor_MONGE. Se conservó `e145e14a` y se incorporó el Backend .31 `248d6a83`. Alcance en el contrato .44, cola de solicitudes autorizadas, registro canónico de llegada por Almacén y comprobante recuperable.

DEC-001. Árbol cedido para el incremento, con la base y el producto inicial conservados. La ventana y publicación se coordinan aparte.

DEC-002. Fijar primero el contrato y luego acreditar en SQLite el paso a inspección, los casos denegados, el recibo original y la compatibilidad con la autorización de Administración.

OpenAPI .44 en `ade43e9a`, SHA-256 `b649a2c2b7e463ca139316589a70ebed05a27ac4661cc943e5148c164006f0c8`, con 143 operaciones. `returns.arrive` exige el rol Almacén, la pareja explícita vigente y `WMS_MOBILE_LAB_RETURN_ARRIVAL`. La llegada usa su propio UUID y el evento canónico `arrive`, conserva la decisión de cliente y devuelve el acuse del actor en estado `inspection`. La autorización supervisora conserva su flag, sus permisos y su comprobante.

Foco SQLite 10 pruebas y 344 aserciones. Acredita exclusión de solicitudes sin autorización, de casos Web y de otra pareja, recibo propio tras otra sesión y después del cotejo posterior, revocación del ámbito, una llegada y reversión del cambio de estado si falla el evento. Al registrar la llegada se conservan las líneas, las recepciones y las existencias. Los dobles intentos y los cambios de intención conservan su tratamiento idempotente. Pint conforme.

## Reasignación supervisora de una tarea de recepción

31/12/2026, 03:09 Madrid · MOB-05 · Rama `codex/mobile-fase3/task-supervisor-reassignment` en Servidor_MONGE. Se conservó el producto `21c80498` y se incorporó el Backend .30 `f3e1c352`. Alcance en el contrato .43 y la verificación de una reasignación supervisora con motivo y comprobante recuperable.

DEC-001. Árbol cedido para el incremento, con la base y el producto inicial conservados. La ventana y publicación se coordinan aparte.

DEC-002. Fijar primero el contrato y luego acreditar en SQLite la regla canónica para las tomas vigentes y caducadas, los pasos físicos pendientes de conciliación y la custodia del acuse original.

OpenAPI .43 en `f2eedd25`, SHA-256 `d66db72d0a61ffbd98e0d96008304402ee918e618d8755f686bb12d521f6f299`, con 140 operaciones. `tasks.supervisor.reassign` exige la pareja exacta y `WMS_MOBILE_LAB_TASK_SUPERVISOR_REASSIGNMENT`. La API reúne la versión, el operario actual y los candidatos habilitados. El acuse conserva el responsable anterior, el nuevo y la versión resultante a partir del evento y la auditoría WMS. El motivo queda en WMS.

Foco SQLite 7 pruebas y 148 aserciones. Una reasignación de tarea pendiente extingue la toma real del operario anterior y deniega su renovación. Una tarea en curso mantiene la asignación mientras la toma está vigente y pasa a pausada al reasignarse después de caducar. Un paso físico iniciado conserva el bloqueo aun después de la caducidad. La relectura actual toma el bloqueo correspondiente y el comando Web conserva su propia transacción. Se mantiene una sola auditoría por operación, sin cambios de entradas o stock. Pint conforme.

## Autorización supervisora de devoluciones del portal

31/12/2026, 02:58 Madrid · MOB-05 · Rama `codex/mobile-fase3/return-authorization` en Servidor_MONGE. Se conservaron los cinco archivos cedidos y se incorporó la base .29 completa `65adb63f`. Alcance en el contrato .42, cola exacta de Administración, autorización canónica de la solicitud anunciada y acuse recuperable.

DEC-001. Árbol cedido para el incremento con la base y los cambios previos conservados. La ventana y publicación se coordinan aparte.

DEC-002. Fijar primero el contrato, restaurar la paginación y cotejar la decisión y el recibo contra Web. Verificar en SQLite que la autorización deja intactas la llegada, la recepción, las existencias y las notificaciones.

OpenAPI .42 en `5939d0f2`, SHA-256 `c5de08abbfcb3be76de3b40ee8363c089cb3c7d7ec76c69fd735b491d8eac13c`, con 137 operaciones. La base incluye `8d66dbfb`, corrección UTC de la .29. `returns.authorize` habilita los pares explícitos vigentes con `WMS_MOBILE_LAB_RETURN_AUTHORIZATION`. La cola pagina hasta la 1000 y exige ambos componentes del filtro cuando se selecciona una pareja. El cotejo vincula las líneas reales, el estado y la expedición al expediente de portal sin llegada. `ReturnWorkflow::execute('authorize')` conserva una decisión de cliente ya requerida y graba el evento en WMS con el comprobante en la misma transacción.

Foco SQLite 7 pruebas y 221 aserciones. Acredita una autorización y su acuse propio tras otra sesión y tras llegar la devolución, un 409 para un segundo intento y para una línea modificada con la misma cantidad total, paginación, bloqueo de solicitud Web o llegada previa, y reversión al fallar el evento. Stock, movimientos y entradas quedan íntegros al autorizar, y las verificaciones de Mail, Notification y Queue se mantienen en cero. Pint conforme. La ventana HTTPS/MySQL queda para coordinación.

## Asignación supervisora de una tarea de recepción

31/12/2026, 02:46 Madrid · MOB-05 · Rama `codex/mobile-fase3/task-supervisor-assignment` en Servidor_MONGE. Se conservó la implementación parcial y se incorporó la base .28 completa `e0c9d4c4`. Alcance en el contrato .41, lista de operarios por pareja, primera asignación canónica y comprobante recuperable.

DEC-001. Árbol cedido a esta tarea, con cambios de partida conservados. La ventana y publicación se coordinan aparte.

DEC-002. Fijar primero el contrato, validar la versión y los ámbitos, y verificar en SQLite un solo evento de asignación, sin arrendamiento de tarea ni cambios de entrada o inventario.

OpenAPI .41 en `936de789`, SHA-256 `224aa3e66821de15d2871c188ce0460a6eee991a5be28c11994ecd03dc9696f9`, con 134 operaciones. `tasks.supervisor.assign` muestra las parejas vigentes con ámbito explícito. La lista de hasta 25 candidatos por página contiene id y nombre. El servidor revalida el operario y su pareja al ejecutar el comando. La variante Mobile limita `assign` a la primera asignación de una tarea de recepción pendiente. La Web conserva el ciclo de liberar y volver a asignar.

SQLite 23 pruebas y 493 aserciones de tareas y recepción. Coteja dos supervisores ante la misma versión, lista paginada, cambios de ámbito y operador, denegación de una entrada cancelada, un único evento de asignación, comprobante del autor en otra sesión, y reversión al fallar la auditoría. La reasignación Web posterior conserva el comprobante original. La tarea queda pendiente sin arrendamiento de dispositivo y las entradas y el inventario permanecen iguales. Pint conforme. Queda la ventana HTTPS/MySQL coordinada.

## Liberación supervisora de una cuarentena ordinaria

31/12/2026, 02:32 Madrid · MOB-05 · Rama `codex/mobile-fase3/quarantine-release` sobre `8d2e4999` en Servidor_MONGE. Alcance en el contrato .40, el perímetro de Administración, el cotejo de una partida ordinaria y su comprobante recuperable. La operación existente `ReceiptQuarantine::release` cambia el estado de la partida bajo los bloqueos canónicos y registra un movimiento `UNBLOCK`.

DEC-001. Árbol auxiliar sobre base exacta. La ventana, publicación y despliegue quedan fuera de este encargo.

DEC-002. Fijar primero el contrato, luego verificar el cotejo bajo los bloqueos de WMS, el acuse por pareja y actor y la conservación de cantidad y ubicación. Ensayo con datos sintéticos en SQLite en memoria.

OpenAPI .40 en `faaa6cff`, SHA-256 `06c3571383e41c03935d157ec38806be3d447ccd9975f4da693c67a890f0097b`. `receipts.quarantine.release` se anuncia solo a Administración con pareja vigente, caso retenido visible o acuse propio. Requiere el grupo LAB, `WMS_MOBILE_LAB_RECEIPT_QUARANTINE_READ` y `WMS_MOBILE_LAB_RECEIPT_QUARANTINE_RELEASE`. `ReceiptQuarantine::release` verifica la precondición Mobile después de adquirir los bloqueos canónicos y antes de escribir. El recibo móvil se liga al mismo movimiento y correlación de la auditoría WMS, sin migración nueva ni proyección del motivo.

La regresión aislada incluye liberación única de seis unidades, cero delta en cantidad y ubicación, conservación de una partida retenida de control, recibo histórico propio, retirada de pareja, 409 de precondición o doble intención, y exclusión de devoluciones, traslados y zonas acreditadas. Un fallo de auditoría revierte caso, partida, movimiento y recibo. La ventana MySQL/HTTPS corresponde al ensayo coordinado posterior.

30/12/2026, 11:30 Madrid · Paquete C, Backend Mobile · rama `codex/mob-07/placement-reader`, base aislada `d0de3d84`.

MOBAPI-07-01 · Comprobación de destino por código para una partida visible. La API y el contrato añadirán una consulta autenticada con autorización vigente por cliente y nave, catálogo canónico de INC-004.1 y decisión del servicio de capacidad existente. La consulta admite partidas pendientes de ubicación en su nave y reubicaciones entre naves autorizadas. No confirma un traslado ni reserva capacidad.

Archivos reclamados: controlador Mobile de ubicación, rutas de lectura, capacidad de identidad móvil, OpenAPI, fixture y pruebas focales. La integración consumidora, el ensayo MySQL/HTTPS y las pruebas con terminal tienen coordinación independiente.

DEC-001. Continuar en el árbol aislado de Servidor_MONGE. DEC-002. Registrar pruebas, SHA, límites y primer paso siguiente. Primera acción: implementar la consulta de código y verificar permisos y resultados en el entorno de pruebas aditivo.

## Consulta de ubicación y reubicación preparada

OpenAPI `1.4.0-lab.1`, 26 operaciones, revisión de protocolo 1. `GET /stock/{stockId}/placement` recibe un código de etiqueta del diseñador y una nave de destino opcional. La pareja cliente/nave de origen y la de destino se autorizan con TaskAccess. Solo la nave de origen puede ubicar la partida SIN UBICAR. El catálogo conserva la selección canónica de INC-004.1 y evita que un código compartido entre naves se resuelva fuera de la nave autorizada. Un destino con acreditación exclusiva de otro cliente permanece oculto.

OperationalCapacity comprueba la partida física completa sin reservar espacio. El estado `review` identifica mediciones o datos sin acreditar. El estado `eligible` describe la capacidad observada, que puede cambiar antes de una operación. La consulta omite cantidades de otros clientes, credenciales, documentos y fuentes internas de las medidas. Las restricciones transaccionales del traslado, como la identidad de la partida destino, una preparación ya iniciada o la cuarentena, se aplican en sus circuitos de escritura.

Evidencia local: SQLite aditivo, 15 pruebas y 177 aserciones. Los casos cubren rol, titular y delegado, cliente incorrecto, dos naves con el mismo código, baja de ámbito y sesión, SIN UBICAR, destino actual, ubicación retirada o inactiva, código inválido, capacidad acreditada, pendiente y bloqueada. Una etiqueta histórica válida del registro canónico se puede consultar por el código que conserva impreso. El foco de capacidad y perímetro del WMS también pasó. Pint, SwaggerParser y Ajv estrictos conformes. Las pruebas SQLite sustituyen únicamente los dos middleware que requieren MySQL/TLS y conservan la autenticación móvil real.

Recorrido MySQL/HTTPS acreditado en `61c2f6c7`, 2/2 casos. Las acciones `PlacementFixture` y `TestPlacement` conservan el mutex del recinto. La primera verifica la identidad MySQL y añade solo la ubicación ficticia `MOB-F3-PLACEMENT`. La segunda usa CA privada y los usuarios sintéticos existentes. La API devolvió `200 review/capacity_pending` para el destino y el mismo stock antes y después. Los casos rechazados verificaron CA, revisión, rol y ámbito. Evidencias `placement-fixture.txt` y `placement-http.txt` en los registros de Fase III del recinto.

## Matriz de los siguientes circuitos

| Circuito | Regla y cobertura WMS localizadas | Extensión Mobile pendiente |
|---|---|---|
| Turno y tareas | ShiftBoard, TaskAccess y TaskCommands. OperationalTaskAssignmentTest prueba reclamo, latido, expiración, reconexión y conciliación. | La cola de recepción ya existe en Mobile. Extender lectura en una pareja cliente/nave autorizada, con filtros y permisos del turno, antes de abrir nuevas acciones. |
| Recepción | PdaReceipt, GoodsReceiptConfirmationService y Mobile ReceiptConfirmationController. GuidedPdaReceiptTest y GuidedPdaReceiptConcurrencyTest cubren el circuito guiado y las carreras WMS. | Extender la lectura de recomendaciones y diferencias con esas reglas. La API de Mobile ya tiene confirmación y recibo para el circuito acotado. Cuarentena, etiquetas y series requieren ensayos Mobile propios. |
| Ubicación | StockPutaway y TaskCommands. StockPutawayTest y PutawayCapacityConcurrencyTest cubren la instrucción física, la última plaza, la confirmación y la reconciliación. | Exponer instrucciones solo de pilotos habilitados y de la asignación vigente. Deben verificarse confirmación, suspensión por pérdida de respuesta y recibo antes de abrir la escritura. |
| Reubicación | StockBatchRelocationService, StockRelocationController y OperationalCapacity. StockRelocationTest cubre el destino canónico, divisiones, límite de capacidad y conservación del saldo. | La comprobación de destino está disponible en este corte. Extraer de la operación web el comando de traslado completo con su movimiento y auditoría, conservando el contrato web. La futura mutación móvil necesita recibo atómico y carreras sobre la misma partida. |
| Preparación | GuidedPicking, GuidedPickingQueue, PickingWaves y StockAvailability. GuidedPickingTest y GuidedPickingConcurrencyTest prueban prioridad, confirmación y reservas competidoras. | Preparar lectura de la cola y del siguiente paso asignado respetando el indicador de picking y la nave. Conservar reservas, faltas y handoff hasta acreditar comandos Mobile. |
| Packing | PackingStation, PackingRecipientChecks y el perfil existente por cliente/nave. PackingStationTest prueba dos bultos, cantidades y entrega a expedición. | Lectura del handoff según perfil habilitado. Crear o consolidar bultos exige acreditar el circuito móvil de preparación y escaneo. |
| Inventarios | BlindStockCount y StockInventorySessionService. BlindInventoryCountTest y BlindInventoryConcurrencyTest cubren primera y segunda lectura, permisos, reservas y conciliación concurrente. | Servir solo asignaciones de la nave y los campos ciegos. Mantener la aprobación administrativa separada del recuento en Mobile. |
| Expedición | GoodsDispatchWorkflowService, DispatchManifestWorkflow y PdaDispatchLoading. ManualBoxDispatchTest y PartialDispatchClosureWithDecaTest cubren cajas, series, parcialidad y dos viajes. | Preparar el resumen de carga asignada aplicando el ámbito actual. Ninguna confirmación móvil hasta demostrar idempotencia, recibo y conciliación del descuento, sin documentos oficiales. |

30/12/2026, 11:54 Madrid · Paquete C, preparación de reubicación completa en `codex/mob-07/relocation-command`, base `985398ca`. Archivos reclamados: servicio StockBatchRelocationService, controlador web y este expediente. Extraer la transacción web existente como comando reutilizable, con las reglas de validación y la navegación web actuales. El contrato de escritura Mobile se estudia en este expediente.

### Comando web de reubicación completa

`StockBatchRelocationService::relocateWhole` ejecuta la misma transacción del controlador web y devuelve el movimiento que se acaba de registrar. El formulario sigue autorizando el rol, comprueba cliente, referencia, partida física, destino canónico y distinto del origen, y usa los IDs del movimiento en la redirección. Localizadores del corte: `StoreStockRelocationRequest.php:21,74,248`, `StockRelocationController.php:77` y `StockBatchRelocationService.php:29,79,330,340`.

El servicio bloquea las ubicaciones en orden, luego las identidades y la partida. Relee la ubicación seleccionada y el origen vigente, comprueba SIN UBICAR, cuarentena y picking guiado, vuelve a evaluar el espacio acreditado y rechaza colisiones de identidad. La escritura cambia ubicación y libera el campo de nave de SIN UBICAR. Conserva el ID de partida, el saldo, palés, picos y reservas. El movimiento de traslado y la auditoría se graban con la misma correlación. `InventoryMovementService.php:19,72,166` conserva la traza de unidades logísticas y programa la evaluación de alertas solo tras commit. El reparto de partidas conserva su circuito específico.

Verificación SQLite aditiva de la ruta habitual y de sus servicios existentes, 48 pruebas y 460 aserciones. Cobertura de traslado completo, reparto, colisión, reserva de unidades identificadas, filtro canónico, límites de ubicación, ubicación guiada y consulta Mobile de capacidad. Pint conforme. La primera pasada detectó cinco vistas sin manifiesto Vite. El worktree reutilizó el artefacto web acreditado del PR porque los recursos, configuración y dependencias de Vite coinciden. El foco completo posterior aprobó. Evidencia local `relocation-command-tests.txt` de Fase III.

### Propuesta de recibo atómico para una futura mutación Mobile

1. Ampliar la lectura de la partida con una precondición opaca obtenida del origen y del estado registrado en una captura consistente. Incluir identidad de la partida, cantidades, composición y el último ID de movimiento, para detectar cambios aunque una partida haya vuelto al origen en el mismo segundo. Revalidar la precondición bajo el bloqueo de la escritura. El código escaneado y una recomendación de capacidad pueden ayudar al operario a elegir, mientras la transacción vuelve a consultar el catálogo y aplica la admisión vigente.
2. Entrada propuesta `POST /stock/{stockId}/relocations`, con UUIDv4 en `Idempotency-Key`, destino canónico y precondición de origen. Primera versión de partida completa, con sus cantidades calculadas del registro bloqueado. Someter la pareja de origen y la de destino a TaskAccess con permisos actuales, y preservar la nave de SIN UBICAR. Mantener el rol requerido y la ausencia de permisos de delegado. Revalidar la sesión bajo bloqueo de actor y sesión con el patrón de MobileSessionService antes de intervenir inventario. Exponer el acceso bloqueado sin convertir la familia de sesión en propietaria del recibo, para que el mismo usuario autorizado pueda recuperarlo tras entrar de nuevo.
3. Reservar el UUID único en `mobile_operation_receipts` dentro de la misma transacción que el traslado. Guardar la huella del contenido normalizado y acotado, el actor, el cliente, la nave de origen y el tipo de operación `stock.relocate`. Añadir un vínculo nullable y único al movimiento de inventario para este tipo de recibo mediante una migración aditiva exclusivamente de laboratorio. El movimiento identifica la nave y ubicación histórica de ambos extremos. Conservar el circuito existente de confirmación de entradas. Sus referencias son `ReceiptConfirmationController.php:71,122,204`, `MobileSessionService.php:165,172`, `TaskAccess.php:36` y la migración `2026_12_30_103500_create_mobile_operation_receipts.php`.
4. Antes de llamar al comando de traslado, incorporar una revalidación del ámbito, origen, destino y precondición entre los bloqueos canónicos y el `update`. El comando web actual sigue usando su validación de formulario. La futura entrada Mobile debe compartir el mismo movimiento y auditoría con el adaptador, almacenando su ID junto a `completed_at` antes de confirmar la transacción. Cualquier error revierte el stock, el movimiento, la auditoría y el recibo de forma conjunta. El retorno recuperado identifica el traslado registrado, no el estado actual de la partida.
5. Si el mismo usuario repite UUID y contenido, revalidar el ámbito histórico de las dos naves y devolver el mismo recibo sin ejecutar de nuevo. UUID con contenido distinto da 409 al titular autorizado. Usuario, cliente o nave no autorizados reciben 404 indistinguible. Consultar el recibo por GET autenticado con la misma política y mantener el UUID en el registro seguro del terminal para pérdida de respuesta. Una ausencia no demuestra por sí sola que el traslado se pueda repetir. La recuperación de Mobile conserva el estado incierto hasta obtener evidencia.

### Puerta de integridad pendiente

- MySQL real de laboratorio: dos conexiones con el mismo UUID y contenido producen un único movimiento y recibo. Dos UUID y precondición iguales sobre la misma partida producen un solo traslado. Cambio de origen, nueva reserva de preparación, destino retirado o saturado y ajuste concurrente agotan la transacción sin efectos parciales.
- Comparar stock físico, palés, picos, etiquetas, series, saldo reservado y preparado, inventario por nave, auditoría y un único traslado con delta total cero. Incluir la última capacidad de un destino compartido y el traslado de SIN UBICAR dentro de su nave.
- Cubrir pérdida de respuesta tras commit, recuperación después de cerrar e iniciar sesión, rol o ámbito revocado, cambio de usuario y rollback forzado antes de grabar el recibo. El flujo y el contrato de reubicación Mobile permanecen propuestos hasta acreditar estos casos.

### Candidata aislada de reubicación Mobile

30/12/2026 · Rama `codex/mob-07/relocation-confirmation` desde `8c7afca6`. La candidata conserva las rutas y el contrato publicados. En procesos dedicados que declaren `WMS_MOBILE_RELOCATIONS_LAB_ENABLED=true`, la identidad de personal autorizado ofrece `stock.relocate`. La lectura existente añade `relocationPrecondition` solo para una decisión de capacidad disponible. El recibo y la ruta de escritura responden como no disponibles cuando el indicador está apagado.

`POST /stock/{stockId}/relocations` exige `Idempotency-Key` y un cuerpo JSON exacto con `clientId`, `originWarehouseId`, `originLocationId` (admite null para SIN UBICAR), `destinationWarehouseId`, `destinationLocationId` y `precondition`. Los identificadores son enteros positivos. La respuesta se puede consultar por `GET /stock/relocations/{key}` con otra sesión del mismo usuario mientras mantenga las dos parejas autorizadas. La respuesta identifica el movimiento, su correlación y sus extremos históricos. El contrato de la candidata activa no incorpora estos cambios.

La precondición liga actor, stock, origen, cantidades, composición, último movimiento y destino. Se compara bajo los bloqueos del traslado usando el estado vigente. La operación exige admisión acreditada en la transacción y conserva las restricciones de cuarentena, pilotaje y picking. El UUID, la relación al movimiento, actualización de stock, auditoría correlacionada y fecha del recibo se confirman juntos. Los fallos de validación o auditoría revierten la transacción. No se repite una escritura para recuperar su resultado.

Verificación SQLite aditiva de la mutación candidata, la consulta de destino, la ruta web, reservas, capacidad y perímetro móvil. 54 pruebas y 490 aserciones. Se comprobó el flag apagado, replay con la misma clave, sesión nueva, otro usuario, retirada de permiso en cada nave, cambio de stock y de capacidad, SIN UBICAR dentro de su nave y rollback completo al inducir un fallo de auditoría. La evidencia está en `relocation-mobile-tests.txt`. Las carreras simultáneas y la recuperación HTTPS corresponden a la siguiente ventana MySQL exclusiva.

### Puerta MySQL preparada para un recinto exclusivo

La migración `2026_12_30_120000_attach_mobile_relocation_movement.php` es aditiva y solo admite SQLite efímero o el MySQL marcado de Mobile. El entorno de esta ejecución conserva sus procesos y datos. Para la prueba HTTP, reservar una ventana de procesos y datadir de ensayo exclusivos con la misma identidad exigida por MobileLabBoundary y una CA privada. En los procesos de ensayo, pasar el indicador de reubicación, `WMS_MOBILE_RELOCATION_ISOLATED_UUID` del motor dedicado y un valor nuevo `WMS_MOBILE_RELOCATION_COHORT` con forma `RL` seguida de 8 a 12 dígitos hexadecimales en mayúsculas.

Después de preparar la base sintética usual, invocar `Database\Seeders\MobileRelocationLabSeeder` con el iniciador aislado. El seeder comprueba el marcador SQL y el UUID exacto antes de crear cuatro ubicaciones acreditadas y tres referencias de un palé de siete unidades, incorporadas por el servicio real de recepciones. Ante una cohorte repetida detiene el ensayo y conserva sus datos. El guion `tests/Support/mobile-relocations-http.test.mjs` exige `WMS_MOBILE_RELOCATION_ISOLATED_HTTP=1` y la misma cohorte. Ejecutarlo desde el Backend aislado con la CA y las identidades sintéticas. Comprueba la respuesta única para dos peticiones con el mismo UUID y la exclusión de una segunda operación con otro UUID y la misma precondición de origen. El caso de pérdida de respuesta descarta la primera contestación confirmada y la resuelve por GET autenticado antes de otro envío. La auditoría posterior `tests/Support/mobile-relocations-audit.php` usa solo lectura, con los mismos marcadores de cohorte y motor. Coteja los movimientos de recepción, un traslado con delta cero por referencia, un recibo por traslado, misma correlación en auditoría y cero recibos adicionales.

30/12/2026, 12:20 Madrid. Puerta MySQL y HTTPS ejecutada mediante el opt-in temporal autorizado en el recinto móvil. Cohorte `RL546E69A5`, corte de ensayo `712691fa`, 3/3 casos. Se acreditó un recibo idéntico con dos peticiones simultáneas del mismo UUID, una única confirmación de dos UUID que compartían origen (409 de precondición para la segunda operación), y recuperación autenticada de la primera respuesta perdida desde una familia nueva, sin repetir el POST. El auditor SQL cotejó los tres orígenes y destinos, 21 unidades conservadas, un movimiento delta cero y un recibo con auditoría correlacionada por partida.

Antes del corte aprobado, `RLD0FB2169` rechazó el fixture sin factor de palé y activó el retorno automático. El fixture corregido usó el flujo canónico de palés completos en una cohorte nueva. El cierre restauró `21264e7da0dcd149e3afb2d9623d67fba8480d25`, comprobó TLS y salud HTTP 200 en ambos procesos web, ausencia de `stock.relocate` y POST 404. MySQL mantuvo el PID 19260. Se conservan la migración aditiva y las partidas sintéticas. Evidencia `relocation-window-RL546E69A5.txt`, SHA-256 `7d69c22ca3306314b37d9623623e0219c2e4c8e8e24aaffecfe78eb76b455767`. Esta ventana no prueba la operación móvil en la interfaz ni la aceptación física.
Siguiente paquete P1. Lectura de la cola de ubicación guiada en una pareja cliente/nave con piloto abierto. Una tarea `putaway` aún no se puede reclamar desde Mobile, por lo que este paquete se limita a resumen y estado de asignación. Los contratos de toma y latido de tareas de recepción se conservan. Los controles de carrera de los circuitos web citados son evidencia de la base WMS y deben repetirse en la puerta de cada mutación Mobile.

30/12/2026, 11:47 Madrid · Paquete C, rama `codex/mob-07/putaway-queue`, base `985398ca`. Archivos reclamados: TaskController y rutas móviles de tareas, MobileAccess, PutawayPilot, OpenAPI y prueba focal. La configuración del recinto en uso conserva el piloto deshabilitado. La primera verificación del indicador se realiza en la configuración efímera de SQLite.

### Contrato y alcance de la propuesta

`GET /tasks/putaway` en OpenAPI `1.7.0-lab.1` conserva la revisión 1. Usa la pareja autorizada de cliente y nave propietaria. La lectura requiere el piloto habilitado y una pareja sin cierre operativo. La página reutiliza prioridad, criterios de disponibilidad, paginación y estado de asignación de TaskCommands. La cola excluye tareas cerradas, reposición y tareas sin registro canónico de ubicación. Solo la familia móvil vigente del operario ve el identificador de su propia asignación.

El estado de seguimiento no incluye origen, destino, unidad logística, lotes, pasos físicos ni autorización de traslado. Mantener el contrato `1.6.0-lab.1` para la candidata activa. La propuesta vive en su rama local hasta que se decida incorporarla e importar un blob único en Mobile.

### Verificación y activación optativa de ensayo

SQLite aditivo, 16 casos y 334 aserciones. Los ensayos incluyen piloto apagado y cerrado, pareja ajena o compartida, titular y delegado, prioridad, paginación, acceso desde otra familia, reposición excluida y preservación de stock y asignación durante la consulta. También se comprobó que la mutación de tareas de recepción descarta un identificador de ubicación. Se reutiliza PutawayFixture para las lecturas sobre tareas registradas por el servicio real. Pint conforme.

- Ensayo local repetible: establecer `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `WMS_QA_MOBILE_ADDITIVE=1` y ejecutar `php vendor/bin/phpunit tests/Feature/MobilePutawayQueueTest.php`. Solo el caso de prueba cambia `wms.putaway_laboratory` en memoria y lo prueba también apagado.
- Ensayo HTTPS futuro: coordinar un proceso y esquema MySQL sintéticos exclusivos del piloto. Pasar `WMS_PUTAWAY_LABORATORY=true` únicamente en el entorno de esos procesos y verificar la marca de laboratorio antes de sembrar dos tareas con PutawayFixture adaptada. El iniciador actual depura variables ajenas y el recinto de la candidata conserva el indicador apagado. Cotejar una página por operario, otra familia del mismo usuario, Administración, nave incorrecta y piloto cerrado. Tomar instantáneas de movimientos y compromisos de capacidad antes y después.
- Puerta siguiente: antes de mostrar instrucciones físicas, ensayar el reclamo desde una familia Mobile autorizada, seguridad de una asignación de otra terminal, expiración e instrucción pendiente de reconciliación. Antes de abrir cualquier confirmación, repetir idempotencia, concurrencia MySQL y conciliación de stock para el circuito Mobile.

## 30/12/2026 · Variante agrupada de laboratorio

DEC-001. Rama aislada codex/mobile-fase3/backend-agrupado desde 18f2bf54. El recinto activo conserva su corte de retorno. El WMS remoto main d70dd14b incluye INC-005 sobre la base INC-004.2 ya incorporada. La variante agrupada prepara reubicación con historial, ubicación guiada, borradores de titular y bandeja. La capacidad de ubicación devolverá únicamente parejas cliente/nave exactas y autorizadas.

DEC-002. Registrar resultados antes de activar la ventana. Primera acción exacta. Integrar d70dd14b en este árbol, contrastar las migraciones aditivas, aplicar guardas del perfil y validar el arnés contra SQLite efímero. Preparar después la lectura de recuentos en un commit separado.

## Ventana conjunta de Agenda e inventario ciego

2026-12-30 18:48 Madrid. DEC-001. Iteración aislada codex/mobile-fase3/agenda-blind-window desde d9127c1e. Preparar el fixture sintético, el callback y la conciliación de solo lectura bajo el lanzador agrupado. El recinto requiere coordinación antes de montar esta variante.

DEC-002. Primera acción exacta. Reutilizar las reglas de Booking y BlindStockCount, fijar los identificadores de prueba y verificar en SQLite en memoria el alcance, el retorno y la preservación de lecturas. El ensayo HTTPS queda sujeto a la coordinación exclusiva del recinto.

El modo `-AgendaBlind` conserva las guardas, migraciones y retorno del lanzador agrupado. Genera dos bookings sintéticos de clientes distintos y dos recuentos con asignaciones cruzadas en una nave temporal, sobre una recepción canónica de 17 unidades. El smoke HTTP valida ámbito y datos ciegos. El auditor comprueba que las únicas entradas de auditoría de inventario son las altas del fixture y que no hubo lecturas, decisiones, movimientos posteriores ni sincronización de calendario. El cierre cancela los bookings, retira dos ámbitos y desactiva al recounter sintético. Se conservan las evidencias del recuento.

SQLite efímero: 7 pruebas, 93 aserciones. Incluye la denegación cruzada, el cierre y detección de una lectura añadida deliberadamente en el test. Siguiente acción exacta. Coordinar una cohorte nueva y ejecutar `mobile-grouped-window.ps1 -Mode Window -AgendaBlind -GroupCommit <sha> -GroupCohort <cohorte>`. Puede añadirse `-ConsumerScript` para Firefox. El smoke HTTP y la auditoría se ejecutan sin callback.

## Planificación de picking en solo lectura

2026-12-30 18:57 Madrid. DEC-001. Rama aislada codex/mobile-fase3/picking-planning desde 195f8181. Preparar una lectura de preparaciones activas por pareja autorizada y por asignación, reutilizando GuidedPickingQueue. Mantener el indicador de picking del WMS y el perfil agrupado del laboratorio.

DEC-002. Primera acción exacta. Añadir la vista de cola y su contrato con pruebas SQLite sobre GuidedPickingFixture. La activación en un proceso HTTPS se coordina después del ensayo aislado.

OpenAPI 1.8.0-lab.4. GET /tasks/picking sirve una página de preparaciones activas por pareja exacta, con prioridad, ubicación siguiente y carga según GuidedPickingQueue. Almacén ve sus asignaciones y Administración/Dirección los datos de las parejas autorizadas. El historial, el detalle físico y las escrituras quedan en su circuito WMS. La API y la capacidad requieren ambos indicadores de laboratorio.

SQLite efímero sobre INC-004.3: 11 pruebas y 398 aserciones de picking móvil y PDA, ubicación y ventana conjunta. El modo opcional -PickingPlanning de -AgendaBlind añade una preparación sintética de nueve unidades, verifica lectura y asignación en el smoke HTTPS, preserva stock y reserva durante el callback y cancela el pedido con liberación de reserva al cerrar. Foco del fixture y lector: 6 pruebas y 66 aserciones. Primera acción exacta. Coordinar cohorte nueva y repetir el Plan de migraciones antes de abrir la ventana con ambos flags. La comprobación HTTPS queda pendiente.

## MOB-08 · Lectura de Packing en la ventana agrupada

El opt-in -PackingRead requiere -AgendaBlind y admite -BlindCapture. Antes de abrir una cohorte nueva, comprobar el Plan y el corte aprobado. El lanzador habilita WMS_MOBILE_LAB_PACKING_READ en los procesos de la ventana junto con el ámbito agrupado.

El fixture crea dos naves del mismo cliente sintético Aurora y concede al primer operario solo la primera y al segundo solo la segunda. PackingStation crea ambos trabajos. El primero tiene ocho unidades y un único bulto con tres, de modo que restan cinco. La prueba HTTPS comprueba lista, detalle, acceso cruzado denegado y cuenta cliente sin permiso de Packing. El mismo pedido titular se puede consultar por el flujo de Pedidos cuando esté incluido en el consumidor.

Variables para Firefox: MAXIMO_LAB_PACKING_ID, MAXIMO_LAB_PACKING_OTHER_ID, MAXIMO_LAB_PACKING_REFERENCE, MAXIMO_LAB_PACKING_OTHER_REFERENCE, MAXIMO_LAB_PACKING_CLIENT_ID, MAXIMO_LAB_PACKING_WAREHOUSE_ID, MAXIMO_LAB_PACKING_OTHER_WAREHOUSE_ID, MAXIMO_LAB_PACKING_PARCELS, MAXIMO_LAB_PACKING_REMAINING_UNITS, MAXIMO_LAB_ORDER_ID y MAXIMO_LAB_ORDER_REFERENCE.

El auditor compara una huella de partida de la cohorte con las filas al terminar. Comprueba perfiles, ámbitos, trabajos, bultos, pedidos y líneas, artículos, stock, salidas, reservas, movimientos y auditoría del pedido. En el cierre retira los ámbitos y desactiva los perfiles. Si la huella se conserva, cancela los dos pedidos sintéticos y guarda los bultos. Si cambió, reserva los pedidos para conciliación.

## Confirmación móvil de packing por unidades

El indicador `WMS_MOBILE_LAB_PACKING_CONFIRM` habilita `packing.confirm` con lectura de packing en el recinto agrupado. La precondición identifica un trabajo unitario pendiente con bultos activos y saldo cero. La transacción verifica la pareja vigente, los bultos y la última reapertura antes de cerrar con `PackingStation`. El comprobante, el cierre y la auditoría se guardan juntos. El mismo operario puede recuperar el comprobante mientras conserve su ámbito, incluso si se reabre el trabajo.

El cierre termina en `packed`. La carga y la expedición continúan en sus circuitos WMS.

El ensayo agrupado requiere `-AgendaBlind -PackingRead -PackingConfirm` y un `-ConsumerScript` en WORKTREES. Usa una cohorte sintética nueva, separada de `-PackingParcel`. El fixture deja dos bultos canónicos de tres y cinco unidades en el primer trabajo. El smoke HTTP valida la pareja, ambos bultos y la precondición. El lanzador proporciona `MAXIMO_LAB_PACKING_CONFIRM_E2E=1`, `MAXIMO_LAB_PACKING_CONFIRM_JOB_ID` y `MAXIMO_LAB_PACKING_CONFIRM_REFERENCE` al callback. El mismo operario puede recuperar el comprobante tras descartar la respuesta y volver a iniciar sesión.

El auditor exige una única confirmación de `pending` a `packed`, su comprobante y auditoría con la misma correlación, el saldo cero y ambos bultos originales. Verifica la huella de las otras filas y ausencia de modificaciones de manifiesto, carga, expedición, existencias y reservas. Si el callback no arranca, se verifica la huella inicial. El cierre retira los ámbitos y perfiles sintéticos y conserva las evidencias del trabajo confirmado. El plan puede verificarse en `-Mode Plan`; el ensayo real queda pendiente de coordinación.

## Cotejo de carga de expediciones

`dispatch-loading.read` anuncia las parejas vigentes de Almacén cuando está activo `WMS_MOBILE_LAB_DISPATCH_LOADING_READ`. La cola muestra vehículos abiertos con unidades adscritas. El detalle pagina sus salidas y el cotejo comprueba si el código pertenece al manifiesto y si la PDA ya lo verificó. El estado distingue lecturas completas y firma registrada.

La escritura de `DispatchManifestWorkflow::scan()` exige el dispositivo acreditado en `PdaIdentity`, su PIN, sesión y pareja. La instalación Mobile requiere ese vínculo para registrar lecturas en el WMS. El cotejo disponible usa la normalización del WMS y consulta un solo código.

La ventana `-AgendaBlind -DispatchLoadingRead` añade una cohorte nueva de carga. El fixture asocia dos salidas al vehículo A por DispatchManifestWorkflow. Una matrícula de 10 unidades queda leída mediante la PDA sintética habilitada, y un bulto de cinco unidades queda pendiente. El vehículo B conserva otra nave y otro operario autorizado. El smoke HTTP coteja ambos estados y la denegación de una unidad del otro vehículo. El callback Firefox recibe el prefijo `MAXIMO_LAB_DISPATCH_LOADING_` con `E2E`, `CLIENT_ID`, `WAREHOUSE_ID`, `VEHICLE`, `OTHER_VEHICLE`, `REFERENCE`, `PENDING_CODE`, `VERIFIED_CODE` y `OTHER_CODE`, y `MAXIMO_LAB_FIXTURE_FILE`.

El auditor compara las asignaciones, los bultos, la prueba PDA, el inventario, las salidas y la auditoría con la partida inicial. Exige una lectura previa conservada, un bulto pendiente, cero movimientos y cero expediciones. El cierre revoca el terminal sintético por PdaIdentity y retira los cuatro ámbitos temporales.

## Faltante positivo en preparación

El opt-in `picking.shortage` usa el paso unitario emitido, la pareja y la asignación vigente para registrar la cantidad parcial con su motivo y abrir el faltante en WMS. La preparación queda en revisión. El comprobante se puede recuperar desde una nueva sesión con autorización vigente.

La variante `-AgendaBlind -PickingShortage -ConsumerScript` exige una cohorte nueva y crea `MOB-<cohorte>-PICK-SHORT` con nueve unidades reservadas. El consumidor `almacen` prepara seis y declara `Solo seis unidades encontradas`. Hereda las credenciales de archivo y la CA del recinto. Las variables `MAXIMO_LAB_PICKING_SHORTAGE_*` identifican la preparación, referencia, pareja, SKU, ubicación, lote, cantidades y motivo. El smoke verifica contexto, reserva y permisos antes del callback. La preparación completa de `-PickingExecute` conserva su fixture separado.

El auditor coteja pedido, líneas, stock, reserva y eventos. Exige un comprobante y un `PICK-SHORT` para tres unidades, con trazabilidad de actor y ubicación y cero trabajos de packing o expediciones. El cierre archiva la cohorte y retira sus ámbitos con la preparación y la reserva preservadas.

## Histórico operativo de inventario

`GET /inventory/movements` consulta el libro de Trazabilidad para Administración y Dirección cuando se activa `WMS_MOBILE_LAB_INVENTORY_MOVEMENT_HISTORY`. Administración usa sus ámbitos explícitos. Dirección global descubre naves del cliente y pares de naves compartidas acreditados por ámbitos activos.

El listado comprueba los extremos históricos conocidos, pagina por fecha y asiento y filtra por rango UTC y tipo. Proyecta el delta decimal exacto, referencia interna del artículo, naves y confianza de reconstrucción para conciliación.

El lanzador `-AgendaBlind -InventoryMovementHistory` exige una cohorte nueva. El fixture registra dos entradas por `GoodsReceiptConfirmationService` en dos naves nuevas del cliente sintético Aurora. Administración confirma y consulta la entrada A de 17 unidades. Dirección confirma y puede consultar la entrada B de 13 unidades. Las cuentas de Almacén reciben sus ámbitos aislados y sirven como control de denegación del histórico Mobile.

El smoke HTTPS comprueba ambos asientos exactos, el intervalo UTC, el filtro por tipo, el delta y la denegación de B para Administración. El callback recibe `MAXIMO_LAB_INVENTORY_MOVEMENTS_E2E=1` y los sufijos `CLIENT_ID`, `WAREHOUSE_ID`, `DATE`, `MOVEMENT_ID`, `TYPE` y `CONFIDENCE`, junto a `MAXIMO_LAB_FIXTURE_FILE`. Incluye los datos de B y ambos deltas para otros cotejos del ensayo.

La auditoría compara la huella de las entradas, sus asientos, las ubicaciones, el stock, los ámbitos, las reservas y la auditoría WMS. Exige dos asientos exactos, 30 unidades en conjunto y cero movimientos nuevos durante las consultas. El cierre conserva las entradas y retira los tres ámbitos sintéticos.

## Consulta de conciliación de faltantes

El lector `picking.shortages.read` permite consultar una referencia `PICK-SHORT` por pareja activa de Administración o Dirección. Reutiliza el perímetro de PickingExceptions y la marca administrativa de PickingShortageCounts. El recuento cerrado conserva su estado hasta que WMS registra la conciliación. La respuesta proyecta la referencia, las cantidades y el estado de conciliación.

La variante `-AgendaBlind -PickingShortageReview -ConsumerScript` prepara dos expedientes en parejas distintas. El principal usa la generación por referencia exacta, un recuento cotejado y la conciliación canónica. El control queda reportado. El auditor coteja expediente, reserva, inventario, pedido y recuento antes y después de las consultas.

## Cola de retenciones de entrada por pareja

00:01 Madrid · Backend Almacén · `codex/mobile-fase3/receipt-hold-reader` sobre `a37c801c`. Alcance en lectura móvil, habilitación optativa, OpenAPI y prueba focal. La vista de entradas e incidencias existente informa del albarán. ReceiptQuarantine conserva el caso por línea, la pareja y su estado. Primera acción exacta. Exponer casos ordinarios abiertos y contar unidades pendientes y contabilizadas mediante su identidad y permiso vigentes.

`receipts.quarantine.read` se habilita con `WMS_MOBILE_LAB_RECEIPT_QUARANTINE_READ` en el recinto agrupado. La cola usa la visibilidad vigente del albarán y de su pareja, coteja el caso de la línea y comprueba la partida bloqueada antes de incluirla en unidades retenidas. La vista conserva por separado el daño pendiente de contabilizar. Los totales cuentan los expedientes ordinarios abiertos y acreditados. El DTO se limita a referencias de albarán y línea, datos de artículo y ubicación, cantidad y fechas. OpenAPI provisional 1.8.0-lab.24 `7ae6e56d` e implementación `c8985d95`.

La variante `-AgendaBlind -ReceiptQuarantineRead -ConsumerScript` crea un cliente–nave con cuatro unidades pendientes y seis retenidas, y otro par de control con tres pendientes. Se usan el aviso, el albarán y la cuarentena canónicos. El smoke es de lectura y comprueba los dos pares y la denegación cruzada. El auditor coteja cantidades, expedientes, evidencia privada sintética, permisos, existencias y movimientos mediante la huella de partida. El cierre archiva los clientes sintéticos y retira sus ámbitos con la mercancía y sus expedientes conservados. SQLite efímero 13 pruebas y 302 aserciones. La ventana MySQL/HTTPS queda pendiente de coordinación.

## MOB-05 · Ubicaciones y ocupación por pareja

2026-12-31 00:17 Madrid. DEC-001. Dirección y Administración, rama aislada `codex/mobile-fase3/operational-location-capacity` desde `7fbda718`. Revisar el dashboard y el detalle de stock y añadir una lectura canónica de ubicaciones y capacidad con alcance vigente.

DEC-002. Primera acción exacta. Trazar C1 e INC-004, distinguir las cifras del cliente de la capacidad física de nave y verificar la consulta con datos acreditados y pendientes. El recinto no se abre y la rama queda local.

El panel `/executive` cuenta ubicaciones con existencias y unidades y el detalle `/stock/{id}/placement` evalúa un destino para una partida. La consulta nueva `GET /executive/location-capacity` añade la página de ubicaciones vigentes y sus cuatro ejes de capacidad, dimensiones, revisión y estado C1. Reutiliza `OperationalCapacity`, `OperationalOccupation` y `PalletCapacity`. Se pagina el catálogo en SQL y se calculan medidas solo para los identificadores de esa página.

OpenAPI `1.8.0-lab.26`. La capacidad `location-capacity.read` enumera parejas vigentes de naves dedicadas. La pantalla requiere Dirección o Administración con el permiso de capacidad de `VisualAccess`. Administración debe conservar el ámbito explícito. El Backend excluye las naves compartidas y comprueba existencias, matrículas activas y compromisos de terceros antes de devolver cualquier cifra de la pareja. El cálculo distingue el porcentaje observado, los límites acreditados, los ejes no aplicables y los datos pendientes mediante `null`. El compromiso de una calle se muestra por separado de su ocupación. Una ubicación reservada puede tener ocupación parcial y cero plazas disponibles para admitir otra carga.

Propuesta de cohorte HTTPS. Preparar una nave Aurora dedicada con dos calles sintéticas y un operador de Administración habilitado. Crear primero una entrada acreditada de 18 palés en una calle del Diseñador con 24 plazas. La lectura esperada es 18 ocupadas, 6 disponibles, compromiso cero y 75 %. La segunda calle representa stock histórico con factor registrado y sin conteo físico acreditado. Preparar su entrada antes de acreditar 24 plazas en el Diseñador y comprobar que la ocupación, disponibilidad y porcentaje siguen pendientes. Incluir una nave compartida con su pareja operativa de control para probar que queda fuera de esta consulta. Auditar que las lecturas conservan existencias, compromisos, movimientos y acreditaciones. Al cerrar, retirar los ámbitos temporales sin retirar ubicaciones ni stock. La propuesta requiere ventana coordinada.

Verificación SQLite en memoria, 18 pruebas y 178 aserciones. El foco prueba que solo se calculan las ubicaciones de la página, que la evidencia física pendiente conserva sus valores nulos y que un compromiso legítimo mantiene separado el número de plazas ocupadas. Tanto Administración como Dirección reciben 403 ante stock o compromisos de terceros, incluso al filtrar a una ubicación distinta dentro de la nave. Pasaron Pint, Swagger Parser y generación Ajv.

## Recepción física parcial guiada en Mobile

00:19 Madrid · Backend Almacén · `codex/mobile-fase3/guided-receipt-partial` sobre `7fbda718`. Se reclama ejecución de la recepción intacta por unidades, constancia de TaskCommands, capacidad, OpenAPI y prueba focal. La confirmación Mobile actual aplica cantidades pregrabadas. PdaReceipt acredita cantidad física y confirma en la transacción WMS. Primera acción exacta. Reutilizar ese comando en una tarea y albarán unitarios, con pareja, versión, asignación y precondición vigentes.

31/12/2026, 00:32 Madrid · OpenAPI provisional `1.8.0-lab.26` en `0c3afb14`, SHA-256 `7b9d83606510396423305cb46869c12f0043197c801b4bba561abb6c28128a12`. Los tres recursos se sitúan en `/tasks/{task}`. `GET /receipt-execution` requiere la tarea asignada. `POST /receipt-actions` reutiliza `start`, `start_step`, `confirm_step` y `close` de TaskCommands. `GET /receipt-operations/{key}` recupera el evento del actor en el par vigente desde una sesión nueva o con la tarea cerrada. La confirmación envía la precondición del paso instruido y la cantidad positiva escaneada hasta la declarada. La toma y el latido conservan sus rutas existentes.

Ambos indicadores son optativos en la variante agrupada: `WMS_PDA_GUIDED_RECEIPTS=true` y `WMS_MOBILE_LAB_GUIDED_RECEIPTS=true`. El primer caso comprende una línea y paso físico con aviso vinculado, por unidades intactas, sin series, factor de palé, fechas de vida útil, retención, devolución ni avisos. Reutiliza el artículo y lote de la captura PDA, valida que la etiqueta corresponde a la ubicación del albarán y usa el servicio canónico de stock. La validación de exceso sigue en WMS. `receivedUnits` es el total registrado en el aviso e incluye albaranes en revisión. `admittedUnits` es la cantidad aplicada. El evento de la tarea se confirma junto al saldo y vincula la evidencia del movimiento WMS.

SQLite efímero, 31 pruebas y 665 aserciones. El fixture `MobileGuidedReceiptFixture` crea aviso, albarán y tarea con una línea de 9 unidades, y prueba una admisión de 6 con 3 pendientes. Se verificaron repetición exacta de clave, cambio de intención, nueva sesión, cierre, permiso revocado, controles de etiqueta, lote y cantidad, precondición obsoleta y rollback integral al fallar el evento. Pint y `git diff --check` conformes. No se abrió el recinto. Primera acción exacta para la siguiente puerta: cotejar una sola confirmación y un movimiento desde el consumidor sobre una cohorte nueva.

La variante `-AgendaBlind -GuidedReceipt -ConsumerScript` prepara una tarea disponible sin operario ni asignación. Solo el navegador realiza la admisión. El proceso de ensayo fija 30 segundos de asignación y latido de 5, para permitir que el titular recupere el comprobante en una sesión nueva y tome de nuevo la tarea cuando venza la anterior. El auditor de solo lectura coteja aviso, tarea cerrada, un evento de confirmación y su movimiento de +6, stock disponible de 6 y saldo pendiente de 3. El cierre archiva el cliente sintético y retira sus ámbitos con stock y evidencias conservados. La regresión que ejercita también el auditor y el cierre dio 31 pruebas y 671 aserciones. Los dos indicadores de ejecución se aplican solo al opt-in de ventana. Faltan MySQL/HTTPS y Firefox.

DEC-001. Continuar en el Backend aislado de Servidor_MONGE. DEC-002. Preservar el corte activo y anotar las pruebas SQLite, HTTPS, el resultado del consumidor y el saldo auditado en ramas de trabajo antes de valorar su integración.

## Cohorte de capacidad por ubicación

DEC-002. Primera acción exacta. Trazar la acreditación del Diseñador y la confirmación de las dos entradas del fixture. Añadir opt-in al lanzador agrupado, smoke y callback Firefox, auditoría de solo lectura y retirada exacta de ámbitos. El recinto no se abre y la rama queda local.

La opción autónoma `-LocationCapacity` requiere una cohorte nueva y `-ConsumerScript`. El fixture crea un cliente exclusivo de la cohorte, dos calles en su nave dedicada y una nave compartida de control. Usa las cuentas sintéticas de Administración y Almacén y tres ámbitos temporales. Las recepciones canónicas aportan 180 y 30 unidades. El Diseñador acredita 24 plazas por calle. En la primera se acreditaron 18 palés, quedan 6 plazas y el porcentaje es 75 %. La segunda conserva la cantidad de producto con ocupación, disponibilidad y porcentaje pendientes. El compromiso es cero en las dos calles.

El smoke coteja HTTPS, filtro, dos páginas, la nave compartida y la denegación a Almacén pese a su ámbito. Firefox recibe los identificadores, las cuentas y los códigos `MAXIMO_LAB_LOCATION_CAPACITY_*`. La auditoría compara una huella de catálogos, ámbitos, existencias, matrículas, recepciones, movimientos, reservas, compromisos y auditoría operativa. El cierre archiva el cliente, retira los tres ámbitos y conserva el inventario y los eventos. Una segunda lectura HTTP comprueba la retirada antes de restaurar el corte estable.

Verificación aislada SQLite en memoria con 20 pruebas y 222 aserciones. El arranque de la ventana MySQL/HTTPS queda pendiente de coordinación.


## Discrepancias de recuentos cerrados para supervisión

31/12/2026, 00:39 Madrid · MOB-07 · Backend Almacén en `codex/mobile-fase3/inventory-count-discrepancies` sobre `6bb4a15c`. Reclamados el lector y rutas de inventario Mobile, proyección de comparación compartida con WMS, OpenAPI provisional 1.8.0-lab.28 y prueba focal. La vista `stock.counts.show` acredita Administración y Dirección. La API previa cubre exclusivamente la cola y escritura ciega de Almacén. Primera acción exacta. Consultar discrepancias decididas en un recuento ciego cerrado por la pareja viva cliente–nave, usando las lecturas de la versión final y el alcance operativo.

31/12/2026, 00:48 Madrid · El contrato provisional `1.8.0-lab.28` está en `dfcd9f92` y la implementación en `5dbc402f`. La capacidad `inventory-count-discrepancies.read` y las dos consultas `/inventory/count-discrepancies` requieren `WMS_MOBILE_LAB_COUNT_DISCREPANCIES_READ=true` en la variante agrupada. La API ofrece pares exactos con recuentos ciegos cerrados y líneas `adjusted` o `dismissed`. Cada registro coteja la pareja y el recuento asociados a la ubicación histórica de la línea. La comparación comparte el cálculo de la vista WMS y se limita a la versión vigente al cierre. El identificador de ajuste se acredita contra el movimiento del mismo recuento y línea en la pareja. Se omiten series, nombres de operarios, motivos libres e historial de versiones. El circuito ciego sigue limitado a su lectura de captura.

SQLite efímero, 25 pruebas y 369 aserciones, incluido el recorrido web de aprobación y el PDA. Validaciones en alcance revocado, roles, pareja ajena, almacén histórico inconsistente, estados abiertos, paginación, valor teórico ausente en la captura y visibilidad del único ajuste. SwaggerParser y Ajv estrictos conformes con 140 esquemas. El opt-in `-AgendaBlind -CountDiscrepancies -ConsumerScript` crea dos parejas sintéticas y dos recuentos cerrados mediante WMS. Administración recibe únicamente el par principal con ajuste de 24 a 18 unidades y delta −6. El otro recuento se cierra sin ajuste. El auditor coteja la huella de los recuentos, lecturas, permisos, existencias, movimientos y auditoría antes y después del consumidor. El cierre archiva las dos parejas sin retirar inventario ni evidencias. No hay migraciones nuevas. MySQL, HTTPS y Firefox quedan por acreditar en la ventana coordinada.

DEC-001. Continuar en el Backend aislado de Servidor_MONGE. DEC-002. Registrar pruebas de roles, SQL y compatibilidad del contrato. Primera acción exacta. Componer Backend y Mobile con el mismo contrato e invocar el opt-in con una cohorte nueva y el consumidor Firefox preparado.

## MOB-06 · Solicitud recuperable de devolución

2026-12-31 00:40 Madrid. DEC-001. Titular del portal y Administración, rama `codex/mobile-fase3/portal-return-request` desde `6bb4a15c`. Preparar una apertura móvil de expediente desde la expedición propia contabilizada y un comprobante que pueda recuperarse con una sesión posterior.

DEC-002. Primera acción exacta. Reutilizar la elegibilidad, el saldo y la idempotencia de ClientReturns. Separar el contrato provisional 1.8.0-lab.28 del código y comprobar el creador, cliente y autoservicio general vigente en los tres accesos. Verificar el cierre de piloto y delegados, las carreras de saldo, el comprobante tras pérdida de respuesta y la ausencia de cambios de stock y avisos. El trabajo queda local en un worktree independiente con datos sintéticos.

La opción `portal.returns.request` requiere el titular vigente y autoservicio general. El enlace parte del identificador de expedición propia. Las opciones usan las partidas expedidas de ClientReturns, excluyen reversiones y naves no acreditadas y solo calculan saldo para la página elegida. El alta reutiliza el cupo y la clave idempotente del WMS. La devolución y su evento se guardan en la misma transacción; el comprobante se reconstruye por clave, cliente e identidad creadora. La lectura del comprobante sigue disponible para esa identidad tras cambiar de sesión o evolucionar el expediente.

Se añadieron lecturas bloqueantes a las subconsultas de reversiones y solicitudes pendientes para obtener el saldo vigente si la sesión ya abrió una instantánea MySQL. SQLite cubre dos opciones leídas antes del alta, rechazos de saldo, el comprobante posterior, 404 cruzados y la conservación del inventario y los avisos. El caso nuevo de dos conexiones requiere el MySQL aislado de devoluciones.

La opción `-PortalReturnRequest` requiere cohorte nueva y callback. Siembra únicamente una expedición contabilizada de ocho unidades en el par principal y abre acceso temporal a cuatro cuentas sintéticas. La titular puede ver la partida y la delegada conserva solo la consulta. El smoke HTTP valida la expedición y el saldo inicial. Firefox puede descartar la respuesta de una única solicitud de una unidad, recuperar el acuse y acreditar el aislamiento de la delegada.

La auditoría compara la huella de partida de la expedición, sus líneas, existencias, movimientos, reservas, entradas, avisos y trabajos pendientes. Requiere un expediente, una línea y un evento `requested` de la titular para la expedición, un comprobante y saldo siete. El cierre archiva los clientes, desactiva las cuatro cuentas, revoca sus sesiones y conserva la evidencia. La regresión corta de los fixtures de consulta, piloto y alta pasó en SQLite con tres pruebas y 63 aserciones. La cohorte RL31DEC3211 confirmó la solicitud y el acuse en HTTPS/MySQL con Firefox.

## Concurrencia de solicitudes de devolución

2026-12-31 00:57 Madrid. DEC-001. Titular del portal y Administración, rama `codex/mobile-fase3/portal-return-request-race` desde `c8f5a335`. Preparar una prueba MySQL sintética independiente para acreditar que el saldo de devolución sigue vigente cuando dos conexiones tienen instantáneas de momentos distintos.

DEC-002. Primera acción exacta. Reusar la cohorte sintética de una expedición contabilizada de ocho unidades. Mantener una lectura repetible abierta, registrar seis unidades desde otra conexión y pedir tres desde la primera. Verificar que la primera ve todavía ocho en lectura inicial, rechaza la escritura de tres, conserva un único expediente y el saldo final es dos. Usar ambos identificadores de conexión, comprobar el esquema marcado y el UUID del laboratorio y preparar la opción de Plan sin arrancar el recinto.

La opción autónoma `-PortalReturnRequestRace` reutiliza el fixture optativo de devolución y habilita dos titulares distintos del mismo cliente sintético. Requiere una cohorte nueva. El ejercicio de una unidad con Firefox usa otra cohorte.

El ensayo valida el marcador, el nombre del esquema y el UUID en las dos conexiones; sus identificadores MySQL deben ser distintos. Una conserva una instantánea repetible con ocho unidades disponibles. La otra registra y recupera una única solicitud de seis. La primera mantiene la lectura antigua de ocho y recibe el rechazo de saldo al intentar tres. Tras cerrar la instantánea, el cupo es dos. La auditoría exige un expediente, un evento y el mismo comprobante, con la huella intacta de expedición, existencias, movimientos, reservas y avisos. El cierre y la restauración del recinto siguen el lanzador habitual.

La cohorte RL31DEC3212 confirmó el saldo en dos conexiones MySQL del recinto. SQLite verifica la cohorte, la regla 6 + 3 contra 8 y el rechazo de ejecución del guion fuera del MySQL marcado.

## Preparación guiada sucesiva de dos líneas

31/12/2026, 00:54 Madrid · MOB-07 · Backend Almacén en `codex/mobile-fase3/picking-multi` sobre `6a567a30`. Se reclama contrato provisional 1.8.0-lab.29, capacidad, ejecución Mobile y pruebas focales. TaskCommands protege el orden de los pasos físicos y GuidedPicking verifica las reservas y agrupa todas las líneas en una única entrega a Packing. Primera acción exacta. Exponer una preparación de dos pasos completos por unidades del mismo pedido y unir cada comprobante a su paso, versión y familia.

31/12/2026, 01:06 Madrid · Contrato provisional `1.8.0-lab.29` en `d86cf3ad`, SHA-256 `3ddbc12b0643df974a3f01fa34821a0893280f5a6c14189a09e652d22fe3929f`. Implementación `68f6d623`. La capacidad `picking.execute.multi` exige pareja vigente, el circuito de picking habilitado y `WMS_MOBILE_LAB_PICKING_MULTI=true`. El primer caso comprende dos líneas completas por unidades del mismo pedido, una reserva exacta y una partida distinta por línea. Se conservan las exclusiones de lotes incompatibles, series, matrículas, oleadas, continuaciones y procesos cruzados. Los recursos `multi-*` separan los comprobantes de paso del circuito de una línea. `issue` y `confirm` requieren identidad del paso, versión, asignación y escaneos según el acto. El comprobante conserva su paso aunque la tarea avance o cambie la familia.

TaskCommands conserva el orden obligatorio y bloquea un segundo paso físico simultáneo. GuidedPicking valida todas las reservas y PackingStation recibe un solo trabajo al cerrar ambos pasos completos. SQLite dio 26 pruebas y 717 aserciones, incluido el recorrido web. Se verificaron salto de paso y cierre prematuro, recuperación del primer recibo con otra familia, caducidad antes y después de emitir, reserva vencida, lote incorrecto, rollback del segundo recibo, rechazo de series y alcance retirado. Las 13 unidades reservadas permanecen íntegras. La auditoría acredita cero movimientos y cero expediciones durante el picking, tras descontar los dos movimientos de recepción que preparan la cohorte.

El opt-in `-AgendaBlind -PickingMulti -ConsumerScript` crea un pedido sintético con 9 y 4 unidades en artículos, lotes y ubicaciones separados. El consumidor es el único escritor de picking. La ventana limita la asignación a 30 segundos y el latido a 5. El auditor coteja los dos pasos, los comprobantes en orden, el único cierre, el trabajo de Packing y la huella intacta de existencias y reservas. El cierre archiva el cliente y retira sus ámbitos, con la evidencia y el stock conservados. No hay migraciones nuevas. MySQL, HTTPS y Firefox quedan por acreditar en la ventana coordinada.

DEC-001. Continuar en el Backend aislado de Servidor_MONGE. DEC-002. Versionar diseño y evidencia focal. Primera acción exacta. Componer Backend y Mobile con el mismo contrato e invocar el opt-in con una cohorte nueva y el consumidor Firefox preparado.

## Aprobación supervisora de un ajuste ciego

DEC-002. Primera acción exacta. Trazar la decisión del recuento y la fotografía de stock. Exigir pareja viva, revisión manual de versión inicial, dos lecturas coincidentes y discrepancia de unidades sueltas. Preparar OpenAPI provisional .31 y un recibo aditivo de laboratorio porque la auditoría Web no tiene clave idempotente. Preservar el cegado, la revisión por obsolescencia y el movimiento de ajuste. Mantener el trabajo local y probar con datos sintéticos.

La variante agrupada anuncia `inventory-count-discrepancies.approve` con `WMS_MOBILE_LAB_COUNT_DISCREPANCY_APPROVAL=true`. La cola y la acción requieren supervisión de Administración o Dirección con acceso vigente. Se limita a la versión inicial del recuento manual, dos lecturas coincidentes de actores distintos y partida por unidades sueltas. Se aplica `BlindStockCount::decide` con el motivo del supervisor. Si la fotografía de stock ha cambiado, la línea pasa a revisión Web y el comprobante conserva ese resultado.

La clave y la huella se guardan en `mobile_operation_receipts`, el registro de operaciones que ya protege Packing y Recepción. El evento canónico se vincula por correlación y el movimiento por la misma línea y actor. El recibo reconstruye la decisión y el delta desde esas evidencias inmutables. La lectura sobrevive al cierre y a una sesión nueva, con revalidación por actor y pareja. El foco SQLite pasó cuatro pruebas y 96 aserciones, incluido el rechazo de un segundo ajuste cuando Web se adelanta.

La opción autónoma `-CountDiscrepancyApproval` siembra una entrada canónica de 24 unidades y dos lecturas independientes de 18. Requiere cohorte nueva y callback Firefox. El manifiesto proporciona la pareja, el recuento, la línea, el SKU y las cantidades del ensayo. La auditoría exige 18 unidades finales, movimiento único de −6, ajuste y cierre WMS correlacionados con el comprobante, y huella estable de la recepción, las lecturas, la pareja y el resto del inventario. El cierre archiva el cliente sintético y retira sus tres ámbitos operativos. La ventana HTTPS queda pendiente de coordinación.

## Recepción intacta guiada con palés completos y un pico

31/12/2026, 01:16 Madrid · MOB-07 · Backend Almacén en `codex/mobile-fase3/guided-receipt-pallets` sobre `9f58975e`. Se reclama contrato provisional 1.8.0-lab.31, proyección de composición, ejecución y prueba focal. Entradas guarda factor, número de palés completos y picos separados. El stock valida que la composición explícita del albarán suma el total declarado. PDA admite con cantidad exacta y acepta un recuento físico de palés como acreditación de capacidad únicamente en líneas sin picos. Primera acción exacta. Cotejar el factor, lote y composición fijados en una línea intacta antes de usar la admisión canónica y validar su movimiento.

31/12/2026, 01:27 Madrid · Código `281f89e5`, contrato provisional `1.8.0-lab.31` en `46902ec6`, SHA-256 `ce10a2cba749a2e9095379597371cd7dd9fc93437f24487dd047804d03318f2f`. La capacidad `receipts.guided.pallets` exige `WMS_MOBILE_LAB_GUIDED_RECEIPT_PALLETS=true` y los guardas de recepción guiada. El operario coteja lote, destino, cantidad, número de palés completos y unidades del único pico. La composición existente permanece fijada en el albarán y el comprobante conserva movimiento, partida, lote y cantidades. Un ajuste posterior deja el comprobante histórico consultable y el paso pendiente de revisión cuando se revierte su evidencia. Los límites de capacidad de calles y el reconocimiento de palés por matrícula siguen en el servicio de WMS.

SQLite efímero, 26 pruebas y 553 aserciones. Se cotejaron 47 unidades de 2 palés de 20 y un pico de 7 con una única entrada. Una partida compatible de 23 unidades se consolidó en 70, con un movimiento nuevo de 47 y ambos picos preservados. La suite probó pérdida de respuesta, rechazo de cambios de factor, composición y lote, calle gestionada, reversión de evidencia y rollback al fallar el registro. Incluye la regresión de Entradas Web, PDA y la recepción Mobile unit para albarán parcial. Swagger y AJV conformes con 151 esquemas. Pint y diff limpios.

La variante `-AgendaBlind -GuidedPalletReceipt -ConsumerScript` crea un aviso y un albarán de 47 unidades con tarea disponible sin operario previo. El navegador realiza la única admisión. La asignación dura 30 segundos, con latido de 5, para permitir el cierre desde otra familia después de recuperar. El auditor requiere una admisión, una partida, un movimiento del lote de origen, saldo pendiente cero y tarea cerrada. Archiva el cliente sintético con sus existencias y evidencia conservadas. Sin migraciones nuevas. MySQL, HTTPS y Firefox quedan por acreditar en la ventana coordinada.

DEC-001. Continuar en el Backend aislado de Servidor_MONGE. DEC-002. Registrar la evidencia de integridad. Primera acción exacta. Componer Backend y Mobile con el mismo contrato e invocar el opt-in con una cohorte nueva y el consumidor Firefox preparado.

## Alta supervisora de un recuento ciego

DEC-002. Primera acción exacta. Reutilizar BlindStockCount::start y su UUID de operación, el catálogo activo de zonas y las reglas Web de los operarios. Revalidar los ámbitos exactos del supervisor y de los dos operarios con la misma transacción del alta. Crear contrato provisional, ejercitar reasignación Web y recuperación por el creador, comprobar el cegado y cero movimientos. Mantener el trabajo local con datos sintéticos.

La variante agrupada anuncia `blind-counts.start` cuando `WMS_MOBILE_LAB_BLIND_COUNT_START=true`. La opción presenta zonas de catálogo con partidas positivas del cliente y operarios de Almacén habilitados para el par, en páginas independientes. El alta bloquea al titular de sesión y revalida cliente, nave y asignaciones antes de delegar en `BlindStockCount::start`. La captura conserva las lecturas ciegas y el alta solo genera la fotografía del recuento y su evento WMS.

El UUID propio del recuento es la clave idempotente. El comprobante usa las asignaciones originales de la fotografía de alcance, se limita al supervisor que inició el recuento y revalida su pareja. Un cambio de intención con la misma clave devuelve conflicto. Se conserva el acuse tras cambio de sesión, reasignación o cierre. La opción de recuperación sigue disponible después de retirar la zona del catálogo operativo si la pareja conserva autorización.

La opción autónoma `-BlindCountStart` siembra una entrada canónica de 24 unidades en una zona sintética y añade tres ámbitos temporales para Administración y los dos operarios. El alta se hace solo desde Firefox. La auditoría exige un recuento y su evento WMS con los dos operadores acreditados, una línea en primera ronda, cero capturas y huella física intacta.

El smoke posterior recupera la misma UUID con una sesión nueva de la titular. Consulta la primera ronda disponible y la segunda asignada en espera de la primera, sin teóricos. El cierre archiva el cliente, retira los tres ámbitos y conserva el recuento con su evidencia. Una segunda lectura HTTP comprueba la retirada de acceso antes de restaurar el corte estable.

## Packing de un bulto con varias líneas

31/12/2026, 01:39 Madrid · MOB-07 · Rama `codex/mobile-fase3/packing-mixed` sobre `dfcaa1bf`. El comando Mobile existente admite de dos a 25 líneas distintas por unidades con `packing.parcel.mixed` y `WMS_MOBILE_LAB_PACKING_PARCEL_MIXED=true`. La solicitud anterior, el comprobante de una línea y las rutas se conservan. PackingStation crea un bulto canónico con las cantidades por línea, usa el mismo UUID y bloquea saldo, orden y actor. El comprobante mixto conserva etiqueta, composición, medidas y estado del bulto. Su recuperación sigue ligada al creador con ámbito vigente si se retira la capacidad mixta.

Regresión SQLite de API Mobile y del circuito Web de Packing, nueve pruebas y 216 aserciones. Se verificaron repetición de clave con líneas en orden distinto, recuperación desde otra sesión, cambios de intención, retiro de ámbito, líneas repetidas o de otro tipo, exceso de saldo y cero movimientos o expediciones. El navegador y MySQL quedan para la cohorte coordinada.

## Etiquetas internas de bultos Mobile

2026-12-31 01:43 +01:00 Madrid. DEC-001. Relevo local en codex/mobile-fase3/packing-handoff, base d4d25200. PackingController::advance delega a GuidedDispatchPreparation::open cuando la preparación guiada todavía no tiene albarán. Ese método crea la salida en preparing y ejecuta confirmLoading antes de vincular el ID canónico. Sustituir ese paso por PackingStation::advance sin ID puede dejar un traspaso sin expedición. La entrega acotada es de lectura de etiquetas internas activas de trabajos embalados/entregados, bajo el ámbito de Packing y opt-in. Sin recinto ni publicación.

DEC-002. Primera acción exacta. Añadir GET paginado de etiquetas internas y OpenAPI .35, con prueba focal SQLite de ámbitos y conservación de stock, reservas, expediciones y auditoría.

Contrato provisional .35 en 84136e32, SHA-256 bfbe8a9e8d1b7e78699e89050b789363f7ebdf24b0e35e774fa04d7fd7da33a3. El GET paginado /tasks/packing/{job}/parcel-labels exige packing.read, el indicador WMS_MOBILE_LAB_PACKING_LABELS_READ y el ámbito vigente de la pareja del trabajo. Reutiliza la selección canónica de bultos activos de PackingStation. Conserva la lectura Web de la etiqueta, y la proyección Mobile se limita al código interno, embalaje, cantidad, gramos y milímetros.

SQLite 12 pruebas y 261 aserciones. Se acreditan estado embalado/entregado, exclusión de anulados, paginación, acceso revocado y listas de ámbitos cruzados en una nave compartida. Las huellas de bultos, inventario, reserva, salida y auditoría se conservan. Se repitió PackingStationTest con el bundle Web del mismo corte fuente. Pint conforme. Próxima evidencia: fixture ya embalado y recorrido HTTPS/Firefox en la ventana coordinada. Sin arranque ni publicación.

## Entrega de Packing a preparación de expedición

31/12/2026, 01:54 Madrid · MOB-07 · Rama `codex/mobile-fase3/guided-handoff` sobre `d4d25200`. Se abre únicamente para el circuito LAB de picking guiado de líneas por unidades con un trabajo embalado y verificado. El servidor revalida el operario y su pareja, coteja bultos activos y deriva el albarán desde el picking. La acción reutiliza los comandos Web GuidedDispatchPreparation y PackingStation. Una transacción integra la salida en preparación, el cierre y el acuse vinculado al creador. La validación de destinatario y reservas conserva sus guardas canónicas. El manifiesto de carga y el envío contabilizado son hitos posteriores.

El foco SQLite pasó diez pruebas y 559 aserciones, incluido un albarán en preparación con 13 unidades y un solo traspaso. La prueba fuerza un fallo al registrar la auditoría y acredita la reversión de la salida y del cambio de estado. El acuse se recupera en otra sesión del mismo operario y la huella de las existencias, las reservas y los movimientos permanece íntegra.

## Historial supervisor de un trabajo de Packing

31/12/2026, 02:09 Madrid · MOB-05 · Rama `codex/mobile-fase3/packing-audit` sobre `7ff574fe`. El permiso `packing.audit.read` sigue el rol de Administración de la auditoría WMS, el ámbito vigente de Packing y el opt-in `WMS_MOBILE_LAB_PACKING_AUDIT_READ`. El detalle filtra registros de negocio del mismo cliente, pedido y trabajo. El orden descendente usa fecha e identificador para paginar empates. La proyección presenta tipo de evento, origen, fecha y referencia canónica.

Foco SQLite de auditoría, etiquetas y detalle de Packing 4/64. Acredita lectura histórica paginada, filtro de evento, retirada de ámbito, aislamiento de trabajo, pedido y cliente, y ausencia de cambios en la auditoría o en stock. El recinto requiere una cohorte específica de lectura.

## Corrección de bultos activos de Packing

31/12/2026, 02:10 Madrid · MOB-07 · Rama `codex/mobile-fase3/packing-void` sobre `713758e9` en Servidor_MONGE. Alcance en el contrato .38, el servicio y controlador móvil y pruebas de autorización y reversión. El comando existente `PackingStation::voidParcel` deja el bulto en el histórico y devuelve sus unidades al saldo pendiente de embalar. El operario confirma el código de la etiqueta y la precondición del bulto en la pareja vigente.

DEC-001. Árbol auxiliar sobre base exacta. La ventana, publicación y despliegue quedan fuera de este encargo.

DEC-002. Fijar primero el contrato provisional, luego integrar la operación canónica, el acuse propio y la auditoría. Verificar en SQLite el movimiento de saldo entre bultos y unidades pendientes, el rechazo de un segundo intento y la conservación de inventario, reservas y expediciones.

OpenAPI .38 en `365d242f`, huella SHA-256 `4ad64a852b84c7ef2c9114a8f0a60350000facde531768c7b097ba26846ac83c`. `packing.parcel.void` requiere grupo LAB, lectura Packing, el indicador dedicado, rol Almacén y pareja vigente. El GET se limita a bultos activos de un trabajo pendiente y permite buscar su etiqueta exacta. La misma clave recupera el acuse propio aunque se haya cerrado el trabajo o inhabilitado el perfil. La retirada del ámbito impide leerlo.

La regresión de Packing en SQLite en memoria pasó 17 pruebas y 452 aserciones. El escenario sintético conserva un bulto de 6 unidades, devuelve 7 unidades a pendiente y mantiene intactas las filas de stock, reservas, movimientos y expediciones. El cotejo previo de un segundo operario queda obsoleto tras la primera operación y el de Web se invalida con la reapertura del trabajo. Un fallo de auditoría revierte la anulación y su acuse. Pint conforme. Quedan la prueba de concurrencia MySQL y el ensayo HTTPS/Firefox en la ventana coordinada.

## Reapertura supervisora de Packing antes de expedición

31/12/2026, 02:24 Madrid · MOB-05 · Rama `codex/mobile-fase3/packing-reopen` sobre `dffec3b4`. La variante LAB habilita `packing.reopen` para supervisión de Administración o Dirección con pareja vigente. Presenta la precondición del trabajo embalado sin salida; el motivo es obligatorio. Hace la misma reapertura que WMS, conserva los bultos y liga el registro canónico y el comprobante al actor y a la operación. Una confirmación posterior invalida la precondición anterior.

Foco SQLite 6/176, con control de rol y ámbito, rechazo de motivo vacío, un evento único, recuperación tras iniciar otra sesión, precondición anterior rechazada y bultos, inventario, reservas y expediciones conservados. La ventana HTTPS queda para la cohorte coordinada.

### Cohorte de autorización supervisora de devolución solicitada

31/12/2026, 03:00 Madrid · MOB-07 · Rama codex/mobile-fase3/return-authorization-fixture desde 65adb63f. DEC-001. Reutiliza expediciones trazadas y peticiones reales del fixture del Portal, con titulares aislados por cohorte. DEC-002. Acreditar dos solicitudes de tres unidades, una pareja supervisada y otra fuera de ámbito. Primera acción exacta. Pasar una autorización y recuperación del acuse dejando llegada, recepción e inventario intactos. Preparar modo Plan para la ventana coordinada.

### Cohorte de reasignación supervisora de recepción

31/12/2026, 03:20 Madrid · MOB-07 · Rama codex/mobile-fase3/task-reassignment-fixture desde 248d6a83. DEC-001. Reutiliza una recepción sintética pendiente y el comando WMS de toma del responsable anterior. DEC-002. Comprobar el cambio de responsable y la retirada de la toma con un solo evento y una sola auditoría Mobile, sin iniciar la tarea ni aplicar stock. Validar SQLite y Plan antes del recorrido coordinado.

### Cohorte de llegada de una devolución autorizada

31/12/2026, 03:30 Madrid · MOB-07 · Rama codex/mobile-fase3/return-arrival-fixture desde a87349f0. DEC-001. Reutiliza dos solicitudes de tres unidades del Portal y las autoriza con ReturnWorkflow. DEC-002. Registrar solo la llegada de la pareja del operario, cotejar el acuse con el evento, conservar el otro expediente autorizado y verificar que no hay recepción ni inventario adicional. Validar SQLite y Plan antes del recorrido coordinado.

### Cohorte de aprobación de cita de Agenda

31/12/2026, 03:40 Madrid · MOB-07 · Rama codex/mobile-fase3/booking-approval-fixture desde 2c91dd6c. DEC-001. Reutiliza el caso sintético de Agenda con dos parejas independientes y clientes solicitantes. DEC-002. Verificar una aprobación, acuse, lectura del titular y trabajo en cola SQL exclusiva de la cohorte, con una única entrega interna e inventario y calendario intactos.

### Cohorte de recepción parcial de una devolución

31/12/2026, 03:50 Madrid · MOB-07 · Rama codex/mobile-fase3/return-receiving-fixture desde 59e54ad7. DEC-001. Reutiliza dos devoluciones de Portal autorizadas y con llegada canónica. DEC-002. Registrar dos de tres unidades en una sola línea, recuperar su acuse y cotejar que el caso sigue en inspección, el control queda intacto y no se genera entrada ni movimiento.

### Cohorte de decisión del titular de una devolución

31/12/2026, 04:00 Madrid · MOB-07 · Rama codex/mobile-fase3/portal-return-decision-fixture desde 9f4b2292. DEC-001. Reutiliza dos devoluciones sintéticas con llegada y registro de unidades, añadiendo la inspección conforme canónica. DEC-002. Comprobar la decisión del titular, comunicación y acuse recuperable, con delegado y otro titular como controles y sin variar estados, líneas ni inventario.

### Cohorte de inspección conforme de devolución

31/12/2026, 04:10 Madrid · MOB-07 · Rama codex/mobile-fase3/return-inspection-fixture desde 37b196a1. DEC-001. Reutiliza dos devoluciones sintéticas con llegada y registro canónico de dos unidades de tres. DEC-002. Comprobar la inspección conforme con lote, cero palés y pico de dos, un evento y comprobante recuperable, control ajeno pendiente y elegibilidad del titular sin entrada ni stock.

### Cohorte de reincorporación de devolución conforme

31/12/2026, 04:20 Madrid · MOB-07 · Rama codex/mobile-fase3/return-reintegration-fixture desde ffe9be98. DEC-001. Reutiliza dos devoluciones sintéticas con recepción 2/3, inspección conforme y conformidad previa del titular. DEC-002. Comprobar un acuse vinculado al evento, una entrada y un movimiento de +2 al destino acreditado, sin cambios de expedición, retenciones ni avisos externos.

### Cohorte de cierre de devolución resuelta

31/12/2026, 04:32 Madrid · MOB-07 · Rama codex/mobile-fase3/return-closure-fixture desde b11b75ab. DEC-001. Reutiliza las expediciones de Portal y resuelve con WMS una línea rechazada y una faltante en cada pareja. DEC-002. Comprobar un cierre supervisor con acuse recuperable, otro par y un expediente pendiente intactos, cero cambios de inventario y lectura final del titular.

### Cohorte de inspección no conforme con evidencia privada

31/12/2026, 04:44 Madrid · MOB-07 · Rama codex/mobile-fase3/return-inspection-evidence-fixture desde 223b1f0b. DEC-001. Reutiliza dos devoluciones sintéticas con dos de tres unidades recibidas. DEC-002. Comprobar la inspección dañada con un PDF sintético, vincular el contenido privado a la línea y al acuse, conservarlo tras archivar la cohorte y acreditar la lectura del titular sin metadatos privados ni cambios de inventario.

Árbol probado `04e5cf24` con pin .51 y ancestro .38 `223b1f0b`. SQLite pasó 31 pruebas y 1232 aserciones. La evidencia registrada es el mismo PDF sintético de 606 bytes usado por Firefox, con MIME comprobado y digest exacto. Se exige una única referencia de línea y se comprueba que el Portal omite ruta, digest, MIME y motivo. El acuse se recupera en sesión nueva, la línea ajena conserva sus datos y no se genera entrada ni movimiento. Archivar la cohorte conserva el PDF en el disco privado.

Primera acción del siguiente relevo. Ejecutar `-AgendaBlind -ReturnInspectionEvidence` con el callback Mobile pactado en la ventana coordinada. Modo Plan y rechazo de mezcla con inspección conforme comprobados. Esta rama quedó exclusivamente local.

### Cohorte de rechazo de solicitud de Agenda

31/12/2026, 04:55 Madrid · MOB-07 · Rama codex/mobile-fase3/booking-rejection-fixture desde 2d24987e. DEC-001. Reutiliza dos solicitudes de cita y la cola aislada de aprobación. DEC-002. Comprobar un rechazo, motivo solo en auditoría, acuse recuperable y única entrega database al titular, sin variar notas, fecha, franja, muelle, palés, stock ni calendario.

### Cohorte de cancelación de cita del titular

MOB-07. El opt-in `-AgendaBlind -BookingCancellation` prepara una solicitud de cita sin nave, solicitada por su titular, y otra de un cliente distinto. El único POST lo realiza el titular. Un segundo titular del mismo cliente consulta la cita y obtiene 404 al pedir el acuse de otra persona; una delegada del mismo cliente obtiene 403. La ventana exige un evento WMS, un acuse con nave nula, una entrega interna al solicitante y cero cambios de inventario o calendario. Al archivar se preserva quién canceló la cita principal.

El lanzador aplica la migración aditiva de acuses de cancelación solo al elegir ese opt-in. Mantiene una cola SQL propia y concilia exactamente un trabajo de estado antes de entregar el aviso. El manifiesto usa `MAXIMO_LAB_BOOKING_CANCELLATION_*`, incluye `DELEGATE_LOGIN` y `PEER_OWNER_LOGIN` y transmite `WAREHOUSE_ID` vacío como nave no asignada.

### Cohorte de rechazo administrativo de línea dañada

MOB-07. El opt-in `-AgendaBlind -ReturnRejection` reutiliza las expediciones de Portal. WMS deja dos unidades recibidas de tres e inspeccionadas como dañadas con un PDF sintético privado. La línea ajena conserva esa inspección. Un tercer expediente de la pareja propia queda en cuarentena mediante una entrada de preparación canónica y permite comprobar la exclusión de la cola de rechazo. El ensayo compara huellas de las entradas, movimientos, partidas, retención, evidencias, expediciones y avisos antes y después de la única decisión administrativa.

La prueba exige un evento `decide/reject`, un acuse `returns.reject` de la misma línea y una lectura recuperada en otra sesión. El titular ve la línea Rechazada y el Portal no devuelve metadatos de evidencia. El prefijo `MAXIMO_LAB_RETURN_REJECTION_` incluye `HELD_RETURN_ID` y `HELD_LINE_ID`. El archivado retira los ámbitos y las cuentas de prueba y conserva los PDF y la retención del control.

### Cohorte de retención con evidencia en cuarentena

MOB-07. El opt-in `-AgendaBlind -ReturnHold` prepara dos devoluciones sintéticas con dos de tres unidades inspeccionadas como dañadas y PDF privado vigente. Administración registra una retención en un destino activo acreditado como cuarentena. Una ubicación disponible de la misma nave y otro expediente de una pareja ajena sirven como controles. El callback recibe `MAXIMO_LAB_RETURN_HOLD_*`, incluidas `DESTINATION_ID`, `DESTINATION_CODE` y `NON_QUARANTINE_DESTINATION_CODE`.

Se concilian un evento `decide/hold`, un acuse, una entrada confirmada, un movimiento de +2 y una partida bloqueada con cero unidades elegibles. La cuarentena referencia la misma ruta y los mismos bytes privados de la inspección. Se conserva el otro expediente y se exige un único trabajo interno de evaluación de stock, que queda en la cola SQL propia de la cohorte. La preparación usa caché local al proceso para que sus trabajos simulados no reserven la clave única del trabajo que origina la retención.

### Cohorte de denegación de solicitud de devolución

MOB-07. El opt-in `-AgendaBlind -ReturnDecline` prepara dos solicitudes del Portal de tres unidades y una línea, a partir de expediciones sintéticas. Administración deniega únicamente la solicitud propia antes de autorizar o registrar llegada. El auditor enlaza un evento interno `decline` con un acuse `returns.decline` y verifica el cierre del expediente, la línea sin unidades recibidas, la solicitud ajena intacta y las mismas expediciones e inventario.

El callback recibe `MAXIMO_LAB_RETURN_DECLINE_*`, incluidos `UNITS` y `LINE_COUNT`, y comprueba «Denegada» desde el titular. Conserva el motivo en WMS, comprueba los controles de ámbito y rol y recupera el acuse en una nueva sesión.

### Cohorte de alta de solicitud de Agenda por el titular

MOB-07. El opt-in `-AgendaBlind -BookingSubmission` crea dos clientes sintéticos sin citas, un titular con un cotitular y una delegada del mismo cliente, y un titular de otra empresa. El único POST crea una solicitud de entrada con fecha, transportista y nota sintéticos. La Agenda la muestra Solicitada y conserva vacíos nave, franja, muelle y palés. El acuse pertenece al actor y se recupera desde una nueva sesión.

La auditoría reconcilia una reserva, un acuse y su evento, y un `ProcessBookingSubmittedNotificationsJob` sin reservar con el mismo ID de reserva en la cola SQL exclusiva de la cohorte. El trabajo queda pendiente porque el ensayo no acredita el conjunto completo de destinatarios internos. La huella comprueba ausencia de emisiones, Calendar y cambios de inventario. El archivado revoca las sesiones y desactiva los clientes y cuentas de prueba.

### Cohorte de lectura de evidencia privada

MOB-07. El opt-in `-AgendaBlind -ReturnEvidenceRead` prepara dos expedientes de parejas distintas con una línea dañada de dos unidades recibidas sobre tres previstas. WMS registra un PDF privado sintético de 606 bytes en cada inspección. Administración y Almacén pueden recuperar los bytes de su pareja y reciben 404 en el otro ámbito. El titular conserva su consulta de devolución y recibe 403 en la descarga privada.

El consumidor abre la ficha desde la cola de revisión de retenciones. Ninguna nave de la cohorte tiene un destino de cuarentena acreditado. El callback coteja los bytes y `no-store`, y el auditor compara las huellas de expedientes, líneas, eventos, archivos e inventario. No aparecen nuevas entradas, movimientos ni acuses de operación. El archivado conserva ambos PDF privados.

### Cohorte de planificación de una solicitud de Agenda

MOB-07. El opt-in `-AgendaBlind -BookingPlanning` prepara dos solicitudes del titular sin nave, franja ni palés, una de ellas de una pareja ajena. Administración asigna una nave activa dentro de su pareja, de 10:15 a 11:00, en el muelle sintético 2 y con cuatro palés previstos. Una segunda nave activa del cliente queda fuera del ámbito y del selector. El titular conserva el estado Solicitada, la fecha y su nota original.

El auditor compara los campos de cita antes y después, exige un evento `booking_operational_slot_assigned` con motivo interno y un acuse `bookings.plan` del mismo actor, y verifica que Agenda no encola trabajos ni emite avisos, sincronizaciones o movimientos. La prueba recupera el mismo acuse desde otra sesión. El archivado retira la pareja y las cuentas sintéticas y preserva el estado acreditado de ambas citas.

### Cohorte de liberación de una devolución retenida

MOB-07. El opt-in `-AgendaBlind -ReturnHeldRelease` reutiliza la preparación de reinspección. WMS deja dos unidades en cuarentena con una entrada confirmada, un PDF privado y un acuse de retención. La reinspección conforme y la aprobación del titular se registran antes de tomar la huella. El expediente principal está Resuelto y la línea queda lista para liberación. La pareja ajena conserva una retención equivalente.

El único POST de Administración usa un destino distinto acreditado para stock disponible. Se concilian un evento de aceptación, un acuse, una transferencia y un desbloqueo sobre la misma partida. El saldo físico permanece igual y quedan dos unidades disponibles. Se conservan el lote, la entrada, los acuses anteriores y el PDF. El trabajo canónico de evaluación de stock queda sin reservar en la cola SQL exclusiva de la cohorte.

### Cohorte de alta supervisora de una comprobación documental

MOB-07. El opt-in `-AgendaBlind -ReceiptTaskCreation` usa `test-receipt-task-creation-consumer.ps1` y el prefijo `MAXIMO_LAB_RECEIPT_TASK_CREATION_`. La entrada principal se vincula mediante `InboundNotices` y queda `pending_review`. Un borrador vinculado de la misma pareja sigue elegible. El albarán sin aviso y la pareja ajena quedan fuera de las opciones. Administración registra una sola tarea urgente y recupera su acuse desde otra sesión. Almacén puede verla en Disponibles conservando el estado Pendiente y sin toma.

La auditoría exige una tarea con un solo paso `check`, un evento de alta que acredita el acuse y una fila `operational_task_create` de origen Mobile. Las huellas de albaranes, líneas, avisos, ubicaciones y ámbitos deben coincidir, y las tablas de partidas, movimientos, reservas y recibos adicionales quedan vacías para ambos clientes sintéticos. El archivado desactiva los clientes y retira los ámbitos sin ejecutar el paso pendiente.

SQLite verificó el alta, la recuperación, la consulta de Almacén y el rechazo de una toma indebida. Otra cohorte completó la comprobación mediante las rutas web existentes y conservó el albarán y el inventario. La regresión pasó 25 pruebas y 715 aserciones. `-Mode Plan` verificó el callback y la configuración del lanzador. La ejecución HTTPS/MySQL queda para la ventana coordinada.

### Cierre móvil de una comprobación documental de recepción

31/12/2026 · 06:55 Madrid · Infraestructura Mobile · Servidor_MONGE. DEC-001 y DEC-002. Entrega .58, rama `codex/mobile-fase3/receipt-document-task-close` en `WORKTREES/mobile-fase3-receipt-document-task-close-backend`, sobre pin .68 `6c2fe594`. Se estudia el cierre en una operación atómica con los comandos WMS, vinculado a la toma vigente del operario. El foco SQLite acreditará origen documental, ámbito, reversión y acuse recuperable. Trabajo exclusivamente local.

OpenAPI 1.8.0-lab.69, 212 operaciones. Pin `881fab97`, SHA-256 `30eab082197c69507866fce7d3ba3a7a4cda4f353f63e36c9e20b7257ba20d00`. El opt-in `WMS_MOBILE_LAB_RECEIPT_CHECK_COMPLETION` anuncia `tasks.receipt-check.complete` con parejas vigentes para Almacén. WMS presenta el albarán y su estado, el único paso documental, la toma actual y la precondición. El POST aplica `start` cuando la tarea está pendiente, `confirm_step` y `close` dentro de la misma transacción, con las guardas existentes. Solo se utiliza una toma Mobile vigente de la misma familia. Una toma Web o PDA mantiene su propia sesión. Tras su vencimiento, el mismo operario puede retomar la tarea según las reglas normales de asignación. El acuse se recupera con el mismo actor y pareja, a partir de los eventos WMS de confirmación y cierre.

Producto `cca8b538`. SQLite pasó 8 pruebas y 319 aserciones, incluido el caso de rollback por fallo de auditoría de cierre, los controles de toma Web y segunda familia y la regresión física. Pint y la generación Mobile canónica aprobaron. La precondición vincula albarán, paso, versión y toma sin exponer claves internas. No hay movimientos ni cambios de albarán, aviso o evidencias, y se reutiliza el esquema de eventos existente. Primera acción siguiente: integrar el consumidor de Almacén y validar una cohorte sintética con el mismo acuse desde otra sesión. No se inició el recinto ni se aplicaron migraciones persistentes.

El opt-in `-AgendaBlind -ReceiptCheckCompletion` reutiliza las entradas sintéticas de .51 y prepara tres tareas documentales. La principal queda pendiente sin toma. Para el segundo albarán de la misma pareja, Almacén tiene una toma Web vigente. La tercera tarea pertenece a la pareja ajena. El callback `test-receipt-check-completion-consumer.ps1` recibe los datos `MAXIMO_LAB_RECEIPT_CHECK_COMPLETION_*` y emite una toma Mobile y una confirmación documental. La recuperación lee el acuse original desde otra sesión.

El auditor concilia `acquire` y los tres eventos WMS `start`, `confirm_step` y `close`, con el cierre en versión 5 y sin toma vigente. Verifica el actor, la vinculación entre confirmación y acuse, el albarán y las huellas de los controles, el inventario y los ámbitos. SQLite aprobó 25 pruebas y 647 aserciones con la cohorte y las regresiones de alta, asignación, cierre y tareas Web. La ejecución HTTPS/MySQL queda para la ventana coordinada.

### Liberación voluntaria de una toma de comprobación documental .60

Servidor_MONGE · Almacén · Rama `codex/mobile-fase3/receipt-check-release`, base .59 `39994a32` con cohorte `80343aff`. DEC-001 y DEC-002. Contrato .71 de 217 operaciones, pin `347b68db`.

El opt-in `WMS_MOBILE_LAB_RECEIPT_CHECK_RELEASE` anuncia `tasks.receipt-check.release` por parejas vigentes. El mismo selector de cierre identifica la comprobación documental .51. La liberación exige una tarea pendiente, un paso pendiente intacto y una toma Mobile vigente de la misma familia. Revalida el albarán y bloquea la pareja, el ámbito, la tarea y su paso. El operario presenta el ID de toma, la versión y un motivo de hasta 1000 caracteres.

El comando WMS `release` incrementa la versión, retira la toma y deja la comprobación pendiente y disponible. Conserva paso, albarán, aviso, existencias y reservas. El acuse procede del evento y la auditoría WMS, y conserva la versión registrada aunque otro operario tome la tarea. El motivo queda en el evento canónico. La recuperación exige la misma persona y pareja vigente, también tras autenticar otra sesión.

La regresión aislada de alta y cierre documental, asignación, tareas Web y perímetro obtuvo 45 pruebas y 1054 aserciones. Pint y la generación canónica Swagger, Hey API y Ajv del pin .71 pasaron. Se reprodujeron el rechazo de una toma Web, una familia distinta y un paso ya iniciado en Web, y la reversión de la liberación si falla su auditoría. La cohorte coordinada probará el recorrido HTTPS/MySQL sin nueva migración.

### Incidencia en comprobación documental .64

Servidor_MONGE · Almacén · Rama `codex/mobile-fase3/receipt-check-incident`, base .62 real `de376373` y producto .63 `ac48ff63`. DEC-001 y DEC-002. Contrato agregado .74 de 224 operaciones, pin `b162c948`.

El opt-in `WMS_MOBILE_LAB_RECEIPT_CHECK_INCIDENT` anuncia `tasks.receipt-check.incident` por parejas vigentes de Almacén. La operación usa una toma Mobile activa de la misma familia en una comprobación .51 cuyo único paso documental sigue intacto. El contexto y el POST vuelven a acreditar el albarán de WMS, la pareja y el estado. El POST coteja toma, versión, paso y precondición y exige un motivo de hasta 1000 caracteres.

WMS registra `start` seguido de `incident` en la misma transacción cuando la tarea llega pendiente. Si está en curso o en pausa, registra solo `incident`. El paso permanece pendiente, el responsable y la toma se conservan y la actividad de inventario no cambia. El acuse conserva el estado y la versión de la incidencia a partir de los eventos y su auditoría canónica, también tras autenticar otra sesión o resolver después en Web. El motivo permanece en la bitácora de WMS.

El foco documental SQLite pasó 11 pruebas y 456 aserciones. La regresión agregada de tareas, adjunto de recepción, cancelación de pedidos y perímetro obtuvo 47 pruebas y 1186 aserciones. Pint y la generación Swagger, Hey API y Ajv del contrato agregado pasaron. Se verificaron la toma Web, una familia distinta, el paso ya iniciado en Web, la pareja ajena y el rollback completo al fallar la auditoría de la incidencia. La cohorte coordinada probará el recorrido HTTPS/MySQL sin nueva migración.

El opt-in `-AgendaBlind -ReceiptCheckRelease` prepara la tarea principal pendiente y dos tareas de control. Una tiene una toma Web del mismo operario y la otra queda bajo toma del segundo operario en una pareja ajena al primero. El callback `test-receipt-check-release-consumer.ps1` recibe los datos `MAXIMO_LAB_RECEIPT_CHECK_RELEASE_*`. Almacén toma y libera la tarea principal, recupera el acuse original v3 en otra sesión y comprueba que la asignación vuelve a estar disponible. El segundo operario toma la tarea v4 y recibe 404 al consultar el acuse ajeno.

El auditor concilia dos tomas Mobile y una liberación con motivo, un único evento `release` y su auditoría Mobile, la versión v3 del acuse y la custodia vigente en v4. Coteja el paso pendiente, los controles de toma, los albaranes, los avisos previos, las existencias y las reservas. La cohorte y las regresiones de alta, cierre, liberación, asignación y Web pasaron 29 pruebas y 803 aserciones en SQLite. El plan pasó con el callback Firefox. La prueba HTTPS/MySQL queda para la ventana coordinada.

### Descarga privada del albarán de una comprobación documental .63

31/12/2026 · Servidor_MONGE · Almacén · DEC-001 y DEC-002. Producto en `codex/mobile-fase3/receipt-check-document`. Contrato agregado 1.8.0-lab.73 de 221 operaciones en `ac48ff63`, SHA-256 `677cddcd599cb06b920dadfc472e62b759123ea9f21bc7b524085bf035cb01ad`. La composición conserva .62 `de376373`. Swagger, generación Hey API y 288 validadores Ajv verificados.

`GET /tasks/{task}/receipt-check-document` requiere `tasks.receipt-check.document.read` y `WMS_MOBILE_LAB_RECEIPT_CHECK_DOCUMENT`. Reutiliza el circuito de `GoodsReceiptController::downloadDocument` para validar el albarán vinculado mediante `InboundNotices::authorizeReceipt`, resolver el almacenamiento con `GoodsReceiptDocumentStorage::resolveDisk` y asentar `goods_receipt_document_downloaded` sobre el albarán, con tarea, actor, pareja y correlación de origen `mobile_lab`. La comprobación de funciones y toma exige Almacén, pareja vigente, origen documental .51 y familia Mobile actual. Una toma Web, una familia distinta o un vencimiento impiden la descarga. El PDF debe estar en el almacenamiento privado de albaranes y cumplir MIME registrado y efectivo. El límite de 5 MiB sigue la descarga privada de adjuntos de Atención, frente al límite de 10 MiB de otras lecturas Mobile.

La respuesta usa nombre fijo `albaran.pdf`, `nosniff` y `no-store`. Los dos orígenes nativos permitidos pueden leer `Content-Disposition` y `X-Content-Type-Options` en la ruta PDF. Los rechazos no generan eventos de descarga y la operación no modifica la entrada, el stock ni la comprobación. La regresión combinada obtuvo 22 pruebas y 455 aserciones. La batería documental y Web obtuvo 21 pruebas y 408 aserciones. Se acreditó que la liberación .60 revoca el acceso previo, que otra persona lo obtiene con su propia toma y que el vencimiento vuelve a impedirlo.

La cohorte `-AgendaBlind -ReceiptCheckDocument` reutiliza la preparación .58. Habilita su contexto para el visor y la capacidad de descarga. Prepara un único PDF canónico sintético de 606 bytes en el albarán principal, una tarea con toma Web del mismo operario y un control de pareja ajena. `test-receipt-check-document-consumer.ps1` recibe identificadores, tamaño y SHA-256 con el prefijo `MAXIMO_LAB_RECEIPT_CHECK_DOCUMENT_`. La auditoría concilia exactamente una toma Mobile y una descarga canónica del mismo operario, con tarea pendiente en versión 2, paso, albarán, PDF e inventario preservados. La retirada archiva dos clientes, retira dos ámbitos y conserva el PDF. La ejecución HTTPS/MySQL queda para la ventana coordinada.

### Resolución supervisora de una incidencia de comprobación documental .65

31/12/2026 · Servidor_MONGE · Administración y Almacén · DEC-001 y DEC-002. Rama `codex/mobile-fase3/receipt-check-incident-resolution`, base de producto .64 `b162c948`. OpenAPI 1.8.0-lab.75 de 227 operaciones, pin `07183f4d`, SHA-256 `a3ca51ca5105cc2f25c88b7ae62cb5e25cb73affb2dd6ac6a2a80a84d824297f`. Swagger y compilación Ajv de los 294 esquemas aprobadas.

El opt-in `WMS_MOBILE_LAB_RECEIPT_CHECK_INCIDENT_RESOLUTION` anuncia `tasks.receipt-check.incident.resolve` a Administración por pareja vigente. El GET de contexto identifica la tarea .51, el albarán y el paso pendiente. El último cambio de estado debe ser una incidencia .64 acreditada por su evento y auditoría canónicos. El texto del operario permanece en WMS. La revisión vincula el último incidente, la pareja, el albarán y la versión en una precondición. El POST requiere el motivo de Administración, hasta 1000 caracteres, y clave UUID v4.

El circuito Web `OperationalTaskController::execute` llega a `TaskCommands::authorizeAction` para reservar `resolve` a supervisión. Mobile exige Administración y ámbito exactos y usa la misma transición de `incident` a `paused`. Cambian el estado y la versión y se añaden el evento `resolve` y la auditoría `operational_task_resolve`. Se conservan el paso pendiente, el responsable, el identificador de toma, la familia y su vencimiento, el albarán, el aviso y el inventario. No hay migración para la operación.

El acuse acredita el último incidente previo a la resolución, la versión, el evento y la auditoría del mismo actor. Se recupera desde otra sesión con la pareja vigente incluso después de una incidencia posterior. Una clave reutilizada con otra intención devuelve 409; una resolución Web previa o una revisión obsoleta devuelve 409 con clave nueva. El motivo administrativo queda únicamente en el evento WMS.

La regresión aislada aprobó 31 pruebas y 890 aserciones. Acredita los controles de pareja y rol, documentos Web, una incidencia Web posterior, versión obsoleta por nueva toma, reversión al fallar la auditoría y recuperación histórica tras una incidencia posterior. La prueba HTTPS/MySQL queda para la cohorte coordinada.

El opt-in `-AgendaBlind -ReceiptCheckIncidentResolution` prepara una incidencia vía .64 con una sesión sintética Mobile y toma vigente de Almacén. El supervisor de control comparte la pareja primaria y el expediente de control pertenece a otra pareja. El callback `test-receipt-check-incident-resolution-consumer.ps1` recibe identificadores y motivo sintéticos mediante `MAXIMO_LAB_RECEIPT_CHECK_INCIDENT_RESOLUTION_*`. Únicamente el supervisor principal envía la resolución de versión 4 a 5 y recupera su acuse desde otra sesión. El auditor requiere la toma y su vencimiento originales, un solo evento y auditoría de resolución, y conserva paso, entradas, stock, avisos y controles. La retirada archiva dos clientes, tres ámbitos, la cuenta supervisora de control y la sesión sintética de preparación. El foco SQLite prueba además que el auditor detecta la extensión de una toma.


### Reanudación de una comprobación documental .66

31/12/2026 · 08:15 Madrid · Almacén y Administración · Servidor_MONGE. DEC-001 y DEC-002. Punto inicial en `codex/mobile-fase3/receipt-check-resume`, base `05bacb3e`. El alcance es reanudar la comprobación .51 tras la resolución Mobile .65 de una incidencia .64, con toma Mobile vigente y paso documental pendiente. Preparar OpenAPI 1.8.0-lab.76, el comando WMS `resume`, comprobante histórico propio y validación SQLite. Pendiente incorporar literalmente .65 y su cohorte. Siguiente punto: compartir el pin de contrato y acreditar que una pausa o resolución Web no habilita la acción. Trabajo local, con ensayo HTTPS/MySQL reservado a coordinación.

El contrato agregado `.76 f4fc2e3f` conserva 230 operaciones y SHA-256 `4b800d25b168158faf07f7d77421a794ca786074a1fd9bc1354be157adfa59cc`. La importación canónica, Swagger, Hey API y 297 validadores Ajv pasan. El opt-in `WMS_MOBILE_LAB_RECEIPT_CHECK_RESUME` anuncia `tasks.receipt-check.resume` por pareja de Almacén vigente.

La acción Mobile exige la pausa de la última resolución supervisora .65, su vínculo a una incidencia .64 y una toma Mobile activa de la familia actual. Si vence la toma, el mismo operario puede adquirirla según WMS siempre que desde la resolución solo existan tomas canónicas sobre esa pausa. `TaskCommands::resume` cambia el estado a `in_progress`, aumenta una versión y conserva el paso pendiente y la custodia. El acuse se recupera con el actor y la pareja vigentes incluso después del cierre .58.

SQLite pasó 50 pruebas y 1356 aserciones. Los controles acreditan rechazo de resolución/pausa Web, toma Web o de otra familia, ámbitos retirados, clave reutilizada con intención diferente y reversión del comando al fallar la auditoría. El circuito .58 sigue disponible después de reanudar. Pint pasó sobre todos los archivos de aplicación y pruebas del incremento. No hay migración para la operación.

La cohorte `-AgendaBlind -ReceiptCheckResume` incorpora .65 `f86cc4be` y reutiliza su semilla sintética. Se acredita la resolución en versión 5 y después se vence exclusivamente su toma de preparación. El callback `test-receipt-check-resume-consumer.ps1` recibe los identificadores con `MAXIMO_LAB_RECEIPT_CHECK_RESUME_*`. Firefox adquiere en v6 y reanuda en v7, conserva el paso pendiente y recupera su acuse desde otra familia. El auditor concilia ambos eventos, el acuse, la toma nueva, la resolución anterior, el albarán, los avisos, las reservas y el inventario. La retirada espera dos clientes archivados, tres ámbitos revocados, una cuenta de control desactivada y la sesión sintética inicial revocada. El foco de ambas cohortes pasó 2 pruebas y 54 aserciones en SQLite. El recorrido HTTPS/MySQL queda para la ventana coordinada.

### Cohorte del directorio ejecutivo de clientes .67

Servidor_MONGE · Administración y Dirección · DEC-001 y DEC-002. Base `85d63f15`, contrato .77, 231 operaciones. El ensayo autónomo `-ExecutiveClientDirectory` activa `WMS_MOBILE_LAB_EXECUTIVE_CLIENT_DIRECTORY` y exige su callback Firefox `test-executive-client-directory-consumer.ps1`. Reutiliza el perímetro marcado del recinto y una cola SQL exclusiva para cotejar que el recorrido no encola trabajos.

La búsqueda por `MOB-{cohorte}-DIR` devuelve A y B a Administración por sus parejas vigentes y A, B y C a Dirección global. Un ámbito de Administración sobre D verifica que el filtro excluye clientes inactivos. Almacén tiene pareja de trabajo y la cuenta Portal es titular de A. Ambos reciben 403. La cuenta A tiene ciudad y país visibles, domicilio y destinatario de entrega privados. El contrato solo proyecta ID, nombre, código, ciudad y país. El callback verifica paginación con límite 1 sin ampliar la cohorte.

La auditoría compara las huellas de clientes, cuentas, ámbitos, naves, contactos, auditoría de negocio, inventario, avisos y trabajos de la cola. Las operaciones de autenticación de los cuatro usuarios sintéticos quedan identificadas aparte. El archivado revoca sus sesiones, retira cuatro ámbitos, cuatro cuentas y tres naves y deja archivados los cuatro clientes. La cohorte RL31DEC3253 ratificó el directorio en Firefox sobre HTTPS/MySQL con Backend `28524c37`, sin escrituras de negocio durante la consulta.

### Ensayo integrado del ciclo de comprobación documental .68

31/12/2026 · 08:31 Madrid · Administración y Almacén · Servidor_MONGE. DEC-001 y DEC-002. Punto inicial en `codex/mobile-fase3/receipt-check-lifecycle-fixture`, base `aa4b6d9e`, con OpenAPI agregado 1.8.0-lab.76. La cohorte preparará un albarán sintético con PDF privado, dos controles de alcance y ninguna tarea primaria. Se acreditarán el alta .51, toma Mobile, incidencia .64, resolución .65, reanudación .66, descarga .63 y cierre .58 sobre la misma entrada sin ampliar API. Siguiente punto: compartir manifiesto con el consumidor y cotejar transiciones, custodia, auditoría y cero inventario en SQLite antes de Plan. Ensayo HTTPS/MySQL reservado a coordinación.

El opt-in `-AgendaBlind -ReceiptCheckLifecycle` combina solo las capacidades documentales necesarias. La semilla carga en almacenamiento privado un PDF sintético de 606 bytes y dispone un control con toma Web y otro de pareja ajena. La entrada primaria queda elegible para el alta .51 desde Mobile. El consumidor `test-receipt-check-lifecycle-consumer.ps1` recibe la pareja, el albarán, los controles y la huella PDF por `MAXIMO_LAB_RECEIPT_CHECK_LIFECYCLE_*` y ejerce la misma tarea durante todo el ciclo.

El foco SQLite pasó 1 prueba y 64 aserciones. Acredita alta real v1, toma v2, incidencia v4, resolución v5, reanudación v6, una descarga privada entre reanudación y cierre y el acuse de v8 desde otra sesión. El auditor enlaza los ocho eventos y la descarga de la misma entrada, verifica el paso confirmado y deja intactos PDF, entradas, avisos, existencias y reservas. La retirada archiva dos clientes y revoca dos ámbitos. Sin contrato ni migración adicionales. Firefox sobre HTTPS/MySQL verificó RL31DEC3254 en 33,2 s con Backend `a0d5f751` y Mobile `fe98618b`. Administración dio de alta la tarea desde Mobile. Almacén conservó la misma tarea durante la toma, la incidencia, la resolución de Administración, la reanudación, la descarga privada y el cierre en v8. La auditoría concilió ocho eventos, una descarga y cero movimientos de inventario. Se acreditaron la retirada completa de la cohorte y el retorno a `21264e7d`.

Ambos lanzadores quedan disponibles como recorridos autónomos con el contrato agregado 1.8.0-lab.77 de 231 operaciones, sin cambios de implementación ni migraciones respecto de `28524c37`.

### Navegación de Clientes a capacidad de ubicación .68

31/12/2026 · 08:42 Madrid · Administración · Servidor_MONGE. DEC-001 y DEC-002. Trabajo de fixture en `codex/mobile-fase3/executive-client-capacity-fixture` desde `1226cb59`, contrato .77. Preparar dos parejas del directorio .67 con ubicaciones de capacidad acreditada y un tercer cliente activo fuera de ámbito. Reutilizar el alta de ubicación del Diseñador y el auditor del directorio. Primer punto de relevo: compartir el manifiesto con Infra y acreditar lecturas y alcance en SQLite y Plan. Ensayo HTTPS/MySQL reservado a coordinación.

El opt-in `-ExecutiveClientCapacity` reutiliza la cohorte .67 y activa las dos lecturas del recorrido. A y B tienen una nave dedicada y una calle acreditada con 24 y 16 palés disponibles, respectivamente, y ocupación conocida cero. C tiene una nave dedicada y una calle acreditada que Dirección puede consultar. Administración conserva las parejas A/B y recibe 404 al solicitar C o cruzar IDs de distintas parejas. `test-executive-client-capacity-consumer.ps1` recibe los datos por `MAXIMO_LAB_EXECUTIVE_CLIENT_CAPACITY_*`.

El auditor compara clientes, naves, ámbitos, contactos, ubicaciones, medidas, stock, reservas, compromisos, avisos y cola. La preparación usa el Diseñador canónico y carece de entradas o movimientos de stock. La retirada archiva cuatro clientes, desactiva cuatro naves, cuatro ámbitos y cuatro cuentas sintéticas y revoca sus sesiones. Pasaron 9 pruebas y 182 aserciones en SQLite. El contrato .77 queda intacto. La ejecución Firefox sobre HTTPS/MySQL queda para la ventana coordinada.

### Historial móvil de una comprobación documental .69

Servidor_MONGE · Almacén y Administración · DEC-001 y DEC-002. Base .67 `28524c37`. OpenAPI 1.8.0-lab.78 de 232 operaciones en `fe42ae4c`, SHA-256 `276fdbad4242968124a0e6b54af94b96584121dade39619dbc9083052c04eae9`. Swagger y compilación de 301 validadores Ajv aprobadas.

`WMS_MOBILE_LAB_RECEIPT_CHECK_HISTORY` habilita el GET `/tasks/{task}/receipt-check-history` con capacidad `tasks.receipt-check.history.read`. Usa la visibilidad de tareas de recepción y la procedencia de la comprobación .51. Administración necesita la pareja vigente y Almacén debe ser el responsable actual. La consulta puede hacerse con una toma vencida, desde otra familia o cuando la tarea está cerrada y conserva su responsable. Usa el orden de registro WMS y páginas de 25 por defecto, con máximo 50.

Cada fila sirve el evento, estado, versión y fecha UTC. Un valor operativo no reconocido se representa como `unknown` con estado y versión nulos. Se omiten las fechas imposibles. Los motivos, personas, claves, evidencias y datos del albarán permanecen en WMS. El foco SQLite pasó 2 pruebas y 84 aserciones con el ciclo completo, límites de acceso, estabilidad entre páginas y cero escrituras durante la lectura.

El opt-in autónomo `-ReceiptCheckHistory` usa `test-receipt-check-history-consumer.ps1`. Reutiliza una sesión y semilla de incidencia .64/.65 y completa mediante los comandos documentales WMS hasta versión 8. El callback verifica el historial `create,acquire,start,incident,resolve,resume,confirm_step,close` y la denegación para un segundo operario del mismo par y una tarea ajena. La auditoría compara todas las filas de la tarea, los eventos, los avisos, el inventario y los controles. La retirada archiva dos clientes, cuatro ámbitos, la cuenta de control y la sesión sintética inicial. La prueba HTTPS/MySQL queda para la ventana coordinada.

### Inicio y cierre operativo de citas internas .70

31/12/2026 · Almacén y Administración · Servidor_MONGE. DEC-001 y DEC-002. Punto inicial en `codex/mobile-fase3/operational-bookings-backend`, base integrada `1226cb59`. `BookingStatusChanges` autoriza al perfil Almacén los estados operativos de citas sin solicitante cliente. Mobile acotará la ejecución a `planificado` → `en_curso` → `completado`, por pareja vigente y solicitante interno activo identificado. `ProcessBookingStatusChangedJob` conserva el canal interno de base de datos. El job de un estado superado no entrega tras una transición posterior. Primer relevo: fijar OpenAPI provisional .79, acreditar idempotencia, ámbitos y colas en SQLite y reunir .69 ratificado sin tocar Web ni abrir recinto.

El pin agregado `.79 f491fd06` conserva .78 y 236 operaciones, SHA-256 `239d3d9bf39b04bfa2212b278734e049be84b2f5fa32c2051cc711f33f3f4f95`. Swagger, Hey API y 305 validadores Ajv pasan. `WMS_MOBILE_LAB_BOOKING_OPERATION` anuncia `bookings.operate` y sus parejas exactas a Almacén. La cola es propia del rol y el contexto completado ofrece `nextAction:null`. Cada auditoría y acuse recuperable acredita el estado previo y el resultante, con la pareja original vigente.

La cohorte `-BookingOperation` reutiliza la solicitud y el cambio de estado Web para preparar una cita interna y un control fuera de alcance. El solicitante es Administración sintética y el titular de Portal actúa como control. El callback recibe las referencias, plazas y franja en `MAXIMO_LAB_BOOKING_OPERATION_*`. El lanzador coteja dos trabajos del registro canónico contra los eventos y consume exclusivamente su cola SQL privada. El trabajo inicial queda obsoleto al alcanzarse el cierre y el aviso final se entrega por base de datos al solicitante interno acreditado. El auditor comprueba dos acuses/eventos, agenda y almacén sin otros cambios, y retirada de dos clientes, dos naves, tres cuentas y dos ámbitos.

El foco SQLite inicial pasó 4 pruebas y 177 aserciones. Acreditó ambos avisos al entregar cada trabajo en su estado vigente, la caducidad del aviso intermedio al procesarlos juntos, la precondición caducada tras editar el muelle o actuar en Web y la reversión de cita, auditoría, acuse y cola ante fallo. La candidata incorpora .69 `92b1719e` ratificada en RL31DEC3256. Pendiente Firefox HTTPS/MySQL en la ventana coordinada.

### Panel de turno ejecutivo desde Mobile .73

31/12/2026 · Dirección y Administración · Servidor_MONGE. DEC-001 y DEC-002. Punto inicial en `codex/mobile-fase3/executive-shift-board-backend`, base integrada `a49e8ef4`. Reutilizar la clasificación Web de tareas y tomas con proyección SQL mínima por pareja expresa para ambos perfiles. Próximo punto: contrato provisional .81 y foco de aislamiento, estados, filtros y paginación. Incorporar el corte real .71 como ancestro literal. Quedan fuera del recorrido de lectura las opciones globales, responsables, cargas individuales y motivos de incidencia. Ensayo HTTPS/MySQL reservado a coordinación.

`GET /executive/shift-board` usa la capacidad `executive.shift-board.read` y requiere una pareja registrada y vigente también para Dirección. Reutiliza el orden, la clasificación y la paginación Web de 30 filas. Los criterios de estado, prioridad y toma se aplican antes del resumen y de la página. Los elementos devuelven identificador, tipo de origen, estado, prioridad y vigencia de la toma. El contrato 1.8.0-lab.81 agregado tiene 239 operaciones, pin `5fadba9e` y SHA-256 `a1b88b321a11b302af5fa59d2169749128bfb726fe71f5c6afddcc72ace14c31`. Swagger, Hey API y 313 validadores Ajv pasaron. El árbol `4d2604ef` incorpora literalmente .71 `8bd78169`, ratificado en RL31DEC3258, y conserva este YAML.

La cohorte `-ExecutiveShiftBoard` acredita tres tareas en una pareja autorizada, con una incidencia y una toma vencida. La pareja de control conserva una tarea abierta y queda fuera de las lecturas. El auditor coteja expedientes, tareas, pasos, eventos, alcance, almacén y cola dedicada antes y después de las consultas. La retirada archiva dos clientes y desactiva tres ámbitos creados para el ensayo. El Plan RL31DEC3259 pasó con el callback de Mobile `be82c551`. El lanzador también rechazó el Plan combinado con `-PortalBookingNotices`. Pasaron 39 pruebas y 1.018 aserciones en SQLite sobre la candidata integrada. Incluyen el fixture, el perímetro Mobile, el Panel de turno Web, sus propuestas, U04 y avisos de Agenda.

### Propuestas operativas del Panel de turno .74

31/12/2026 · Dirección y Administración · Servidor_MONGE. DEC-001 y DEC-002. Base .71 `8bd78169`, rama `codex/mobile-fase3/executive-shift-board-proposals-backend`. El Panel de turno Web obtiene las propuestas de `ShiftBoardProposals` y usa su orden de prioridad, fecha y fuente. Mobile reutilizará esa consulta para una pareja vigente expresa y proyectará solo tipo, referencia operativa y fecha. Siguiente punto: cerrar contrato .82 y verificar par ajeno, filtros, paginación y ausencia de escrituras antes de componer la .81 ratificada. Validación prevista en SQLite y Plan.

El opt-in `-ExecutiveShiftBoardProposals` habilita únicamente `WMS_MOBILE_LAB_EXECUTIVE_SHIFT_BOARD_PROPOSALS`. `GET /executive/shift-board/proposals` exige las dos claves de pareja, permite filtrar los tipos WMS y devuelve `type`, `reference` y `referenceDate`. Conserva el orden de prioridad y fuentes Web. La proyección excluye cantidades, lotes, notas y enlaces. Si falta un texto acreditado en la fuente se devuelve una referencia nula, salvo los rótulos Web de pedido y recuento.

La cohorte usa dos entradas vinculadas a avisos de recepción y un manifiesto con una salida en preparación. Mantiene una entrada sin aviso y otra en una pareja ajena como controles. Tres cuentas sintéticas ejercitan Administración, Dirección con pareja vigente y Almacén. El auditor compara fuentes, tareas, cuentas, ámbito, inventario, avisos y cola; archiva cuentas, ámbitos, clientes y naves después del ensayo. Pasaron 2 pruebas Mobile con 67 aserciones y 5 pruebas Web con 96 aserciones en SQLite. El callback `test-executive-shift-board-proposals-consumer.ps1` recibe el manifiesto por `MAXIMO_LAB_SHIFT_BOARD_PROPOSALS_*`. Se incorpora `.81 740729c8`, ratificada en RL31DEC325A. Pendiente el ensayo HTTPS/MySQL de las propuestas.

### Operaciones diarias registradas desde Mobile .76

31/12/2026 · Dirección · Servidor_MONGE. DEC-001 y DEC-002. Base .74 `b00c69a0`, rama `codex/mobile-fase3/executive-daily-operations-backend`. El índice Web permite el rol mínimo Almacén y selecciona cualquier cliente activo. Su ruta, controlador y middleware no acreditan una autorización específica de administración para leer todo un cliente. Mobile reutilizará el criterio `MobileAccess::globalExecutive` para Dirección corporativa y comprobará cliente activo con cada lectura. Siguiente punto: cerrar contrato .83, acreditar el día ausente frente a ceros y los saldos registrados, paginar líneas minimizadas y preparar la cohorte autónoma de SQLite y Plan.

El contrato `1.8.0-lab.83` añade `GET /executive/daily-operations`. `WMS_MOBILE_LAB_EXECUTIVE_DAILY_OPERATIONS` anuncia `executive.daily-operations.read`. El cliente se valida como activo y la fecha se trata como día calendario de Madrid. La respuesta mantiene los saldos guardados y distingue `day: null` de un día con cero. El desglose usa `DailyOperationTotalsService::sectionBreakdown`, con líneas paginadas de sección y cantidad en orden WMS. La consulta conserva los asientos, las notas, las personas y las facturas en sus sistemas de origen.

La cohorte `-ExecutiveDailyOperations` añade clientes sintéticos A/B y un cliente inactivo, con líneas manuales y sus asociaciones WMS de gestión y viaje. El caso A acredita apertura 37, almacenados 43, movidos 10 y previstos 39. La fecha control de A no tiene asiento y B tiene cero registrado para la misma fecha. Administración y Almacén conservan una pareja A y reciben 403. El auditor coteja días, líneas, cuentas, clientes, ámbitos, existencias, operaciones, facturación, avisos y cola antes de retirar la cohorte. Pasaron 3 pruebas con 81 aserciones SQLite. La prueba HTTPS usa `test-executive-daily-operations-consumer.ps1` y `MAXIMO_LAB_EXECUTIVE_DAILY_OPERATIONS_*`.

### Ciclo de una cita de Agenda .77

31/12/2026 · Portal y Administración · Servidor_MONGE. DEC-001 y DEC-002. Base Backend .74 `b623afcf`, rama `codex/mobile-fase3/booking-lifecycle-backend`. El opt-in autónomo `-BookingLifecycle` usa las cuatro operaciones de Agenda ya integradas y su contrato vigente. Se crean dos clientes, tres naves y cuatro cuentas sintéticas. Administración tiene una única pareja acreditada. El titular del cliente B conserva una cita de control.

El callback de Mobile registra una única solicitud sin nave, asigna la franja y aprueba. La ventana verifica los tres eventos, los tres acuses y los dos trabajos canónicos contra la misma cita. Ejecuta solo el trabajo exacto de aprobación tras acreditar al titular solicitante. El trabajo general de alta permanece intacto y sin reservar en la cola privada, porque su selector de destinatarios alcanza a los perfiles internos activos de todo WMS. La segunda fase abre esa cita y marca el único aviso personal. El auditor coteja su vínculo y lectura, la entrega por base de datos, la cita y pareja de control, huellas de almacén vacías, calendario intacto y la cola aislada. El cierre archiva las cuentas y ámbitos sintéticos aun si el callback falla.

SQLite pasó 14 pruebas y 635 aserciones. El foco acredita también el rechazo de un trabajo alterado, sin generar avisos. El ensayo HTTPS/MySQL usa `test-booking-lifecycle-consumer.ps1` en dos fases, `write` y `read`, con entrega intermedia local. La ventana real queda para coordinación.

### Previsualización del código interno de bulto de Packing .78

31/12/2026 · Almacén · Servidor_MONGE. DEC-001 y DEC-002. Base .76 `dd40983c`; rama `codex/mobile-fase3/packing-barcode-preview-backend`. El detalle Mobile reutilizará el perímetro de etiquetas de Packing y el selector de bulto activo de `PackingStation`. Las barras provendrán del mismo cálculo Code 39 que el SVG de etiqueta Web. Próximo punto: fijar .84, comparar salida Web byte a byte, acreditar denegación de bulto anulado/pareja ajena y diseñar el Plan autónomo de lectura.

El contrato `1.8.0-lab.84` añade `GET /tasks/packing/{job}/parcel-labels/{parcel}/barcode` con `packing.barcode.preview`. Requiere lectura de Packing y etiquetas activadas, además de `WMS_MOBILE_LAB_PACKING_BARCODE_PREVIEW`. La consulta coteja cuenta, pareja, trabajo embalado o entregado y bulto activo. Devuelve identificadores de contexto, código PKG existente, ancho 632 y las 190 barras Code 39 ordenadas. `LogisticBarcode` comparte la geometría con las vistas Web. Se verificaron los bytes anteriores de los cuatro SVG WMS para muestras canónicas.

La cohorte `-PackingBarcodePreview` reutiliza dos embalados del ensayo de etiquetas, dos bultos activos y uno anulado en el trabajo de la cuenta principal. El callback `test-packing-barcode-preview-consumer.ps1` recibe código y geometría en `MAXIMO_LAB_PACKING_BARCODE_PREVIEW_*`. El auditor coteja los trabajos, bultos, inventario, expediciones, destinatarios, avisos y cola. El aislamiento de alertas de stock se aplica únicamente a la preparación sintética. Pasaron 3 pruebas con 46 aserciones en SQLite, con barras idénticas a la vista Web y cruces 404. Pendiente el ensayo HTTPS/MySQL coordinado.

### Liberación de toma de picking sencillo .79

31/12/2026 · 09:47 Madrid · Almacén y Administración · Servidor_MONGE. DEC-001 y DEC-002. Base `dd40983c`, rama `codex/mobile-fase3/picking-release-backend`. El comando canónico `TaskCommands::execute('release')` deja la tarea pendiente y libre. Administración puede asignarla de nuevo mediante `assign`, tras lo cual Almacén toma la tarea desde Mobile. El primer incremento se limita a una preparación unitaria sencilla y pendiente antes de iniciar trabajo físico. Se verificará la toma de la misma familia, la reserva íntegra, el acuse por autor, la asignación posterior y la ausencia de cambios en pasos, bultos, expedición y existencias.

`WMS_MOBILE_LAB_PICKING_RELEASE` habilita contexto, liberación y comprobante por `picking.release` en la pareja acreditada. El POST requiere una toma vigente de la misma familia, versión y motivo. Reutiliza el comando WMS y su acuse de evento sin añadir tablas. Solo su autor puede recuperar el comprobante con la pareja vigente después de reiniciar o cambiar el responsable. Los controles de inicio, oleada, faltante y reserva se aplican antes del comando. El contrato 1.8.0-lab.85 agrega las tres operaciones sobre .84 `dc6b998f`, con SHA-256 `6a41059610b921b4247ef8736d5ed1ab43dca26eddf256b37fb36dd5a3987709`. El generador Mobile validó Swagger, Hey API y 329 esquemas Ajv.

`-PickingRelease` prepara dos parejas sintéticas y el callback `test-picking-release-consumer.ps1`. Desde v2 el operario toma la tarea v3 y la libera v4. El auditor comprueba un acuse, una sola toma, el paso pendiente, nueve unidades reservadas, ningún movimiento nuevo y el expediente de control intacto. Retira cinco ámbitos y dos naves y archiva los dos clientes. SQLite verificó el acuse tras una asignación Web y una toma nueva de Almacén, el rollback al fallar el acuse, la denegación de una oleada y la ausencia de acuse Mobile para una liberación Web. La ejecución HTTPS/MySQL queda para coordinación.

### Conciliación de faltante de picking desde Mobile .80

31/12/2026 · 10:04 Madrid · Administración · Servidor_MONGE. DEC-001 y DEC-002. Base `9244ef15`, rama `codex/mobile-fase3/picking-shortage-reconciliation-backend`. El comando `PickingShortageCounts::reconcile` verifica la vigencia del recuento ciego y actualiza el faltante, su cursor y su auditoría. La disponibilidad deja de descontar las unidades previamente liberadas por el circuito WMS de ese faltante. Este corte requiere un recuento ciego cerrado, su pareja vigente y un motivo, verifica el acuse por autor y deja la preparación, reservas, movimientos y lecturas del recuento intactos. Se preparará una cohorte sintética con estados y pruebas de concurrencia Web y Mobile.

`WMS_MOBILE_LAB_PICKING_SHORTAGE_RECONCILE` activa `picking.shortages.reconcile` para Administración con pareja vigente. El contexto devuelve un UUID del recuento, su fecha de cierre y una precondición cuando la huella WMS sigue vigente. El POST registra su motivo solo en la auditoría canónica. El acuse conserva UUID y fechas UTC, se limita al creador desde otra sesión con la misma pareja y expediente visible. Si Web concilia primero, Mobile devuelve conflicto y carece de acuse. Si Mobile concilia primero, la repetición Web no escribe un segundo evento. Todo el acto se revierte ante un fallo de auditoría. El contrato 1.8.0-lab.86 tiene 248 operaciones, pin `c5a7d94e` y SHA-256 `edc04fcd3d74beda12971a07bfe9b586c6aa5d269bf49a217dfae97624ec53ed`. El generador canónico compiló 332 validadores.

`-PickingShortageReconciliation` reutiliza el caso sintético de faltante y su recuento ciego cerrado. Conserva nueve unidades físicas y reservadas, cero unidades disponibles antes y después, los movimientos y la pareja de control. El callback `test-picking-shortage-reconciliation-consumer.ps1` recibe la cuenta de Administración que concilia, otra cuenta habilitada para la misma pareja, el operario de control y un faltante ajeno. El auditor requiere una única conciliación, un evento y un acuse con el cierre original. Retira seis ámbitos, dos clientes, dos naves, la programación y la cuenta de control sintética. Pasaron 22 pruebas y 701 aserciones en SQLite. El caso histórico con esquema mínimo conserva su omisión cuando la tabla canónica existe. La ventana HTTPS/MySQL queda para coordinación.

### Repetición del recuento de un faltante de picking desde Mobile .82

31/12/2026 · Administración · Servidor_MONGE. DEC-001 y DEC-002. Base `c056503c`, rama `codex/mobile-fase3/picking-shortage-repetition-backend`. El comando `PickingShortageCounts::repeat` abre un recuento ciego con los operarios originales cuando el recuento anterior ha cerrado y sigue siendo el del faltante sin conciliar. Puede sustituir una fotografía obsoleta. El contrato provisional .87 conserva el cierre anterior y proyecta un comprobante del nuevo recuento para la identidad creadora y la pareja vigente. Se probarán las precedencias de Web y Mobile y la conservación del inventario y de las lecturas previas.

### Albarán de salida emitido en Expediciones Mobile

31/12/2026 · 10:27 Madrid · Almacén · Servidor_MONGE. DEC-001 y DEC-002. Base `c056503c`, rama `codex/mobile-fase3/dispatch-delivery-note-backend`. Perímetro previsto para Almacén y Administración en su pareja vigente. Se reutilizan la salida emitida del manifiesto o su origen histórico acreditado, la validación del pedido y el PDF Web. Archivos previstos: servicio de Expediciones, API Mobile, OpenAPI y prueba focal. Pendiente implementar y verificar con SQLite; primer paso, fijar los dos GET en el pin provisional .88. Trabajo local coordinado, sin publicación.

### Expedición de una salida de manifiesto firmado desde Mobile .84

31/12/2026 · Administración · Servidor_MONGE. DEC-001 y DEC-002. Base `9f0a74a3`, rama `codex/mobile-fase3/dispatch-manifest-departure-backend`. Se reutiliza `GoodsDispatchWorkflowService::changeStatus` sobre una salida preparada y el manifiesto vigente, con `leave_pending` como en Web. El LAB exige Administración, pareja viva, DECA e integraciones apagadas y cola dedicada. El foco SQLite verifica que se expide una sola vez, que el PDF y los avisos conservan su circuito y que el autor recupera el acuse tras iniciar otra sesión. La cohorte prepara y firma por WMS, comprueba los 10 descontados y el resto pendiente del pedido. El lanzador coteja y retira dos trabajos de la cola dedicada con cero intentos. El recorrido HTTPS/MySQL queda para coordinación.
