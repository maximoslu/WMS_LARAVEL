# MAXIMO WMS · Control de calidad visual permanente

Propuesta de criterio de entrega para vistas Blade, portal, PDA, visor 2D/3D y documentos. Aplicar desde el primer cambio visual aprobado. No se ha modificado AGENTS.md ni el plan vigente.

## Evidencia mínima por entrega

1. **Fijar la referencia.** Indicar SHA de base y candidato, rol, cliente y nave ficticios, estado, tamaño y datos de tabla, estado de filtros, pestaña abierta y permisos. Capturar antes y después con la misma versión de navegador, sistema, fuente y escala. Registrar resolución solicitada, `innerWidth` y `innerHeight` efectivos, `devicePixelRatio`, zoom CSS/visual y modo claro/forzado si aplica. Congelar el reloj sólo para fixture cuando el estado dependa de la fecha.
2. **Recorrer interacciones con riesgo.** En oficina, menú, búsqueda, filtro, tabla, barra de acciones y modal. En portal, salto a documento, salida de sesión y alcance de cliente. En PDA, lectura nominal, aviso, foco de confirmación, suspensión, reanudación, pérdida de respuesta y teclado físico/virtual según alcance. En 3D, filtro, selección y alternativa textual. En impresión, PDF de fixture y legibilidad de códigos.
3. **Comparar observación y métricas.** Revisar márgenes exteriores, alineación de ejes por `getBoundingClientRect`, padding, bordes/radios y cambios de layout. Anotar ancho de documento, panel y tabla, cantidad de filas completas, control principal visible, foco, rango de contraste y tamaño de objetivos. Para tablas, fila completa significa caja vertical dentro del viewport, con el contexto y la acción accesibles. Informar scroll interno si lo hay.
4. **Guardar solo evidencia pertinente.** Capturas propias anonimizadas y pequeñas por superficie, diff con estado y decisión del revisor. Separar parámetros simulados de las pruebas físicas. No conservar credenciales, PIN, QR, destinatarios, etiquetas reales ni captura de un tercero sin autorización. Redactar mensajes preservando la causa técnica.
5. **Veredicto.** Aceptación técnica con QA visual dentro de alcance, estado de dispositivo real cuando proceda y formación actualizada. Si una aserción falla, corregir y volver a tomar evidencia con el mismo conjunto. Si falta recinto/rol, estado parcial con primera acción verificable. Un Vite correcto o una suite verde no cubren la aceptación visual.

## Matriz de tamaños y estados

| Perfil/superficie | Tamaños CSS de referencia | Estados mínimos |
| --- | --- | --- |
| Escritorio Administración y Dirección | 1280 × 720, 1366 × 768, 1440 × 900, 1920 × 1080 y 2560 × 1440 | Shell abierto y plegado, tabla con filas y filtro, vacío, carga y error, modo tras zoom. |
| Portal en escritorio y táctil | 1280 × 720 y 1440 × 900; ancho 320, 360, 390 y 430 | Favorito o enlace de entrada, listado y detalle, documento propio, menú, teclado y error de formulario. |
| PDA | 320, 360, 390 y 430 CSS px de ancho; añadir dispositivo físico de Almacén | Identidad, paso guiado, confirmación, incidencia, consulta de estado y reconexión. Teclado virtual al abrir y lector/cámara según dispositivo. |
| Fronteras de diseño | 639/640/641, 767/768, 1023/1024, 1279/1280 | Evitar estados de menú o tabla intermedios sin acceso. En móvil incluir landscape si cambia el ancho operativo. |
| Accesibilidad | Zoom de navegador 200% en recorridos críticos. Comprobación de reflujo a 320 CSS px y espaciado de texto, movimientos reducidos y controles por teclado. | Rótulos completos y foco no tapado. Sin pérdida de información, incluida en selección, error y modal. |

El zoom real, el escalado del sistema y la emulación por viewport son ejes distintos. Registrar los tres si se ensayan. Para contenido principalmente vertical, WCAG 1.4.10 se comprueba a un ancho equivalente a 320 CSS px. Los flujos que requieren una disposición bidimensional, como tablas de datos necesarias, deben mantener su desplazamiento dentro de una región accesible. [W3C reflujo](https://www.w3.org/TR/WCAG22/#reflow) · [Emulación Playwright](https://playwright.dev/docs/emulation).

## Criterios medibles propuestos

| Criterio | Umbral y comprobación |
| --- | --- |
| Documento y controles | `documentElement.scrollWidth <= clientWidth + 1` CSS px como tolerancia de redondeo en la prueba técnica. Revisar además `getBoundingClientRect` de botones, etiquetas, foco y CTA para detectar recorte oculto. Excepción explícita para el contenedor de tabla, con scroll alcanzable y titular visible. |
| Ejes y líneas | En un mismo grupo, bordes de inicio alineados con diferencia absoluta ≤ 1 px CSS salvo solapamiento documentado por el diseño. Sólo el contenedor asignado dibuja su perímetro. Separación entre pares de tarjetas al mismo nivel coincide con su token al píxel de redondeo. La prueba incluye bordes/scroll/foco de contenido, no sólo el contenedor. |
| Lectura y densidad | Desktop 1366 × 768 y 1920 × 1080, filtros cerrados si la regla de diseño así lo permite, al menos 5 filas útiles de la fixture representativa y al menos una acción principal en primer encuadre. Ficha en móvil si las columnas no preservan sentido. Texto auxiliar de tabla al menos 13 px propuesto, sin reducir fuente para cumplir el número de filas. |
| Contraste y etiquetas | WCAG 1.4.3 AA 4,5:1 texto normal y 3:1 texto grande. 1.4.11, 3:1 para la información visual necesaria de controles y gráficos. Revisar fondos efectivos afectados por degradados y opacidad. Prohibir color como señal única. [W3C WCAG 2.2](https://www.w3.org/TR/WCAG22/). |
| Foco y modal | Tab/Shift+Tab, Escape y foco devuelto; focalización visible y control no completamente oculto en WCAG 2.4.11, con criterio operativo interno de evitar oclusión parcial de CTA. Documento de recuperación conserva orden de lectura, motivo y cancelación comprensible. [W3C foco](https://www.w3.org/TR/WCAG22/#focus-not-obscured-minimum) · [Patrón de diálogo](https://www.w3.org/WAI/ARIA/apg/patterns/dialog-modal/). |
| Tamaño de objetivo | W3C 2.5.8 AA, 24 × 24 CSS px o alternativa por espaciado/excepción aplicable. MAXIMO propone 44 × 44 px internos para acciones táctiles frecuentes y altura de 52 px en la acción principal PDA. Registrar brillo, superficie, guantes y escáner por separado en la aceptación física. [W3C tamaño del objetivo](https://www.w3.org/TR/WCAG22/#target-size-minimum). |
| Estado y roles | Todos los enlaces y diálogos visibles destinados al perfil deben conservar el mismo permiso efectivo. Comparar caso positivo y negativo en MAXIMO aislado, sin datos comerciales. Un icono, chip o fila ambigua incluye texto o un nombre accesible. |
| Comparación visual | Diferencias intencionales explicadas en el PR. No aceptar una batería de capturas actualizadas con diferencias estructurales de título, acción, control o disponibilidad. Umbral de píxel calibrado en el mismo entorno sobre variación repetida. Careta sólo para datos dinámicos que no son objeto del control. |

La prueba toma colores de render efectivo con `getComputedStyle` sobre el elemento y los ancestros correspondientes. Si la superficie es translúcida, componer con el fondo. Si depende de degradado, medir zonas relevantes. Además de ratio, comprobar en captura que el foco se distingue y que borde/espaciado no anuncian un estado en falso.

## Herramientas, prioridades y viabilidad

| Opción | Estado observado y uso propuesto |
| --- | --- |
| Arnés Chrome actual con Python | Existen `tests/Support/om010-visual.py` y `tests/Support/ux-navigation-chrome.py`. Las matrices históricas registran dimensiones, posiciones y contraste sobre fixtures. Reutilizable en laboratorios equivalentes tras verificar versión, puertos y base ficticia. [OM-010](../../../tests/Support/om010-visual.py) · [Navegación](../../../tests/Support/ux-navigation-chrome.py). |
| Playwright Test y `toHaveScreenshot` | La documentación oficial confirma snapshots, base por navegador/plataforma y opciones de comparación. `package.json` y el lock de este checkout carecen de Playwright y axe. Opcional futuro, con aprobación e instalación en un entorno de QA. Empezar por tres fixtures estables, sin separar el control funcional Laravel. [Comparación visual Playwright](https://playwright.dev/docs/test-snapshots) · [Configuración local](../../../package.json). |
| axe con Playwright | Compatible como comprobación automatizada parcial de contraste, duplicidad de IDs o nombres accesibles. La incorporación requiere dependencia adicional y la regla automatizada no reemplaza el recorrido manual. Guardar excepciones justificadas por ID de regla y selector. [Pruebas de accesibilidad Playwright](https://playwright.dev/docs/accessibility-testing). |
| Navegación manual y dispositivos reales | Obligatoria para foco, alcance de acciones, teclado real, lectura bajo luz de almacén, lector/cámara e impresión. Indicar fecha, equipo y operador autorizado. Integrar los resultados en el manual y las prácticas de la Academia. |

### Adopción por pasos

1. Reusar las matrices actuales con fixture de Stock, Recepción y PDA, mismos anchos en base y candidato. Adjuntar evidencia y métricas a la revisión. Esta vía no exige instalar Playwright.
2. Si se autoriza, establecer un proyecto de snapshots por navegador y SO con estado determinista, `document.fonts.ready`, hora y datos fijados, `animations: disabled` y misma resolución efectiva. Mantener aserciones de geometría/semántica además del snapshot. No ejecutar el arnés contra producción.
3. Incorporar axe si supera una prueba explícita de beneficio y mantenimiento. Los casos con canvas, tabla ancha, PIN, escáner o impresora conservan validaciones manuales y físicas.
4. Hacer revisión trimestral de falsos positivos, líneas base y documentación. Evitar el crecimiento de snapshots duplicados por cada cambio menor de información.

## Texto propuesto para AGENTS.md y plan maestro

> Toda entrega que cambie una vista, componente, token, CSS compartido, navegación o un estado operativo visible documentará una comparación reproducible entre base y candidato con datos ficticios. El revisor comprobará el rol, el alcance, el reflujo, la legibilidad, los bordes, alineaciones, estados, foco, teclado y contraste aplicables. Cuando se requiera lector, cámara, impresora o PDA física, se registrará por separado la aceptación de Almacén. Los controles fallidos y pruebas pendientes deben quedar visibles en el estado de la tarea. Cada cambio importante actualizará su procedimiento y material de formación.

El plan maestro conserva sus tareas y estados actuales. Proponer un criterio visual transversal para cada entrega existente que cambie interfaz y para la futura línea de diseño. Preservar el diagnóstico, SHA de referencia, capturas propias y la decisión de alcance. [Diseño de componentes](MAXIMO_WMS_DESIGN_SYSTEM_PROPUESTA.md) · [Diagnóstico reproducible](UBIKA_AUDITORIA_VISUAL_CSS.md).
