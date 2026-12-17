# U00-I04 · Preflight de respaldo para U05.4

**17/12/2026, 08:31 Madrid · Administración · TRABAJO · HILO 3 · GPT-6.2 Sol, razonamiento alto**

**Resultado.** La decisión C quedó detenida antes de extraer datos. La sesión puede cotejar Forge y el estado público del WMS. Falta un ejecutor con acceso operativo autorizado, un destino de custodia y restauración acreditado para esta ejecución y la confirmación de disponibilidad de la clave por su custodio. **NO GO para reconfirmar el despliegue de U05.4.**

## Inventario comprobado

| Control | Evidencia |
| --- | --- |
| GitHub y producción | `main` en `5f85a0ad1ca80e5fb593cde2ab474a3879406e50`, coincide con Forge `85939083`, **Deployed**. Sin otro despliegue visible. `/up` y `/login` HTTP 200 y trabajador de cola en ejecución, verificados directamente. La profundidad de cola, el espacio y la carga para el corte no se han medido. |
| Candidata pendiente | Rama `codex/ubika-u05-4-admin-cuarentena-hilo3`, SHA `7ea964b6d1763b00e784303186bee7fdb36fda85`, local y remoto coincidentes. |
| Última copia acreditada | U00-I04, 11/12/2026 a las 06:20:38 de Madrid, release `ef5508e`. Paquete externo cifrado de 102.740.710 bytes, cubre base, documentos, código y configuración efectiva del WMS. SHA-256 comparado y restauración aislada acreditada. Duraciones parciales registradas: pausa de 70 s e importación SQL de 7 s. El expediente no presenta esos tiempos como duración total de copia y recuperación. |
| Copias posteriores | No se identificó un respaldo integral posterior con evidencia de restauración en los registros accesibles. Forge muestra las copias gestionadas sin habilitar. La exportación diaria saneada de la aplicación tiene alcance parcial y el expediente de U00 la distingue de la copia integral. |
| Acceso y ventana | Forge muestra que no hay claves SSH añadidas al servidor. El acceso temporal del 11/12 fue revocado al cerrar U00. La disponibilidad de despliegue observada en Forge no acredita que las entradas, API, importadores y procesos puedan detenerse para un corte de copia. Quedan por validar el operador y la hora con Almacén, la carga, el espacio, los permisos de lectura/exportación y el drenaje de escritores del WMS. |
| Laboratorio y custodia | El ensayo histórico usó volumen LUKS2 cerrado al terminar y contenedores sin red ni puertos. Se acreditó custodia independiente de la clave el 12/12. No se verificaron para esta ejecución un recinto de restauración autorizado y operativo ni una comprobación actual de disponibilidad de la clave. Los recursos de pruebas sintéticas no se usaron. |
| Resultado actual | Sin identificador, paquete, tamaño, hash, copia, restauración ni duración medidos en este intento. Sin transferencia de datos, actuación sobre el servidor, cambios de configuración, inventario o promoción. |

Fuentes [Forge, despliegue](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85939083) · [Forge, copias](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/storage/backups) · [Copia del 11/12](UBIKA_U00_I04_COPIA_REAL_2026-12-11.md) · [Restauración aislada](UBIKA_U00_I04_RESTAURACION_2026-12-11.md).

## Criterios para reanudar y cerrar

1. **Fijar responsables y destino.** Dirección designa al operador con acceso ya autorizado o al administrador que efectuará la extracción. Confirma la referencia del almacén privado cifrado fuera del VPS y del entorno de recuperación autorizado, junto con sus responsables. El custodio verifica por el canal privado que el destinatario de cifrado es el aprobado y que la clave de recuperación está disponible desde un segundo dispositivo. Registrar la constatación sin copiar ni mostrar la clave.
2. **Cerrar la ventana de copia.** Cotejar de nuevo GitHub, Forge, salud, carga, espacio y permisos. Acordar con Almacén la hora, duración máxima, criterio de aborto, método de reapertura y responsable. Confirmar que no hay despliegue ni DDL concurrente. Coordinar todos los escritores del WMS con el procedimiento U00. La decisión C cubre una operación de respaldo, separada de cualquier ventana de despliegue.
3. **Capturar un punto de corte coherente.** Cotejar que el manifiesto privado vincule el dump completo WMS, objetos de esquema, adjuntos y documentos, release, componentes necesarios para arrancar y configuración requerida. Mantener el paquete cifrado en custodia, con inventario, tamaño, hash y fecha. Registrar por separado la pausa, la duración de la copia hasta custodia verificada y el tiempo del ensayo de recuperación.
4. **Restaurar y verificar.** Usar una base nueva dentro del recinto cifrado con red saliente bloqueada, sin puertos publicados, correo externo, integraciones, worker, cron ni scheduler de aplicación. Antes de importar, verificar el destino, el cifrado y el aislamiento con datos ficticios. Comparar objetos, migraciones, tablas, filas, relaciones, referencias y hashes de adjuntos con el manifiesto del corte. Arrancar el release copiado con configuración de laboratorio y verificar autenticación y lecturas autorizadas. Reconciliar cualquier diferencia y comprobar el cierre del recinto.
5. **Entregar a Dirección.** Publicar únicamente identificador no sensible, fecha, SHA, cobertura, tamaños, tiempos y resultados agregados. El GO documental exige recuperación integral, custodia verificada y reapertura normal del WMS. Dirección decide por separado si reconfirma el despliegue administrativo.

[Procedimiento U00-I04 de copia y recuperación](UBIKA_U00_I04_RECUPERACION_2026-12-10.md).

## Propuesta de continuidad para Dirección

| Medida | Propuesta inicial, pendiente de aprobación |
| --- | --- |
| Periodicidad | Una copia integral verificable cada día en un corte de baja actividad y una adicional antes de migraciones o cambios relevantes. Mantener las exportaciones saneadas con su finalidad actual. Acordar con Almacén la tolerancia de pérdida de datos antes de fijar la cadencia definitiva. |
| Retención | 14 puntos diarios, 8 semanales y 6 mensuales como propuesta inicial, a revisar por capacidad, requisitos de conservación y sensibilidad. Conservar el punto previo a una migración hasta cerrar su verificación y disponer de un respaldo posterior acreditado. |
| Custodia | Paquete cifrado fuera del VPS en destino corporativo aprobado. Clave de recuperación custodiada por separado con sustituto designado. Verificar regularmente que el sustituto recupera la clave desde un dispositivo independiente. Limitar acceso y registrar recepción, integridad y custodio por copia. |
| Ensayos | Cotejar tamaño, hash, inventario y transferencia tras cada copia. Realizar un ensayo integral mensual y otro antes de promover una migración si no hay un punto actual acreditado. Registrar tiempo hasta WMS utilizable y punto recuperado, con diferencias y responsable de corrección. |
| Operación viable | U00 acredita una ejecución manual reproducible si hay acceso, custodia, recinto y ventana. El procedimiento actual y las exportaciones saneadas no constituyen una rutina integral automática acreditada. Empezar por una ejecución manual verificada y medir el esfuerzo antes de decidir una automatización. |

## Relevo DEC-001, DEC-002 y DEC-003

Worktree documental aislado de `C:/DEV/WMS_LARAVEL_PORTATIL/.git`, base `5f85a0a`. Principal TRABAJO `39d4212`, sin commits exclusivos frente a `origin/main` y 143 por detrás, con seis cambios versionados y archivos sin seguimiento ajenos preservados. La carpeta de CASA no está accesible. Los relevos visibles no acreditan una nueva copia integral de CASA y su trabajo local sigue sin verificar. Avance formal 29/91.

**Continuación.** DEC-001. Desde CASA o TRABAJO, cotejar equipo, pendientes, GitHub y Forge, y localizar en custodia corporativa un respaldo posterior antes de repetir una extracción. DEC-002. Registrar solo evidencia agregada. DEC-003. Acotar la continuación a respaldo y restauración U00-I04. Primera acción exacta: designar al operador autorizado, confirmar recinto y custodia y acordar la ventana de copia con Almacén. Mantener U05.4 pendiente de decisión aparte.


## Orden de trabajo para desbloquear la copia · 17/12/2026

Dirección ha aprobado copia integral cifrada diaria, retención de 14 diarias, 8 semanales y 6 mensuales y restauración mensual de comprobación. La elección de infraestructura y el gasto siguen pendientes. A las 09:54 Madrid, Forge conservaba el despliegue `85939083` sobre `5f85a0a` y la pantalla SSH seguía sin claves añadidas. Después, Jorge designó a Administración como ejecutora y se confirmó como custodio. Propuso Google Drive corporativo y TRABAJO, sujetos al cotejo de acceso y aislamiento.

### Intervención imprescindible de Jorge

| Confirmación | Acción concreta | Evidencia sin secretos |
| --- | --- | --- |
| Operador | Designar a Jorge o a un administrador que ya pueda operar en el VPS. Esa persona habilita una sesión autorizada o ejecuta la extracción en su sesión y deja el paquete cifrado en custodia. Si nadie tiene acceso operativo, IT debe habilitar acceso temporal limitado al WMS, con caducidad y retirada en el cierre. La pantalla SSH de Forge sirve para comprobar el inventario. Añadir una clave general ampliaría el alcance al usuario del servidor y requiere autorización específica. | Nombre o rol del ejecutor, confirmación de acceso y franja de baja actividad acordada con Almacén. |
| Custodio | Confirmar quién conserva la identidad de recuperación y quién puede sustituirlo. El custodio comprueba, por el canal privado de la organización, que dispone de la clave desde un dispositivo independiente y que coincide con el destinatario aprobado para el cifrado. | Nombre o rol y confirmación de que la comprobación se completó. |
| Destino y laboratorio | Elegir un destino corporativo privado fuera del VPS, con ACL limitada, cuota disponible y custodia separada de la clave. Para el ensayo, confirmar si se reutilizará el recinto cifrado de U00 en TRABAJO como equipo corporativo expresamente autorizado o si IT habilitará otro recinto equivalente. | Alias del almacén privado y del laboratorio, acceso de los operadores y disponibilidad. |

Modelo de respuesta sin datos de acceso. **Operador y acceso confirmado · custodio y comprobación privada completada · alias de destino y laboratorio autorizados · fecha y franja de corte Madrid.** Confirmar un proveedor o una tarifa permite presupuestarlo. Su contratación requiere aprobación separada. Las claves, contraseñas y enlaces con tokens permanecen en los canales privados de custodia.

[Inventario SSH de Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/settings/ssh-keys) · [Procedimiento U00-I04](UBIKA_U00_I04_RECUPERACION_2026-12-10.md).

### Opciones y coste de referencia

| Opción | Coste | Decisión |
| --- | --- | --- |
| Almacenamiento corporativo existente y laboratorio corporativo U00 | Sin nueva suscripción si se confirma capacidad y permiso. Consume espacio y tiempo de operación. | Vía preferente para el primer respaldo. Verificar permisos y cifrado con una muestra ficticia antes de copiar datos reales. |
| Almacenamiento de objetos Backblaze B2 en región UE | Tarifa publicada de **6,95 USD/TB por 30 días**. Como referencia, 100 GB a la tarifa unitaria equivalen a unos **0,70 USD por 30 días** antes de impuestos y cargos aplicables. El cargo real depende del volumen medio y la transferencia. | Alternativa de custodia de paquetes ya cifrados. Requiere aprobación de proveedor y cuenta corporativa. El laboratorio y el operador se confirman aparte. |
| Forge Business para base de datos | Tarifa total publicada **39 USD/mes o 399 USD/año**, más el almacenamiento elegido. El diferencial depende del plan actual. | Opción complementaria de SQL. La cobertura de documentos, release, configuración y el ensayo aislado siguen a cargo de U00. |

[Tarifa B2](https://www.backblaze.com/cloud-storage/pricing) · [Región UE](https://www.backblaze.com/docs/cloud-storage-data-regions) · [Tarifa Forge](https://marketing.forge.laravel.com/pricing) · [Alcance de copias Forge](https://laravel.com/forge/docs/resources/database-backups).

### Secuencia lista para ejecución tras la confirmación

1. Cotejar SHA activo, inexistencia de otra ventana, carga, espacio, cola, alcance de lectura, cuota y ACL. Verificar con una muestra ficticia que el operador puede escribir un paquete cifrado en el destino y que el custodio lo puede abrir dentro del recinto aislado. Confirmar que el recinto usa red sin salida, sin puertos expuestos y base de ensayo nueva.
2. En la franja acordada, aplicar el corte coherente de U00 limitado al WMS. Cotejar integridad y SHA-256 del paquete en destino, reabrir el WMS con el procedimiento de salida y confirmar salud. Medir pausa, llegada a custodia verificada y duración del ensayo por separado.
3. Restaurar el corte en el recinto autorizado, con MySQL nuevo y servicios externos, correo, integraciones y trabajadores deshabilitados. Comparar objetos, recuentos, claves foráneas, hashes de adjuntos y arranque con el manifiesto. Publicar solo resultados agregados. Reconfirmar con Dirección la ventana de U05.4 en otra actuación.

### Preparación tras la decisión de Jorge

- **Acceso.** Administración ejecutará bajo supervisión de Jorge. La sesión debe ser de un operador ya autorizado o de acceso temporal concedido por IT y limitado al WMS. Antes de usarla se verificará la identidad del servidor, el alcance y la retirada prevista. Sigue por confirmar qué sesión estará disponible. No se instaló una clave en Forge.
- **Drive corporativo.** El conector confirmó acceso a unidades compartidas de la organización. Las carpetas homónimas de respaldo que se localizaron carecen de vinculación verificada a este expediente. La unidad de destino tendrá una carpeta dedicada, acceso general «Restringido» y personas autorizadas revisadas, incluidos permisos heredados y administradores capaces de leerla. Pendiente el enlace normal o alias de la carpeta que determine Jorge. No se subió ningún fichero. [Control de acceso de Drive](https://support.google.com/drive/answer/14254362?hl=es).
- **TRABAJO.** Ensayo de preparación con volumen LUKS2 nuevo, MySQL sin red ni puertos, raíz de contenedor de solo lectura y planificador MySQL desactivado. Se insertó y leyó un registro ficticio. Docker Desktop conservó montajes auxiliares al retirar el contenedor. Se desmontaron exclusivamente los asociados al dispositivo del ensayo y se verificó el cierre del volumen. Ningún dato real ni copia existente se abrió. En la ejecución real se revalidarán el directorio, el aislamiento, el arranque de aplicación y el cierre.
- **Custodia.** Jorge verificará desde un segundo dispositivo autorizado que su identidad de recuperación corresponde al destinatario público de U00 o podrá abrir una muestra ficticia cifrada para ese destinatario. Bastará con registrar el resultado. La verificación no requiere trasladar el respaldo anterior ni compartir la identidad.
- **Franja propuesta.** 17/12 de 20:30 a 20:40 Madrid, con pausa máxima propuesta de cinco minutos. Pendiente confirmación expresa de Jorge y de cese de actividad por Almacén. Preparar e inventariar antes del corte y finalizar la transferencia cifrada tras reabrir el WMS. La infraestructura existente tiene prioridad. No se han contratado servicios ni autorizado cargos.

### Preparación de integración U06–U08

La referencia U06 de HILO 4 apareció durante la preparación. El SHA e4f7b39 abre su expediente documental y desciende del árbol conjunto U05.5 af365bb. Revisar la serie desde esa base evita arrastrar desde U06 las diferencias de U05.5. Las ramas U07 y U08 y posibles cambios exclusivos de CASA quedan por verificar. La estrategia se limita a ordenar dependencias a partir del plan Ubika.

1. Fijar primero la base estable de U05 y pedir a cada responsable su rama, SHA, migraciones y estado de pruebas. Auditar ancestros y archivos compartidos antes de proponer una integración. Mantener una candidata por entrega con pruebas ficticias.
2. **U06**, preparación y expedición, valida reserva, trazabilidad por lote/serie/matrícula, parciales y transiciones. **U07**, conteos, calidad y devoluciones, puede prepararse en paralelo y debe cotejar sus escrituras de inventario y los contratos de pedido/salida que consuma. **U08**, portal y atención, se conecta a estados y permisos estables de U06/U07. Puede prepararse en paralelo sobre contratos fijados.
3. Concentrar las pruebas de cruce en concurrencia de saldo y reservas, idempotencia de movimientos, permisos por cliente y datos históricos. Revisar por separado migraciones y recuperación. Pendientes las ramas reales y autorización de integración. [Plan maestro](../../MAXIMO_WMS_Plan_Ubika_2026-12-12.md).


### Preparación ejecutada tras confirmar la franja · 17/12/2026

**Ventana autorizada por Jorge.** 20:30–20:40 Madrid, condicionada a que Almacén confirme el fin de actividad. Pausa máxima de cinco minutos. No iniciar el corte si faltan acceso operativo, custodia verificada o la confirmación de Almacén. Dirección mantiene el despliegue fuera de esta ventana.

- **Drive corporativo.** Creada la carpeta dedicada `MAXIMO_WMS_BACKUPS` en la cuenta de Administración. El cotejo posterior confirmó que está vacía y que solo figura el propietario corporativo, sin permisos generales ni otros destinatarios. El panel de almacenamiento mostraba 40,37 GB utilizados de 4 TB compartidos. El primer paquete se verificará por tamaño y SHA-256 tras la recepción. Los paquetes se cifran antes de salir del entorno autorizado. La referencia de la carpeta se conserva por canal interno.
- **TRABAJO.** Ensayo de LUKS2, MySQL sin red, sin puertos y con eventos deshabilitados, registro ficticio y cierre comprobado. El contenedor PHP se probó sin red usando explícitamente `php8.4`, versión 8.4.3 y `pdo_mysql` disponible. Se preparó el ejecutable portátil de age desde el paquete de Ubuntu y se verificó un cifrado y descifrado ficticios en memoria temporal. Se retiraron la clave de ensayo y el recinto sintético. El ejecutable local queda ignorado por Git.
- **Custodia.** Jorge busca en el medio independiente que verificó el 12/12 la identidad **age de recuperación U00-I04 del 11/12/2026**. La ubicación no figura en el repositorio. Desde el segundo dispositivo autorizado, abre solo la muestra ficticia cifrada con el destinatario de U00 o consulta con `age-keygen -y` si la identidad accesible corresponde al destinatario público de U00. Compara localmente. En el chat basta con confirmar que la comprobación coincide.
- **Acceso temporal.** Administración abre una sesión existente ya autorizada para el WMS. Si falta, IT prepara desde su canal corporativo una cuenta o una orden temporal limitada al sitio WMS, con lectura del sitio y exportación de su base y caducidad al terminar la copia. Si se usa autenticación por clave, el operador la genera localmente con frase de paso y entrega a IT únicamente el archivo público por su canal privado. IT confirma el servidor y su huella por un canal independiente antes de la conexión. Verificar lectura, permisos, carga y espacio mediante preflight sin escribir inventario. Revocar al cerrar y comprobar que el acceso cesó. Las claves generales de Forge conceden acceso al usuario del servidor y no garantizan alcance exclusivo del WMS. Requieren autorización específica.

**Confirmaciones imprescindibles antes del corte.** Administración confirma sesión y permisos WMS, Jorge confirma la prueba privada de custodia y Almacén confirma el fin de actividad. La disponibilidad de esos tres controles permite ejecutar U00, verificar el paquete en Drive y ensayar la recuperación aislada. El respaldo real permanece pendiente.

**Seguimiento U06–U08.** Cotejadas `codex/ubika-u06-packing-hilo2` en `c1a1fc9` y `codex/ubika-u06-expedicion-hilo4` en `e4f7b39`. Ambas añaden solo su expediente sobre la base común `af365bb`. Revisar primero el contrato de bultos confirmados del packing y luego el manifiesto por identificadores de asignaciones y matrículas. El flujo de salida vigente conserva descuento, albarán y DECA. La entrega requiere constancia separada. No se hallaron ramas publicadas U07/U08 en el cotejo. Sin merges ni modificaciones funcionales.
