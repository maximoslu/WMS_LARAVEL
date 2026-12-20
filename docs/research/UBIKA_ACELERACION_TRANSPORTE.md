# Aceleración · Almacén y Transporte

## 20/12/2026 12:53 Madrid · Control inicial

Administración / TRABAJO. Worktree `C:/Users/jorge/.codex/worktrees/ubika-aceleracion-transporte/WMS_LARAVEL`, rama `codex/ubika-aceleracion-transporte` desde `0592a1f4ba69675b5a232d53d9b3c42237dd6bf4`. Comprobadas las referencias de GitHub `main` en `3947f5f9af1fa2987ab704124aa622ecd39179d4` y la base de Transporte. Forge `86292287` según el último relevo, sin consulta de producción en este encargo. El principal `39d4212` conserva cambios ajenos. CASA queda sin verificar.

La cola de Transporte lista preparados sin vehículo. Para ver un albarán expedido hay que conocer de antemano su manifiesto o cambiar a Salidas. Una recogida clásica queda fuera de ambas listas, y las expediciones de varias tandas pueden estar repartidas. El cambio previsto es recuperar por código de pedido o salida y por cliente/nave, conservar las transiciones nativas y dar acceso al albarán y al DECA vinculado cuando correspondan. Una salida clásica requiere origen acreditado en su movimiento de salida. DECA independiente o de procedencia incierta queda en su circuito.

Archivo de este control, este expediente. Código y pruebas pendientes. Puertos 33837 MySQL y 19537 HTTP disponibles al comprobar. Verificado PHP 8.4.29 y lock Composer idéntico al de un laboratorio anterior. Falta preparar dependencias aisladas y acreditar el caso en dos motores, Chrome y la suite general.

### Relevo autónomo

DEC-001. Identifica TRABAJO desde el Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`, comprueba cambios de los demás hilos, remoto, puntero publicado y conserva el principal. CASA usa `D:/dev/WMS_LARAVEL`.

DEC-002. Lee este último control y actualiza expediente con avance, validaciones y bloqueos en la misma rama. Recupera `codex/ubika-aceleracion-transporte`. Verifica primero el caso de varias salidas de un pedido y de recogida clásica con origen trazado.

DEC-003. Usa sólo laboratorio con datos ficticios. El maestro conserva la integración y cualquier decisión de producción.

## 20/12/2026 13:01 Madrid · Foco de la candidata

Expediciones permite buscar por código de salida o pedido en el par cliente/nave seleccionado. Muestra las tandas por separado, identifica la modalidad y conserva el progreso acreditado del manifiesto. Una recogida clásica se muestra como expedida si el libro acredita la nave de origen de toda su salida vigente. Un origen ausente o mezclado queda fuera. La búsqueda excluye los movimientos revertidos de la comprobación de origen.

El albarán y el DECA se sirven con control de cliente y nave mediante los generadores nativos. El documento DECA requiere Administración y la relación ya persistida en el albarán. La búsqueda y las descargas conservan saldos, reservas y movimientos. El flujo y el historial de asignación, carga y entrega son los existentes.

Código en controlador de manifiestos, consulta de Transporte, tres cambios de presentación en Expediciones más una vista de enlaces, bloque de rutas de Expediciones y pruebas de manifiestos. Sin migraciones. SQLite y MySQL aislado 8.4.13, 57 pruebas y 907 aserciones por motor. Vite 89, Pint y diff conformes. La prueba comprobó las etapas, recogida clásica, origen mixto y rectificado, PDFs, alcance y un único descuento. Pendientes suite general y capturas Chrome reales en 19537.

Primera acción de retomada, terminar la comprobación Chrome del código `SOL-000001` en la demostración y cotejar la suite SQLite general. Integrar exclusivamente esta rama tras confirmar esos resultados.

## 20/12/2026 13:06 Madrid · Chrome y comprobación del vínculo DECA

La comprobación del documento exige que su instantánea inmutable identifique el mismo cliente, el mismo código de salida y emisión desde el circuito de albarán. La nave se verifica mediante el manifiesto o los movimientos de salida vigentes. Si falta evidencia, Transporte informa «Vínculo DECA sin acreditar». La descarga DECA devuelve 404, el albarán conserva sus datos con el QR incoherente omitido y la FK permanece intacta. Las rutas clásicas y el DECA independiente conservan su circuito.

La prueba final de manifiestos pasó 8 casos y 241 aserciones tanto en SQLite como en MySQL 8.4.13. Comprueba también PDF válido, documento incoherente y conservación del libro. La emisión y lectura de DECA fuera de Transporte conservan los resultados del foco de 57 casos, más las aserciones finales específicas del vínculo.

Chrome 159 a 1.440 × 1.030 y 390 × 844. La búsqueda por teclado de `SOL-000001` recuperó `SAL-000001` expedido con 20 unidades y recogida por el cliente, y `SAL-000002` preparado con 10. El PDF de la primera salida respondió HTTP 200 y cabecera PDF válida. La segunda mostró disponibilidad tras expedir. El móvil mide 390 px de contenido y el título queda a 144 px, por debajo del encabezado que termina a 128 px. Los datos son ficticios.

- [Captura de escritorio](evidencias/aceleracion-transporte/buscador-escritorio.jpg).
- [Captura móvil](evidencias/aceleracion-transporte/buscador-movil.jpg).

Vite 89, Pint y diff conformes. Suite general SQLite, 1.396 casos y 14.057 aserciones, con una omisión heredada. La suite empezó antes de incorporar la comprobación específica del vínculo DECA. La regresión final del vínculo y los manifiestos pasó por separado en SQLite y MySQL. Candidata limitada a laboratorio y a localización de los documentos con origen trazado. Los albaranes históricos que carecen de evidencia de su nave siguen disponibles por su circuito clásico.

## 20/12/2026 13:08 Madrid · Siete resoluciones y cierre

Se repitió la navegación con teclado en las siete resoluciones. En todas se alcanzaron Buscar, Limpiar, la región de resultados, la salida, el pedido y el albarán PDF. A 768 × 1.024 el primer ajuste dejaba 34 px del título bajo la cabecera. La hoja propia de Expediciones dejó 14 px entre la cabecera y el título. No se repitieron escrituras de negocio para estas comprobaciones.

| Resolución | Ancho útil y contenido (px) | Borde de cabecera y comienzo de título (px) |
|---|---:|---:|
| 1.920 × 1.080 | 1.905 / 1.905 | 67 / 144 |
| 1.536 × 864 | 1.521 / 1.521 | 67 / 144 |
| 1.440 × 900 | 1.425 / 1.425 | 67 / 144 |
| 1.366 × 768 | 1.351 / 1.351 | 67 / 144 |
| 1.024 × 768 | 1.009 / 1.009 | 67 / 144 |
| 768 × 1.024 | 768 / 768 | 178 / 192 |
| 390 × 844 | 390 / 390 | 128 / 144 |

Lab propio MySQL 33837, Laravel 19537 y Chrome detenidos. El esquema ficticio y el perfil Chrome aislado quedan en el almacenamiento privado ignorado del worktree. El checkout principal y los recursos de otros hilos quedan preservados. Siguiente acción para CASA o TRABAJO, leer el expediente y cotejar la rama `codex/ubika-aceleracion-transporte` en la candidata conjunta antes de repetir los focos de integración. El maestro conserva esa integración. Quedan aceptación física y homologación externa si se abre esa fase.
