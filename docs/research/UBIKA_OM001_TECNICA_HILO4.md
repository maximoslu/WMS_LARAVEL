# OM-001 · U15.2 y U15.3 técnica · Hilo 4

18/12/2026 · Administración · TRABAJO. Base probada `6335b3f21c4d6239acb10f08eab0e39e9f7167bf` de `codex/ubika-integracion-u00-u14-corte5-hilo3`. Rama propia `codex/ubika-om001-tecnica-hilo4`, worktree `C:/Users/jorge/.codex/worktrees/ubika-om001-tecnica-hilo4/WMS_LARAVEL`, Git común de `C:/DEV/WMS_LARAVEL_PORTATIL`. GitHub main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6` y Forge `86145444` cotejados directamente en lectura. Principal `39d4212`, 144 commits por detrás, con sus seis cambios versionados y demás pendientes ajenos preservados. El estado privado de CASA queda sin acceso.

## Reversión con datos históricos

El ensayo parte de 128 migraciones en SQLite y MySQL 8.4.13 propio en `127.0.0.1:33744`, esquema `wms_om001_hilo4`, con otro esquema del mismo contenedor para el foco funcional. Se reutilizaron copias locales de dependencias con locks coincidentes. PHP 8.4.22. Disponibilidad de Laravel 19444 y Vite 5194 cotejada. Las peticiones se ejecutaron en el kernel y Vite generó el build en local.

| Caso | Resultado |
| --- | --- |
| `2026_12_18_111000_allow_partial_cross_dock_receipts` | Dos recepciones de 6 y 4 unidades en lotes distintos vincularon una única línea. Los reintentos con el mismo UUID conservaron ambos vínculos. La reversión por ruta y lote de migración se rechazó antes de tocar el esquema. Se conservaron los UUID, las filas, los índices `cross_dock_line_receipt` y `cross_dock_links_operation_key_unique`, las cuatro claves foráneas, las dos entradas, 10 unidades físicas, 10 reservadas y la anotación del migrador. |
| `2026_12_18_160000_add_packing_billing_service` | Sin referencias, la reversión retiró PACKING del catálogo y la reaplicación recuperó una sola fila con los mismos atributos. Con una tarifa, con una operación y con ambas, se rechazó la reversión y se conservaron el servicio y sus referencias. |
| Recuperación de código | Se arrancó el árbol anterior `d18010606d6dac11a40c076407945d1a902c66c2` con las 128 migraciones del corte en MySQL y los módulos avanzados apagados. `/up` y Stock respondieron 200. Stock mostró los dos lotes. Coincidieron por fila stock, reservas, movimientos, cross-docking y operación PACKING. Coincidió también el hash de la evidencia privada. |

**Reproducción.** En un laboratorio separado, migrar la base fijada y partir de un cliente y una nave ficticios. Usar el caso de `CrossDockingReceiptsTest` con una sola línea de 10 unidades, dos recepciones en lotes distintos de 6 y 4 y una repetición de cada UUID. En el esquema persistente del ensayo, aplicar `migrate:rollback` sobre el archivo de la migración parcial con `--path` y el `--batch` leído de la tabla `migrations`. Comparar filas, índices y claves foráneas antes y después. Para PACKING, ejecutar el mismo comando contra su archivo primero con catálogo vacío de referencias, reaplicar por ruta con `migrate`, y repetir con las tres combinaciones de referencias. Conservar el esquema para arrancar el código previo y comprobar salud, Stock y huellas de datos.

**Límite de la recuperación.** La comprobación de código cubre arranque y lectura de flujos históricos con el esquema aplicado. La compatibilidad de escritores de cross-docking y facturación del código anterior queda fuera de lo acreditado. Ensayar antes el circuito físico, la custodia del respaldo real, su restauración con los accesos autorizados y la homologación externa. [Evidencia de carga y restauración previa U15](UBIKA_U15_VALIDACION_HILO4.md)



## Traslado sintético y alcance

En MySQL se exportó el esquema de 128 migraciones con sus datos y se importó en `wms_om001_hilo4_transfer`, dentro del contenedor propio. Traslado y cotejo en 29,67 s. Huella SHA-256 de los datos de todas las tablas, igual en origen y destino, `338774d6d188581c8dcfaa5c04c2826043c47554947194c11e165a506608c6d4`. Coincidieron 68 filas de metadatos de columnas, índices y referencias para cross-docking y PACKING. El fichero privado ficticio preservó su hash. La prueba cubre esta base MySQL y el fichero sintético. Las integraciones, las claves de custodia y la recuperación con datos reales siguen en sus ventanas autorizadas.

DEC-001. Desde CASA, cotejar el origen, los pendientes, el SHA de esta rama, GitHub y Forge. DEC-002. Preservar el principal y usar un worktree y laboratorio propios para recuperar los pasos de este expediente. Los scripts de ensayo, volcados y archivos de prueba detallados se conservan sólo en el worktree de TRABAJO, bajo `storage/logs`. DEC-003. Hilo Maestro coteja el expediente con el siguiente corte conjunto, conserva el esquema si debe recuperar código y mantiene las pruebas físicas, el respaldo real y la autorización de activación en sus respectivas ventanas.



## Veredicto

**Conforme en laboratorio.** Pruebas focalizadas SQLite y MySQL, **25 casos y 447 aserciones por motor**, en dos grupos. El primero cubrió `CrossDockingReceiptsTest`, `EconomicAcceptanceTest`, `TrainingLabTest` y `PdaIdentityTest` (14/349). El segundo cubrió Stock, exportación oficial, evidencia privada de devolución, adjuntos del portal y revocación del delegado (11/98). El arnés de reversión sumó **28 aserciones por motor** y la recuperación de código **13 en MySQL**. Build Vite de 89 módulos y revisión del diff conformes. La evidencia anterior de carga y carreras se mantiene vinculada a `d180106`.

El delta de esta rama contiene este expediente. Hilo Maestro conserva el cruce, las decisiones operativas y la decisión de publicación.
