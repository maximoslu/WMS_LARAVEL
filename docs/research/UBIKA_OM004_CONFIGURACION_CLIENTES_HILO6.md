# OM-004 · Configuración de clientes y seguimiento · Hilo 6

**18 de diciembre de 2026 · Administración · TRABAJO.** Rama `codex/ubika-om004-configuracion-clientes-hilo6`, creada en un worktree exclusivo de `C:/DEV/WMS_LARAVEL_PORTATIL`. Base remota cotejada `3bae75a89ecb1d732ab579ba752afe0934423f21` del octavo corte, con el relevo OM-003 incluido. La orden OM-004 se consultó en `32702e89418fc133cedfabf4c45dc1625898cc22`.

## Funciones verificadas en laboratorio

| Recorrido | Evidencia |
| --- | --- |
| Alta y edición | «Vista previa al guardar» muestra modalidad, preparación, rotación, circuito tradicional, visibilidad de stock y ocupación, PDF, mínimo por línea y estado de reservas. La tabla de módulos muestra las puertas existentes y distingue disponibilidad del entorno y ámbito de cliente, nave y usuario. |
| Selección incompatible | Al elegir unidades con redondeo por palés, se avisa en el resumen y junto al selector. Chrome verificó tolerancia y desaparición del aviso al elegir «Cantidad exacta». Laravel conserva la validación y los valores del intento rechazado. |
| Continuidad | Siete perfiles sintéticos recorren pedido, preparación, expedición y albarán. Delivery acredita 9.000→10.000 con dos palés de 5.000, 9.000→9.700 con palés de 5.000 y 4.700 y 9.000 exactas en unidades o mixto. La prueba de perfil comprueba 422 y ausencia de reserva ante palés insuficientes. Se conserva la demanda original, se audita la diferencia y se descuenta una sola vez al expedir. |
| Seguimiento | La métrica lleva a «Seguimiento de pedidos». El titular ve pedidos activos y hasta tres expediciones enviadas o completadas con fecha de salida, enlazadas al detalle existente. Los dos registros, pedido y expedición, deben pertenecer al titular. |
| Aislamiento | Atlas y Litoral se comprueban en ambos sentidos. Una expedición enlazada a un pedido ajeno queda excluida. El delegado de devoluciones no recibe el bloque y obtiene 403 en el detalle y el albarán. El comprador conserva su acceso por operación. También se ejecutaron los focos de adjuntos privados, revocación y 2FA. |

### Capturas

Chrome Administración/Trabajo, con usuarios y datos ficticios. El panel de seguimiento quedó visible bajo la cabecera móvil. A 390 px de ventana, el ancho de contenido y el ancho desplazable coincidieron en la ficha y el portal.

- [Ficha de edición en escritorio](evidencias/om004-clientes-hilo6/ficha-escritorio.jpg)
- [Seguimiento en móvil](evidencias/om004-clientes-hilo6/seguimiento-movil.jpg)

### Pruebas y publicación

- PHPUnit con `JointReleaseCompatibilityTest|CommercialHandlingTest|ClientLogisticsProfileTest|ClientPortalTest|PortalClosureTest|PortalExtensionAccessTest|IntegrationBuyerAccessTest` · **29 pruebas y 625 aserciones** en SQLite y el mismo resultado en MySQL 8.4.13.
- MySQL en `127.0.0.1:33776`, esquemas sintéticos `wms_om004_hilo6` y `wms_om004_hilo6_demo`. Laravel local en `127.0.0.1:19476`, correo en memoria y activos compilados. Una primera ejecución detectó la selección de una columna opcional no presente en MySQL. La consulta final reutiliza la relación nativa, y ambos motores pasaron de nuevo.
- Vite 7.3.8 compiló 89 módulos. `node --check`, Pint de PHP modificado y `git diff --check` conformes. La suite general corresponde al cruce del Hilo Maestro.
- `origin/main` cotejado en `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. Forge **86145444 · Deployed**, según cotejo de lectura del Hilo Maestro para OM-004. Producción y laboratorio conservan referencias distintas. [Despliegue cotejado](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86145444)

### Relevo

El principal de TRABAJO está en `main` local `39d4212aa38f457ef4b88ab3c1904c1e709c2ef0`, 144 commits por detrás de GitHub, con seis entradas modificadas y diez entradas sin seguimiento en la salida condensada. Conserva esos cambios ajenos. Los datos y registros sintéticos quedan localmente en TRABAJO. CASA no estaba accesible para cotejar su trabajo. La matriz U15.5 vigente mantiene las validaciones externas abiertas.

Hilo Maestro debe cruzar la rama publicada y ejecutar la suite general. En CASA, conservar primero los cambios locales, actualizar las referencias y recuperar la rama publicada para revisar ambos recorridos. La integración y el despliegue quedan fuera de esta entrega.
