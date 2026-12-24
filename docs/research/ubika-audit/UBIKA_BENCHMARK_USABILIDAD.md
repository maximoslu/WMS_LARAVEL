# UBIKA-AUDIT-03 · Benchmark de usabilidad

## Método, evidencia y límites

24/12/2026, Chrome de TRABAJO, demo autenticada de Ubika, Administración salvo indicación. Se verificaron `innerWidth` y `innerHeight` efectivos en cada muestra. En emulación, zoom visual 1 y DPR 1. Se tomaron cajas de elementos visibles y estilos computados, redondeados al píxel salvo bordes computados subpíxel. «Filas» cuenta filas de datos cuyo rectángulo vertical cabe entero en el primer encuadre, aunque la última columna pueda quedar en una zona con scroll horizontal. La posición Y se mide desde el borde superior de contenido web. No se guardaron imágenes ni CSS del proveedor. Datos ficticios y mismo conjunto entre tamaños de cada intervalo.

MAXIMO se contrastó por código exacto de `721ffe5` y evidencias propias con su SHA, flujo y fecha. El worktree de auditoría no contiene dependencias. Se encontró un worktree histórico limpio con vendor y build de esa versión, pero sin un recinto de MySQL sintético acreditado en ejecución para él. Los puertos compartidos 3306, 8000 y 5173 no se usaron. Por tanto, las filas de esta tabla son nuevas mediciones de Ubika, seguidas de una referencia propia histórica y de un guion de comparación. No se extrapolan diferencias de tiempo, densidad o contraste entre versiones no equivalentes.

## Pedidos, nueve resoluciones

| Viewport CSS | Tabla comienza (Y) | Filas completas | Scroll local, ancho del contenedor / ancho del contenido |
| --- | ---: | ---: | --- |
| 320 × 800 | 876 | 0 | 255 / 1.160 |
| 360 × 800 | 876 | 0 | 295 / 1.160 |
| 390 × 844 | 735 | 0 | 325 / 1.160 |
| 430 × 932 | 695 | 2 | 365 / 1.160 |
| 1280 × 720 | 366 | 3 | 967 / 1.160 |
| 1366 × 768 | 366 | 4 | 1.053 / 1.160 |
| 1440 × 900 | 325 | 7 | 1.127 / 1.160 |
| 1920 × 1080 | 281 | 11 | 1.238 / 1.238 |
| 2560 × 1440 | 263 | 17 | 1.238 / 1.238 |

La cabecera de tabla medía 47 px y la primera fila, 92 px hasta 1440 y 74 px a 1920/2560. A 1366, el lateral ocupó 248 px y el contenido 1.103 px antes de sus márgenes. En escritorio grande el contenido tabular se acota y centra. El HTML raíz mantuvo ancho de documento igual a su `clientWidth` en la muestra; la tabla aplicó scroll local a anchos pequeños. El margen entre contenido y título es más relevante que la fila si bloquea la primera lectura. No se emula escalado físico de pantalla.

## Otras pantallas de Ubika

| Pantalla muestreada | 1366 × 768 | 390 × 844 | Lectura |
| --- | --- | --- | --- |
| Hoy | Y de tabla 948, 0 filas | Y 2.054, 0 | La composición ofrece contexto arriba. El primer encuadre no llega al listado en este corte. La captura pública anterior usaba otro estado/datos. |
| Clientes | Y 562, 3 filas | Y 1.071, 0 | El formulario de alta precede al listado. Se puede separar el alta del trabajo de búsqueda frecuente. |
| Artículos | Y 195, 7 filas | Y 506, 4 | El catálogo prioriza los resultados. En móvil hay scroll de 325/1.045 y sube la altura del primer botón. |
| Entradas | Y 338, primera fila 55 px, 1 completa | Y 684, primera fila 94 px, 1 completa | Las filas largas necesitan etiquetas próximas a los valores; evitar que el albarán y las acciones se separen. |
| Trazabilidad | Y 318, 7 filas | Y 725, 1 | La consulta expone filtros y libro con scroll local a 390. Priorizar fecha, delta y lote fijo en un próximo diseño. |
| Informes | Y 728, cabecera 32 px y fila 30 px | Y 1.079, 0 filas | La selección de informes precede a la tabla. La densidad de datos existe dentro de la tabla, pero no evita desplazar la página. |
| Inventario y reubicaciones | Controles de 35/36 px en el primer estado | 35/36 px | Las pantallas vacías de consulta no se usan como muestra de una operación ya iniciada. |
| Expedición y almacenes | Título Y 27, primer control 32/36 px | Título Y 81, primer control 32/36 px | Tarjetas y acciones de ámbito separadas. Queda por medir el acceso a la confirmación al final de una lista larga. |
| Visor | Contenedor principal 1.118 px, lienzo | 375 px, búsqueda/primer control de 37 px | Un lienzo y sus leyendas requieren prueba visual y de teclado; no se evaluó transitabilidad ni rendimiento 3D. |
| Usuarios | Tabla Y 392, cabecera 37 px | Y 906, cabecera 90 px | Las columnas envuelven y la cabecera desplaza la lista. Muestra de carcasa, sin medir filas de datos. |
| Configuración | Carcasa observada | Título Y 81, tabla interna Y 3.270 | Las superficies largas necesitan acceso por tema y preservación de foco al saltar. |
| Ayuda / formación | Campo de búsqueda 44 px | Campo 44 px | Encontró el procedimiento de conteo; un texto sin coincidencias explicó el siguiente intento. |
| Portal, vista de oficina | Tabla Y 244 | Tabla Y 650 y scroll local de 340/720 | Esta muestra pertenece a Administración en la entrada al portal. No se compara con el titular MAXIMO. |
| Importación y calidad | Tablas de calidad Y 430; botón principal 36 px | Tablas de calidad Y 713 | No confundir un control de archivo técnicamente visible con un objetivo táctil; se mide el botón accionable. |

Los 20 puntos de observación incluyen el listado principal de Pedidos y la ayuda PDA separada. Se añadieron Inicio, Pedidos, Stock y Ayuda desde el titular de Alimentación a 1366, 390 y 320. En Stock con datos cargados, a 1366 el listado comenzó en Y 158, 9 filas completas, ancho 1.057/1.057. A 390 comenzó en Y 363, 3 filas completas y scroll local 325/729; a 320, Y 446, 2 filas, 255/729. Sin desbordamiento de la raíz en esos tres puntos. Las otras vistas se registraron como carcasa cuando el listado aún no había cargado. Preparación y packing se sustentan en sus flujos operativos previos, no en un benchmark simultáneo; stock de titular y oficina se miden por separado. El inventario de 23 zonas funcionales está en [auditoría de CSS y pantallas](UBIKA_AUDITORIA_VISUAL_CSS.md).

## Preferencias, foco y formulario

- **Catálogo.** EAN visible inicialmente. Ocultarlo en Columnas retiró su cabecera y seguía oculto al recargar. Se restauró al final. No se comprobó sincronización entre dispositivos.
- **Buscador.** Abrirlo enfocó el campo. Flecha abajo mantuvo el foco en el campo, comportamiento compatible con navegación interna. Escape cerró y el foco quedó en `BODY`, no en el botón de origen en esta prueba. Diseñar la restitución de foco en MAXIMO y probarla explícitamente.
- **Nuevo pedido, fuera del guardado.** Al abrir, foco inicial en `BODY`, sin un `dialog` abierto ni `role=dialog` detectado en esa vista. Tab fue al botón Cerrar; Escape mantuvo abierto el formulario. A 1366 el panel midió 858 × 138 y el selector alineó su borde superior 2 px por encima del input (37 frente a 36 px de alto). A 390 el panel fue 351 × 205 y ambos campos iniciaron en X 31. El selector ocupó 313 px y referencia quedó en 200 px. A 320, panel 281 × 220, selector 243 px y referencia 200 px. Son puntos reproducibles de alineación y recuperación, no una calificación de accesibilidad completa.

## PDA y accesibilidad

| Ancho | Acción «Siguiente tarea», X/Y/ancho/alto | Lado menor mínimo de otros botones visibles |
| --- | --- | ---: |
| 320 | 10 / 686 / 285 / 114 | 28 px |
| 360 | 10 / 667 / 325 / 114 | 28 px |
| 390 | 10 / 547 / 370 / 114 | 28 px |
| 430 | 10 / 528 / 410 / 83 | 28 px |

Medidas de inicio de PDA, sin tarea retenida. A 320 termina justo en el límite del encuadre. Texto principal 22 px y radio computado 18 px. La ayuda abre instrucciones de esa vista sin adquirir una tarea. No se extrapola a cámara, guantes, lector, luz industrial ni uso con una sola mano. Aceptación propuesta: acción principal de al menos 44 × 44 px y próxima lectura, ámbito y estado de red visibles sin desplazar a 320/390. WCAG AA usa 24 × 24 CSS px con excepciones/espaciado para el criterio aplicable; 44 px aquí es objetivo operativo. [WCAG 2.2](https://www.w3.org/TR/WCAG22/)

Muestras sólidas de Pedidos: título 21 px/900, contraste 12,63:1. Cabecera tabular 11,5 px/700, 5,00:1. CTA 13 px/800, blanco sobre verde, 5,13:1. Enlace del menú 14 px, 11,88:1. Campo de 36 px, borde computado 0,8 px y radio 8 px. Los cocientes representan pares concretos visibles. No incluyen iconos, transparencia, hover, deshabilitados, anillos de foco o todas las combinaciones semánticas. [W3C, contraste no textual](https://www.w3.org/WAI/WCAG22/Understanding/non-text-contrast.html)

## Recorridos de productividad

| Caso | Ubika, evidencia y esfuerzo observado | MAXIMO, ruta funcional y control a medir |
| --- | --- | --- |
| Alta de cliente | Pantalla de Clientes; nombre obligatorio visible, varios opcionales fiscales. El alta se presenta antes de la tabla. | Alta propia y permisos por rol/ámbito. Medir pasos y errores de reentrada, conservar identidad fiscal. |
| Alta de artículo | Catálogo → Nuevo producto. Cliente, SKU y nombre como base; lote, fechas y unidades/palé según caso. C4 evidenció una segunda edición para declarar unidades/palé. | Medir si una ayuda previa evita regresar desde ubicación sin inventar equivalencias. Validar SKU en su cliente. |
| Alta y recepción | Albarán → datos/líneas → cotejo por línea → cierre visible. C4 cerró en oficina al completar la última línea. | Preservar contabilización y comprobante seguro. Contar acciones manuales/escaneos en el fixture de una línea. |
| Ubicar o reubicar | Tarea PDA con dos lecturas para recoger/validar destino; oficina Mover, buscar SKU, elegir lote, cantidad, destino y confirmar. | Preservar delta global cero, nave y partida. Medir dos escenarios, con destino sugerido y rechazo. |
| Alta de pedido | Pedidos → Nuevo pedido, cliente, artículo/cantidad, destinatario y transporte según caso. | Preservar pedido clásico, reservas y selección dentro de cliente. Medir entradas manuales frente a destinos reutilizables. |
| Importación | Tabla/archivo → comprobar → corregir → importar. Texto añade paso Leer el correo; las cifras de CP pudieron confundirse con cantidad. | Usar equivalencia de pasos desde la selección del archivo, validación por pedido y confirmación; contar correcciones. |
| Preparar y empaquetar | Una activación desde inicio si contexto, rol y nave ya están listos; después lecturas y packing. B3 precisó reanudación, C4 leyó artículo/lote y verificó 1 en packing. | Medir desde sesión abierta y caso con pérdida de respuesta. Conservar ámbito, exclusión entre terminales e idempotencia. |
| Expedir | Zona/manifiesto, comprobación del bulto, firma de ensayo. No se confirmó el parcial B3. | Comparar el P0 propio 7+3 y documentos de dos viajes, sin tocar el libro. |
| Stock y palé | Catálogo → número de stock revela huecos/partidas. El visor permite buscar y localizar lotes. La matrícula física no se midió. | Desde Stock medir acceso a detalle y a mapa sin perder filtros. Validar en lector real. |
| Trazabilidad | Informes → Retirada → lote → Ver informe. | Comparar entrada, preparación, documento y suma en el mismo lote; conservar permisos y retorno. |
| Inventario e incidencia | Conteo separa ciego/aprobación/historial. El faltante PDA propone recuento y explica su efecto. | Probar registro, aprobación y recuperación de tarea, con una diferencia no contabilizada hasta resolución. |
| Documentación | Portal → Pedidos → referencia → Albarán. El control de impresión apareció; no se verificó el PDF guardado. | Medir documento ya emitido y documento sin permiso. Objetivo de dos acciones hacia pedido/documento desde inicio cuando exista acceso directo. |

En AUD-03 se hicieron tres pasadas de una acción de Inicio a la fila C4 visible en Stock del titular, con sesión iniciada, datos constantes y 1366 × 768. Los tiempos instrumentales fueron 371, 374 y 378 ms (mediana 374, rango 7). Incluyen navegador, red y espera de la fila. Comienzo confirmado en Inicio cada vez. La muestra histórica de 75 ms de apertura de otro listado se conserva separada. Estos tiempos no representan tiempo humano ni comparan MAXIMO. Para medir repetibilidad, usar tres pasadas por producto con idéntico perfil, datos, resolución y punto inicial; publicar mediana y rango, contar navegación y escritura por separado y reportar los reintentos. Las capturas propias de Benchmark 02 y OM-010 no pueden emplearse como muestras simultáneas. [Benchmark 02 versionado](https://github.com/maximoslu/WMS_LARAVEL/blob/67491a123dcc0d949a48fdee1b2e936e9ed651e7/docs/research/UBIKA_BENCHMARK_02_2026-12-20.md)

## Referencias externas limitadas

- **IBM Carbon, tabla empresarial.** La documentación y su demostrador colocan búsqueda, filtros y configuración en una barra común y documentan variantes de selección y expansión. Para MAXIMO, reutilizar un contrato de barra y variantes compacta cómoda, sin importar Carbon ni imitar su aspecto. [IBM Carbon Data table](https://www.carbondesignsystem.com/building-blocks/core/components/data-table/guidelines)
- **GOV.UK Design System, error recuperable.** Su patrón combina resumen con foco y enlaces a los errores locales. Aplicarlo a entrada, importación y ajustes multipaso, con foco también al error de línea después de un envío. Se examinó documentación y ejemplo, sin inferir su uso en un WMS. [GOV.UK Error summary](https://design-system.service.gov.uk/components/error-summary/)
- **Odoo 19, lectura operativa.** La guía pública organiza pasos de recepciones/entregas por operación y explica lector, manual y unidades/embalajes. El principio aplicable es presentar siguiente lectura y alternativa manual juntos, no activar un lector virtual ni asumir un rendimiento comparado. [Odoo Barcode](https://www.odoo.com/documentation/19.0/applications/inventory_and_mrp/barcode/operations/receipts_deliveries.html)
