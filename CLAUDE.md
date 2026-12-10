# Memoria de trabajo de MAXIMO WMS

## Proyecto activo

| Nombre | Contexto |
|---|---|
| MAXIMO WMS | Laravel + MySQL; monolito modular; producción mediante GitHub → Forge → servidor |
| Plan Ubika | Evolución U00–U15 para aproximar interfaz y operativa a Ubika; solo español |

Leer [AGENTS.md](AGENTS.md) y [memoria del plan Ubika](memory/projects/ubika-maximo.md) antes de continuar esta evolución. El estado detallado vive en esos documentos, no en el historial del chat.

Estado 10/12/2026: U00-I02, I03 e I05 desplegados y verificados. U00-I04 sigue abierto por falta de copia integral externa y ensayo de recuperación real. Próximo chat: cerrar U00-I04; no iniciar U01. Ver el informe enlazado desde la memoria.

U00-I04 ya tiene procedimiento de acceso/extracción/restauración enlazado en la memoria. Falta acceso SSH/SFTP existente o custodio, destino cifrado y ventana de coherencia; todavía no se han copiado datos reales.

## Preferencias de Jorge

- Una entrega del plan por chat. Al terminar, guardar evidencias, actualizar el plan y dejar el siguiente paso; Jorge abrirá el próximo chat.
- Cambios seguros y comprobados: la aplicación ya está en producción. No prometer riesgo cero.
- Conservar operaciones existentes de todos los clientes, incluidos Friesland, Edelvives y TI Automotive.
- Completar los cambios de software con pruebas y GitHub → Forge → verificación de producción, según autorización permanente. No editar código directamente en el servidor.
- No mezclar cambios pendientes de otros trabajos ni versionar secretos.
- Sin multidioma. La referencia de Ubika se implementa con código y marca propios de MAXIMO.
