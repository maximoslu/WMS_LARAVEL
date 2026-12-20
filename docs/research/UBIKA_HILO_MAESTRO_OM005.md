# MAXIMO WMS · Hilo Maestro · OM-005

## Punto de control

18/12/2026, Administración, TRABAJO. [Orden OM-005 cotejada en GitHub](https://github.com/maximoslu/WMS_LARAVEL/blob/4f42aa68a40b9b94c0b603f97fa0d463d8763b83/docs/research/ORDEN_DIRECCION_OM005.md). Base `9f0813d44764de5c00d5c117f2926ac0b38ecffb`. Los cuatro archivos entre el árbol de aplicación probado `0fdedb32bb004b509d054bc47e1c51e92434344c` y la base son el maestro, el informe y la continuidad. Décimo corte `codex/ubika-om005-corte10-hilo-maestro`, worktree `C:/Users/jorge/.codex/worktrees/ubika-om005-corte10-hilo-maestro/WMS_LARAVEL`, Git común de `C:/DEV/WMS_LARAVEL_PORTATIL`. Principal `39d4212`, seis cambios versionados y 3.865 archivos ajenos sin seguimiento preservados. CASA sin acceso. En Chrome Administración/Trabajo, Forge `86145444` **Deployed** desde `997556d`, correspondiente a GitHub main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. [Cierre OM-004](UBIKA_HILO_MAESTRO_OM004.md) · [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86145444)

## P0 · PHP 8.4.29

Ventana del **18/12/2026, 20:30–21:15 Madrid**, vigente al cotejo de las 19:04. Dirección confirmó empresa cerrada y conformidad de Almacén y autorizó ejecutar una vez verificados los controles técnicos. La autorización está registrada. Se comprobó en Forge que **PHP 8.4.28** está instalado y que los dos sitios PHP usan la rama 8.4. Se conserva el inventario CLI/FPM, worker y scheduler de OM-003 y el procedimiento acotado de OM-004. La rama observada de Node queda fuera del aviso específico ya cotejado. [Panel PHP](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/php/settings) · [Sitios](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/sites) · [Aviso de Forge](https://laravel.com/forge/docs/knowledge-base/php-security-advisory-december-2026)

| Control | Evidencia actual | Responsable y acción mínima |
| --- | --- | --- |
| Baja actividad y ausencia de trabajos incompatibles por Almacén | Dirección confirmó empresa cerrada y conformidad de Almacén. Antes de iniciar, comprobar cola y ausencia de despliegue o gestión de paquetes simultáneos. | Maestro u operador de IT cotejan en la franja. |
| Acceso de recuperación independiente | La sesión autorizada de Forge permite leer su ficha. La ficha y ajustes consultados no acreditan una consola de recuperación del proveedor ni una vía alternativa probada. El acceso SSH temporal del 11/12 fue revocado, según su expediente. | El custodio de infraestructura designa operador y abre la consola de recuperación del VPS o la vía alternativa aprobada desde su canal autorizado. Confirmar resultado, sin transmitir credenciales. |
| Resguardo restaurable para ambos sitios y PHP/FPM | En Forge, las copias gestionadas de base requieren un plan superior y aparecen sin habilitar. La última restauración real acreditada es del WMS del 11/12. En los registros accesibles no consta un punto que cubra ambos sitios y configuración PHP/FPM para esta intervención. | El custodio coteja en su proveedor autorizado un punto recuperable, su referencia no sensible y fecha, discos/configuración cubiertos y procedimiento de retorno. Confirmar que no exige sobrescribir datos vigentes sin decisión separada. |

**Estado.** Antes de la franja y con dos controles técnicos pendientes. Se elevó a Dirección la intervención mínima del custodio. Si ambos controles se acreditan y la ventana está abierta, seguir únicamente el parche PHP 8.4.29 de OM-004, con comprobación previa, recuperación y smoke de los dos sitios, worker y scheduler. Si falta evidencia, detener. Si vence la franja, pedir una nueva. El respaldo integral U00, la restauración real y la promoción WMS conservan sus propias autorizaciones. No se contrató almacenamiento ni se cambió configuración. [Copias visibles en Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/storage/backups) · [Procedimiento PHP aprobado en OM-004](UBIKA_HILO_MAESTRO_OM004.md#p0--ventana-separada-para-php-84) · [Restauración U00 del 11/12](UBIKA_U00_I04_RESTAURACION_2026-12-11.md)

## Trabajo paralelo y matriz de partida

| Hilo | Tareas y alcance | Rama | Turno | MySQL loopback |
| --- | --- | --- | --- | --- |
| 1 | U06.5/U06.7/U15.1 · Etiquetas, avisos y recorrido | `codex/ubika-om005-operacion-hilo1` | `01a28a50-dcf5-7373-bd2a-e203f37cf24d` | 33781 |
| 2 | U09.6/U10.6/U13.1 · Intercambio neutral y costes | `codex/ubika-om005-economia-hilo2` | `01a28a50-df89-78c1-9acd-231821d88ccd` | 33782 |
| 4 | P0/U15.3 · Recuperación y portabilidad | `codex/ubika-om005-seguridad-recuperacion-hilo4` | `01a28a50-e236-7db2-8f0b-93ddd3966b10` | 33784 |
| 5 | U02.5/U12.6/U13.6/U15.4 · Buscador, geometría, calibración y piloto | `codex/ubika-om005-almacen-piloto-hilo5` | `01a28a50-e0f5-7d61-bf9f-c10896dce5ab` | 33785 |
| 6 | U10.1/U10.3/U10.4/U10.5/U15.1 · API y conectores | `codex/ubika-om005-integraciones-hilo6` | `01a28a50-de68-7cd0-83eb-06553f135ebd` | 33786 |

Hilo 7 reservado a mantenimiento. La matriz vigente parte de 29 cierres formales, 47 tareas validadas en laboratorio, 14 parciales y 1 pendiente. La integración tiene indicador aparte de 90/91. Las 15 tareas abiertas son U02.5, U06.5, U06.7, U09.6, U10.1, U10.3, U10.4, U10.5, U10.6, U12.6, U13.1, U13.6, U15.1, U15.3 y U15.4. Cada fila de cierre se cotejará con el criterio literal del maestro y con evidencia efectiva antes de fijar su situación técnica y sus dependencias externas.

## Décimo corte integrado

Árbol de aplicación `0f714d0c53019659727eaf2f6513cf4d55c8a9a1`. Motor GPT-6.2 Sol, razonamiento alto, cotejados en Codex. Los cinco deltas son ancestros. Las rutas comunes se fusionaron automáticamente, conservando los bloques autorizados. Hilo 7 quedó reservado.

| Hilo | Incremento validado por el propietario | Referencia |
| --- | --- | --- |
| 1 | Etiquetas y avisos de prueba sin envío y riesgo corregido por corte, estado y ámbito. SQLite y MySQL 31/631 por motor y recorrido HTTP 1/172 por motor. | [Entrega ffe6a9d](https://github.com/maximoslu/WMS_LARAVEL/blob/ffe6a9d4a419ab7095b1471dca58845ac529baa0/docs/research/UBIKA_OM005_OPERACION_HILO1.md) |
| 2 | Conciliación neutral por revisión y comprobación mensual de costes declarados. SQLite y MySQL 11/409 por motor. Carrera MySQL con una actualización y un conflicto 409, con un único registro de auditoría. | [Entrega 6da49db](https://github.com/maximoslu/WMS_LARAVEL/blob/6da49dba23b933f9ea1ab2eb9aea7e40aeaf3904/docs/research/UBIKA_OM005_ECONOMIA_HILO2.md) |
| 4 | P0 y cobertura U15.3. Reutiliza evidencia sin cambios de código ni arneses. Portabilidad 7/47 SQLite y 7/40 MySQL en OM-004, restauración sintética integral OM-002. | [Entrega 168c89a](https://github.com/maximoslu/WMS_LARAVEL/blob/168c89a34b749dfe0538cebdaefa43956d588a30/docs/research/UBIKA_OM005_SEGURIDAD_RECUPERACION_HILO4.md) |
| 5 | Medición reproducible de búsqueda, plantillas e importación geométrica, calibración agregada y acta física. SQLite y MySQL 61/879 por motor, 47 Node y Vite 89. | [Entrega d0ec275](https://github.com/maximoslu/WMS_LARAVEL/blob/d0ec275bd7363312e33503bb17d31ddfb5b8e107/docs/research/UBIKA_OM005_ALMACEN_PILOTO_HILO5.md) |
| 6 | API v1 para avisos y solicitudes idempotentes, diagnóstico, revocación y aislamiento por nave. SQLite y MySQL 27/695 por motor, Vite 89 y Chrome Administración/Trabajo. | [Entrega 9d76769](https://github.com/maximoslu/WMS_LARAVEL/blob/9d76769a2a78ec2e1bfa56dd3cb19354f1c38f62/docs/research/UBIKA_OM005_INTEGRACIONES_HILO6.md) |

Se corrigió antes del cierre un límite de ámbito en partidas retornables. El cruce incorpora el 404 para expediciones de un mismo cliente cuyo origen está fuera de las naves autorizadas y conserva la lista vacía para un origen autorizado con partidas revertidas. La API sigue cerrada en producción mediante el control del laboratorio. [Cola de Administración en Chrome](evidencias/om005-integraciones-hilo6/administracion-cola.jpg) · [Revocación visible en portal móvil](evidencias/om005-integraciones-hilo6/portal-conexion-movil.jpg)

## Las 15 tareas con criterios aún abiertos

La tercera columna se refiere al trabajo que se puede construir y ensayar en el alcance autorizado. La última columna identifica las condiciones para completar el criterio del maestro. Los acuerdos y verificaciones reales se mantienen pendientes aunque el tramo de laboratorio esté acreditado.

| Tarea | Criterio literal del maestro | Estado técnico | Evidencia verificable | Dependencia, responsable y acción mínima |
| --- | --- | --- | --- | --- |
| U02.5 | Integrar alertas y un acceso a resolución. Medir carga de consultas y acordar límites de respuesta con el volumen real; usar estados vacíos y explicaciones cuando falte información. | Sí, medición reproducible | Alertas, acceso y estados. MySQL sintético con 12.008 artículos, 36.008 partidas y 9.608 pedidos. p95 de Administración 174–237 ms. La alternativa fue peor en diez de doce combinaciones y se descartó. [H5](UBIKA_OM005_ALMACEN_PILOTO_HILO5.md) | Administración e IT fijan muestra, objetivo por rol y franja para medir red, navegador y escritura con volumen real. |
| U06.5 | Registrar envío, etiquetas y seguimiento mediante una interfaz de transportista. El primer conector se activa en U10; una etiqueta de prueba no se presenta como válida para transporte real. | Sí, tramo WMS | Simulador U10 y manifiesto con etiqueta marcada, tracking, cliente/nave, revocación y cancelación. Foco H1 31/631 por motor. [H1](UBIKA_OM005_OPERACION_HILO1.md) | Dirección, Transporte e IT. Elegir servicio y contrato, homologar formato/impresora, etiqueta, cancelación y seguimiento en el ámbito piloto. |
| U06.7 | Añadir cuenta atrás y pedidos en riesgo al panel cuando los datos lo permitan. Preparar avisos al destinatario según destinatarios y configuración autorizados, con pruebas sin envíos reales no deseados. | Sí, preparación técnica | Cuenta atrás sobre el corte asignado, riesgo sin salidas anuladas o ajenas y vista previa sin envío. Foco H1 31/631 por motor. [H1](UBIKA_OM005_OPERACION_HILO1.md) | Administración y Transporte. Aprobar calendario, zona y hora de corte, destinatarios, canal y texto por cliente, nave y servicio. |
| U09.6 | Concretar emisión fiscal: integración con el sistema de facturación utilizado por MAXIMO o módulo propio. Incluir series, PDF, impuestos, rectificaciones, pagos y registros exigidos. Verificar normativa y requisitos oficiales vigentes al implementarlo, incluida la solución Verifactu que corresponda. | Sí, intercambio neutral | Conciliación de cobros externos por revisión, conservando factura, PDF, historial y rectificaciones. Laboratorio 11/409 por motor y carrera MySQL de revisión. [H2](UBIKA_OM005_ECONOMIA_HILO2.md) | Dirección y Administración eligen el emisor o módulo fiscal. Homologar series, impuestos, PDF, rectificaciones, cobros y obligaciones aplicables con asesoría y entorno de prueba. |
| U10.1 | Publicar API versionada de artículos, entradas, pedidos, devoluciones y stock, con claves revocables por cliente, permisos, límites e identificadores externos. | Sí, contrato v1 y permisos en laboratorio | OpenAPI 1.2 con 30 operaciones, paridad con Laravel, claves revocables y permisos acotados, avisos de entrada y solicitudes de devolución idempotentes, diagnóstico de naves y partidas retornables. Una expedición de ese cliente fuera de las naves autorizadas devuelve 404. Una expedición autorizada con partidas revertidas admite lista vacía. [H6](UBIKA_OM005_INTEGRACIONES_HILO6.md) | IT y titulares aprueban ámbitos, cuotas, acceso y custodia, habilitan y verifican sólo un consumidor autorizado tras la decisión de publicación. |
| U10.3 | Seleccionar el primer conector según la operativa real y validar un ciclo completo. Registrar para cada conexión: pendiente, implementada en pruebas o comprobada con el servicio real. | Sí, ciclo de simulación. Elección externa pendiente | ERP, tienda y transportista tienen simuladores y diagnóstico de disponibilidad o revocación por conexión en Administración y portal. [H6](UBIKA_OM005_INTEGRACIONES_HILO6.md) | Dirección selecciona el primer conector con el titular. IT obtiene sandbox, versión del contrato y datos acreditados, y recorre el ciclo completo con el servicio escogido. |
| U10.4 | Integrar transportistas con contrato propio o del cliente: etiqueta, anulación, seguimiento, devolución y gestión de respuestas ambiguas. Prevenir altas o cargos duplicados tras timeouts. | Sí, simulador de transporte | Alta, seguimiento, cancelación y retorno con rechazo de repetición/timeout. Etiqueta del circuito WMS marcada como simulación. [H6](UBIKA_OM005_INTEGRACIONES_HILO6.md) | Transporte, titular e IT confirman agente pagador, servicio, formatos, estados, tiempos de cancelación, idempotencia y respuesta ante cargos ambiguos en el sandbox. |
| U10.5 | Integrar tiendas/marketplaces: catálogo, variantes, pedidos, cambios, anulaciones y sincronización de disponibilidad. Conciliar diferencias con trabajos periódicos. | Sí, simulador de comercio | Catálogo y variantes, pedidos y cambios, anulaciones y disponibilidad conciliable. Control de cliente, conexión revocable e idempotencia. [H6](UBIKA_OM005_INTEGRACIONES_HILO6.md) | Titular del comercio, proveedor e IT validan SKU y variantes, naves, fuente de disponibilidad, alcance de cambios/cancelaciones y conciliación con el canal elegido. |
| U10.6 | Completar conexiones contables/ERP y acceso de clientes a sus conexiones. Guardar credenciales cifradas y fuera del repositorio. | Sí, tramo neutral | Descarga del estado e importación autorizada por cliente, período y revisión. Frontera con API y portal de conexiones y cifrado nativo. [H2](UBIKA_OM005_ECONOMIA_HILO2.md) | IT, proveedor ERP y titular acuerdan mapeos, autenticación, transporte, custodia, permisos y sandbox. Cotejar un intercambio y su conciliación antes de activarlo. |
| U12.6 | Crear escenarios de distribución separados de la nave real y vistas multialmacén. Preparar distancias para optimizar recorridos. | Sí, escenarios y validación | Importación JSON en mm por nave con controles de códigos, medidas y solapes. Vista multialmacén y escenario separado sin editar plano real ni stock. [H5](UBIKA_OM005_ALMACEN_PILOTO_HILO5.md) | Instalaciones acredita cotas y fuente. Almacén mide y camina la ruta, valida sentidos, equipos y tránsito. |
| U13.1 | Ampliar indicadores: cumplimiento de cortes y plazos, errores, incidencias, productividad por tarea, ocupación, mermas y coste de servir por cliente. | Sí, validación para datos declarados | Indicadores acreditados y validador mensual con rechazo de importes inválidos, orígenes duplicados y cliente/mes ajenos. [H2](UBIKA_OM005_ECONOMIA_HILO2.md) | Dirección y Administración acreditan la fuente y el reparto de costes, concilian un mes real. Márgenes y coste de servir quedan sin valor hasta entonces. |
| U13.6 | Validar el modelo contra jornadas históricas y medir error; ajustar el panel del día con estimaciones útiles cuando exista muestra suficiente. | No, criterio completo. Sí, contraste agregado | CSV y MAE de plazas de cierre y carga pendiente, separados por muestra prospectiva y retrospectiva. Mínimo técnico de cinco jornadas por grupo. En el caso ficticio, MAE 2 y 1 plazas. Hoy conserva cifras acreditadas. [H5](UBIKA_OM005_ALMACEN_PILOTO_HILO5.md) | Dirección fija objetivo por pedido, unidad, corte, parciales y tolerancia. Almacén y Administración aportan jornadas conciliadas y separan muestra de ajuste. Hilos 2 y 5 cruzan pedido/línea, nave, salida y corte antes del ajuste de Hoy. |
| U15.1 | Ejecutar recorridos integrales por los perfiles y clientes activos: entrada, ubicación, reserva, preparación, carga, devolución, ajuste y facturación. | Sí en laboratorio. Recorridos de todos los clientes activos pendientes | Siete perfiles ficticios, Delivery y circuito clásico, trazabilidad integral de saldos, movimientos de stock y permisos de titular. Entradas 3+3+2 y salidas 5+2, una serie y cero reservas finales; cruces de devolución y facturación del corte. [H1](UBIKA_OM005_OPERACION_HILO1.md), [H5](UBIKA_OM005_ALMACEN_PILOTO_HILO5.md) y [H6](UBIKA_OM005_INTEGRACIONES_HILO6.md) | Almacén y Administración identifican perfiles activos, naves y operadores, firman conciliación de entradas, ubicación, reserva, preparación, carga, devolución, ajuste y facturación. Las homologaciones opcionales condicionan su propia activación. |
| U15.3 | Verificar permisos de extremo a extremo, 2FA, revocación, exportación completa de datos y documentos, copias y restauración en entorno aislado. La seguridad y los backups ya se trabajan desde U00; aquí se valida el conjunto. | Sí, alcance construible acreditado | Permisos, documentación privada, 2FA y revocación. Portabilidad propia con manifiesto y exclusión de terceros. Restauración aislada sintética de 128 migraciones, SQL y ambos discos. [H4](UBIKA_OM005_SEGURIDAD_RECUPERACION_HILO4.md) | Administración y Dirección fijan alcance, destinatario, cifrado y retención de la entrega. IT y Hilo Maestro acreditan custodia, copia y restauración reales, requisito para la promoción. |
| U15.4 | Ampliar la activación del piloto al resto de clientes/naves, conciliando antes/después. Documentar instrucciones y responsables de excepciones. | Sí, preparación. Activación pendiente | Guion y acta por cliente, nave y perfil con responsables, pruebas de equipos, acuses, conciliación y criterios de parada. [H5](UBIKA_OM005_ALMACEN_PILOTO_HILO5.md) | Dirección aprueba primer ámbito y ventana. Almacén, Instalaciones, IT y Administración ejecutan y firman por perfil antes de ampliar. |

**Impacto.** Los pendientes externos de agencia, tienda, ERP, fiscalidad, geometría, costes, calibración y piloto condicionan su propia activación. U02.5 aún requiere el límite con volumen real. La aceptación física U15.1 y U00 real siguen siendo controles del alcance que se vaya a publicar. El predictor por pedido y el ajuste de Hoy de U13.6 requieren definir el objetivo, conservar una predicción previa al corte y obtener una muestra conciliada con cobertura suficiente. Hoy conserva las cifras registradas. El acta U15.4 sigue sin firma y sin activación.

## Implantación por etapas y decisiones de Dirección

**P0 independiente.** El parche PHP tiene su propia ventana, operador y punto recuperable. La decisión sobre el circuito del WMS sigue otro expediente.

| Etapa | Alcance y controles de avance | Responsable |
| --- | --- | --- |
| 0 · Recuperabilidad del WMS | Autorizar U00 en ventana separada. Verificar el destino cifrado, cuota, permisos de custodia, recuperación privada de la clave y recinto aislado. Cotejar respaldo actual de BD y documentos, coherencia, SHA, hashes y restauración probada. Sólo pasar de etapa con la evidencia de restauración y responsable de retorno registrados. | Dirección autoriza, IT y Administración acreditan. |
| 1 · Circuito clásico | Proponer una release con las puertas optativas cerradas y los perfiles actuales intactos. En preflight comparar SHA, migraciones respecto de main, sentido de avance y retorno, cliente/nave, roles, puertas y reglas históricas de stock. Verificar agregados antes/después, `stock_pallets`, reservas, saldos y trazabilidad. Hacer smoke de login, recepción y documentos, ubicaciones, stock, pedidos, albaranes, cola y scheduler. Las escrituras de comprobación se ensayan con sintéticos. | Dirección aprueba ventana exclusiva y SHA, Administración y Almacén validan su circuito, IT ejecuta/recupera. |
| 2 · Piloto acotado | Designar cliente, nave y equipo. Firmar equipos, etiquetas, ubicaciones, perfiles, conciliación y criterios de parada. Activar una capacidad por ámbito y medir resultados con la muestra acordada. El resto de ámbitos conserva la operativa. | Almacén y Administración validan, Dirección autoriza la activación. |
| 3 · Homologación por integración | Confirmar contrato y entorno de pruebas de cada transportista, tienda, ERP y sistema fiscal. Acreditar idempotencia, seguridad, catálogo, importes, conciliación, cargos y destino antes de activar sólo la conexión autorizada. Mantener sus credenciales en el canal de custodia. | Dirección elige proveedores, Administración y propietarios homologan, IT valida integración y acceso. |

La propuesta del circuito clásico es viable si supera sus propios controles. Las etiquetas de transportista, avisos externos, fiscalidad, conectores, portabilidad, geometría y piloto avanzados tienen aceptaciones separadas. Sus pendientes no impiden proponer la etapa 1 cuando el alcance de publicación conserva las puertas cerradas. U00 real y la autorización expresa de promoción sí siguen siendo requisitos de la etapa 1.

**Puertas que debe comprobar la etapa 1.** Picking guiado, oleadas, reposición automática, procesos avanzados, API y conectores de laboratorio y formación comprueban su entorno o condición de uso. La facturación a cliente y comprador tienen puertas explícitas. Capacidades e inventarios conservan el perfil/ámbito y la habilitación nativa. El scheduler conserva los procesos históricos y añade consumidores que dependen de reglas, faltantes o programaciones existentes, además de conciliación de integración condicionada a laboratorio. Revisar la población efectiva de estas tablas y los interruptores del release antes de abrir tráfico. El objetivo es que los clientes existentes conserven sus opciones, incluidos Delivery y la excepción temporal de TI-AUTOMOTIVE.

**Parada y recuperación.** Frenar ante deriva de SHA/esquema, migración inesperada, fuga de ámbito, cambio de perfil, diferencia no conciliada de saldos/ubicaciones o regresión de servicios. Recuperar primero el código al punto anterior cuando admita el esquema expandido. Conservar datos y evidencias. Si hubo escrituras del flujo nuevo, suspender ese ámbito y conciliar antes de reabrir. La restauración integral exige autorización y cotejo de las operaciones posteriores al respaldo. [Inventario y retorno de migraciones](UBIKA_CORTE5_MIGRACIONES.md) · [Procedimiento de publicación y recuperación](UBIKA_HILO_MAESTRO_OM003.md#plan-de-publicación-wms-separado-del-parche)

**Decisiones mínimas de Jorge.** Mantener la decisión P0 ya dada y obtener los dos comprobantes técnicos. Autorizar por separado la copia y el ensayo de restauración U00 reales. Tras U00, fijar SHA, alcance clásico y ventana exclusiva de publicación. Para salir del alcance clásico, seleccionar el primer ámbito piloto y autorizar únicamente los proveedores o capacidades ya homologados en ese ámbito.

## Veredicto y pruebas conjuntas

**Fin de construcción técnica: SÍ, para el alcance realizable y autorizado de OM-005.** Los circuitos y herramientas que podían completarse sin definición comercial, datos reales o acceso operativo están integrados y probados. U13.6 sigue **no completo** en el criterio del maestro. El contraste agregado está construido, mientras que el pronóstico por pedido y el ajuste de Hoy quedan condicionados a definir el objetivo, los cortes, los parciales y la muestra real. U15.1 conserva su aceptación por cliente, nave y perfil. U15.4 sigue pendiente de activación efectiva y firma. No se convierte el dictamen técnico en cierre formal, homologación o autorización de publicación.

- Laravel SQLite en cuatro bloques sin solape. **1.376 casos y 13.858 aserciones**, con cero fallos y una omisión prevista del contrato aislado de faltantes cuando ya existe su tabla integrada.
- MySQL 8.4.13 propio en loopback. **65 pruebas y 1.497 aserciones** sin fallos u omisiones para expedición, integración, conciliación, capacidad, almacén visual, portal, Delivery, cross-docking y circuito clásico. El foco corregido del buscador pasó aparte en ambos motores con **3 pruebas y 15 aserciones** cada uno.
- El buscador conserva su consulta. La suite detectó que un nombre de empresa que coincidía con el término podía colocar Clientes antes de Pedidos. Se reprodujo con datos fijos y se cambió exclusivamente el test para comprobar el grupo de Pedidos por su clave. Se repitió el bloque SQLite afectado. El commit de prueba `bff745ff74d9a1214b43e718c9260032cde6ff91` conserva el código de aplicación en `0f714d0c53019659727eaf2f6513cf4d55c8a9a1`.
- **Circuito clásico en laboratorio.** El foco del Maestro pasó 22 aserciones en modo producción simulado. Recepción, expedición, pedidos y stock conservan acceso autorizado. API, simuladores de integración, picking de laboratorio y formación permanecen cerrados incluso al forzar sus indicadores en el ensayo. Los programadores nuevos no generan operaciones de negocio en el ámbito sin configuración. En la suite se preservan los siete perfiles, Delivery, saldos, reservas, trazabilidad y permisos.
- **47 casos Node, Vite 89 módulos, Pint en 31 PHP del delta y diff conformes.** Vite se compiló antes del último ajuste PHP de autorización. No cambiaron entradas, vistas, scripts, estilos, configuración ni dependencias de Vite después de esa compilación. OpenAPI 1.2 y las 30 operaciones de Laravel coinciden en el cotejo propio y en la prueba de contrato del corte.
- **Cero migraciones OM-005 y 38 respecto de main.** Se reutiliza el ciclo acreditado `90 → 128 → 90 → 128` con datos sintéticos, junto con la recuperación de código anterior sobre esquema 128. No se repitió el ensayo de restauración U15.3 porque se conservaron sus arneses y esquema. [Migraciones, ensayos y retorno](UBIKA_CORTE5_MIGRACIONES.md)
- **P0 separado, al cierre de laboratorio.** La franja 20:30–21:15 Madrid sigue vigente y autorizada. Dirección confirmó Almacén. Los dos comprobantes técnicos siguen pendientes: acceso de recuperación verificado y resguardo restaurable para ambos sitios y PHP/FPM. No se ejecutó el parche. La intervención empieza sólo dentro de la franja, con ambos comprobantes, operador y controles del procedimiento. Si la franja vence, se propone una nueva. La promoción WMS sigue **NO-GO** hasta U00 real, comprobaciones del alcance clásico y decisión expresa.

## Relevo DEC-001, DEC-002 y DEC-003

Worktree del corte limpio al publicar. MySQL propio de laboratorio detenido. Producción cotejada en GitHub main `997556d` y Forge `86145444` **Deployed**. El principal de TRABAJO sigue en `39d4212`, sin commits exclusivos frente a main y a 144 commits de la referencia remota. Conserva los seis cambios versionados y 3.865 archivos ajenos sin seguimiento. Resultados y esquemas sintéticos quedan en TRABAJO. CASA no es accesible para cotejar sus cambios.

Desde CASA, identificar equipo, origen, rama, HEAD y pendientes con DEC-001. Recuperar la punta exacta de `codex/ubika-om005-corte10-hilo-maestro` en un worktree propio. Con DEC-002, preservar cambios ajenos y evidencias. Con DEC-003, comprobar primero el estado de P0 y el expediente de las 15 tareas. La siguiente acción de producción es obtener del custodio los dos comprobantes, sin compartir credenciales. Para WMS, la siguiente decisión es autorizar copia y ensayo U00 y después, si resultan conformes, una publicación del circuito clásico con una ventana propia. No se inicia otra orden.

## Matriz de las 91 tareas

29 cerradas formalmente (31,87 %), 47 construidas y validadas en laboratorio (51,65 %), 14 parciales (15,38 %) y 1 pendiente (1,10 %). La integración de 90/91 (98,90 %) es independiente e incluye los 14 tramos parciales. El guion de U15.4 prepara una ampliación pendiente de autorización y ejecución.

| Tarea | Estado | Integrada en la candidata |
|---|---|---|
| U00.1 | Cerrada formalmente | Sí |
| U00.2 | Cerrada formalmente | Sí |
| U00.3 | Cerrada formalmente | Sí |
| U00.4 | Cerrada formalmente | Sí |
| U00.5 | Cerrada formalmente | Sí |
| U01.1 | Cerrada formalmente | Sí |
| U01.2 | Cerrada formalmente | Sí |
| U01.3 | Cerrada formalmente | Sí |
| U01.4 | Cerrada formalmente | Sí |
| U01.5 | Cerrada formalmente | Sí |
| U02.1 | Cerrada formalmente | Sí |
| U02.2 | Cerrada formalmente | Sí |
| U02.3 | Cerrada formalmente | Sí |
| U02.4 | Cerrada formalmente | Sí |
| U02.5 | Parcialmente construida | Sí, tramo parcial |
| U03.1 | Cerrada formalmente | Sí |
| U03.2 | Cerrada formalmente | Sí |
| U03.3 | Cerrada formalmente | Sí |
| U03.4 | Cerrada formalmente | Sí |
| U03.5 | Cerrada formalmente | Sí |
| U03.6 | Cerrada formalmente | Sí |
| U04.1 | Cerrada formalmente | Sí |
| U04.2 | Cerrada formalmente | Sí |
| U04.3 | Cerrada formalmente | Sí |
| U04.4 | Cerrada formalmente | Sí |
| U04.5 | Cerrada formalmente | Sí |
| U04.6 | Cerrada formalmente | Sí |
| U05.1 | Cerrada formalmente | Sí |
| U05.2 | Cerrada formalmente | Sí |
| U05.3 | Cerrada formalmente | Sí |
| U05.4 | Construida y validada en laboratorio | Sí |
| U05.5 | Construida y validada en laboratorio | Sí |
| U06.1 | Construida y validada en laboratorio | Sí |
| U06.2 | Construida y validada en laboratorio | Sí |
| U06.3 | Construida y validada en laboratorio | Sí |
| U06.4 | Construida y validada en laboratorio | Sí |
| U06.5 | Parcialmente construida | Sí, tramo parcial |
| U06.6 | Construida y validada en laboratorio | Sí |
| U06.7 | Parcialmente construida | Sí, tramo parcial |
| U07.1 | Construida y validada en laboratorio | Sí |
| U07.2 | Construida y validada en laboratorio | Sí |
| U07.3 | Construida y validada en laboratorio | Sí |
| U07.4 | Construida y validada en laboratorio | Sí |
| U07.5 | Construida y validada en laboratorio | Sí |
| U07.6 | Construida y validada en laboratorio | Sí |
| U08.1 | Construida y validada en laboratorio | Sí |
| U08.2 | Construida y validada en laboratorio | Sí |
| U08.3 | Construida y validada en laboratorio | Sí |
| U08.4 | Construida y validada en laboratorio | Sí |
| U08.5 | Construida y validada en laboratorio | Sí |
| U08.6 | Construida y validada en laboratorio | Sí |
| U09.1 | Construida y validada en laboratorio | Sí |
| U09.2 | Construida y validada en laboratorio | Sí |
| U09.3 | Construida y validada en laboratorio | Sí |
| U09.4 | Construida y validada en laboratorio | Sí |
| U09.5 | Construida y validada en laboratorio | Sí |
| U09.6 | Parcialmente construida | Sí, tramo parcial |
| U10.1 | Parcialmente construida | Sí, tramo parcial |
| U10.2 | Construida y validada en laboratorio | Sí |
| U10.3 | Parcialmente construida | Sí, tramo parcial |
| U10.4 | Parcialmente construida | Sí, tramo parcial |
| U10.5 | Parcialmente construida | Sí, tramo parcial |
| U10.6 | Parcialmente construida | Sí, tramo parcial |
| U11.1 | Construida y validada en laboratorio | Sí |
| U11.2 | Construida y validada en laboratorio | Sí |
| U11.3 | Construida y validada en laboratorio | Sí |
| U11.4 | Construida y validada en laboratorio | Sí |
| U11.5 | Construida y validada en laboratorio | Sí |
| U11.6 | Construida y validada en laboratorio | Sí |
| U11.7 | Construida y validada en laboratorio | Sí |
| U12.1 | Construida y validada en laboratorio | Sí |
| U12.2 | Construida y validada en laboratorio | Sí |
| U12.3 | Construida y validada en laboratorio | Sí |
| U12.4 | Construida y validada en laboratorio | Sí |
| U12.5 | Construida y validada en laboratorio | Sí |
| U12.6 | Parcialmente construida | Sí, tramo parcial |
| U13.1 | Parcialmente construida | Sí, tramo parcial |
| U13.2 | Construida y validada en laboratorio | Sí |
| U13.3 | Construida y validada en laboratorio | Sí |
| U13.4 | Construida y validada en laboratorio | Sí |
| U13.5 | Construida y validada en laboratorio | Sí |
| U13.6 | Parcialmente construida | Sí, tramo parcial |
| U14.1 | Construida y validada en laboratorio | Sí |
| U14.2 | Construida y validada en laboratorio | Sí |
| U14.3 | Construida y validada en laboratorio | Sí |
| U14.4 | Construida y validada en laboratorio | Sí |
| U15.1 | Parcialmente construida | Sí, tramo parcial |
| U15.2 | Construida y validada en laboratorio | Sí |
| U15.3 | Parcialmente construida | Sí, tramo parcial |
| U15.4 | Pendiente | No |
| U15.5 | Construida y validada en laboratorio | Sí |
