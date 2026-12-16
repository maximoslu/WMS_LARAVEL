# U05.3 · Daños, evidencias y cuarentena

## Contrato de integración para Hilo 2

Corte inicial desplegado U05.1 en 79c56da. U05.3 reutiliza GoodsReceipt, GoodsReceiptLine, GoodsReceiptConfirmationService y GoodsReceiptStockApplicationService. El terminal PDA sigue en la rama del Hilo 2.

- La cantidad recibida conserva todas las unidades físicas en las líneas del albarán. Para un daño parcial, registrar antes de confirmar dos líneas con la composición, lotes y series reales: una conforme y otra con las unidades segregadas. La retención cubre una línea de daño completa. Así no se prorratean palés ni se asignan series por suposición.
- El adaptador de servidor usará ReceiptQuarantine::record(User, GoodsReceipt, GoodsReceiptLine, int quantity, string reason, UploadedFile evidence, string operationKey). La cantidad debe coincidir con la línea segregada y ser positiva. UUID por acción, acotado a la línea y actor. Reintento idéntico recupera el registro, conflicto si cambia la intención. Evidencia privada JPEG, PNG o PDF. El lector PDA y su recibo de confirmación conservan el contrato de U04.
- Antes de aplicar stock, el caso es pending; después, held. GoodsReceiptConfirmationService sigue siendo el único punto de confirmación. Este toma el bloqueo del albarán. La entrada dañada se contabiliza una vez, en una partida propia bloqueada. EligibleUnits, reservas, catálogo y previsión conservan la exclusión de las partidas bloqueadas. Sin ajuste ni salida para representar daños.
- InboundNotices::summary conserva received_units, pending_units y excess_units sobre demanda y llegadas de U05.1. admitted_units representa unidades aplicadas y admitidas, retained_units las contabilizadas todavía retenidas y pending_retention_units las segregadas aún sin contabilizar. La autorización del exceso sigue en U05.1 y se exige sobre cantidades físicas del albarán. No altera el caso de daño.
- Administración autorizada para cliente/nave revisa motivo, evidencia y stock. ReceiptQuarantine::release(User, GoodsReceipt, ReceiptQuarantineCase, string reason, string operationKey) registra el cambio a released, el auditor y un movimiento UNBLOCK de delta cero. La evidencia solo se descarga bajo los permisos del caso; nunca se incorpora al documento público de cliente.
- Referencia sintética 100/60/45 con 5 daños. Antes de autorizar exceso, 105 recibidas, 60 admitidas y 5 pendientes de retención. Después de autorizar y confirmar, 105 recibidas, 100 admitidas y 5 retenidas. La liberación auditada completa 105 admitidas, con el saldo físico intacto.

## Control de implementación · 16/12/2026 10:00 Madrid

Circuito básico en la rama propia, en validación. El alta registra una línea segregada y guarda su evidencia en el disco privado. La confirmación reutiliza la transacción de entrada y el bloqueo de identidad de lote. El caso, el movimiento de entrada y el estado del albarán cambian dentro de la misma transacción. La liberación registra UNBLOCK con saldo intacto. Previsión excluye la cuarentena incluso con la opción diagnóstica de incluir bloqueados. Vite compila 78 módulos. Pruebas focalizadas, SQLite general y MySQL aislado 8.4.13 en curso o pendientes. Main continúa en 79c56da. Forge 85932531 acreditado por Hilo 1. Hilo 1 conserva la primera ventana.

El adaptador del Hilo 2 debe guardar el caso y su evidencia en una operación confirmada antes de intentar la confirmación de stock. La autorización del exceso puede fallar después y el caso conserva su estado pendiente. Si hay que corregir un albarán con daño ya registrado y aún sin aplicar, se cancela conservando su historial y se prepara otro. Tras contabilizarlo se requiere el circuito autorizado de rectificación.

## Evidencia de laboratorio · 16/12/2026 10:10 Madrid

En `da48b05`, SQLite acreditó el caso integral (1 prueba / 50 aserciones). MySQL 8.4.13 pasó las seis pruebas focalizadas (189 aserciones). Antes de liberar, dos intentos de reserva fueron rechazados. Durante la liberación, tres conexiones quedaron esperando los bloqueos del albarán y de la partida. El reintento recuperó la misma decisión y solo uno de los pedidos reservó las cinco unidades. Quedaron una entrada y un desbloqueo de delta cero. La instalación aditiva conservó una entrada ya aplicada y su partida histórica de 15 unidades. Vite compiló 78 módulos y Pint pasó en PHP modificado.

El Hilo 2 recibió el contrato implementado. GitHub `79c56da` y Forge `85932531` desplegado se cotejaron directamente. `/up` y `/login` respondieron HTTP 200. U05.3 espera la suite general y el relevo de la ventana del Hilo 1. Avance formal 27/91.

## Candidata verificada · 16/12/2026 10:18 Madrid

SQLite general del código funcional `da48b05`: 1.176 pruebas, 9.465 aserciones. Foco final `a47c06b`: SQLite y MySQL 6 pruebas / 200 aserciones cada uno, incluida la descarga privada de PDF y PNG, el rechazo a un usuario de portal y el historial de un albarán cancelado antes de aplicar stock. Las pruebas finales separaron las carpetas de almacenamiento para evitar que dos procesos limpiaran el mismo disco de prueba. Se usaron ubicaciones sintéticas de código fijo para evitar colisiones de fábrica.

La aplicación registra las unidades físicas sin duplicados. Después de autorizar el exceso, se mantiene una partida bloqueada propia. La Administración autorizada para la nave y cliente puede liberarla con motivo, mediante una decisión de delta cero. La reversión de albaranes de cuarentena contabilizados requiere un procedimiento de rectificación independiente. La implantación del circuito no activa la recepción guiada ni los pilotos.

## Cruce con ubicaciones · 16/12/2026 10:25 Madrid

Hilo 1 liberó la ventana tras desplegar `124aebe` en Forge `85936326`. Ambos se cotejaron directamente. El árbol de aplicación, migraciones, recursos y pruebas coincide con el ensayo local `30ecf07`, que suma ambos cambios. Pruebas del cruce SQLite y MySQL 30/330 por motor. Incluyen cuarentena, U05.1, reservas, presentación de ubicaciones y excepción de TI-AUTOMOTIVE. Vite 78, Pint y diff conformes. El paso a main requiere la toma de ventana exclusiva y el cierre exige verificar el despliegue. Avance formal 27/91.

## Cierre productivo · 16/12/2026 10:31 Madrid · Administración / TRABAJO

U05.3 desplegada y verificada. GitHub main y el release activo coinciden en `516281708ee074986234ebc8ee005353a220a303`. Forge `85936771` figura como desplegado. La consulta de solo lectura `migrate:status` confirmó `2026_12_16_095000_create_receipt_quarantine_cases` aplicada en el lote 67. Salud y login HTTP 200. La nueva ruta de evidencia y la de tareas PDA devuelven 401 sin sesión. Se abrieron Entradas, un albarán existente y Avisos con sesión, en solo lectura. El ámbito consultado no tenía avisos existentes para abrir un resumen sin crear datos. Vite sirvió los archivos publicados por Forge. [GitHub](https://github.com/maximoslu/WMS_LARAVEL/commit/516281708ee074986234ebc8ee005353a220a303) · [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85936771) · [Consulta del esquema](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15539023).

Hilo 4 libera la ventana. Avance formal 28/91. Recepción guiada y pilotos inactivos. El Hilo 2 puede consumir el contrato y preparar la prueba integrada de 5 unidades dañadas fuera del disponible antes de solicitar su propia ventana. El circuito de albaranes ordinarios se mantiene. La revisión de una entrada con daño se hace desde su detalle; un albarán contabilizado requiere un procedimiento de rectificación independiente.

TRABAJO principal sigue en `39d4212` con sus seis cambios versionados y demás pendientes ajenos preservados. Estado local de CASA sin acceso directo. El cierre documental queda en la rama propia, con `main` en el código verificado y desplegado. Primera acción CASA o Hilo 2: hacer fetch preservando su checkout y cotejar `5162817` / `85936771` antes de conectar y verificar el adaptador en su laboratorio.

## Control inicial · 16/12/2026 Madrid · Administración / TRABAJO

DEC-001. Main GitHub 79c56da, Forge 85932531 acreditado en el cierre de Hilo 1 de las 09:43, 27/91. TRABAJO principal 39d4212 con seis cambios versionados y demás pendientes ajenos preservados. CASA no accesible. Worktree aislado codex/ubika-u05-3-hilo4 desde main, con laboratorio propio en 127.0.0.1:33553. Hilo 1 tiene prioridad para ubicaciones completas; U05.2 conserva su ramo y espera el circuito básico, U05.4 pertenece a Hilo 3.

DEC-002/003. Contrato publicado antes de implementación y pruebas. Primera acción exacta: integrar el registro por línea segregada, el bloqueo en la aplicación única de stock, el resumen y la liberación auditada. Preparar pruebas sintéticas. Actualizar este informe, el expediente, SESSION_LOG.md y memoria antes de pruebas largas. Conservar la ventana de Hilo 1 y el avance 27/91 hasta comprobar producción.

### Prompt de continuación

DEC-001. Identifica CASA o TRABAJO, origen de worktree, remoto y HEAD, verifica pendientes, lee relevos de Administración y Almacén y coteja GitHub/Forge. Conserva cambios ajenos.

DEC-002. Lee este informe y el expediente, conserva la evidencia, publica controles en la rama y entrega relevo autónomo si se interrumpe. DEC-003. Hilo 4 U05.3, perfil recomendado GPT-6.2 Sol extra alto. Ejecutar su circuito básico en la rama aislada sobre el último avance. Mantener PDA y pilotos desactivados y coordinar ventana antes de cualquier integración.
