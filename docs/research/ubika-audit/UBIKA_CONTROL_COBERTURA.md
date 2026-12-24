# UBIKA-AUDIT · Control de cobertura

## Inicio AUD-03 · DEC-001 y DEC-002

24/12/2026, Dirección / Administración, TRABAJO. Worktree aislado de C:/DEV/WMS_LARAVEL_PORTATIL, remoto maximoslu/WMS_LARAVEL. Rama local y remota codex/ubika-audit-2026 en e3987c2ff7a052177faab7a708a3ed667157c92a. Main remoto 721ffe5260e1a8af35327855948e7ae8212db8bc. El checkout principal queda en 39d4212, 558 por detrás, con sus seis cambios versionados y 3.865 entradas ajenas sin seguimiento. CASA no accesible. Forge se cotejará de nuevo antes del cierre. Los servicios locales en puertos compartidos carecen de acreditación de aislamiento para esta entrega y quedan fuera de uso.

Reparto: CSS y control visual, Academia y formación, plan y preguntas, y coordinación con observaciones en la demo. Se mantienen los 38 ensayos previos sin repetir salvo para resolver una diferencia. B3 conserva 7/10, sin reescaneo, y no se cambiarán técnicas de clientes de ejemplo para contrastar C4.

Reanudar por DEC-001 y DEC-002 sobre la rama de auditoría. Comprobar Forge, medir anchura CSS efectiva antes de acreditar cada viewport, leer ayudas y buscar evidencia sobre configuraciones pendientes. Registrar sólo descripciones y resultados agregados, sin publicar pantallas propietarias, credenciales ni datos de sesiones. DEC-003, producción y código funcional fuera de esta entrega.

### Control visual inicial AUD-03

Chrome de TRABAJO. Nueve viewports efectivos para Pedidos, ejes y filas en pantallas principales, y cuatro tamaños efectivos de PDA. Para Pedidos a 1366 la tabla empezó en Y 366 con 4 filas completas; a 390 empezó en Y 735 con 0 completas. PDA mostró acción Siguiente tarea visible entre 320 y 430. Ayuda autenticada buscable y contextual sin adquirir tarea. [Benchmark de usabilidad](UBIKA_BENCHMARK_USABILIDAD.md).

Forge, lectura verificada en listado, despliegue 86585553 Desplegado sobre main 721ffe5. El acta OM020 acredita un MySQL sintético previo ya detenido. Durante este corte Docker Desktop no expuso motor Linux y no apareció una referencia verificable de base compatible que pueda remontarse sin migrar. Reutilizar código y resultados visuales históricos de MAXIMO, con fecha, SHA y fixture, sin probar en puertos compartidos. Próximo tramo: portal titular, formación por rol, preferencias reversibles, ensayos de inventario solo con datos de auditoría.

## Cobertura final del corte AUD-03

La matriz se amplió en cuatro capacidades distintas. Se cuentan como probadas cuando existe al menos un caso de esa función. Los ensayos de envío de recuento y borrador de compra se consideran parciales por su límite operativo. Los estados de excepción dentro de una función no desaparecen al pasar su fila a «probada». No comparar este total con el avance del plan formal.

| Módulo | Documentadas | Probadas al menos en un caso | Pendientes | Bloqueadas | Fuera del ensayo |
| --- | ---: | ---: | ---: | ---: | ---: |
| AUD-01 Oficina | 7 | 5 | 1 | 1 | 0 |
| AUD-02 Stock | 11 | 10 | 1 | 0 | 0 |
| AUD-03 PDA | 7 | 7 | 0 | 0 | 0 |
| AUD-04 Naves | 7 | 5 | 2 | 0 | 0 |
| AUD-05 Portal | 7 | 6 | 1 | 0 | 0 |
| AUD-06 Dirección | 5 | 5 | 0 | 0 | 0 |
| AUD-07 API | 5 | 4 | 0 | 1 | 0 |
| AUD-08 Transporte | 6 | 4 | 1 | 0 | 1 |
| **Total** | **55** | **46** | **6** | **2** | **1** |

**Diez pendientes de partida.**

| ID previo | Disposición al cierre |
| --- | --- |
| 01.01 · Hoy | Probada la reacción del resumen por ámbito, E42. Queda contraste de cortes y ritmo con los mismos datos en ambos productos. |
| 01.03 · Preferencias | Probada persistencia de columna y restitución, E40. Quedan favoritos entre equipos y navegación completa con filtros. |
| 01.05 · Configuración avanzada | Pendiente aplicar técnicas explícitas FIFO, FEFO y LIFO a un caso dedicado por variante y verificar cambios con trabajo en curso. No se cambiaron políticas globales. |
| 02.07 · Recuento | Parcialmente probado el envío de dos tareas por SKU y nave, E43. Pendiente completar conteo ciego, aprobar diferencia y acreditar su libro. |
| 02.09 · Aprovisionamiento y apertura | Parcialmente probado: PO en Borrador, sin mover stock, E44. Pendientes recepción del PO y asiento de apertura completo, idempotente y reversible. |
| 02.11 · Recomposición | Pendiente dividir y reagrupar conservando matrícula, composición, lote y cantidades. E45 sólo acredita el registro del bulto. |
| 04.06 · Asistente de nave | Pendiente guardar/abandonar un plano de ensayo aislado. Se observó el paso en que la pantalla declara que crea la fila real. |
| 05.04 · Delegación y servicios | Pendiente delegación real, revocación y servicios en un piloto de ensayo autorizado, sin activar puertas globales. |
| 06.01 · Indicadores | Probado filtrado en Hoy y conciliación del desglose de pendientes, E42, junto con SLA propio de C4 anterior. Faltan definiciones de pausa, ritmos y población. |
| 08.03 · Transporte propio y costes | Pendiente el circuito de asignar vehículo, recogida, entrega y costes. El bulto firmado y el equipo del simulador son objetos diferentes. |

**Dos bloqueadas desde AUD-02.** 01.06 continúa bloqueada para la comparación entre los dos productos en la misma fixture aislada. El lado Ubika sí se midió en nueve tamaños y la PDA en cuatro. 07.04 continúa bloqueada para el puente de impresión, impresora, lector y dispositivo real. **Fuera:** 08.05, integración real con agencias.

**Cuatro altas.** 01.07 (foco y formulario), 03.07 (ayuda contextual PDA) y 05.07 (FAQ del portal) tienen al menos un caso. 04.07 (equipos de simulación) es observación, pendiente de verificar con medidas y operación. Estas cuatro altas y las cinco conversiones de pendientes dan 46 capacidades con al menos un caso probado. E38–E46 amplían a **46 evidencias**. La [especificación](UBIKA_ESPECIFICACION_FUNCIONAL.md) contiene 15 fichas agrupadas.

**Cobertura visual.** 24 fichas comparativas documentales de MAXIMO, con revisión de su árbol productivo de referencia y tres capturas históricas propias contrastadas. 20 superficies observadas mediante geometría viva de Ubika con rol oficina, vista staff o PDA y cuatro vistas adicionales del titular a tres anchuras. Nueve resoluciones verificadas en Pedidos, cuatro en PDA, ambos con CSS efectivo confirmado. Sin pareja de mediciones recién ejecutada para los dos productos. [Fichas visuales y CSS](UBIKA_AUDITORIA_VISUAL_CSS.md) · [Mediciones](UBIKA_BENCHMARK_USABILIDAD.md).

**Cobertura formativa.** Siete superficies/roles autenticados: Administración, Almacén, PDA y cuatro titulares. Ayuda en los siete, con evidencia de buscador en oficina, guía de 22 capítulos, explicación contextual en PDA y 12 preguntas en cada portal. Las actividades de ayuda no acreditan evaluaciones, certificación o itinerarios seguidos. [Propuesta de Academia, nueve perfiles](MAXIMO_WMS_ACADEMIA_PROPUESTA.md).

**Criterios todavía parciales.** B3, dos viajes sin falta simulada y sin reescaneo. C4, precedencia por técnica alternativa y criterio de excepción. Toma de la misma tarea, pérdida ordinaria de red con comprobante y validación física. Comparación nueva MAXIMO/Ubika con el mismo conjunto de datos y resolución. Cierre del conteo ciego, apertura, divisiones y devoluciones con daño. Portal delegado, PDF obtenido y auditoría profunda. [Cierre y decisiones](UBIKA_CIERRE_INVESTIGACION.md).

## Indicadores del cierre del corte anterior (AUD-02)

La unidad es la fila funcional con ID propio de la [matriz comparativa](UBIKA_MATRIZ_COMPARATIVA.md). Se conservaron las 40 filas previas y se añadieron 11. Las 51 están identificadas y documentadas al menos en la matriz. Los cuatro estados de prueba son excluyentes por fila. **Probada** supone al menos un caso ejecutado en el alcance acreditado, aunque queden variantes. **Pendiente** indica que sólo se observó el control o se leyó su contrato. **Bloqueada** exige un recurso de ensayo no demostrado aquí. **No aplicable al ensayo** excluye una conexión externa que no está autorizada. Los recuentos de configuraciones y excepciones se refieren a los elementos enumerados en cada celda y son independientes de las filas.

| Módulo | Identificadas y documentadas | Probadas en un caso al menos | Pendientes de probar | Bloqueadas | No aplicables al ensayo | Configuraciones abiertas | Excepciones abiertas |
| --- | ---: | ---: | ---: | ---: | ---: | --- | --- |
| AUD-01 | 6 | 2 | 3 | 1 | 0 | 2 · precedencia técnica, preferencias | 2 · navegación a distinta resolución, cronometraje comparable |
| AUD-02 | 11 | 8 | 3 | 0 | 0 | 2 · reglas de conteo, medición por usos | 3 · ajuste aprobado, series sueltas, recomposición de palés |
| AUD-03 | 6 | 6 | 0 | 0 | 0 | 3 · prioridad, zonas, puesto/plazos | 4 · lector/cámara, desconexión, respuesta perdida, carrera por una tarea |
| AUD-04 | 6 | 5 | 1 | 0 | 0 | 2 · remontado y medidas validadas | 3 · abandono del asistente, ocupación histórica, rutas reales |
| AUD-05 | 6 | 5 | 1 | 0 | 0 | 2 · delegación, roles/entitlements | 3 · PDF descargado, alta ASN portal, Excel en portal |
| AUD-06 | 5 | 4 | 1 | 0 | 0 | 2 · calendario y corte, costes | 2 · comparativa de productividad, exportación conciliada |
| AUD-07 | 5 | 4 | 0 | 1 | 0 | 2 · cursor estable, alcance de clave | 3 · webhook real, cambios durante paginación, puente de impresión |
| AUD-08 | 6 | 4 | 1 | 0 | 1 | 2 · política de parciales y firma por modo | 4 · 7+3 completo, recogida, entrega física, destino distinto al reingreso |
| **Total** | **51** | **38** | **10** | **2** | **1** | 17 líneas de configuración | 24 líneas de excepción |

- **AUD-01.** Probadas 01.02, 01.04. Pendientes 01.01, 01.03, 01.05. Bloqueadas 01.06. No aplicables ninguna.
- **AUD-02.** Probadas 02.01, 02.02, 02.03, 02.04, 02.05, 02.06, 02.08, 02.10. Pendientes 02.07, 02.09, 02.11. Bloqueadas ninguna. No aplicables ninguna.
- **AUD-03.** Probadas 03.01, 03.02, 03.03, 03.04, 03.05, 03.06. Pendientes ninguna. Bloqueadas ninguna. No aplicables ninguna.
- **AUD-04.** Probadas 04.01, 04.02, 04.03, 04.04, 04.05. Pendientes 04.06. Bloqueadas ninguna. No aplicables ninguna.
- **AUD-05.** Probadas 05.01, 05.02, 05.03, 05.05, 05.06. Pendientes 05.04. Bloqueadas ninguna. No aplicables ninguna.
- **AUD-06.** Probadas 06.02, 06.03, 06.04, 06.05. Pendientes 06.01. Bloqueadas ninguna. No aplicables ninguna.
- **AUD-07.** Probadas 07.01, 07.02, 07.03, 07.05. Pendientes ninguna. Bloqueadas 07.04. No aplicables ninguna.
- **AUD-08.** Probadas 08.01, 08.02, 08.04, 08.06. Pendientes 08.03. Bloqueadas ninguna. No aplicables 08.05.

No hay un módulo con cobertura exhaustiva de todas sus variantes. Hay **37 entradas de evidencia** y 12 fichas de especificación por familias de flujo. Para la prioridad inmediata, B3 acredita preparación y recuperación parcial pero no dos viajes. C4 acredita el recorrido con fechas invertidas hasta expedición y reingreso para una sola configuración. No se repitieron Laravel/Vite ni se ejecutaron migraciones, por ser cambios documentales. No hubo cambios de aplicación, producción, main, credenciales ni paquetes. El plan mantiene **29/79 vigentes y 29/91 histórico**.

**Próxima sesión.** Primero, resolver con las funciones ordinarias disponibles y el proveedor si B3 admite un primer viaje de siete sin comunicar una falta. No volver a recoger las siete unidades registradas. Segundo, en una nueva fixture propia, comparar FIFO, FEFO y LIFO manteniendo iguales ubicaciones, fechas contrapuestas y stock. Repetir adquisición sobre una única tarea con dos terminales y comprobante tras pérdida de respuesta. Después, validar XLSX del portal, recuento ciego, documentos descargados y las métricas de rendimiento en un MAXIMO aislado verificable.

## Control 1 · 24/12/2026, Madrid

Dirección / Administración · TRABAJO. Rama documental `codex/ubika-audit-2026`, partida `9cd58c83a6c44bcfcbd2622baba521327ee3154f`. Worktree `C:/Users/jorge/.codex/worktrees/ubika-audit-2026/WMS_LARAVEL`, Git común de `C:/DEV/WMS_LARAVEL_PORTATIL`. GitHub main y Forge 86585553 Desplegado cotejados con `721ffe5260e1a8af35327855948e7ae8212db8bc`. Principal `39d4212`, 558 por detrás, seis cambios versionados y 3.865 archivos ajenos conservados. CASA no accesible. No se inició un WMS local.

**B3, comprobado hasta picking (E19).** En oficina se creó `AUD02-B3-20261224`, Distribuciones Ejemplo, DIS-ACEI1, 10 unidades, 1 línea, Nave 1 fijada por cliente y reparto propio. Se marcó urgente sólo ese pedido. Estado Creado y físico 6.310 tras alta. PDA Administración, Nave 1, rol picker seleccionado. «Siguiente tarea» asignó el pedido en N1-E03-A1-H1; oficina confirmó la referencia exacta y registró el inicio. Siete confirmaciones por emulación de lector de teclado dieron 7/10, siete acciones visibles en el historial y físico 6.303. Etiqueta deshabilitada, sin bulto, salida ni entrega. Disponibilidad y reserva aisladas por pedido no comprobadas; sin lote indicado para ese SKU. El albarán era un botón visible y no se usó como prueba de expedición. La clave API autorizada es de otro cliente.

**Recuperación y remanente (E20).** Al recargar apareció la tarea a medias por su referencia. «Siguiente tarea» retomó 7/10 en el mismo hueco. La acción Faltan 3 mostraba que notificaría al inventario y dejaría incompleto el pedido. Se cerró el aviso sin declarar faltante. La salida ordinaria anunció devolución a cola y se completó. Oficina conservó 7/10 e historial. En ese flujo no apareció un cierre parcial comercial. Quedan dos viajes, documentos, portal, API compatible y conciliación por lote/reserva. Una relectura rápida sin incremento aparente se comprobó primero en pantalla y se hizo después una lectura efectiva; sin atribuir una ventana exacta de deduplicación.

**Proceso observado (E21).** «Procesos y PDA» expone cuatro modelos de picking, reglas de entrada parcial, paso a cross-docking o ubicación, controles de escaneo y etiquetado diferido. La regla de falta en oleada mantiene pendiente el remanente y describe un faltante físico, distinto de programar dos expediciones. Se leyeron los controles y no se cambiaron políticas globales.

## Control 2 · 24/12/2026, Madrid

**C4, rotación con fechas invertidas (E22–E24).** Artículo propio `AUD02-C4-LOTE`, Alimentación Ejemplo, por lotes y caducidad. Recepción de oficina `AUD02-C4-A` (primera, dos unidades, lote ANT, vence 18/06/2027) y `AUD02-C4-B` (segunda, dos unidades, lote NUE, vence 18/02/2027). Ambas completadas directamente al confirmar, en playa de Nave 2 aunque la sesión tenía otra nave. El traslado a estantería rechazó el destino contado por palés mientras la ficha carecía de equivalencia. Se guardó la equivalencia del artículo propio con cuatro unidades ya registradas y ambas partidas preservadas. Transfirió 2+2 a N2-E03-A3-H2 y H3 tras reabrir el formulario, saldo 4. Pedido `AUD02-C4-SAL`, una unidad y reparto propio. La PDA propuso NUE en H3, segundo en entrar y primero en caducar, aunque el nombre del perfil incluía FIFO. Confirmó las lecturas normales de EAN y lote, packing verificó 1/1 y creó un bulto. No extrapolar a todos los perfiles.

**Discrepancia resuelta en A y repetida en C4 (E25).** MAN-0052 contenía sólo el bulto de A. Firma de ensayo con texto no identificable y trazo ficticio: de Cerrado/pendiente a Firmado/en tránsito y pedido de Listo para enviar a Enviado. MAN-0053 se creó desde Manifiestos, sólo para los dos bultos propios C y C4. Registro firmado en tránsito y C4 Enviado, con historial de recogida en H3 y salida. Físico 3 permaneció después de la firma. La ruta de zonas dejó un diálogo de resultado ambiguo, se consultó por separado y se usó la opción Manifiestos tras comprobar que todavía no existía el nuevo documento. Sin agencias, entrega real ni intento de firma legal. Falta contraste de retirada y portal/API.

## Control 3 · 24/12/2026, Madrid

- E26 · API y portal conciliaron C4 `SHIPPED`/Enviado tras firma, dos lotes y 3 físicas, 3 disponibles, 0 reservadas antes de otros pedidos. Retirada del lote NUE enlazó la entrada B de dos, un pedido expedido/unidad y, tras el reingreso, la devolución de una.
- E27 · Dos pedidos quedaron modificados en el mismo milisegundo UTC al firmar el mismo manifiesto. Primera página de una fila, `hasMore=true`, ya devolvió esa marca. Al avanzar directamente al cursor hubo cero filas, mientras la segunda página con el corte original sí contenía C4. En consumidores, no avanzar la marca antes de drenar la ventana y deduplicar por identidad. Es un caso controlado, no acredita estabilidad ante escrituras concurrentes.
- E28 · API de Alimentación: aviso ficticio `AUD02-API-ASN` 201, repetición idéntica 409, una sola fila esperada, 1 prevista/0 recibida, mismo saldo. El portal mostró el aviso. Factura demo: base 2.333,37 € + IVA 490,01 € = 2.823,38 €, sin pago, seis conceptos. Ningún webhook ni emisión.
- E29 · Importación pegada desde tabla, ocho filas, cinco errores de formato, referencia inexistente o ausencia. Duplicado idéntico aceptado en la vista previa como dos líneas, un palé equivalía a dos unidades. El lector de correo generó líneas adicionales: el número 10 de la dirección y, sin número de calle, el CP 50014 se interpretaron como cantidades. Tras corregir manualmente se importó sólo una unidad, `AUD02-IMP-CORR`. Se cotejó en portal. Advertencia: vista previa humana obligatoria para texto libre.
- E30 · Pedido de portal propio, una unidad, sin guardar destinatario en agenda. Fue visible en oficina como Creado, Nave 2. Se canceló antes de preparar mediante el flujo del portal. En C4 se verificó seguimiento completo y botón de albarán; el clic no acreditó archivo PDF descargado.
- E31 · Devolución C4 propia: aviso API 201, Solicitada, calificada Como nuevo, Inspeccionada y reingresada en H3. Saldo 3→4, NUE 1→2, lote y fecha conservados. No se realizó reembolso. Calidad bloqueó las dos unidades de ANT con motivo: portal físico 4 / disponible 1 / reservado 1; la liberación dejó 4 / 3 / 1. Cuarentena volvió a cero para el ensayo.
- E32 · Dos terminales autorizados con solicitud ordinaria casi simultánea. El PIN fijo de Nave 1 tomó B3 a 7/10. Administración vio Nave 1 y recibió otro pedido cuyo origen N2-E11-A4-H1 coincidía con la nave del pedido en oficina, Nave 2, y con la preferencia de oficina. La tarea se identificó por el aviso de tarea a medias tras recarga. Ambas liberadas sin escaneos. No se demuestra una toma excluyente en todos los escenarios ni se atribuye causa interna a la discordancia.
- E33 · Configuración y visualización: seis plantillas de técnica, editor no guardado de FIFO/FEFO/LIFO, tipo de picking, trazabilidad, cross-dock y tipos de hueco. En Alimentación, la técnica avanzada mostraba FIFO seleccionado y lote/caducidad marcado, frente a la selección FEFO observada en C4. En el replay, avanzar un paso produjo 1/39→2/39 y cambió el hueco iluminado. En mapa, Nave 2 conservó 321/540 ubicaciones y cambió el pico mostrado de 21.600 a 1.920 al pasar de 7d a 90d. La pantalla describe una combinación de demanda e histórico. En la simulación de 20 pedidos, 2→3 operarios cambió duración de 1:15:21 a 57:04 y 23→22 picks. Al cambiar la composición del trabajo, no es un ensayo causal de velocidad.

**Pendiente inmediato.** Cerrar matriz por cada funcionalidad, cotejar contadores y dejar comparación reproducible para los cruces abiertos. B3 sigue pendiente de una acción de dos viajes distinta del circuito de falta. C4 deja por ampliar precedencia de configuración en los otros perfiles y motivo/auditoría de la excepción.

**Reanudación.** DEC-001, verificar TRABAJO/CASA, estado Git, Forge y aislamiento antes de editar. DEC-002, recuperar el último control de `origin/codex/ubika-audit-2026` en worktree independiente, registrar estado y publicar avances documentales. No repetir alta o siete lecturas de B3. DEC-003, investigar exclusivamente demo ficticia, sin credenciales en artefactos, cambios de MAXIMO ni despliegue.
