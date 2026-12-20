# MAXIMO WMS · Consolidación e implantación

## Relevo inicial · 20/12/2026 · Administración / TRABAJO

Worktree independiente con Git común C:/DEV/WMS_LARAVEL_PORTATIL/.git y remoto maximoslu/WMS_LARAVEL. Principal `39d4212` con seis cambios versionados y 3865 archivos no seguidos preservados. CASA no es accesible. Verificados GitHub main `3947f5f9af1fa2987ab704124aa622ecd39179d4` y Forge `86292287` Desplegado. PHP 8.4.29 local. Base de comparación del portal fijada antes de consolidar.

| Rama | SHA verificado |
| --- | --- |
| Navegación UX | `482089c087abf3d0ec77ae38594e2074b906b932` |
| Transporte | `ea9628211372680f1998d3770d7ba39139783918` |
| Portal | `c9ab73af853a2eee93627997f376b5645cd0d643` |
| PDA | `b174847b28c9d6d1f6eb796bf88740e0429820c9` |

## Contrato de regresión del portal de producción

Base `3947f5f`. Se cotejan destinos, métodos y middleware del clásico y se ensayan con dos clientes ficticios. El perfil delegado conserva únicamente sus permisos efectivos y el titular conserva su navegación clásica. Las puertas activas en la configuración efectiva deben cotejarse antes de promover.

| Área | Contrato que debe conservarse | Validación |
| --- | --- | --- |
| Acceso y seguridad | Login, logout, perfil, recuperación de cuenta y 2FA según inscripción. Invitado redirigido. | Pruebas de autenticación y seguridad, y formulario y sesión Chrome. |
| Inicio y menú | Inicio y sección de pedidos, stock, citas y documentos del titular. Delegado limitado a su menú autorizado. | Comparación de DOM, destinos y estados con los mismos roles en base y candidata. |
| Consultas y stock | Artículos, partidas, búsqueda, stock y exportaciones del propio cliente según permiso. | Pruebas de búsqueda, stock y acceso cruzado. |
| Entradas y albaranes | Mis albaranes, documentos de entrada, salida y descarga firmada con sus controles existentes. | HTTP de documento propio, ajeno y borrador. Cotejo de navegación y privacidad. |
| Pedidos y solicitudes | Listado, alta, borrador, seguimiento y citas según el circuito clásico. Devoluciones físicas mediante Entradas desde cliente. | Regresiones HTTP de pedidos, citas, recepciones y retorno al filtro. |
| Permisos individuales | Titular y delegado no ganan ni pierden concesiones. Nunca se amplía de forma masiva un permiso. | Comparar concesiones existentes y autorización por rol y cliente. |
| Notificaciones | Contador, lista, enlace y marcado dentro del usuario vigente. | Pruebas del centro de notificaciones y navegación. |
| Escritorio y móvil | Menú, buscador y accesos probados en los siete tamaños de OM-010. | Chrome real con cuentas, documentos y partidas sintéticas. |
| Funcionalidades optativas | Autoservicio disponible en código tras habilitación individual. Ningún piloto activado por defecto. Se conservan las puertas independientes de API, comprador, PDA y facturación. | Configuración efectiva en release, prueba de acceso apagado y validación de la única migración aditiva. |

Primer control siguiente. Consolidar las cuatro referencias en este worktree, cotejar el contrato de atribución por cliente/nave y ejecutar regresiones conjuntas y actualización aditiva con MySQL aislado. Antes de promover, verificar recuperación, condiciones operativas y huellas productivas por ámbito.

Reanudar con DEC-001, identificando CASA/TRABAJO, origen, rama, HEAD, pendientes, GitHub y Forge. Aplicar DEC-002 a los controles y preservar cambios ajenos. Aplicar DEC-003 en laboratorio y respetar la autorización condicionada de Dirección para la promoción.
