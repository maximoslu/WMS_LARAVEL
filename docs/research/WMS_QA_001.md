# QA-001 · Validación operativa de MAXIMO WMS

## Punto de control inicial · 28/12/2026

Base `5fe9d43857bae5fa2cebfedf0efcd55e3bf74e76`. Rama de trabajo `codex/qa-001`. El cambio inicial documenta el estado del ciclo 1. No contiene cambios de aplicación.

La compilación de Vite procesó 100 módulos y las 60 pruebas JavaScript pasaron en el árbol base. El circuito de navegador requiere una sesión autorizada y la comprobación previa del perímetro de pruebas.

DEC-001. Cotejar GitHub y Forge con el relevo de operaciones. DEC-002. Continuar con el diagnóstico del ciclo 1 desde el expediente QA-001. Después de verificar el perímetro, ejecutar recepción, ubicación y expediciones de 600 y 200 unidades sobre el pedido de 800, con dos documentos independientes y 200 unidades de saldo físico. Registrar la conciliación observada antes de preparar correcciones.


## 28/12/2026 · Reproducción y regresión en laboratorio

Dos recorridos Laravel en navegador confirmaron 1.000 unidades recibidas, dos viajes de 600 y 200, cero pendientes y 200 unidades físicas del lote B por recorrido. El primer albarán conservó texto e imagen tras el segundo viaje. La trazabilidad mostró cuatro recepciones de partida y cuatro salidas. El portal del cliente confirmó el avance y ambos documentos.

Después de cerrar el primer viaje, el resumen mostraba 600 expedidas mientras la tarjeta del palé mostraba 0 cargadas y 600 por cargar. La asignación dinámica recalculaba una tarjeta de consulta con el stock disponible tras la expedición. Se limitó el cálculo a las salidas editables. La repetición mostró el hueco, el lote, 600 cargadas y 0 por cargar. Se amplió la prueba de expediciones independientes. Las pruebas de operaciones diarias y reubicación usan aserciones compatibles con MySQL y datos de prueba deterministas.

JavaScript 60/60, Vite 100 módulos y Pint correctos. Suite MySQL de la candidata en curso. El circuito en la empresa de pruebas de producción requiere la sesión activa y la verificación de su recinto. El expediente operativo queda en el servidor central.

DEC-001. Cotejar GitHub main y Forge. DEC-002. Comprobar el resultado de la suite y revisar el diff de la candidata. Antes de registrar operaciones en producción, verificar la empresa, la nave de pruebas y los avisos o integraciones del circuito.

## MASTER-2027 · Incremento de cajas

DEC-001. Servidor_MONGE, candidata codex/master-2027-cajas aislada en el worktree homónimo desde b504a44a, referencia de Forge 86986049. Cajas se construye en paralelo al albarán para conservar sus validaciones y diffs independientes.

DEC-002. Iniciar por la salida manual. Acreditar la presentación del catálogo, guardar su conversión al crear la línea y preservar las unidades de stock en confirmación y expedición. Verificar identificación del lote, series, matrículas, reservas, parciales y rechazo de cantidades que rompan una caja. Las pruebas se ejecutan en laboratorio. El flujo de pedido se acreditará por separado.

### Cajas manuales · Implementación candidata

Presentación de caja elegible por lote cuando el catálogo define unidades por caja y existen cajas completas según el saldo disponible en unidades. El factor y el nombre se guardan en la línea. La confirmación acepta cajas enteras y conserva la unidad base en el libro. Cada asignación debe ser múltiplo del embalaje, el albarán muestra cajas y unidades y el movimiento guarda la presentación. El cambio de catálogo posterior no modifica el factor de la salida. Se reutilizan las validaciones de lotes, matrículas, series y reservas.

Foco inicial SQLite 1 caso y 25 aserciones. MySQL 109 pruebas, 859 aserciones y migración aditiva en recinto aislado. Pendientes recorrido Chrome, comprobación del cruce con cambios QA publicados y extensión de Caja a los pedidos. El incremento manual no declara homologación física.
## MASTER-2027 · Bloque 1 · 2026-12-29 13:28 +01:00 Madrid

Dirección, Administración y Almacén · Servidor_MONGE. DEC-001 aplicado. GitHub main y laboratorio permanente en b504a44a4d918156f9be6c30ed6804598ceae2a0. Forge 86986049 Desplegado desde main y worker en ejecución, verificados en sesión autenticada. El clon base limpio 721ffe52 y los árboles previos se conservan. Repositorio público maximoslu/WMS_LARAVEL, destino indicado en el mandato.

DEC-002. Punto inicial en codex/master-2027-qa. Prioridad inmediata al albarán de asignación automática y a Caja, con recuento y PDA en árboles separados. Cotejar las partidas persistidas del viaje, distinguir asignación contable y confirmación física, reproducir dos envíos y verificar que el segundo no cambia el primero. Pruebas en recintos ficticios. Producción se comprueba en lectura. El expediente central reúne la evidencia, estado y reanudación.

### QA-001 · Evidencia documental y correcciones candidatas

La carga automática conserva en el albarán los lotes de las asignaciones guardadas y su cantidad. El documento identifica el origen automático y muestra aparte las unidades sin lote asignado. El stock actual queda fuera de esta consulta. Regresión MySQL de dos viajes de 600 y 400, lotes con caracteres especiales, dos partidas de un mismo lote y 100 unidades restantes. El primero conserva su HTML exacto tras el segundo. La repetición de la prueba con secuencia inicial explícita superó 18 aserciones. El foco previo completó las otras 139 pruebas con éxito.

En paralelo se corrigió el recuento ciego de series y la recuperación del formulario PDA tras la caducidad de sesión. Se preparan regresión integrada, evidencia de navegador y verificación previa a main.

Cajas, Chrome y MySQL 18104. La revisión de navegador detectó una consulta mal formada al construir el buscador con un separador duplicado. Se trasladó la bandera al mecanismo de parámetros ya existente. El buscador ofreció Caja QA001-MASTER para el lote B y el borrador conservó dos cajas de seis unidades. Se confirmó y expidió una caja. El albarán muestra una caja, seis unidades y su lote. La migración aditiva aplicada sobre datos de ensayo existentes tardó 29,44 ms en esa ejecución local. Sin extrapolación a producción.

### Cajas en pedidos · Control inicial autónomo

DEC-001. Servidor_MONGE · Rama codex/master-2027-cajas-pedidos desde 05d66849, liberación de cajas manuales Forge 86998891. Se preserva el entorno QA-001 permanente.

DEC-002. Continuar con el contrato de presentación del pedido hasta sucesivos viajes. Reutilizar la unidad base y la reserva existentes, conservar nombre y factor de la caja en el pedido y su salida y exigir cajas completas en cada lote. Validar parciales, liberación y albarán desde MySQL y navegador. Mantener el avance incompleto fuera de main y registrar sus límites.

Cajas desde pedido. El tipo de expedición conserva el lote y la presentación elegida, con la reserva en unidades del libro de stock. Chrome y MySQL en 18104 acreditaron un pedido de tres cajas de seis unidades, 18 reservadas, viaje de una caja dejando el resto pendiente y segundo viaje de dos cajas. Cada PDF confirmó su cantidad y el lote. El pedido terminó 18/18. Foco inicial SQLite 2/61, MySQL 26/298 y Vite 100. El primer recorrido detectó que el detalle de salida solo mostraba la decisión sobre el resto después de marcar Enviado. La decisión se incorporó al envío de cargas por caja y se repitió el recorrido completo. La primera compilación Blade se corrigió antes de las pruebas conformes.

La extensión añade una columna JSON nullable a las líneas de pedido. Al revertir código se conserva la columna con los datos cargo-documentales. Están pendientes el cruce final y la publicación.

### Cajas, series y matrículas · 29/12/2026 14:42 Madrid

DEC-001. Servidor_MONGE, Almacén y Administración. Worktree `master-2027-caja-serie-matricula`, rama homónima `codex/master-2027-caja-serie-matricula` desde `550790ebea15f2d174267848a96967ca5aafcf13`. Recinto ficticio 18104, MySQL 33184. Ningún cambio publicado en main o Forge.

DEC-002. En Chrome la salida 6 confirma 1 caja de 3 unidades, lote `QA001-MASTER-SERIE-L`, series `QA001-M-C1` a `QA001-M-C3` y matrícula `WMS-0ED6B390420796CCFDE0`. Reaplicar Enviado reproduce el rechazo por discrepancia entre los palés y picos de la asignación. La presentación Caja registra unidades comerciales. La conciliación de la base confirma que en esta salida la matrícula representa el bulto íntegro del pico 1 con 3 unidades. Dividir una matrícula es el circuito legítimo cuando se retira físicamente sólo una fracción. En la salida 6 se cargó todo el bulto.

Acción. Validar que la matrícula corresponda a la composición vigente de la partida y cubra la cantidad exacta y sus series. Descontar esa composición bajo bloqueo, preservar Caja en carga y albarán y comprobar stock, reserva y reversión. Ejecutar regresión negativa antes de consumir la carga confirmada del navegador.

**Cierre de candidata.** `3968b36f44f404988aa81fcfea854f7a476ee597`. En las salidas por cajas con matrículas, el cargo físico toma los palés y picos completos de las matrículas de la misma partida. Se conservan el número de cajas y el factor congelado, y se cotejan las series con el guard existente. Una cantidad, un pico declarado o una serie incompatibles rechazan la salida. El ajuste sigue el circuito de movimientos, reservas y rectificación vigente.

- SQLite y MySQL aislado 33187, 26 casos y 462 aserciones en cada motor. El cruce de palé completo y pico con series rechaza la cobertura incompleta y las series incoherentes, mantiene una matrícula y su reserva para otro pedido, registra una única salida ante reintento y reintegra el pico con sus series al rectificar. El primer montaje completó los campos obligatorios de la reserva de ensayo y comparó las series reintegradas por identidad. Pint, diff y Vite con 100 módulos conformes.
- Chrome y MySQL 18104, salida 6. Se obtuvo el albarán `QA001-ALB-000006` con la marca de pruebas, el lote `QA001-MASTER-SERIE-L` y `1 caja × 3 uds`. La conciliación muestra un movimiento de −3, las tres series en sus datos de trazabilidad, matrícula expedida, 0 unidades, 0 posiciones y 0 reservas en la partida. DECA oficial, 0.
- Evidencia ficticia local en `LAB/MASTER-2027-QA`. `caja-serie-albaran.pdf`, `caja-serie-antes.json`, `caja-serie-despues.json` y `caja-serie-navegador.json`. Los procesos de la candidata 18104 y el arnés específico 33187 quedaron detenidos. El esquema ficticio preexistente 33184 conserva la evidencia. Producción y Forge quedaron fuera del ensayo.

Relevo. DEC-001, cotejar el commit funcional de la rama y el estado del clon de integración. DEC-002, incorporar `3968b36f` por separado y anexar el PDF ficticio y las conciliaciones al expediente coordinado. El ensayo físico sigue pendiente de la aceptación de Almacén.
