# MASTER-2027 · Bloque 13 · Teclado en el buscador global

## Control inicial · 29/12/2026, 14:36 Madrid

Dirección y Administración en Servidor_MONGE. Rama `codex/master-2027-ux` desde `550790eb`. Este control modifica el expediente de trabajo.

E1 y la aceleración UX ya aportan el diálogo global con atajo de teclado, flechas, Intro y Escape, así como foco en el menú lateral al cambiar de ancho. El buscador guarda el elemento de apertura. La revisión inicial encontró que puede intentar devolver el foco a un control de navegación conectado que ya no esté disponible tras cambiar de ancho con el diálogo abierto. Se medirá la conducta del navegador en ambos sentidos antes de ajustar código.

El build de partida completa 100 módulos. Recinto propio SQLite 18109 con usuarios y datos ficticios. Quedan la reproducción con teclado y las pruebas de la candidata. Rama de desarrollo sin intervención en main, Forge ni el QA permanente.

**Primera acción**. Abrir la búsqueda con Ctrl+K desde el control de menú, cruzar 1024 px en ambos sentidos con el diálogo abierto y registrar el foco al pulsar Escape.

**Prompt de continuidad**. DEC-001 comprueba Servidor_MONGE, estado de Git y árbol propio. DEC-002 conserva expediente y ramas de trabajo, publica cada punto seguro y entrega relevo al alcanzar los umbrales registrados. Confirma la reproducción del foco del buscador entre 1366 y 390 px en SQLite aislado 18109. Si se acredita, devuelve el foco al control disponible, prueba la navegación y avisa al responsable de integración. Mantén intactos main, Forge y el recinto permanente.

## Reproducción · 29/12/2026, 14:39 Madrid

Sobre el control `370065c0`, Chrome enfoca la consulta con Ctrl+K desde los controles de menú de escritorio y móvil. Sin cambiar de ancho, Escape devuelve el foco al control de partida. Si el ancho cambia de 1366 a 390 px, o de 390 a 1366 px, Escape cierra la búsqueda y el foco queda en BODY en ambos sentidos. El control de origen se conserva en el DOM, aunque deja de estar disponible para el teclado.

El arnés `tests/Support/ux-search-focus-chrome.mjs` mide ambos cruces y comprueba la navegación por dos pedidos ficticios. El primer recorrido alcanzó el pedido y usó una comprobación demasiado amplia de encabezado para esa vista. El arnés comprueba ahora el código visible del pedido. Quedan el ajuste de foco, la repetición de Chrome y la prueba de rutas, búsqueda y navegación en SQLite.

## Candidata · 29/12/2026, 14:40 Madrid

El control `73249b51` incorpora la comprobación de navegador. Su ejecución completa sobre el build de partida llega a ambos tamaños, sigue el enlace del primer pedido con Intro y conserva el flujo del menú móvil. Falla exclusivamente en las dos restituciones al cambiar de ancho.

El ajuste está en `resources/js/global-search.js`. Al cerrar, conserva el elemento que abrió la búsqueda cuando recibe el foco. Si ya no es utilizable, devuelve el foco al botón Buscar del encabezado. La prueba JavaScript de regresión general pasó 60 de 60. Están pendientes el build, el recorrido de la candidata y el resultado del foco PHP ya iniciado en SQLite.

## Cierre de laboratorio · 29/12/2026, 14:41 Madrid

Dirección y Administración en Servidor_MONGE. Candidata `df9d8c0b` publicada en `codex/master-2027-ux`. El cambio funcional se concentra en el cierre de `resources/js/global-search.js`. El arnés de regresión quedó en `tests/Support/ux-search-focus-chrome.mjs`.

| Comprobación | Base `550790eb` | Candidata |
| --- | --- | --- |
| Escape tras pasar de 1366 a 390 px con la búsqueda abierta | Foco en BODY | Foco en Buscar |
| Escape tras pasar de 390 a 1366 px con la búsqueda abierta | Foco en BODY | Foco en Buscar |
| Escape sin cambio de ancho | Foco en el control de menú de origen | Foco en el control de menú de origen |
| Tab y Shift+Tab entre consulta y cierre | Verificado | Verificado |
| Consulta de dos pedidos, flechas e Intro a la ficha | Verificado a ambos anchos | Verificado a ambos anchos |
| Ctrl+K desde el menú móvil y Escape | Foco en Buscar | Foco en Buscar |

Chrome cargó la aplicación y su API sobre SQLite aislado 18109 con datos ficticios. El diálogo y sus controles se localizaron por rol y nombre, y el documento conservó el ancho de pantalla a 1366 × 768 y 390 × 844. PHP en SQLite ejecutó `GlobalSearchTest`, `NavigationRenderingTest` y `Om004JointNavigationTest` con 23 pruebas y 355 aserciones. Node 60/60 y Vite 100 módulos. Recinto temporal detenido. Quedan fuera de esta evidencia otros navegadores, hardware móvil y lectores de pantalla.

Para repetir, prepara una cuenta y dos pedidos que coincidan por prefijo de referencia en un recinto local. Pasa `WMS_UX_ORIGIN`, `WMS_UX_EMAIL`, `WMS_UX_PASSWORD`, `WMS_UX_REFERENCE` y la ruta de `playwright-core/index.mjs` en `WMS_PLAYWRIGHT_MODULE` y ejecuta `node tests/Support/ux-search-focus-chrome.mjs`. `WMS_UX_REPORT_DIR` permite guardar capturas. La evidencia de esta ejecución está en `LAB/MASTER-2027-UX` con registros `antes.txt`, `despues.txt`, `phpunit.txt`, `js.txt`, `build.txt` y las capturas correspondientes.

**Primera acción**. Integrar la rama en el corte coordinado y comprobar que el bundle integrado conserva las dos restituciones.

**Prompt de continuidad**. DEC-001 comprueba Servidor_MONGE, estado de Git y árbol de integración. DEC-002 publica los puntos seguros y conserva el relevo. Integra los puntos del bloque 13 desde `codex/master-2027-ux`. Usa un recinto aislado para confirmar que el buscador recupera foco en 1366↔390. Registra la candidata integrada y sigue el mandato de publicación del Hilo Maestro.
