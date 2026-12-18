# MAXIMO WMS · Quinto corte y propuesta de publicación

**18 de diciembre de 2026 · Administración · TRABAJO · Hilo 3**

El worktree del quinto corte procede de `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. Parte de `608c691f47ce0995c135d1b8117003f65172099f`, cotejado en GitHub. Principal TRABAJO `39d4212`, sin commits exclusivos frente a main y con 6 archivos versionados y 3.865 sin seguimiento de otros trabajos. CASA no es accesible en esta sesión. Main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6` y Forge `86145444` en estado Deployed, comprobado en lectura. El respaldo real sigue pendiente de autorización.

| Entrega | Candidata cotejada |
|---|---|
| U11 · Hilo 1 | `6578c37493dca5010dee88c01d83c44b46a0beef` |
| U13.1–2 · Hilo 2 | `011c3a0a7f21dd6b6620a6f581273f6acc39b0ec` |
| U13.3–6 · Hilo 5 | `0f8952347a8a37b08f2ae81a345ba469ea3ed07e` |
| U14 · Hilo 4 | `17e77d64ef875fa47dc1b1911f6c6077549f588d` |

El ajuste de prueba del perfil logístico y el contraste móvil ya están presentes en el cuarto corte. La rama `codex/ubika-integracion-u00-u14-corte5-hilo3` se destina a validación de laboratorio. U15 no tenía una referencia remota publicada al iniciar.

**DEC-001.** Identificar equipo, Git común, pendientes, main y Forge. Recuperar la rama en un worktree limpio. **DEC-002.** Guardar base, avance, pruebas y resultados en este registro y en continuidad. **DEC-003.** Conservar el circuito histórico y las activaciones por ámbito. La primera acción es ensayar los cruces con datos ficticios y aplicar requisitos U00 antes de pedir autorización para producir.


## Integración y regresiones

La fusión U11 conservó el nivel nativo de Administración y el rechazo **HTTP 422** al seleccionar una matrícula insuficiente. Se preservaron las pruebas de expedición, reservas, movimientos y cantidades solicitadas frente a las efectivamente expedidas.

| Perfil de laboratorio | Solicitadas | Expedidas | Control |
|---|---:|---:|---|
| Delivery, palés homogéneos | 9.000 | 10.000 | Dos matrículas de 5.000, autorización trazable previa |
| Delivery, palés de cantidades distintas | 9.000 | 9.700 | Matrículas físicas de 5.000 y 4.700, límite del perfil |
| Unidades | 9.000 | 9.000 | Circuito nativo, sin redondeo |
| Mixto | 9.000 | 9.000 | Palé de 5.000 y pico de 4.000 |

El foco incluye también los siete perfiles del cuarto corte. Preserva pedido, reserva, preparación, expedición, albarán y stock. Los escenarios no representan configuraciones comerciales verificadas. Las rutas administrativas de Dirección consumen `ExecutiveOperations` y la planificación conserva `WarehouseCapacity::snapshot(Warehouse $warehouse)`. El plano U12, el cálculo de capacidad y Formación tienen sus respectivas entradas Vite. Formación queda desactivada por defecto, funciona sólo en local/testing y sus prácticas no aplican stock operativo. El ajuste de preparación requiere regla, permiso y autorización expresa por pedido. Los módulos avanzados conservan sus banderas y ámbitos vigentes.

- **Pruebas iniciales de la base.** SQLite y MySQL 8.4.13, **33 casos y 859 aserciones por motor**, incluidos U11, U13, U14 y los perfiles históricos. Vite **88 módulos** y Pint del delta conformes.
- **Migraciones.** 36 pendientes frente al `main` cotejado. Se añaden seis frente al cuarto corte. El ensayo 90 → 126 conservó 959 unidades, 77 reservadas y las columnas preexistentes de once tablas. En la primera reversión MySQL rechazó quitar un índice usado por la FK de operario de reposición. Se invirtió el orden: primero FK, luego índice y columna. [Inventario exacto](UBIKA_CORTE5_MIGRACIONES.md)
- **Evidencias de los propietarios.** [U11 · PDA, reposición y Delivery](UBIKA_U11_OLEADAS_REPOSICION_HILO1.md) · [U13 · Dirección](UBIKA_U13_DIRECCION_HILO2.md) · [U13 · simulación y capacidad](UBIKA_U13_CAPACIDAD_HILO5.md) · [U14 · formación y práctica de palés](UBIKA_U14_FORMACION_HILO4.md). Las capturas allí enlazadas pertenecen a los laboratorios de sus autores.

La integración actual conserva los ámbitos de cliente y nave, los permisos y las reglas de déficit en sus servicios de origen. Se conserva `stock_pallets` como registro de saldo. No se amplió la regla de TI-AUTOMOTIVE. Quedan fuera de aceptación el lector físico, las etiquetas por destinatario, la geometría y los límites físicos reales, la calibración U13 con jornadas reales y los proveedores de transporte, tiendas, ERP y emisión fiscal. [Las 91 tareas](../../MAXIMO_WMS_Plan_Ubika_2026-12-12.md).

## Propuesta de fin de semana · U00 y promoción

**NO-GO de producción al cierre de esta preparación.** La última copia restaurada acreditada es del 11/12. También siguen pendientes U15, las comprobaciones físicas aplicables y la autorización expresa de Dirección. [Expediente U00 de preparación](https://github.com/maximoslu/WMS_LARAVEL/blob/fc0e1b7d29fdfa14003eaf6e960c0ba53ec3fcc8/docs/research/UBIKA_U00_I04_CONTROL_RESPALDO_2026-12-17.md) · [Copia histórica](https://github.com/maximoslu/WMS_LARAVEL/blob/fc0e1b7d29fdfa14003eaf6e960c0ba53ec3fcc8/docs/research/UBIKA_U00_I04_COPIA_REAL_2026-12-11.md) · [Restauración aislada acreditada](https://github.com/maximoslu/WMS_LARAVEL/blob/fc0e1b7d29fdfa14003eaf6e960c0ba53ec3fcc8/docs/research/UBIKA_U00_I04_RESTAURACION_2026-12-11.md).

### Antes de iniciar

| Responsable | Evidencia necesaria |
|---|---|
| Dirección y encargado de Almacén | Franja exclusiva, hora de última escritura, aceptación de la pausa y responsables de reabrir y conciliar. Confirmar que no coincida con turnos, cargas ni otra promoción |
| Administración y TI | Nombrar a quien capture. Dar por canal corporativo acceso temporal mínimo para lectura/exportación del esquema, adjuntos del WMS y coordinación del drenaje. Registro y revocación al cierre |
| Administración del almacenamiento | Identificar cuenta, ruta y cuota libres. Verificar permisos efectivos del operador y del restaurador y ausencia de accesos por enlace o dominio |
| Custodio Jorge y suplente autorizado | Verificar privadamente la recuperación de la identidad en un segundo dispositivo e integridad mediante una muestra sintética cifrada al destinatario aprobado. Registrar resultado y huella pública en el canal de custodia |
| Responsable de restauración | Recinto cifrado autorizado y capacidad local para paquete, extracción, MySQL y temporales. Probar cierre/reapertura, red nula, ausencia de puertos y arranque con un paquete sintético. Credenciales del laboratorio separadas |

**Destino.** Google Drive encontró `MAXIMO_WMS_BACKUPS` en la cuenta conectada. La carpeta figura sin compartir y el único permiso devuelto es propietario. No se acreditaron una unidad compartida, la cuota disponible ni los permisos del operador designado y el restaurador. La administración del destino debe comprobarlos en su consola. Dimensionar al menos para las 14 diarias + 8 semanales + 6 mensuales y una copia de resguardo antes de la promoción, tomando como referencia conservadora 29 veces el mayor tamaño cifrado vigente más el espacio de transferencia temporal. El paquete del 11/12 ocupaba 102.740.710 bytes. Ese tamaño no acredita capacidad actual. Solo subir el paquete cifrado después de autorizar U00.

**Horario propuesto.** Sábado 19/12 de 20:30 a 22:00, hora de Madrid, para captura, custodia, restauración y veredicto, previa confirmación expresa. Objetivo de pausa de escritores de hasta 5 minutos desde el cierre, sujeto al ensayo y al límite aprobado por Almacén. El 11/12 se midieron 70 segundos de pausa y 7 segundos de importación SQL, tiempos parciales y fuera del cálculo de toda la ventana. La promoción, si procede, se agenda aparte tras el GO. La duración productiva de DDL queda por medir con el estado y tamaño autorizados.

### Captura y restauración según U00

1. Cotejar SHA activo, versión y cobertura WMS. Verificar espacio, carga, tamaño, motores, objetos del esquema y permisos de exportación en el preflight autorizado. Comprobar destino y restauración con datos ficticios antes de programar la copia real. Confirmar que el release anterior sigue recuperable.
2. En la franja autorizada, cerrar admisión de escrituras de web, importadores y API, drenar cola y scheduler y confirmar que no quedan escritores activos. Capturar MySQL de forma coherente con sus objetos aplicables y las referencias de adjuntos, documentos y archivos necesarios. Registrar el punto común de corte y reabrir tan pronto como quede fijada la copia coherente. Si se supera el límite acordado sin evidencia de coherencia, detener el intento y reabrir conforme a U00.
3. Preparar manifiesto privado con fecha, SHA, esquema y adjuntos, configuración necesaria para recuperar, tamaños y SHA-256. Cifrar para el destinatario público aprobado con el mecanismo age acreditado en U00. Verificar el hash del paquete tras llegar a custodia fuera del VPS. Comprobar salud, colas, scheduler y reapertura. Retirar temporales claros según U00 después de verificar la custodia.
4. Restaurar en volumen cifrado y cerrado al finalizar. Usar MySQL nuevo y contenedores sin red ni puertos, fuera de los laboratorios de desarrollo. Descifrar directamente al recinto, comprobar hashes y exigir consulta SQL autenticada al proceso definitivo antes de importar. Deshabilitar correo externo, integraciones y trabajadores. Comparar objetos, migraciones, relaciones, cantidades y documentos. Verificar arranque, autenticación de ensayo y lecturas autorizadas dentro del recinto. Cerrar el volumen y registrar tiempos y evidencia agregada.
5. Presentar a Dirección identificador no sensible, cobertura, integridad, estado de reapertura, resultado de restauración y tiempos separados de pausa, custodia y recuperación. Los materiales y credenciales siguen en el canal privado de U00.

### Decisión de despliegue y recuperación

**GO** exige un SHA candidato fijado, resultado U15 evaluado, diffs e inventario cotejados con el estado productivo, respaldo reciente restaurado con evidencia, plan de compatibilidad y responsables presentes, ventana exclusiva y autorización expresa. Las opciones operativas avanzadas quedan desactivadas salvo las autorizadas por ámbito. **NO-GO** ante cualquier ausencia anterior, falta de escrituras drenadas para la copia, discrepancia de esquema, permiso o integridad, o degradación durante la comprobación.

En la ventana de promoción autorizada, validar release anterior e inventario real, construir para el SHA aprobado y usar el mecanismo habitual de Forge. Registrar migraciones, SHA activo, `/up`, acceso habitual y ámbitos, logs, colas y scheduler. Confirmar por lectura que se conserva el circuito anterior y que los módulos opcionales siguen sujetos a su configuración. La activación se tramita por cliente, nave y función después de aceptación física o externa aplicable.

Si falla código o verificación y el esquema aditivo es compatible con el release anterior, detener la ampliación y recuperar el release anterior conservando las adiciones. Si hay escrituras nuevas, preservar los registros y conciliar antes de reabrir el ámbito afectado. Una restauración integral requiere autorización separada y evaluación de actividad posterior al respaldo. El ensayo de `down` corresponde al laboratorio sintético sin activaciones. [Controles del cuarto corte](UBIKA_CORTE4_PUBLICACION_SEGURA.md)


## Cierre de la base de laboratorio

Laravel SQLite, **1.334 casos, 12.855 aserciones, cero fallos y una omisión prevista** del contrato con tabla simulada de faltantes. El contrato real se cubrió con el cruce 126 + 9. Foco MySQL y SQLite 33/859 por motor. Tras invertir el orden de retirada de la FK en U11, el ensayo MySQL aislado concluyó **90 → 126 → 90 → 126**, conservando los once conjuntos de columnas preexistentes y los saldos y reservas ficticios. El perfil y la autorización nuevos permanecieron nulos en los registros históricos. Pint de 69 archivos PHP, Vite de 88 módulos y revisión del diff conformes.

El ensayo reproducible usa `git archive --format=zip -o storage/logs/corte5-main-migrations.zip 997556d database/migrations` y extrae el ZIP en `storage/logs/corte5-main-migrations`. El [arnés](../../tests/Support/verify-joint-release-upgrade.php) exige MySQL loopback en 33710, esquema nuevo `wms_joint5_release_upgrade_final`, `APP_ENV=testing`, sin configuración cacheada, `.env`, `DB_URL` ni socket. Reutiliza el histórico de siete perfiles y restaura el lote para cotejar las columnas anteriores. Los paquetes Composer se reutilizaron a partir del mismo lock, con metadatos de autoload en el worktree de quinto corte y clases WMS cargadas desde ese worktree. El contenedor MySQL y la instalación Vite son exclusivos de este corte.

El maestro mantiene **29 cierres formales, 44 tareas validadas en laboratorio, 13 parciales y cinco pendientes**. De las 91 tareas, 86 están integradas contando los tramos parciales. Los resultados U15 se incorporarán cuando existan entregas publicadas y se hayan cotejado con esta base. No se realizó intervención productiva.


### Retorno de código sobre el esquema actualizado

Se recuperó el código productivo exacto `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6` en un checkout separado, con el mismo lock y las dependencias de ese release. El quinto corte creó las **126 migraciones** en la base desechable `wms_joint5_recovery`. Desde el código anterior se ejecutaron las siete variantes del circuito histórico con MySQL 8.4.13, **7 pruebas y 186 aserciones conformes**, sin aplicar ni revertir migraciones en ese checkout. Se comprobaron reserva, preparación, expedición idempotente, albarán, saldo, ubicación y acceso de otro cliente. Conserva el esquema 126 tras el ensayo. La primera pasada tuvo aserciones conformes pero PHPUnit marcó como riesgosos los manejadores de error que instalaba el bootstrap antes de los tests. El arnés los restauró y la segunda pasada quedó limpia. El ensayo corresponde al circuito anterior a la habilitación de flujos nuevos; una operación avanzada ya iniciada exige conciliación aparte.

La base compartida para que los Hilos 1, 2, 4, 5 y 6 preparen los cruces posteriores es `0bce6d86e1946e6de5775f3e0cc43893ec62a526`. El control `ca3d47b` de Hilo 5 documenta el perímetro operativo y la preparación del piloto U15.4. Aún no acredita un resultado final de U15. [Perímetro U15.1 y preparación U15.4](https://github.com/maximoslu/WMS_LARAVEL/blob/ca3d47bc326187f1289eac5b2c4287a83291cfcb/docs/research/UBIKA_U15_OPERATIVA_HILO5.md)

## Consolidación U15 sobre el quinto corte

| Entrega publicada y cotejada en GitHub | Incorporación en el laboratorio conjunto |
| --- | --- |
| Hilo 4 `d18010606d6dac11a40c076407945d1a902c66c2` | Mejora de Stock, arneses de carga, concurrencia y restauración sintética. [Resultados técnicos](UBIKA_U15_VALIDACION_HILO4.md) |
| Hilo 5 `7fa7ad7b29914dfef42dbd6a36b5e4486a29075a` | Preparación del piloto U15.4, datos ficticios y recorrido NIMBO. [Operativa y capturas](UBIKA_U15_OPERATIVA_HILO5.md) |
| Hilo 6 `7a6250d2b603e3c4f246b2dc4bf6b2a1db5f9c25` | Ficha y permisos de Administración, portal y matriz U15.5. [Aceptación y capturas](UBIKA_U15_ACEPTACION_ADMIN_PORTAL_HILO6.md) |
| Hilo 2 `a856d3db1553f16d02214908cc2294da2e9bfef8` | Cierre económico, intercambio neutral, exclusión de retornos de la recepción automática y PACKING facturable solo con tarifa. [Conciliación y contrato](UBIKA_U09_FACTURACION_HILO2.md#aceptación-económica-y-cierre-de-candidata) |
| Hilo 1 `a7dbc99ac77efcda673b4a3c4ad45820feaaa26e` | Continuidad U11, varias recepciones por línea y expedición en tandas. [Alcance y evidencia](UBIKA_U11_CONTINUIDAD_HILO1.md) |

Las cinco ramas nacen de la base ya integrada `0bce6d8`. Ante los conflictos de `SESSION_LOG.md` y la memoria se conservaron las entradas de ambos lados. En el maestro se mantuvieron las cuatro categorías y se pasó la justificación económica al expediente correspondiente. El corte integra dos migraciones adicionales. [Inventario y condiciones de reversión](UBIKA_CORTE5_MIGRACIONES.md)

**Verificación directa de Hilo 3.** NIMBO se reconstruyó en MySQL aislado. Conserva 141 físicas, 10 reservadas, 12 bloqueadas y 2 retenidas, con 117 disponibles. La conciliación confirma que los retornos de 4 y 2 unidades quedan fuera del cargo automático de recepción. Solo quedan la entrada de 162 y la salida de 24 como hechos automáticos de recepción y expedición. Se amplió la prueba existente de cross-docking al caso de dos entradas exactas de 3 en la misma partida para una línea de 6, con reintento y reservas verificadas. El catálogo PACKING pasó por aplicación, reversión y reaplicación en la base ficticia poblada conservando stock, movimientos, reservas y registros económicos. La suite Laravel en SQLite registró 1.343 casos y 13.057 aserciones, con cero fallos y una omisión prevista del simulador de faltantes. El foco MySQL alcanzó 117 pruebas y 1.685 aserciones. La reconciliación NIMBO superó 1 prueba y 43 aserciones. El ciclo MySQL 90 → 128 → 90 → 128 conservó 11 proyecciones históricas con siete perfiles, 959 unidades, 77 reservadas, cero movimientos y los campos nuevos de perfil y autorización aún nulos. Vite compiló 89 módulos y Pint validó los 43 PHP del delta.

**Evidencia de los propietarios.** Las mediciones de 480 peticiones y de Stock de 139 a 37 consultas, las carreras y la restauración de 800.000 unidades con prueba de cola pertenecen al Hilo 4 sobre su delta. Las cinco capturas operativas son del Hilo 5 y las cinco administrativas y del portal son del Hilo 6 sobre sus ramas. Hilo 1 acredita dos salidas con matrícula y series. Hilo 2 acredita Atlas y la conciliación neutra. Los expedientes fijan sus bases, pruebas y límites.

**Avance vigente.** 29 cierres formales, 45 validadas en laboratorio, 16 parciales y 1 pendiente. Hay 90 tareas con integración total o parcial. U15.2 queda validada en laboratorio. U15.1, U15.3 y U15.5 son parciales por aceptación real, exportación y recuperación integral o validación externa. U15.4 tiene alcance y responsables preparados, con extensión operativa pendiente de autorización. [Control individual](../../MAXIMO_WMS_Plan_Ubika_2026-12-12.md#control-vigente--18122026--quinto-corte-u00u15-en-laboratorio)

**Decisión de publicación.** La candidata de laboratorio puede compartirse. Para producción sigue NO-GO hasta acreditar la copia U00 actualizada y su restauración, obtener ventana exclusiva y autorización expresa, y adjudicar por separado la aceptación física y la homologación externa. La política de módulos avanzados sigue por ámbito. La copia sintética U15 valida el arnés de recuperación del laboratorio. El respaldo real continúa suspendido. Se requiere operador autorizado, confirmación de capacidad y permisos en destino corporativo, comprobación privada de la clave, laboratorio de restauración autorizado y franja reconfirmada con Almacén. Conservamos las condiciones y el procedimiento U00 de este expediente.

**Relevo DEC-001/002/003.** En CASA, verificar carpeta, origin, trabajos pendientes, main y Forge. Recuperar la punta exacta de `codex/ubika-integracion-u00-u14-corte5-hilo3` en worktree propio. Mantener el principal de CASA y los cambios ajenos. El contenedor, sus bases ficticias, las dependencias y los registros detallados quedan locales en TRABAJO. Este expediente, los tests y los seeders permiten reconstruir el laboratorio. Las comprobaciones con datos reales y la activación están sujetas a la autorización de Dirección.
