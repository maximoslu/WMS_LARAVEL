# Memoria del plan Ubika para MAXIMO

Actualización: 10 de diciembre de 2026. Fuente: instrucciones directas de Jorge y comprobaciones del mantenimiento U00.

## Documentos canónicos

- [Plan de ejecución: U00–U15 y 91 tareas](../../docs/research/UBIKA_WMS_PLAN_EJECUCION_2026-12-09.md).
- [Estudio de referencia](../../docs/research/UBIKA_WMS_ESTUDIO_2026-12-09.md).
- [Informe de U00 y continuidad](../../docs/research/UBIKA_U00_BASE_COMPROBADA_2026-12-09.md).
- [Última entrega: mantenimiento U00-I02–I05](../../docs/research/UBIKA_U00_MANTENIMIENTO_2026-12-10.md).
- [Procedimiento U00-I04: acceso, copia integral y restauración](../../docs/research/UBIKA_U00_I04_RECUPERACION_2026-12-10.md).
- [Reglas del proyecto](../../AGENTS.md).

## Forma de trabajar entre chats

1. Leer esta memoria, la entrega pedida y el informe de la última entrega.
2. Comprobar GitHub/Forge y el estado local actual: las versiones registradas aquí son fotografías, no garantías de actualidad.
3. Ejecutar únicamente el punto pedido y sus requisitos necesarios, preservando trabajos ajenos.
4. Probar reglas de inventario y concurrencia con MySQL aislado. No usar operaciones reales como datos de prueba.
5. Publicar los cambios de software por GitHub → Forge y verificar su resultado; no pedir otra autorización genérica.
6. Actualizar las casillas con evidencia real, el informe y esta memoria. Terminar indicando qué debe pedir Jorge en el nuevo chat.
7. No iniciar automáticamente la siguiente entrega. No crear un nuevo chat por la mera intención de abrirlo después.

## Estado de ejecución

- **U00: completado y publicado.** 1.047 tests de suite completa, 267 regresiones MySQL y 10 pruebas de concurrencia; 75 migraciones en vacío y restauración coincidente de 46 tablas/2 documentos. Commit `44c07f21e85019d5d765400b20b0cb7acb3712a5`, Forge `85311163` **Deployed** con el mismo SHA, log terminado y acceso web recargado sin errores de consola. La anotación posterior de cierre es solo documental. Consultar el informe para límites y mantenimiento pendiente.
- U01–U15: pendientes; ninguna mejora funcional de esas entregas se considera implementada.
- **U00-I02, I03 e I05 completados y desplegados.** PHP CLI/FPM 8.4.28, Laravel 12.76.0, Carbon 3.15.2; auditorías Composer y npm sin avisos en la comprobación del 10/12. Suite final: 1.050 tests / 6.851 assertions; MySQL: 267 / 1.412; concurrencia: 10 / 91. Código final `3bf5987748bd8052c6c8da9b9290a47a4300b75f`, Forge `85347920` **Deployed**; publicación inicial `ce3ba22`, Forge `85347437`. El cierre documental posterior es solo documentación.
- **U00-I04 abierto/bloqueado:** existe exportación diaria saneada, pero falta copia integral externa y restauración real. Forge no habilita backups en el plan actual; no se dispone de ubicación de una copia externa ni acceso SSH configurado en esta sesión. No dar por recuperable producción a partir de las muestras ficticias.
- Diagnóstico de solo lectura disponible: `php8.4 artisan wms:maintenance:status`. Comando Forge `15265348`: PHP 8.4.28, Laravel 12.76.0, MySQL 8.4.9, production/debug=false, 75 migraciones sin pendientes, cola sin trabajos pendientes ni fallidos. Copia ID 591 del 10/12 02:30:05 UTC, JSON saneado existente; ninguna full-system. La salida de Forge puede aparecer con retraso.
- Checkout de mantenimiento: `C:/Users/jorge/.codex/worktrees/ubika-maintenance/WMS_LARAVEL`, rama `codex/ubika-maintenance`. Los cambios de correo/tests de la carpeta original se conservan; no incorporarlos a esta entrega. Evidencias privadas copiadas a `storage/app/private/u00-maintenance` de la carpeta original.
- Repositorio: `maximoslu/WMS_LARAVEL`; rama productiva `main`.
- Base remota y desplegada al comenzar U00: `c8f10b0d586a7774d48e8145b07ae5df609e76d0`.
- Carpeta original `C:/DEV/WMS_LARAVEL_PORTATIL`: estaba en `39d4212`, cuatro commits por detrás, con modificaciones previas de correo y tests. No hacer `reset`, descartar ni publicar esas modificaciones como parte de Ubika.
- Rama aislada U00: `codex/ubika-u00`; checkout `C:/Users/jorge/.codex/worktrees/ubika-u00/WMS_LARAVEL`.
- MySQL de pruebas: contenedor `maximo-ubika-u00-mysql`, solo `127.0.0.1:33307`; bases `wms_ubika_u00`, `wms_ubika_u00_tests`, `wms_ubika_u00_restore`. Solo datos ficticios. Credencial generada en archivo privado ignorado, nunca en esta memoria.

## Hallazgos que el siguiente chat debe conservar

- La versión remota ya incorpora creación idempotente de entradas, matriz CHI y reparto de palés entre ubicaciones. No desarrollar sobre la base local anterior perdiendo esas mejoras.
- Sidebar de escritorio, portal, inventario por ubicaciones, parciales, palés/picos, stock negativo controlado, importadores y trazabilidad ya existen. Evolucionarlos respetando sus reglas.
- Los estados actuales no implementan reservas generales ni todas las fases de Ubika. No presentar funcionalidades futuras como existentes.
- Los avisos de PHP/dependencias detectados en U00 fueron atendidos en el mantenimiento del 10/12. Renovar auditorías en futuras entregas; no ejecutar actualizaciones masivas automáticas.
- La exportación de backups del WMS sanea campos sensibles: por sí sola no acredita una restauración integral de credenciales/configuración. El ensayo U00 usa dump completo y documentos ficticios, no una copia real de producción.

## Próximo chat

Preparación de U00-I04 realizada: acceso preferido SSH/SFTP existente al usuario del sitio `forge` en `wms-production`; no hay clave local ni agente activo. Falta indicar una clave existente/custodio o autorizar un acceso temporal concreto, y acordar destino cifrado de MAXIMO. No pedir secretos en el chat. La aplicación sustituye/borra documentos: medir volumen y coordinar una ventana breve de escritores para un corte coherente DB+archivos; no prometer copia integral consistente sin esta comprobación. El procedimiento enlazado incluye aislamiento de red antes de arrancar la restauración y separación de configuración productiva. No se ha hecho extracción, pausa ni restauración real en esta preparación. U00-I04 sigue abierto y U01 no iniciado.

Siguiente punto: **cerrar únicamente U00-I04 antes de U01**. Identificar la copia integral externa y su custodio, o el acceso autorizado para generarla y transferirla cifrada a un destino de MAXIMO. Debe incluir dump MySQL completo, documentos privados y configuración/APP_KEY fuera de Git. Restaurarla en entorno aislado sin correo, colas ni integraciones activas, y comprobar integridad y adjuntos. No es obligatorio contratar el plan superior de Forge. No crear accesos nuevos ni publicar archivos privados para sortear el bloqueo. Actualizar evidencias y detenerse al cerrar este punto; Jorge abrirá otro chat para U01.
