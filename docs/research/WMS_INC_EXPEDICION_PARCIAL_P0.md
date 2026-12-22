# Incidencia P0 · Continuidad de pedidos parcialmente expedidos

22/12/2026 · Administración / TRABAJO. Parche aislado de OM-020.2 sobre `c69ec6de30c9f4eea58ce8022fba5be23eba2ad0`, [Forge de partida 86473851](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86473851).

La ficha usaba el último albarán enviado para decidir si el pedido seguía editable. La pantalla de carga también ocultaba la edición ante cualquier albarán y ofrecía marcar el viaje anterior como completado aunque quedara saldo. Al abrir el segundo viaje, el editor podía interpretar la cantidad prevista de una línea sin ninguna carga real como si ya se hubiera cargado.

- La ficha utiliza la salida en curso para comprobar la carga real. La salida emitida queda como histórico. La edición de un parcial muestra cantidades pendientes y conserva como base las cantidades expedidas. Una línea totalmente servida queda de lectura.
- El servidor recalcula el saldo bajo el bloqueo del pedido. Protege las cargas reales y las autorizaciones registradas. Una reducción exige respetar la reserva vigente. Si ya hay una carga abierta sin confirmar, actualiza sus cantidades pendientes. El descuento permanece en la confirmación de expedición.
- **Preparar siguiente viaje** reutiliza la generación de salidas del pedido. El segundo viaje tiene su propia secuencia, albarán, transporte y DECA. La reapertura no vuelve a expedir el primero. El cierre ordinario espera a que el pedido quede servido. Se conserva el procedimiento explícito para cancelar un resto con motivo.
- Ensayos ficticios de 10 → 7 → 3 con una sola línea y con dos líneas del mismo artículo. Se verifican los tres roles, la reserva de los tres palés pendientes, su consumo único, el rechazo a editar una línea servida, el reintento sin duplicar, los transportes independientes y el historial de la primera salida.

Sin migraciones, cambios de configuración, credenciales ni modificación del Diseñador o de la PDA. Si hay que revertir el software, la release anterior conserva el mismo esquema y permanece disponible en Forge. Preservar todos los albaranes, documentos y movimientos ya emitidos.
