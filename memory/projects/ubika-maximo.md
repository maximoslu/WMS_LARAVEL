# Memoria del plan Ubika para MAXIMO

Actualización del 12 de diciembre de 2026. Se conservan las decisiones de U00, el desarrollo propio de MAXIMO en español y la prioridad de continuidad productiva.

## Documentos canónicos

- **Referencia principal** · [Índice maestro Ubika, revisión 3.1](../../MAXIMO_WMS_Plan_Ubika_2026-12-12.md). Jorge lo designó para las 91 tareas, los criterios de cierre, los 18 casos de aceptación y la coordinación entre Administración y Almacén. Los informes técnicos posteriores con evidencia actualizan los estados.
- [Plan de ejecución: U00–U15 y 91 tareas](../../docs/research/UBIKA_WMS_PLAN_EJECUCION_2026-12-09.md).
- [Estudio de referencia](../../docs/research/UBIKA_WMS_ESTUDIO_2026-12-09.md).
- [Informe de U00 y continuidad](../../docs/research/UBIKA_U00_BASE_COMPROBADA_2026-12-09.md).
- [Mantenimiento U00-I02–I05](../../docs/research/UBIKA_U00_MANTENIMIENTO_2026-12-10.md).
- [Copia real U00-I04 del 11/12](../../docs/research/UBIKA_U00_I04_COPIA_REAL_2026-12-11.md).
- [Última entrega U00-I04: restauración real validada](../../docs/research/UBIKA_U00_I04_RESTAURACION_2026-12-11.md).
- [Procedimiento U00-I04: acceso, copia integral y restauración](../../docs/research/UBIKA_U00_I04_RECUPERACION_2026-12-10.md).
- [Reglas del proyecto](../../AGENTS.md).

## Forma de trabajar entre chats

**DEC-001 · 12/12/2026.** Cada prompt para Codex debe empezar por el bloque de relevo del índice maestro, también en correcciones y reanudaciones. CASA corresponde a `D:\dev\WMS_LARAVEL` y TRABAJO a `C:\DEV\WMS_LARAVEL_PORTATIL`. El rol y el equipo son independientes. Revisar el último informe de ambas áreas y evitar duplicar tareas. Antes de trabajar, comprobar la carpeta, cambios pendientes, rama, remoto, commit compartido, GitHub y Forge. Aislar el trabajo sobre la base correcta, sin descartar cambios ni asumir sincronización. Al terminar, devolver equipo, rama, commit publicado, estado de Forge, pendientes solo locales y siguiente acción para el otro equipo.

El 12/12 se comprobó la base inicial de TRABAJO. La carpeta principal estaba en `39d4212`, 11 commits detrás de `origin/main`. GitHub y Forge coincidían en `ef5508e`, despliegue `85400660`. Se utilizó `codex/ubika-maintenance`. No consta una publicación más reciente desde CASA en las referencias revisadas. No se puede deducir el estado local de CASA.

1. Leer esta memoria, la entrega pedida y el informe de la última entrega.
2. Comprobar GitHub/Forge y el estado local actual: las versiones registradas aquí son fotografías, no garantías de actualidad.
3. Ejecutar únicamente el punto pedido y sus requisitos necesarios, preservando trabajos ajenos.
4. Probar reglas de inventario y concurrencia con MySQL aislado. No usar operaciones reales como datos de prueba.
5. Publicar los cambios de software por GitHub → Forge y verificar su resultado; no pedir otra autorización genérica.
6. Actualizar las casillas con evidencia real, el informe y esta memoria. Terminar indicando qué debe pedir Jorge en el nuevo chat.
7. No iniciar automáticamente la siguiente entrega. No crear un nuevo chat por la mera intención de abrirlo después.

## Estado de ejecución

- **5 de 91 tareas terminadas. U00 base completada y publicada. Copia y restauración verificadas. Sigue pendiente acreditar la custodia independiente de la clave.** 1.047 tests de suite completa, 267 regresiones MySQL y 10 pruebas de concurrencia, 75 migraciones en vacío y restauración coincidente de 46 tablas/2 documentos. Commit `44c07f21e85019d5d765400b20b0cb7acb3712a5`, Forge `85311163` **Deployed** con el mismo SHA, log terminado y acceso web recargado sin errores de consola. La anotación posterior de cierre es solo documental. Consultar el informe para límites y mantenimiento pendiente.
- U01–U15: pendientes; ninguna mejora funcional de esas entregas se considera implementada.
- **U00-I02, I03 e I05 completados y desplegados.** PHP CLI/FPM 8.4.28, Laravel 12.76.0, Carbon 3.15.2; auditorías Composer y npm sin avisos en la comprobación del 10/12. Suite final: 1.050 tests / 6.851 assertions; MySQL: 267 / 1.412; concurrencia: 10 / 91. Código final `3bf5987748bd8052c6c8da9b9290a47a4300b75f`, Forge `85347920` **Deployed**; publicación inicial `ce3ba22`, Forge `85347437`. El cierre documental posterior es solo documentación.

- **U00-I04.** Custodia independiente pendiente. El intento anterior se canceló y no consta una comprobación válida posterior. La copia cifrada externa se contrastó el 12/12 con la huella privada del 11/12. El laboratorio aislado recuperó las 46 tablas y 20.257 filas, sin huérfanos en 79 relaciones. Coincidieron 233 archivos y se comprobaron siete respuestas HTTP. Laboratorio cerrado y acceso temporal retirado. Consultar el informe de restauración.
- U00-I01 conserva los seis archivos de correo y pruebas de la carpeta principal. No integrarlos en el mantenimiento.
- Diagnóstico de consulta disponible en Forge mediante `php8.4 artisan wms:maintenance:status`. Revisar también el calendario y el proceso de cola.

## Hallazgos que el siguiente chat debe conservar

- La versión remota ya incorpora creación idempotente de entradas, matriz CHI y reparto de palés entre ubicaciones. No desarrollar sobre la base local anterior perdiendo esas mejoras.
- Sidebar de escritorio, portal, inventario por ubicaciones, parciales, palés/picos, stock negativo controlado, importadores y trazabilidad ya existen. Evolucionarlos respetando sus reglas.
- Los estados actuales no implementan reservas generales ni todas las fases de Ubika. No presentar funcionalidades futuras como existentes.
- Los avisos de PHP/dependencias detectados en U00 fueron atendidos en el mantenimiento del 10/12. Renovar auditorías en futuras entregas; no ejecutar actualizaciones masivas automáticas.
- La exportación de backups del WMS sanea campos sensibles: por sí sola no acredita una restauración integral de credenciales/configuración. El ensayo inicial U00 usó datos ficticios. El 11/12 se añadió copia real de producción y restauración aislada verificada; ver informe U00-I04.

### Evidencias de la publicación del 12/12/2026

- GitHub `main` y [Forge 85595951](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85595951) coincidieron en `483c0ff`. Los ocho documentos de U00 se publicaron sin cambios de código ni de esquema. Compilación y activación terminadas, sin migraciones pendientes y con señal de reinicio de la cola.
- [Diagnóstico 15363540](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15363540) a las 12:06 de Madrid. Producción sin mantenimiento ni depuración, PHP 8.4.28, Laravel 12.76.0 y MySQL 8.4.9. Se contaron 75 migraciones aplicadas, 0 pendientes, 0 trabajos en cola y 0 fallidos. Exportación diaria saneada completada el 12/12 a las 02:30 UTC, archivo presente. La copia integral del 11/12 es independiente de esta exportación.
- Worker activo y programador instalado cada minuto. El [calendario 15363562](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15363562) confirmó las cinco tareas de alertas, instantáneas de stock, copia diaria y las dos limpiezas. El listado permite comprobar la programación, sin acreditar todas las ejecuciones pasadas.
- Formulario de acceso y página de salud disponibles. No se inició una sesión de negocio ni se ejecutaron tareas manualmente. Se cotejaron las 91 tareas, los 16 criterios de cierre y los 18 casos de aceptación. Las series de pruebas de software indicadas arriba corresponden a las fechas originales.

## Publicación y próximo chat

La publicación documental `483c0ffc178defe194e9e92f25b6a4fcc401344e` quedó verificada en Forge `85595951` el 12/12. El registro de resultados posterior se identifica en el informe de relevo.

**Relevo CASA / TRABAJO.** Revisar el último informe de Administración y Almacén, identificar carpeta y rama, actualizar las referencias de GitHub y cotejar el commit compartido con Forge antes de modificar archivos. Conservar los cambios locales y aislar el trabajo sobre la base correcta. CASA sigue sin comprobar. En TRABAJO quedaron seis archivos de correo y pruebas al margen de esta entrega.

En TRABAJO, verificar la clave desde la copia independiente con el asistente privado de recuperación. Para comprobar un nuevo intento, revisar los resultados locales con fecha, conservar el historial y exigir que la verificación, coincidencia de copia y declaración de custodia sean verdaderas en el mismo registro. Registrar únicamente el resultado y la fecha. Conservar los intentos previos. En CASA, no deducir la custodia por la existencia del archivo maestro. No iniciar U01.

No repetir la ventana de mantenimiento, la captura, la restauración ni el alta de SSH para este cierre. Los archivos de recuperación, sus verificaciones y los asistentes quedan exclusivamente bajo custodia privada. Si el trabajo se retoma en otro equipo, comprobar que el commit compartido está disponible antes de editar el plan.
