# OM-015 · Albaranes en el seguimiento de expediciones

Administración / TRABAJO, 20/12/2026. Orden de Dirección `6e7f0853d308a511d117a26596ecc08b7eaaff7b`. Worktree `C:/Users/jorge/.codex/worktrees/ubika-om015-portal/WMS_LARAVEL`, Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`, rama `codex/ubika-om015-portal`. Main y base `50f61a1e099c48e461c7897374f1cac1ec75ecb8`, Forge `86297324` según el último cotejo del Hilo Maestro. Principal `39d4212` con seis cambios ajenos preservados. CASA queda sin cotejo. [Acta de implantación consolidada](UBIKA_IMPLANTACION_CONSOLIDADA.md)

## Carencia y corrección

En **Inicio → Expediciones recientes**, una expedición enviada presentaba su referencia, fecha y estado, y su único enlace abría el pedido. La búsqueda documental seguía disponible en **Albaranes** y el titular tenía que introducir allí la referencia. En la base, Chrome a 390 px comprobó un enlace al pedido y cero enlaces a albaranes filtrados. La regresión nueva falló en ese enlace sobre el HTML Laravel de la base, con una prueba y cinco aserciones hasta el fallo.

La vista del titular conserva el enlace al pedido y añade **Ver albarán** a la búsqueda clásica de esa referencia. El resultado reutiliza los filtros, el alcance por cliente y la descarga de la aplicación. La vista solo muestra expediciones que ya pertenecen al seguimiento clásico y cuya orden supera el filtro preexistente. Se conserva el acceso a Stock, Pedidos, Citas, Albaranes y notificaciones. Delegación, autorizaciones, puertas, PDF, DECA, datos, migraciones y rutas quedan fuera del cambio. La comparación de `route:list --json` del mismo entorno antes y después devolvió 487 rutas idénticas, incluidas las 62 del contrato del portal.

## Aceptación futura con cliente autorizado

1. Dirección confirma quién autoriza, el cliente nominal, el titular que participa, la cuenta delegada ya autorizada y el ámbito de las pruebas. Usar cuentas existentes; Administración registra la hora, versión y responsables sin guardar credenciales, documentos o identificadores sensibles.
2. Con el autoservicio cerrado, el titular abre Inicio, Stock, un pedido y su expedición. En **Ver albarán** verifica que la referencia aparece como filtro. Abre el PDF propio, comprueba el identificador de salida y confirma que **Albaranes** sigue accesible por el menú clásico. Repite en escritorio y móvil. La segunda cuenta se valida con un documento de prueba de su propio ámbito y una denegación controlada acordada previamente.
3. La cuenta delegada verifica su vista y los accesos ya concedidos. Confirmar que no se añade seguimiento o descarga clásica. La aceptación con clientes reales solo exige pruebas acordadas y de lectura, sin modificar datos o permisos.
4. Si Dirección aprueba autoservicio, fijar y comprobar primero el modo solo piloto con el veto global todavía activo. Con ese modo verificado, abrir la puerta global y habilitar únicamente el cliente aprobado mediante su ficha. Verificar los accesos autorizados y el rechazo de un segundo cliente. Revocar por ficha al terminar la sesión de aceptación salvo decisión registrada de mantenerlo. Al cerrar todos los pilotos, comprobar la puerta global y el scheduler conforme al expediente de OM-011. [OM-011](UBIKA_OM011_PORTAL.md)
5. Resultado esperado para el recorrido clásico: pedido disponible, consulta filtrada en un clic y PDF en dos desde la expedición de Inicio, descarga propia válida y sin acceso a documentos ajenos. Registrar incidencias y conformidad de Administración y titular. El seguimiento documental puede aceptarse con el piloto apagado.

## Validación

Código `043d188a96e27b9e7d9af0ba99968b7a9491a4c9`. PHP 8.4.29, MySQL 8.4.13 aislado en 33845, Chrome 159 restringido al laboratorio HTTP en 19545 y datos ficticios. Foco en SQLite y MySQL, 63 pruebas / 564 aserciones por motor. Vite 89, Node 48/48, Pint y diff conformes. La suite general corresponde al corte del Hilo Maestro.

Chrome comprobó Inicio y Albaranes filtrados en 1.920 × 1.080, 1.536 × 864, 1.440 × 900, 1.366 × 768, 1.024 × 768, 768 × 1.024 y 390 × 844. Las 14 mediciones dejaron el ancho del documento dentro del área de pantalla, sin solapes ni controles fuera de ella. El titular obtuvo un PDF real en el segundo clic desde la expedición. Para ambos titulares ficticios, los PDF propios de entrada y salida respondieron 200 y los ajenos 403. La delegada conservó su perfil y obtuvo 403 en la consulta y descarga clásicas. Con la puerta global cerrada, Avisos de entrada conservó su respuesta 404.

Las tres descargas de salida y dos de entrada de la comprobación generaron cinco entradas de auditoría. El SHA-256 de las filas ordenadas de 8 partidas, 2 reservas y 8 movimientos se mantuvo idéntico antes y después (`4abaaa62…80e3`). Pruebas y producción se mantuvieron separadas. PHP y MySQL propios detenidos, puertos libres.

- [Antes, seguimiento en móvil](evidencias/om015-portal/antes-nimbo-390.jpg)
- [Seguimiento en móvil](evidencias/om015-portal/seguimiento-390.jpg) y [escritorio](evidencias/om015-portal/seguimiento-1440.jpg)
- [Albaranes con la referencia seleccionada](evidencias/om015-portal/albaranes-filtrados-390.jpg)
- [Matriz de las 14 mediciones](evidencias/om015-portal/matriz-visual.csv)

## Relevo

En CASA, empezar por DEC-001 y recuperar `codex/ubika-om015-portal` en un worktree limpio después de cotejar estado, remoto y SHA. Para el cruce del Maestro, aplicar DEC-002 a la continuidad y DEC-003 en laboratorio. Comprobar la vista y su prueba en el corte conjunto, conservar la configuración clásica y mantener apagado el autoservicio hasta aprobación del cliente nominal. El piloto y la aceptación del cliente autorizado quedan pendientes.
