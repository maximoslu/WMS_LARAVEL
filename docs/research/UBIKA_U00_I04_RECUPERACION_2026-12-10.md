# U00-I04 · Procedimiento de copia integral y restauración

Preparado el 10/12/2026. **Pendiente de acceso; no se ha extraído ni restaurado producción. U01 no iniciado.**

## Acceso necesario y alcance

Primera opción: reutilizar un acceso SSH/SFTP existente al servidor `wms-production`, IP registrada `174.138.107.239`, usuario del sitio `forge`, puerto SSH por confirmar (habitualmente 22). Verificar identidad/huella del servidor por un canal de confianza; no desactivar la comprobación de host. Ruta registrada: `/home/forge/wms_production.on-forge.com/current`; resolver sus enlaces y fijar el release al comenzar.

Se necesita leer el código/release, los archivos de configuración y los discos de documentos del WMS, ejecutar el cliente de MySQL para un dump y transferir el paquete cifrado. No se requiere abrir MySQL a Internet ni acceso root general para la extracción ordinaria. La configuración de Nginx/FPM y las definiciones de tareas pueden exportarse por un administrador/Forge si no son legibles por el usuario del sitio.

Comprobado en este equipo: `.ssh` solo contiene `known_hosts`; `ssh-add -l` no encuentra agente activo. Si Jorge tiene una clave existente en otro lugar, basta indicar su ruta local o cargarla en su agente; no pegar claves privadas, contraseñas ni `.env` en el chat.

Si no hay acceso existente, alternativa: un administrador obtiene el paquete conforme a este procedimiento y lo coloca en un destino privado acordado. Otra opción es registrar una clave temporal, pero requiere autorización concreta antes de conceder acceso. Una clave ordinaria para `forge` hereda los permisos de ese usuario y puede alcanzar otros sitios: no equivale por sí sola a un acceso de solo lectura limitado al WMS. Preferir cuenta/orden restringida o extracción por el administrador cuando sea posible; revocar cualquier acceso temporal al terminar y verificarlo.

La conexión MySQL se obtiene de la configuración existente del sitio, sin mostrar valores. Comprobar los permisos efectivos: lectura de tablas, vistas y definiciones de triggers/rutinas/eventos que existan. No crear usuarios ni ampliar privilegios automáticamente. Usar fichero de opciones temporal con permisos 0600 o un mecanismo equivalente; nunca contraseña en argumentos, historial o logs.

Destino propuesto: almacenamiento local de MAXIMO fuera del VPS y fuera del repositorio, con volumen cifrado y acceso restringido a Jorge. Confirmar ruta, espacio libre y custodio de la clave de descifrado antes de transferir datos reales. Para continuidad, conservar además otra copia cifrada en almacenamiento independiente controlado por MAXIMO. No usar la carpeta sincronizada de conversaciones ni subir el contenido a servicios externos por defecto.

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
- [x] Revisado acceso local: sin clave SSH disponible ni agente activo.
- [x] Procedimiento y criterios de aceptación definidos.
- [ ] Acceso/custodio, destino cifrado y ventana concreta disponibles.
- [ ] Copia integral real extraída, transferida y verificada.
- [ ] Restauración real validada. **U00-I04 continúa abierto.**
