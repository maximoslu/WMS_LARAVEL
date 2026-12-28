# B1 · Productividad y operativa PDA

28/12/2026, 12:33 Madrid · Dirección y Almacén · Servidor_MONGE. Rama codex/b1-pda en WORKTREES/b1-pda sobre GitHub main 842decd9. Clon base limpio en 721ffe52 y demás worktrees preservados. Último cierre acreditado C1 en Forge 86894228. Cotejo de la sesión Forge pendiente. Sin pruebas B1 todavía.

Alcance inicial: bandeja de turno y toma autorizada, recuperación de la operación mediante comprobante y UUID, lectura asistida y accesos operativos PDA con las reglas de A1 y C1. Validación con datos ficticios. El lector y la cámara físicos requieren ensayo.

**DEC-001.** Reanudar en Servidor_MONGE, cotejar GitHub main y Forge, y abrir WORKTREES/b1-pda.
**DEC-002.** Preservar el resto de árboles. Primera acción exacta: verificar la toma exclusiva y la recuperación con dos terminales ficticios y extender la PDA usando los circuitos existentes.

## Control de integración · 28/12/2026, 12:39 Madrid

Forge confirma C1 desplegada desde 842decd9 en 86894228. Punto inicial B1 publicado en 08d5acb2. Bandeja de turno, toma y recuperación de asignación, lectores y guías en integración. La compilación intermedia Vite procesó 99 módulos. Pint focalizado del controlador y de las pruebas de turno conforme. Se adaptó el arnés ficticio de C1 al árbol B1 bajo LOGS/B1 para las pruebas de MySQL.

DEC-001. Abrir WORKTREES/b1-pda en Servidor_MONGE y cotejar GitHub main y Forge. DEC-002. Preservar el resto de árboles. Primera acción exacta: ejecutar pda-races con el arnés LOGS/B1/arnes-central/lab.ps1 y validar las integraciones con A1 y C1 antes de publicar main.

## Alcance operativo

- **Mi turno.** Muestra las tareas pendientes, asignadas, en curso o pausadas y completadas por el operario en el día de Madrid. La toma directa respeta prioridad y, en preparación, ubicación. La tarjeta de reanudación prioriza el trabajo ya empezado. La pantalla muestra nave y referencia de origen antes del escaneo.
- **Toma y recuperación.** La adquisición usa el bloqueo y la versión de la tarea. Ante respuesta incierta, el terminal consulta el comprobante o reintenta con el UUID original. El paso físico y la incidencia conservan las comprobaciones y permisos existentes.
- **Captura.** Lector USB o Bluetooth en modo teclado, introducción manual y cámara en navegadores compatibles. La PDA diferencia lectura aceptada, inválida y repetida, con sonido y vibración cuando el navegador los admite. La lectura y la confirmación de servidor se muestran por separado.
- **Recepción y ubicación.** En recepción guiada, C1 recomienda destinos del cliente y nave para la cantidad indicada. El operario elige o coteja el destino. El circuito de Entradas comprueba capacidad bajo bloqueo antes de contabilizar y conserva el destino en el movimiento. Las líneas segregadas mantienen su ubicación. Las reubicaciones guiadas y reposiciones conservan sus propios controles de origen, matrícula y destino.
- **Pedidos e inventario.** La PDA facilita lecturas de preparación, oleadas, carga y recuento. El manifiesto muestra por pedido lo expedido, lo correspondiente a esa tanda y el remanente de A1. La firma de carga, la expedición y el recuento conservan las reglas de negocio y autorización de cada circuito.
- **Formación.** Diez guías de Academia MAXIMO actualizadas y dos capturas de la PDA renovadas con datos ficticios.

Las operaciones guiadas conservan las habilitaciones de cada cliente, nave y piloto. Las reubicaciones generales mantienen su entrada de Stock.

## Evidencia previa a la publicación

- MySQL aislado. Dos pruebas de concurrencia y 22 aserciones. Dos operarios compitieron por una sola tarea. Se registró una adquisición y el reintento devolvió el resultado original. Dos terminales compitieron por un único comprobante físico y se conservó el saldo esperado.
- Chromium en 320, 360, 390 y 430 px con vistas Laravel y recursos Vite, API simulada en loopback. Verificados foco, área táctil, escaneos correctos, incorrectos y repetidos, recuperación tras respuesta ambigua, corte antes del envío y recarga. Una sola operación en el servidor simulado por recorrido. Se probaron preparación, oleada, ubicación y cámara simulada.
- Laravel/MySQL completo con datos ficticios. 1.454 casos, 1.453 aprobados, 15.539 aserciones y una omisión prevista. La primera serie focal confundía en una aserción el acceso desde sesión web (403) con invitado PDA (401). Se corrigió y la suite final aprobó la prueba de recepción con C1. Incluye la regresión A1 de remanente en el manifiesto y las pruebas de permisos, recuento y reubicación.
- JavaScript 60/60, Vite 100 módulos, Pint completo y revisión del diff conformes.
- El delta de B1 carece de migraciones y dependencias nuevas. Para revertir, cotejar el main activo y crear un commit inverso del único commit B1. Permitir que Forge lo active y verificar el SHA, salud, login y worker. Referencia anterior C1 en 842decd9 y Forge 86894228.

**DEC-001.** Cotejar main 842decd9 y Forge 86894228 desde Servidor_MONGE. **DEC-002.** Recuperar la candidata de `codex/b1-pda`, consultar la suite en `LOGS/B1/mysql` y preservar los demás árboles. Primera acción exacta si se interrumpe el trabajo, verificar el árbol inverso y el estado de GitHub/Forge antes de publicar o continuar la verificación de producción.

## Homologación física pendiente

ALM-001 conserva el ensayo con dos terminales, lector y cámara reales. Acreditar por modelo y navegador el sufijo Intro del lector, GS1/FNC1, enfoque, permisos de cámara, respuesta sonora y vibración, contraste y manejo con guantes. Provocar un corte controlado con una tarea ficticia y comparar el comprobante, el resultado físico y el saldo. El teclado y el código manual son las alternativas operativas probadas en Chromium.

## Balance del bloque

| Entrega | Resultado |
| --- | --- |
| BREVO-001 | Selector opcional de avisos publicado, con activación deshabilitada en el cierre acreditado. GitHub 18934351, Forge 86885319. |
| A1 | Expediciones parciales conciliadas por pedido, línea y viaje, con continuidad del remanente. GitHub 4328764c, Forge 86887119. |
| E1 | Navegación, panel Hoy, estados visuales y controles táctiles. GitHub d94a5845, Forge 86889287. |
| F1 | Academia por perfil y ayuda contextual. B1 amplía la cobertura de operativa PDA. GitHub 97cbfe11, Forge 86892097. |
| C1 | Elegibilidad, capacidad acreditada, visor y admisión transaccional. B1 lleva la consulta de destinos a recepción guiada. GitHub 842decd9, Forge 86894228. |
| B1 | Turno, toma, recuperación, lectura asistida y acceso a los circuitos operativos existentes. Aceptación técnica y homologación física se acreditan con sus propias pruebas. |

## Cinco mejoras propuestas

1. **D1 · Importación de pedidos en oficina.** Vista previa por línea, errores corregibles y confirmación idempotente por cliente para reducir la transcripción manual.
2. **F2 · Práctica guiada de almacén.** Recinto ficticio restaurable para ensayar recepción, preparación parcial, recuento y pérdida de conexión con equipos reales. Medir pasos, tiempos y correcciones por turno.
3. **G1 · Portal piloto por cliente.** Seguimiento de preparación, remanente, salida y entrega con los datos de A1 y el contrato de D1. Validar que el detalle y los documentos descargados coinciden.
4. **H1 · Indicadores operativos conciliados.** Medir tiempos de ciclo, tareas recuperadas y causas de incidencia con eventos de B1, y cumplimiento por pedido con A1. Vincular cada indicador con su detalle, período, nave y población.
5. **I1 · Intercambio incremental.** Ensayar un contrato neutral en laboratorio para publicar cambios por cliente y reanudar la sincronización desde el último punto confirmado sin duplicar operaciones.

## Cierre en producción · 28/12/2026, 12:52 Madrid

B1 publicada en GitHub main 5fe9d43857bae5fa2cebfedf0efcd55e3bf74e76 sobre C1. El árbol 9969315355efb187390de874ddb65323d64941f8 coincide con la candidata cfb6e458. Forge 86902759 completó Push to deploy, compiló los 100 módulos Vite, activó la release y reinició el worker database/default, comprobado en ejecución. Forge registró cero migraciones pendientes. [Commit](https://github.com/maximoslu/WMS_LARAVEL/commit/5fe9d43857bae5fa2cebfedf0efcd55e3bf74e76) · [Despliegue](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86902759).

En producción, /up, /login, /terminal-pda y el JavaScript B1 respondieron 200. Las rutas de sesión, tareas, sugerencias de destino y Academia PDA respondieron 401 como invitado. La verificación productiva fue de solo lectura y las transacciones se probaron en el laboratorio ficticio. El clon base permanece limpio en 721ffe52 y el recinto MySQL de B1 se detuvo al concluir. El parche inverso ensayado en un índice independiente recupera exactamente el árbol de C1.

Evidencia local en LOGS/B1: suite MySQL `20261228-124322-suite-efb5f8b60c64.txt`, carreras `20261228-124223-pda-races-939a659a4c45.txt`, resultados Chromium de turno y recorridos especializados, `produccion-despues.txt` y `reversion.txt`.

**DEC-001.** Abrir Servidor_MONGE, cotejar este SHA y Forge, y conservar el clon base y los demás árboles. **DEC-002.** Primera acción con orden de ALM-001, preparar dos terminales, lector, cámara y tarea ficticia en una nave de ensayo. Recuperar el mismo UUID y cotejar el único resultado físico. El bloque estratégico se cierra con la homologación física registrada como pendiente.
