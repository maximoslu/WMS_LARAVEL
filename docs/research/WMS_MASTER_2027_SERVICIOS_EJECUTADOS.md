
# MASTER-2027 · Bloque 14 · Informe de servicios ejecutados

## Inicio · 29/12/2026 Madrid

Dirección y Administración · Servidor_MONGE · rama codex/master-2027-servicios sobre 550790eb. Factusol sigue como emisor fiscal. El alcance de este corte es un informe operativo de lectura por cliente y mes, separado del circuito económico.

Se reutilizará BillingSources para recepciones, almacenaje materializado, picking entregado, packing entregado y expediciones. El resumen mostrará cantidades por tipo y unidad de servicio. El CSV conservará la fecha, la referencia visible y la identidad de la fuente por medida, mediante la exportación segura de OperationalTable. Las medidas de pallets y bultos se cargarán agrupadas para evitar una consulta por cada documento o línea sin cambiar sus reglas.

DEC-001. Cotejar equipo, Git, worktrees y última release desde Servidor_MONGE. Conservar los trabajos de masivas, alertas, H1 y los demás bloques.

DEC-002. Continuar en WORKTREES/master-2027-servicios. Primera acción exacta. Implementar agrupación de fuentes, puerta de Administración y pantalla de consulta. Verificar conciliación con las operaciones, aislamiento de cliente y conteo de consultas. Coordinar las pruebas MySQL y publicar controles en esta rama. La integración y el despliegue corresponden a coordinación del mandato.

## Informe disponible en la rama

Operaciones diarias → Servicios ejecutados. Administración y Dirección seleccionan un cliente y un mes. Las cuentas de oficina con cliente asignado conservan ese ámbito en el selector, la consulta y el CSV. Las cuentas activas de oficina sin cliente asignado conservan su ámbito global. El mes por defecto es el vigente en Madrid.

| Tipo | Fecha de origen | Unidad de servicio |
| --- | --- | --- |
| Recepción confirmada | Fecha registrada de recepción | Palé, unidad y movimiento |
| Almacenaje medido | Día de la medición materializada | Palé · día |
| Picking entregado | Entrega de una preparación cerrada | Unidad y movimiento |
| Embalaje entregado | Entrega con responsables identificados | Bulto y movimiento |
| Expedición enviada o completada | Salida, o cierre si falta la salida | Movimiento, palé, unidad y bulto cuando consta |

El resumen agrupa cada unidad por separado. Un tipo sin fuente en el período se muestra sin datos. Un cero medido se conserva como cero. El detalle conserva la fecha, la referencia visible y un identificador de fuente tipado. El CSV en UTF-8 mantiene una fila por medida y protege los campos de texto contra la interpretación de fórmulas. El informe y su CSV consultan fuentes existentes. Factusol conserva la emisión fiscal y la preliquidación conserva su circuito vigente.

El lector compartido agrupa por lotes de hasta cien recepciones o expediciones. Cada lote recupera los movimientos de inventario mediante una sola consulta a la trazabilidad y la expedición obtiene su cuenta de bultos en la consulta del documento. Los palés recibidos conservan el movimiento más reciente por línea y el mínimo de manipulación de la línea. En expediciones se conservan las sumas con signo y su redondeo, los respaldos de documentos y líneas y las unidades cargadas.

## Comprobaciones

SQLite aislado, 5 pruebas y 104 aserciones. El escenario cubre las 34 fuentes de noviembre de Atlas de laboratorio. Reconcilia 8 palés y 800 unidades recibidas, 240 palés · día, 126 unidades de picking y 2 bultos expedidos. Acredita los cinco tipos, los límites del período, referencias, CSV, alcance de cliente, ausencia de escrituras de negocio y dos lecturas del libro de movimientos para sus dos lotes. La regresión de preliquidación económica se ejecutó en el mismo foco.

Vite compiló 100 módulos. La comprobación de Chrome usa un recinto SQLite propio, con correo de ensayo, sin conexiones externas y sin trabajadores de cola. Chrome a 1.366 y 390 píxeles comprobó el acceso desde Operaciones diarias, los filtros, el resumen completo, 34 fuentes y 41 filas en el CSV. El detalle se desplaza dentro de su tabla en móvil y el resumen muestra las tres columnas completas. Una cuenta de oficina de cliente recibió 404 para el cliente ajeno en pantalla y en el CSV. Almacén recibió 403. El estado del inventario y los registros de negocio siguieron idénticos durante las consultas. Evidencia local LAB/MASTER-2027-SERVICIOS/browser-evidence.txt.

MySQL CENTRAL-003C con esquema efímero, 6 pruebas y 136 aserciones. Incluye la regresión del circuito de embalaje y la de preliquidación. La cuenta temporal del ensayo tenía permisos exclusivamente sobre su esquema.

## Bloque 15 · Comparación MySQL del lector mensual

Banco `tests/Support/benchmark-billing-sources.php` en CENTRAL-003C. Se cargaron las dos clases originales de `550790ebea15f2d174267848a96967ca5aafcf13`, verificadas por su identidad Git. La candidata usa el código de `1f28e3d0a035c1395ad8b2300552d97aab8a4bb4`. Ambas se ejecutaron sobre el mismo esquema y la misma población ficticia, con 160 recepciones adicionales de tres líneas y 160 expediciones adicionales de dos líneas. Se añadieron 1.760 eventos de inventario, movimientos con signo, versiones de línea y filas históricas para probar la comparación del tipo de origen en MySQL.

Se descarta un calentamiento por versión. En cada pareja se alterna qué revisión se ejecuta primero. La duración cubre la materialización completa del lector con el mismo registro SQL habilitado y una conexión ya abierta. El arranque del proceso, la preparación de la población, la consulta HTTP y el renderizado quedan fuera de la medida. Se comparan las filas ordenadas completas, sus claves, fechas, referencias, unidades, cantidades y tipos de dato.

| MySQL 8.4.11 | Referencia | Candidata |
| --- | ---: | ---: |
| Muestras válidas | 20 | 20 |
| Consultas SQL por muestra | 1.139 | 22 |
| Consultas de movimientos por muestra | 965 | 4 |
| Mediana | 1.986,115 ms | 387,180 ms |
| P95 por rango más próximo | 2.407,121 ms | 505,424 ms |
| Mínimo a máximo | 1.056,394–2.418,733 ms | 214,750–569,725 ms |
| Errores durante el muestreo | 0 | 0 |

Las 354 filas completas fueron idénticas en los 20 pares y las dos ejecuciones de calentamiento. Huella SHA-256 `450cffd9f4a82a3b3a3561ed817d8aed1fd77056a62d190f274f7cc6ace03121`. En el tramo final del ensayo bajaron los tiempos de ambas revisiones. En cada pareja la candidata mantuvo el mismo resultado con menos tiempo y menos consultas. Estas cifras corresponden al lector mensual en el recinto sintético.

Evidencia local `LOGS/CENTRAL-003C/mysql/20261229-145441-focus-d8ea885a3a22.txt`. Contiene las 40 duraciones individuales. El primer montaje se detuvo antes de muestrear al declarar la relación del factory de líneas de expedición. Se corrigió el fixture y se completó el ensayo en un esquema nuevo. El arnés retiró ambos esquemas y sus cuentas temporales.

## Entrega

Rama de desarrollo codex/master-2027-servicios. Revisión funcional 3179e416, adaptación móvil 2e29915f y corrección del fixture 1f28e3d0. La integración tiene como siguiente control la conciliación de un mes histórico con Administración en un entorno autorizado. Para revertir este corte se puede invertir el delta de la rama. El ensayo en un índice Git aislado recupera el árbol exacto de 550790eb.

## Integración y comprobación del ámbito del libro

El lector por lotes y el cálculo individual exigen que el asiento pertenezca al cliente del documento. La regresión añade al recinto una fila histórica incoherente enlazada a una recepción del otro cliente. El informe y el cálculo directo conservan los ocho palés propios. MySQL integrado aprobó 45 pruebas y 729 aserciones, incluido el circuito económico existente. Vite compiló 100 módulos.

La repetición de 20 pares sobre d7c532bf conservó exactamente las 354 filas y registró cero errores. En esta ejecución la mediana fue de 1.171,421 a 238,109 ms y el p95 de 1.650,325 a 338,292 ms. Las consultas pasaron de 1.139 a 22 y las lecturas del libro de 965 a 4. La referencia y la candidata variaron respectivamente entre 1.010,648 y 2.156,945 ms y entre 209,442 y 340,940 ms. Cada pareja utilizó la misma población ficticia. La lectura termina al materializar las filas, antes de la respuesta HTTP.
