<?php

return [
    'clientes' => [
        'file' => 'clientes.webp',
        'alt' => 'Listado de clientes de demostración con Nuevo cliente y las acciones de cada fila.',
        'caption' => 'Busca el código de cliente antes de usar Editar o Nuevo cliente.',
    ],
    'articulos' => [
        'file' => 'articulos.webp',
        'alt' => 'Catálogo ficticio con filtros de cliente y artículo y botón Nuevo artículo.',
        'caption' => 'Comprueba el cliente seleccionado antes de crear o buscar una referencia.',
    ],
    'pedidos-entrada' => [
        'file' => 'avisos-entrada.webp',
        'alt' => 'Listado de Avisos de entrada con el botón Nuevo aviso y el aviso ficticio AV-000001.',
        'caption' => 'Abre el aviso por su referencia. El listado permite comprobar la nave, la fecha, el proveedor y los albaranes asociados.',
    ],
    'trazabilidad' => [
        'file' => 'trazabilidad-lotes.webp',
        'alt' => 'Consulta del lote ficticio DEMO-2412, marcado Parcial, con avisos del histórico y enlace a la salida.',
        'caption' => 'Reconstruir lote muestra los eslabones disponibles y avisa cuando falta un documento del histórico.',
    ],
    'pedidos-salida' => [
        'file' => 'pedido-nuevo.webp',
        'alt' => 'Formulario de pedido de salida con selector de cliente.',
        'caption' => 'El selector de cliente fija el catálogo disponible en el pedido.',
    ],
    'consulta-stock' => [
        'file' => 'stock.webp',
        'alt' => 'Tabla de Stock con filtros, lote, cantidades y estados de partidas ficticias.',
        'caption' => 'Coteja la referencia y el lote. Usa las cantidades y el estado de cada fila.',
    ],
    'inventario-administracion' => [
        'file' => 'inventario.webp',
        'alt' => 'Vista de inventario con filtro de cliente y cantidades por ubicación.',
        'caption' => 'Selecciona el alcance antes de revisar el recuento.',
    ],
    'albaranes' => [
        'file' => 'albaranes.webp',
        'alt' => 'Listado de albaranes con filtros y una salida de prueba en estado Enviada.',
        'caption' => 'El estado del documento ayuda a distinguir una salida confirmada de una pendiente.',
    ],
    'expediciones-parciales' => [
        'file' => 'pedido.webp',
        'alt' => 'Ficha de pedido ficticio con 700 de 1.000 unidades expedidas y Preparar siguiente viaje.',
        'caption' => 'Parcial pendiente aparece en naranja. La barra y el historial indican el saldo y lo expedido.',
    ],
    'transporte' => [
        'file' => 'transporte.webp',
        'alt' => 'Listado de expediciones ficticias con filtros de nave y referencia.',
        'caption' => 'Coteja la nave y las referencias antes de abrir la expedición.',
    ],
    'portal-cliente' => [
        'file' => 'portal-pedido.webp',
        'alt' => 'Portal de un cliente ficticio mostrando únicamente su pedido y el avance de la salida.',
        'caption' => 'Así ve el titular la expedición parcial desde su cuenta.',
    ],
    'incidencias-administracion' => [
        'file' => 'entrada-formulario.webp',
        'alt' => 'Formulario de entrada ficticia con cabecera, documento y líneas.',
        'caption' => 'Revisa primero el documento y las líneas a las que corresponde la diferencia.',
    ],
    'recepcion-mercancia' => [
        'file' => 'pda-recepcion.png',
        'alt' => 'Paso de recepción PDA con lectura de código, lote y unidades ficticias.',
        'caption' => 'El terminal solicita la identificación y la cantidad en el paso de cotejo.',
    ],
    'identificar-partidas' => [
        'file' => 'stock.webp',
        'alt' => 'Tabla de Stock con artículo, lote, ubicación y cantidades de ejemplo.',
        'caption' => 'Comprueba los identificadores de la fila antes de usar el saldo.',
    ],
    'matriculas-etiquetas' => [
        'file' => 'stock.webp',
        'alt' => 'Tabla de Stock desde la que se localiza la partida antes de consultar la etiqueta.',
        'caption' => 'Empieza por la partida y la ubicación que correspondan a la mercancía.',
    ],
    'ubicacion-mercancia' => [
        'file' => 'ubicaciones.webp',
        'alt' => 'Listado de ubicaciones con filtros de almacén y código.',
        'caption' => 'En el WMS de oficina se puede contrastar el código de ubicación indicado por la PDA.',
    ],
    'reubicaciones' => [
        'file' => 'reubicacion.webp',
        'alt' => 'Formulario con los campos de partida origen, cantidad y ubicación de destino.',
        'caption' => 'Coteja origen, saldo y destino antes de guardar.',
    ],
    'preparacion-pedidos' => [
        'file' => 'almacen.webp',
        'alt' => 'Bandeja de almacén con estado Parcial pendiente y acción Continuar pedido.',
        'caption' => 'Continuar pedido abre el saldo del pedido para preparar la salida pendiente.',
    ],
    'picking' => [
        'file' => 'preparacion.webp',
        'alt' => 'Panel de seguimiento de preparación con filtros de cliente y nave.',
        'caption' => 'Vista de seguimiento de oficina. Desde la PDA, sigue el paso que muestra tu tarea.',
    ],
    'carga-expedicion' => [
        'file' => 'carga.webp',
        'alt' => 'Detalle de carga con una línea, palés preparados y faltantes de ejemplo.',
        'caption' => 'Revisa palés y faltantes antes de confirmar la carga.',
    ],
    'inventarios-almacen' => [
        'file' => 'inventario.webp',
        'alt' => 'Vista de inventario con partidas agrupadas por ubicación.',
        'caption' => 'Usa la ubicación para cotejar el recuento físico.',
    ],
    'tareas-operativas' => [
        'file' => 'pda-bandeja.png',
        'alt' => 'Mi turno en la PDA, con Tomar siguiente, los cuatro estados y una tarea ficticia de inventario.',
        'caption' => 'Coteja la nave y la referencia de la tarea antes de tomarla.',
    ],
    'pda-lectores' => [
        'file' => 'pda-recuperar.png',
        'alt' => 'Tarea ficticia de inventario sin conexión y botones Consultar estado y Reintentar.',
        'caption' => 'Consulta primero el estado de la operación. Sigue el resultado antes de reintentar.',
    ],
    'diferencias-incidencias' => [
        'file' => 'carga.webp',
        'alt' => 'Vista de carga de laboratorio que distingue unidades preparadas y faltantes.',
        'caption' => 'Identifica la línea y anota la diferencia antes de comunicarla.',
    ],
];
