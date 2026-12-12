# Memoria de trabajo de MAXIMO WMS

## Continuidad vigente de U01 · CASA · 12/12/2026

U01 autorizada y bloqueada hasta recuperar los cambios técnicos de TRABAJO: `c1f973a` solo contiene documentación. Consultar primero `docs/research/UBIKA_U01_DISENO_2026-12-12.md`, control 2 y prompt. Los estados de U01 sin iniciar posteriores en este archivo son históricos.

Aplicar DEC-001 y DEC-002 reforzada de AGENTS.md: publicar control inicial antes de código, actualizar tras cada avance y como máximo cada diez minutos efectivos cuando sea posible; publicar antes de suites, builds, revisiones largas y despliegues. Incluir hora Madrid, área/equipo/usuario, tarea, rama/commit, archivos, completado/pendiente, pruebas, cambios no publicados, bloqueos, primera acción y prompt autónomo. Reservar recursos para guardar/publicar relevo sin esperar aviso; parciales solo en desarrollo. No recrear cambios ausentes ni iniciar U02.

## Proyecto activo

| Nombre | Contexto |
|---|---|
| MAXIMO WMS | Laravel + MySQL; monolito modular; producción mediante GitHub → Forge → servidor |
| Plan Ubika | Evolución U00–U15 para aproximar interfaz y operativa a Ubika; solo español |

Leer [AGENTS.md](AGENTS.md) y [memoria del plan Ubika](memory/projects/ubika-maximo.md) antes de continuar esta evolución. El estado detallado vive en esos documentos, no en el historial del chat.

**U00 cerrada el 12/12/2026.** Copia integral cifrada y restauración aislada verificadas. El 12/12/2026 a las 19:59:43 de Madrid se verificó la coincidencia de la clave y el responsable confirmó su custodia independiente del PC. Publicaciones documentales verificadas el 12/12 en GitHub y Forge, `483c0ff` en `85595951` y `b1afb6e` en `85596098`. Revisión 3.2 publicada en `dfbd80b`, Forge `85615858` verificado. El informe de relevo identifica el commit de esta revisión y su despliegue. Jorge confirmó además el acceso desde otro dispositivo. U01 sigue sin iniciar.

**Relevo CASA / TRABAJO.** Revisar el último informe de Administración y Almacén, identificar carpeta y rama, actualizar las referencias de GitHub y cotejar el commit compartido con Forge antes de modificar archivos. Conservar los cambios locales y aislar el trabajo sobre la base correcta. CASA sigue sin comprobar. En TRABAJO quedaron seis archivos de correo y pruebas al margen de esta entrega.

## Preferencias de Jorge

- Una entrega del plan por chat. Al terminar, guardar evidencias, actualizar el plan y dejar el siguiente paso; Jorge abrirá el próximo chat.
- Cambios seguros y comprobados: la aplicación ya está en producción. No prometer riesgo cero.
- Conservar operaciones existentes de todos los clientes, incluidos Friesland, Edelvives y TI Automotive.
- Completar los cambios de software con pruebas y GitHub → Forge → verificación de producción, según autorización permanente. No editar código directamente en el servidor.
- No mezclar cambios pendientes de otros trabajos ni versionar secretos.
- Sin multidioma. La referencia de Ubika se implementa con código y marca propios de MAXIMO.
- Iniciar todo encargo con el protocolo de relevo del [plan maestro](MAXIMO_WMS_Plan_Ubika_2026-12-12.md). Mantener el hilo maestro de WMS · Administración y Almacén como referencia de acuerdos.

## DEC-002 · Continuidad obligatoria

Aplicar la norma completa de AGENTS.md y del plan maestro. Registrar cada avance significativo, reservar recursos para el relevo y publicar avances incompletos solo en rama de desarrollo. [Registro U01](docs/research/UBIKA_U01_DISENO_2026-12-12.md).
