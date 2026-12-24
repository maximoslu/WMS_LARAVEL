# UBIKA-AUDIT · Inventario funcional

**P** probado con un resultado observable · **O** pantalla recorrida · **D** descripción de proveedor o ayuda · **N** pendiente. Un enlace de menú se registra en el inventario de navegación, sin asignarle una homologación. La matriz desglosa capacidades accionables con sus identificadores.

| Bloque | Pantallas consultadas | Observaciones de alcance |
| --- | --- | --- |
| AUD-01 Oficina | `/panel`, `/incidencias`, `/salud-datos`, `/clientes`, `/productos`, `/operarios`, `/usuarios`, `/procesos`, `/flujos`, `/historial-cambios`, `/notificaciones`. | Propietario y Almacén entraron con cuentas independientes (P). Administrador vio Facturación y Tus almacenes, Almacén no los vio en su menú. Buscar por SKU devolvió ficha con cliente, Escape cerró (P). Favoritos, teclado vertical/Enter, tres idiomas, selector de nave personal, columnas y selección masiva, tabs de estados, roles, auditoría y restauración de ajustes observados (O). El ajuste de ancho del navegador no se aplicó efectivamente, por lo que queda pendiente móvil real. |
| AUD-02 Inventario | `/recepcion`, `/productos`, `/localizador`, `/mover`, `/kardex`, `/caducidades`, `/matriculas`, `/conteo`, `/inventario-anual`, `/calidad`, `/carga-inicial`, `/compras`, `/proveedores`. | Referencia, stock, reserva y caducidad separados en el portal. Cotejo de entrada altera stock, traslado conserva el total y retirada agrupa salidas con origen (P). Catálogo incluye EAN, validación, familia y etiqueta (O). Números de serie observados como filtro, documentados por API. Recuento ABC, revisión de diferencias, asiento de apertura validable y cuarentena observados (O). No se aprobaron ajustes o cambios de histórico. |
| AUD-03 Tareas | `/pda`, `/guia-pda`, `/turno`, `/admin`, `/recepcion`, `/reposicion`. | Guía de 22 pantallas; vinculación y cinco PIN comprobados. El perfil Carretillero de Nave 1 no recibió tareas libres en esa consulta. Recepción→cotejo→cierre→ubicación y regreso a cola (P). Picking mostró línea, origen, unidades/palés y faltante, y se soltó sin confirmar (P de navegación). Embalaje e impresión automática aparecen en la guía (D); faltan hardware, continuidad de packing y expedición de los casos nuevos (N). |
| AUD-04 Naves | `/almacenes`, `/almacenes/calles`, `/almacenes/nuevo`, `/familias`, `/almacen`, `/almacen/mapa-termico`, `/localizador`, `/replay`, `/simulacion`. | Fichas y capacidad de cuatro naves, calle de bloque y sugerencia en PDA (P). Familia incompatible A/B, asistente de estructura, 3D, calor ABC por periodo y replay (O). Simulador permite distinguir pool y asignación del trabajador, propone plantilla y plan PDA (O). Reconfiguración con ocupación, edición avanzada de hueco y simulación ejecutada quedan pendientes. |
| AUD-05 Portal | `/portal`, `/portal/stock`, `/portal/pedidos`, `/portal/entradas`, `/portal/caducidades`, `/portal/mensajes`, `/portal/facturas`. | Cuatro cuentas separadas (P). Menús adicionales observados desde los portales: envíos, devolución, destinatarios, reservas, equipo, seguridad, facturación, SLA, integraciones, informes, actividad y avisos. Recurrentes, carga Excel/CSV, aviso, descarga y conversación se vieron como controles (O), sin crear cuentas, nuevas claves, mensajes ni pedir cambios de permisos. |
| AUD-06 Dirección | `/panel`, `/turno`, `/informes`, `/prevision`, `/facturacion`, `/facturas`, `/servicios-vas`. | SLA, corte por agencia, equipo, colas, ocupación, productividad, informes exportables y facturación (O). Retirada de lote y simulación con +1 palé medio (P). La demo separa simulación, estimación y emisión. No se emitieron facturas ni se enviaron datos fiscales. |
| AUD-07 API | `/documentacion-api`, `/integraciones`, `/importaciones?tipo=pedidos`, `/impresoras`. | Seis GET de operaciones documentadas (P). Vista previa Excel/CSV y lectura de correo, webhooks y canales, puente y cola de impresión (O). Deltas, automatismos y webhooks declarados por proveedor (D), sin programación ni conexiones nuevas. |
| AUD-08 Transporte | `/expedicion`, `/trafico`, `/manifiesto`, `/envios`, `/traspasos`, `/devoluciones`, `/transportistas`. | Preparado → manifiesto → firma → tránsito, transporte propio y recogida en historial, filtros y anulación; estados de devoluciones e inspección (O). Configuración por agencia/servicio y recogida por nave observada. No se conectaron agencias ni se generaron etiquetas comerciales. El traslado probado en B fue dentro de una nave, no un traspaso entre naves. |

## Ampliación UBIKA-AUDIT-02

| Superficie | Opciones identificadas y límites |
| --- | --- |
| Administración | Pedidos tiene búsqueda, cliente/nave, pestañas de estado, fechas, selección, CSV/Excel y columnas. El detalle conserva fases, recuento por línea, documentos, tracking e historial. En un pedido iniciado bloquea el cambio de líneas y de nave. Sólo se cronometró una muestra válida de navegación al listado del portal, insuficiente para comparar rendimiento. |
| Clientes y artículos | Alta comercial con nombre obligatorio, referencia externa y fiscal opcionales. Enlaces separados a trabajo, tarifas, avisos y portal. El artículo exige cliente/SKU/nombre. Opcionales EAN, empaques, peso/medidas, familia, FNSKU/ASIN, país, arancel, ADR, frágil, pack virtual, lotes, series y caducidad. Se cambió una equivalencia de un artículo propio con stock y se cotejaron las partidas. Los cambios de técnica de un cliente con trabajo activo quedan pendientes. |
| Procesos | Plantillas Estándar, Oleadas, Zonas, FEFO, Series y Cross-dock. Defecto del almacén, asignación por cliente y editor de método, batch, rotación, lote/serie, superficies y secuencia de pasos. Configurar almacén describe cuatro estrategias de ubicación. No se guardaron cambios en estas pantallas. |
| Inventario | El recuento ciego tiene cola, histórico y aprobación de diferencias grandes. Calidad permite bloquear fila o lote, liberar, reprocesar, devolver a proveedor o merma, con exportación. Se verificó bloquear y liberar una fila propia. Aprobación de diferencias y modalidades de pallet pendientes de ensayo físico. |
| Naves y 3D | Asistente Identidad → Dimensiones → Estanterías → Equipamiento → Zonas → Muelles → Resumen. La pantalla indica que la fila de nave se crea al avanzar desde Identidad y que el plano se aplica al final. Visor busca SKU/EAN/lote/hueco/cliente. Mapa ofrece 7/14/30/60/90 días y filtro de nave. Replay permite pasos, velocidad y cronología. La simulación ofrece turno o proceso, técnica, plantilla, toritos, carritos, empaquetadores y CSV. |
| Portal | Se probaron alta, cancelación previa, stock por estado, dos caducidades propias, ASN, estado después de firma y lectura de un pedido importado en oficina. El albarán mostró una acción de impresión, sin acreditar el archivo descargado. Historial, delegación, XLSX desde el portal y aviso creado por cliente conservan ensayos abiertos. |
| Dirección | 13 informes preparados, filtros fechas/cliente/nave y acciones Excel/CSV/PDF. Preparación medida desde entrada hasta salida en horas laborables según la UI. Retirada presenta destino y origen, separado del saldo actual. Programación visible sin envío. La factura demo consultada por API permite cuadrar base, IVA, liquidado y saldo pendiente. |
| Transporte | Reparto propio y recogida por cliente aparecen como distintos modos. Enrutar a zona, manifestar y firmar pueden dejar estados diferentes en distintos objetos; la firma de los dos casos propios hizo aparecer Enviado. Solicitud de devolución, inspección, destino y reembolso son pasos separados. Ninguna agencia conectada ni prueba de envío comercial. |

## Superficies ampliadas en AUD-03

- Ayuda de procesos con buscador y enlaces que varían según el perfil; guía PDA por capítulos y ayuda del paso. Cuatro centros de ayuda para titulares con 12 preguntas cada uno. Ningún itinerario evaluado o certificado localizado. [Academia](MAXIMO_WMS_ACADEMIA_PROPUESTA.md)
- Equipo de almacén: modelos, dimensiones, peso, velocidades y alturas que la interfaz declara usar en simulación. El catálogo no acredita condiciones, modelos homologados ni capacidades reales de MAXIMO.
- El recuento ciego se puede enviar por hueco o referencia. Se encolaron dos partidas propias por SKU en Nave 2; una tarea anterior tuvo precedencia y se devolvió, sin contar. No hay cierre validado ni ajuste.
- Preparación de compra, proveedores y apertura son circuitos distintos. Se guardó un PO de una unidad sólo en Borrador. El asiento de apertura documenta validación, confirmación y recuperación; no se probó.
- El registro de matrículas muestra pedido, tracking, área, estado, marcas de creación/cierre y reimpresión de bulto. No se acreditó división física desde ese listado.
- Preferencias y teclado: columna EAN persistente y restaurada, foco al cuerpo tras Escape en buscador. Formulario de pedido con un panel visual sin semántica de diálogo detectada en el caso examinado. [Benchmark y métricas](UBIKA_BENCHMARK_USABILIDAD.md)

## Plantas de la demo

| Nave | Estanterías mostradas | Calles de suelo | Capacidad mostrada en palés | Ocupación mostrada |
| --- | ---: | ---: | ---: | ---: |
| 1 | 30 | 20 | 1.140 | 72 % |
| 2 | 30 | 16 | 924 | 59 % |
| 3 | 0 | 30 | 1.200 | 68 % |
| 4 | 0 | 30 | 720 | 74 % |

La tarjeta describe capacidad como estanterías más calles de suelo. En Nave 4, la ficha de calles mostró 535 ocupados de 720. La calle usada en B mostró 10 × 2, 19 ocupados de 20 y una referencia. La interfaz describe composición de un artículo y un lote por calle, regla no ensayada con colisión. Estas cifras pertenecen al entorno ficticio y no se trasladan como medidas reales a MAXIMO.

## Portales en las sesiones comprobadas

| Perfil de cliente | Referencias | Disponible en Inicio | Pedidos en curso | Comprobación adicional |
| --- | ---: | ---: | ---: | --- |
| Sencillo, Envases | 10 | 367.768 | 2 | Stock con Existencias, Disponible, Reservado y Apartado; pedidos históricos y recurrentes, entradas. Lectura posterior al caso A. |
| Mixto, Distribuciones | 10 | 64.116 | 2 | Abrió la ruta de Entradas tras acceder y se pudo volver a Inicio. |
| Avanzado, Alimentación | 10 | 45.588 | 3 | Caducidades por lote, ubicación y vencimiento, conversación y facturas con opción PDF. |
| Mixto, Materiales | 10 | 29.343 | 2 | Tablero con datos de su ámbito y navegación común visible. |

Los cuatro muestran menús nominalmente similares. Que un control esté disponible o restringido depende de reglas que requieren ejecutar el flujo con los permisos concedidos. Esta revisión no ejecutó comparaciones con cuentas ajenas ni certifica que sus permisos profundos sean iguales. Las cifras se observaron en momentos distintos de la demo y no son un corte único de negocio.
