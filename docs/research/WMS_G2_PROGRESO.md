# G2 · MAXIMO Experience · Progreso privado

## Punto inicial · 29/12/2026 Madrid

Dirección y Administración · Servidor_MONGE · rama codex/master-2027-g2-progreso sobre adaa76a9. El progreso será privado por cuenta y cliente. Cada persona podrá ocultarlo, desactivarlo y controlar la reflexión y las animaciones. Se habilitarán reconocimientos por módulos, evaluaciones y retos acreditados por Academia. Las acciones de perfil, primer pedido, primera importación y sugerencias quedan reservadas hasta acreditar su señal.

DEC-001. Cotejar el worktree designado, el SHA de continuidad y los trabajos G1 y F2. La coordinación mantiene la integración y la publicación de la aplicación.

DEC-002. Continuar en WORKTREES/master-2027-g2-progreso. Primera acción exacta. Crear almacenamiento dedicado, reglas de premios, configuración auditable y contrato ExperienceProgress. Probar con dos clientes y cuentas ficticias, repetición, topes, opt-out, niveles y fallos en SQLite aislado. Publicar controles en esta rama.

## Contrato de progreso

El titular activo consulta sus preferencias y progreso mediante ExperienceProgress. El servicio revalida el rol de cliente, la empresa activa, la vinculación vigente y el carácter de titular. Cada cuenta y cliente tienen un registro propio. Desactivar gamificación oculta el resumen y suspende nuevas altas hasta reactivar. Ocultar el progreso, ocultar la reflexión y habilitar animaciones son preferencias independientes. La animación queda desactivada por defecto.

Cada fuente de Academia se reconoce una vez por cuenta, empresa y acción. Los topes por día de Madrid son nueve módulos, nueve evaluaciones y seis retos. El máximo acumulado es de treinta módulos, treinta evaluaciones y veinticuatro retos. La transacción bloquea la cuenta y su fila de progreso, deduplica por clave única y confirma conjuntamente puntos e insignias. Ante una transacción de origen, el reconocimiento se difiere al commit. Un fallo del subsistema se registra sin contexto personal y las operaciones ordinarias conservan su circuito.

Dirección global activa puede guardar puntuaciones, seis niveles e insignias mediante ExperienceProgressConfiguration. Se auditan los cambios y cada reconocimiento conserva su fecha, criterio, nombre y puntos al otorgarse. La lectura privada muestra los niveles, el catálogo acreditable y hasta veinte entradas de historial. El campo available indica si el criterio de un logro sigue operativo. Las recompensas expresan experiencia sin valor monetario.

El perfil, el primer pedido, la primera importación y las sugerencias conservan puntuaciones reservadas. El email vigente requiere una verificación independiente antes de premiar el perfil. El primer pedido y la importación real requieren una prueba de calidad y no duplicidad ajena al volumen. Las simulaciones de Academia se acreditan como aprendizaje.

Primer foco SQLite aislado, 9 pruebas y 82 aserciones. Vite compiló 101 módulos. Pendiente el foco de regresión de portal, pedidos y D1 con la última comprobación del catálogo.

## Candidata verificada

SQLite aislado, 96 pruebas y 952 aserciones. Se comprobó el progreso propio, las cuentas ajenas y delegadas, la retirada del consentimiento, el tope diario de Madrid, el tope acumulado, el cambio de nivel, los logros históricos, la auditoría y el acceso normal a pedidos con un fallo simulado del libro de puntos. El foco incluye las regresiones de portal, pedidos y D1. La lectura normal del resumen usó hasta seis consultas en el escenario de ensayo. Vite compiló 101 módulos y Pint y el diff pasaron sus comprobaciones.

Una lectura fallida de preferencias devuelve un arreglo vacío para que el portal oculte elementos opcionales mientras duren los fallos. El guardado informa de la incidencia y conserva la preferencia que estaba confirmada. La prueba simula el error en la conexión, sin cambios de esquema dentro de una transacción.

La inversión del delta de la rama recuperó el árbol exacto de adaa76a9 en un índice aislado. La reversión de código puede conservar las tablas de progreso si ya registran preferencias o reconocimientos. El siguiente paso es comprobar los consumidores de Academia y del portal en el árbol integrado.
Evidencia local LOGS/MASTER-2027-G2-PROGRESO/sqlite/20261229-161533-sqlite-8855347d0de2.txt.
