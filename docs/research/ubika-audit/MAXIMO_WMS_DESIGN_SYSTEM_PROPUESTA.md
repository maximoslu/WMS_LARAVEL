# MAXIMO WMS DESIGN SYSTEM · Propuesta

Propuesta de evolución Blade, Laravel, Tailwind y Vite. Parte de la marca MAXIMO, con cian operativo, base pizarra, Manrope y pictogramas de módulos. Aprovecha el shell U01, las tablas operativas existentes y los patrones de recuperación PDA. Los valores son objetivos de diseño para probar en un piloto. El [diagnóstico de la cascada](UBIKA_AUDITORIA_VISUAL_CSS.md) contiene el estado verificado.

## Paleta y tokens propios

| Función | Candidato | Uso y contraste sobre la superficie de referencia |
| --- | --- | --- |
| Lienzo y superficie | `#f3f6f9` y `#ffffff` | Lienzo para fondo de trabajo, blanco para bloques de lectura y formularios. |
| Tinta / secundario | `#172d40`, `#526579` | Sobre blanco, 14,13:1 y 6,01:1. Código, cifra o estado crítico usan tinta. |
| Primario / hover | `#086e83`, `#05576a` | Acción principal y enlace activo según contexto. Blanco sobre el primario, 5,89:1. Evitar convertir todas las acciones en botones sólidos. |
| Navegación | `#142a3b` con `#dce8f1` | Identidad oscura de marca, 11,84:1. Para variante luminosa, tinta y fondo estabilizados por token. |
| Foco claro / oscuro | `#18509a` sobre claro y blanco sobre fondo oscuro | 7,92:1 en blanco para azul. Doble señal exterior/contraborde en superficies mixtas, con `outline` que no cambia layout. En colores forzados usar valores del sistema. |
| Divisor / borde de control | `#dce5eb`, `#647b8c` | El divisor fino organiza, sin representar un estado por sí solo. El borde de control supera 4,41:1 sobre blanco. |
| Correcto | `#16684d` sobre `#e8f4ec` | 5,95:1. Acompañar con texto «Confirmada» y, si aporta, icono. |
| Atención | `#815100` sobre `#fff2d6` | 6,08:1. Reserva, atención o riesgo pendiente con motivo explícito. |
| Error / bloqueo | `#9b2924` sobre `#fff0ee` | 6,93:1. Lote ajeno, operación rechazada o bloqueo, con acción siguiente indicada. |
| Información | `#215f95` sobre `#ebf4ff` | 6,03:1. Instrucción, conexión, alcance o modo de ensayo. |
| Inactivo | `#365065` sobre `#edf3f7` | 7,53:1. Un permiso no concedido conserva explicación legible si así corresponde al producto. |

Los ratios son cálculo de pares opacos candidatos. Se deben validar hover, enfoque, selección, reposo y composiciones reales tras incorporar el componente. Las etiquetas mantienen significado sin color. Para enlaces internos, subrayar en contexto de texto cuando sea necesario para distinguirlos. [Guías WCAG 2.2](https://www.w3.org/TR/WCAG22/).

### Medidas y tipografía

- **Espacio:** pasos 4, 8, 12, 16, 24, 32, 48 CSS px, declarados como `0.25/0.5/0.75/1/1.5/2/3rem` para raíz de 16. 4–8 para icono y texto, 8–12 para campos relacionados, 16 para padding de módulo, 24 entre secciones, 32–48 para separación de áreas en pantalla amplia.
- **Controles:** 36 px mínimos en variante densa con puntero, 44 px en táctil y 52 px en la acción principal PDA. Mantener separación suficiente y área completa activable. Una fila de 36–40 px no justifica una acción pequeña y aislada de 16 px.
- **Tipografía:** mantener Manrope u opción local equivalente verificable, más fallback de sistema si no carga. 14 px para dato de oficina, 16 px para control táctil y lectura de formulario, 13 px para información secundaria de tablas, 20/24/28 px para títulos según jerarquía, 24–28 px para instrucción o valor dominante en PDA. Interlínea 1,45–1,55 para contenido operativo y 1,2–1,35 para títulos. Números alineados a la derecha y tabulares. Permitir zoom y ajuste de interletrado. Evitar usar mayúsculas como única jerarquía.
- **Perímetro:** 1 px, radios 6/8/12 px para control/panel/diálogo y círculo sólo para icono/estado breve. Una división de tabla de 1 px por fila, sin borde doble junto a tarjeta. Reserva de 3 px para foco externo, sin cambiar el tamaño. Elevación leve para panel sobre lienzo y sombra más definida en cajón temporal o modal.
- **Iconos:** reutilizar `x-module-icon`, tamaño de referencia 16/20/24, orientación y trazo consistentes. El icono decorativo queda fuera del nombre accesible. Iconos de acción sin texto acompañante sólo con nombre accesible y contexto inequívoco.

## Contratos de superficie y componentes

| Componente | Base reutilizable | Contrato futuro |
| --- | --- | --- |
| Layout y cabecera | `layouts/dashboard.blade.php`, `.app-shell`, `.app-topbar`, `x-breadcrumbs` | Eje de página único, skip link, ruta corta, título de vista y alcance visible. Modo amplio para datos, límite de lectura para ficha, ancho móvil a 100% y gutters en tokens. El shell publica su área útil al resto del layout. |
| Menú | `WmsNavigation` y `app.js` | Elementos por permiso, botón de plegado con estado, navegación actual visible por fondo y texto, persistencia por modo. Al cerrar un cajón móvil, devolver foco al disparador o destino lógico. |
| Búsqueda | `x-global-search` y diálogo nativo | Ctrl/Meta+K más botón, etiqueta visible, estado de búsqueda anunciado y resultados diferenciados por tipo. Escape y foco devuelto. Resultados dentro del ámbito autorizado. |
| Tabla | `x-operational-table-controls`, clases `.data-table`, `.stock-table` | Tabla semántica con título, encabezados, estado de ordenación, controles etiquetados, selección contada y paginación. Cifras tabulares y prioridad de columnas. Configuración de densidad y columnas sin ocultar permisos o acciones críticas. Horizontal sólo dentro de tabla cuando conservar relación de filas/columnas sea necesario. Variante de fichas preserva el alcance y las acciones. |
| Filtros | Formularios GET y filtros existentes | Estado resumido y cantidad visible, aplicar/limpiar en un grupo. Mantener valores y navegación de regreso. Ocultar avanzados sólo tras aviso/etiqueta, preservar accesibilidad del estado. |
| Formulario | Etiquetas y mensajes específicos de producto | Agrupar datos obligatorios, contexto, unidades y ayuda permanente. Texto de error junto al campo y resumen enlazado que toma foco tras rechazo. Conservar entradas correctas. Placeholder como ejemplo. |
| Botones | `.button-primary`, `.button-secondary`, controles PDA | Una acción principal por área; verbo y objeto. Secundaria con borde, terciaria tipo enlace según semántica. Destructiva explícita, con previa de efectos e intención confirmada. “Consultar estado” no equivale a reenviar operación. |
| Tarjetas y métricas | `.surface-card`, tarjeta KPI | Encabezado, cuerpo y acciones ordenados, con divisores definidos. KPI siempre con unidad, periodo, alcance y fuente. Evitar tarjetas dentro de tarjetas sin función de agrupación necesaria. |
| Diálogo y cajón | `dialog` del buscador, diálogo existente de reinicio con previa | Nombre accesible, foco inicial dentro, Tab/Shift+Tab, Escape, restauración y fondo inerte. Antes de operación irreversible, preferir foco inicial seguro. El cajón móvil mantiene la confirmación visible con teclado virtual. [W3C APG para diálogos](https://www.w3.org/WAI/ARIA/apg/patterns/dialog-modal/). |
| Alertas y chips | Avisos U01 y `.pda-notice` | Estado textual y, si ayuda, icono. Un aviso claro por problema, agrupar errores por formulario. Confirmada, pendiente, reservada, bloqueada, en tránsito y entregada mantienen significados distintos. |
| Carga, vacío y error | Estado vivo en buscador y recuperación PDA | Carga con texto y `aria-busy` donde describa bien el panel. Vacío diferenciado entre falta de registros y filtro. Error describe efecto y salida. Sin cambios de altura innecesarios, animation opcional y sin animación con preferencia reducida. |
| Visor, enlace y documento | Almacén visual, diseñador y DECA | Canvas con leyenda textual, listado equivalente y navegación de selección. Identificar etiqueta/documento y su condición antes de imprimir. Dejar los estilos de impresión con su propia revisión y prueba de validez. |

### Ejemplos conceptuales

```text
Stock · Nave 2                                 Buscar     Operaciones
Filtros: Cliente de ensayo · 1 lote          Cambiar filtros    Limpiar
4 físicas          2 disponibles          2 reservadas          0 bloqueadas
SKU / lote                       Ubicación       Físico    Disponible    Acción
REF-01 · LOTE-B                  EST-03-H3            2             1    Detalle
```

Jerarquía del PDA. El orden de lectura es nave y tarea, instrucción, campo visible y acción principal. Tras pérdida de respuesta el botón principal pasa a «Consultar estado». El operario recibe el comprobante existente antes de decidir si corresponde repetir una lectura.

```text
Nave 2 · Preparación #42                       Conexión: sin respuesta
Siguiente paso   Comprueba el hueco EST-03-H3
                 [ Código del hueco       ]
                 [ Consultar estado        ]
                 Ver instrucciones
```

## Organización técnica y migración

1. **Piloto sin cambio de negocio.** Inventariar el layout aprobado y documentar `tokens`, componentes compartidos y variantes. Definir alias y dueño para cada familia existente. Cargar propuestas dentro de un alcance CSS propio, con escapes por módulo documentados. No confundir “mover a `@layer`” con un rediseño: el CSS no estratificado y las reglas de alta especificidad requieren comparar precedencia efectiva en el bundle.
2. **Primera entrega visual.** Blade y CSS de shell, tabla y filtros con Stock o Recepción de prueba. Conservar markup semántico, permisos, contratos HTTP, IDs de JS y navegación de retorno. Un propietario para layouts, `app.css`, `u01.css` y componentes comunes. Seguir las capturas propias de antes/después, abrir PR visual sobre un SHA fijo y permitir reversión sin migrar datos.
3. **Adopción por pantalla.** Marcar variante piloto en ficha, eliminar selector local sólo tras probar dos pantallas consumidoras, revisión del diff por el propietario del componente. Portal, PDA, 3D e impresión entran como variantes de superficie con regresiones específicas. No homologar las distancias visuales de PDA con las de una tabla de escritorio.
4. **Cierre y documentación.** Publicar junto a cada cambio su procedimiento y guía breve por rol. Mantener registro de color, zoom, datums y evidencia de aceptación. No convertir el piloto en reescritura de frontend. [Protocolo de calidad visual](MAXIMO_WMS_CONTROL_CALIDAD_VISUAL.md).
