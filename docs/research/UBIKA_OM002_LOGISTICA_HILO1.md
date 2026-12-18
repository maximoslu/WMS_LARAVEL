# OM-002 · U11.4 · Cross-docking · Hilo 1

18/12/2026, Madrid · Administración · TRABAJO. Rama aislada `codex/ubika-om002-logistica-hilo1` desde `89d27e397efb36a5833372e511aa4af84d27d813`, árbol `438748b8f24b1b77fa8961a007789a399b3d3c5b`. La base de código y pruebas coincide con `506e002`. ORDEN OM-002 recuperada de `a9185e91`. Este expediente documenta el delta del Hilo 1.

## Reglas aplicadas

| Caso | Resultado |
| --- | --- |
| Series sueltas en dos recepciones de la misma partida | Se reservan por línea de recepción, con presencia actual en la partida y coincidencia con el movimiento. La PDA conserva una tarea por reserva. Packing proyecta una asignación física de unidades por línea y partida, con todos sus números de serie. El comprobante mantiene la separación de recepciones y reservas. |
| Pico sin matrícula | Se admite cuando el movimiento registra esa pieza, la capacidad y el hueco coinciden y toda la partida corresponde a ese único pico. |
| Pico con matrícula | El formulario de cross-docking admite matrícula en una línea de pico. Se exige una sola pieza del tamaño solicitado, que la entrada corresponda al pico completo y que el origen quede acreditado por la partida de una sola entrada o por todas las series de la matrícula. El albarán conserva hueco y cantidad comprobados. |
| Palé de partida compartida | Se admite una matrícula completa si sus series corresponden íntegramente al movimiento y a la misma línea de recepción. Se rechazan matrículas con series mezcladas, picos indistinguibles y palés anónimos de partidas compartidas. Las unidades fungibles de una misma partida siguen conciliándose por movimiento de entrada. |
| Rectificación e idempotencia | El servidor rechaza vincular un movimiento de entrada revertido aunque se reaplique su albarán. Los reintentos válidos de un vínculo o salida recuperan el resultado sin nuevos enlaces, reservas ni movimientos. |

La prueba de salida de 5 unidades desde dos recepciones de 3 y 3 deja un único movimiento de salida de −5, una serie en stock y dos consumos auditados, con 2 y 3 series y procedencias separadas. Un pico serializado de 3 sale por su hueco con la matrícula y sus series, mientras el otro pico queda en stock. El ensayo bloquea una modificación del hueco en el albarán antes de descontar mercancía. Los rechazos de origen ambiguo dejan las recepciones y el stock intactos, sin vínculos ni reservas para el pedido.

La implementación modifica `CrossDocking.php`, `GuidedDispatchPreparation.php` y la condición del campo de matrícula en `picking/processes.blade.php`. Pruebas en `CrossDockingReceiptsTest.php`. El esquema existente y la guarda de descensos por UUID se reutilizan.

## Validación y relevo

- SQLite y MySQL 8.4.13 propio en `127.0.0.1:33751/wms_om002_h1_foco`, **26 pruebas y 710 aserciones por motor**. Foco en cross-docking, picking, reposición PDA, carga tradicional y perfiles comerciales. Delivery 9.000 → 10.000, 9.000 → 9.700 y 9.000 exactas en los perfiles correspondientes. Se verifican respuestas 422, UUID, carga clásica, rechazos y navegación Laravel del formulario.
- Carrera MySQL **1 prueba / 6 aserciones** en el esquema separado `wms_om002_h1`. Dos pedidos compiten por 75 de una entrada de 100. Solo uno reserva 75, con 100 físicas. El arnés existente se ejecutó en una copia local que identifica el puerto y esquema de este laboratorio.
- Pint y diff conformes. La suite general corresponde a Hilo Maestro tras incorporar el delta. El formulario se verificó con la respuesta HTML de Laravel. La validación interactiva en Chrome queda pendiente porque esta sesión carecía de un medio para identificar y seleccionar el perfil autorizado.
- GitHub main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. Forge `86145444` según el cotejo del Hilo Maestro. Principal de TRABAJO `39d4212` con seis archivos versionados modificados y 3.865 sin seguimiento preservados. Estado local de CASA sin cotejo. Los registros y la base ficticia quedan en el laboratorio de TRABAJO.

**Conforme para laboratorio en el perímetro descrito.** Queda la aceptación física con Almacén y con etiquetas reales donde proceda. Los escenarios con origen de pico sin acreditar o matrícula de procedencia mezclada quedan bloqueados hasta segregar la mercancía y registrar origen inequívoco. Hilo Maestro debe incorporar el delta aislado y ejecutar los cruces conjuntos. Desde CASA, aplicar DEC-001 y recuperar la rama publicada en worktree propio.
