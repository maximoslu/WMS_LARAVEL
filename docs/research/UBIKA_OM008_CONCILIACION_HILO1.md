# OM-008 · Conciliación de stock en laboratorio · Hilo 1

Administración, TRABAJO. Base documental `f1d3fac3c6a86c4130220b5268c4765dc7fe8b3f`, con código y pruebas iguales a `48efe560152032b3756beb21cf685746c2fe5555`. Entrega funcional `622109fec46154dc554f2bd4284e4b924ccd97d2`.

## Uso

Configurar `APP_ENV=testing` y `DB_CONNECTION` por variables de proceso. MySQL admite `DB_HOST=127.0.0.1`, `DB_PORT`, un esquema de laboratorio `wms_om008_*` y usuario/contraseña del recinto. SQLite abre en sólo lectura un archivo existente denominado `wms_om008_*.sqlite`. La captura usa PDO directamente y prescinde del arranque de Laravel. MySQL lee bajo una transacción `REPEATABLE READ`, `WITH CONSISTENT SNAPSHOT, READ ONLY`. SQLite lee dentro de una transacción del archivo abierto en modo de sólo lectura.

Para el recinto sin red de Hilo 4, configurar `DB_CONNECTION=mysql`, `DB_DATABASE=wms_om008_hilo4`, `DB_HOST=localhost` (o `127.0.0.1`) y `DB_SOCKET` con la ruta exacta del montaje, `/om008-seed/mysql.sock` o `/om002-socket/mysql.sock`. PDO conecta por ese socket sin usar `DB_PORT`. Las demás combinaciones de socket quedan fuera de alcance.

```text
php tests/Support/reconcile-stock.php capture <antes.ndjson> classic
php tests/Support/reconcile-stock.php capture <despues.ndjson> classic
php tests/Support/reconcile-stock.php compare <antes.ndjson> <despues.ndjson> [diferencias.ndjson]
```

Usar `classic` en ambos extremos de una ampliación de esquema. Para comparar copias del esquema ampliado, usar `expanded` en ambos extremos. Comparar únicamente capturas del mismo motor y modo con los escritores detenidos cuando se busca igualdad entre dos momentos. Los valores JSON se comparan como texto del motor. El directorio de los NDJSON ha de ser privado y estar fuera del repositorio. La creación es exclusiva. En Windows, el directorio debe tener de antemano la ACL de custodia. El arnés escribe datos en claro en ese directorio. Hilo 4 es responsable del cifrado, la manifestación y la custodia del ensayo de recuperación.

## Contrato de lectura

`maximo.stock-reconciliation.v1` registra una cabecera con motor, modo y tablas/campos, una fila por `tabla + ID` en orden canónico y un pie con recuentos y SHA-256. Los valores son cadenas SQL nativas o `null`. El detalle conserva IDs, signos y vínculos cliente/nave/ubicación/SKU/partida, saldos y presentaciones, estado, bloqueos, lotes, series, matrículas, reservas, movimientos y documentos. `expanded` añade política logística y autorización de línea, preparación guiada, faltantes y cross-docking. El listado explícito de cada modo está en `tests/Support/StockReconciliationCoverage.php`. El informe acredita la igualdad de las columnas listadas. La firma de custodia, la comprobación física y el resto de la base se acreditan por sus propios controles.

`compare` devuelve `0` con `{}` si coincide, `2` con los recuentos de filas cambiadas, añadidas o retiradas, y `1` por entrada incompleta, huella inválida, cabeceras incompatibles o fallo. Sólo escribe IDs y valores en la diferencia privada si se solicita. Una captura con cambios compensados sigue dando `2` aunque la suma, el número de partidas y el ámbito sean iguales.

## Evidencia local y relevo

| Ensayo | Resultado |
| --- | --- |
| `StockReconciliationTest`, `CommercialHandlingTest`, `CiAutoUnitDeficitTest`, `AutomaticUnitDispatchLoadingTest` | SQLite 16/181 y MySQL 8.4 aislado 16/181. Incluye dos partidas con total constante de 75 (`−5/80` frente a `−8/83`), alta ficticia, integridad de captura, negativo de control TI-AUTOMOTIVE y Delivery 9.000→10.000, 9.000→9.700 y 9.000 exactas en unidades y mixto. |
| Alta clásica Edelvives ficticia reutilizada de OM-006 | SQLite 1/35 y MySQL 8.4 1/35. Alta HTTP, recepción/reintento idempotentes, una entrada de 24 unidades. Fixture de laboratorio SHA-256 `4862d90e60e266f0b484582f2350badf4ca9f856ea39a5ae744894e4f19faec1`. |
| CLI MySQL | Captura `classic` y `expanded`, igualdad `0`, modo cruzado y destino existente `1`. |
| CLI SQLite con archivo sintético | Captura antes/después, cambio compensado `2`, resumen público de dos filas y detalle privado. |
| Formato y revisión | Pint en cuatro archivos PHP y `git diff --check`. |

Hilo Maestro realiza el cruce 90→128 con `classic`, simula la parada por diferencias y ejecuta la suite conjunta. Hilo 4 conserva el ensayo de restauración y custodia. Hilo 2 coteja ausencia de mutaciones bajo su recorrido. La igualdad en laboratorio deja pendientes la aceptación física y cualquier autorización de uso sobre datos reales. Último main cotejado en GitHub `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. Forge `86145444` acreditado en OM-007. Checkout principal de TRABAJO preservado en `39d4212`; CASA sin cotejo directo.
