# MAXIMO WMS · Hilo Maestro · OM-001

## Punto de control inicial

18/12/2026 17:10 Madrid · Administración · TRABAJO. Hilo Maestro `codex/ubika-om001-corte6-hilo-maestro`. Equipo identificado por `C:/DEV/WMS_LARAVEL_PORTATIL` y origin `maximoslu/WMS_LARAVEL`. Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. Checkout principal `main` en `39d4212`, 144 commits por detrás de GitHub, seis cambios versionados y 3.865 archivos ajenos sin seguimiento. CASA no es accesible. Worktree del sexto corte `C:/Users/jorge/.codex/worktrees/ubika-om001-corte6-hilo-maestro/WMS_LARAVEL`. Se preservaron el principal y los worktrees de los demás hilos.

El quinto corte publicado `6335b3f21c4d6239acb10f08eab0e39e9f7167bf` ya contiene las cinco entregas de la orden. `e1b1afc` es un antecesor. Se verificaron las puntas remotas, la ascendencia y los árboles. El parche móvil de producción tiene el mismo cambio en `8b60907` y no se reaplicó. GitHub main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6` coincide con Forge `86145444` **Deployed** observado en lectura. El aviso de comando personalizado sigue visible. [Historial de Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments)

## Registro de coordinación

Los cinco encargos paralelos parten del mismo SHA publicado `6335b3f21c4d6239acb10f08eab0e39e9f7167bf`. Cada hilo usa worktree, rama, base MySQL y puertos propios. Hilo 7 permanece reservado para mantenimiento. Las decisiones de integración quedan en Hilo Maestro.

| Hilo | UUID | Turno OM-001 | Cobertura | Entrega ya integrada | Rama nueva y puerto MySQL | Estado |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | 01a279ae-34f1-7ff1-9d9d-961c93e7029d | 01a289e9-f9bf-74d0-9673-3297e6741a78 | Continuidad U11, cross-docking y expedición | `a7dbc99ac77efcda673b4a3c4ad45820feaaa26e` | `codex/ubika-om001-logistica-hilo1` / 33741 | En curso |
| 2 | 01a27a8e-02d8-7902-b64b-a3f990ba415b | 01a289e9-faee-7d62-9780-41601d21f870 | Facturación, retención y conciliación | `a856d3db1553f16d02214908cc2294da2e9bfef8` | `codex/ubika-om001-economia-hilo2` / 33742 | En curso |
| 4 | 01a27aa1-199d-7503-a501-6f4e53335d9d | 01a289e9-fc1d-7663-b517-c5820b396ea6 | Migraciones, concurrencia, permisos y recuperación | `d18010606d6dac11a40c076407945d1a902c66c2` | `codex/ubika-om001-tecnica-hilo4` / 33744 | En curso |
| 5 | 01a28335-0ef5-7110-9efb-dc8bf9a6ceca | 01a289e9-f711-7cf1-86b3-52570222c8f6 | Cruces NIMBO y piloto físico | `7fa7ad7b29914dfef42dbd6a36b5e4486a29075a` | `codex/ubika-om001-operativa-hilo5` / 33745 | En curso |
| 6 | 01a28335-83c4-7a70-969c-37bc5648b823 | 01a289e9-f885-7c20-84bd-ebedd56de794 | Siete perfiles, Administración, portal y matriz U15.5 | `7a6250d2b603e3c4f246b2dc4bf6b2a1db5f9c25` | `codex/ubika-om001-clientes-hilo6` / 33746 | En curso |

## Evidencia reutilizada y avance

El quinto corte registra 1.343 casos SQLite y 13.057 aserciones, una omisión prevista, foco MySQL 117/1.685 y recorrido NIMBO 1/43. Cross-docking exacto 3+3, Vite 89, Pint de 43 archivos del delta y ciclo histórico 90 → 128 → 90 → 128. No se repiten matrices completas de cada propietario. [Expediente previo](UBIKA_CORTE5_PUBLICACION.md)

El [maestro de las 91 tareas](../../MAXIMO_WMS_Plan_Ubika_2026-12-12.md) acredita 29 cerradas formalmente (31,87 %), 45 validadas en laboratorio (49,45 %), 16 parciales (17,58 %) y 1 pendiente (1,10 %). La integración de 90 (98,90 %) es independiente e incluye los tramos parciales.

## Condiciones de publicación

El [expediente U00 y procedimiento de recuperación](UBIKA_CORTE5_PUBLICACION.md#propuesta-de-fin-de-semana--u00-y-promoción) conserva la última restauración real del 11/12/2026 y el procedimiento. La ventana propuesta para el sábado 19/12 de 20:30 a 22:00 Madrid está pendiente de autorización, con pausa máxima propuesta de cinco minutos. Quedan operador autorizado y permisos temporales, validación de cuota y permisos en el destino cifrado corporativo, custodia privada de la clave, recinto aislado autorizado y autorización expresa de Dirección tras acreditar una restauración real actualizada. La candidatura avanza en laboratorio. El respaldo real y producción están bloqueados.

## Relevo DEC-001, DEC-002 y DEC-003

En CASA, identificar `D:/dev/WMS_LARAVEL` y su origin, conservar cambios ajenos y cotejar GitHub y Forge. Recuperar la punta exacta de `codex/ubika-om001-corte6-hilo-maestro` en worktree independiente y consultar los cinco resultados por UUID y turno. En TRABAJO, continuar desde el worktree de Hilo Maestro. Antes de decidir un cruce, comparar ancestros y diffs; sólo se promueven cambios pendientes y validados. Preservar todos los flujos tradicionales, banderas desactivadas por defecto y excepción TI-AUTOMOTIVE. Mantener el estado de cada hilo, evidencia, pruebas y próxima acción en este expediente, sesión, memoria y resumen compartidos. Sin promoción a main ni intervención real en producción.

## Control de recuperación en curso

Hilo Maestro revisó la reversión de cross-docking. La versión de partida protege las líneas con múltiples recepciones, pero todavía puede perder la clave idempotente de una sola recepción vinculada. El cambio del sexto corte debe bloquear también la retirada de un UUID operativo. Reutiliza el laboratorio del Hilo Maestro con MySQL en loopback 33710 y esquema de retorno `wms_om001_recovery`. Validar el código productivo `997556d` sobre el esquema 128 sin ejecutar `down` sobre datos. Vite 89 y JavaScript 44/44 ya conformes en el nuevo worktree.

### Pruebas de recuperación y seguimiento

La prueba nueva reprodujo en SQLite la pérdida de un UUID cuando sólo había una recepción vinculada. La guarda pasa en SQLite y MySQL, con 5 casos y 105 aserciones por motor en el foco de cross-docking. El frente de aplicación de la migración y el resto de rutas quedan iguales. El código productivo exacto 997556d pasó los siete perfiles clásicos sobre la base de esquema 128 sin revertir migraciones (7 casos y 186 aserciones). La comprobación de rutas avanzadas pertenece a la candidata actual: la versión productiva no incluye la ruta de facturación del portal.

Los cuatro hilos siguientes respondieron inicialmente que esperaban confirmación directa. Se cotejó el texto de Dirección y se remitió una aclaración del mismo alcance. Hilo 4 continuó su turno técnico original.

- Hilo 1, turno de aclaración `01a289ee-f7f1-7590-a15f-d10d4fdb6d17` tras `01a289e9-f9bf-74d0-9673-3297e6741a78`.
- Hilo 2, turno de aclaración `01a289ee-f922-74f2-9ab6-e12065566b2b` tras `01a289e9-faee-7d62-9780-41601d21f870`.
- Hilo 5, turno de aclaración `01a289ee-fa71-74f1-9c48-297bb7ef709c` tras `01a289e9-f711-7cf1-86b3-52570222c8f6`.
- Hilo 6, turno de aclaración `01a289ee-f6a7-7802-b949-801f1cf27bd9` tras `01a289e9-f885-7c20-84bd-ebedd56de794`.

## Preparación de la ventana U00 y promoción

| Confirmación pendiente | Responsable | Evidencia para dar paso |
| --- | --- | --- |
| Ventana y pausa | Dirección y encargado de Almacén | Autorización de la franja propuesta 19/12 20:30–22:00 Madrid y cierre operativo confirmado. Propósito de la ventana: copiar y restaurar, con pausa máxima propuesta de cinco minutos. |
| Acceso temporal | Administración e IT | Operador nominal y suplente, proceso aprobado, permiso limitado al WMS y caducidad/revocación registradas. Acceso de lectura para el dump y los archivos; cualquier pausa la ejecuta el responsable autorizado por separado. |
| Destino | Administración de Google Drive corporativo | Carpeta privada sin acceso público, permisos efectivos de operador y de restaurador y espacio confirmado según tamaño cifrado actual y retención 14/8/6. Custodiar fuera del VPS únicamente el paquete cifrado. |
| Clave | Jorge y suplente autorizado | Prueba privada de recuperación en segundo dispositivo con una muestra ficticia cifrada al destinatario aprobado. Registrar resultado y, si corresponde, huella pública. |
| Restauración aislada | IT y Administración | Recinto aprobado, disco cifrado, base nueva, red saliente bloqueada, sin correo, colas ni integraciones de producción. Confirmar espacio de expansión y eliminación segura de temporales al finalizar. |
| Cierre y segunda ventana | Administración y Dirección | Identificador, SHA, hashes, tamaños, cobertura de BD y documentos, conciliación agregada, reapertura y tiempos reales. Autorizar la promoción posteriormente y por separado. |

Antes de la pausa, comprobar espacio, writers, trabajos en vuelo y procedimiento de reapertura. Si la captura coherente no queda dentro del límite autorizado, abortar, reabrir y registrar el resultado. La transferencia, restauración y verificación forman parte de la ventana, no del tiempo de pausa. El 11/12 se midieron 70 s de pausa y 7 s de importación SQL para la muestra disponible. No permiten estimar la duración real de la próxima captura, transferencia o restauración. [Procedimiento U00, copia de referencia y recuperación](UBIKA_CORTE5_PUBLICACION.md#propuesta-de-fin-de-semana--u00-y-promoción)

La autorización para publicar un SHA es separada de la habilitación por cliente y nave. Primero se promueve con los flujos tradicionales y los controles nativos. Los módulos que alteran la operación se activan sólo tras aceptación del ámbito y conciliación previa. Ante una regresión, la recuperación preferente es volver al código anterior conservando el esquema aditivo y reconciliar la operación afectada. Si el ámbito nuevo llegó a operar, suspenderlo antes de volver al código anterior. La reversión de esquema exige comprobar referencias PACKING, vínculos múltiples y UUID operativos. La restauración integral necesita su propia autorización y revisión de las operaciones posteriores a la copia. La advertencia de comando personalizado en Forge continúa visible y se cita el [diagnóstico previo de solo lectura](UBIKA_CORTE4_PUBLICACION_SEGURA.md).

## Sexto corte técnico validado

Resultados directos de Hilo Maestro sobre el delta de reversión `f2dcaf02ebdbf7a51ab99aeda2f3132e4624c1f5`. Laravel SQLite 1.344 casos y 13.061 aserciones, sin fallos y con la omisión heredada del productor simulado de faltantes. Foco MySQL 123 casos y 1.963 aserciones para perfiles, permisos, recepción PDA y ubicación, Stock, cross-docking, picking, packing, expedición, devoluciones, facturación, formación y portal. JavaScript 44, Vite 89, Pint de los dos PHP nuevos o modificados y revisión de diff conformes.

El ensayo MySQL 90 → 128 → 90 → 128 preservó los registros de once tablas históricas, con siete perfiles, 959 unidades físicas, 77 reservadas y cero movimientos. Las 38 migraciones respecto de main ya existían en el quinto corte. OM-001 refuerza el descenso de una sin añadir migraciones. Desde el código productivo exacto se acreditó el circuito clásico sobre 128, conservando el esquema. Las pruebas de migración se hicieron sólo con datos ficticios. [Inventario](UBIKA_CORTE5_MIGRACIONES.md)

Evidencia independiente integrada de Hilo 4 `7820863896399c9fa7019d1222d068edca340deb`. Reporta 25/447 por motor, protección de varios vínculos y de PACKING cuando hay tarifa u operación y conservación de evidencia privada en traslado sintético. Se conserva la separación entre reversión de código, reversión de migraciones y restauración integral. [Informe técnico](UBIKA_OM001_TECNICA_HILO4.md)
