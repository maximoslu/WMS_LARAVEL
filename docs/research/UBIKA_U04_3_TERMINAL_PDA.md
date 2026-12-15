# U04.3 · Contrato de integración del terminal PDA

## Control 1 · 15/12/2026 · Administración / TRABAJO · Hilo 1

Base de código 2fc3a60, Forge 85871771 desplegado. Cierre U04.2 publicado en 1518690. TRABAJO principal 39d4212, seis cambios versionados y archivos sin seguimiento preservados. CASA no accesible. Los otros hilos conservan ramas, archivos y servicios propios. El Hilo 1 integra y despliega. Avance formal 22/91.

DEC-001/002/003. Hilo 1 trabaja en codex/ubika-u04-3-hilo1, laboratorio u04-3-pda-h1, MySQL 127.0.0.1:33326 y Laravel local 8103. Se publica el contrato antes del código. La identidad y el terminal se coordinan por zonas de archivos distintas. Hito siguiente: construir el circuito y ejecutar pruebas sintéticas; ninguna matrícula, reserva, saldo o autorización de piloto se modifica en producción.

## Hilo 2 · Adaptador de lectura

El terminal declara un input de texto `[data-pda-scan]` y el indicador `[data-pda-scan-status]`. Lectores como teclado usan entrada nativa y Enter. Un adaptador puede entregar códigos crudos mediante `dispatchEvent(new CustomEvent('pda:scan', {detail: {raw: texto}}))` sobre el contenedor `[data-pda-terminal]`. `raw` es una cadena, conserva ceros iniciales y separadores. El consumidor actual recorta solo espacios exteriores ASCII. El evento rellena el campo y anuncia la captura; no confirma ni expide. El backend controla cuándo un código puede acompañar la confirmación. El Hilo 1 conserva la propiedad de `resources/js/pda-terminal.js` y la vista del terminal. El lector especializado puede vivir en su propio módulo sin escribir esos archivos. No se envían PIN, datos de sesión ni imágenes al adaptador.

## Hilo 3 · Panel de turno

El panel reutiliza U04.2 mediante `GET /gestion/tareas-operativas`, detalle y comandos de Administración bajo las rutas y habilitaciones existentes. Estados canónicos `pending`, `in_progress`, `paused`, `incident`, `closed`. Cliente y nave son obligatorios en la operación aunque el filtro de lista sea opcional. Incidencias del terminal registran acción `incident` y motivo en la auditoría U04.1. Asignar o reasignar usa `operational-tasks.execute` con `operation_key` y `version`. Una reasignación válida revoca la asignación del terminal. Consumir estado e identificación del responsable desde la tarea, sin exponer huellas de sesión ni PIN. No se introduce una tabla de tareas separada ni se necesita un endpoint de PDA para el panel.

## Límite del contrato

El terminal usa una sesión PDA separada del acceso administrativo. Un dispositivo aprovisionado pertenece a un cliente y una nave. La comprobación de PIN activa solo a su operario habilitado en esa pareja. La adquisición, renovación, confirmación y los recibos siguen el motor U04.2. Las confirmaciones físicas consumen comprobantes del flujo de origen; el terminal no crea movimientos ni concilia reservas. Reautenticar o reconectar requiere consultar el estado antes de continuar.

## Control 2 · 15/12/2026 17:59 Madrid · Terminal e identidad en integración

Contrato publicado en 40a52d7. El terminal usa vistas independientes, controles táctiles, captura exacta de código, recuperación y renovación U04.2. El subagente único de identidad entregó 1df553a con SQLite 5/122. Hilo 1 incorpora ese commit y conserva el aislamiento del acceso web. Siguiente acción: migración MySQL 33326, validar acciones HTTP del terminal, revisar el navegador a 390 px y ejecutar regresiones. Avance formal 22/91.

## Control 3 · 15/12/2026 18:06 Madrid · Comprobaciones antes de las suites finales

Identidad integrada en bfc5b26 (subagente 1df553a). PIN por operario y par cliente/nave, de 6 a 12 dígitos, protegido mediante HMAC de aplicación y bcrypt. La ventana de 15 minutos limita a 5 fallos por cuenta en el conjunto de terminales y 15 por dispositivo. Sesión PDA de 8 horas como máximo, además de la vigencia del navegador. La administración y el acceso PDA permanecen separados. Cerrar la sesión WMS antes de entregar el equipo. Si se rota la clave de aplicación, restablecer los PIN y aprovisionar de nuevo los navegadores necesarios.

MySQL localhost 33326: migración aplicada desde 2fc3a60, retirada vacía y reaplicación correctas. Foco inicial SQLite 21/508. Navegador local a 390 px: aprovisionamiento ficticio, acceso con PIN, asignación, instrucción con 1.800 unidades, rechazo del código ajeno, Enter sin confirmación automática y recuperación de la tarea en el segundo paso tras recargar. Mejora aplicada: la ubicación muestra también su código y los comprobantes ya consumidos no se ofrecen otra vez. Siguiente acción: suites finales, capturas, cotejar releases y promover si se cumplen los criterios. Avance formal 22/91.

## Control 4 · 15/12/2026 18:08 Madrid · Candidata verificada

SQLite general OK (1148 tests, 8668 assertions). MySQL 8.4 aislado OK (414 tests, 3519 assertions). Vite 71 módulos, Pint y diff comprobados. MySQL instalación limpia y actualización correctas. Retirada en esquema vacío y reaplicación comprobadas. Navegador a 390 px con teclado y ratón: flujo de acceso PIN, toma, rechazo de código incorrecto, confirmación sin doble envío por Enter, recarga al siguiente paso e incidencia registrada. Sin desbordamiento horizontal a 320, 390 y 768 px. Capturas ficticias de acceso, instrucción e incidencia. El gesto en hardware PDA, el piloto y las comprobaciones físicas siguen pendientes de aceptación operativa.

Cotejados main 2fc3a60 y Forge 85871771. Se promueve solo la candidata de Hilo 1. Siguiente acción: verificar activación, lote, página pública y recursos, rutas de administración y sesión PDA, worker/cola y scheduler. Confirmar en solo lectura cero dispositivos, PIN, sesiones y habilitaciones en producción, y que TI-AUTOMOTIVE conserva su excepción. Avance formal 22/91 hasta producción verificada.
