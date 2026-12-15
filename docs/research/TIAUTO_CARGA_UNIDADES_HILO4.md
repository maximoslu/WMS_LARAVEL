# Hilo 4 · Carga por unidades

## 15/12/2026 17:56 Madrid · Administración / TRABAJO

DEC-001. Checkout principal C:/DEV/WMS_LARAVEL_PORTATIL en 39d4212, 73 commits detrás de GitHub. Seis cambios versionados y archivos sin seguimiento preexistentes preservados. CASA no accesible. GitHub main 2fc3a60 y Forge 85871771 Deployed cotejados en vivo. Último cierre Ubika U04.2, 22/91. Rama independiente codex/tiauto-carga-hilo4 desde 2fc3a60, enlazada al chat. MySQL 8.4.13 propio en 127.0.0.1:33447, base wms_hilo4_test. Expediente compartido actualizado para Hilo 1.

DEC-002. Punto inicial publicado antes de implementar. La prioridad de Hilo 4 no transfiere automáticamente la exclusividad de main. Primero revisar la confirmación y aplicación del stock, después validar la candidata fuera de producción. Mantener el momento de expedición, respetar reservas y rotación, y preservar las cargas anteriores. Ninguna prueba funcional ejecutada todavía. DEC-003. Encargo de Dirección con GPT-6.2 Sol y razonamiento alto.

## Prompt de continuación

DEC-001. Identifica CASA (D:/dev/WMS_LARAVEL) o TRABAJO (C:/DEV/WMS_LARAVEL_PORTATIL) y el origen del worktree. Lee el expediente de relevo de Administración y Almacén, comprueba los pendientes, remoto, rama, HEAD, GitHub y Forge, y conserva los trabajos ajenos. Comprueba el laboratorio propio.

DEC-002. Tras cada avance significativo actualiza expediente compartido, SESSION_LOG.md, memoria y este informe. Reserva capacidad para el relevo, publica puntos seguros en la rama, documenta pruebas, tareas pendientes y primera acción. Mantén fuera de main el trabajo incompleto y entrega un prompt autónomo si se interrumpe.

DEC-003. Hilo 4 urgente, Administración, razonamiento alto. Continúa en codex/tiauto-carga-hilo4 desde la última evidencia publicada. Confirma la exclusividad con Hilo 1 antes de promover. El pedido real se consulta únicamente en lectura. No iniciar U04.3 desde este hilo.

## 15/12/2026 18:03 Madrid · Implementación pendiente de validación

El formulario de pedido agrupa las líneas unitarias por referencia y precarga lo pendiente al iniciar. Tras guardar un parcial conserva la cantidad confirmada. La confirmación asigna existencias elegibles con FIFO/FEFO o ID ascendente. Registra la diferencia de TI-AUTOMOTIVE al enviar. Las cantidades de preparación no modifican saldo. La migración aditiva identifica asignaciones contables y el albarán evita atribuirles lotes físicos. Las partidas con identidad protegida mantienen su integridad. Cambios en controlador, petición, modelo, flujo de carga/stock, rotación, Vite, vistas y prueba focalizada. Pendientes pruebas, captura y exclusividad de main. Primera acción exacta: ejecutar focalizadas, MySQL del Hilo 4 y suite general con el bootstrap de laboratorio basado en migrate aditivo.

## 15/12/2026 18:10 Madrid · Validación y cambio de base

Foco SQLite 27/361 superado, incluidas las comprobaciones de albarán y compatibilidad. Captura en laboratorio 8104, lectura y edición de 1.800 a 1.100, 700 pendientes, sin enviar. GitHub main ac7c47f y Forge 85874218 Deployed cotejados después de la publicación de U04.3 por Hilo 1. Incorporar esa base al Hilo 4 y repetir la suite, MySQL y build. El expediente compartido pide constancia de la ventana exclusiva. Siguiente acción: cerrar validación sobre ac7c47f y cotejar el estado de integración.

## 15/12/2026 18:16 Madrid · Cierre verificado

Administración / TRABAJO. Candidata ac1b7dc7e753474de31002ec9c715cec17a6495d, rama codex/tiauto-carga-hilo4. La base U04.3 ac7c47f quedó incluida. El cierre de Hilo 1 se comprobó en el expediente y se registró la ventana de Hilo 4. Hilos 2 y 3 conservaron sus ramas. Forge no mostraba otro despliegue en curso. Main recibió solo el avance rápido de la candidata.

[GitHub main ac1b7dc](https://github.com/maximoslu/WMS_LARAVEL/commit/ac1b7dc7e753474de31002ec9c715cec17a6495d) y [Forge 85874659](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85874659) verificados. El log confirma migración aditiva aplicada, Vite 71 módulos, activación y señal de reinicio de workers. El pedido de producción se abrió en lectura y las seis referencias unitarias tenían un solo campo precargado por referencia y cero selectores manuales. La referencia de 1.800 unidades mostró 0 cargadas, 1.800 pendientes y valor inicial 1.800. No se guardó ni se confirmó el pedido de producción durante la comprobación.

Validación sobre la revisión desplegada: SQLite general 1.155 pruebas y 8.758 aserciones; SQLite focalizada 16/208; MySQL 8.4.13 160/1.742, incluidas rotación, reservas, casos de reparto, déficit, aislamiento multicliente y regresiones de U04.3. La migración sobre un pedido sintético previo conservó 600 unidades preparadas, la fecha y la asignación, 1.300 unidades registradas y cero movimientos. Build Vite 71 módulos. git diff --check correcto. Pint ampliado señaló diferencias de estilo en varios PHP. La primera suite concurrente con almacenamiento compartido registró interferencia de ficheros DECA; la suite final usó almacenamiento propio y pasó. La captura ficticia muestra el campo con 1.800; al editar a 1.100 el navegador mostró 700 pendientes.

Las partidas se ordenan con la política FIFO/FEFO configurada y, en ausencia de ella, por ID ascendente. Se conserva la protección de series, matrículas, reservas y lotes expresamente solicitados. El déficit permitido se aplica solo al enviar y solo a TI-AUTOMOTIVE. U04.3 conserva su avance formal.

TRABAJO principal C:/DEV/WMS_LARAVEL_PORTATIL en 39d4212 con seis cambios versionados y demás pendientes ajenos preservados. CASA local no accesible. Los registros de consola y las bases sintéticas permanecen en el laboratorio de TRABAJO. El código y las pruebas están publicados. Primera acción para CASA: hacer fetch preservando el checkout, cotejar ac1b7dc y Forge 85874659 y consultar este informe. Administración y Almacén operan el pedido por su circuito habitual.

## Prompt para el próximo chat

DEC-001. Identifica CASA (D:/dev/WMS_LARAVEL) o TRABAJO (C:/DEV/WMS_LARAVEL_PORTATIL) y el origen del worktree. Lee el último relevo de Administración y Almacén. Comprueba los pendientes, remoto, rama, HEAD, GitHub y Forge. Conserva los cambios ajenos y valida cualquier laboratorio antes de usarlo.

DEC-002. Tras cada avance significativo actualiza el expediente compartido, SESSION_LOG.md, la memoria y el registro de la entrega. Reserva capacidad para el relevo, publica puntos seguros en la rama, documenta pruebas, tareas pendientes y primera acción. Mantén fuera de main el trabajo incompleto y entrega un prompt autónomo si se interrumpe.

DEC-003. Carga unitaria Hilo 4 cerrada y verificada en main ac1b7dc y Forge 85874659. Lee el cierre en codex/tiauto-carga-hilo4, comprueba el SHA antes de otra entrega y conserva las ramas de U04. La aceptación en PDA y el siguiente encargo corresponden a su hilo. No repetir movimientos ni pruebas sobre pedidos reales.
