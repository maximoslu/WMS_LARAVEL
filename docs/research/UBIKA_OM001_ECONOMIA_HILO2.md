# OM-001 · Aceptación económica independiente · Hilo 2

18/12/2026 · Administración · TRABAJO. Dirección autorizó la verificación delegada en la orden OM-001, sección 5. Alcance U15.1 económico sobre `6335b3f21c4d6239acb10f08eab0e39e9f7167bf`, con las entregas iniciales ya integradas por el Hilo Maestro.

## Control de partida

Worktree `C:/Users/jorge/.codex/worktrees/ubika-om001-economia-hilo2/WMS_LARAVEL`, Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`, remoto `maximoslu/WMS_LARAVEL`. Principal de TRABAJO `39d4212`, seis cambios versionados y 16 entradas sin seguimiento preservados. Estado privado de CASA sin cotejo. GitHub main `997556d` y [Forge 86145444](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86145444) cotejados directamente.

MySQL en contenedor exclusivo `maximo-om001-economia-hilo2`, enlazado a `127.0.0.1:33742`. Esquema `wms_u15_demo` para el arnés heredado y `wms_om001_economia_h2` para el foco transaccional. Sin .env en el worktree. Se copian dependencias disponibles para los mismos locks. Puertos Laravel 19442 y Vite 5192 reservados a este hilo. El recorrido comprueba vistas mediante peticiones de Laravel en PHPUnit y usa el build local.

## Reproducción

Con `APP_ENV=testing`, credenciales sintéticas del contenedor, correo en memoria, cola síncrona, DECA deshabilitado y `WMS_U15_RETURN_RECEIPTS_BILLING=excluded`, migrar un `wms_u15_demo` vacío y ejecutar ambos seeders y la conciliación existente.

```text
php artisan migrate --force
php artisan db:seed --class=U15OperationalLabSeeder --force
php artisan db:seed --class=U15OperationalReplaySeeder --force
php vendor/bin/phpunit tests/Integration/U15OperationalLabTest.php
```

La variable `WMS_U15_RETURN_RECEIPTS_BILLING` fija la expectativa del arnés. La exclusión efectiva procede de la relación del documento de retorno con `return_lines`. El foco usa `EconomicAcceptanceTest`, `LogisticsBillingTest` y `LogisticsBillingCompletionTest` con el esquema migrado y transacciones por caso.

## Resultados

- **NIMBO en MySQL**. 1 prueba y 43 aserciones. 162 unidades de entrada original y 24 expedidas como únicos hechos automáticos de recepción y expedición. Los retornos de 4 conformes y 2 retenidas quedan fuera de ese cargo. El recuento ajusta −3. Saldo 141 físicas, 10 reservadas, 12 bloqueadas y 2 retenidas, con 117 disponibles. Se conserva la evidencia privada.
- **Servicio sobre retención**. En una transacción sintética sobre el NIMBO ya sembrado se registró un parte de Administración que referencia la línea retenida. Sin tarifa vigente quedó sin valorar. Con una tarifa ficticia de 2,50 € por servicio, el reintento con la misma clave y la nueva captura conservaron un solo cargo de 250 céntimos. La disponibilidad y las 2 retenidas se conservaron. Se revirtió la transacción completa. El arnés de observación queda en `storage/logs/om001-nimbo-retention.php` del laboratorio de TRABAJO. Para reproducirlo, crear un servicio `extra` con unidad `service`, registrar una unidad con evidencia del expediente, verificar el borrador sin tarifa y repetir el mismo parte tras añadir la tarifa ficticia vigente.
- **Packing y servicios personalizados**. El foco confirma la ausencia de cargo sin tarifa o con inicio posterior, el cargo único por entrega con tarifa aplicable y el paso de extras por revisión operativa y administrativa. Incluye la conciliación JSON y PDF, el abono posterior separado y los reintentos sin duplicidad. Atlas conserva 34 operaciones, 30 días y 139,49 €.
- **Validación**. SQLite 6 pruebas y 177 aserciones. MySQL focal 6 pruebas y 177 aserciones. Vite 89 módulos. `git diff --check` conforme. Se reutiliza la suite general acreditada para el quinto corte.

## Decisiones para la activación

Confirmar con Dirección qué servicio de manipulación o custodia se contrata cuando hay retención y cómo se mide. El retorno conserva su trazabilidad y la custodia conserva sus restricciones de disponibilidad. El intercambio interno de liquidación consolidada y respuesta JSON con PDF sigue listo para el adaptador. Quedan por acreditar el emisor y su formato efectivo, una prueba de ida y vuelta y las fuentes de coste y valoración autorizadas. Hilo Maestro conserva el cruce compartido.

DEC-001/002/003. Desde CASA, cotejar carpeta, remoto, ajenos y Forge, y recuperar este expediente en worktree independiente sobre `6335b3f`. Usar de nuevo los dos seeders solo en un esquema ficticio vacío. Conservar Atlas y las evidencias del corte. La siguiente acción de negocio es confirmar el contrato de custodia y el emisor en su entorno de prueba.
