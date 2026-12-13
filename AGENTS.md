# AGENTS

## Contexto del proyecto

- Stack principal: Laravel + MySQL
- Entorno de despliegue: Laravel Forge sobre VPS
- Proyecto: WMS multicliente para MAXIMO
- Clientes iniciales previstos: Friesland y Edelvives

## Reglas de trabajo para Codex

1. No modificar producción directamente.
2. No incluir secretos, claves, contraseñas ni credenciales reales en el repositorio.
3. Mantener `.env` fuera de control de versiones.
4. Usar migraciones para cualquier cambio de base de datos.
5. Escribir tests al implementar nuevos módulos o reglas de negocio.
6. Mantener el código claro, mantenible y alineado con convenciones de Laravel.
7. Priorizar compatibilidad con despliegue en Forge.
8. Evitar introducir complejidad de negocio antes de la fase correspondiente del roadmap.
9. Preferencia permanente de Jorge: completar los cambios solicitados con su despliegue en producción mediante GitHub -> Forge -> servidor, sin pedir otra confirmación, salvo que indique expresamente lo contrario. Ejecutar las comprobaciones pertinentes y verificar el despliegue y el resultado en producción antes de dar el trabajo por terminado. No dejar los cambios solo en local. Esta autorización no implica editar código directamente en producción; si existe un bloqueo real, comunicarlo claramente.
10. Plan Ubika: leer `memory/projects/ubika-maximo.md` al comenzar un chat relacionado con esta evolución y seguir los enlaces al plan y a la última entrega. Preferencia de Jorge (09/12/2026): ejecutar una entrega U00–U15 por chat, actualizar tareas y evidencias al terminar, y dejar una instrucción concreta para el siguiente chat. No comenzar automáticamente la siguiente entrega ni crear otro chat sin que Jorge lo pida. Priorizar estabilidad de producción; comprobar la versión remota, aislar cambios previos, probar fuera de producción y no marcar como terminado lo que no se haya verificado.

## Criterios técnicos

- Base de datos principal: MySQL
- Punto de entrada web: `public/`
- Despliegue esperado: GitHub -> Forge -> servidor
- Las decisiones de arquitectura deben favorecer un monolito modular y evolutivo

## DEC-002 · Continuidad obligatoria · 12/12/2026

### Refuerzo permanente de continuidad

Antes de modificar código, localizar y actualizar el informe vivo versionado de la entrega; para U01 es `docs/research/UBIKA_U01_DISENO_2026-12-12.md`. Reutilizarlo, sin duplicar documentos. Publicar un punto de control inicial en la rama de desarrollo. Actualizarlo tras cada avance significativo y como máximo cada diez minutos de trabajo efectivo cuando sea posible. Actualizar y publicar otro punto antes de pruebas prolongadas, builds, revisiones extensas o despliegues. Guardar avances parciales mediante commits seguros en la rama de desarrollo, nunca código incompleto en main ni en producción.

Cada punto debe incluir fecha y hora de Madrid, usuario/área/equipo, entrega/subtarea, rama y último commit, archivos modificados, trabajo completado y pendiente, pruebas/resultados, cambios no publicados, bloqueos/limitaciones, primera acción exacta del siguiente usuario y prompt autónomo actualizado. El prompt comienza por DEC-001 e incluye DEC-002 reforzada. Mantenerlo preparado en todo momento. No depender de avisos de agotamiento: ante proximidad visible a límites, detener el desarrollo y reservar recursos para documentar, guardar, publicar de forma segura y emitir el relevo. Si la plataforma interrumpe el chat, el último control debe poder localizarse en GitHub sin mensaje final.

La continuidad entre Administración y Almacén, CASA y TRABAJO, cuentas y sesiones prevalece sobre intentar terminar una implementación con recursos insuficientes. Aplicar DEC-001 antes de modificar archivos.

1. Controlar el contexto y los límites de uso que sean visibles. Reservar capacidad para guardar y documentar el estado y entregar el relevo. No afirmar que se conocen créditos o límites que la plataforma no expone.
2. Después de cada avance significativo, actualizar el resumen compartido, SESSION_LOG.md, la memoria técnica y el registro de la entrega. Registrar trabajo realizado, archivos modificados, decisiones, pruebas, resultados, pendientes y primera acción del siguiente usuario.
3. Ante proximidad conocida al límite de contexto, tokens, créditos o disponibilidad, detener nuevas modificaciones en un punto seguro y priorizar el relevo.
4. Si el encargo queda interrumpido, guardar el trabajo, comprobar Git, identificar archivos y cambios pendientes, preservar íntegramente trabajos ajenos y publicar el avance parcial en una rama de desarrollo identificada cuando sea seguro y esté autorizado. Nunca incorporar código incompleto en main ni desplegarlo.
5. Si no puede publicarse, indicar qué queda exclusivamente local, su carpeta exacta y cómo transferirlo. Actualizar los documentos de continuidad y generar el informe completo con la capacidad restante. Una interrupción no cierra la tarea.
6. No declarar completado lo inconcluso, exigir al siguiente usuario que reconstruya por suposición, repetir operaciones acreditadas, publicar secretos o datos de producción, ni comenzar otra entrega automáticamente.
7. Todo prompt de continuación comienza con DEC-001 e incorpora esta misma DEC-002. Dejar un prompt autónomo con el punto exacto de reanudación.

### Informe obligatorio en caso de interrupción

INICIO INFORME DE RELEVO MAXIMO WMS

Fecha y hora de Madrid
Usuario o área
Equipo de origen CASA / TRABAJO
Entrega y subtarea
Motivo de interrupción

ESTADO GENERAL

Objetivo original
Trabajo completado, parcialmente completado y pendiente
Criterios de aceptación satisfechos y pendientes

ESTADO TÉCNICO

Carpeta utilizada y repositorio
Rama de desarrollo y commit de partida
Último commit local y último commit publicado
Estado de GitHub y Forge
Archivos modificados
Cambios sin commit y sin publicar
Trabajo disponible únicamente en local
Cambios ajenos preservados

PRUEBAS Y VALIDACIONES

Pruebas realizadas y resultados
Pruebas pendientes y estado del build
Errores detectados, limitaciones y riesgos pendientes

CONTINUIDAD

Decisiones adoptadas y documentación actualizada
Archivos que debe consultar el siguiente usuario
Punto exacto donde se ha detenido el trabajo
Primera acción del siguiente usuario
Instrucciones para continuar
Acciones que no deben repetirse
Bloqueos reales

PROMPT DE CONTINUACIÓN

Incluir un prompt autónomo que comience por el protocolo CASA/TRABAJO DEC-001 e incorpore DEC-002, con la tarea pendiente y su estado verificable.

FIN INFORME DE RELEVO MAXIMO WMS


### DEC-002 · Umbrales de relevo obligatorio · 13/12/2026

Publicar cada bloque técnico revisado en la rama de desarrollo y mantener un informe breve desde el comienzo; no acumular trabajo exclusivamente local. Si el usuario comunica 20 % de uso restante, preparar y publicar el relevo. Al 10 %, detener desarrollo y cerrar el punto de control. Al 5 %, o ante solicitud de cierre inmediato, emitir primero el informe breve con la información disponible: no iniciar comprobaciones, navegador, suites, builds ni revisiones extensas. Si el saldo es desconocido, no esperar avisos. Un informe breve entregado prevalece sobre uno exhaustivo no emitido. Nunca publicar código incompleto en main.
