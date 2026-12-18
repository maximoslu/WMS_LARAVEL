# OM-008 · Aceptación económica final · Hilo 2

18/12/2026, 22:19 Madrid · Administración / TRABAJO. Rama
`codex/ubika-om008-2-hilo2` sobre `f1d3fac3c6a86c4130220b5268c4765dc7fe8b3f`. Código y pruebas
iguales a `48efe560152032b3756beb21cf685746c2fe5555`. Orden
`754cbcf4d4fa6361f7e0180378664231812eb971` y cierre OM-007 `8c38d809750933e4038cd4d0db2edd603308d982`.
Implantación OM-007 cancelada. El laboratorio y el checkout principal se mantienen aislados.

## Aceptación clásica

SQLite y MySQL aislado en `127.0.0.1:33812`, **1 prueba y 39 aserciones nuevas por motor**.
Con DECA habilitado y una URL sin HTTPS, la expedición se bloqueó y conservó las 1.000 unidades,
el estado anterior y cero documentos. Con una URL HTTPS ficticia, la expedición de 200 dejó 800
unidades. El reintento conservó el saldo y un solo DECA. La descarga conservó el PDF original
byte a byte tras cambiar el nombre ficticio del cliente. Facturación, cobros, avisos, informes,
tareas e integraciones quedaron sin registros nuevos. El único tipo de trabajo en cola fue la
evaluación histórica de alertas. Se conserva la evidencia OM-006 de facturación y documentos
históricos y scheduler con las puertas apagadas, **2 pruebas y 83 aserciones por motor**.

Para la futura ventana, cotejar el valor efectivo de DECA. Cuando esté habilitado, acreditar
presencia de URL HTTPS y configuración del transportista sin revelar sus valores. Registrar
las puertas económicas, scheduler y trabajos configurados. OM-007 dejó ese cotejo pendiente.

## Continuidad

Aplicar DEC-001, verificar origen, estado y remoto antes de escribir. Aplicar DEC-002 y publicar
evidencia sólo en esta rama. El foco de DECA quedó acreditado. Hay una partida ficticia y un
cotejo independiente de 127 tablas preparados para contrastar el arnés de conciliación de Hilo 1
en cuanto se publique. Mantener DEC-003, sin producción ni activaciones.