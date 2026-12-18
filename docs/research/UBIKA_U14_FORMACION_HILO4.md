# U14 · Formación, productividad y arranque guiado · Hilo 4

18/12/2026 · Administración · TRABAJO. Rama `codex/ubika-u14-formacion-hilo4` desde el tercer corte que publicó Hilo 3, `b8a2384f51a9dba3495f3a8f097be54cd4f66ef4`. Worktree de `C:/DEV/WMS_LARAVEL_PORTATIL`. GitHub main `5f85a0a` y Forge `85939083` coinciden en lectura. El checkout principal `39d4212` conserva cambios ajenos. El estado privado de CASA queda sin acceso.

U14.1 requiere objetivos opcionales de equipo y deduplicación, con calidad y correcciones por actividad. U14.2 requiere incidencias del turno y ayuda sujeta a permisos. U14.3 requiere configurar cliente, artículos, códigos, stock inicial, nave, dispositivos y flujo, con previsualización y errores por fila. U14.4 requiere guías por función y un almacén ficticio separado.

DEC-001. Cotejar equipo, origen, pendientes, remoto, HEAD y Forge antes de modificar. DEC-002. Registrar pruebas y estado recuperable en esta rama y el expediente compartido. DEC-003. Desarrollar U14 sobre el corte fijado y con escenario ficticio, empezando por alcance del cliente y modalidad efectiva. Hilos 2 y 6 reciben las preguntas sobre los comprobantes de productividad y el perfil logístico. Main y Forge se usan en lectura.

## 18/12/2026 07:41 Madrid · Primer control funcional U14 · Hilo 4

Administración / TRABAJO. Candidata aislada codex/ubika-u14-formacion-hilo4 desde b8a2384, control inicial d9d5d55 publicado. U14 añade tres áreas aisladas: formación con catálogo y progreso ficticios, asistente de CSV con errores por fila y supervisión con lectura de comprobantes. Foco SQLite 3/83, cinco prácticas de palés completadas, rechazo de vía unitaria ajena y cero escrituras en inventario. Verificaciones MySQL y suite general en curso. Vite 83 módulos. Forge 85939083 cotejado sobre main 5f85a0a. Principal y recursos ajenos preservados.

Continuación. DEC-001, cotejar origen CASA/TRABAJO, relevo, remoto, pendientes, HEAD y Forge. DEC-002, partir del último SHA propio y registrar las evidencias del laboratorio antes de publicar. DEC-003, conservar la separación entre prácticas y operaciones, y cotejar cierres de packing y permisos del perfil logístico en el siguiente cruce. Siguiente paso: verificar MySQL, suite general y recorrido Chrome propios.



## Candidata funcional de laboratorio

| Tarea | Aceptación acreditada | Límite |
| --- | --- | --- |
| U14.1 | Progreso por competencia, objetivos semanales optativos por actividad y reconocimientos basados en cierres verificados. El panel personal y el total de equipo muestran actividad, cierres verificados y correcciones por separado. Los reintentos cuentan una vez. | Sin comparaciones entre operarios ni objetivos de velocidad. |
| U14.2 | Supervisión por cliente y nave, incidencias del turno con instrucciones para recontar, aislar, custodiar o reanudar según la actividad. El operario consulta sus propios indicadores y sus tareas asignadas. | Lectura, con horario de referencia de Madrid 06:00, 14:00 y 22:00. Debe contrastarse con el horario de Almacén antes de cualquier piloto. |
| U14.3 | Asistente para seleccionar cliente y nave del laboratorio, configurar almacén ficticio, dispositivo, flujo y módulos, y previsualizar artículos, códigos, ubicaciones y saldo inicial con errores por fila. El guardado exige un ensayo válido y vigente. | La importación provisiona sólo el escenario de formación. |
| U14.4 | Guías breves para oficina, almacén, cliente y conductor. Prácticas de recepción, ubicación, picking, packing y expedición. Picking y packing distinguen palés y unidades. | Módulo de laboratorio desactivado por defecto y disponible únicamente en entornos local y testing. |

### Cómo repetir el recorrido

En un checkout y una base **exclusivos del laboratorio**, preparar usuarios ficticios de Administración y Almacén y asignar ambos al mismo cliente y nave. Habilitar `WMS_TRAINING_LAB_ENABLED=true` mediante el entorno del proceso. Ejecutar `php artisan migrate` sobre el esquema ficticio y `npm run build`. En el dashboard, abrir **Formación** y, como Administración, entrar en **Asistente**. Elegir palés, activar las cinco actividades y habilitar packing en el perfil nativo del cliente de prueba. Configurar ubicación y dispositivo de demostración e introducir el CSV siguiente. La fila 3 debe rechazarse. Eliminarla y volver a previsualizar para importar las 24 unidades de la fila 2.

```csv
referencia;codigo;ubicacion;unidades
LAB-PALET;LAB-MAT-01;LAB-A01;24
LAB-ERROR;LAB-MAT-02;LAB-A02;-5
```

Entrar como operario, abrir las cinco prácticas y provocar una corrección en recepción antes de acertar. Volver a Administración y abrir **Supervisión**. La captura usa una tarea de recepción ficticia cerrada con evidencia para la meta semanal y una incidencia de ubicación ficticia para la ayuda del turno. Las cinco prácticas escribieron en el registro de formación. La base del navegador conservó cero artículos de operación, partidas, movimientos, recepciones, trabajos de packing y albaranes de expedición.

1. [Previsualización del CSV y error por fila](evidencias/u14-hilo4/01-previsualizacion-csv.png)
2. [Itinerario de palés](evidencias/u14-hilo4/02-itinerario-pales.png)
3. [Corrección guiada de recepción](evidencias/u14-hilo4/03-correccion-guiada.png)
4. [Cinco prácticas completadas](evidencias/u14-hilo4/04-recorrido-completado.png)
5. [Supervisión, objetivo de calidad y ayuda de turno](evidencias/u14-hilo4/05-supervision-calidad.png)

### Validación y relevo

- Foco propio en SQLite y MySQL aislado: **3 pruebas y 83 aserciones por motor**. Incluye restricciones por rol, cliente y nave, modalidad, módulos, previsualización, reintentos, calidad y aislamiento de operaciones.
- Suite general Laravel en SQLite: **1.288 casos, 11.846 aserciones, 0 fallos y 1 omitido**, con la misma omisión que publicó Hilo 3 en el corte base. Vite generó **83 módulos**. Pint sobre PHP modificado y revisión del diff conformes.
- Para productividad se consultó a Hilo 2 y se fijaron los campos del corte publicado. Las tareas cuentan por identidad y actor acreditado en el evento de cierre. Packing se atribuye al actor que embaló, con entrega y reconciliación por su servicio existente. Queda por contrastar cualquier cambio posterior en esos comprobantes durante el cruce.
- Hilo 6 publicó `8b55c555e8cc27ccb3efa84dbe9497312c8ef6f9` con `ClientLogisticsProfile::resolve`. La candidata consulta los resolutores nativos de cliente, artículo y packing del corte `b8a2384`. El siguiente cruce debe cotejar `merchandise.mode` y capacidades con el DTO de Hilo 6. Una capacidad nula remite a los controles nativos.
- Trabajo propio compartido por la rama `codex/ubika-u14-formacion-hilo4`. La U10 previa está en `codex/ubika-u10-corte2-hilo4` en `1059bd7`. GitHub main `5f85a0a` coincide con Forge `85939083` en lectura. El checkout principal de TRABAJO conserva los cambios previos. Los pendientes privados de CASA siguen sin verificar.
- Siguiente acción para CASA o Hilo 3. Aplicar DEC-001, cotejar el SHA exacto publicado, GitHub y Forge, y conservar sus pendientes locales. Aplicar DEC-002, abrir un worktree y laboratorio propios y anotar resultados en el expediente. Aplicar DEC-003, contrastar U14 con el perfil del Hilo 6 y los comprobantes de productividad, usando una cuenta ficticia de palés y otra de unidades. La autorización del piloto sigue pendiente.
