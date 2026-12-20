# OM-008 · Aceptación económica final · Hilo 2

18/12/2026, 22:23 Madrid · Administración / TRABAJO. Rama
`codex/ubika-om008-2-hilo2` sobre `f1d3fac3c6a86c4130220b5268c4765dc7fe8b3f`. Código y pruebas
iguales a `48efe560152032b3756beb21cf685746c2fe5555`. Orden
`754cbcf4d4fa6361f7e0180378664231812eb971` y cierre OM-007 `8c38d809750933e4038cd4d0db2edd603308d982`.
Implantación OM-007 cancelada. El laboratorio y el checkout principal se mantienen aislados.

## Aceptación clásica

SQLite y MySQL aislado en `127.0.0.1:33812`, **1 prueba y 39 aserciones nuevas por motor**.
Con DECA habilitado y una URL sin HTTPS, la expedición se bloqueó y conservó las 1.000 unidades,
el estado anterior y cero documentos. Con una URL HTTPS ficticia, la expedición de 200 dejó 800
unidades. El reintento conservó el saldo y un solo DECA. La descarga conservó el PDF original
byte a byte tras cambiar el nombre ficticio del cliente. Facturación, cobros, avisos, informes,
tareas e integraciones quedaron sin registros nuevos. El único tipo de trabajo en cola fue la
evaluación histórica de alertas. Se conserva la evidencia OM-006 de facturación y documentos
históricos y scheduler con las puertas apagadas, **2 pruebas y 83 aserciones por motor**.

Para la futura ventana, cotejar el valor efectivo de DECA. Cuando esté habilitado, acreditar
presencia de URL HTTPS y configuración del transportista sin revelar sus valores. Registrar
las puertas económicas, scheduler y trabajos configurados. OM-007 dejó ese cotejo pendiente.

## Arnés de conciliación

Cotejado el SHA público H1 `622109fec46154dc554f2bd4284e4b924ccd97d2`. El CLI usa consultas
`SELECT` paginadas de cobertura explícita, en MySQL con instantánea de sólo lectura y en SQLite con
el fichero abierto en sólo lectura. La comparación opera sobre los ficheros de salida. Se ejecutó
una captura `expanded` del arnés publicado en el MySQL propiedad de Hilo 2, con una partida
ficticia persistente. El control independiente comprobó **127 tablas con igual recuento y checksum
antes y después**, y el cierre de la captura incluyó una partida. Se conservó la evidencia
sintética sólo en el worktree de TRABAJO. Este cotejo acredita la captura ensayada en MySQL.
La cobertura funcional y los otros modos conservan la evidencia publicada por Hilo 1.

## Decisiones para una futura autorización

- **Emisión fiscal y cobros.** Dirección y Administración identifican el emisor efectivo y acuerdan
  con el proveedor y la asesoría los requisitos y el ensayo de factura, rectificación y cobro.
  El intercambio neutral conserva su validación de laboratorio. La emisión externa permanece optativa.
- **ERP.** IT, titular y proveedor fijan primer ámbito, mapeo, transporte, custodia, permisos y
  entorno de ensayo. Activar sólo bajo autorización separada y tras acreditar el recorrido.
- **Coste de servir.** Administración aporta un mes por cliente con fuente y reparto acreditados
  para personal, equipos y demás costes. Dirección aprueba cobertura y criterio de imputación.
  El indicador de coste real y el margen quedan sin dato acreditado hasta el cotejo.

La aceptación económica de laboratorio es conforme. Las dependencias de emisión, ERP y costes
son optativas. La configuración económica efectiva y DECA permanecen como controles del preflight
productivo, separados de esta aceptación.

## Evidencia y relevo

`storage/logs/Om008LegacyDecaEconomyTest.php` y `storage/logs/om008-readonly-control.php` son arneses
ignorados en el worktree de TRABAJO. Las dependencias copiadas desde el corte acreditado coincidieron
con 129 entradas y referencias de `composer.lock`. Pint dirigido y `git diff --check` conformes.
El delta contiene sólo este expediente. Se comprobó igualdad de aplicación, pruebas, configuración,
migraciones y locks con el SHA funcional. El Hilo Maestro conserva suite general y build.

Git común de `C:/DEV/WMS_LARAVEL_PORTATIL`. El principal `39d4212` conserva seis cambios versionados
y 3.865 archivos ajenos sin seguimiento. CASA no visible desde TRABAJO. GitHub `main`
`997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. Forge `86145444` **Desplegado** según la lectura
acreditada de OM-007. La orden cancela la implantación nocturna y limita esta aceptación al laboratorio.

Desde CASA, aplicar DEC-001, verificar origen, estado y remoto antes de recuperar el SHA publicado
en worktree independiente. Aplicar DEC-002, partir del foco acreditado y registrar el cotejo de
perfiles efectivos sólo cuando proceda según la ventana autorizada. Mantener DEC-003, sin producción
ni activaciones.