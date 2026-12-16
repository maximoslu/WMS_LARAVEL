# Protección de liberaciones en cuarentena segregada

## Alcance y decisión

Administración, TRABAJO, Hilo 4. Rama `codex/ubika-cuarentena-segregada-hilo4` desde U05.4 `827731c`. GitHub main `5f85a0a` y Forge `85939083` cotejados directamente. El worktree deriva del repositorio `C:\DEV\WMS_LARAVEL_PORTATIL`. El principal sigue en `39d4212` con sus seis cambios versionados y demás pendientes ajenos. CASA queda sin cotejo local.

La liberación U05.3 conserva autorización, ámbito, idempotencia, evidencia y auditoría. Dentro de la transacción toma el bloqueo de la ubicación real de la partida por ID y nave mediante `LocationCapacityLock`. Relee el uso acreditado con `LocationAccreditation` y verifica la identidad de la partida antes de decidir. Si el uso acreditado es `quarantine`, devuelve un motivo operativo y conserva partida, estado, ubicación, saldo, ocupación y evidencia. El rechazo no emite UNBLOCK ni registra una liberación. Una ubicación comercial, una ficha con uso pendiente y los casos históricos sin perfil o sin FK mantienen el comportamiento previo. Los nombres, códigos y textos históricos no clasifican zonas.

El bloqueo se comparte con el guardado del perfil. Si la acreditación a cuarentena se confirma primero, una liberación concurrente debe releerla y rechazar. Una reclasificación posterior conserva el alcance del escritor de perfiles y no modifica retrospectivamente partidas. El circuito de ubicación ordinaria y la protección general de escritores pertenecen a los Hilos 2 y 1.

## Futuro traslado autorizado de mercancía retenida

Una operación independiente debe confirmar físicamente origen, destino y composición y autorizar actor, cliente, nave y motivo. Resolver las FK de ambos extremos, adquirir el bloqueo común por ID ascendente, releer ámbito, estado, acreditación y capacidad residual y confirmar el traslado y su recibo idempotente en la misma transacción. Mantener el bloqueo comercial durante el traslado, conservar el vínculo al caso y a la evidencia privada, y mantener lote, series y matrículas verificadas. Registrar origen, destino, cantidades y actor. Repartir ocupación entre origen y destino una sola vez y conservar saldo total. La liberación es una decisión posterior de Administración tras confirmar destino comercial y trazabilidad. Los cambios de nave requieren acordar custodia y ámbito de evidencia.

## Control y relevo

Validación del 16/12/2026. Suite Laravel con SQLite en memoria 1.218 pruebas y 9.831 aserciones. Foco de cuarentena SQLite 5/141 y foco combinado MySQL 8.4.13 43/396. Se acreditaron dos carreras. En la nueva, el cambio concurrente a zona segregada obtuvo primero el bloqueo y la liberación releyó el perfil tras esperar. Se rechazó sin modificar partida ni historial de liberación. La carrera previa mantuvo un único asiento UNBLOCK, una reserva y saldo intacto. Build Vite 80 módulos, Pint y diff conformes. Laboratorio propio `127.0.0.1:33563` detenido. Los procesos usaron carpetas de almacenamiento separadas.

Candidata de rama. Main y Forge mantienen `5f85a0a` / `85939083`. Avance formal 29/91. Próxima acción desde CASA: hacer fetch preservando los pendientes y cotejar la candidata con U05.4. Coordinar con Almacén qué zonas tienen uso acreditado y con los Hilos 1 y 2 el contrato de bloqueo y traslado antes de una eventual integración autorizada.

DEC-001. Identifica CASA o TRABAJO, valida remoto, relevo, ramas y Forge y preserva los trabajos ajenos.

DEC-002. Lee el expediente y este control, recupera la rama propia, conserva la evidencia y comprueba los resultados acreditados. DEC-003. Hilo 4, perfil recomendado alto. Completa o revisa únicamente la protección en su candidata. Ninguna integración o despliegue. Cualquier ensayo operativo requiere autorización y matriz de zonas acreditada.
