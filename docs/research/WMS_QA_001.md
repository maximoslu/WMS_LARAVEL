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
