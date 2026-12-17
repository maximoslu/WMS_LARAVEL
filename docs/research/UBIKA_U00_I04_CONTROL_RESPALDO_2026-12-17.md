# U00-I04 · Preflight de respaldo para U05.4

**17/12/2026, 08:31 Madrid · Administración · TRABAJO · HILO 3 · GPT-6.2 Sol, razonamiento alto**

**Resultado.** La decisión C quedó detenida antes de extraer datos. La sesión puede cotejar Forge y el estado público del WMS. Falta un ejecutor con acceso operativo autorizado, un destino de custodia y restauración acreditado para esta ejecución y la confirmación de disponibilidad de la clave por su custodio. **NO GO para reconfirmar el despliegue de U05.4.**

## Inventario comprobado

| Control | Evidencia |
| --- | --- |
| GitHub y producción | `main` en `5f85a0ad1ca80e5fb593cde2ab474a3879406e50`, coincide con Forge `85939083`, **Deployed**. Sin otro despliegue visible. `/up` y `/login` HTTP 200 y trabajador de cola en ejecución, verificados directamente. La profundidad de cola, el espacio y la carga para el corte no se han medido. |
| Candidata pendiente | Rama `codex/ubika-u05-4-admin-cuarentena-hilo3`, SHA `7ea964b6d1763b00e784303186bee7fdb36fda85`, local y remoto coincidentes. |
| Última copia acreditada | U00-I04, 11/12/2026 a las 06:20:38 de Madrid, release `ef5508e`. Paquete externo cifrado de 102.740.710 bytes, cubre base, documentos, código y configuración efectiva del WMS. SHA-256 comparado y restauración aislada acreditada. Duraciones parciales registradas: pausa de 70 s e importación SQL de 7 s. El expediente no presenta esos tiempos como duración total de copia y recuperación. |
| Copias posteriores | No se identificó un respaldo integral posterior con evidencia de restauración en los registros accesibles. Forge muestra las copias gestionadas sin habilitar. La exportación diaria saneada de la aplicación tiene alcance parcial y el expediente de U00 la distingue de la copia integral. |
| Acceso y ventana | Forge muestra que no hay claves SSH añadidas al servidor. El acceso temporal del 11/12 fue revocado al cerrar U00. La disponibilidad de despliegue observada en Forge no acredita que las entradas, API, importadores y procesos puedan detenerse para un corte de copia. Quedan por validar el operador y la hora con Almacén, la carga, el espacio, los permisos de lectura/exportación y el drenaje de escritores del WMS. |
| Laboratorio y custodia | El ensayo histórico usó volumen LUKS2 cerrado al terminar y contenedores sin red ni puertos. Se acreditó custodia independiente de la clave el 12/12. No se verificaron para esta ejecución un recinto de restauración autorizado y operativo ni una comprobación actual de disponibilidad de la clave. Los recursos de pruebas sintéticas no se usaron. |
| Resultado actual | Sin identificador, paquete, tamaño, hash, copia, restauración ni duración medidos en este intento. Sin transferencia de datos, actuación sobre el servidor, cambios de configuración, inventario o promoción. |

Fuentes [Forge, despliegue](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85939083) · [Forge, copias](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/storage/backups) · [Copia del 11/12](UBIKA_U00_I04_COPIA_REAL_2026-12-11.md) · [Restauración aislada](UBIKA_U00_I04_RESTAURACION_2026-12-11.md).

## Criterios para reanudar y cerrar

1. **Fijar responsables y destino.** Dirección designa al operador con acceso ya autorizado o al administrador que efectuará la extracción. Confirma la referencia del almacén privado cifrado fuera del VPS y del entorno de recuperación autorizado, junto con sus responsables. El custodio verifica por el canal privado que el destinatario de cifrado es el aprobado y que la clave de recuperación está disponible desde un segundo dispositivo. Registrar la constatación sin copiar ni mostrar la clave.
2. **Cerrar la ventana de copia.** Cotejar de nuevo GitHub, Forge, salud, carga, espacio y permisos. Acordar con Almacén la hora, duración máxima, criterio de aborto, método de reapertura y responsable. Confirmar que no hay despliegue ni DDL concurrente. Coordinar todos los escritores del WMS con el procedimiento U00. La decisión C cubre una operación de respaldo, separada de cualquier ventana de despliegue.
3. **Capturar un punto de corte coherente.** Cotejar que el manifiesto privado vincule el dump completo WMS, objetos de esquema, adjuntos y documentos, release, componentes necesarios para arrancar y configuración requerida. Mantener el paquete cifrado en custodia, con inventario, tamaño, hash y fecha. Registrar por separado la pausa, la duración de la copia hasta custodia verificada y el tiempo del ensayo de recuperación.
4. **Restaurar y verificar.** Usar una base nueva dentro del recinto cifrado con red saliente bloqueada, sin puertos publicados, correo externo, integraciones, worker, cron ni scheduler de aplicación. Antes de importar, verificar el destino, el cifrado y el aislamiento con datos ficticios. Comparar objetos, migraciones, tablas, filas, relaciones, referencias y hashes de adjuntos con el manifiesto del corte. Arrancar el release copiado con configuración de laboratorio y verificar autenticación y lecturas autorizadas. Reconciliar cualquier diferencia y comprobar el cierre del recinto.
5. **Entregar a Dirección.** Publicar únicamente identificador no sensible, fecha, SHA, cobertura, tamaños, tiempos y resultados agregados. El GO documental exige recuperación integral, custodia verificada y reapertura normal del WMS. Dirección decide por separado si reconfirma el despliegue administrativo.

[Procedimiento U00-I04 de copia y recuperación](UBIKA_U00_I04_RECUPERACION_2026-12-10.md).

## Propuesta de continuidad para Dirección

| Medida | Propuesta inicial, pendiente de aprobación |
| --- | --- |
| Periodicidad | Una copia integral verificable cada día en un corte de baja actividad y una adicional antes de migraciones o cambios relevantes. Mantener las exportaciones saneadas con su finalidad actual. Acordar con Almacén la tolerancia de pérdida de datos antes de fijar la cadencia definitiva. |
| Retención | 14 puntos diarios, 8 semanales y 6 mensuales como propuesta inicial, a revisar por capacidad, requisitos de conservación y sensibilidad. Conservar el punto previo a una migración hasta cerrar su verificación y disponer de un respaldo posterior acreditado. |
| Custodia | Paquete cifrado fuera del VPS en destino corporativo aprobado. Clave de recuperación custodiada por separado con sustituto designado. Verificar regularmente que el sustituto recupera la clave desde un dispositivo independiente. Limitar acceso y registrar recepción, integridad y custodio por copia. |
| Ensayos | Cotejar tamaño, hash, inventario y transferencia tras cada copia. Realizar un ensayo integral mensual y otro antes de promover una migración si no hay un punto actual acreditado. Registrar tiempo hasta WMS utilizable y punto recuperado, con diferencias y responsable de corrección. |
| Operación viable | U00 acredita una ejecución manual reproducible si hay acceso, custodia, recinto y ventana. El procedimiento actual y las exportaciones saneadas no constituyen una rutina integral automática acreditada. Empezar por una ejecución manual verificada y medir el esfuerzo antes de decidir una automatización. |

## Relevo DEC-001, DEC-002 y DEC-003

Worktree documental aislado de `C:/DEV/WMS_LARAVEL_PORTATIL/.git`, base `5f85a0a`. Principal TRABAJO `39d4212`, sin commits exclusivos frente a `origin/main` y 143 por detrás, con seis cambios versionados y archivos sin seguimiento ajenos preservados. La carpeta de CASA no está accesible. Los relevos visibles no acreditan una nueva copia integral de CASA y su trabajo local sigue sin verificar. Avance formal 29/91.

**Continuación.** DEC-001. Desde CASA o TRABAJO, cotejar equipo, pendientes, GitHub y Forge, y localizar en custodia corporativa un respaldo posterior antes de repetir una extracción. DEC-002. Registrar solo evidencia agregada. DEC-003. Acotar la continuación a respaldo y restauración U00-I04. Primera acción exacta: designar al operador autorizado, confirmar recinto y custodia y acordar la ventana de copia con Almacén. Mantener U05.4 pendiente de decisión aparte.
