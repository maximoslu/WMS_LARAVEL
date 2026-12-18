# OM-001 · Aceptación operativa independiente · Hilo 5

18/12/2026, 17:16 Madrid · Administración · TRABAJO. Rama `codex/ubika-om001-operativa-hilo5` sobre el quinto corte confirmado `6335b3f21c4d6239acb10f08eab0e39e9f7167bf`. Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`, origin `maximoslu/WMS_LARAVEL`. Principal local `39d4212` con seis cambios versionados y 3.865 archivos ajenos sin seguimiento. La entrega U15 anterior está limpia en `7fa7ad7`. CASA es inaccesible desde esta sesión. El sexto corte de Hilo Maestro tiene su propia rama y no forma parte de este ensayo.

GitHub main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`, cotejado con Forge `86145444` en estado Deployed. [Forge en lectura](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86145444)

## Punto de control inicial

OM-001 autoriza este reensayo independiente de U11/U15 y la publicación de su evidencia. Se releerán los resultados de `CrossDockingReceiptsTest` y `EconomicAcceptanceTest`, se recreará NIMBO con los seeders ya publicados y se comprobarán inventario, plano y capacidad. MySQL 8.4 independiente en loopback 33745. Laravel disponible para el ensayo en 19445. Vite 5195 libre. El único cambio del punto de control es este expediente. Las pruebas nuevas de este hilo están pendientes. [Relevo previo de Almacén](UBIKA_U15_OPERATIVA_HILO5.md)

**Continuación.** DEC-001, coteja equipo, Git común, remoto, pendientes, base, GitHub y Forge en lectura. Conserva los cambios ajenos y recupera esta rama en un worktree exclusivo sobre `6335b3f21c4d6239acb10f08eab0e39e9f7167bf`. DEC-002, tras cada avance significativo y antes de pruebas prolongadas, actualiza el expediente, SESSION_LOG.md, memoria y resumen compartido, y publica un punto de control seguro con SHA, pruebas y próxima acción. Continúa por el reensayo sintético 3+3, NIMBO y el checklist físico. La activación y la integración pertenecen a los responsables de Dirección y Hilo Maestro.

## Hoja de aceptación física · U15.4

Abrir una hoja por cliente, nave, área y perfil autorizado. Anotar turno, ventana, versión WMS, fecha, documento de control, responsable titular y suplente, resultado y evidencia. Los casos de laboratorio se adjuntan como antecedente. El visto bueno físico se firma sobre el turno y el ámbito ensayados.

| Control y muestra de ensayo | Responsable | Evidencia y criterio de paso |
| --- | --- | --- |
| Perfiles y perímetro | Administración y Jefatura de Almacén | Matriz firmada por cliente, nave y función. Registrar el circuito tradicional de referencia y un pedido de control que siga ese circuito. Identificar dónde empieza y termina el proceso avanzado. |
| Lectura | Jefatura de turno | Identificar lector, versión y estación. Usar una etiqueta de cada tipo activo en el perfil: artículo, ubicación, lote y matrícula. Registrar el identificador esperado y el leído. Todos los identificadores coinciden. Una etiqueta de otro pedido y una de otro hueco se rechazan con evidencia. |
| Impresión | Responsable de equipos y operario | Imprimir una etiqueta de cada tipo empleado y registrar impresora, soporte y ajuste. Verificar el texto y su lectura en el puesto y en el punto de uso tras la manipulación prevista. Conciliar copia emitida, reimpresión y retirada. No quedan dos etiquetas vigentes para una sola identidad. |
| Huecos y altura útil | Responsable de instalaciones | Medir y registrar las ubicaciones previstas y su tipo. Adjuntar ancho, fondo, altura útil, capacidades autorizadas y alcance de restricciones. Comparar cada medida con la ficha WMS y resolver diferencias antes de usar ese hueco. |
| Ruta de ensayo | Almacén y Prevención | Registrar origen, destino, equipo, sentido y evidencia del recorrido aprobado en cada tramo que usará el piloto. Anotar zonas segregadas y desvío autorizado. Comparar el trazado con el plano. La vista 2D o 3D queda como referencia de observación. |
| Preparación y reposición | Jefatura de turno y operario | Ejecutar el mismo documento de prueba en su perfil, guardar evidencia del origen y destino, y conciliar saldo, reservas y lote o matrícula. En tránsito 3+3, comprobar dos entradas, seis unidades máximas reservadas y un solo acuse por enlace. Si hay desconexión, comprobar el acuse previo antes de repetir una acción física. |
| Retorno y facturación | Calidad y Administración | Cotejar albarán original, cantidad autorizada y clasificación. Si la partida queda retenida, saldo físico y elegibilidad se registran por separado. Conciliar qué hechos generan cargos según el contrato, qué servicio se revisa como extra y qué operación exige abono posterior. |
| Cierre y relevo | Jefatura de Almacén y Administración | Inventario inicial y final por artículo, lote, ubicación y matrícula. Conciliar cantidades disponibles, reservadas, retenidas y pendientes, más los documentos de carga, recepción, retorno y ajuste. Comparar movimientos desde el último ID de la apertura. Cualquier diferencia pendiente deja el ámbito en revisión. |

**Campos de la hoja de campo.** Documento y línea, matrícula o lote, ubicación, unidades físicas, reservadas y disponibles a la apertura, unidades por movimiento, diferencia, acuse, evidencia, responsable y resultado por control. Las excepciones se mantienen abiertas con responsable y decisión registrada. Una discrepancia de ubicación o matrícula se comprueba físicamente antes de confirmar. Una discrepancia económica vuelve a revisión administrativa con su albarán. Almacén conserva el circuito tradicional autorizado durante cualquier suspensión.

**U13.6.** Sigue pendiente una muestra autorizada de jornadas completas comparables para calibrar tiempos, demanda y saturación. Registrar ámbito, fechas y zona horaria, turno, recursos, esperas, medidas de trayecto y fuente. Las medidas de las naves de NIMBO y DELTA y los tiempos del escenario son sintéticos.

## Resultado del reensayo en 6335b3f

**U11 · Cross-docking.** Repetí el caso publicado «dos entradas exactas de tres» sobre una línea de seis del mismo artículo, lote y ubicación. Ambas recepciones se vinculan, el reintento conserva el enlace y se rechazan la reutilización para otro pedido y el exceso. Al liberar la preparación con packing habilitado, aparecen dos pasos de tres, seis unidades físicas y seis reservadas, con dos movimientos de entrada. El caso exacto termina en la liberación. La prueba de una sola entrada de seis y la de dos palés identificados en tandas separadas cubren packing, manifiesto y expedición en los recorridos complementarios. [Cruces U11](../../tests/Feature/CrossDockingReceiptsTest.php) · [Recorrido de una recepción](../../tests/Feature/CrossDockingTest.php)

**U15.1 · Inventario y economía.** MySQL nuevo con 128 migraciones. Los seeders de NIMBO y DELTA se ejecutaron sobre un esquema vacío. NIMBO cerró en 141 físicas (162 − 24 + 4 + 2 − 3). De ellas, 12 bloqueadas y 2 retenidas quedan fuera de elegibilidad. Hay 127 elegibles, 10 reservadas y 117 disponibles. Las dos recepciones de retorno tienen trazabilidad física. Con `WMS_U15_RETURN_RECEIPTS_BILLING=excluded`, las fuentes automáticas de facturación de NIMBO son la recepción original de 162 y la expedición de 24. Los dos albaranes de retorno quedan excluidos. La prueba económica independiente vuelve a verificar manifiesto, 126 expedidas, nueve pendientes de las que tres están reservadas, devolución física y abono revisado de 3,40 €. No se generó una liquidación real. [Conciliación NIMBO](../../tests/Integration/U15OperationalLabTest.php) · [Aceptación económica](../../tests/Feature/EconomicAcceptanceTest.php)

**2D, 3D y capacidad.** Reproducción propia en Chrome sobre el quinto corte. A-01-01 abre el lote LAB-NIMBO-1 con 73 físicas, 10 reservadas y 63 disponibles en Stock. Los modos 2D y 3D muestran la misma partida y saldo. El escenario de 200 palés, 20 entradas y 10 salidas por jornada durante diez jornadas, alcanza un pico de 310 y un cierre de 300. Norte ofrece 25 plazas, con 285 sin encaje al pico, y Sur ofrece cero para el ámbito NIMBO. La carga de trabajo incluye solo manipulación porque falta un recorrido medido autorizado. MySQL `CHECKSUM TABLE … EXTENDED` devolvió las mismas sumas antes y después en `stock_pallets`, `stock_reservations`, `inventory_movements`, `locations`, `location_capacity_settings` y `warehouse_plan_revisions`. Se guardó un escenario de capacidad. Las cinco capturas enlazadas pertenecen a la entrega anterior `7fa7ad7`. [Capturas anteriores](UBIKA_U15_OPERATIVA_HILO5.md#capturas-de-chrome-sobre-mysql-local)

## Evidencias y veredicto

| Control | Resultado |
| --- | --- |
| PHPUnit 11.5.55 · SQLite en memoria | 20 casos, 346 aserciones, incluido «dos entradas exactas de tres». |
| Mismo foco · MySQL 8.4.13 propio | 20 casos, 346 aserciones, esquema `wms_om001_hilo5_test`. |
| NIMBO · MySQL separado de las pruebas con restauración de esquema | 1 caso, 43 aserciones, esquema `wms_u15_demo` del mismo contenedor de Hilo 5. |
| Laravel y Vite | HTTP 200 local. Compilación Vite de 89 módulos a partir de dependencias copiadas desde la instalación local con los mismos locks. |
| Diff | Delta documental. Sin cambios en motores, pruebas, dependencias, perfiles ni configuración de activación. |

El foco usa `CrossDockingReceiptsTest.php`, `CrossDockingTest.php`, `EconomicAcceptanceTest.php`, `WarehouseVisualTest.php` y `CapacityPlanningTest.php` bajo `tests/Feature`. NIMBO usa `php vendor/bin/phpunit tests/Integration/U15OperationalLabTest.php` después de `U15OperationalLabSeeder` y `U15OperationalReplaySeeder`, con `WMS_U15_RETURN_RECEIPTS_BILLING=excluded`. Las conexiones se establecieron mediante variables del proceso. MySQL 33745 y Laravel 19445 fueron exclusivos del worktree. Vite se compiló sin abrir el puerto 5195.

**Veredicto.** Conforme en el alcance sintético ensayado. U15.4 queda lista para medir en campo y pendiente de autorización, contratación del tratamiento de retornos donde proceda y firmas de sus responsables. Los resultados U13.6 dependen de jornadas y mediciones reales. En Forge sigue desplegado `997556d` en `86145444`. Se observó también un aviso genérico de comando personalizado en Forge cuyo detalle no se investigó en este reensayo.

**Siguiente acción.** Hilo Maestro coteja este expediente en su candidato separado `codex/ubika-om001-corte6-hilo-maestro` y conserva el checklist para la futura ventana de Almacén. Desde CASA, aplicar DEC-001 y DEC-002, recuperar el SHA de Hilo 5 en un worktree limpio y usar recursos sintéticos propios si hay que repetir. La base de datos de este reensayo y los logs de sumas son locales a TRABAJO.
