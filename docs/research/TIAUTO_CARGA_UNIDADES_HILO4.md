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
