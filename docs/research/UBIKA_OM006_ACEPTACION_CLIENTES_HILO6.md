# OM-006 · Aceptación de clientes y portal · Hilo 6

## Punto de control · 18/12/2026 19:35 +01:00 · Administración / TRABAJO

Rama `codex/ubika-om006-aceptacion-clientes-hilo6`, worktree exclusivo originado en `C:/DEV/WMS_LARAVEL_PORTATIL`, con remoto `maximoslu/WMS_LARAVEL`. Base remota exacta `723d6a338a0693fd606165036bc1adc8f742c376` del décimo corte. Desde `0f714d0c53019659727eaf2f6513cf4d55c8a9a1` sólo difieren cuatro documentos y `GlobalSearchTest` en `bff745ff`. La entrega Hilo 6 `9d76769` es ancestro. Orden `08a880e46e4f3af6f864e9b70120fdb869b3033f` consultada por separado. Main `997556d` y Forge `86145444` según cotejo del Hilo Maestro. Principal `39d4212` con pendientes ajenos preservados. CASA no accesible.

El expediente [OM-005](UBIKA_HILO_MAESTRO_OM005.md) acredita la suite conjunta y el cierre de integraciones por cliente y nave. [OM-004](UBIKA_OM004_CONFIGURACION_CLIENTES_HILO6.md) acredita los siete perfiles, Delivery y el seguimiento. En OM-006 se comprobarán en el corte congelado el alta y la edición con valores históricos, las puertas desactivadas por defecto y los recorridos de titular, delegado y comprador. Sólo se corregirán bloqueos acreditados.

Puertos comprobados antes de reservar. MySQL sintético publicado en `127.0.0.1:33796`. Se prevé Laravel en `127.0.0.1:19496` con activos Vite del corte. Único archivo de este punto: el expediente. Validación nueva pendiente. La promoción y P0 corresponden al expediente del Maestro.

## Aceptación de la candidata · 18/12/2026 19:50 Madrid

**Dictamen del frente Clientes y portal:** apto para el preflight clásico en laboratorio con el delta probado `d4eb29f0f079debf9b1a067b396f5008b9b175a2`. La aceptación de clientes reales, la suite conjunta y la aprobación de publicación siguen en el expediente del Hilo Maestro.

### Corrección de release

Sobre la base exacta, un titular ficticio histórico con `portal_permissions=null` podía crear un caso de atención con la configuración por defecto y el comando procesaba un informe vencido. Se reprodujeron el 302 de la escritura y la generación de un informe en Laravel con entorno de producción simulado y esquema sintético.

`WMS_CLIENT_PORTAL_SELF_SERVICE_ENABLED` es falsa por defecto. Se aplica a rutas y enlaces de Excel, avisos de entrada, destinatarios, devoluciones, atención, informes, preferencias, equipo, gestión asociada e invitaciones. El scheduler no ejecuta el consumidor con la puerta apagada y la orden manual devuelve cero sin avanzar ni borrar la programación. Una invitación ya pendiente mantiene su estado hasta habilitar la función. El opt-in es por entorno y los permisos de cliente, titular, delegado y gestor se comprueban en sus rutas nativas.

Inicio, pedidos manuales y seguimiento, stock, citas, albaranes, perfil, notificaciones y 2FA voluntaria conservan su circuito. Facturación e integraciones conservan sus banderas independientes. Comprador y API continúan sujetos a sus puertas de laboratorio y a sus credenciales por operación o conexión.

### Matriz de configuración y aceptación

La ficha de cada perfil se inspeccionó en Chrome sobre el corte congelado. Los circuitos físicos reproducibles y Delivery 9.000→10.000, 9.000→9.700 y 9.000 exactas se toman de [OM-004](UBIKA_OM004_CONFIGURACION_CLIENTES_HILO6.md) y [OM-005](UBIKA_HILO_MAESTRO_OM005.md).

| Perfil sintético | Modalidad y selección guardada | Aceptación administrativa |
| --- | --- | --- |
| Atlas, palés completos | Palés, rotación y regla históricas | Valores visibles. El titular dispone de pedido manual, seguimiento, stock y albaranes con el autoservicio opcional apagado. |
| Litoral, unidades con lotes | Unidades, FEFO, regla histórica | FEFO y modalidad conservadas. La API de Atlas rechaza una variante vinculada a un artículo de Litoral con 404. |
| Ubicaciones | Palés, FIFO, regla histórica | FIFO conservado. Las ubicaciones continúan configurándose en su módulo propio. |
| Huecos | Palés, FEFO, regla histórica | FEFO conservado. Las restricciones del hueco continúan en Ubicaciones. |
| Unidades | Unidades, rotación y regla históricas | Modalidad conservada. |
| Palés, picos y unidades | Mixta, rotación y regla históricas, prefijo ficticio UNI- | Modalidad mixta y excepción de referencia conservadas. |
| Delivery | Palés, redondeo superior, 1.000 unidades de diferencia máxima, sin fraccionamiento | La edición de la ciudad ficticia conservó esos cuatro valores tras guardar y recargar. |

El alta `OM006-ALTA` se guardó con palés, operativa actual y reservas sin activar. Una lectura del esquema sintético verificó los siete perfiles y el alta persistida. El módulo de autoservicio aparecía desactivado. En el portal clásico a 390 px, Enter en la tarjeta de pedidos llevó al panel visible bajo la cabecera y la página quedó sin desplazamiento horizontal.

### Identidad, comunicaciones y primer conector

- Con la configuración inicial, HTTP devolvió 404 para `/api/v1/items` y `/mi-compra`, y 200 para `/login`. Con las puertas habilitadas expresamente en laboratorio, Atlas sólo recibió sus artículos y la variante ajena devolvió 404. La API empresarial rechazó el código de comprador con 401.
- La delegada ficticia vio las conexiones de Atlas y los dos módulos concedidos, sin controles de configuración de tienda ni enlaces de pedidos. El comprador sólo vio su expedición. La revocación por API devolvió 204 y la siguiente lectura 401. Al recargar Chrome, la sesión que estaba abierta volvió a pedir un código.
- Las pruebas verifican que el modo clásico deja intactos casos, programaciones, invitaciones y notificaciones. El correo del ensayo se mantuvo en memoria. Las demostraciones usaron datos ficticios.
- El primer conector debe responder al flujo prioritario de un cliente y una nave identificados. Dirección y el titular eligen ERP, tienda o agencia. IT verifica contrato versionado, sandbox, mapeos e identidad revocable. El proveedor y Operaciones acreditan un intercambio completo, la repetición sin duplicidad y la conciliación de resultado o saldo. Para transporte se añade la verificación de etiqueta, cancelación y ausencia de cargo duplicado. La decisión y la homologación afectan al módulo optativo U10. [Criterios y dependencias OM-005](UBIKA_OM005_INTEGRACIONES_HILO6.md)

### Pruebas y relevo

- Foco `ClientPortalReleaseGateTest|ClientPortalTest|ClientPortalReturnsTest|ClientPortalSelfServiceTest|PortalClosureTest|PortalExtensionAccessTest|IntegrationConnectorsTest|ClientLogisticsProfileTest`: **32 pruebas y 672 aserciones** en SQLite y el mismo resultado en MySQL 8.4.13.
- MySQL en `127.0.0.1:33796`: esquema ficticio `wms_om006_hilo6` para Chrome y `wms_om006_hilo6_tests` para PHPUnit. Laravel en `127.0.0.1:19496`. Vite 7.3.8 compiló 89 módulos del corte. Pint y diff conformes. El Maestro ejecuta la suite general con el delta integrado.
- Chrome Administración/Trabajo vinculado por la ventana y la pestaña inocua confirmadas. [Edición de Delivery](evidencias/om006-aceptacion-clientes-hilo6/edicion-delivery.jpg) · [Portal clásico móvil](evidencias/om006-aceptacion-clientes-hilo6/portal-clasico-movil.jpg).
- GitHub `origin/main` en `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. Forge **86145444 · Deployed**, según cotejo de lectura del Maestro. La configuración efectiva de producción queda para su preflight. El principal de TRABAJO está en `39d4212`, 144 commits por detrás, con seis entradas modificadas y diez sin seguimiento en la salida condensada. Los registros y la demostración pertenecen al laboratorio local. [Despliegue cotejado](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86145444)
- Hilo Maestro debe cruzar el delta y verificar la puerta apagada durante el preflight. En CASA, conservar primero los cambios propios, actualizar referencias y recuperar la rama publicada en otro worktree.

### Prompt de continuidad

DEC-001. Identifica CASA/TRABAJO, origen Git, ajenos, remotos, main y cotejo Forge. Conserva el principal. DEC-002. Usa exclusivamente la rama y laboratorio de Hilo 6, registra pruebas, decisiones y pendientes en este expediente y publica un delta seguro en desarrollo. Recupera el SHA de cierre y usa la matriz, pruebas y capturas ya acreditadas. Integra la corrección junto con el Maestro, ejecuta la suite conjunta y coteja que el autoservicio se mantiene apagado en el preflight clásico. La aceptación real, activaciones y producción requieren su autorización específica.
