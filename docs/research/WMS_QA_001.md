# QA-001 · Validación operativa de MAXIMO WMS

## Punto de control inicial · 28/12/2026

Base `5fe9d43857bae5fa2cebfedf0efcd55e3bf74e76`. Rama de trabajo `codex/qa-001`. El cambio inicial documenta el estado del ciclo 1. No contiene cambios de aplicación.

La compilación de Vite procesó 100 módulos y las 60 pruebas JavaScript pasaron en el árbol base. El circuito de navegador requiere una sesión autorizada y la comprobación previa del perímetro de pruebas.

DEC-001. Cotejar GitHub y Forge con el relevo de operaciones. DEC-002. Continuar con el diagnóstico del ciclo 1 desde el expediente QA-001. Después de verificar el perímetro, ejecutar recepción, ubicación y expediciones de 600 y 200 unidades sobre el pedido de 800, con dos documentos independientes y 200 unidades de saldo físico. Registrar la conciliación observada antes de preparar correcciones.


## 28/12/2026 · Reproducción y regresión en laboratorio

Dos recorridos Laravel en navegador confirmaron 1.000 unidades recibidas, dos viajes de 600 y 200, cero pendientes y 200 unidades físicas del lote B por recorrido. El primer albarán conservó texto e imagen tras el segundo viaje. La trazabilidad mostró cuatro recepciones de partida y cuatro salidas. El portal del cliente confirmó el avance y ambos documentos.

Después de cerrar el primer viaje, el resumen mostraba 600 expedidas mientras la tarjeta del palé mostraba 0 cargadas y 600 por cargar. La asignación dinámica recalculaba una tarjeta de consulta con el stock disponible tras la expedición. Se limitó el cálculo a las salidas editables. La repetición mostró el hueco, el lote, 600 cargadas y 0 por cargar. Se amplió la prueba de expediciones independientes. Las pruebas de operaciones diarias y reubicación usan aserciones compatibles con MySQL y datos de prueba deterministas.

JavaScript 60/60, Vite 100 módulos y Pint correctos. Suite MySQL de la candidata 1.453 superadas, una omitida, 15.544 aserciones y cero fallos. La reversión ensayada en un índice independiente recupera el árbol de la base. El circuito en la empresa de pruebas de producción requiere la sesión activa y la verificación de su recinto. El expediente operativo queda en el servidor central.

DEC-001. Cotejar GitHub main y Forge. DEC-002. Comprobar el resultado de la suite y revisar el diff de la candidata. Antes de registrar operaciones en producción, verificar la empresa, la nave de pruebas y los avisos o integraciones del circuito.

## 29/12/2026 · Publicación y validación productiva parcial

La corrección de carga histórica `0bebf3de` se desplegó desde main. El recorte de SKU y lote observado en una etiqueta se corrigió en `c77246f9` y se verificó con 151 pruebas focalizadas en MySQL y una nueva descarga en producción. La validación productiva acreditó recepciones, traslados, preparación, anulación y conciliación. El cierre de expediciones y albaranes en producción sigue pendiente de un circuito de ensayo sin correo real ni DECA productivo. El expediente operativo y el relevo están en el servidor central.

DEC-001. Cotejar GitHub main y Forge. DEC-002. Continuar desde el perímetro verificado y los registros identificados en el expediente. No repetir las operaciones acreditadas y no iniciar D1.

## 29/12/2026 · Circuito aislado y verificación de series

Servidor central, base `e5a241f`, Forge `86976061`. QA-001 acreditó en la instancia independiente una entrada de 1.000 unidades, reservas de 800, dos expediciones de 600 y 200, dos albaranes de ensayo, 200 disponibles y cero pendientes. El portal mostró ambos viajes. El inventario y el recuento simulado en PDA coincidieron con el saldo. Se reprodujo una salida manual por unidades que requiere números de serie y no muestra el campo al preparar la carga. Los detalles de instalación y la evidencia se custodian localmente.

DEC-001. Cotejar GitHub main y Forge. DEC-002. Continuar desde el árbol de `e5a241f`: conservar la expedición serializada detenida, corregir la presentación de carga, ejecutar las regresiones de salida manual y asignación automática y repetir en navegador. Publicar solo tras validar. No iniciar otro desarrollo.

## 29/12/2026 · Resultado de la repetición y publicación

Main `b504a44` y Forge `86986049` verificados. El flujo manual muestra la partida y los números de serie en las unidades serializadas. El foco final MySQL pasó 8 pruebas y 89 aserciones. Se repitió la salida en navegador y el descuento fue de una unidad con su serie. La instancia independiente coincide con main. Saldo 202 unidades de dos referencias y cero reservas, con 800 expedidas en dos viajes y una unidad serializada en una salida separada. Se validaron la ocupación visual y el recuento en PDA virtual. La auditoría registró cero DECA oficiales, nueve correos capturados y cero trabajos fallidos. El expediente y los datos de acceso permanecen en el servidor central.

DEC-001. Cotejar main y Forge. DEC-002. Continuar desde el expediente y sus evidencias. No repetir el circuito 600 + 200. Quedan pendientes caja como unidad transaccional, cobertura PDA adicional y homologación física. Las salidas ficticias de este ciclo se realizaron en la instancia independiente. No iniciar otro desarrollo.
