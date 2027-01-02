# INC-009 · Stock, Ubicaciones y Pedidos

DEC-001. 02/01/2027 · Dirección, Administración y Almacén · Servidor_MONGE. Base 5a28ce7c en main central, GitHub, Forge 87280378 y 18102. Clon histórico limpio y conservado. CASA y TRABAJO fuera de esta intervención. Rama codex/inc-009, worktree aislado.

DEC-002. Punto inicial. Diagnóstico productivo en lectura. Reparar la capa de Stock, distinguir salidas activas e históricas al retirar ubicaciones y conservar el desglose de picos por partida en Pedidos. Primera acción exacta: cotejar el bloqueo y las relaciones de origen, implementar por módulos y validar en datos ficticios antes de publicar.

## Candidata

- Stock usa una capa fija anclada al campo de referencia. El listado de resultados tiene desplazamiento propio y se cierra al cancelar, seleccionar o cambiar filtros.
- El listado y el Diseñador identifican la salida que bloquea la retirada, su ubicación y la acción para resolverla. La retirada vuelve a comprobar carga, tareas y reservas dentro de la transacción y conserva la mercancía en SIN UBICAR de la misma nave. El detalle de la salida histórica recupera el origen acreditado por el movimiento o la instantánea existente.
- Pedidos muestra cantidades reales por pico y trazabilidad por partida en alta, borrador, ficha y preparación, con los permisos del Portal. La migración agrega `peak_origin` a líneas de pedido para conservar el dato de origen disponible al registrar la solicitud. Los pedidos anteriores muestran las cantidades y partidas registradas.

Siguiente acción de relevo. Completar Chromium, Laravel y MySQL aislados y aplicar el protocolo de publicación y comprobación con el mismo árbol. El expediente de Dirección y la evidencia se conservan en `DOCUMENTATION/INC-009.md` y `LOGS/INC-009`.
