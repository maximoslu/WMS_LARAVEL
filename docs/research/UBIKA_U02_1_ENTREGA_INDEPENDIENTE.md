# U02.1 · Entrega independiente del buscador global

## Candidata y base

`codex/ubika-u02-1-entrega` en `16efe8174d84403eda3d40874a6bd1607337efe5`, sobre `b0628fe65eafeb78881b54544561cc731829e699`. Árbol `d36e0b30bf38077deedb126a67ab5493da1b1d86`. Incluye los 19 archivos revisados de búsqueda, integración, pruebas y soporte. El código y los archivos de build son idénticos al árbol validado en CASA. La documentación y las evidencias se mantienen en `codex/ubika-u02`, con el cierre previo de U01 preservado. U02.2 a U02.5 quedan fuera de esta entrega.

La candidata está preparada para revisión. La integración depende de cerrar los controles siguientes y de un encargo explícito de despliegue. Producción estaba en Forge `85646756`, SHA `b0628fe`, con Push to deploy para `main` y activación sin interrupción. El script consultado incluye creación y activación de la release, Composer, npm ci, build, migración, caché y reinicio de colas. [Despliegues y activación en Laravel Forge](https://laravel.com/forge/docs/sites/deployments)

## Cierre de privacidad por el responsable autorizado

| Capa | Pantalla o configuración | Resultado que se debe registrar |
|---|---|---|
| Cloudflare, exportación | Cuenta y zona del WMS → **Observability → Export → Logpush**. Revisar trabajos habilitados, destinos, filtros, conjunto de datos y **Custom log fields**. En **Observability → Logs → selector de dataset → Configure**, comprobar los conjuntos y su retención. | Para HTTP Requests y Firewall Events: si pasan la ruta, URL completa, Referer, cabeceras, cookies o metadatos de payload; tipo de destino, enmascarado y retención real en el receptor. Para URL, distinguir `ClientRequestPath` de `ClientRequestURI`. Cotejar también exportación OpenTelemetry si está configurada. Informar solo nombres de campos y estados, sin copiar destinos sensibles ni consultar registros. |
| Cloudflare, Workers y WAF | **Workers & Pages → Worker aplicable → Settings → Domains & Routes**. Revisar su configuración de **Observability** y el código vinculado. En **Payload logging** de la cuenta comprobar **Account default** y **Zone overrides**, y en **Security rules** los conjuntos administrados con configuración heredada. | Rutas y política de logs/traces, invocaciones, persistencia, redacción de la query, exportación y retención. Cotejar si una integración registra cuerpos POST, URL o parámetros. En WAF consignar el alcance de payload logging si está habilitado, sin ver payloads ni claves. |
| MySQL y observabilidad SQL | Operador autorizado, en la instancia que sirve al WMS, lee los estados de consumidores y el inventario de plugins de auditoría. Revisar la configuración efectiva del agente/exportador, política de anonimización, destinos y retención. | Confirmar si se recogen o exportan `INFO`, `PROCESSLIST_INFO`, `SQL_TEXT`, `QUERY_SAMPLE_TEXT` o bindings. Preferir recuentos, digest normalizado y tiempos. Si existe captura de texto o parámetros, exigir mitigación y contrastarla en laboratorio antes de integrar. |

El navegador de CASA pidió iniciar sesión en Cloudflare y no se encontró acceso de lectura delegado. El diagnóstico autorizado previo confirmó `general_log=0`, `slow_query_log=0` y Performance Schema activo. La cuenta de aplicación carece de lectura de `setup_consumers`. El operador puede comprobar esos estados sin consultar textos o registros reales.

```sql
SELECT NAME, ENABLED
FROM performance_schema.setup_consumers
WHERE NAME IN (
    'events_statements_current',
    'events_statements_history',
    'events_statements_history_long',
    'statements_digest'
);

SELECT PLUGIN_NAME, PLUGIN_STATUS
FROM information_schema.PLUGINS
WHERE PLUGIN_TYPE = 'AUDIT';
```

[Exportación de Cloudflare](https://developers.cloudflare.com/observability/export/), [configuración de Log Explorer](https://developers.cloudflare.com/changelog/product/log-explorer/), [configuración de payload logging](https://developers.cloudflare.com/waf/payload-logging/configuration/dashboard/), [Workers Logs](https://developers.cloudflare.com/workers/observability/logs/workers-logs/) y [tablas de eventos SQL](https://dev.mysql.com/doc/refman/8.4/en/performance-schema-statement-tables.html).

## Nginx · Decisión, aplicación y reversión

La lectura de Forge en este encargo identifica `access_log off;` en el vhost publicado. Esto precisa el control anterior: el formato combinado es el comportamiento por defecto cuando se registra tráfico, y el reproductor de laboratorio lo tenía activo. El responsable debe comprobar la herencia efectiva en el bloque que atiende la ruta y sus inclusiones. Conservar `off` si la ruta lo hereda, junto con los demás registros y auditorías existentes. La candidata se utiliza solo si una ubicación o política efectiva exige mantener un access log activo para la búsqueda.

1. En un entorno de ensayo con la configuración del sitio reproducida, aplicar los `map` y `log_format` de la [candidata](evidencias-u02/u02-1-e-nginx-privacy.example.conf) dentro de `http`. En el vhost o contexto efectivo, mantener el destino, permisos, rotación y política de acceso existentes. Si hay log activo, cambiar solo el formato a `u02_privacy`. La candidata cubre el registro de acceso de la ruta canónica y conserva el formato de las demás rutas.
2. En ensayo, validar `nginx -t`, recargar y comprobar 200, 419, 405, 422 y 503, ausencia de marcadores de cuerpo y URL en el acceso esperado y existencia de método, ruta y estado. Verificar otra ruta para confirmar que sus metadatos se conservan. Los marcadores se limitan al laboratorio. Evaluar por separado el error nativo de Nginx y Cloudflare.
3. En el encargo de despliegue, solo si corresponde aplicar el cambio y el operador está autorizado, respaldar los ficheros relevantes dentro del servidor, registrar su hash y preparar la restauración. Tras editar por el circuito autorizado, ejecutar `nginx -t` y recargar mediante el servicio. Verificar workers, `/up` y `/login` sin marcadores, y comprobar en lectura el contexto de la ruta y la política activa. Si falla la validación o la salud, restaurar la copia, ejecutar `nginx -t`, recargar y volver a verificar salud y registro. No se debe cambiar la política global.

[Comprobación de configuración en Nginx](https://nginx.org/en/docs/switches.html) y [herencia de access_log](https://nginx.org/en/docs/http/ngx_http_log_module.html).

## Integración y reversión de la aplicación

1. Cerrar Cloudflare, diagnósticos SQL, decisión de acceso Nginx y contraste de p95 en TRABAJO. Publicar el control previo con esos resultados. Volver a consultar GitHub y Forge, comprobar ejecución no concurrente, release activa y rama base. Si cambia main, traer el trabajo compartido y repetir las pruebas afectadas antes de certificar una nueva candidata.
2. Abrir la revisión desde `codex/ubika-u02-1-entrega` hacia `main` por el circuito GitHub autorizado. Cotejar los 19 archivos y las comprobaciones. Registrar el SHA de integración real, que puede diferir del SHA candidato, y el anterior de producción. La integración activa Push to deploy. Seguir ese único despliegue en Forge y evitar una ejecución manual duplicada.
3. Verificar en Forge la finalización, el SHA de la release activa y la compilación. Comprobar `/up`, `/login`, migraciones pendientes, worker y scheduler. En una sesión autorizada de lectura, comprobar apertura con Ctrl+K, respuesta y destino permitido, preservación de la cabecera y pantallas existentes. Usar solo navegación autorizada, sin marcadores, escrituras comerciales ficticias ni comunicaciones de prueba en producción.
4. Si el despliegue falla antes de activar la release, verificar que la versión anterior sigue activa y saludable. Si aparece una regresión crítica después de activar, restaurar desde Forge la última release autorizada retenida, prevista `85646756` / `b0628fe` si no hubo cambios concurrentes. Si la release anterior no está disponible, tramitar un revert del cambio integrado mediante GitHub y seguir su único despliegue. Cotejar SHA activo, salud, pantallas y servicios tras recuperar. Si se revirtió solo en Forge, reconciliar `main` mediante el circuito GitHub antes del siguiente despliegue. U02.1 no modifica migraciones ni requiere deshacer datos. Registrar el resultado real y conservar cambios ajenos.

El pico original de Almacén no se atribuye a una causa única. El contraste puntual de CASA acredita la estabilidad de la candidata en las seis llamadas medidas y el coste del orden de unión inverso. Confirmar el rendimiento con el volumen ficticio de TRABAJO es parte del relevo previo a integración. Profundizar en la causa exacta de ese pico y probar tacto en dispositivo físico son comprobaciones complementarias salvo que el contraste revele una regresión.
