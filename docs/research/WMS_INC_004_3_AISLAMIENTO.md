# INC-004.3 · Aislamiento de ubicaciones por nave

30/12/2026 17:56:39 +01:00 Madrid · Dirección · Servidor_MONGE · P1.
DEC-001. Base d70dd14bb86433e0687be1fcf84646e1a66a5f34, INC-005 incluida, 18102 en misma revisión. Rama codex/inc-004-3 y worktree aislado. Diagnóstico de producción exclusivamente en lectura antes de editar código.
DEC-002. Punto inicial. Reproducir la incidencia sobre planos heredados, separar retirada, cambio de nomenclatura y publicación general, y cotejar naves por ID. Primera acción exacta: verificar la propiedad efectiva por ID en producción y contrastar el flujo de revisión de retirada. Después validar en MySQL aislado y Chromium, conciliar INC-005, publicar y verificar Forge.

## Diagnóstico autenticado en lectura

Nave 11, Almacén de pruebas. Plano publicado y borrador en v1 con prefijo heredado N23. Las calles 101 y 102 tienen IDs 519 y 520 y códigos N23-CALLE-1 y N23-CALLE-2. El mapa y el catálogo coinciden y ambas calles figuran sin saldo físico. Nave 23 es el ID 2, con códigos homónimos en IDs 452 y 453 distintos. Nave 38 es el ID 9, con catálogo propio y sin plano publicado. Forge base 87098271 en d70dd14b. El campo persistido directo de la tabla de naves no se expone en lectura web.

La retirada del diseñador aplicaba el borrador completo. Recalculaba el código de Calle 102 y trataba de tomar el N23 heredado. Se acotaba por ID la consulta que retira la ubicación física. La auditoría encontró un efecto cruzado adicional en tareas abiertas de expediciones compartidas, corregido con filtro de la nave operativa.

Se separaron retirada, revisión de prefijo y publicación. La retirada confirma los IDs del plano publicado y el destino SIN UBICAR de la misma nave. El cambio de prefijo toca solo los códigos automáticos acreditados en ese plano. El catálogo masivo y los reinicios rechazan selecciones ajenas. Se preservan las revisiones publicadas y los cambios de borrador independientes.

## DEC-002 · Candidata en validación

SQLite focal diseñador 15 casos y 398 aserciones. Catálogo, reinicio, compatibilidad de Entradas y PDA 60 casos y 760 aserciones. Chromium confirmó el binomio histórico, cancelación, retirada de Calle 101, conciliación de 20 unidades y delta cero en Nave 23 y Nave 38. Primera acción exacta: verificar MySQL focal, suite Laravel y diff, cotejar integración con INC-005, publicar solo si las pruebas pasan y comprobar Forge y 18102.

## Cierre técnico

GitHub main f65b0e41214d52c6e4418a8b68d85096e93fa42e y Forge 87131292 verificados. 18102 sincronizado, con salud, Diseñador, catálogo y alta de Entradas HTTP 200 y 729 unidades ficticias conciliadas. SQLite 1.597 aprobadas, MySQL 166 aprobadas, una omitida en cada motor, JavaScript 77, Vite 110, Pint y Chromium conformes. Producción contrastada en lectura. Pendiente la aceptación de Dirección al configurar PRU y confirmar Calle 101 en Almacén de pruebas.
