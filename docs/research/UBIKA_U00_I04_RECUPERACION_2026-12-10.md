# U00-I04 · Procedimiento de copia integral y restauración

Actualizado el 10/12/2026. **Clave temporal y destino cifrado preparados localmente; alta SSH pendiente de confirmación. No se ha extraído ni restaurado producción. U01 no iniciado.**

## Acceso necesario y alcance

Primera opción: reutilizar un acceso SSH/SFTP existente al servidor `wms-production`, IP registrada `174.138.107.239`, usuario del sitio `forge`, puerto SSH por confirmar (habitualmente 22). Verificar identidad/huella del servidor por un canal de confianza; no desactivar la comprobación de host. Ruta registrada: `/home/forge/wms_production.on-forge.com/current`; resolver sus enlaces y fijar el release al comenzar.

Se necesita leer el código/release, los archivos de configuración y los discos de documentos del WMS, ejecutar el cliente de MySQL para un dump y transferir el paquete cifrado. No se requiere abrir MySQL a Internet ni acceso root general para la extracción ordinaria. La configuración de Nginx/FPM y las definiciones de tareas pueden exportarse por un administrador/Forge si no son legibles por el usuario del sitio.

Al comenzar, `.ssh` solo contenía `known_hosts` y `ssh-add -l` no encontraba agente activo. A petición posterior de Jorge se preparó una clave temporal nueva en la carpeta privada indicada al final de este documento. No pegar claves privadas, contraseñas ni `.env` en el chat.

Si no hay acceso existente, alternativa: un administrador obtiene el paquete conforme a este procedimiento y lo coloca en un destino privado acordado. Otra opción es registrar una clave temporal, pero requiere autorización concreta antes de conceder acceso. Una clave ordinaria para `forge` hereda los permisos de ese usuario y puede alcanzar otros sitios: no equivale por sí sola a un acceso de solo lectura limitado al WMS. Preferir cuenta/orden restringida o extracción por el administrador cuando sea posible; revocar cualquier acceso temporal al terminar y verificarlo.

La conexión MySQL se obtiene de la configuración existente del sitio, sin mostrar valores. Comprobar los permisos efectivos: lectura de tablas, vistas y definiciones de triggers/rutinas/eventos que existan. No crear usuarios ni ampliar privilegios automáticamente. Usar fichero de opciones temporal con permisos 0600 o un mecanismo equivalente; nunca contraseña en argumentos, historial o logs.

Destino local preparado: `C:/Users/jorge/MAXIMO_Backups/U00-I04`, fuera del VPS, Git y carpetas sincronizadas conocidas. Guardar aquí **solo el paquete real ya cifrado**, pues no se pudo acreditar BitLocker. No restaurar datos reales en claro en este volumen hasta preparar cifrado de volumen y aislamiento. Antes de extraer, comprobar el tamaño real y custodiar la clave de recuperación fuera de este PC. Conservar además otra copia del paquete cifrado en soporte independiente de MAXIMO; destino físico/servicio concreto todavía por indicar. No usar la carpeta sincronizada de conversaciones ni subir contenido a servicios externos por defecto.

## Qué debe contener

1. Dump SQL completo **solo de la base WMS**: tablas y datos sin saneado, vistas, triggers, rutinas y eventos existentes. Registrar juego de caracteres, collation, motores, versión y definers. No copiar bases de otros clientes/proyectos ni tablas de cuentas del servidor MySQL; documentar por separado los grants necesarios para reconstruir el usuario de aplicación.
2. Documentos en los discos efectivos del sitio. El código usa `storage/app/private` y `storage/app/public`; revisar posibles discos externos y enlaces antes de dar el inventario por completo. Incluir justificantes, PDFs DECA, importaciones y avatares, no solo el directorio privado. Evitar recursión de backups previos y documentar exclusiones de caché, sesiones y temporales regenerables.
3. Configuración de producción, `.env`, APP_KEY y claves históricas si existen, certificados de aplicación y ficheros privados de integraciones necesarios. Conservarlos cifrados y separados del entorno de ejecución del ensayo. No ejecutar `key:generate` para reemplazar la clave de recuperación.
4. Código del release exacto y SHA, lockfiles, assets compilados y requisitos de runtime. Archivar el código efectivo para no depender únicamente de que GitHub siga disponible. Registrar worker, scheduler, raíz pública, enlaces compartidos y configuración relevante de Nginx/FPM. No copiar claves SSH privadas del servidor como parte del WMS.
5. Manifiesto privado: identificador/fecha de copia, SHA desplegado, versiones, inventario de tablas/objetos y archivos, tamaños, hashes SHA-256, exclusiones y registro de salida/errores del proceso sin secretos.

## Extracción segura, por orden

1. Preflight de solo lectura: versión actual de GitHub/Forge, salud del WMS, permisos, motores de tablas, tamaño DB/archivos, espacio, actividad y copias existentes. No empezar si el espacio o permisos son insuficientes. Medir carga y fijar límites/horario; el dump puede aumentar I/O aunque no bloquee escrituras.
2. Preparar cifrado y custodiar la clave de descifrado fuera del servidor y del paquete. Probar cifrado/descifrado con una muestra ficticia antes de cualquier dato real. Transferir por SSH/SFTP con permisos restrictivos y verificar hashes; no crear enlaces públicos ni utilizar logs de Forge como canal para datos de negocio.
3. Precopia de documentos para reducir la ventana final. La aplicación puede sustituir/borrar adjuntos (`GoodsReceiptDocumentStorage`, servicios DECA y limpieza), por lo que un dump consistente y una copia de archivos posterior no garantizan juntos una recuperación coherente.
4. Proponer a Jorge la ventana concreta tras medir el volumen. Para el corte final, coordinar **todos** los escritores del WMS: peticiones en curso, usuarios/API/importadores, worker y tareas programadas. Esperar los trabajos en curso; no matar transacciones. El modo mantenimiento web por sí solo no basta: el worker está configurado con `--force`. No parar MySQL, Nginx ni otros sitios compartidos. No ejecutar esta pausa sin haber concretado su alcance y momento.
5. Con el punto de corte estabilizado, obtener dump y delta final de documentos/configuración/manifiesto. Para InnoDB usar `mysqldump --single-transaction --quick --no-tablespaces --set-gtid-purged=OFF`, incluyendo triggers/rutinas/eventos según inventario y permisos. Sin migraciones ni DDL concurrente. Si hay tablas no transaccionales, detenerse y adaptar la estrategia; no afirmar consistencia automáticamente. Usar `--result-file` o flujos binarios adecuados, evitando redirecciones de texto que cambien la codificación en Windows.
6. Cifrar en flujo o en staging privado controlado, comprobar códigos de salida de **todas** las etapas y tamaños/hashes. Un comando terminado no basta si el dump/compresor falló. Reanudar inmediatamente el WMS y los procesos previamente activos en una salida garantizada también ante error; comprobar salud, cola y scheduler. La transferencia y restauración largas se realizan después de reabrir la operativa.
7. Completar copia fuera del VPS y verificar hash y descifrado. No borrar el único respaldo ni temporales útiles antes de confirmar la copia externa; definir retención y retirar los datos claros de staging de forma controlada. Mantener el backup cifrado y la clave bajo custodia independiente.

Referencia técnica: [mysqldump MySQL 8.4](https://dev.mysql.com/doc/refman/8.4/en/mysqldump.html). `--single-transaction` mantiene consistencia para InnoDB, no para todos los motores, y no permite DDL concurrente. Las opciones y permisos finales se ajustarán al inventario real.

## Restauración aislada y aceptación

1. Crear un entorno **distinto del laboratorio ficticio U00**: MySQL 8.4 compatible y PHP 8.4 compatible, red interna sin salida, sin puertos públicos ni conexiones a producción. Preparar dependencias/imágenes antes de introducir datos reales. Volumen cifrado/ACL restringida; desactivar scheduler de eventos MySQL y no arrancar workers ni cron.
2. Restaurar en una base nueva y vacía, con credenciales exclusivamente locales. Comprobar explícitamente host/contenedor/base antes de importar. Examinar los objetos/definers/extensiones del dump; conservar el original íntegro y documentar adaptaciones para el laboratorio. No ejecutar suites con `RefreshDatabase` contra la copia restaurada ni contra producción.
3. Restaurar documentos y comprobar sus hashes. Comparar tablas, objetos, migraciones, contadores y referencias de adjuntos con el manifiesto del mismo punto de corte; no usar como referencia una producción que ya está cambiando. Registrar faltantes previos por separado. Comprobar relaciones e invariantes operativos existentes, incluidos stock negativo autorizado y palés/picos, sin corregir registros reales.
4. Arrancar la aplicación únicamente después de sustituir la configuración por una configuración local segura: DB local, URL local, correo local/array, integraciones y credenciales externas deshabilitadas, sin ejecutar colas restauradas. No reutilizar cachés de configuración, rutas/sesiones del servidor. La prohibición de salida de red debe existir antes del arranque; `APP_ENV=testing` y `QUEUE_CONNECTION=sync` por sí solos **no** impiden efectos externos.
5. Probar acceso con una cuenta de ensayo creada solo en la copia, lectura de pantallas relevantes y apertura de adjuntos. Verificar de forma privada que la APP_KEY custodiada puede descifrar los datos existentes que dependan de ella, sin imprimirlos. No usar el `.env` productivo como configuración activa. No modificar contraseñas de usuarios reales en producción.
6. Registrar duración de extracción/restauración, instante recuperable, integridad, discrepancias y custodia de copia/clave. Cerrar U00-I04 solo con copia integral externa descifrable **y** restauración comprobada. Después retirar el entorno claro o fijar retención restringida acordada. U01 requiere otro paso/chat solicitado por Jorge.

## Estado de esta preparación

- [x] Memoria y código de backups/documentos revisados; confirmada insuficiencia del ZIP saneado para recuperación integral.
- [x] Revisado acceso local inicial: sin clave SSH disponible ni agente activo.
- [x] Procedimiento y criterios de aceptación definidos.
- [x] Clave temporal Ed25519 creada y protegida localmente; sin registrar en Forge.
- [x] Destino privado creado; cifrado/descifrado age y rechazo de manipulación probados con datos ficticios.
- [ ] Acceso/custodio, destino cifrado y ventana concreta disponibles.
- [ ] Clave de recuperación exportada, verificada y custodiada fuera de este ordenador.
- [ ] Copia integral real extraída, transferida y verificada.
- [ ] Restauración real validada. **U00-I04 continúa abierto.**

## Preparación local comprobada el 10/12/2026

### Clave temporal y alcance pendiente de aprobación

- Carpeta: `C:/Users/jorge/.maximo-recovery/u00-i04-2026-12-10`.
- Pública: `id_ed25519.pub`. Privada: `id_ed25519.dpapi`, cifrada con Windows DPAPI `CurrentUser`. El archivo SSH privado en claro utilizado durante la generación se retiró al terminar. No se imprimió ni se añadió al repositorio.
- Huella: `SHA256:R52zR3L9SddPQh/PoZ+u3/BjGNyQnqZgDqdz2Cb2PZk`.
- Nombre propuesto en Forge: `maximo-u00-i04-temporal-2026-12-10`, servidor `wms-production`, usuario `forge` solamente. No registrar en `root`, en la cuenta global ni en otros servidores.
- La pantalla [Settings → SSH](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/settings/ssh-keys) mostraba **No SSH keys yet**. Se abrió el formulario y se rellenó el nombre; **no se pulsó Add**. Esto no inventaría las claves instaladas manualmente fuera de Forge.
- El formulario ofrece nombre, usuario y clave pública; no muestra caducidad ni permisos de solo lectura. No atribuirle esas restricciones. `forge` puede escribir y alcanzar otros sitios con el mismo usuario. Para limitarlo realmente haría falta una configuración adicional por un administrador; no modificar la separación de usuarios de sitios existentes en esta preparación.
- La política de control del navegador exige confirmación en el momento de conceder nuevo acceso sensible. Pendiente confirmar este alta concreta. Una vez autorizado, usarlo solo para U00-I04, no reenviar agente ni abrir túneles/puertos, comprobar la huella de host desde Forge/administrador antes de conectar y mantener `StrictHostKeyChecking=yes`.
- Retirar la clave en Forge al terminar la sesión de copia/diagnóstico, también si se interrumpe o queda pendiente continuar; verificar que deja de autenticar. **No hay caducidad automática configurada.** Registrar fecha de alta/baja y evidencia; no prometer retirada automática mientras el agente no esté activo.

### Destino y cifrado comprobados

- Destino: `C:/Users/jorge/MAXIMO_Backups/U00-I04`.
- Carpeta de claves y carpeta de copias: propietario `PORTAI\jorge`; ACL sin herencia, acceso solamente para Jorge, SYSTEM y administradores locales. Separación de carpetas no equivale a copia en otro soporte: ambas están en el mismo PC.
- Espacio libre observado en C: aproximadamente 849,9 GiB. La consulta de BitLocker devolvió acceso denegado; **estado de cifrado del volumen no acreditado**. No concluir que está activado ni que está desactivado.
- age **1.4.0**, ZIP Windows AMD64 desde la [publicación oficial](https://github.com/FiloSottile/age/releases/tag/v1.4.0), SHA-256 contrastado con el digest de la API de GitHub: `127128b0b996b289f83515cf623665c720260cbfbb3546fbf5954e5f50b7b45f`. Binarios privados en `C:/Users/jorge/.maximo-recovery/tools/age-v1.4.0/age`; procedencia en `tools/age-source.json`. No instalado globalmente ni en producción.
- Identidad de recuperación generada con age 1.4.0: `age-identity.dpapi` (privada protegida), `age-recipient.txt` (destinatario público). La copia se cifrará para este destinatario antes de guardarse fuera del servidor; la identidad privada no debe viajar al VPS. Comprobar compatibilidad del cifrador que se use para extraer: no asumir que el age del sistema soporta esta clave.
- Ensayo local: 4.096 bytes ficticios, identidad recuperada desde DPAPI, cifrado/descifrado y SHA-256 coincidente. Una alteración de un byte del cifrado fue rechazada con salida distinta de cero. Solo queda `PRUEBA-FICTICIA.age`; los archivos de trabajo en claro se eliminaron. No se afirma borrado forense en SSD.
- Evidencia local sin secretos: `preparation.json` en la carpeta de claves. Esto prueba el mecanismo local, **no** una restauración de producción.

### Custodia independiente antes de aceptar la copia

DPAPI permite usar las claves bajo este perfil Windows; por sí solo no permite recuperarse tras perder el ordenador/perfil. Es obligatorio custodiar una recuperación independiente.

Preparado en la carpeta privada `Guardar-clave-recuperacion.ps1` para ejecutarlo en una consola interactiva de **PowerShell 7** como Jorge, con `-Destination` apuntando a un nuevo archivo `.age` en un USB/soporte privado elegido por MAXIMO. El script extrae la identidad solo a un temporal privado, pide la frase mediante age en la consola local, exporta la identidad cifrada, solicita de nuevo la frase para comprobarla y retira los temporales. No envía nada a Internet. Se ha comprobado su sintaxis; **la exportación interactiva y su custodia todavía no se han realizado**.

Guardar ese archivo cifrado en un soporte independiente y su frase larga y exclusiva en el gestor de contraseñas de MAXIMO; no depender únicamente del mismo PC ni guardar la frase junto al paquete. No mandar la frase por el chat. Verificar el soporte y una recuperación desde él antes de dar U00-I04 por cerrado. La clave SSH temporal es distinta y se retira al finalizar; no sustituye la clave de recuperación de las copias.
