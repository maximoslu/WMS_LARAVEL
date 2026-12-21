# OM-019 · Acta de implantación controlada y aceptación en almacén

## Relevo y decisión

21/12/2026 · Administración / TRABAJO · Hilo Maestro. La [orden de Dirección](https://github.com/maximoslu/WMS_LARAVEL/issues/1#issuecomment-7912164054) autoriza el despliegue y la única migración del rol, tras acreditar la recuperación. Candidata exacta `e1a990d124a7fd51e6c03e02acde8bd50168df5a`, rama `codex/ubika-om019`, limpia y sincronizada. El checkout principal `C:/DEV/WMS_LARAVEL_PORTATIL` sigue en `39d4212a`, con seis cambios versionados y 3.865 archivos ajenos conservados. CASA queda por cotejar desde ese equipo.

**NO GO por recuperación.** No se encontró una copia restaurada del esquema activo de 131 migraciones en la custodia local de TRABAJO, la carpeta corporativa de respaldos examinada ni el expediente U00. Dirección mantiene la autorización y exige ese control antes de la promoción. Se conserva `main` en la base y no se ejecutó migración, despliegue, pausa ni alta real. La verificación posterior de huellas queda pendiente.

## Controles de entrada

| Control | Evidencia |
| --- | --- |
| Árbol autorizado | La candidata es descendiente directa de `97ae07fbfb37742b8c43af12736a4bcf55cc708d`. El diff contiene una sola migración `2026_12_21_103000_add_warehouse_operator_role.php`. Difusión por avance rápido y una sola release. |
| GitHub y Forge | `main` y [Forge 86347828](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86347828) alineados con la base del parche de Pedidos de Almacén al precorte. Retorno ordinario a esa release con dependencias y assets conservados. |
| Esquema y runtime | PHP 8.4.29, MySQL 8.4.9, 131 migraciones, ninguna pendiente y cero filas del rol nuevo. La migración sólo incorpora el rol `operario`. Se verificó aplicación, retirada en vacío, reaplicación y bloqueo de retirada con cuentas en MySQL aislado. |
| Existencias | Captura consistente de sólo lectura de las cinco tablas de partidas, reservas, movimientos, matrículas y series. Los conjuntos de EDELVIVES y TI-AUTOMOTIVE se resolvieron por sus códigos, una coincidencia por cliente. El control posterior debe comparar las mismas huellas y explicar cualquier cambio concurrente por su asiento real. [Precorte de Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15789043). |
| Servicio | `/up`, `/login` y `/terminal-pda` respondieron HTTP 200 al precorte. Worker en ejecución y scheduler cada minuto. Cero trabajos pendientes, reservados o fallidos recientes. Pedidos muestra el selector clásico con EDELVIVES, TI AUTOMOTIVE y PRUEBA S.L. El control de configuración confirma DECA activo. La lectura no generó documentos, movimientos ni correos. |
| Laboratorio | Resultado exacto en [expediente de la candidata](WMS_OM019_ALMACEN_OPERARIO.md). Laravel 1.416/14.739 y una omisión prevista, MySQL 52/1.558 más carrera 1/6, JavaScript 50, Vite 89, Pint y diff conformes. Antes de recibir la indicación de reutilizar las pruebas, el precorte repitió sólo el foco de 29/971 por motor. Las dos cuentas ficticias existentes quedan en el laboratorio aislado. |
| Recuperación | `WMS-OM009-20261220T085320Z.tar.age` autenticado hoy con age, 199.329.480 bytes, salida descartada. [Restauración acreditada](https://github.com/maximoslu/WMS_LARAVEL/blob/1b233a9ed510491300f9568b9fa7e1d3c2255255/docs/research/UBIKA_HILO_MAESTRO_OM009.md) sobre 90 migraciones, 63 tablas, 21.696 filas y 915 archivos cotejados. Es un punto anterior a la base operativa actual de 131. |
| Piloto | PRUEBA S.L. aparece una vez y tiene una única nave propia activa. Dirección designó al rol Almacén como supervisor y autorizó picking guiado sólo en ese par. A la lectura, el cliente tenía cero concesiones activas, reservas de cliente deshabilitadas y ningún perfil de packing habilitado en el par. La fecha real de activación en Madrid queda por registrar después de recuperar y desplegar. [Control de Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15789265). |

## Ventana U00 y secuencia de apertura

Reservar **45–60 minutos** para preflight, copia, transferencia, restauración y acta. La estimación separa la interrupción de la recuperación. Limitar la pausa productiva a **cinco minutos** para drenar y capturar. La ejecución histórica pudo reabrir en 81 segundos, referencia que se mide de nuevo. Alcanzado el límite, abortar la captura, reabrir el sitio y verificar el worker. Transferir y restaurar después de reabrir.

1. IT designa titular y suplente, valida el canal temporal sólo para `forge` con huella de servidor comprobada y deja prevista su revocación. Verifica cuota y permiso en destino privado separado de la identidad, espacio y aislamiento del recinto de restauración y validación privada de la clave custodiada. Preparar reversión por código con Forge 86347828.
2. Almacén y Administración acuerdan hora y contacto de parada. Concluyen operaciones en curso y detienen nuevos trabajos web/PDA/portal, importaciones y productores externos. IT comprueba solicitudes en vuelo, scheduler y worker, asegura la cola sin trabajos incompatibles y reanuda el servicio al cerrar la captura.
3. Capturar SQL consistente, manifiesto y discos de documentos mediante U00. Cifrar, transferir a custodia corporativa e igualar tamaño y huella. Restaurar MySQL en recinto nuevo y sin conexiones de escritura a producción. Exigir 131 migraciones iguales a origen, integridad, documentos, salud y conciliación sin diferencias de partidas, reservas, movimientos, matrículas y series. Cotejar también EDELVIVES y TI-AUTOMOTIVE y publicar sólo resultados agregados.
4. Con acta GO, cotejar de nuevo base de `main`, Forge y migraciones. Promover el SHA validado por avance rápido. Verificar en la release activa la única migración, `131 → 132`, las rutas y permisos, las mismas cinco huellas, la cola, agenda y `HTTP 200` de salud y acceso. Comparar en el mismo punto lógico o justificar todo cambio con el asiento real. En caso crítico, bloquear automatización, activar la release anterior y preservar el rol si tiene dependencias.

Almacén supervisa desde el panel con una concesión U04 explícita. El generador exige además que `supervisor_id` identifique una cuenta de Administración o Superadmin autorizada en el par. Se requiere esa cuenta técnica ya existente, sin elevar el rol de Almacén. Antes de habilitar picking deben estar acreditados las reservas y el perfil de packing de PRUEBA S.L. El ajuste acotado se tramita por GitHub y Forge, con `since` igual al inicio efectivo en Madrid, sin incluir pedidos históricos. Hasta entonces el generador y el picking de OM-019 permanecen apagados. Mantener ubicación y reposición experimental fuera de esa activación.

## Alta nominativa y acceso a PDA o móvil

1. Con la migración aplicada y el ámbito aprobado, Administración abre **Nave → Panel de turno → Gestionar operarios**. Crea una cuenta por persona y verifica que figure activa. El formulario utiliza nombre y correo individual y la cuenta carece de contraseña compartida.
2. Superadmin aplica la concesión nativa U04 para cada par autorizado. Usa `PUT /gestion/tareas-operativas/habilitaciones/{user}` con `client_id`, `warehouse_id` y `enabled: true` desde el canal administrativo autenticado. `false` retira el par existente. No vincular la cuenta Operario como titular de Portal. Evitar permisos globales y conservar la auditoría. Para varios clientes se repite el paso por cada par, si fue autorizado.
3. En el navegador del equipo real, Administración abre **Gestión → Terminales PDA** (`/gestion/terminal-pda`). Registra ese navegador con un nombre de equipo y el par aprobado. Configura un PIN distinto para cada operario en el mismo ámbito y entrega el PIN por el canal privado de Almacén. Cierra la sesión administrativa antes de entregar el equipo.
4. El operario abre `/terminal-pda` en ese navegador e introduce su correo y PIN. En **Mis tareas** ve lo asignado. Desde **Disponibles** toma una tarea del ámbito. Si cambia de navegador o de par, Administración debe comprobar la asociación del terminal antes de empezar. Revocar PIN, dispositivo o ámbito por el circuito autorizado al retirar el acceso.

## Acta física del piloto

| Paso | Condición de conformidad |
| --- | --- |
| Identidad y asignación | Dos personas nominales, una PDA y un móvil acreditados. Encargado asigna, prioriza y registra una reasignación. Dos tomas simultáneas dejan un solo responsable. |
| Descarga y etiqueta | Cotejar albarán de origen, lote, cantidad y matrícula. Imprimir una etiqueta y leerla con ambos equipos. Un código incorrecto conserva la tarea sin confirmar. |
| Ubicación | Leer el código de ubicación acreditado y registrar el comprobante. Una ubicación ajena o una capacidad no acreditada exige revisión. Seguir el circuito clásico donde la puerta avanzada esté cerrada. |
| Desconexión | Cortar conexión después de confirmar un paso. Recuperar el comprobante por UUID y comprobar que la repetición conserva la cantidad y el libro de movimientos. |
| Inventario | Anotar una diferencia, verificar la incidencia y confirmar que no se produjo ajuste automático. |
| Preparación y carga | Preparar y cargar una parcial. Cotejar lo preparado, lo verificado en carga, lo expedido y el remanente. Firma y expedición siguen su circuito autorizado. |
| Conciliación y firmas | Cotejar partidas por cliente, artículo, nave y ubicación, reservas, matrículas, series y movimientos. Cero diferencias inexplicadas. Registrar fecha y hora Madrid, equipos, responsable, evidencias y firmas de Administración y Almacén. |

Avance formal **29/79 vigente** y **29/91 histórico** hasta aceptación. Esta acta prepara el ensayo y queda pendiente de firma. Mantener el generador apagado al revertir. Conciliar pasos físicos abiertos, desactivar Operarios del piloto y revocar sesiones antes de volver al código anterior. Conservar la fila de rol con dependencias y todos los comprobantes y movimientos.
