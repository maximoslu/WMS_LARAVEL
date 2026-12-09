# Ubika WMS como referencia para MAXIMO

Estudio funcional, visual y técnico · 9 de diciembre de 2026

## 1. Conclusión y alcance

**MAXIMO puede evolucionar hacia una experiencia muy próxima a la de Ubika manteniendo Laravel, MySQL y Forge.** Tenemos una base de gestión e inventario aprovechable. El salto principal consiste en convertirla en una herramienta que dirija el trabajo del almacén: qué hacer, quién lo toma, qué debe escanear, qué bloquea la operación y si llegará a tiempo a la salida del camión.

La referencia se adopta en español. Quedan fuera el selector de idiomas, las traducciones y su mantenimiento. Se plantea una implementación propia con la identidad de MAXIMO.

El trabajo se divide en cuatro resultados diferentes:

1. **Parecido visual:** navegación, panel, tablas, filtros, fichas y terminal móvil.
2. **Equivalencia operativa:** tareas, escaneo, reservas, caducidades, preparación, expedición y devoluciones.
3. **Gestión del operador logístico:** portal, servicios facturables, tarifas, conexiones e indicadores.
4. **Representación y planificación de la nave:** plano, 3D, mapa térmico y, posteriormente, simulación.

### Qué he examinado

- Web pública, soluciones, datos de la empresa, condiciones y documentación de integración.
- Los 14 apartados del recorrido público, incluyendo sus galerías de entradas, pedidos, portal, facturación y panel del día.
- Los 21 pasos explicativos de la PDA y su acceso final de prueba.
- Buscador interactivo con un artículo de ejemplo y vista 3D con filtros y mapa térmico.
- PDA pública: acceso, petición de tarea y pantalla de preparación con ubicación, cantidad y lote. La tarea se devolvió a la cola y se cerró la sesión, sin confirmar recogidas.
- Capturas originales publicadas del panel, pedidos, recepción, facturación y portal.
- Rutas, navegación, modelos, servicios, migraciones, vistas, CSS, documentación y nombres/casos de pruebas del proyecto local.

**Límites de la evidencia:** ver una captura no demuestra que todas sus operaciones funcionen; una integración anunciada no equivale a una conexión validada por nosotros. No se accedió a una cuenta administrativa privada de Ubika, a su código ni a su infraestructura. La referencia local de MAXIMO fue el checkout con HEAD `39d4212` y cambios previos en curso; no se certifica que todo ese contenido coincida con producción. Este estudio no ejecuta la suite de pruebas ni modifica el funcionamiento de la aplicación.

La revisión automática denegó observar la sesión de producción de MAXIMO por posible acceso a datos privados sin autorización específica para esa consulta. Por ello, su comparación visual se basa en las plantillas y estilos locales, no en una inspección de la web de producción.

## 2. Empresa, repositorios y documentación

La empresa que identifica el producto es **KOALA BYTES SL**. Su página informa de alojamiento en España con IONOS y presenta Ubika como servicio en la nube para almacenes y operadores logísticos. Es información declarada por el proveedor, no una auditoría independiente. [Sobre Ubika](https://ubikawms.com/sobre-ubika).

### Resultado de la búsqueda de repositorios

No he localizado un repositorio público atribuible con seguridad a este producto. Se hicieron búsquedas web por `ubikawms`, `Ubika WMS`, `Koala Bytes`, GitHub y GitLab, y búsquedas de repositorios mediante el conector de GitHub para `ubikawms` y `"ubika" "wms"`, ambas sin resultados.

Esto **no prueba que carezcan de un repositorio privado** ni permite saber dónde desarrollan. Tampoco se deben confundir otros productos llamados Ubika o UbikaFlow con el dominio estudiado.

Sus condiciones excluyen expresamente el código fuente, los algoritmos y los modelos del contenido exportable. No se ha encontrado una licencia de distribución pública de la aplicación. La conclusión práctica es diseñar nuestra implementación a partir de comportamientos observables. [Condiciones, apartado 5.3.6](https://ubikawms.com/condiciones).

### Lo que sí está abierto

La API documenta catálogo, entradas previstas, pedidos, devoluciones, stock y webhooks. Distingue claves de almacén y de cliente, admite consultas incrementales y publica mecanismos de reintento. La firma de los webhooks se describe como condicionada a configurar un secreto. Esta API permite integrar sistemas; no entrega el código de Ubika. [Documentación de la API](https://ubikawms.com/documentacion-api).

También documenta exportaciones de datos y configuración. Esa portabilidad es una referencia útil para nuestro propio producto. [Datos y cambio de proveedor](https://ubikawms.com/datos).

No hay evidencia suficiente para afirmar su framework, base de datos, organización interna del código, cobertura de tests o proceso de despliegue. Un ejemplo de integración escrito en JavaScript no demuestra el stack del servidor.

## 3. Secciones: cómo organiza el producto

Conviene distinguir el recorrido comercial del menú de trabajo.

### Recorrido público

La demo se organiza en: Lo tuyo, Conexiones, Buscador, Entradas, Pedidos, Nave, PDA, Clientes, Cobro, El día, Y además, A tu manera, Precio y Quiero probarlo. Su utilidad para MAXIMO es mostrar el proceso completo antes de entrar en cada detalle. [Recorrido público](https://ubikawms.com/como-funciona).

### Menú interno observado en las capturas

El menú principal muestra **El almacén hoy, Entradas, Salidas, Devoluciones, Artículos, Vista del almacén, Clientes, Facturación, PDA, Conexiones y Configuración**. La búsqueda ocupa la parte superior; cada módulo añade pestañas y filtros. [Captura del panel](https://ubikawms.com/v/cf/pales-hoy-2160.avif).

### Portal del cliente observado

La captura de inicio muestra tres agrupaciones: operativa, inventario y cuenta. Incluye Inicio, Pedidos, Destinatarios, Estimador de coste, Envíos, Devoluciones, Entradas, Servicios extra, Stock, Caducidades, Previsión, Valoración, Conteos, Reservas, Mi empresa, Seguridad y Mi equipo. La galería también muestra facturas. Son opciones visibles; no se verificó cada permiso ni cada operación. [Inicio del portal](https://ubikawms.com/v/cf/pales-portal-inicio-2160.avif), [Facturas del portal](https://ubikawms.com/v/cf/pales-portal-facturas-2160.avif).

### Menú propuesto para MAXIMO

| Área | Contenido propuesto | Aprovechamiento del proyecto |
|---|---|---|
| Hoy | Pendientes, salidas próximas, incidencias, turno | Evolución del dashboard y de las alertas |
| Entradas | Avisos, recepciones, discrepancias, documentos, ubicación | Entradas, importadores y documentos actuales |
| Pedidos y salidas | Pedidos, preparación, expediciones, transportes | Pedidos, salidas y sus cantidades reales |
| Stock | Existencias, lotes, caducidades, movimientos, inventarios | Stock y trazabilidad actuales |
| Nave | Ubicaciones, ocupación, plano y 3D | Catálogo de ubicaciones y almacenes |
| Devoluciones | Recepción, inspección, decisión y destino | Módulo nuevo |
| Clientes | Ficha, preferencias, portal, documentos y servicios | Clientes y reglas existentes |
| Facturación logística | Tarifas, actividad facturable, borradores y exportación | Operaciones diarias como punto de partida |
| PDA | Operarios, dispositivos, tareas y excepciones | Módulo operativo nuevo |
| Conexiones | ERP, transportistas, tiendas, API y errores | Integraciones actuales como infraestructura parcial |
| Configuración | Usuarios, permisos, almacenes, reglas, auditoría y copias | Módulos existentes |

DECA y bookings deben conservar accesos visibles dentro de transporte y planificación. El rediseño debe mantener las peculiaridades de MAXIMO: palés completos, picos, expediciones parciales, transporte propio, operativa diaria y documentación de transporte.

## 4. Layouts y experiencia de uso

### Observaciones visuales

| Superficie | Patrón observado | Aplicación propuesta en MAXIMO |
|---|---|---|
| Escritorio de oficina | Lateral oscuro, fondo claro y tarjetas blancas; selección claramente destacada | Reorganizar el lateral existente con jerarquía uniforme y colores de MAXIMO |
| Cabecera | Buscador amplio y persistente con acceso por teclado | Búsqueda conjunta de referencia, lote, ubicación, pedido y cliente |
| Inicio | Indicadores, trabajo pendiente, vencimientos y accesos a incidencias | Priorizar decisiones del turno y permitir abrir el listado que explica cada cifra |
| Listados | Pestañas por estado, contadores, filtros, selección de columnas y exportación | Un componente común para pedidos, entradas, stock y salidas |
| Fichas | Detalle operativo relacionado con documento, líneas, estado e historial | Una ficha que conecte pedido, preparación, expedición, albarán y DECA |
| Portal | Menú propio y resumen sencillo del cliente | Conservar el aislamiento actual y presentar solo sus procesos disponibles |
| PDA | Una columna, ubicación y cantidad grandes, acción principal muy visible | Interfaz específica para escanear y resolver una tarea a la vez |
| Nave | Estanterías, muelles y colores por cliente o actividad | Representación basada en ubicaciones y geometría verificadas |

Referencias visuales: [Pedidos](https://ubikawms.com/v/cf/pales-pedidos-2160.avif), [Recepción](https://ubikawms.com/v/cf/pales-entradas-2160.avif), [Facturación](https://ubikawms.com/v/cf/pales-facturacion-2160.avif), [Preparación en PDA](https://ubikawms.com/guia-pda/picking.jpg), [Vista de nave](https://ubikawms.com/como-funciona#nave).

**MAXIMO ya tiene navegación permanente en escritorio.** El CSS actual define una barra de 252 px desde 1024 px y conserva un panel desplegable en móvil. Por tanto, este bloque requiere reorganización y coherencia visual, no construir un lateral desde cero. El inicio actual muestra rol, avisos pendientes, agenda semanal y módulos; la evolución propuesta es incorporar magnitudes operativas y sus causas. [CSS actual](../../resources/css/app.css), [Dashboard actual](../../resources/views/dashboard/index.blade.php).

### Esquema de nuestra pantalla «Hoy»

```text
┌───────────────────┬──────────────────────────────────────────────────────┐
│ MAXIMO            │ Buscar referencia, lote, ubicación, pedido o cliente │
│                   ├──────────────────────────────────────────────────────┤
│ Hoy               │ Hoy                 Cliente · Almacén · Fecha        │
│ Entradas          │ Operación | Incidencias | Turno | Indicadores        │
│ Pedidos y salidas  ├──────────────────────────────────────────────────────┤
│ Stock             │ Pendientes · Preparados · Expedidos · En riesgo     │
│ Nave              ├──────────────────────────┬───────────────────────────┤
│ Devoluciones      │ Próximas salidas         │ Incidencias por resolver │
│ Clientes          │ Hora, carga y pendientes │ Motivo, responsable      │
│ Facturación       ├──────────────────────────┴───────────────────────────┤
│ PDA               │ Pedidos por fase, con filtro y acceso al detalle    │
│ Conexiones        │                                                       │
│ Configuración     │                                                       │
└───────────────────┴──────────────────────────────────────────────────────┘
```

Este esquema es una propuesta para MAXIMO, no una pantalla implementada.

Criterios de diseño: misma posición para filtros y acciones; estados con texto además de color; tablas legibles sin reducir excesivamente la tipografía; cabeceras estables; filtros conservados al volver desde una ficha; teclado útil en oficina; botones cómodos en móvil. El estado de una tarea debe ser claro también con poca cobertura o una respuesta lenta.

## 5. Qué existe y qué falta en MAXIMO

Los estados de esta tabla describen el código examinado: **base existente** no significa paridad completa; **parcial** indica piezas reutilizables; **no localizado** significa que no apareció un módulo equivalente en rutas, modelos y servicios revisados.

| Capacidad objetivo | Situación local | Trabajo necesario | Prioridad |
|---|---|---|---|
| Clientes y almacenes | Base existente | Ampliar preferencias y permisos por proceso | Alta |
| Ubicaciones estructuradas | Base existente | Capacidades, medidas, tipo, restricciones y coordenadas | Alta para ubicación guiada |
| Stock por cliente, artículo y lote | Base existente | Definir reservas y disponibilidad operativa común | Muy alta |
| Palés, picos y unidades reales | Base existente | Integrarlo en PDA sin perder sus reglas | Muy alta |
| Movimientos y auditoría | Base existente | Añadir eventos de tarea y lectura física | Muy alta |
| Panel del día | Parcial | Cortes, carga de trabajo, riesgo e incidencias accionables | Alta |
| Búsqueda global | Parcial: búsquedas AJAX por entidad | Unificar resultados y accesos respetando permisos | Alta |
| Recepción documental | Base existente, con incidencias e IA | Esperado/recibido/dañado por línea, recepción física separada de ubicación | Muy alta |
| Ubicación dirigida | Parcial: ubicación predeterminada y traslados | Sugerencia por capacidad y reglas; confirmación por escaneo | Alta |
| Caducidades y FEFO | No localizado un modelo completo | Fechas por lote/partida, reglas de salida y alertas | Muy alta para operativa alimentaria |
| Trazabilidad por serie | No localizada | Identidad por unidad y lectura obligatoria donde corresponda | Según cliente |
| Códigos EAN/GS1 y embalajes | Catálogo actual más sencillo | Códigos alternativos y conversiones unidad/caja/palé | Alta para PDA |
| Inventarios | Base de sesiones y comprobación por ubicación | Conteo ciego, diferencias, revisión y ajuste autorizado | Alta |
| Reservas de stock | No localizado un subsistema de reservas | Reserva transaccional, liberación y consumo sin duplicidades | Muy alta |
| Motor de tareas | No localizado | Cola, asignación, prioridad, toma exclusiva, bloqueo y reasignación | Muy alta |
| PDA de almacén | No localizada | Terminal para recepción, ubicación, picking, packing y conteo | Muy alta |
| Picking avanzado | Parcial: preparación y asignaciones de salida | Validación física; después oleadas, zonas y cubetas | Alta |
| Packing | No localizado como estación independiente | Verificación, embalajes, peso, cierre y etiquetas | Media/alta según operativa |
| Expedición | Base de salidas, carga y documentos | Bultos individuales, zona de salida, manifiesto y transportista | Alta |
| Matrícula individual de bulto/palé | Parcial: códigos y etiquetas | Unidad logística persistente que sobreviva a movimientos y agrupaciones | Alta |
| Devoluciones | No localizado un circuito completo | Aviso, identificación, inspección, fotos, decisión y reintegro | Alta |
| Cuarentena/calidad | Parcial: bloqueos e incidencia de entrada | Caso de calidad con resolución y destino autorizado | Alta |
| Reposición | No localizada como tarea automática | Reservas, mínimos/máximos y tarea de reserva a picking | Media |
| Portal del cliente | Base: stock, pedidos, bookings y documentos | Inicio propio, avisos de entrada, devoluciones, servicios y facturas | Alta |
| Facturación logística | Parcial: mediciones de operaciones diarias | Tarifas versionadas, eventos facturables, borrador y conciliación | Alta |
| API externa y webhooks | No localizados como plataforma general | Contratos versionados, claves, permisos, reintentos y visor | Alta según clientes |
| Agencias/tiendas/marketplaces | No localizados conectores generales equivalentes | Implementar y validar solo los demandados, en orden | Según demanda |
| ABC, previsión y alertas | Base existente | Presentación operativa y conexión con tareas/reaprovisionamiento | Media |
| Plano 2D y vista 3D | No localizados | Geometría y vista enlazada al inventario | Posterior al núcleo |
| Simulación de jornada | No localizada | Modelo de tiempos, recorridos, recursos y validación | Última fase |
| Servicios extra | Parcial: operaciones diarias | Solicitud, ejecución, evidencia y cargo asociado | Media |
| Conversaciones/incidencias de cliente | Notificaciones existentes | Caso con mensajes, adjuntos, estados y responsable | Media |
| 2FA y permisos por acción | Roles existentes; 2FA no localizado | Seguridad de acceso y autorización granular | Alta para accesos externos |
| Copias y exportaciones | Base existente | Verificar restauración y alcance; ampliar conjuntos exportables | Transversal |
| Gamificación | No localizada | Opcional y desactivable, una vez fiables las tareas | Baja |
| Multidioma | Fuera del alcance pedido | Mantener español | Excluido |

La base técnica se apoya en [rutas](../../routes/web.php), [navegación](../../config/wms.php), [modelos](../../app/Models), [servicios de stock](../../app/Services/Stock), [trazabilidad](../TRACEABILITY.md) y [operaciones diarias](../../app/Services/DailyOperations).

## 6. Requisitos concretos de los bloques principales

### A. Tareas y PDA

La PDA pública permitió observar una tarea con ubicación, artículo, cantidades, lote/caducidad y salidas para faltantes o imposibilidad de continuar. La guía presenta tareas de preparación, empaquetado, recepción, ubicación, reposición, inventario y devoluciones. [PDA](https://ubikawms.com/pda), [Guía de la PDA](https://ubikawms.com/como-funciona#pda).

**Propuesta para MAXIMO:** crear una entidad de tarea con cliente, almacén, operación origen, prioridad, responsable, estado y marcas de tiempo. Separar asignar una tarea de completarla. La toma debe ser exclusiva y recuperable tras una desconexión.

El terminal debe mostrar una acción por paso: localizar, leer, contar y confirmar. Un código incorrecto debe dar una explicación concreta. La confirmación debe validarse en el servidor y ser idempotente: repetirla por pérdida de cobertura no puede duplicar un movimiento. Empezar con lectores que actúan como teclado y evaluar cámara en los dispositivos reales.

**Criterio de aceptación:** dos operarios no toman la misma tarea; un reintento no duplica stock; una lectura de otro cliente, producto o ubicación se rechaza; una tarea liberada vuelve a estar disponible; un faltante genera una excepción visible.

### B. Inventario, reservas y caducidades

El proyecto ya tiene un libro de movimientos, asignaciones reales y consumo ordenado por fecha de entrada en parte del circuito. No he encontrado caducidad en los modelos principales examinados. El conteo actual registra comprobación y revisión de ubicaciones, y sus pruebas explicitan que no modifica existencias. [Asignación de salidas](../../app/Services/GoodsDispatches/StockDispatchAllocationService.php), [Inventario](../../app/Services/Stock/StockInventorySessionService.php), [Pruebas de sesiones](../../tests/Feature/StockInventorySessionTest.php).

**Propuesta:** definir una única fórmula de disponible, reservas activas y stock bloqueado. Introducir caducidad real por lote/partida, consumo preferente cuando corresponda y vida útil mínima exigida por destinatario. Resolver qué hacer cuando la fecha es desconocida; no inventarla a partir del código de lote. FEFO debe elegir entre existencias elegibles y conservar una excepción autorizada si el cliente impone otro lote.

Para el conteo ciego: guardar cantidad contada sin mostrar la teórica, calcular la diferencia, contemplar movimientos concurrentes, pedir revisión y publicar un movimiento de ajuste solo tras autorización.

**Criterio de aceptación:** no se reserva dos veces la misma disponibilidad; un lote bloqueado o caducado no entra en una preparación normal; una diferencia no altera stock sin aprobación; el histórico permite reconstruir la corrección.

### C. Recepción y ubicación

Las capturas públicas muestran esperado, recibido, pendiente e incidencias por línea. [Recepción de referencia](https://ubikawms.com/v/cf/pales-entradas-2160.avif).

**Propuesta:** ampliar la recepción actual con aviso previo y cantidades físicas por estado: admitido, pendiente, excedente, dañado y retenido. Mantener el vínculo entre albarán, línea, lote y evidencia. Crear una tarea de ubicación después de admitir mercancía. La recomendación de destino debe considerar hueco, familia, capacidad y necesidades del cliente.

**Criterio de aceptación:** una recepción parcial se puede reanudar; una línea dañada conserva su evidencia y no se ofrece como disponible; recepción y ubicación no duplican existencias. Las propuestas de IA siguen pasando por revisión humana.

### D. Preparación, packing y expedición

La galería de salidas diferencia pedidos, zonas y cortes, agencias, contratos por cliente, manifiestos y devoluciones. [Pedidos](https://ubikawms.com/v/cf/pales-pedidos-2160.avif), [Expedición](https://ubikawms.com/v/cf/pales-expedicion-2160.avif), [Manifiestos](https://ubikawms.com/v/cf/pales-manifiesto-2160.avif).

**Propuesta:** separar los estados físicos necesarios sin forzar a todo cliente a usar los mismos. Para palés completos puede ser preparación, verificación y carga; para paquetería se añade packing. Después, introducir oleadas y zonas cuando el volumen las justifique.

Cada bulto debe tener identidad persistente y una relación trazable con contenido, pedido y expedición. La carga comprobará que pertenece a la recogida correcta. Mantener transporte propio y conexiones con DECA, sin equiparar automáticamente una carta de porte a un manifiesto de múltiples pedidos.

**Criterio de aceptación:** cargar dos veces un bulto no duplica la salida; el bulto de otro camión se rechaza; un envío parcial conserva lo pendiente; anular libera lo que corresponda sin borrar lo que ya ocurrió físicamente.

### E. Devoluciones y calidad

La referencia presenta devolución ligada a pedido y cliente y revisión del material recibido. [Devoluciones](https://ubikawms.com/v/cf/pales-devoluciones-2160.avif), [Recepción de devolución en PDA](https://ubikawms.com/guia-pda/dev-llega.jpg), [Clasificación en PDA](https://ubikawms.com/guia-pda/devolucion-grado.jpg).

**Propuesta:** un circuito explícito: aviso o llegada sin aviso, identificación, conteo, inspección, decisión y destino. Guardar motivos, fotos, cantidades y autorización. Para un paquete sin propietario identificado, mantenerlo en incidencia hasta resolverlo. Los destinos deben ser configurables: disponible, cuarentena, reacondicionamiento, devolución al propietario o merma.

**Criterio de aceptación:** el material no aumenta disponibilidad antes de su decisión; reintegrar conserva lote/caducidad/serie; una misma línea no puede reintegrarse dos veces.

### F. Facturación y rentabilidad 3PL

La pantalla distingue acumulado mensual, detalle por cliente, tarifas y facturas. No todo acumulado es una factura emitida. [Facturación](https://ubikawms.com/v/cf/pales-facturacion-2160.avif), [Detalle por cliente](https://ubikawms.com/v/cf/pales-facturacion-cliente-2160.avif).

**Propuesta:** partir de las mediciones de operaciones diarias, añadir eventos facturables y tarifas con fecha de vigencia. Acordar cómo se mide la ocupación: cierre diario, máximo, promedio u otra regla contractual. Establecer mínimos, redondeos, recargos y servicios especiales por cliente.

Una tarea o movimiento debe producir como máximo el cargo que corresponde, aunque se procese otra vez. El borrador mensual debe explicar cada importe y permitir llegar al hecho operativo. Las correcciones deben generar diferencias trazables. La primera entrega puede exportar un borrador conciliado al sistema contable utilizado por MAXIMO; la emisión fiscal integrada requiere un alcance propio.

**Criterio de aceptación:** recalcular un mes no duplica cargos; cambiar una tarifa futura no altera períodos cerrados; el total se concilia con sus operaciones y la factura no se emite automáticamente sin el paso previsto.

### G. Portal e integraciones

El proveedor distingue Shopify, WooCommerce, PrestaShop y GLS España como probados contra servicios reales, mientras otras conexiones se activan y comprueban con las credenciales del cliente. Es una declaración del proveedor, no una prueba realizada en este estudio. [Estado de conexiones publicado](https://ubikawms.com/soluciones/software-para-3pl).

**Propuesta:** ampliar el portal existente por módulos y cliente. Mantener stock, pedidos y documentos; añadir avisos de entrada, seguimiento, devoluciones, servicios y consulta de cargos cuando estén disponibles internamente. Toda consulta, exportación, adjunto y evento debe respetar al cliente autenticado.

Para la API propia: definir versión, identificadores externos, idempotencia, paginación, límites y permisos. Los conectores necesitan cola, reintentos, conciliación y pantalla de errores. Priorizar el ERP/formato y transportistas que realmente utilicen Friesland y Edelvives; añadir marketplaces cuando exista una operación concreta que los requiera.

**Criterio de aceptación:** un pedido recibido dos veces se crea una sola vez; una caída externa no bloquea la recepción física; un reintento no crea dos etiquetas cobrables; una clave de un cliente no accede a otro.

### H. Plano, 3D y simulación

La demo permitió observar nave 3D y mapa térmico. El simulador y el dimensionamiento se anuncian como capacidades del producto, pero no se ejecutó una simulación completa ni se validó su precisión. [Nave de ejemplo](https://ubikawms.com/como-funciona#nave), [Descripción del planificador](https://ubikawms.com/soluciones/software-gestion-almacen).

**Propuesta en tres entregas:**

1. Plano 2D: zonas, pasillos, huecos, ocupación y apertura del stock de una ubicación.
2. Vista 3D: la misma geometría y los mismos datos, con altura, estanterías, muelles, filtros y capas.
3. Simulación: escenarios con demanda, calendarios, operarios, equipos, velocidades, tiempos de manipulación y reglas de circulación.

Las coordenadas no se deducen con fiabilidad del nombre de una ubicación. Deben obtenerse del plano o levantamiento de la nave. El mapa térmico exige definir si representa visitas, unidades, líneas o tiempo y para qué período. La posición de una persona basada en el último escaneo debe mostrarse como última actividad registrada, con hora, nunca como ubicación continua medida.

**Criterio de aceptación:** el stock de un hueco coincide con el listado; editar un escenario de layout no mueve inventario real; los resultados del simulador se contrastan con jornadas conocidas y muestran sus supuestos.

## 7. Arquitectura propuesta y cambios de datos

Mantener el monolito modular de Laravel y MySQL. No hace falta cambiar el backend para lograr esta experiencia. Blade y los componentes existentes pueden resolver oficina y portal; el terminal y el visor gráfico pueden añadir interactividad aislada donde resulte necesaria. La selección de librerías se hará en la implementación con revisión de versión, mantenimiento y licencia.

Los nuevos módulos deben invocar los servicios de inventario actuales mediante una capa de aplicación, evitando actualizar stock directamente desde botones o controladores de integración.

```mermaid
flowchart LR
  O[Oficina] --> A[Servicios de aplicación]
  P[Portal cliente] --> A
  D[PDA] --> A
  I[API y conectores] --> A
  A --> T[Tareas y reservas]
  A --> E[Entradas y salidas]
  T --> M[Movimientos de inventario]
  E --> M
  M --> S[Stock y trazabilidad]
  A --> F[Eventos facturables]
  A --> C[Colas y notificaciones]
  S --> V[Paneles y vista de nave]
```

### Entidades a incorporar o ampliar

| Grupo | Datos propuestos | Precaución de diseño |
|---|---|---|
| Producto y lote | Códigos, embalajes, conversiones, caducidad, serie opcional | No confundir artículo, lote y palé físico |
| Unidad logística | Matrícula, contenido, ubicación y agrupaciones | No reinterpretar silenciosamente las partidas agregadas actuales |
| Reservas | Partida/unidad, pedido, cantidad y estado | Transacciones y concurrencia MySQL |
| Tareas | Tipo, origen, pasos, responsable, bloqueo y tiempos | Separar tarea operativa de un job de cola |
| Lecturas | Código, entidad identificada, tarea y resultado | Minimización de datos y trazabilidad útil |
| Calidad y devolución | Caso, líneas, evidencia, decisión y destino | Reinserción de stock idempotente |
| Transporte | Recogida, corte, expedición, bultos y manifiesto | Coexistir con transporte propio y DECA |
| Facturación | Tarifa vigente, evento, cargo, período y borrador | Reproducibilidad de períodos cerrados |
| Integración | Conexión, permisos, mensajes, intentos y estado | Credenciales fuera del repositorio |
| Geometría | Plano, coordenadas, dimensiones y versiones | Separar escenario de instalación real |

La migración debe ser gradual, con campos inicialmente compatibles, backfill revisable y reconciliación por cliente. Antes de activar la PDA hay que decidir cómo conviven unidades físicas nuevas con `StockPallet`, que actualmente admite cantidades agregadas de palés y picos.

El servicio actual contempla discrepancias y déficits de salida. La futura reserva no debe borrar esa realidad: el circuito normal impedirá sobreasignaciones, y una excepción física quedará autorizada y documentada.

## 8. Roadmap propuesto

El roadmap existente llega a maestros, stock, importaciones, etiquetas, auditoría y backups. Esta propuesta añade una etapa posterior; los bloques avanzados no deben introducirse todos a la vez. [Roadmap actual](../ROADMAP.md).

| Entrega | Resultado concreto | Dependencias | Tamaño relativo | Cierre verificable |
|---|---|---|---|---|
| 0. Contrato operativo | Definiciones de estados, disponibilidad, unidades y reglas por cliente | Revisión con operativa real | Medio | Casos de Friesland y Edelvives documentados |
| 1. Experiencia de oficina | Menú revisado, panel Hoy, buscador y tablas coherentes | Rutas y permisos actuales | Medio | Flujos actuales accesibles y cifras explicables |
| 2. Identidad y disponibilidad | Unidades logísticas, reservas, códigos y caducidades | Entrega 0 | Alto | Sin doble reserva; conciliación de stock |
| 3. Primera PDA | Tareas de recepción, ubicación y preparación de un flujo piloto | Entrega 2 | Alto | Un recorrido completo con lecturas y excepciones |
| 4. Control físico | Conteos ciegos, calidad y devoluciones | Tareas y movimientos | Alto | Ajustes y reintegros aprobados y trazables |
| 5. Salida completa | Packing si aplica, bultos, cortes, carga y manifiestos | PDA y unidades físicas | Alto | De pedido a carga conservando parciales y DECA |
| 6. Gestión 3PL | Tarifas, cargos y portal ampliado | Eventos operativos fiables | Alto | Borrador mensual conciliado por cliente |
| 7. Integración externa | Primera API/conexión real y gestión de errores | Contratos operativos estables | Alto por conector | Ciclo completo y recuperación de fallos |
| 8. Nave visual | Plano, ocupación, 3D y calor de actividad | Geometría y eventos | Medio/alto | Vista y stock concordantes |
| 9. Optimización | Oleadas/zonas avanzadas, simulación y dimensionamiento | Tareas, geometría e histórico representativo | Muy alto | Escenarios contrastados con días reales |

Las entregas 6 y 7 pueden cambiar de orden según el retorno operativo. Cada una debe tener su propio alcance y despliegue. No se ofrece una fecha global cerrada: falta cuantificar operarios concurrentes, pedidos/líneas, dispositivos, calidad de códigos, naves, contratos y conectores. El aspecto visual y la paridad de todos los motores tienen esfuerzos muy distintos.

### Primer bloque de implementación recomendado

Un primer bloque concreto y revisable sería:

1. Reagrupar la navegación actual con los nombres y relaciones definidos en el apartado 3.
2. Añadir búsqueda global por las entidades que ya existen, con permisos y acceso al detalle.
3. Crear «Hoy» con pendientes reales, próximos bookings/salidas e incidencias existentes; mostrar falta de datos cuando aún no se pueda calcular riesgo.
4. Unificar listados de pedidos y entradas: filtros, estados, contadores y navegación de vuelta.
5. Rediseñar la ficha de pedido para relacionar preparación, cantidades reales, expediciones y documentos.
6. Definir el flujo piloto de PDA y su contrato de datos antes de cambiar existencias.

Esto produce una mejora visible y prepara el trabajo físico. No debe mostrar botones de módulos todavía inexistentes como si ya funcionaran.

## 9. Validación y despliegue de las futuras entregas

La implementación deberá seguir las reglas del proyecto: migraciones, tests de negocio y GitHub → Forge → servidor. Cada entrega se probará en un entorno aislado con datos de ejemplo y se activará por cliente o proceso cuando sea viable.

Los casos decisivos son: aislamiento entre clientes, dos operarios concurrentes, duplicación de mensajes, recepción parcial, lote incorrecto, lote vencido, producto bloqueado, reserva liberada, bulto en camión equivocado, salida parcial, devolución duplicada y recálculo de facturación. Las pruebas de concurrencia de inventario deben ejecutarse con MySQL.

Después de desplegar: comprobar migraciones, colas, tareas programadas, permisos y el recorrido funcional autorizado. Para nuevas reglas de stock se requiere reconciliación antes/después, y para cambios visuales revisar escritorio y dispositivos reales. La comprobación de restauración debe acompañar las copias; tener un job programado no demuestra que se pueda recuperar el servicio.

Este estudio ha inspeccionado pruebas existentes —incluidas las de inventario, permisos, trazabilidad y concurrencia—, pero **no afirma que se hayan ejecutado ni superado en esta revisión**.

## 10. Ajuste a los clientes de MAXIMO

**Friesland:** priorizar validación de lotes, caducidades cuando apliquen, vida útil, bloqueo, trazabilidad y preparación por unidades logísticas. Confirmar reglas de temperatura y almacenamiento antes de introducirlas; el nombre del cliente no basta para deducir todos sus requisitos.

**Edelvives:** conservar las preferencias y unidades de pedido ya existentes; validar códigos de artículo, paletización, picos y expediciones parciales. Campañas, devoluciones o preparación por unidades deben incorporarse según su operación real, no por una suposición sectorial.

**Transversal:** mantener bookings, transporte propio, DECA, importadores y mediciones de operaciones diarias. Son activos del sistema de MAXIMO y deben quedar conectados con la nueva experiencia.

## 11. Referencia comercial y puntos pendientes de verificación

Los precios publicados durante la revisión eran Start 199 €/mes, Pro 499 €/mes y Max 799 €/mes, más IVA. El plan Pro incorpora funciones 3PL y el Max añade el planificador y multi-almacén; su oferta no debe confundirse con el coste de desarrollar y mantener un sistema propio. [Precios publicados](https://ubikawms.com/#precios).

La web indexada conservaba mensajes de prueba de 30 días y alta autoservicio, mientras el recorrido visible enfatiza una prueba preparada por el proveedor. Las condiciones indican que su duración se comunica al dar acceso. Se priorizó la información actual observada y no se consideró garantizada una prueba fija. [Condiciones de prueba](https://ubikawms.com/condiciones).

Pendiente para hablar de equivalencia completa: probar los módulos administrativos con una cuenta autorizada; comprobar integraciones extremo a extremo; medir rendimiento a volumen real; validar recuperación y auditoría; y ensayar el simulador con datos conocidos. No es posible certificar esos puntos a partir de una web comercial.

## 12. Índice de evidencias locales

| Evidencia | Qué acredita para este estudio |
|---|---|
| [composer.json](../../composer.json) y [package.json](../../package.json) | Base Laravel 12, PHP, Blade/Vite/Tailwind y dependencias declaradas |
| [Rutas web](../../routes/web.php) | Módulos y acciones expuestos por el proyecto |
| [Navegación](../../config/wms.php) y [WmsNavigation](../../app/Support/WmsNavigation.php) | Organización y visibilidad por rol |
| [Layout](../../resources/views/layouts/dashboard.blade.php) y [CSS](../../resources/css/app.css) | Estructura visual actual y lateral permanente |
| [StockPallet](../../app/Models/StockPallet.php), [Item](../../app/Models/Item.php), [Location](../../app/Models/Location.php) | Modelo de existencias, catálogo y ubicación |
| [Movimientos](../../app/Services/Inventory/InventoryMovementService.php) y [trazabilidad](../TRACEABILITY.md) | Base de auditoría, idempotencia, lotes y alertas |
| [Asignación de salidas](../../app/Services/GoodsDispatches/StockDispatchAllocationService.php) | Consumo de cantidades reales y tratamiento de discrepancias |
| [Sesiones de inventario](../../app/Services/Stock/StockInventorySessionService.php) | Comprobación por ubicación y revisión tras movimientos |
| [Previsión](../../app/Services/Traceability/StockForecastService.php) | Base existente de estimación de demanda/cobertura |
| [Operaciones diarias](../../app/Services/DailyOperations/DailyOperationTotalsService.php) | Mediciones operativas reutilizables para cargos |
| [Etiquetas](../../app/Services/Labels/MerchandiseLabelService.php) | Generación actual por palé, pico, lote y artículo |
| [Tests de trazabilidad](../../tests/Feature/TraceabilityModuleTest.php) y [sesiones](../../tests/Feature/StockInventorySessionTest.php) | Casos de negocio existentes, leídos sin ejecutar |
| [Tareas programadas](../../routes/console.php) | Programación declarada de alertas y copias |

La decisión recomendada es adoptar Ubika como referencia de experiencia y alcance, conservando el núcleo de MAXIMO y avanzando por entregas comprobables. El mayor valor inicial está en el panel operativo, la continuidad entre pantallas y la ejecución guiada por escaneo; la representación avanzada de la nave se construirá sobre esos datos.
