# U15 · Aceptación administrativa y de clientes

18/12/2026 · Administración · TRABAJO · Hilo 6. Base de laboratorio `0bce6d86e1946e6de5775f3e0cc43893ec62a526`, confirmada por Hilo 3 y cotejada en GitHub. Rama `codex/ubika-u15-aceptacion-hilo6`, worktree aislado de `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. El principal sigue en `39d4212` con seis archivos versionados y demás pendientes ajenos. En CASA no se pudo consultar la carpeta `D:/dev/WMS_LARAVEL`. GitHub main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6` y Forge 86145444 coincidieron en la consulta de solo lectura. El control HTTP /up devolvió 200.

## Alcance y fuentes

U15.1 cubre la aceptación administrativa, el portal y la compatibilidad con los siete perfiles del quinto corte. U15.3 cubre permisos funcionales, documentos, revocación y segundo factor en laboratorio. Hilo 4 trata el aislamiento y las sesiones transversales, las exportaciones completas y el ensayo de restauración. U15.5 prepara la matriz. Los casos de carga, activación de clientes reales y respaldo real siguen su encargo y ventana propios.

Fuentes de la comparación: [maestro](../../MAXIMO_WMS_Plan_Ubika_2026-12-12.md), [estudio público de Ubika](UBIKA_WMS_ESTUDIO_2026-12-09.md), [expediente de U08](UBIKA_U08_PORTAL_HILO6.md) y [quinto corte](UBIKA_CORTE5_PUBLICACION.md). El estudio identifica pantallas observadas en la galería pública y capacidades descritas en la API, la guía PDA y la documentación de exportación. Las pantallas solo acreditan elementos visibles. Los permisos, conectores, rendimiento, restauración y fiscalidad del proveedor requieren evidencia externa.

## Alta y edición

La ficha usa la modalidad efectiva y los controles existentes. Las reglas de preparación identifican cuándo se exige una tolerancia y cuándo no procede fraccionar. La sección de módulos muestra el circuito tradicional, las reservas del cliente y los requisitos de entorno, nave, destinatario y permiso. Catálogo y Ubicaciones siguen siendo las fuentes de equivalencias y restricciones físicas. La ficha informa de su alcance y conserva los valores del cliente histórico. Cada activación avanzada conserva su control operativo original.

## Matriz funcional para U15.5

**Disponible** indica que hay evidencia del flujo indicado en el ámbito de su columna. **Parcial** delimita una función acreditada con pasos por validar. **Datos** requiere insumos reales, mediciones, tarifas o histórico. **Validación externa** requiere un tercero, equipo físico o una aceptación operativa autorizada.

| Función | Evidencia Ubika | MAXIMO en producción 997556d | MAXIMO en quinto corte | Pendiente |
| --- | --- | --- | --- | --- |
| U00 · Copia y restauración | La documentación pública describe exportación de datos. | Disponible según expediente U00 histórico. | Parcial. La actualización aislada 90→126→90→126 conserva históricos. | Validación externa de restauración y nueva copia bajo custodia autorizada. |
| U01 · Navegación y móvil | Menús por función observados en la galería. | Disponible. Parche de contraste en 997556d. | Disponible. El quinto corte incluye el parche. | Validación externa con usuarios y dispositivos del piloto. |
| U02 · Clientes y catálogo | Clientes y catálogo visibles; catálogo documentado por API. | Disponible el maestro de cliente, artículos y ubicaciones. | Disponible. Perfil, modalidades y reglas configurables. | Datos para equivalencias y restricciones de cada cliente. |
| U03 · Stock, lotes y trazabilidad | La galería muestra stock y caducidades; stock documentado por API. | Disponible inventario existente, lotes, matrículas, FIFO/FEFO y reservas según ámbito. | Disponible. Se concilian las salidas y la ocupación simulada. | Datos de caducidad, números de serie y unidades físicas de cada piloto. |
| U04–U05 · PDA, entrada y ubicación | Guía PDA de recepción y ubicación, demo de entradas y API de entradas previstas. | Parcial. Entrada, avisos y controles de piloto según los despliegues vigentes. | Disponible para el recorrido guiado ficticio. | Validación externa del lector, recorrido real y excepciones de calidad. |
| U06 · Preparación, packing, salida | La guía muestra preparación y embalaje; la galería muestra expedición. | Disponible el circuito tradicional y el PDF. | Disponible para la aceptación de reservas, carga, expedición y packing previstos. | Validación externa de lector, transportista y carga física. |
| U07 · Devoluciones y ajustes | Devoluciones visibles y documentadas en API. | Parcial. Operativa existente de inventario y cuarentena. | Disponible para solicitud, revisión y decisión del expediente ficticio. | Datos y validación externa de decisiones, compensaciones y stock real. |
| U08 · Portal, pedidos, atención y seguridad | Inicio, pedidos, destinatarios, devoluciones, facturas, seguridad y equipo visibles. | Parcial. Pedidos, stock y albaranes del cliente existentes. | Disponible para titular, delegado y comprador dentro de su ámbito y con las banderas del laboratorio. | Validación externa de acceso de clientes reales, entrega y soporte. |
| U09 · Facturación logística | Facturas y estimador visibles en la galería. | Parcial. Operaciones diarias existentes. | Disponible para cierre, factura compartida, liquidación y estimador del escenario ficticio. | Datos de tarifas, costes y fiscalidad. Validación externa del intercambio contable. |
| U10 · API, tiendas y transporte | API y webhooks documentados. Las integraciones comerciales se anuncian. | Estado de conexiones reales sin validar en esta aceptación. | Parcial. Cola, permisos, simulador de tienda y comprador por operación. | Validación externa de ERP, tiendas, transportistas y acuerdos de datos. |
| U11 · Oleadas, reposición y procesos | Guía PDA con reposición, preparación y embalaje. | Circuito tradicional; delta U11 en la candidata. | Disponible para escenarios ficticios de oleadas, reposición, reglas comerciales y B2B/FBA por destinatario. | Validación externa del lector y de la operación por cliente y nave. |
| U12 · Plano y 3D | Vista de nave visible en galería. | Ubicaciones existentes; visor de candidata. | Disponible para la geometría ficticia y datos enlazados. | Datos medidos de naves y validación física. |
| U13 · Dirección y simulación | Panel y previsión visibles. | Las nuevas pantallas se cotejan en laboratorio. | Parcial. Indicadores, capacidad condicionada y escenarios ficticios. | Datos de capacidad, demanda, coste y calibración histórica. |
| U14 · Formación y arranque | Hay guía pública PDA. | Las guías y prácticas de U14 se cotejan en laboratorio. | Parcial. Prácticas y supervisión con comprobantes ficticios. | Validación externa con operarios y recorridos de puesta en marcha. |
| U15 · Aceptación y similitud | Evidencia pública de pantallas, API y guías. | Producción sigue en 997556d. | Parcial. Aceptación de Administración y portal y preparación de esta matriz. | Validación externa de demanda real, restauración, dispositivos y puesta en marcha. |

La interpretación asistida de pedidos pegados desde correo o Excel permanece en el plan de una fase posterior. La importación Excel actual es un recorrido estructurado con previsualización, validación e idempotencia.

## Resultados de aceptación

### Administración y siete perfiles

| Perfil del corte | Evidencia automatizada |
| --- | --- |
| Unidades | Pedido, reserva, carga, expedición y PDF con saldo conciliado. |
| Unidades y lotes | Se conserva el lote y se descuenta una sola vez. |
| Ubicaciones | Se conserva la ubicación de stock al expedir. |
| Huecos | Se conserva el hueco acreditado y su ámbito. |
| Palés completos | Se mantiene la modalidad histórica y su cantidad. |
| Palés, picos y unidades | Se combinan las tres líneas con sus equivalencias nativas. |
| Delivery | Se mantiene el destino en el albarán y se valida la autorización comercial por separado. |

Los siete casos prueban el circuito clásico con reserva cuando está configurada, descarga del PDF, stock esperado, ausencia de doble descuento y rechazo de un pedido de otro cliente. Un alta tradicional adicional conservó la configuración de preparación nula y las reservas desactivadas. En Delivery se validaron 9.000→10.000 en dos palés de 5.000, 9.000→9.700 usando las cantidades reales de las matrículas, y 9.000 exactas en unidades o modalidad mixta. La selección insuficiente obtuvo 422 sin reserva ni autorización. El evento de auditoría conservó responsable, motivo y diferencia de 1.000 unidades, también tras el reintento. El movimiento de inventario se aplicó en el albarán.

En Chrome, el rechazo de una regla de palés para un cliente de unidades borraba su código comercial porque el nombre de campo también se utiliza para códigos de seguridad excluidos de la sesión. La ficha ahora conserva el campo comercial tras el rechazo. Los códigos de autenticación siguen excluidos. Chrome repitió el error con `U15-ERROR` conservado y verificó el cliente Delivery ficticio guardado con tolerancia de 1.000 y fraccionamiento desactivado.

### Portal y permisos

| Actor | Navegador en laboratorio | Pruebas HTTP y de integración |
| --- | --- | --- |
| Titular Atlas | Inicio móvil, stock, alta manual, Excel, avisos, atención y devoluciones. | Pedido tradicional, Excel válido e inválido y su reintento, aviso de entrada, seguimiento y albaranes, atención y adjuntos privados, informes y devolución decidida por Administración. |
| Delegada Atlas | Factura compartida LAB/006, liquidación de 28,13 €, acceso al estimador y rechazo 403 en Excel. | Módulos por permiso, estimación, tiendas simuladas de solo lectura y revocación del delegado. |
| Titular Litoral | Factura LAB/007. El enlace al PDF de Atlas respondió 404. | Documentos no compartidos, enlaces expirados y aislamiento de albaranes, stock, pedidos, importaciones y adjuntos. |
| Comprador | Atlas consultó su expedición y solicitó devolución. La solicitud apareció pendiente de revisión. Litoral consultó otra operación y no vio la solicitud de Atlas. | Solicitud idempotente, seguimiento tras autorizar el expediente de devolución, expiración y revocación, rechazo de recursos fuera de la compra. |
| Administración y cliente | Alta y edición comprobadas en escritorio y móvil. | Inscripción 2FA opcional, desafío, recuperación de un uso y revocación. |

En Chrome, el acceso de comprador respondió 404 con la bandera apagada y funcionó una vez autorizada únicamente en la instancia local. El flujo de devolución, su resolución y los cambios de stock se acreditan con pruebas automatizadas. La aceptación con dispositivos, cuentas reales y terceros sigue pendiente de su ventana.

### Capturas

- [Edición de Delivery en escritorio](evidencias/u15-aceptacion-hilo6/edicion-delivery-escritorio.jpg).
- [Rechazo de regla incompatible en móvil](evidencias/u15-aceptacion-hilo6/alta-validacion-movil.jpg).
- [Titular Atlas en móvil](evidencias/u15-aceptacion-hilo6/portal-titular-movil.jpg).
- [Facturación de la delegada en móvil](evidencias/u15-aceptacion-hilo6/facturacion-delegada-movil.jpg).
- [Solicitud de devolución del comprador en móvil](evidencias/u15-aceptacion-hilo6/comprador-devolucion-movil.jpg).

### Pruebas de cierre

- Suite Laravel final con SQLite, 1.335 casos en cinco lotes sin solapamiento, 1.334 aprobados y 12.884 aserciones. Una omisión prevista de la fuente simulada de faltantes al estar disponible la tabla real.
- Foco amplio de perfiles, permisos, portal y documentos, 79 pruebas y 911 aserciones por motor en SQLite y MySQL 8.4.13 aislado. Tras corregir el campo comercial de la ficha se repitió el foco de Administración, compatibilidad y Delivery con 33 pruebas y 402 aserciones por motor.
- Vite 89 módulos, Pint de los cuatro PHP modificados y revisión de diff conformes. El delta de aceptación no añade migraciones.
- PHP y MySQL de laboratorio detenidos. Solo están en TRABAJO los datos ficticios y registros detallados ignorados por Git. Forge y el principal permanecieron en consulta de solo lectura.

## Relevo

DEC-001. Identifica el equipo, Git común, pendientes, remoto, main y Forge. Recupera `0bce6d8` y la rama del Hilo 6 en un worktree limpio. DEC-002. Preserva ajenos y deja base, evidencias, pruebas, estado de GitHub, Forge y primera acción. DEC-003. Respeta las activaciones por ámbito y mantén los flujos históricos. Hilo 3 conserva el cruce conjunto y Hilo 4 valida los controles transversales. El respaldo real y el cierre en producción siguen abiertos.
