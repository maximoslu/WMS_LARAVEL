# OM-008 · Ensayo final de implantación · Hilo Maestro

**Punto de control · 18/12/2026, 22:18 Madrid · Administración / TRABAJO.** Implantación cancelada. El encargo se limita a laboratorio y preparación. [Orden OM-008](https://github.com/maximoslu/WMS_LARAVEL/blob/754cbcf4d4fa6361f7e0180378664231812eb971/docs/research/ORDEN_DIRECCION_OM008.md) · [Acta OM-007](UBIKA_HILO_MAESTRO_OM007.md)

## Base y aislamiento

Trabajo sobre el cierre documental `8c38d809750933e4038cd4d0db2edd603308d982` con aplicación y pruebas `48efe560152032b3756beb21cf685746c2fe5555`. GitHub main cotejado en `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. Forge **86145444 · Desplegado** y PHP **8.4.28** según la lectura acreditada de OM-007, sin intervención ni nueva lectura productiva para este punto. El Git común corresponde a `C:/DEV/WMS_LARAVEL_PORTATIL`. Checkout principal de TRABAJO `39d4212`, seis cambios versionados y 3.865 archivos ajenos sin seguimiento. CASA no es accesible en la sesión.

Rama `codex/ubika-om008-cierre-laboratorio-hilo-maestro`. MySQL propio de laboratorio **8.4.13**, en loopback 33710, con un esquema nuevo para el ensayo. Se reutilizan únicamente paquetes con lock verificado de OM-006. Metadatos de autoload y cachés pertenecen al worktree OM-008. Un primer arranque de PHPUnit resolvió TestCase desde el checkout anterior por el enlace completo de vendor. Se aisló la raíz y se comprobó también la resolución de App al worktree vigente antes de repetir. Este intento no es evidencia de aplicación.

| Hilo | Alcance de laboratorio | MySQL propio |
| --- | --- | --- |
| 1 | Conciliación de stock y perfiles históricos | 33811 |
| 2 | Economía, DECA, documentos y ausencia de efectos | 33812 |
| 4 | Cifrado, restauración integral y auditoría | 33814 |
| 5 | Almacén, PDA, plano, reubicación y etiquetas | 33815 |
| 6 | Administración, portal, 2FA, permisos y puertas | 33816 |
| 7 | Runtime PHP de laboratorio y preparación de IT | 33817 o puerto documentado |

## Primeros resultados

- Composer y npm devolvieron cero avisos para los locks examinados. Node 47/47 y Vite 89 módulos.
- Main aplicó 90 migraciones en un esquema nuevo. La siembra clásica registró 4 partidas, 32 unidades físicas, 6 reservadas, un saldo negativo histórico ficticio y 3 movimientos. Hay tres perfiles sembrados que representan unidades, el caso Edelvives y el déficit autorizado de TI-AUTOMOTIVE, además del catálogo de arranque. [Fixture clásico del ensayo](../../tests/Support/om008-classic-upgrade-fixture.php)
- Hilo 1 comunicó el contrato de conciliación antes de migrar. Se preserva el esquema 90 hasta capturar el manifiesto granular clásico. Quedan migración a 128, fallo simulado con conservación de suma global, retorno a código anterior, recuperación U00 de Hilo 4 y cierre de pruebas.

## Hoja operativa del 19/12 para Jorge, IT y Codex

| Paso | Responsable | Evidencia y decisión |
| --- | --- | --- |
| 1 · Habilitar recuperación y custodia | Jorge e IT | Jorge abre el panel corporativo del VPS en el perfil autorizado, vincula el servidor al inventario y muestra a IT las secciones de recuperación y snapshots. IT acredita un operador titular o suplente disponible, prueba la vía independiente y documenta referencia, vigencia y alcance del resguardo de ambos sitios y PHP/FPM. Jorge comprueba la recuperación privada de la clave con una muestra ficticia en su canal de custodia. El acta conserva el resultado y la referencia pública aplicable. |
| 2 · Preparar U00 y otorgar ventana | Jorge, IT, Administración y Almacén | Validar permisos mínimos y cuota del destino cifrado corporativo, recinto autorizado cifrado sin salida, espacio, inodos, velocidad medida, operadores y forma de revocar accesos. Almacén confirma exclusividad y delimita los escritores. Jorge autoriza específicamente la ventana de copia y restauración. El límite de pausa es de cinco minutos, sujeto al ensayo previo. La transferencia, restauración y verificación se dimensionan aparte. |
| 3 · PHP en ventana independiente | IT y Maestro | Si hay GO de IT, aplicar el procedimiento documentado para PHP 8.4.29. Verificar CLI/FPM, extensiones y salud de ambos sitios, worker y scheduler. Ante fallo, recuperar exclusivamente el runtime mediante el punto acreditado y elevar cualquier efecto sobre volúmenes o datos. La decisión PHP y sus comprobaciones se registran con independencia de la promoción WMS. [Guion PHP y retorno](UBIKA_OM008_PHP_HILO7.md) |
| 4 · Copiar, restaurar y conciliar | Maestro con IT y Custodia | Preparar SQL, disco privado y público, SHA y manifiestos. Ensayar tiempos de captura, cifrar antes de transferir y comprobar integridad en el destino. Restaurar sobre un recinto autorizado nuevo, sin red saliente ni procesadores externos. Usar IDs exactos del catálogo y contrastar por cliente, nave, referencia, partida y ubicación para **todos** los clientes, incluidos EDELVIVES y TI-AUTOMOTIVE. Preservar el saldo con signo, reservas, estados, trazabilidad y la excepción histórica exclusiva. Usar `expanded` únicamente para conciliar el mismo esquema, y `classic` para el cambio de esquema. Los arneses de OM-008 imponen un recinto sintético. IT debe ejecutar el procedimiento U00 aprobado para el origen real sin reducir sus guardas. [Recuperación U00](UBIKA_OM008_U00_RECUPERACION_HILO4.md) · [Control de inventario](UBIKA_HILO_MAESTRO_OM007.md#conciliación-de-stock-preparada-para-la-próxima-ventana-autorizada) |
| 5 · Preflight clásico y autorización | Administración, Almacén, IT, Jorge | Registrar sólo valores normalizados de puertas, DECA y perfiles. Mantener el clásico, redondeos Delivery, permisos y colas existentes. Comprobar migrador, espacio/inodos, triggers, bloqueos, cola, scheduler y ausencia de trabajos incompatibles. Almacén y Administración validan el ámbito. Jorge autoriza explícitamente el SHA validado y la ventana exclusiva cuando U00 resulte conforme, con margen suficiente para el retorno. |
| 6 · Promover y recuperar si procede | Hilo Maestro con IT | Promover por GitHub → Forge en un solo disparo. Acreditar SHA activo, 38 adiciones, salud, login, documentos autorizados, áreas por rol, stock, colas, scheduler y conciliación granular. Las puertas avanzadas quedan cerradas. Ante diferencia sin movimiento autorizado que la explique, detener y volver al código anterior conservando el esquema ampliado. Verificar servicio y conciliación. Si una captura supera la pausa acordada, reabrir el circuito anterior y abortar. Mantener la copia y preservar escrituras posteriores para conciliarlas. |

**Evidencia real pendiente.** OM-008 acredita el ensayo. La ventana, operador, custodia, restauración real, preflight efectivo, aceptación, stock real y autorización del SHA productivo deben acreditarse en sus propios actos. Las mediciones de laboratorio no fijan una duración productiva. La publicación clásica y la activación por cliente/nave tienen decisiones separadas.

## Ensayo central 90 → 128, discrepancia y retorno

Se ejecutó la [secuencia de ensayo](../../tests/Support/Invoke-Om008ForgeRehearsal.ps1) sobre un esquema MySQL aislado de OM-008. Se preparó el código clásico exacto, su build y la [siembra](../../tests/Support/om008-classic-upgrade-fixture.php). La candidata compiló configuración, eventos, rutas y vistas antes del DDL. El control verificó **90** migraciones antes de compilar y **128** al terminar, con **38** adiciones y sin descensos.

- **Pre y post.** El manifiesto de Hilo 1 en modo `classic` comparó los estados históricos compatibles antes y después del DDL: **cero diferencias**. Conservó cuatro partidas, **32 unidades físicas, seis reservadas, un saldo negativo histórico ficticio y tres movimientos**.
- **Fallo antes de activar.** En el recinto sintético se sumó una unidad a una partida y se restó otra a una segunda en una transacción. El total siguió en **32** y el comparador devolvió **2** de salida, con dos partidas cambiadas. Se bloqueó la activación del ensayo. La inyección se deshizo por su operación inversa y el manifiesto final conservó los datos de partida.
- **Retorno de código.** La candidata dio `/up` **200**. Una petición a un destino de salud inexistente produjo **404** como fallo controlado. Se volvió al código clásico, cuyo `/up` y `/login` respondieron **200** con **128** migraciones y manifiesto final idéntico. El código clásico también completó **7 pruebas / 186 aserciones** de pedido a entrega sobre otro esquema 128. El primer intento del smoke clásico reveló que faltaba el build local. Se añadió una comprobación explícita de manifiesto y se repitió en un esquema nuevo.
- **Recorrido con documentos.** En un recinto MySQL nuevo se sembraron BD y discos de forma conjunta. NIMBO ficticio conservó **141 físicas, 10 reservadas y 117 disponibles**. El recorrido obtuvo **1/43**. La ejecución inicial que reutilizó sólo la base carecía del documento privado correspondiente y se descartó.
- **Concurrencia de partidas en MySQL.** **6 pruebas / 47 aserciones**, con dos conexiones y casos de lotes, clientes, reintento y bloqueo. Pendiente el cierre de las entregas H4 y H5 para certificar el corte final.

El arnés usa esquemas sintéticos, la instancia exclusiva 33710 y el checkout clásico `997556d`. Se invoca en PowerShell con `-Stage Prepare` en un esquema OM-008 nuevo y luego `-Stage Exercise`. El operador de laboratorio aporta el acceso de la instancia en su sesión, con .env ausente en ambos checkouts. Los manifiestos se mantienen en el recinto local y no se versionan.
