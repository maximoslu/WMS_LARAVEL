# OM-008 · Cierre de laboratorio de Almacén · Hilo 5

18/12/2026 · Administración · TRABAJO. Rama `codex/ubika-om008-5-hilo5` sobre `f1d3fac3c6a86c4130220b5268c4765dc7fe8b3f`. Entre esta base documental y el árbol funcional `48efe560152032b3756beb21cf685746c2fe5555` cambian cuatro expedientes de continuidad. La orden y el cierre de OM-007 se cotejaron desde sus SHA publicados. La implantación desasistida queda cancelada. [Orden OM-008](https://github.com/maximoslu/WMS_LARAVEL/blob/754cbcf4d4fa6361f7e0180378664231812eb971/docs/research/ORDEN_DIRECCION_OM008.md) · [Cierre OM-007](https://github.com/maximoslu/WMS_LARAVEL/blob/8c38d809750933e4038cd4d0db2edd603308d982/docs/research/UBIKA_HILO_MAESTRO_OM007.md)

## Defecto corregido y cruce visual

En Chrome **Administración/Trabajo**, **Stock → Reubicar → DELTA → LAB-DELTA-1 → Mover partida completa** permitía elegir A-01-01, la ubicación de origen, y enviar el formulario. El servidor rechazó la orden con «La ubicacion destino debe ser distinta de la ubicacion actual». El total de movimientos se mantuvo hasta el traslado válido.

El commit funcional `19adacdcc08314663b863521933896c1bcd3ddab` oculta y deshabilita el origen en traslado completo y reparto, conserva ubicaciones con el mismo código en otra nave compatible y desactiva el envío mientras falte un destino. En el ensayo, cambiar a la partida de A-02-01 limpió ese destino si ya estaba elegido y rehabilitó A-01-01. Añadir una fila de reparto conservó el filtro. La validación del servidor sigue vigente. Hilo 1 y Hilo Maestro recibieron el aviso y el SHA. [Delta funcional](https://github.com/maximoslu/WMS_LARAVEL/commit/19adacdcc08314663b863521933896c1bcd3ddab)

En una última comprobación sobre ese mismo SHA, DELTA alternó «Reubicar partida completa» → «Repartir palets» → «Reubicar partida completa» y NIMBO alternó «Reubicar partida completa» → «Repartir unidades». El envío quedó deshabilitado sin destino. Durante la alternancia se conservaron saldos, reservas, matrículas y los 14 movimientos ya registrados.

| Recorrido | Evidencia |
|---|---|
| Stock y traslado | DELTA, nave Sur, partida #5, lote `LAB-DELTA-1`. Desde A-01-01 se eligió un hueco libre, A-03-01, y se trasladó la partida completa. Stock volvió a mostrar 120 físicas, 120 reservadas y 0 disponibles en A-03-01. [Reserva previa](evidencias/om008-almacen-hilo5/01-reserva-origen.jpg) · [Formulario](evidencias/om008-almacen-hilo5/02-traslado-partida-completa.jpg) · [Acuse](evidencias/om008-almacen-hilo5/03-acuse-traslado.jpg) |
| Plano y etiqueta | En el plano de Sur, el hueco A-03-01 mostró el SKU `U15-DELTA-01`, el mismo lote con 120 reservadas y la matrícula `WMS-9CD079BD8D71019F6422`. La etiqueta imprimible conservó Code 39, SKU, lote, cantidad y caducidad. [Plano](evidencias/om008-almacen-hilo5/04-destino-plano-y-reserva.jpg) · [Etiqueta](evidencias/om008-almacen-hilo5/05-etiqueta-misma-matricula.jpg) |
| PDA | En Norte, Excepciones mostró la tarea #2 con incidencia y dejó fuera la #3 de Sur. Al volver del detalle se conservó el filtro y se recuperó el foco de #2. En un marco local del mismo origen de 390 × 844, el ancho de contenido y el de desplazamiento fueron 390. [Incidencia](evidencias/om008-almacen-hilo5/06-pda-incidencia-norte.jpg) |

Se conserva la evidencia de OM-006 de buscador con teclado, navegación 3D, PDF de mercancía y cierre documental en PDA. OM-008 aporta la reubicación con reserva activa y la verificación de su interfaz corregida. Los recorridos fueron ficticios. [Aceptación anterior](UBIKA_OM006_ACEPTACION_ALMACEN_HILO5.md)

## Conciliación y pruebas

- **Antes y después.** DELTA conservó 480 unidades físicas, 120 reservadas y 360 disponibles. La partida #5 conservó su identidad, lote, matrícula, saldo de 120, reserva #2 de 120 y 0 disponibles. Coincidieron las huellas SHA-256 de las demás partidas, todas las reservas y sus eventos y todas las matrículas. El libro pasó de 13 a 14 movimientos por un único `TRANSFER`, origen A-01-01, destino A-03-01, misma nave y delta de unidades 0.
- **Casos límite.** Los focos cubrieron rechazo del mismo origen, destino repetido, naves incompatibles, reparto superior al saldo, reservas concurrentes e idempotencia. El foco de reservas conserva el caso de palé seriado dividido con reserva y series asociadas al nuevo destino. En el arnés de carrera MySQL, dos pedidos concurrentes obtuvieron una única reserva y el reintento concurrente conservó una única reserva y un único evento.
- **Validación.** SQLite y MySQL 8.4.13 pasaron **57 pruebas y 548 aserciones por motor**. Foco `StockRelocationTest`, `StockReservationTest`, `WarehouseVisualTest`, `PdaTerminalTest` y `MerchandiseLabelTest`. Vite 89 módulos, Pint de la regresión PHP, sintaxis del JavaScript del formulario y `git diff --check` conformes. La suite general corresponde al Hilo Maestro.
- **Reproducción.** Usar el worktree de esta rama. MySQL privado en `127.0.0.1:33815`, con esquemas separados `wms_u15_demo`, `wms_om008_hilo5_tests` y `wms_om008_hilo5_race`. Laravel local en 19515. Preparar la demo con `U15OperationalLabSeeder` y `U15OperationalReplaySeeder`. Las copias temporales del arnés de PDA de OM-006 y del arnés concurrente de reservas cambian sólo la pareja puerto/esquema de su protección para este laboratorio. Composer instaló desde el lock en el propio worktree con el acceso a red deshabilitado. Laravel y MySQL quedaron detenidos. Las copias y los JSON de conciliación están ignorados en el worktree.

## Acta breve para la próxima ventana conjunta

| Puerta | Responsable | Evidencia a registrar |
|---|---|---|
| Ámbito, turno y exclusividad | Jefatura de Almacén y Administración | Confirmar cliente, nave, operativa clásica, titular y suplente, comienzo y fin autorizados, punto de conciliación y canal de parada. Acreditar ausencia de trabajo incompatible y coordinación con IT de las escrituras relevantes. Mantener módulos optativos en su estado previo. |
| Antes | Administración y contralector de Almacén | Registrar último movimiento y conciliar stock por artículo, partida, lote y ubicación, reservas, matrículas, custodia, pedidos y tareas abiertas. Cotejar referencia de evidencia de Hilo 1. Identificar un pedido clásico de control y las excepciones pendientes. |
| Material y recorrido | Almacén, Sistemas e Instalaciones | Si se autoriza el ensayo físico, identificar lector, impresora, soporte, escala, plantilla, equipos, medidas, aforo y ruta recorrida. Registrar lectura, reimpresión controlada y cotejo de etiqueta en origen y destino. |
| Después | Operario, contralector y Administración | Verificar continuidad del pedido clásico y conciliar las variaciones con sus movimientos, reservas y documentos. Registrar la decisión, firma de control y hora, o la excepción, responsable y resultado de la parada. |
| Parada | Jefatura con Administración e IT | Suspender nuevas tareas del ámbito ante saldo sin explicación, incertidumbre física, acuse duplicado o lectura ambigua. Conservar reservas, trabajos y evidencias mientras se concilia. Una activación optativa futura requiere su propia reversión documentada por el circuito nativo. |

El acta queda sin firma ni certificación física. La ventana futura requiere confirmación efectiva de Almacén y coordinación con el Hilo Maestro. La homologación de PDA, impresoras, etiqueta física, cotas y rutas se vincula al piloto autorizado de cada ámbito. [Guion OM-006](UBIKA_OM006_ACEPTACION_ALMACEN_HILO5.md#acta-de-piloto-por-cliente-nave-y-perfil)

## Estado y relevo

- Worktree `C:/Users/jorge/.codex/worktrees/ubika-om008-5-hilo5/WMS_LARAVEL`, Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`, remoto `maximoslu/WMS_LARAVEL`. Principal TRABAJO `39d4212`, con seis cambios versionados y 3.865 archivos ajenos sin seguimiento preservados. CASA queda sin acceso.
- GitHub main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. Forge `86145444` **Desplegado** según el último cotejo acreditado en OM-007. La orden OM-008 reserva este turno a laboratorio y el Hilo 5 conserva el cotejo anterior. La candidata queda fuera de producción.
- Desde CASA, aplicar DEC-001 y DEC-002, cotejar el SHA publicado y recuperar la rama en un worktree exclusivo. El Hilo Maestro integra el delta y conserva la aceptación física, la exclusividad de Almacén y la real conciliación bajo la futura ventana autorizada. El recorrido sintético cierra el defecto de interfaz y los controles asignados de laboratorio.
