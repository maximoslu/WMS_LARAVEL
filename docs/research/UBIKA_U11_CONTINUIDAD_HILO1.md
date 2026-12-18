# U11 · Continuidad logística · Hilo 1

18/12/2026 · Administración · TRABAJO. Quinto corte confirmado por Hilo 3 en 0bce6d86e1946e6de5775f3e0cc43893ec62a526. Contiene la candidata 6578c37493dca5010dee88c01d83c44b46a0beef. Worktree de continuación derivado de C:/DEV/WMS_LARAVEL_PORTATIL/.git, rama codex/ubika-u11-continuacion-hilo1. GitHub main 997556d, Forge 86145444 acreditado en el expediente del quinto corte, producción /up HTTP 200. Consulta directa de Forge desde este entorno redirige al acceso. Principal 39d4212 preservado con seis cambios versionados y diez entradas sin seguimiento. CASA pendiente de cotejo.

El quinto corte recibido como base fue 0bce6d8. Su revisión e1b1afc, publicada durante el desarrollo, solo añadió documentación del ensayo de recuperación. El delta permanece separado para que Hilo 3 lo incorpore al corte que corresponda.

- **U11.1–U11.2.** Se conserva la validación de oleadas, custodia por cubeta y consolidación. El recorrido de falta y sustitución autorizada reutiliza los servicios de preparación y reservas.
- **U11.3.** La ocupación máxima de picking incluye el stock bloqueado. La prueba de una ubicación llena por cuarentena acredita cero tareas y cero movimientos. Las regresiones conservan recuperación de sesión PDA y confirmación idempotente.
- **U11.4.** Un pedido de 100 admite entradas de 60 y 45. Quedan 100 reservadas y 5 disponibles, con dos movimientos de entrada. El caso cubre dos lotes y dos movimientos que comparten lote y partida. Una segunda prueba expide dos palés de 10 en dos tandas. El segundo conserva sus diez series. Hay dos entradas y dos salidas, saldo final cero, sin duplicados al reintentar. Antes de emitir instrucción se exige packing operativo. Si quedan unidades por recibir, el comprobante conserva el pendiente sin generar un faltante físico.
- **U11.5–U11.6.** La carga debe confirmarse por completo antes de acreditar el proceso. Al expedir se vuelven a comprobar los pasos que dependen de packing, consolidación o manifiesto. El pedido conserva la versión asignada.
- **U11.7.** La vista de comprobación B2B/FBA usa la regla efectiva del destinatario para mostrar embalaje, peso, medidas y prefijo. La prueba revisa límites conformes y excedidos, y comprueba que la vista no registra una verificación. Quedan la lectura y aceptación de las etiquetas externas definitivas.

El recorrido de palés descubrió dos defectos previos. El validador del origen rechazaba la continuación de pedidos tras una expedición parcial. La disponibilidad fallaba al cotejar series porque el índice de colección se pasaba como codificación de texto. Ambos cambios están en el delta y se prueban mediante la segunda tanda que sale del almacén ficticio.

La regla central de Hilo 6 conserva Delivery 9.000 → 10.000, 9.000 → 9.700 con palés heterogéneos y 9.000 exactas en unidades o mixto. Cross-docking acredita palés completos con formato compatible. La matrícula debe poder atribuirse de forma inequívoca a la recepción. Los picos, las series sueltas y las matrículas de partidas con origen físico ambiguo quedan fuera del nuevo recorrido. Se mantiene la operación ordinaria por sus reglas.

Pruebas focales finales en SQLite 26/858 y en MySQL 51/1.171. Vite 88, JavaScript 44, Pint y diff conformes. La migración del vínculo conserva las filas anteriores y supera reversión y reaplicación en MySQL vacío. Una base con vínculos múltiples conserva el historial y rechaza revertir a la restricción de una entrada por línea. Para volver al código anterior con esos vínculos, se conserva el esquema y se pausa el circuito avanzado hasta recuperar una versión que pueda leerlos.

DEC-001/002/003. Recuperar la rama en un worktree y ejecutar los ensayos con cliente, nave y existencias ficticios. La integración pertenece a Hilo 3. Conservar perfil Hilo 6, circuitos habituales y avance formal 29/91.

Cierre. Suite Laravel SQLite 1.338 pruebas y 12.953 aserciones, una omisión prevista. MySQL aislado 8.4.13, cuatro carreras y 21 aserciones. Dos pedidos compitieron por 75 de una misma entrada de 100; solo se reservó la primera demanda y el saldo físico permaneció en 100. El laboratorio de este hilo quedó detenido.
