# UBIKA-AUDIT · Evidencias y cambios

Fecha del corte 24/12/2026, Madrid. Perfiles de la demo habilitados por el proveedor. Evidencia textual levantada a partir de UI o respuesta pública autenticada dentro de su ámbito. Sin capturas compartidas, identificadores de sesión, datos reales, respuestas brutas ni credenciales.

| Evidencia | Perfil | Pantalla y acción | Resultado |
| --- | --- | --- | --- |
| E01 | Administración y Almacén por separado | Inicio oficina, expandir áreas, búsqueda de un SKU ficticio y salida con Escape. | Ambos accedieron. Facturación y Tus almacenes en Administración, ausentes en menú de Almacén, que mostró 43 rutas únicas en su navegación desplegada. Búsqueda encuentra el SKU y su cliente en una consulta ordinaria. |
| E02 | Administración | Recepción y Catálogo, anotar cantidades antes de tomar la tarea. | En A 0 recibidas por línea y 960/2.700/60.000 unidades iniciales en tres SKU. |
| E03 | PDA con contexto Administración, Nave 3 | Cotejar `-1`, consultar albarán y stock. Después completar 143/216/3.000 y cerrar. | A la entrada inválida se contabilizó +1. Cotejo correcto posterior dejó 144/216/3.000 recibidas, saldo 1.104/2.916/63.000 y creó tareas de ubicación. |
| E04 | PDA con contexto Administración, Nave 3 | Tomar ubicación, entrada manual, código de artículo y destino inexistentes, después código correcto. | Rechazo de ambos errores según paso. Correcto aceptado. Libro muestra +144 como traslado de ubicación, delta físico global cero. |
| E05 | Cinco perfiles PDA autorizados | Vinculación desde la guía y autenticación por almacén con cuatro perfiles de nave y carretillero de Nave 1. | Cinco accesos, cuatro naves fijadas en el terminal. Consulta carretillero de Nave 1 sin tareas libres. La cola mostró alternativas de perfil, sin certificar permisos internos. |
| E06 | PDA Nave 4 y Administración | MAT-CEM25, cotejar calle y saldo, aislar sesiones y repetir el mismo escaneo. | Con alternancia de sesiones, ubicación sugerida rechazada y tarea liberada. Con PIN independiente, traslado de 5 aceptado de playa a N4-C01. Saldo 5.413 constante. Causa del primer rechazo pendiente. |
| E07 | PDA con contexto Administración, Nave 1 | Abrir picking asignado y salir de forma normal. | Primera línea 160/4 palés y ubicación de código de Nave 3. La aplicación indicó que se devolvía a cola. Sin confirmar unidades. |
| E08 | Administración | Informe de retirada L261120, 24/11 a 24/12. | 20 pedidos y 400 unidades de arroz en el informe. Origen identificado con cuatro referencias. No atribuye FIFO ni FEFO sin ensayo específico. |
| E09 | Administración | Tus almacenes y Calle de suelo de Nave 4, fila N4-C01. | Cuatro plantas; Nave 4 720 palés teóricos y 535 ocupados en la ficha. La calle muestra 10×2 y 19 ocupadas. |
| E10 | Cuatro cuentas de cliente | Inicios y recorridos de consulta desde títulos observados. | Identidad de cada cliente, stocks y pedidos en el inventario funcional. Al entrar de nuevo se conservó una ruta de Entradas desde la que se volvió a Inicio. |
| E11 | Administración | Simulador de tarifas, 50→51→50 palés almacenados de media. | Palé·día 1.500→1.530→1.500, tarifa 0,50 €, almacenaje 750→765→750 €, total antes de IVA 4.790→4.805→4.790 €. Sin guardar tarifas ni emitir documentos fiscales. |
| E12 | API de cliente ficticio | `info`, dos lecturas de stock paginado, listados entrada/salida y SKU inexistente. | 5×200, 1×404. Dos páginas declaran total 494; entradas 8 y salidas 23. Ver análisis técnico para campos y límites. |
| E13 | Administración | Abrir panel turno, importadores, flujos, informes, expedición, manifiestos, devoluciones, transportistas y visor. | Inventario de controles efectivamente abiertos y distinción entre estado visto y flujo verificado. |
| E14 | Coordinación | Cotejo de Git, Forge y plan raíz. | main 721ffe5, Forge 86585553 Desplegado, 29/79 vigentes. Se consultó el estado, sin cambios de producción. |

## Cambios hechos en la demo

1. Nave 3, albarán de Envases sin código de barras. Recepción +144/+216/+3.000 en playa, cerrada. Primera línea ubicada por traslado de 144. Las tareas de las otras líneas quedan en la cola normal.
2. Nave 4, ubicación de MAT-CEM25. Primera toma liberada. Segunda toma completada, traslado de cinco unidades y saldo global intacto.
3. Nave 1, se tomó y devolvió una tarea de picking sin confirmar recogidas. Se usaron selectores de ámbito y autenticaciones normales. El simulador volvió de 51 a 50, valor inicial del supuesto.
4. Sin nuevos roles, credenciales, reglas, agencias, tarifas guardadas, devoluciones, facturas, operaciones API de escritura ni comunicaciones enviadas.

No se incluyeron nombres de usuarios, datos de negocio reales o material gráfico de tercero. Un enlace del proveedor que contiene acceso al terminal se trata como secreto y no se incorpora al expediente. El registro no reproduce paquetes, pantallas ni código propietario.
