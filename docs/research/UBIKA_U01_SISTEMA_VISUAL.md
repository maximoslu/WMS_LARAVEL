# U01 · Sistema visual y mapa de navegación

Diseño propio MAXIMO en español. Referencia pública observada en el estudio del 09/12 y recorrido consultado el 12/12. Lateral oscuro, superficies claras, cabeceras, filtros y agrupaciones operativas. No se verificó un panel privado ni se usaron recursos gráficos de Ubika.

## Componentes compartidos

El layout dashboard carga u01.css después de los estilos anteriores. Paleta azul profundo, acento turquesa, superficie clara y tarjetas blancas. Tipografía Manrope existente. Bordes y espaciado homogéneos. Identidad MAXIMO existente. Estados conservan texto y color. Errores, vacíos y validaciones reutilizan los componentes operativos actuales.
Navegación por teclado mediante controles nativos, salto al contenido y foco visible. En móvil el menú conserva el foco, Escape lo cierra y devuelve el foco. Controles de 44 px en pantallas estrechas. Se respeta reducción de movimiento.

## Correspondencia de accesos

| Antes | Ahora | Destinos conservados |
|---|---|---|
| Operaciones | Hoy | Bookings y calendario |
| Operaciones y Gestión | Entradas | Entradas, proveedores, etiquetas y albaranes de cliente |
| Operaciones, DECA y Gestión | Pedidos y salidas | Pedidos, previsión, salidas, DECA, DECA rápido y albaranes internos |
| Stock y Gestión | Stock | Stock, inventarios, reubicar, regularizar, artículos y trazabilidad |
| Stock y Gestión | Nave | Ubicaciones y almacenes |
| Gestión | Clientes | Clientes |
| Operaciones | Actividad facturable | Operaciones diarias existentes |
| Sistema | Configuración | Usuarios, solicitudes de acceso, auditoría y backups |

Los 26 destinos mantienen route, display_route, active_patterns, minimum_role y exact_role. Los roles del cliente conservan sus títulos y acceso a creación de pedidos. El enlace Hoy lleva al dashboard. Devoluciones, Facturación completa, PDA y Conexiones permanecen en el mapa futuro. Actividad facturable describe las operaciones diarias existentes.

## Cabecera y filtros

Cabecera común con título de pantalla, identidad y rol, notificaciones disponibles, perfil y cierre de sesión. El título Hoy utiliza el dashboard actual. No hay buscador global decorativo.
Los filtros siguen en cada listado y usan GET. Se conservan en su URL al filtrar y paginar según el comportamiento existente. Limpiar restaura el listado. Navegar mediante el menú abre el destino sin arrastrar filtros de otro módulo. El historial del navegador permite volver a la URL filtrada. No se añaden filtros globales de cliente/almacén ni persistencia entre módulos.
La tabla puede desplazarse horizontalmente dentro de su contenedor para conservar sus columnas y acciones en móvil. No se ocultan cantidades ni estados por tamaño.

## Modelos de pantalla

Los cuatro modelos están en [U01_MODELOS.html](U01_MODELOS.html), solo como documento aislado. Hoy y pedidos se contrastan con sus pantallas reales. La ficha ampliada corresponde a U02 y la PDA a U04. Sus demostraciones no tienen rutas ni acciones productivas.

## Validación por áreas

Administración debe recorrer pedidos, clientes, albaranes, bookings, calendario e importadores. Filtrar y limpiar listados, comprobar exportaciones, perfil y notificaciones. Resultado esperado, mismos datos y operaciones autorizadas con menú y cabecera nuevos.
Almacén debe recorrer entradas, pedidos, stock, inventarios, reubicaciones, preparación y salidas. Comprobar cantidades, estados y acciones en portátil y móvil, abrir y cerrar el menú con teclado. Resultado esperado, operaciones existentes accesibles sin cambios de significado.
Estas instrucciones no acreditan validación humana. Los resultados técnicos constan en el registro de entrega.

## Recuperación

Antes de integrar, verificar que main continúa en la base esperada. Si el diseño introduce una regresión, revertir únicamente el commit funcional U01 por GitHub y Forge, comprobar el SHA desplegado, salud y pantallas. No restaurar la base de datos ni repetir copias de U00 para revertir estilos y navegación.
