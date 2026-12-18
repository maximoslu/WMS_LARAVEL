# MAXIMO WMS · Hilo Maestro · OM-001

## Punto de control inicial

18/12/2026 17:10 Madrid · Administración · TRABAJO. Hilo Maestro `codex/ubika-om001-corte6-hilo-maestro`. Equipo identificado por `C:/DEV/WMS_LARAVEL_PORTATIL` y origin `maximoslu/WMS_LARAVEL`. Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. Checkout principal `main` en `39d4212`, 144 commits por detrás de GitHub, seis cambios versionados y 3.865 archivos ajenos sin seguimiento. CASA no es accesible. Worktree del sexto corte `C:/Users/jorge/.codex/worktrees/ubika-om001-corte6-hilo-maestro/WMS_LARAVEL`. Se preservaron el principal y los worktrees de los demás hilos.

El quinto corte publicado `6335b3f21c4d6239acb10f08eab0e39e9f7167bf` ya contiene las cinco entregas de la orden. `e1b1afc` es un antecesor. Se verificaron las puntas remotas, la ascendencia y los árboles. El parche móvil de producción tiene el mismo cambio en `8b60907` y no se reaplicó. GitHub main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6` coincide con Forge `86145444` **Deployed** observado en lectura. El aviso de comando personalizado sigue visible. [Historial de Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments)

## Registro de coordinación

Los cinco encargos paralelos parten del mismo SHA publicado `6335b3f21c4d6239acb10f08eab0e39e9f7167bf`. Cada hilo usa worktree, rama, base MySQL y puertos propios. Hilo 7 permanece reservado para mantenimiento. Las decisiones de integración quedan en Hilo Maestro.

| Hilo | UUID | Turno OM-001 | Cobertura | Entrega ya integrada | Rama nueva y puerto MySQL | Estado inicial |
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

## Cierre OM-001 · sexto corte

**Decisión.** Candidata conforme en laboratorio para revisión de Dirección. **NO-GO de producción** hasta acreditar respaldo U00 actualizado y restauración aislada, confirmar la ventana y autorizar expresamente la intervención. El piloto y la ampliación por clientes siguen sujetos a mediciones, equipos y firma de Almacén. GitHub main conserva `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6` y Forge muestra `86145444` en estado Deployed. [Forge en lectura](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86145444)

El SHA conjunto que reunió código y las cinco evidencias es `506e002f2bb157033475b0cfb9a1c856ba8950ae`. El cierre publicado en esta rama añade el acta de validación y continuidad. El único cambio de aplicación de OM-001 es la guarda que conserva el UUID idempotente al revertir cross-docking. Los deltas de los cinco ejecutores son documentación y, en Hilo 6, dos capturas de laboratorio. No se repitió la suite global tras incorporarlos porque el código y los tests ya validados permanecen iguales.

| Hilo | Turno que produjo la entrega | SHA del expediente integrado | Resultado y aceptación pendiente |
| --- | --- | --- | --- |
| 1 | `01a289ee-f7f1-7590-a15f-d10d4fdb6d17` | `d4167a76ed3086a5520c74f0f9d58e35c7e46e3b` | 9/185 por motor. 3+3, entradas por lote, dos salidas con matrícula y series y reposición idempotente. Quedan aceptación física, picos, series sueltas y origen ambiguo, y etiquetas definitivas. [Logística](UBIKA_OM001_LOGISTICA_HILO1.md) |
| 2 | `01a289ee-f922-74f2-9ab6-e12065566b2b` | `f335821ac7056f59df78842e3410ce24f0a5e955` | 6/177 por motor y NIMBO MySQL 1/43. PACKING con tarifa y entrega, manipulación revisada y Atlas 34/30/139,49 €. Quedan contrato de custodia/manipulación y acreditación del emisor, formato, costes y fuentes. [Economía](UBIKA_OM001_ECONOMIA_HILO2.md) |
| 4 | `01a289e9-fc1d-7663-b517-c5820b396ea6` | `7820863896399c9fa7019d1222d068edca340deb` | 25/447 por motor, protección de vínculos múltiples, PACKING referenciado y recuperación sintética con integridad. Queda recuperación real U00 y portabilidad integral. [Técnica](UBIKA_OM001_TECNICA_HILO4.md) |
| 5 | `01a289ee-fa71-74f1-9c48-297bb7ef709c` | `e69c640d1e50ecefe018e0b46c9ca6490c111983` | 20/346 por motor y NIMBO MySQL 1/43. Chrome coteja plano 2D/3D y Stock; simulador conserva seis tablas sin cambios. Checklist con lectores, etiquetas, impresoras, medidas y responsables. Quedan piloto y jornadas reales U13.6. [Operativa](UBIKA_OM001_OPERATIVA_HILO5.md) |
| 6 | `01a289ee-f6a7-7802-b949-801f1cf27bd9` | `e92b1e8978c9f1d505f8991b5e03f0408c9c18af` | 143/1.497 por motor, más 4/26 SQLite. Siete perfiles, alta/edición, Delivery, portal y matriz U15.5 completada. Quedan homologación y aceptación real. [Clientes y capturas](UBIKA_OM001_CLIENTES_HILO6.md) |

NIMBO conserva 141 físicas, 10 reservadas y 117 disponibles. Las recepciones de devolución de 4 y 2 quedan fuera del cargo automático y mantienen su trazabilidad y retención física. La tarifa ficticia de manipulación se verificó sólo con un cargo tras el reintento. Los únicos hechos automáticos de recepción y expedición en el caso son 162 y 24. Delivery mantiene 9.000→10.000, 9.000→9.700 y 9.000 exactas en los perfiles que lo admiten. La selección insuficiente obtiene HTTP 422 sin reserva ni autorización. El albarán conserva auditoría y un único descuento al expedir. El alta tradicional probada en Chrome conserva «Operativa actual» y reservas desactivadas.

**Avance vigente.** 29/91 cerradas formalmente (31,87 %), 46/91 validadas en laboratorio (50,55 %), 15/91 parciales (16,48 %) y 1/91 pendiente (1,10 %). **90/91 integradas (98,90 %)**, incluidos 15 tramos parciales. Avanza U15.5 al completarse el entregable matriz para el corte, que deja identificadas las validaciones externas. U15.4 sigue pendiente de ejecución física y autorización, con checklist preparado. U15.1 y U15.3 conservan pendientes de aceptación aplicable. [Maestro canónico](../../MAXIMO_WMS_Plan_Ubika_2026-12-12.md#control-vigente--18122026--sexto-corte-om-001-en-laboratorio)

**Próxima acción y responsables.** Administración e IT acreditan permisos, recinto y destino corporativo. Jorge verifica la custodia en privado y decide con Almacén la ventana U00. Tras restaurar y conciliar una copia real, Dirección fija por separado el SHA y ventana de promoción. Almacén y Administración conservan las hojas del piloto y la decisión contractual sobre manipulación de retornos. En CASA, verificar carpeta, origin y pendientes, fijar la punta publicada y recuperar en worktree nuevo sin mover el checkout principal. En TRABAJO, el checkout principal conserva las seis modificaciones y 3.865 archivos ajenos sin seguimiento. La rama conjunta se recupera íntegramente desde GitHub. Esquemas, dependencias y registros sintéticos quedan locales. Trabajo exclusivo de CASA sin cotejo.

### Matriz de las 91 tareas en el corte

Transcripción de las 91 filas verificadas del maestro canónico en esta misma rama. La integración es un indicador independiente del estado.

| Tarea | Estado | Integrada en la candidata |
|---|---|---|
| U00.1 | Cerrada formalmente | Sí |
| U00.2 | Cerrada formalmente | Sí |
| U00.3 | Cerrada formalmente | Sí |
| U00.4 | Cerrada formalmente | Sí |
| U00.5 | Cerrada formalmente | Sí |
| U01.1 | Cerrada formalmente | Sí |
| U01.2 | Cerrada formalmente | Sí |
| U01.3 | Cerrada formalmente | Sí |
| U01.4 | Cerrada formalmente | Sí |
| U01.5 | Cerrada formalmente | Sí |
| U02.1 | Cerrada formalmente | Sí |
| U02.2 | Cerrada formalmente | Sí |
| U02.3 | Cerrada formalmente | Sí |
| U02.4 | Cerrada formalmente | Sí |
| U02.5 | Parcialmente construida | Sí, tramo parcial |
| U03.1 | Cerrada formalmente | Sí |
| U03.2 | Cerrada formalmente | Sí |
| U03.3 | Cerrada formalmente | Sí |
| U03.4 | Cerrada formalmente | Sí |
| U03.5 | Cerrada formalmente | Sí |
| U03.6 | Cerrada formalmente | Sí |
| U04.1 | Cerrada formalmente | Sí |
| U04.2 | Cerrada formalmente | Sí |
| U04.3 | Cerrada formalmente | Sí |
| U04.4 | Cerrada formalmente | Sí |
| U04.5 | Cerrada formalmente | Sí |
| U04.6 | Cerrada formalmente | Sí |
| U05.1 | Cerrada formalmente | Sí |
| U05.2 | Cerrada formalmente | Sí |
| U05.3 | Cerrada formalmente | Sí |
| U05.4 | Construida y validada en laboratorio | Sí |
| U05.5 | Construida y validada en laboratorio | Sí |
| U06.1 | Construida y validada en laboratorio | Sí |
| U06.2 | Construida y validada en laboratorio | Sí |
| U06.3 | Construida y validada en laboratorio | Sí |
| U06.4 | Construida y validada en laboratorio | Sí |
| U06.5 | Parcialmente construida | Sí, tramo parcial |
| U06.6 | Construida y validada en laboratorio | Sí |
| U06.7 | Parcialmente construida | Sí, tramo parcial |
| U07.1 | Construida y validada en laboratorio | Sí |
| U07.2 | Construida y validada en laboratorio | Sí |
| U07.3 | Construida y validada en laboratorio | Sí |
| U07.4 | Construida y validada en laboratorio | Sí |
| U07.5 | Construida y validada en laboratorio | Sí |
| U07.6 | Construida y validada en laboratorio | Sí |
| U08.1 | Construida y validada en laboratorio | Sí |
| U08.2 | Construida y validada en laboratorio | Sí |
| U08.3 | Construida y validada en laboratorio | Sí |
| U08.4 | Construida y validada en laboratorio | Sí |
| U08.5 | Construida y validada en laboratorio | Sí |
| U08.6 | Construida y validada en laboratorio | Sí |
| U09.1 | Construida y validada en laboratorio | Sí |
| U09.2 | Construida y validada en laboratorio | Sí |
| U09.3 | Construida y validada en laboratorio | Sí |
| U09.4 | Construida y validada en laboratorio | Sí |
| U09.5 | Construida y validada en laboratorio | Sí |
| U09.6 | Parcialmente construida | Sí, tramo parcial |
| U10.1 | Parcialmente construida | Sí, tramo parcial |
| U10.2 | Construida y validada en laboratorio | Sí |
| U10.3 | Parcialmente construida | Sí, tramo parcial |
| U10.4 | Parcialmente construida | Sí, tramo parcial |
| U10.5 | Parcialmente construida | Sí, tramo parcial |
| U10.6 | Parcialmente construida | Sí, tramo parcial |
| U11.1 | Construida y validada en laboratorio | Sí |
| U11.2 | Construida y validada en laboratorio | Sí |
| U11.3 | Construida y validada en laboratorio | Sí |
| U11.4 | Parcialmente construida | Sí, tramo parcial |
| U11.5 | Construida y validada en laboratorio | Sí |
| U11.6 | Construida y validada en laboratorio | Sí |
| U11.7 | Construida y validada en laboratorio | Sí |
| U12.1 | Construida y validada en laboratorio | Sí |
| U12.2 | Construida y validada en laboratorio | Sí |
| U12.3 | Construida y validada en laboratorio | Sí |
| U12.4 | Construida y validada en laboratorio | Sí |
| U12.5 | Construida y validada en laboratorio | Sí |
| U12.6 | Parcialmente construida | Sí, tramo parcial |
| U13.1 | Parcialmente construida | Sí, tramo parcial |
| U13.2 | Construida y validada en laboratorio | Sí |
| U13.3 | Construida y validada en laboratorio | Sí |
| U13.4 | Construida y validada en laboratorio | Sí |
| U13.5 | Construida y validada en laboratorio | Sí |
| U13.6 | Parcialmente construida | Sí, tramo parcial |
| U14.1 | Construida y validada en laboratorio | Sí |
| U14.2 | Construida y validada en laboratorio | Sí |
| U14.3 | Construida y validada en laboratorio | Sí |
| U14.4 | Construida y validada en laboratorio | Sí |
| U15.1 | Parcialmente construida | Sí, tramo parcial |
| U15.2 | Construida y validada en laboratorio | Sí |
| U15.3 | Parcialmente construida | Sí, tramo parcial |
| U15.4 | Pendiente | No |
| U15.5 | Construida y validada en laboratorio | Sí |
