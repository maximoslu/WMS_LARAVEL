# Memoria de trabajo de MAXIMO WMS

## Proyecto activo

| Nombre | Contexto |
|---|---|
| MAXIMO WMS | Laravel + MySQL; monolito modular; producción mediante GitHub → Forge → servidor |
| Plan Ubika | Evolución U00–U15 para aproximar interfaz y operativa a Ubika; solo español |

Leer [AGENTS.md](AGENTS.md) y [memoria del plan Ubika](memory/projects/ubika-maximo.md) antes de continuar esta evolución. El estado detallado vive en esos documentos, no en el historial del chat.

**Seguimiento del 12/12/2026.** Copia y restauración verificadas. Sigue pendiente acreditar la custodia independiente de la clave. La publicación de esta revisión se verifica comparando el commit de GitHub con el despliegue de Forge y el informe de retorno del 12/12. No dar por verificado el despliegue solo por tener este documento.

**Relevo CASA / TRABAJO.** Revisar el último informe de Administración y Almacén, identificar carpeta y rama, actualizar las referencias de GitHub y cotejar el commit compartido con Forge antes de modificar archivos. Conservar los cambios locales y aislar el trabajo sobre la base correcta. CASA sigue sin comprobar. En TRABAJO quedaron seis archivos de correo y pruebas al margen de esta entrega.

## Preferencias de Jorge

- Una entrega del plan por chat. Al terminar, guardar evidencias, actualizar el plan y dejar el siguiente paso; Jorge abrirá el próximo chat.
- Cambios seguros y comprobados: la aplicación ya está en producción. No prometer riesgo cero.
- Conservar operaciones existentes de todos los clientes, incluidos Friesland, Edelvives y TI Automotive.
- Completar los cambios de software con pruebas y GitHub → Forge → verificación de producción, según autorización permanente. No editar código directamente en el servidor.
- No mezclar cambios pendientes de otros trabajos ni versionar secretos.
- Sin multidioma. La referencia de Ubika se implementa con código y marca propios de MAXIMO.
- Iniciar todo encargo con el protocolo de relevo del [plan maestro](MAXIMO_WMS_Plan_Ubika_2026-12-12.md). Mantener el hilo maestro de WMS · Administración y Almacén como referencia de acuerdos.
