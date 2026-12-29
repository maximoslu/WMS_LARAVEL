# G2 · MAXIMO Experience · Contenido corporativo

## Control inicial · 29/12/2026, 16:04 Madrid

Dirección y Administración en Servidor_MONGE. Árbol `master-2027-g2-contenidos`, rama `codex/master-2027-g2-contenidos` y base `adaa76a9`. Este primer control modifica sólo el expediente. La ampliación de MASTER-2027 pide una reflexión diaria, eslóganes y una gestión restringida.

El catálogo de texto plano cubrirá 365 días más el 29 de febrero y al menos 60 eslóganes. El servicio `CorporateContent::today()` resolverá ambos campos con la fecha de Madrid y conservará el catálogo como alternativa. La gestión usará el registro de auditoría existente, permiso editorial explícito, programación por día y vista previa sin guardar. Las rutas se entregarán en `routes/client-experience-content.php` para la integración coordinada.

Quedan la autoría del catálogo, el código, pruebas de calendario y permisos, y Chrome en recinto SQLite. La integración con bienvenida, pie, Academia y gamificación se coordina en sus árboles.

**Primera acción**. Incorporar el catálogo y su resolución por calendario, y preparar la edición auditada de fechas futuras.

**Prompt de continuidad**. DEC-001 comprueba Servidor_MONGE, estado de Git y árbol independiente. DEC-002 publica los puntos seguros en la rama y conserva el relevo. Completa reflexiones, eslóganes y gestión editorial. Verifica cambio de día de Madrid, bisiesto, vista previa, historial, permisos y alternativa ante fallos de lectura. Entrega la rama al coordinador de la integración.

## Candidata editorial · 29/12/2026, 16:13 Madrid

El catálogo contiene 366 reflexiones y 64 eslóganes, todos distintos en su grupo. La reflexión repite mes y día entre años y el eslogan avanza con el día civil de Madrid. Un texto programado sustituye su propio campo y los campos vacíos usan el catálogo. La programación sólo modifica fechas futuras y cada cambio real registra fecha de publicación, versión, autor y texto anterior y nuevo. Si falla la lectura de la programación, el portal conserva el catálogo.

El primer foco SQLite detectó que el cast de Eloquent incluía hora al guardar la fecha. Se dejó la columna en representación civil `YYYY-MM-DD` y la repetición pasó 5 pruebas y 2.628 aserciones. Se acreditan límites de calendario, bisiesto, caída de la tabla editorial, permiso explícito, vista previa sin escritura, edición obsoleta e historial. Pint y Vite conformes. Falta recorrer la interfaz editorial en Chrome en el recinto 18116. Las rutas se cargan ahí mediante el lanzador de prueba.

## Control editorial verificado · 29/12/2026, 16:18 Madrid

Chrome a 1366 px recorrió la vista previa sin guardar, la programación y la primera revisión con Dirección. A 390 px, Administración con permiso editorial abrió el contenido programado, lo previsualizó, editó un eslogan y cotejó el texto anterior, el nuevo y la autoría. El día en curso conservó su texto. Administración sin permiso y dos cuentas de clientes distintos recibieron 403. La etiqueta de cada campo apunta ahora al área de texto por su identificador y conserva su nombre durante la edición.

El foco SQLite final pasó 5 pruebas y 2.628 aserciones. Pasaron 63 pruebas JavaScript y la compilación Vite de 101 módulos. Para la publicación del 01/01/2027, el estado del recinto registra dos revisiones con sus autores y cero pedidos, partidas, movimientos y trabajos en cola. El recinto queda apagado. Los registros `phpunit.txt`, `js.txt`, `build.txt`, `recorrido.txt`, `estado-editorial.json` y cuatro capturas quedan en `LAB/MASTER-2027-G2-CONTENIDOS`.

**Primera acción**. Integrar `routes/client-experience-content.php` y el servicio en el candidato G2 coordinado. En el entorno de destino, Dirección habilita por identificador a las cuentas de Administración que deban editar mediante `WMS_CLIENT_EXPERIENCE_EDITOR_IDS`.

**Prompt de continuidad**. DEC-001 comprueba Servidor_MONGE, estado de Git y SHA publicado. DEC-002 conserva este expediente y las evidencias del recinto. Verifica la migración y el acceso editorial en el candidato integrado, y comprueba la bienvenida con contenido programado y con el catálogo.
