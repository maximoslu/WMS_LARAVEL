<?php

return [
    'Preguntas frecuentes' => [
        ['title' => '¿Qué indican los colores?', 'text' => 'Lee siempre la etiqueta de estado. Verde indica un resultado correcto, azul un proceso en curso, amarillo una revisión, naranja una expedición parcial, rojo un error o una incidencia, gris una tarea pendiente y morado una asignación o reserva.'],
        ['title' => '¿Qué cliente y nave debo elegir?', 'text' => 'Usa el cliente del documento y la nave donde se realiza el trabajo. Comprueba ambos antes de confirmar y vuelve a comprobarlos al cambiar de terminal o ficha.'],
        ['title' => '¿Por qué faltan botones en mi pantalla?', 'text' => 'Las acciones disponibles dependen del rol, del ámbito y del estado de la operación. Abre la referencia correcta y pide al responsable que compruebe tu habilitación si la acción te corresponde.'],
        ['title' => '¿Cómo sé si un pedido está completo?', 'text' => 'Abre el pedido y revisa su estado y las cantidades solicitadas, expedidas y pendientes. El naranja indica una operación parcial si aparece la etiqueta Parcial pendiente.'],
    ],
    'Incidencias habituales' => [
        ['title' => 'El lector no reconoce una etiqueta', 'text' => 'Comprueba que el foco esté en el campo que pide la pantalla y que estés leyendo la matrícula, lote o ubicación que corresponde. Si el lector no responde, puedes escribir el código con sus ceros iniciales. Si la etiqueta está dañada, conserva la mercancía identificada y avisa al responsable.'],
        ['title' => 'El terminal pierde conexión al confirmar', 'text' => 'Detén el trabajo físico de ese paso, vuelve a la misma tarea y pulsa Consultar estado cuando aparezca. Si el terminal ofrece Reintentar, usa ese botón para conservar el identificador de la operación.'],
        ['title' => 'El stock físico no coincide con la pantalla', 'text' => 'Vuelve a contar en la nave y ubicación correctas. Anota cliente, artículo, lote, cantidad y documento. Comunica la diferencia por el circuito autorizado antes de mover mercancía o ajustar cantidades.'],
    ],
    'Glosario logístico' => [
        ['title' => 'Lote o partida', 'text' => 'Identificador de un conjunto de unidades de un artículo que permite seguir sus movimientos.'],
        ['title' => 'Matrícula', 'text' => 'Código que identifica una unidad logística, como un palé o bulto, y permite localizarla.'],
        ['title' => 'Stock disponible', 'text' => 'Cantidad utilizable según el cálculo del WMS. Compárala con el stock físico y revisa las cantidades reservadas o no disponibles.'],
        ['title' => 'Picking', 'text' => 'Recogida de artículos en las ubicaciones para preparar un pedido.'],
        ['title' => 'Albarán', 'text' => 'Documento asociado a una entrada o salida que permite comprobar la mercancía registrada.'],
        ['title' => 'Expedición parcial', 'text' => 'Salida de parte de un pedido que deja unidades pendientes para una expedición posterior.'],
        ['title' => 'PDA', 'text' => 'Terminal de almacén que muestra instrucciones y permite leer códigos con un lector conectado.'],
    ],
];
