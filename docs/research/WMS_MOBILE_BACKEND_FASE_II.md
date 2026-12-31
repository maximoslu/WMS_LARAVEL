# MAXIMO WMS Mobile · MOBAPI-03-01/02 · Fase II

Fase II desarrolla una API móvil exclusiva de laboratorio en un árbol segregado desde la base WMS 7d944782. Backend mantiene el contrato canónico y QA verifica el consumo.

El alcance acordado cubre el descubrimiento y la compatibilidad, la identidad `User`, el segundo factor existente, la sesión revocable por instalación y la lectura de documentos con autorización vigente. El laboratorio tiene MySQL, TLS, almacenamiento y procesos exclusivos. INC-004, MASTER-2027, QA-001 y el clon operativo quedan fuera de este trabajo. Los módulos de stock y transporte se coordinan en los siguientes bloques.

## 30/12/2026 · Primer corte MOBAPI-03-01/02

Implementados el guard de laboratorio MySQL/HTTPS, CORS acotado a Capacitor en los orígenes nativos, límites, revisiones y correlación. La API autentica el modelo User, conserva el segundo factor AccountTwoFactor y rechaza cuentas inactivas. Guarda solo huellas de credenciales aleatorias, con rotación dentro de una transacción, invalidación por cambios de contraseña o segundo factor y cierre por familia. Los documentos se consultan desde GoodsReceipt con las reglas de avisos y ámbitos existentes, sin devolver rutas de disco o identificadores de cliente ajenos. El caso de almacén sin aviso exige que todas las líneas estén en naves autorizadas. El acceso de delegados a documentos sigue denegado.

Contrato provisional trasladado al [OpenAPI canónico](../api/mobile/v1/openapi.yaml), versión 1.0.0-lab.1. PHP lint, Pint, listado de ocho rutas y cinco pruebas de perímetro con 31 aserciones conformes. Backend todavía no publicado. Infra ejecuta la primera migración aditiva y seeder controlado sobre el motor exclusivo. El coordinador valida los escenarios reales de HTTP/MySQL y acuerda la revisión del contrato consumida desde Mobile.

DEC-001. Mantener el árbol operativo y los servicios ajenos intactos. DEC-002. Volcar en el relevo los resultados de la validación real y la versión de contrato consumida. Primera acción exacta. Consultar /api/mobile/v1/environment por HTTPS desde la CA privada y ejecutar el ensayo HTTP de autenticación con las identidades sintéticas. La primera operación logística queda condicionada al pase de controles de seguridad.

## 30/12/2026 · Focal de sesiones

Cuatro pruebas adicionales con 38 aserciones. Cada caso aplica migraciones aditivas únicamente en SQLite efímero precondicionado. Se verifican huellas de tokens, rotación, expiración, revocación tras rotar, TOTP real consumible una sola vez, ligadura a instalación, recovery code, baja y cambios de contraseña y versión MFA. El comportamiento concurrente de InnoDB se valida desde el proceso Laravel/MySQL aislado.

## 30/12/2026 · Lecturas MOB-05/06 por HTTPS

OpenAPI 1.1.0-lab.1 añade nueve lecturas autenticadas. Dirección consulta indicadores de Executive Operations/Orders/Receipts. Administración se limita a una pareja cliente/nave vigente, con primera pareja determinista cuando omite filtros. La ocupación se comunica como ubicaciones con existencias, sin inferir un porcentaje. Stock usa StockOverviewBuilder y sus unidades reales registradas, reservadas, preparadas y disponibles. Titulares ven su mercancía, expediciones, albaranes, incidencias, pedidos con progreso WMS y vista de MAXIMO Experience/Academia. Recepción histórica de personal exige naves autorizadas en todas las líneas. Alertas internas siguen los ámbitos de InboundNotices. En este corte los pedidos y expediciones se abren a Dirección y titulares, porque no hay atribución uniforme por nave para personal con ámbito restringido. Delegados conservan sus permisos reales y estas nuevas lecturas de titular quedan denegadas.

Se reutilizaron consultas, estados y servicios del WMS. La API solo devuelve campos declarados, excluye rutas web, datos internos, referencias a ficheros y cifras de capacidad no acreditadas. Validación OpenAPI local y Pint. Dos ensayos HTTP del recinto, con usuarios y datos MySQL sintéticos, conciliaron 125 y 222 unidades de los titulares, 20 unidades bloqueadas sin disponibilidad, filtros y paginación, acceso cruzado denegado, incidencias y recepción por ámbito, Dirección y Administración. Se probó que Almacén no accede a indicadores de Dirección.

## 30/12/2026 · Cola y reclamo de tareas MOB-07

Mobile expone la cola de tareas de recepción, el detalle visible, el reclamo idempotente, el latido y el recibo del reclamo. TaskAccess y TaskCommands del WMS siguen fijando ámbitos, rol exacto de operario, bloqueo, versión, vigencia de asignación, auditoría y evento atómico. La familia de sesión se mantiene al rotar y cambia al volver a acceder. La recuperación de recibos requiere el operario, la misma familia, permisos vigentes y la asignación activa. No se exponen pasos físicos ni se atribuye al reclamo un movimiento de inventario.

OpenAPI 1.3.0-lab.1. Dos ensayos Laravel/MySQL/HTTPS completados con los dos procesos PHP del recinto. Dos operarios autorizados en Aurora compitieron por la misma tarea, una asignación se confirmó y la otra obtuvo 409. Se verificaron repetición con el mismo recibo, 409 ante otra versión, denegación del recibo al segundo actor, descarte de respuesta tras confirmación real, recuperación con la clave original, renovación de credenciales, latido y aislamiento del acceso posterior. Los datos se prepararon mediante el seeder custodiado de tareas, sin modificar inventario ni datos fuera del recinto.

## Recepciones y búsqueda de pedidos

La confirmación invoca GoodsReceiptConfirmationService y registra el recibo de operación en la misma transacción. En el laboratorio se verificaron repetición, carrera entre operadores y recuperación tras descartar la respuesta. Los ensayos conciliaron una aplicación de existencias por entrada.

Se usa la columna de código de solicitud cuando el esquema la incorpora y la referencia calculada por el modelo cuando el código es virtual. La búsqueda por referencia externa de pedido usa el ámbito vigente de cada cliente.

## 30/12/2026 11:32:57 +01:00 Madrid · Fase III · revisión P0

Codex Backend revisa #3 desde el commit público 52d2112a, base 3b90ebea. Rama codex/mobile-fase3/backend-p0 en el worktree de revisión. Alcance: pruebas aditivas SQLite, verificación del marcador SQL en middleware, migración de recibos y control de regresión. El laboratorio persistente y la especificación OpenAPI requieren coordinación de integración. La suite base se ejecuta en el worktree de publicación separado con SQLite en memoria.

DEC-001. Preservar el WMS operativo y los procesos de otros recintos. DEC-002. Registrar pruebas y diff antes de integrar. Primera acción exacta. Aplicar la verificación común del marcador SQL y normalizar las migraciones de SQLite en memoria durante las pruebas.
