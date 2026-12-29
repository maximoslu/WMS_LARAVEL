# G2 · MAXIMO Academy — Clientes

## DEC-002 · Arranque · 29/12/2026 16:03 Madrid

Dirección y Administración, Servidor_MONGE. Worktree `master-2027-g2-academy`, rama `codex/master-2027-g2-academy`, base acreditada `adaa76a955c313f193e598e8bc48806dfc432a41` en GitHub main. El coordinador conserva la integración y el despliegue. El ensayo local usará cuentas ficticias, SQLite propio y loopback.

Nueve módulos del portal cliente con pasos, ejemplos ficticios, preguntas frecuentes, evaluaciones repetibles y retos optativos. Se aplica el aislamiento titular/cliente y se reutiliza el patrón de revisión y reinicio empleado en F2. La práctica de pedido e importación opera sobre escenarios ficticios de Academia. Las únicas escrituras de formación son el avance propio y, tras confirmarlo, los reconocimientos idempotentes mediante `ExperienceProgress`.

Contrato de integración. `routes/client-experience-academy.php` dentro del grupo `mi-portal` y prefijo `client-portal.`. `client-portal.academy.index` enlaza desde la bienvenida. `ClientAcademyProgress::summary(User $user, int $customerId): array` devuelve `completed`, `total`, `percent`, `challenges_completed` y `challenges_total`. Los premios reciben `academy:module:<slug>` o `academy:challenge:<slug>` como fuente estable.

Primera acción. Definir los recorridos y persistir evaluaciones y retos propios. Acreditar el simulador, el aislamiento y el reintento en el foco Laravel y en Chrome. Añadir control editorial donde permita conservar estas fronteras.

Relevo. DEC-001 coteja el worktree, la base y el estado de GitHub con el coordinador. DEC-002 conserva los puntos seguros en la rama y entrega el contrato, las evidencias y los pendientes antes de integrar.

## Candidata funcional · 29/12/2026 16:15 Madrid

El registro cliente expone los nueve módulos y seis retos con evaluaciones repetibles. Persisten los hitos de primera aprobación, el estado del intento y su revisión, de forma aislada por usuario y cliente. El registro de Dirección permite editar resumen, ejemplo, pasos y texto del reto, previsualizar, programar la publicación, controlar visibilidad y consultar evaluaciones y retos agregados. El catálogo versionado conserva las preguntas y los criterios de corrección.

`ClientAcademyTest|AcademyTest|TrainingLabTest` aprobó 15 pruebas y 583 aserciones en SQLite. El primer foco permitió corregir el agregado de módulos por slug y el montaje de activación del piloto en una regresión. Se está acreditando la presentación y las capturas con cuentas ficticias en 18135. El registro de rutas se monta localmente para el ensayo; su inclusión en el portal y en Dirección corresponde al corte del coordinador.
