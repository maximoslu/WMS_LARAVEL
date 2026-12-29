# MASTER-2027 · Bloque 5 · Recorrido de picking individual

2026-12-29 13:59:07 +01:00 Madrid · Servidor_MONGE · Dirección, Administración y Almacén.

DEC-001. GitHub main cotejado en f35f1abe201901ac0ec000be0d0b41c073663183. Rama codex/master-2027-picking en WORKTREES/master-2027-picking. Los demás árboles quedan fuera de esta entrega.

DEC-002. Punto inicial. U11 ordena la cola por prioridad y próxima zona. Las oleadas conservan zona de inicio y cubeta. La preparación individual compone el plan por línea y reserva, lo que puede provocar retornos al mismo hueco al alternar artículos. Primera actuación concreta. Aplicar una agrupación por zona, calle y hueco después de la asignación vigente de reservas, conservando el orden de cada SKU y los pasos sin reserva. Comparar el orden, las visitas y los cambios de ámbito sobre la misma fixture. Guardar y publicar en la rama propia antes de la validación con el coordinador. Sin código modificado ni pruebas nuevas ejecutadas en este punto.

## Validación de la entrega

2026-12-29 14:09:50 +01:00 Madrid · Servidor_MONGE · codex/master-2027-picking.

Al asignar por primera vez un pedido individual sin proceso configurado, el plan puede reunir pasos con reserva por zona, calle y hueco registrados. La agrupación se calcula después de elegir reservas y mantiene el orden de cada SKU y los pasos sin reserva. Se aplica si reduce al menos uno de los indicadores y conserva o mejora los demás. Las instrucciones PDA presentan el código junto al nombre de la ubicación para cotejar la lectura.

| Medición sobre el mismo pedido ficticio | Secuencia original | Secuencia agrupada |
| --- | --- | --- |
| Orden | A-02, B-01, B-01, A-02, A-10, A-02 | A-02, A-02, A-02, A-10, B-01, B-01 |
| Pasos físicos | 6 | 6 |
| Huecos distintos | 3 | 3 |
| Visitas a huecos contando retornos | 5 | 3 |
| Cambios de zona | 2 | 1 |
| Cambios de calle registrada | 4 | 2 |
| Cambios de nave | 0 | 0 |

La comparación conserva 16 unidades reservadas, dos series, una matrícula y las mismas partidas y lotes. La variante FIFO conserva el orden cuando agrupar invertiría la rotación. La variante con una unidad sin reserva conserva su posición cuando el nuevo orden añadiría un cambio de zona. Las métricas se calculan con códigos de catálogo. Los metros y la productividad física requieren una medición en almacén.

Chrome ejecutó la asignación desde el formulario habitual a 1366 px y los seis pasos desde el terminal a 390 px. El primer recorrido detectó que un nombre de hueco ocultaba el código que la PDA debía validar. Tras aplicar el formato de ubicación existente, Chrome cotejó el código, recibió 422 al leer una serie ajena y completó los seis pasos. La tarea quedó cerrada, el comprobante incluyó 16 unidades y el libro conservó solo las dos entradas de la fixture. Evidencia bajo LAB/MASTER-2027-PICKING, incluida conciliacion-picking.json.

SQLite completó 14 de 15 casos y 729 aserciones. La omisión pendiente pertenece a PickingShortageCountsTest y su contrato aislado se omite cuando la tabla histórica existe. En la primera preparación de la fixture se omitió habilitar la caducidad del artículo y el servicio rechazó las tres entradas de prueba. Se habilitó el control en los datos ficticios y se repitió la suite. Vite compiló 100 módulos. Pint y revisión del diff conformes. La entrega carece de migraciones.

DEC-001. Cotejar main y Forge. DEC-002. Abrir la rama codex/master-2027-picking y revisar el delta con el coordinador. Primera acción exacta. Ejecutar GuidedPickingRouteTest y GuidedPickingTest en el MySQL aislado de la candidata integrada y comprobar la ruta desde el panel de preparación. La activación operativa sigue el perímetro vigente del piloto de picking.
