# MASTER-2027 · Bloque 5 · Recorrido de picking individual

2026-12-29 13:59:07 +01:00 Madrid · Servidor_MONGE · Dirección, Administración y Almacén.

DEC-001. GitHub main cotejado en f35f1abe201901ac0ec000be0d0b41c073663183. Rama codex/master-2027-picking en WORKTREES/master-2027-picking. Los demás árboles quedan fuera de esta entrega.

DEC-002. Punto inicial. U11 ordena la cola por prioridad y próxima zona. Las oleadas conservan zona de inicio y cubeta. La preparación individual compone el plan por línea y reserva, lo que puede provocar retornos al mismo hueco al alternar artículos. Primera actuación concreta. Aplicar una agrupación por zona, calle y hueco después de la asignación vigente de reservas, conservando el orden de cada SKU y los pasos sin reserva. Comparar el orden, las visitas y los cambios de ámbito sobre la misma fixture. Guardar y publicar en la rama propia antes de la validación con el coordinador. Sin código modificado ni pruebas nuevas ejecutadas en este punto.
