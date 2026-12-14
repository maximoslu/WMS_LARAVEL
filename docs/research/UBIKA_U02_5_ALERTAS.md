# U02.5 · Alertas y resolución

## Control 1 · Candidata en validación · 14/12/2026 · Almacén / TRABAJO

DEC-001. TRABAJO confirmado por C:/DEV/WMS_LARAVEL_PORTATIL y el remoto maximoslu/WMS_LARAVEL. Principal 39d4212 con cambios ajenos preservados, incluidos los seis de correo y pruebas. CASA no accesible. Worktree aislado C:/Users/jorge/.codex/worktrees/ubika-u02-5/WMS_LARAVEL, base 8d81eaf coincidente con GitHub main y Forge 85704814. Relevo de U02.4 9015ac0, control 7. El laboratorio de U02.5 usa dependencias copiadas y MySQL ficticio en localhost:33315.

Candidata 9d0e7e5 publicada en codex/ubika-u02-5. Hoy muestra el total de stock pendiente y enlaza el mismo filtro; reconocimiento y lectura no cierran eventos, los silencios vigentes se excluyen y las alertas resueltas se consultan por separado. Trazabilidad mantiene la resolución administrativa y muestra prioridad, estado, fechas y responsables registrados. Las incidencias de entrada enlazan el listado existente con ficha y edición autorizada. El centro de notificaciones sigue reflejando lectura. Suite general y medición MySQL en curso.

DEC-002. Avance formal 14/91, U02 4/5. Publicar controles y conservar la capacidad de relevo. Al 20 % preparar el relevo, al 10 % detener modificaciones adicionales y al 5 % entregar el informe. Si se interrumpe, conservar el trabajo en la rama publicada y mantener main fuera de la integración hasta acreditar los criterios. Los pendientes históricos de colas, alias Forge y exportadores SQL siguen separados.

### Prompt de continuidad

DEC-001. Identifica CASA (D:/dev/WMS_LARAVEL) o TRABAJO (C:/DEV/WMS_LARAVEL_PORTATIL), comprueba remoto, rama, cambios locales y commit. Lee AGENTS.md, memoria y los controles vigentes de U02.4 y U02.5. Haz fetch, coteja GitHub y Forge, y conserva cambios ajenos. Comprueba el laboratorio aislado antes de usarlo.

DEC-002. Continúa por el último control de U02.5, publica avances, actualiza ambos planes, memoria, registro y este informe. Reserva capacidad para el relevo y aplica 20/10/5 %. Verifica antes de contabilizar el cierre y deja un punto exacto de reanudación. Si queda incompleto, publícalo solo en desarrollo. No iniciar U03.1.

DEC-003. Indica modelo y razonamiento adecuados en el siguiente encargo.

## Control 2 · Rendimiento y laboratorio · 14/12/2026 · Almacén / TRABAJO

MySQL Community 8.4.13 en localhost:33315. Regresión de Alertas, Trazabilidad y Hoy: 25 pruebas y 231 aserciones. Se verificaron permisos, paginación, prioridad, empresa, resolución, reconocimiento, silencio vigente y vencido y el estado de lectura independiente.

Medición sintética con 12.000 eventos, 100 reglas, 25 clientes y 25 incidencias de entrada. Veinte repeticiones tras un calentamiento, sin red HTTP, renderizado ni navegador. Contador de stock: 900 pendientes, una consulta, p50 3,30 ms y p95 3,62 ms. Indicadores de Hoy: 8 consultas, p50 14,43 ms y p95 15,68 ms. Preparación del listado con 30 filas y 900 resultados totales: 11 consultas, p50 37,12 ms y p95 40,53 ms. Las relaciones de cliente, artículo y responsables se precargan por página. El filtro Pendientes de actuación omite la previsión de reglas. EXPLAIN del contador muestra recorrido completo de unas 12.040 filas estimadas; los índices existentes por cliente, prioridad y fecha son útiles para sus filtros, pero no cubren la condición global de resolución y silencio. Se mantiene el esquema dado el tiempo medido.

Objetivos propuestos, sujetos a validación con volumen real y acuerdo operativo: p95 de hasta 25 ms para el contador, 100 ms para los indicadores de Hoy y 150 ms para preparar la página del listado al volumen ensayado. No son garantías de latencia HTTP. No se repitió el benchmark del buscador. El script de la medición queda en C:/DEV/WMS_LARAVEL_PORTATIL/tmp/U025-benchmark.php.

Vite compiló 69 módulos. El laboratorio de revisión manual escucha en localhost:8025 con datos ficticios. Se solicitó comprobar escritorio y ventana estrecha, los enlaces de Hoy y los estados. Aplicar DEC-001, DEC-002 y DEC-003 del control 1.
