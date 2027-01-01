# INC-008 · Stock, picos y planificación logística

2027-01-01 18:41:22 +01:00 · Dirección, Administración y Almacén · Servidor_MONGE.

Rama codex/inc-008 en WORKTREES/inc-008, base central y GitHub 6b1b375d. INC-005.1 publicado, Forge 87276889 según el último cotejo. Pedidos sigue en INC-007 en un árbol separado. El clon histórico queda intacto.

El límite existe en columnas, reglas de negocio y presentación. Investigar todos los consumidores de índices de pico, conciliaciones y escrituras antes de promover. El saldo reside en stock_pallets.quantity_units. La planificación conserva sus rutas y sus permisos.

DEC-001. Cotejar central, GitHub, Forge y 18102, y preservar los árboles ajenos. DEC-002. Continuar en el worktree indicado, publicar los puntos en central y validar en laboratorio ficticio antes de promover. Primera acción: documentar el contrato de picos y preparar evidencia visual pareada.

## Candidata en validación

El saldo continúa en stock_pallets.quantity_units. Las posiciones 1–10 se leen de sus columnas históricas y las superiores se almacenan en additional_peaks de esa misma partida, con un único valor por posición. La línea de entrada conserva la misma estructura para el borrador y el documento. Se amplían a entero los índices de pedido y salida. La migración no rellena ni mueve existencias y no borra campos. Los cambios de desglose se ejecutan bajo los bloqueos existentes. Las matrículas, el recuento acreditado y las cantidades del desglose siguen siendo conceptos diferentes.

Antes de admitir posiciones nuevas en producción, verificar migración aditiva, revisión de Forge, reinicio de trabajadores y conciliación. Con posiciones superiores a diez registradas, recuperar con una revisión que mantenga ese contrato. El código previo solo es reversible antes de registrar estos datos y conservando el esquema ampliado.

La navegación principal está en Gestión → Planificación logística y conserva la ruta. Los tamaños intrínsecos de los selectores y las pistas mínimas fijas explican el desbordamiento del planificador. Contrato para pantallas operativas: tarjetas y celdas con mínimo cero, pistas fluidas hasta el ancho disponible, formulario con caja de borde y anchura limitada al campo, etiquetas con salto de línea y tablas anchas con scroll local. Aplicación acotada a Stock y Planificación, sin reestilizar Entradas, Pedidos ni DECA.

Base observada en Forge 87276889 (6b1b375d). INC-005.2 modifica acreditación y capacidad de Entradas en su propio árbol. Preservar additional_peaks, el contrato peak_N y la invalidación de evidencia al integrar sus cambios. INC-007 avanza en selección de partidas y salidas desde recepción. Repetir pruebas del corte que se promueva.
