# Memoria del plan Ubika para MAXIMO

Actualización: 9 de diciembre de 2026. Fuente: instrucciones directas de Jorge en el chat de estudio y ejecución de U00.

## Documentos canónicos

- [Plan de ejecución: U00–U15 y 91 tareas](../../docs/research/UBIKA_WMS_PLAN_EJECUCION_2026-12-09.md).
- [Estudio de referencia](../../docs/research/UBIKA_WMS_ESTUDIO_2026-12-09.md).
- [Informe de U00 y continuidad](../../docs/research/UBIKA_U00_BASE_COMPROBADA_2026-12-09.md).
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
- Repositorio: `maximoslu/WMS_LARAVEL`; rama productiva `main`.
- Base remota y desplegada al comenzar U00: `c8f10b0d586a7774d48e8145b07ae5df609e76d0`.
- Carpeta original `C:/DEV/WMS_LARAVEL_PORTATIL`: estaba en `39d4212`, cuatro commits por detrás, con modificaciones previas de correo y tests. No hacer `reset`, descartar ni publicar esas modificaciones como parte de Ubika.
- Rama aislada U00: `codex/ubika-u00`; checkout `C:/Users/jorge/.codex/worktrees/ubika-u00/WMS_LARAVEL`.
- MySQL de pruebas: contenedor `maximo-ubika-u00-mysql`, solo `127.0.0.1:33307`; bases `wms_ubika_u00`, `wms_ubika_u00_tests`, `wms_ubika_u00_restore`. Solo datos ficticios. Credencial generada en archivo privado ignorado, nunca en esta memoria.

## Hallazgos que el siguiente chat debe conservar

- La versión remota ya incorpora creación idempotente de entradas, matriz CHI y reparto de palés entre ubicaciones. No desarrollar sobre la base local anterior perdiendo esas mejoras.
- Sidebar de escritorio, portal, inventario por ubicaciones, parciales, palés/picos, stock negativo controlado, importadores y trazabilidad ya existen. Evolucionarlos respetando sus reglas.
- Los estados actuales no implementan reservas generales ni todas las fases de Ubika. No presentar funcionalidades futuras como existentes.
- U00 detectó avisos previos de seguridad de PHP/dependencias. Revisar el apartado de incidencias del informe antes de desplegar mejoras funcionales. No ejecutar actualizaciones masivas automáticas.
- La exportación de backups del WMS sanea campos sensibles: por sí sola no acredita una restauración integral de credenciales/configuración. El ensayo U00 usa dump completo y documentos ficticios, no una copia real de producción.

## Próximo chat

Siguiente punto recomendado: **mantenimiento previo U00-I02–I05**, descrito en el informe, antes de U01. Forge advierte sobre PHP; las auditorías de dependencias detectaron 48 avisos PHP y 10 paquetes npm afectados. La recuperación de las muestras funciona, pero falta acreditar la copia integral real de producción y obtener salida legible de la consulta técnica de Forge. Son hallazgos previos: no se actualizaron dependencias ni el VPS en U00. Tras ese punto, continuar U01 en otro chat.
