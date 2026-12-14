# U02.4 · Ficha operativa de pedido

## Control 1 · U02.4 en desarrollo · 14/12/2026 · Almacén / TRABAJO

DEC-001. Checkout principal C:/DEV/WMS_LARAVEL_PORTATIL en 39d4212, 41 commits por detrás de GitHub, con cambios ajenos preservados. Repositorio maximoslu/WMS_LARAVEL. CASA no es accesible en este equipo. Se recuperó el control 6 de U02.3 en 7b3389700885714f51c3f54ff39de0ceba8c7e56. GitHub main y Forge 85696959 cotejados con fab0b6da65e49d03d9d148d7a07ce59651d56cd7 como base. Worktree adjunto C:/Users/jorge/.codex/worktrees/ubika-u02-4/WMS_LARAVEL, rama codex/ubika-u02-4. Se copiaron dependencias de U02.3 sin copiar una configuración real. MySQL 8.4 nuevo en 127.0.0.1:33314.

La ficha tiene resumen, líneas con cumplimiento, historial de salidas, documentación y cronología. La primera pasada focalizada evalúa el avance. Sigue por comprobar el caso de DECA, el de cantidades físicas asignadas y los recorridos con navegador. Avance formal 13/91 (14,29 %). Main conserva U02.3.

### Prompt de continuidad

DEC-001. Identifica CASA (D:/dev/WMS_LARAVEL) o TRABAJO (C:/DEV/WMS_LARAVEL_PORTATIL), comprueba cambios, rama, remoto, commit y Forge. Lee AGENTS.md, este informe y el control 6 de U02.3. Si cambias de equipo, conserva cualquier trabajo local y parte del último control publicado en codex/ubika-u02-4.

DEC-002. Publica controles recuperables en desarrollo. Prepara relevo al 20 % de capacidad visible, detén desarrollo al 10 % y entrega el informe al 5 %. Consulta el último control para continuar U02.4, valida en entorno ficticio y despliega solo tras aprobar la candidata. Actualiza ambos planes, memoria, registro e informe vivo. No iniciar U02.5.

DEC-003. En el siguiente encargo indica modelo y razonamiento adecuados al alcance.

## Control 2 · U02.4 validada en pruebas focalizadas · 14/12/2026 · Almacén / TRABAJO

Primer punto publicado a1b44a8 en codex/ubika-u02-4. Código base de la ficha c504ff7. Se identificaron y resolvieron el error de compilación Blade de la primera pasada, restaurando el formulario de edición, y dos errores de fixtures (tabla de movimientos y datos requeridos en el DECA).

SQLite focalizado de Pedidos, buscador, tablas U02.2, Hoy y ficha: 99 pruebas y 1.021 aserciones. A continuación, los tres casos específicos, incluido pedido completo con DECA y albaranes en ambos perfiles, superaron 52 aserciones. Se comprobó la diferencia entre capacidad nominal (100) y carga física (97 de palé más 3 de pico), acceso de cliente propio, rechazo del cliente ajeno y cero movimientos de inventario. Vite compiló 69 módulos.

MySQL local aislado en 127.0.0.1:33314. En la primera comprobación amplia pasaron los tres casos U02.4 y los dos de Hoy. GoodsDispatchManagementTest contiene una fixture de un albarán cuyo texto excede la columna description bajo MySQL estricto. La ejecución amplia dio 77 aprobadas, 737 aserciones y un fallo en ese caso. Pendiente cotejar el fallo sobre la base y terminar la suite general.

El laboratorio visual con un pedido ficticio está en http://127.0.0.1:8024/solicitudes-mercancia/1. La revisión automática bloqueó el navegador por un permiso guardado o política administrada tras la autorización expresa de Jorge. La siguiente acción visual es habilitar ese origen en el control de permisos o acreditar manualmente ambos tamaños con el laboratorio ficticio. Pendiente la aceptación visual, integración, despliegue y verificación funcional de producción. Avance formal 13/91. Aplicar DEC-001, DEC-002 y DEC-003 del control 1.

## Control 3 · U02.4 candidata probada, aceptación visual pendiente · 14/12/2026 · Almacén / TRABAJO

INICIO INFORME DE RELEVO MAXIMO WMS

Fecha de Madrid 14/12/2026. Área Almacén. Equipo de origen TRABAJO. Entrega U02.4, ficha operativa de pedido. La aceptación visual está interrumpida porque el origen http://127.0.0.1:8024 sigue denegado por una política o un permiso guardado del navegador de Codex después de que Jorge autorizase el acceso. La carpeta local de CASA no era accesible desde TRABAJO.

### Estado general

Implementados cabecera y acciones existentes, resumen de cantidades solicitadas, carga registrada en salidas abiertas, expedidas y pendientes, desglose de palés y unidades en picos, líneas y lotes, ubicaciones vinculadas según permisos, salidas parciales, documentación y cronología derivada de fechas y auditoría. Los albaranes y DECA se sirven desde las rutas existentes. La línea sin vínculo histórico se identifica en su salida. La lectura no genera movimientos ni altera existencias. Los filtros siguen disponibles al regresar. Faltan las capturas y revisión visual móvil/escritorio, la integración, el despliegue y la comprobación funcional en producción. Avance formal 13/91 (14,29 %).

### Estado técnico

Repositorio maximoslu/WMS_LARAVEL. Checkout principal C:/DEV/WMS_LARAVEL_PORTATIL en 39d4212 con cambios ajenos preservados. Worktree adjunto C:/Users/jorge/.codex/worktrees/ubika-u02-4/WMS_LARAVEL. Base main fab0b6da65e49d03d9d148d7a07ce59651d56cd7 acreditada en Forge 85696959. Rama de desarrollo y documentación codex/ubika-u02-4. La candidata independiente con cambios de aplicación y pruebas está destinada a codex/ubika-u02-4-release. Las referencias de esas ramas identifican los commits que acompañan a este control.

Archivos de aplicación: MerchandiseRequestController.php, MerchandiseRequestDetail.php, app.css y cuatro vistas de mercancías (show y tres parciales operational-*). Pruebas: UbikaOrderDetailTest.php y las expectativas de interfaz actualizadas en MerchandiseRequestManagementTest.php. Se actualizaron el plan maestro, el técnico, la memoria, SESSION_LOG.md y el informe vivo. En TRABAJO quedan la base SQLite del laboratorio visual, dependencias copiadas, compilación local y los scripts de preparación y prueba bajo C:/DEV/WMS_LARAVEL_PORTATIL/tmp. Esos datos son ficticios y reproducibles.

### Pruebas y validaciones

Suite general final 1.085 pruebas y 7.633 aserciones. Vite 7.3.8, 69 módulos compilados. Las 99 pruebas focalizadas iniciales cubrieron buscador, pedidos, tablas y Hoy. La suite contiene los tres casos específicos, 52 aserciones, para pedido pendiente, parcial y completo con DECA, albaranes y permisos. MySQL 8.4.13 en localhost, 77 pruebas operativas y 737 aserciones. Se excluyó únicamente la fixture PDF histórica, cuyo error SQLSTATE 22001 se reprodujo en U02.3 al intentar insertar una descripción mayor que su columna. La primera suite general simultánea encontró interferencia en el almacenamiento falso de DECA; al ejecutar la suite general con archivos temporales aislados superó todos los casos.

### Continuidad

Primera acción: habilitar el acceso de navegador al laboratorio ficticio, o acreditar manualmente ambos tamaños con el pedido local. El laboratorio se puede reconstruir en TRABAJO con C:/DEV/WMS_LARAVEL_PORTATIL/tmp/Serve-U024.ps1; el usuario de prueba es u024@example.test y usa la contraseña predeterminada de UserFactory. Verificar adaptación, enlaces a salidas, buscador, navegación desde Hoy y retorno a la tabla con filtros. Guardar capturas ficticias de escritorio y móvil. Cotejar de nuevo main y Forge. Si todas las comprobaciones se superan, integrar únicamente la rama release mediante push sin fuerza, supervisar Forge, verificar el SHA activo y probar la ficha, buscador, Hoy y tablas en producción con lectura autorizada. Mantener independientes los asuntos anteriores de colas, alias Forge y exportadores SQL.

### Prompt de continuación

DEC-001. Antes de editar, identifica CASA (D:/dev/WMS_LARAVEL) o TRABAJO (C:/DEV/WMS_LARAVEL_PORTATIL) y el origen del worktree. Lee AGENTS.md, memoria y el control 3 del informe U02.4. Comprueba carpeta, estado local, rama, remoto, último commit compartido, GitHub y Forge. Preserva los cambios ajenos y evita duplicar lo acreditado; trabaja sobre la rama de desarrollo y coteja la candidata independiente.

DEC-002. Reserva capacidad para el relevo. Registra cada avance significativo en el plan maestro, plan de ejecución, memoria, registro de sesión e informe vivo. Al 20 % prepara el relevo, al 10 % detén las modificaciones y al 5 % entrega inmediatamente el informe. Si se interrumpe el encargo guarda, verifica Git y publica el avance en desarrollo si es seguro. Si no puedes publicarlo, identifica con precisión la carpeta y cómo transferirlo. Mantén U02.4 abierta hasta verificar todos sus criterios y conserva las evidencias previas. Continúa por la aceptación visual de la candidata, luego integra, despliega y verifica solo U02.4. No iniciar U02.5.

DEC-003. Indica modelo y nivel de razonamiento adecuados en el siguiente encargo.

FIN INFORME DE RELEVO MAXIMO WMS

## Control 4 · U02.4 base reconfirmada, revisión visual solicitada · 14/12/2026 · Almacén / TRABAJO

DEC-001. TRABAJO confirmado por C:/DEV/WMS_LARAVEL_PORTATIL y el remoto maximoslu/WMS_LARAVEL. Principal en 39d4212, 41 commits detrás de main, con cambios de terceros preservados. Worktree aislado limpio y sincronizado al inicio en 74eea1c. Fetch confirma main fab0b6d y candidata a01914b. Forge muestra 85696959 como último despliegue correcto de main, SHA fab0b6d. CASA no es accesible desde este equipo.

La candidata admite avance directo desde main. Diff de nueve archivos propios y git diff --check correcto. Su aplicación, recursos y pruebas coinciden con el relevo. Se reutilizan 1.085 pruebas y 7.633 aserciones, MySQL 77/737 y Vite 69 módulos. El control 3 conserva el fallo heredado de la fixture PDF y los pendientes históricos. El laboratorio ficticio escucha en 127.0.0.1:8024, con SQLite y compilación disponibles, sin .env ni caché de configuración.

DEC-002. Se solicitó evidencia manual de escritorio y móvil a 390 px por la restricción previa del navegador integrado. El primer paso pendiente es incorporar esa evidencia y validar ambos tamaños. Tras aprobarlos, confirmar main y publicar únicamente a01914b sin fuerza, seguir Forge y verificar ficha, buscador, tablas, Hoy, documentos y expediciones en producción con lectura autorizada. Véase el prompt DEC-001, DEC-002 y DEC-003 del control 3. Avance formal 13/91. U02.5 queda fuera.

## Control 5 · U02.4 aceptación visual y publicación · 14/12/2026 · Almacén / TRABAJO

Dirección aportó tres capturas del laboratorio a distintos anchos y comunicó que las zonas mostradas eran satisfactorias. Se observaron 660 unidades solicitadas, 85 preparadas en salidas abiertas, 140 expedidas y 520 pendientes. Se aprecia adaptación a ventanas estrechas. La evidencia aportada no acredita 390 px exactos ni la totalidad de la zona inferior. Las imágenes originales quedan en el hilo de origen.

Candidata a01914ba93bc4189437bd39592ad9ee58cb387e3, mismo árbol probado de aplicación, vistas y pruebas; nueve archivos propios y diff correcto. Base remota y activa fab0b6d, Forge 85696959. Rama de relevo cfa00b7 al comienzo, checkout principal 39d4212 con cambios ajenos preservados y CASA inaccesible. Se reutilizan 1.085 pruebas y 7.633 aserciones, MySQL 77/737 y Vite 69 módulos. Siguiente control: verificar despliegue y funcionalidad en producción antes de marcar completada. Aplicar DEC-001, DEC-002 y DEC-003 del control 3.

## Control 6 · U02.4 desplegada, comprobación funcional pendiente · 14/12/2026 · Almacén / TRABAJO

GitHub recibió en main a01914ba93bc4189437bd39592ad9ee58cb387e3 por avance directo sin force push. Forge confirma ese SHA con estado Deployed en 85703679, por Push to deploy. La sesión de navegador de Codex denegó acceso a wms.maximosl.com. Se solicitó a Jorge la comprobación en lectura autenticada. Hasta recibir la evidencia no se cierra la entrega. Avance formal 13/91 (14,29 %) y U02 3/5 (60 %). Saldo comunicado al inicio 73 %, sin lectura posterior disponible.

DEC-001. TRABAJO, maximoslu/WMS_LARAVEL, principal 39d4212 con cambios ajenos preservados, worktree aislado en codex/ubika-u02-4. CASA no comprobada. Candidata y despliegue publicados. La aceptación visual del control 5 conserva el límite de ancho y zona inferior. Pruebas y compilación acreditadas en los controles 3 y 5. Se conserva documentada la incidencia PDF heredada y los pendientes históricos de infraestructura.

DEC-002. Punto exacto de relevo: verificar en producción la ficha (líneas, expediciones, documentos, DECA y cronología), buscador global, tablas y Hoy con una sesión autorizada de solo lectura y registrar el resultado sin datos de clientes. No volver a publicar main ni repetir pruebas/build si coincide el SHA. Si cumple, actualizar ambos planes, memoria, registro e informe vivo a 14/91 y U02 4/5. Aplicar el prompt DEC-001, DEC-002 y DEC-003 del control 3 con este punto de reanudación. U02.5 queda fuera.

## Control 7 · U02.4 completada con ajuste visual desplegado · 14/12/2026 · Almacén / TRABAJO

Jorge confirmó la validación funcional satisfactoria de U02.4 en producción sobre a01914b (Forge 85703679). El ajuste posterior solo modificó CSS acotado y clases en las vistas de pedido, carga y salida asociada. Ajusta márgenes interiores, bloques y campos, separa casillas, compacta acciones y permite envolver textos largos. Las rutas, los controles de los formularios y las reglas de negocio se conservan.

Suite general 1.085 pruebas y 7.633 aserciones con SQLite en memoria. Vite 7.3.8, 69 módulos compilados. Se revisó el diff de cuatro archivos. El entorno ficticio seguía disponible para inspección manual. No se repitió el acceso bloqueado del navegador. La verificación del ajuste en producción acredita el despliegue y el SHA en Forge, sin captura nueva en producción. La evidencia visual anterior conserva el límite de ancho y zona inferior. La incidencia PDF heredada y los pendientes históricos de colas, alias Forge y exportadores SQL conservan seguimiento separado.

Main y Forge 85704814 coinciden en 8d81eafb5c70f03cf95cd03c1bf477f65598ae59. Publicación por avance directo sin force push. Avance global 14/91 (15,38 %). U02 4/5 (80 %).

DEC-001. TRABAJO, maximoslu/WMS_LARAVEL. Principal 39d4212 con cambios ajenos preservados. Worktree aislado ubika-u02-4/WMS_LARAVEL. Rama de ajuste codex/ubika-u02-4-spacing, documentación en codex/ubika-u02-4. CASA no comprobada. El laboratorio ficticio, su SQLite, compilación y archivos temporales siguen locales en TRABAJO.

DEC-002. Siguiente acción para CASA: hacer fetch sin tocar cambios locales, comparar main y el despliegue 85704814, y leer este cierre publicado. No repetir el despliegue ni iniciar U02.5 sin encargo. Para continuar en otra sesión aplica DEC-001, DEC-002 y DEC-003 del control 3 con este estado como punto de partida.
