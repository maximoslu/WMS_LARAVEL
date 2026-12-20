# OM-011 · Portal de clientes y piloto de autoservicio

## Inicio · 20/12/2026 · Administración / TRABAJO

El checkout principal `C:/DEV/WMS_LARAVEL_PORTATIL` apunta a `39d4212` con seis cambios conocidos. Este laboratorio parte de la candidata OM-010 publicada `3947f5f9af1fa2987ab704124aa622ecd39179d4` en la rama `codex/ubika-om011-portal`. El Maestro lleva el cotejo y la implantación OM-010. Main remoto observado al iniciar `f18d2c5`; Forge `86290232` conforme al relevo OM-010. CASA no es accesible. [OM-010](https://github.com/maximoslu/WMS_LARAVEL/blob/3947f5f9af1fa2987ab704124aa622ecd39179d4/docs/research/UBIKA_HILO_MAESTRO_OM010.md) · [Benchmark 02](https://github.com/maximoslu/WMS_LARAVEL/blob/67491a123dcc0d949a48fdee1b2e936e9ed651e7/docs/research/UBIKA_MATRIZ_COMPETITIVA_02.csv)

Las puertas actuales de autoservicio son globales y están apagadas por defecto. Se prepara un modo acotado con autorización persistente, desactivación independiente y auditoría por cliente. El control alcanzará las rutas del cliente, las invitaciones, la gestión administrativa, el estimador optativo y los informes programados. Se conservará el circuito clásico y la configuración histórica cuando no se seleccione el modo acotado.

Pruebas pendientes. Laboratorio ficticio en puertos exclusivos 33831/19531. Reutilizar la evidencia OM-010 en lugar de repetir sus capturas. No hay cambios de producción. Reanudar en TRABAJO aplicando DEC-001, verificando el worktree y las puntas remotas. Aplicar DEC-002 desde este checkpoint. Implementar y probar el permiso acotado antes de publicar la candidata. Sin promover a main ni activar entorno real.

## Entrega funcional y reversión

La ficha de cliente incorpora una sección **Piloto de autoservicio**. Administración del ámbito puede activar con su contraseña actual o desactivar con un solo envío. La acción registra el cambio de estado y conserva el portal clásico, los datos de configuración, la mercancía y los permisos ya otorgados. Superadministración puede actuar sobre cualquier cliente y la visibilidad de Administración vinculada queda limitada a su cliente. Un cliente inactivo no admite nuevas altas de piloto.

Las rutas U08 de atención, informes, equipo, devoluciones, avisos de entrada, Excel, destinatarios y comunicaciones requieren autorización efectiva. El alcance administrativo, las descargas, las invitaciones y los informes programados se verifican también en servidor. La facturación y las integraciones conservan sus propios controles y, con el modo acotado, requieren además pertenecer al piloto. Revocar el piloto invalida las nuevas solicitudes y ejecuciones desde la siguiente petición, incluidas las sesiones abiertas. Los informes programados e invitaciones pendientes quedan guardados y respetan su cadencia y caducidad originales. Una ejecución ya iniciada puede terminar de forma consistente. El alta, la aceptación de invitación y el scheduler serializan su comprobación frente a la revocación en MySQL donde procede.

La migración `2026_12_20_120000_add_portal_self_service_pilot_to_clients.php` añade un booleano con valor inicial falso a `clients`. Desplegar el esquema con ambas banderas apagadas mantiene el comportamiento histórico. Para un piloto futuro autorizado, verificar primero `WMS_CLIENT_PORTAL_SELF_SERVICE_PILOT_ONLY=true`; solo después abrir `WMS_CLIENT_PORTAL_SELF_SERVICE_ENABLED=true`. Activar exclusivamente el cliente aprobado y comprobar las puertas optativas por separado. Con la puerta global activa y `PILOT_ONLY=false` se conserva el autoservicio global histórico, incluidos entornos que ya lo usan. Esa combinación queda fuera del procedimiento de piloto. La intervención de emergencia consiste en retirar el permiso del cliente en la ficha. Para detener todos los pilotos, apagar la puerta global mediante el procedimiento de configuración y recarga autorizado, verificar emisión web y scheduler y conservar la columna aditiva incluso si se retrocede el código. Retirar la columna elimina el registro de los permisos de participación y queda reservado a un ensayo o una reversión aprobada con respaldo.

El estimador mantiene su propia autorización. No se modificaron la valoración, los cargos, las compensaciones, la emisión ni los cobros. Se reutilizan las regresiones de privacidad del documento/cargo/extra y se distingue la homologación económica de OM-013 y OM-015. La documentación y la migración no implican activar clientes, correo, integraciones o acciones de stock.

## Evidencia del Benchmark 02

Los IDs se leen de la matriz original. «Cubre» indica la parte verificada en esta rama y «Otro alcance» conserva la evaluación de la matriz. Los resultados acreditan el portal en laboratorio. Falta comparar tiempos y autonomía con usuarios y tareas equivalentes de Ubika.

| ID | Capacidad | Resultado y brecha de OM-011 |
| --- | --- | --- |

| 01 | Navegación por roles | Cubre navegación condicional y retorno al clásico; falta validar el piloto con usuarios. |
| 02 | Buscador global | Otro alcance. Se conserva el buscador acreditado en OM-010. |
| 03 | Tablas densas y exportación filtrada | Cubre las exportaciones e informes propios existentes; falta comparación de tiempos y densidad. |
| 04 | Hoy, prioridades y cortes | Cubre Inicio del cliente y sus accesos por permiso; prioridades y cortes de almacén quedan en su circuito. |
| 05 | Accesibilidad y pasos comparables | Cubre la matriz Chrome y legibilidad; falta aceptación por usuarios y tecnologías de asistencia. |
| 06 | Multicliente y aislamiento | Cubre aislamiento de dos clientes, Administración fuera de ámbito y revocación del alcance. |
| 07 | Multialmacén | Otro alcance. Se preserva el alcance vigente de las consultas por almacén. |
| 08 | SKU, EAN, unidades, cajas y palés | Otro alcance. Se conserva el catálogo del cliente. |
| 09 | Stock físico y disponible | Cubre consulta clásica de stock y disponibilidad tras revocar, sin cambios de cálculo. |
| 10 | Lote, serie, fecha y FEFO | Cubre la preservación de la consulta de lotes, series y partidas; no se amplió la trazabilidad de almacén. |
| 11 | Matrícula y divisiones | Otro alcance. Se conservan matrículas y sus divisiones. |
| 12 | Entrada, booking y ASN | Cubre avisos de entrada y visibilidad según piloto; recepción y booking mantienen circuitos existentes. |
| 13 | Recepción guiada y excesos | OM-012 conserva la revisión del flujo de recepción. |
| 14 | Cuarentena y evidencia | OM-012 conserva inspección y cuarentena. El portal sigue consultando solo la evidencia autorizada. |
| 15 | Huecos, capacidades y reubicación | OM-012 conserva huecos y propuestas de ubicación. |
| 16 | PDA web, PIN y escaneo | OM-012 conserva terminal PDA y escaneo. |
| 17 | GS1, lector y confirmación idempotente | OM-012 conserva lectura e idempotencia física. |
| 18 | Picking guiado y faltantes | OM-012 conserva picking y faltantes. |
| 19 | Packing verificado | OM-012 conserva packing. |
| 20 | Expedición y manifiesto firmado | Cubre consulta clásica de documentos de entrada/salida; manifiesto y firma pertenecen a expedición. |
| 21 | Oleadas y cortes automáticos | OM-014 conserva oleadas y cortes avanzados. |
| 22 | Zonas, cubetas y consolidación | OM-012 y OM-014 conservan zonas, cubetas y consolidación. |
| 23 | Reposición automática | OM-014 conserva reaprovisionamiento avanzado. |
| 24 | Cross-docking | Otro alcance. Cross-docking mantiene su contrato vigente. |
| 25 | Flujos configurables por cliente | Cubre permisos y modo por cliente sin alterar perfiles logísticos ni el circuito clásico. |
| 26 | Expedición B2B y Amazon FBA | Otro alcance. Se preservan las opciones autorizadas de destinatario y la expedición B2B. |
| 27 | Inventarios y conteos | OM-012 conserva inventarios y recuentos. |
| 28 | Trazabilidad y kardex | Cubre acceso a informes de actividad y movimientos filtrados por cliente; no hay nuevo kardex. |
| 29 | Devolución y decisiones de calidad | Cubre acceso a devoluciones según ámbito; calidad y contabilización se mantienen. |
| 30 | Portal clásico, stock y pedidos | Cubre Inicio, pedidos, stock y albaranes clásicos al retirar el piloto. |
| 31 | Autoservicio de cliente | Cubre alta individual auditada y retirada inmediata para nuevas peticiones. Falta activación comercial y aceptación. |
| 32 | Portal comprador final | La identidad del comprador sigue separada; falta homologación externa y queda en su circuito. |
| 33 | Casos con fotos, informes y extras | Cubre atención, adjuntos por ámbito e informes; conserva extras y validación económica. |
| 34 | White-label y gestión de equipo | Cubre gestión de equipo e invitaciones. Sigue pendiente comparar y decidir el alcance white-label. |
| 35 | DECA y documentos privados | Cubre regresión de documentos privados y albaranes. Se mantiene la emisión DECA. |
| 36 | Preliquidación 3PL por eventos | OM-013 conserva preliquidación y fuentes de valoración. |
| 37 | Tarifas, mínimos y estimador | Cubre el acceso al estimador por puerta, permiso y ámbito. Tarifas reales y costes pertenecen a OM-013. |
| 38 | Emisión fiscal y rectificación | OM-013/015 conservan intercambio fiscal y homologación externa. |
| 39 | Agencias, etiquetas y seguimiento | OM-015 conserva las agencias y la homologación del transportista. |
| 40 | Reglas de agencia y contrarreembolso | OM-015 conserva reglas de agencia y contrarreembolso. |
| 41 | Informes y cuadros de mando | Cubre informe propio, descarga y pausa de programación por cliente. Queda aceptación de calendarios. |
| 42 | Previsión de stock y reposición | OM-014 conserva previsión y reposición. |
| 43 | Plano 2D, 3D y calor/replay | Otro alcance. Se conserva el visor de almacén. |
| 44 | Capacidad, personal y cortes | Otro alcance. Se conservan planificación, personal y cortes vigentes. |
| 45 | Semáforo por tarea sin balizas | Otro alcance. Se conserva semáforo de tareas. |
| 46 | API pública y escritura de catálogo | OM-015 conserva API e integraciones de catálogo. |
| 47 | Webhooks y reenvío | OM-015 conserva webhooks y reenvío. |
| 48 | Tiendas y marketplaces | OM-015 conserva tiendas y marketplaces. |
| 49 | ERP y contabilidad | OM-015 conserva ERP y contabilidad. |
| 50 | Automatizaciones y avisos | Cubre la parada de informes agendados por cliente y el alcance de sus comunicaciones. Entrega y tiempos reales pendientes. |
| 51 | Roles, 2FA, auditoría y revocación | Cubre roles, auditoría, revocación y continuidad del control 2FA existente. |
| 52 | Carga, escalado y disponibilidad | Otro alcance. Falta carga medida de un piloto autorizado. |
| 53 | Backups y restauración | Otro alcance. Se conserva el procedimiento U00. |
| 54 | Portabilidad por titular | Otro alcance. Los informes filtrados no constituyen una exportación integral del titular. |
| 55 | Formación y onboarding | Otro alcance. Queda aceptación y formación del piloto. |
| 56 | Gamificación de equipo | Otro alcance. No cambió formación o gamificación. |
| 57 | Soporte, precio, idiomas y salida comercial | Otro alcance. Soporte, precio, idiomas y salida comercial siguen como decisión de Dirección. |
| 58 | Importación asistida y revisión de documentos | Cubre acceso controlado a Excel e importación asistida existente. Validación con ficheros del piloto pendiente. |
| 59 | Particulares EDELVIVES y TI-AUTOMOTIVE | Otro alcance. Se conservan los perfiles y reglas vigentes de estos clientes. |
| 60 | Búsqueda continua y enlace etiqueta-producto | OM-012 conserva escaneo y correspondencia etiqueta–producto. |

## Verificación y pase al piloto · 20/12/2026 · Administración / TRABAJO

Candidata OM-011 en `codex/ubika-om011-portal`, código funcional `07e927325151107a6156c6ed0e58ab5bda88f9a9` y ajuste posterior de presentación de la ficha. SHA de partida y GitHub main al cierre `3947f5f9af1fa2987ab704124aa622ecd39179d4`. Forge **86292287** sobre ese main según cotejo del Hilo Maestro. Este worktree se mantuvo aislado de producción y del checkout principal; CASA queda sin cotejo directo.

- Laravel SQLite: 1.396 casos ejecutados, 1.395 aprobados, 1 omisión heredada y 14.022 aserciones. La suite contiene las tres primeras pruebas nuevas. La cuarta, sobre reapertura de una invitación pendiente, pasó en la batería final de 4 pruebas / 61 aserciones por motor.
- Foco final con las vistas definitivas: SQLite y MySQL 8.4.13 aislados, 31 pruebas / 395 aserciones por motor. Foco defensivo adicional de portal clásico, DECA, documentos privados, devoluciones y extensiones en SQLite, 55 / 387. Foco MySQL amplio, 21 / 467.
- Node 47/47, Vite 89 módulos, Pint de PHP modificado y `git diff --check` conformes. Las vistas definitivas utilizaron las mismas entradas y assets de Vite.
- Chrome 159.0.8154.59, 49/49 combinaciones de 7 pantallas y 7 tamaños. Medidas a 1.920 × 1.080, 1.536 × 864, 1.440 × 900, 1.366 × 768, 1.024 × 768, 768 × 1.024 y 390 × 844. Sin desplazamiento horizontal de la página, controles fuera del ancho ni solapamientos medidos. Se añadió el acceso desde las secciones de Editar cliente y se adaptó la tarjeta a los controles de la ficha.
- Chrome confirmó el rechazo en un segundo cliente y la retirada del acceso en la misma sesión de un titular. Stock y albaranes clásicos seguían disponibles. Desde Inicio, a 1.440 y 390 px, Stock, Pedidos y Albaranes están a un clic cada uno y el PDF propio se descarga en dos. Conteo desde una sesión iniciada, sin espera manual ni búsqueda de un documento entre varias páginas. El titular no necesita intervención de Administración para estas consultas una vez que su cuenta tiene permiso y el documento está publicado. Administración sí decide el piloto y las reglas de compartición. Falta medir tiempo de personas y carga operativa.
- MySQL aislado: alta limpia y reversión y reaplicación del único cambio de esquema sobre dos clientes sintéticos. Se conservaron las dos fichas, el historial de auditoría y cero habilitaciones posteriores a reaplicar. La huella de todas las filas ordenadas de `stock_pallets`, `stock_reservations` e `inventory_movements` fue idéntica antes y después del recorrido y la reversión. NIMBO conservó 162 físicas y 24 reservadas; DELTA, 480 físicas y 120 reservadas; ocho movimientos totales. No se repitieron pruebas de escritura en producción.
- Los servicios propios de MySQL y Laravel y los puertos 33831/19531 se detuvieron al cierre. El piloto queda pendiente de cliente nominal, alcance, informe que puede programarse, aceptación del titular, autorización comercial y fecha. OM-013 conserva liquidaciones y valoración; OM-015, conectores, canales externos y homologaciones.

### Capturas y datos de medición

- [Ficha administrativa de escritorio](evidencias/om011-portal/ficha-admin-1440.jpg) y [ficha administrativa móvil](evidencias/om011-portal/ficha-admin-390.jpg).
- [Inicio del titular seleccionado](evidencias/om011-portal/inicio-390.jpg) e [Inicio tras retirar el permiso](evidencias/om011-portal/inicio-revocado-390.jpg).
- [Atención móvil](evidencias/om011-portal/atencion-390.jpg), [informes](evidencias/om011-portal/informes-390.jpg) y [facturación con puerta independiente habilitada en laboratorio](evidencias/om011-portal/facturacion-390.jpg).
- [Matriz completa de resoluciones y anchos](evidencias/om011-portal/matriz-visual.csv).

### Relevo DEC-001 y DEC-002

En TRABAJO, comprobar remoto `maximoslu/WMS_LARAVEL`, HEAD, ramas y pendientes antes de editar. La evidencia de OM-011 y las 60 capacidades están aquí. Recuperar la punta publicada de `codex/ubika-om011-portal` en worktree independiente y verificar que el conjunto conserva el esquema aditivo, las dos puertas apagadas y el bloque de vistas de Administración. No repetir la matriz, los focos ni el almacenamiento si el árbol es equivalente. Antes de activar un piloto, Dirección debe resolver su alcance y aprobar la apertura separada; aplicar ambos pasos de configuración en el orden indicado y acordar responsable de revocación. Esta candidata sigue fuera de main y Forge.
