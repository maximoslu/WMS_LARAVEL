# OM-018 · Consolidación del piloto operativo 01

## Continuidad y alcance

20/12/2026 · Administración / TRABAJO. Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`, origen `maximoslu/WMS_LARAVEL`. Base productiva `e8a5a7a885c08f617e3de86b0b7948a9e2509cc1` y Forge `86301319` cotejados directamente. El principal `39d4212` mantiene seis cambios versionados y 3.865 archivos ajenos. Worktrees separados para la preparación clásica y los datos. CASA no estaba accesible. Se mantiene la clasificación formal de 29/79 vigentes y 29/91 históricos hasta la aceptación del piloto.

El primer punto de control `40dd3f07add168d242050056d761d93518a408b6` agrupa los cambios reutilizables sin DDL. `a46ec8ac8043e0260cf405e550e8abc68962537e` incorpora preferencia de aviso por recepción, maestro de vehículos y observación de diferencias sin ajuste automático. La candidata funcional `e5145b7124a56af4feb0450528815e8674cf77b9` elimina una referencia redundante al JavaScript que ya se carga con el paquete principal, causa del 500 detectado por la suite en Expediciones. Los códigos de esta matriz agrupan los puntos de la orden textual. PIL-013 conserva la separación indicada por Dirección. El [diff funcional](https://github.com/maximoslu/WMS_LARAVEL/compare/e8a5a7a885c08f617e3de86b0b7948a9e2509cc1...e5145b7124a56af4feb0450528815e8674cf77b9) identifica el conjunto exacto de archivos.

## Matriz PIL-001 a PIL-019

Los tramos descritos como implementados están desplegados en la release de esta entrega. PIL-011 conserva el motor existente y sigue abierto para la asignación automática desde el circuito clásico. PIL-007, PIL-012, PIL-013 y PIL-017 conservan los límites indicados. La comprobación física y la conformidad de Almacén siguen pendientes.

| Punto | Resultado y límite |
| --- | --- |
| PIL-001 · Transportista opcional | Recepción ordinaria con modalidad agencia admite matrícula, empresa y NIF en blanco. La validación documental de modos explícitos y de TI-AUTOMOTIVE se conserva. |
| PIL-002 · Agencia predeterminada | Las nuevas entradas ordinarias usan Agencia con viaje MAXIMO falso. Los registros antiguos con propio explícito conservan su circuito. |
| PIL-003 · Formulario y márgenes | Los campos del servicio y del transportista se agrupan en una cuadrícula adaptable. El formulario existente conserva fechas, lote, picos y sus validaciones. |
| PIL-004 · Etiquetas | Marca corporativa en la etiqueta de matrícula interna, dimensiones de impresión y Code 39 conservados. Impresora, etiqueta física y lector quedan para Almacén. |
| PIL-005 · Aviso de entrada | Casilla visible marcada de inicio. El aviso nuevo sale al confirmar, con o sin albarán disponible. Desactivar bloquea cola y consumidor. Los reintentos usan una versión estable. La preferencia histórica nula conserva el comportamiento anterior de documentos ya existentes. |
| PIL-006 · Inventario por ubicación | Recorrido de una ubicación cada vez, nave y cantidades teóricas, progreso, confirmación y reanudación. Los pendientes se muestran antes que las revisiones. |
| PIL-007 · Diferencias y autorización | Registra cantidades físicas, mercancía inesperada, notas, diferencia y auditoría sin mutar existencias. La discrepancia impide cerrar el inventario como conforme. La aprobación y el ajuste siguen en Recuentos físicos, con revalidación de movimientos y rol administrativo. La creación del recuento desde la discrepancia sigue siendo manual. |
| PIL-008 · Disponibilidad | La selección muestra pallets, unidades o picos según formato y el saldo que puede añadirse a la misma línea. La petición conserva resolución en servidor y el stock se valida bajo bloqueo al reservar o expedir. El ámbito de un usuario vinculado no puede cambiar por parámetro. |
| PIL-009 · Servicio urgente | Cauce normal marcado inicialmente. Premium en rojo suave con recargo explícito sin importe. Ventanas y validación del servicio se conservan. |
| PIL-010 · Prioridad y cancelación | Indicador Premium separado del estado, también en cancelados. El motor conserva historial, protege expedidos y libera reservas cuando el pedido es cancelable. |
| PIL-011 · Panel de turno | El motor existente conserva asignación exclusiva, estados y recuperación. Pendiente el disparador automático desde el pedido clásico. El pedido puede llegar sin nave inequívoca y la fuente de picking guiado exige laboratorio. No se asigna origen por suposición ni se abre la puerta global. |
| PIL-012 · Preparación y carga | La salida clásica indica el siguiente paso y enlaza las líneas de carga o el cierre. La distinción entre carga física y expedición se conserva. Pendiente un asistente completo de preparación general con confirmación de matrícula fuera del circuito guiado de laboratorio. |
| PIL-013 · Almacén visual 2D/3D | Aviso cuando falta el plano y acceso al editor existente sólo en nave configurable. Conserva el visor y la revisión 2D/3D. Medidas y diseñador gráfico libre quedan pendientes. |
| PIL-014 · Transporte del grupo | Monge y subcontratado cuentan como servicio. Agencia y transporte del cliente no cuentan. El emisor y la identidad fiscal del DECA conservan su separación existente. |
| PIL-015 · Maestro de vehículos | Alta, edición, capacidad, carga útil, titular, activo/inactivo y auditoría para oficina autorizada. Las entradas, salidas y manifiestos ofrecen flota Monge activa. La migración recupera la flota configurada y deja sin completar las capacidades desconocidas. Los documentos emitidos conservan su fotografía. Las plantillas cerradas de DECA rápido mantienen su configuración específica. |
| PIL-016 · Expediciones multicliente | Consulta global y filtros de cliente, nave, transportista, matrícula, fecha, estado y referencia. La consulta se separa de las acciones reservadas al par operativo. Los operarios y oficinas vinculadas conservan su ámbito. El filtro original derivaba de las habilitaciones operativas, no de la activación del cliente. |
| PIL-017 · Correo corporativo | Plantilla común de entrada, pedido y expedición, con identidad corporativa y textos en español. Se ensayan composición y adjuntos en laboratorio. Queda aceptación de renderizado en bandejas Gmail y Outlook reales. |
| PIL-018 · PDF expedido | El trabajo se encola al expedir y adjunta el PDF de la salida validado y generado dentro del mismo cliente. Distingue expedición de entrega, mantiene la notificación interna de cierre y evita un segundo envío al completar. |
| PIL-019 · Historial DECA | Tabla, filtros y paginación con columnas del documento emitido. Se conservan QR, descarga, emisión y datos históricos. |

### Migraciones, protección y reversión

Dirección autorizó ambas migraciones tras verificación. `2026_12_20_163000_add_receipt_confirmation_notification_preference` agrega un booleano nulo para diferenciar registros históricos. `2026_12_20_163100_create_transport_vehicles` agrega la ficha de flota y copia sólo la flota configurada, sin atribuir cargas o capacidades. Laboratorio MySQL aislado 129 → 131 → 129 → 131, con el mismo inventario sintético y la misma huella en cada punto. El código anterior `e8a5a7a` arrancó sobre el esquema 131, registró las rutas clásicas y leyó correctamente una partida de 15.000 unidades. El retorno productivo ordinario reactiva la release anterior y conserva las migraciones, las preferencias y las fichas creadas.

Factusol sigue como único emisor, prefacturación aplazada, DECA conserva su circuito, devoluciones por Entradas desde cliente y Monge conserva la planificación 2027–2028. El trabajo no abre Benchmark 03 ni modifica credenciales, entorno productivo o puertas de laboratorio.

## Validación de laboratorio

- Suite Laravel sobre el SHA funcional final, 1.410 pruebas aprobadas, 14.538 aserciones y una omisión. La prueba que detectó la referencia redundante al paquete de Expediciones forma parte de este resultado.

- MySQL 8.4.13 aislado, 282 pruebas y 2.350 aserciones del conjunto de permisos, stock, documentos y notificaciones. Tras el ajuste del paquete JavaScript, 14 pruebas y 487 aserciones por motor en navegación, expediciones y flota.
- JavaScript 50 casos conformes. Vite 89 módulos compilados. Pint y revisión del diff conformes. PHP 8.4.29.
- Recorrido ficticio de recepción de 15 palés × 1.000, reserva de 3.000, carga y expedición con reintento. Resultado 12 palés, 12.000 unidades, reserva liquidada y movimientos de +15.000 y −3.000. El correo de expedición adjunta un PDF generado y se encola una sola vez. La tarea dedicada de preparación automática queda abierta en PIL-011.

### Capturas de Chrome con datos ficticios

| Recorrido | 1.440 px | 1.024 px | 390 px |
| --- | --- | --- | --- |
| Entrada ordinaria | [Antes](evidencias/om018/antes-entrada-1440.jpg) · [Candidata](evidencias/om018/integrada-entrada-1440.jpg) | [Candidata](evidencias/om018/integrada-entrada-1024.jpg) | [Antes](evidencias/om018/antes-entrada-390.jpg) · [Candidata](evidencias/om018/integrada-entrada-390.jpg) |
| Creación de pedido | [Antes](evidencias/om018/antes-pedido-1440.jpg) · [Candidata](evidencias/om018/integrada-pedido-1440.jpg) | [Candidata](evidencias/om018/integrada-pedido-1024.jpg) | [Antes](evidencias/om018/antes-pedido-390.jpg) · [Candidata](evidencias/om018/integrada-pedido-390.jpg) |
| Historial DECA | [Antes](evidencias/om018/antes-deca-1440.jpg) · [Candidata](evidencias/om018/integrada-deca-1440.jpg) | [Candidata](evidencias/om018/integrada-deca-1024.jpg) | [Antes](evidencias/om018/antes-deca-390.jpg) · [Candidata](evidencias/om018/integrada-deca-390.jpg) |

Las capturas corresponden al árbol previo al ajuste de carga del JavaScript en Expediciones. Los tres recorridos fotografiados conservan los mismos archivos en la candidata final. El desglose visual midió ausencia de desbordamiento de página en las resoluciones indicadas.

## Publicación y control de producción

20/12/2026, hora de Madrid. GitHub `main` avanzó de `e8a5a7a885c08f617e3de86b0b7948a9e2509cc1` a `e5145b7124a56af4feb0450528815e8674cf77b9` mediante push normal. Forge inició la release `86305694` a las 17:01:14, aplicó ambas migraciones, compiló 89 módulos de Vite, activó la release y reinició el worker. PHP 8.4.29 y MySQL 8.4.9. [Release Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86305694).

- **Conciliación sin diferencias.** Las huellas fila a fila de todas las partidas, reservas, movimientos, matrículas y series coinciden entre precorte y release activa. La cantidad física total y el último movimiento coinciden. EDELVIVES y TI-AUTOMOTIVE se comprobaron también por separado. Sin cantidades, artículos ni identificadores operativos en el expediente. [Precorte](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15750259) · [Control posterior](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15750355).
- **Migraciones y permisos.** Esquema 129 → 131. Dos fichas de flota procedentes del catálogo de configuración. Ninguna recepción histórica recibió una preferencia de aviso. Huellas idénticas para clientes, permisos seleccionados de usuarios, ubicaciones, naves, recepciones, salidas, pedidos y cuarentena. Autoservicio, integraciones de laboratorio, comprador y facturación se mantuvieron desactivados. [Control posterior](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15750371).
- **Operativa.** La cuenta autorizada de oficina abrió Stock y Pedidos, Expediciones clásica y global, Vehículos y el historial DECA. El formulario de nueva entrada mostró Agencia y la casilla de aviso marcada, sin guardarlo. En 49 muestras entre las 16:59 y las 17:04, `/up` y `/login` devolvieron 200 y los albaranes de cliente devolvieron 302 como invitado. El portal autenticado se cubrió en laboratorio. El worker quedó en ejecución y el scheduler cada minuto. El control agregado posterior no detectó errores recientes de Laravel ni trabajos pendientes o fallidos. DECA conserva su configuración previa. No se generaron movimientos o documentos ni se enviaron correos de prueba en producción. [Control posterior de servicios y retorno](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15750405).
- **Recuperación.** Se autenticó el respaldo cifrado de OM-009 de la misma jornada con restauración previa acreditada. La release anterior `86301319`, con su código, dependencias y assets, permaneció disponible después de la implantación. No fue necesaria la recuperación.

## Relevo

Almacén registra las pruebas físicas con lector, etiquetas, diferencias y carga parcial. Administración revisa diferencias en Recuentos físicos y conserva los permisos de cliente y nave. Antes de automatizar la creación de tareas, acordar cómo acreditar la nave en pedidos sin reserva o con reservas repartidas y probar la retirada de tareas canceladas con trabajo físico en curso. El diseñador gráfico 2D/3D se planifica en una orden separada. CASA debe consultar la referencia publicada antes de hacer cambios locales.
