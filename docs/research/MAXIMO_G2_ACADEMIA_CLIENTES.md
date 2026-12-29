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

## Cierre para integración

- Dirección usa una cuenta Superadmin activa y global. Una cuenta Superadmin vinculada a un cliente recibe 403 en el índice, el detalle y el PUT. El guardado registra auditoría. La previsualización no persiste ediciones.
- Cada módulo y reto conserva su caso evaluable versionado al lado de la pregunta. El editor permite sumar ejemplos ficticios complementarios y actualizar resumen, pasos, título del reto, visibilidad y fecha de publicación en Madrid. Los criterios de corrección y las FAQ se mantienen en el catálogo versionado.
- Un POST anterior con respuesta correcta puede recuperar los reconocimientos de un hito permanente de su propia cuenta. La respuesta sigue figurando como obsoleta en la interfaz y conserva la revisión vigente. Un error de reconocimiento permite conservar el avance y reintentar el premio por su misma fuente idempotente. El formulario muestra el error cuando recibe una opción fuera del catálogo.
- SQLite aislado, **17 pruebas y 615 aserciones**, con Academia de clientes, F1 y F2. Vite generó 101 módulos. Pint y revisión del diff conformes. Chrome local en 1200 px y 390 px comprobó los nueve módulos y seis retos, completó pedido e importación simulados, comprobó el intento obsoleto y el progreso aislado, denegó a la cuenta delegada y abrió la previsualización editorial. La auditoría dejó idénticas las operaciones ficticias de partida y cero creaciones por el ejercicio. 18135 y 18136 quedaron detenidos.

### Capturas y alcance de cada módulo

Nueve capturas de las rutas reales del portal con cuentas y datos ficticios en `resources/client-experience/g2-academy-clients`. La aplicación sirve cada captura con el permiso del módulo o del editor. El recorrido y las auditorías del navegador se conservan en `LAB/MASTER-2027-G2-ACADEMY/final`. Los enlaces contextuales de autoservicio se muestran cuando el portal tiene habilitada la función para el cliente.

| Módulo | Captura | Alcance del ensayo visual |
| --- | --- | --- |
| Bienvenido a MAXIMO | `inicio.png` | Portada con bienvenida G2 capturada en el recinto permanente. |
| Mis existencias | `existencias.png` | Lista de stock del cliente y referencia ficticia. La guía incluye el lote y la serie cuando se aplican. |
| Mis pedidos | `pedido.png` | Pedido ficticio de dos cajas con una expedición parcial y remanente en unidades. |
| Importación de pedidos | `importacion.png` | Pantalla de entrada y plantilla. Las decisiones de validación se practican con las filas ficticias del módulo. |
| Recepciones | `recepciones.png` | Aviso ficticio de entrada. La llegada parcial se explica mediante el caso formativo. |
| Documentación | `documentacion.png` | Listado filtrable con el albarán de ensayo. |
| Trazabilidad | `trazabilidad.png` | Acceso del cliente a actividad e informes. La identificación por lotes y series se practica con los ejemplos del catálogo. |
| Incidencias y atención | `atencion.png` | Pantalla de Atención con cuenta ficticia. La evaluación usa un caso de muestra. |
| Usuario avanzado | `filtros.png` | Búsqueda real de una referencia ficticia y filtro de expedición parcial. |

DEC-001. Cotejar el corte de integración con el coordinador. DEC-002. Incluir los registros de rutas de cliente y Dirección, migrar la base de ensayo y repetir el recorrido conjunto con el libro de puntos. El coordinador conserva la validación de 18102 y Forge.
