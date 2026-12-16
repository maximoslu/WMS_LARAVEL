# U04.4 · Preparación de componentes de escaneo

## Control 1 · 15/12/2026 17:51 Madrid · HILO 2 · Administración / TRABAJO

DEC-001. Checkout principal `C:/DEV/WMS_LARAVEL_PORTATIL` en `39d4212`, con seis cambios versionados y otros archivos ajenos conservados. CASA `D:/dev/WMS_LARAVEL` no accesible desde esta máquina. Tras fetch, GitHub main `2fc3a60056a2ef34da6860756a01608e479e0c9c` coincide con [Forge 85871771](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85871771), Deployed, consultado en lectura. Cierre U04.2 en `codex/ubika-u04-2` · `1518690`. La revisión inicial no encontró una rama U04.3 publicada. HILO 1 conserva esa implementación. Avance acreditado 22/91 (24,18 %).

Dirección autoriza preparar componentes independientes U04.4. Rama `codex/ubika-u04-4-preparacion` y worktree `C:/Users/jorge/.codex/worktrees/ubika-u04-4-preparacion/WMS_LARAVEL` parten de main `2fc3a60`. Node 22.20.0, laboratorio estático propio `127.0.0.1:18444` libre al revisar. Se usarán datos ficticios y módulos JavaScript independientes de Laravel, base de datos y servicios. El contrato de encargo se recuperó de `7d62bb7cd076769156345305860e1a72f27c00a6`.

DEC-002. Punto inicial previo a código. Primera acción exacta. Implementar captura por teclado/Enter y decodificación con valores de texto, GS1 y matrícula `WMS-[0-9A-F]{20}`, luego cámara con alternativa manual, demo aislada, pruebas de componente y contrato HILO 1. Publicar avances revisados en esta rama, conservar las casillas de avance y coordinar el relevo de forma documental.

DEC-003. Perfil indicado GPT-6.2 Sol, razonamiento alto. Un principal realiza esta preparación. La integración con U04.3, el despliegue y la aceptación final pertenecen a la candidata posterior.

> DEC-001. Identifica área y equipo CASA/TRABAJO, relevo de ambos y checkout; revisa Git, fetch, commit publicado y Forge. Conserva cambios ajenos. Continúa únicamente la preparación U04.4 en el worktree de HILO 2, desde el último control de `codex/ubika-u04-4-preparacion`.
>
> DEC-002. Publica controles antes de cambios y pruebas prolongadas, tras avances significativos y como máximo cada diez minutos de trabajo efectivo cuando sea posible. Actualiza informe vivo, sesión, memoria y resumen compartido, indicando Madrid, equipo, SHA, archivos, pruebas, pendientes y primera acción. Con límites conocidos, prepara relevo al 20 %, detén desarrollo al 10 % y entrega el informe al 5 %. Código parcial solo en desarrollo.
>
> DEC-003. GPT-6.2 Sol, razonamiento alto. Primera acción del control inicial: crear los módulos de lectura y sus pruebas sintéticas. Conserva la separación de U04.3 y el circuito de producción.


## Control 2 · 15/12/2026 17:57 Madrid · Componentes y pruebas de componente

Implementados cuatro módulos en `resources/js/scan/`, dos archivos de pruebas Node y una demostración en `tests/Support/scan-demo/`. Pruebas iniciales Node 22.20.0: 24/24 superadas. Se corrigió el GTIN ficticio del ejemplo después de comprobar su dígito de control. El control de componentes incluye la publicación en esta rama; quedan el recorrido de navegador en el laboratorio, los ensayos físicos y la regresión integrada. Avance formal 22/91.

Contrato U04.3 consultado una vez en el commit publicado [40a52d7](https://github.com/maximoslu/WMS_LARAVEL/blob/40a52d7d03fe2c9741361fdeaf14aaf14501c600/docs/research/UBIKA_U04_3_TERMINAL_PDA.md). Biblioteca, prueba y demo propias. HILO 1 conserva terminal, campo, estado y comandos. Primera acción exacta. Abrir la demostración en el puerto propio 18444 y comprobar Enter, consecutivas, duplicadas, GS1, rechazo y alternativa manual según las capacidades del navegador.

### Contrato para HILO 1

- El terminal `[data-pda-terminal]` conserva el input `type="text"` `[data-pda-scan]` y el indicador `[data-pda-scan-status]`. El lector como teclado puede seguir usando la entrada nativa y Enter del terminal. Para sustituir esa captura más adelante, `bindScanInput(input, submit)` entrega una cadena por pulsación, limpia el búfer de captura, transforma Ctrl+] en GS y devuelve una función para retirar el manejador. Usa un único propietario de Enter en ese campo.
- `createPdaScanAdapter(terminal)` ofrece `submit(raw, { source, format, syntax })` y `reset()`. Solo una lectura aceptada emite `pda:scan` sobre el contenedor. Su único dato es `detail.raw`, con la cadena original, incluidos prefijo AIM, ceros y separadores. El receptor de HILO 1 rellena el campo y anuncia la captura. La aplicación decide qué operación confirma y qué valida en servidor.
- La cámara se crea con `createCameraScanner({ video, onRead, onState })`. Llama a `start()` desde un gesto de usuario y a `stop()` al cerrar la vista. `onRead(raw, { source, format })` se puede pasar a `adapter.submit`. `onState` informa de permiso, compatibilidad, actividad, varios códigos y fallo. El consumidor conserva siempre un campo manual. `inspectCamera()` permite detectar capacidad sin pedir permiso. HTTPS o loopback y `BarcodeDetector` con los formatos necesarios son requisitos de cámara. Las imágenes se procesan en memoria en el navegador. [MDN BarcodeDetector](https://developer.mozilla.org/en-US/docs/Web/API/BarcodeDetector/getSupportedFormats_static) · [MDN getUserMedia](https://developer.mozilla.org/en-US/docs/Web/API/MediaDevices/getUserMedia).
- El resultado local es `accepted` con `reading`, `duplicate` con `reading` o `invalid` con `reason` y, cuando se conoce, `ai`. `reading.value` y cada valor GS1 son cadenas. Se omite la repetición consecutiva del mismo contenido dentro de 350 ms de la última entrega, con configuración `duplicateWindowMs`. Una lectura distinta se admite de inmediato. La cámara retiene el código sostenido hasta que cambia o pasan dos fotogramas sin detección. La confirmación idempotente y la recuperación de red siguen su propio alcance U04.5.
- Perfil GS1 preparado. AIs `00, 01, 02, 10–13, 15–17, 20–22, 30, 37, 240, 241, 250, 251, 400, 410–417, 420, 422, 3100–3105, 3300–3305`. Admite AIM GS1-128, DataMatrix, QR, DataBar y DotCode, HRI entre paréntesis, ASCII 29 o literales `<GS>` y `<FNC1>` dentro de una captura identificada como GS1. Para un lector que entrega solo dígitos sin señal GS1, especifica `syntax: 'gs1'` cuando el flujo conoce esa simbología. Un campo variable sin separador se consume hasta el final. El parser verifica forma y dígito de control de las claves soportadas. Los AIs ajenos al perfil se rechazan con un motivo identificable. Las reglas entre AIs, Digital Link, variantes de firmware y calendario no están incluidas en este perfil. [Diccionario oficial GS1](https://ref.gs1.org/tools/gs1-barcode-syntax-resource/syntax-dictionary/) · [Especificaciones GS1 sobre AIM](https://ref.gs1.org/standards/genspecs/#page=323).

```js
import { createPdaScanAdapter } from './scan/pda-adapter.js';
import { createCameraScanner } from './scan/camera.js';

const adapter = createPdaScanAdapter(terminal);
const camera = createCameraScanner({
    video,
    onRead: adapter.submit,
    onState: showCameraState,
});
// Llamar a camera.start() con el botón. Al salir: camera.stop().
```

### Reproducción del laboratorio propio

```powershell
node --test tests/Unit/js/scanner.test.js tests/Unit/js/camera.test.js
node tests/Support/scan-demo/server.mjs 18444
```

Abrir `http://127.0.0.1:18444/`. El servidor entrega exclusivamente la página, CSS, JS y módulos de lectura aprobados en su lista de rutas. Detenerlo con Ctrl+C al terminar. Las pruebas de cámara inyectan un detector y pistas ficticios. El control de navegador se registra abajo.

## Control 3 · 15/12/2026 18:00 Madrid · Preparación publicada y relevo

Administración / TRABAJO, HILO 2. Perfil GPT-6.2 Sol, razonamiento alto, sin subagentes. Implementación, prueba y demo publicadas en `codex/ubika-u04-4-preparacion` · `10514060ec2a16f105f6a95758cdb44a035d81f0`. La actualización de cierre de esta rama contiene solo documentación. Continúa abierto U04.4. Avance formal 22/91 (24,18 %).

**Evidencia.** 24/24 pruebas propias en Node 22.20.0. Chrome 158.0.8127.109 en `http://127.0.0.1:18444/`: dos códigos consecutivos con Enter conservaron los ceros; el ejemplo Code 39 mostró la matrícula; GS1 mostró GTIN, lote y serie; el ejemplo erróneo devolvió fallo del dígito AI 01 y dejó el listado intacto; un doble clic rápido produjo una sola lectura. Chrome carecía de detección por cámara en esta configuración, comunicó la alternativa y el formulario manual aceptó un GS1 posterior. Recursos permitidos HTTP 200 y ruta ajena HTTP 404. Laboratorio detenido. Las decisiones de permiso y detección automatizadas usaron dobles de prueba. Quedan el lector físico programado con Enter/FNC1, una cámara compatible con permiso aceptado/denegado y lectura física de etiquetas Code 39/GS1, y la regresión integrada en la candidata.

**DEC-001.** Main remoto sigue en `2fc3a60056a2ef34da6860756a01608e479e0c9c`. [Forge 85871771](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85871771) cotejado como Deployed al inicio. El relevo de HILO 4 registra el mismo estado a las 17:56. HILO 2 publicó solo en desarrollo. Checkout principal TRABAJO `C:/DEV/WMS_LARAVEL_PORTATIL` en `39d4212`; seis cambios versionados y demás pendientes ajenos preservados. Worktree `C:/Users/jorge/.codex/worktrees/ubika-u04-4-preparacion/WMS_LARAVEL`. HILO 2 no deja código exclusivamente local. Estado local de CASA sin acceso. Laboratorios de los otros hilos preservados.

**Dependencias y siguiente acción.** HILO 1 conserva U04.3. Usar su contrato de lectura publicado en `40a52d7`. Al retomar la candidata de U04.4, el próximo responsable debe hacer fetch, leer este control, incorporar solo módulos y pruebas de componente desde `1051406` en la base aprobada y comprobar el evento `pda:scan` con los dispositivos físicos antes de acreditar la integración. Coordinar con el responsable de producción la prioridad de la incidencia TI-AUTOMOTIVE que consta en el resumen compartido. Saldo disponible sin visibilidad.

> DEC-001. Identifica Administración/Almacén y CASA/TRABAJO, checkout y worktree de origen. Lee AGENTS, memoria, maestro, relevo de ambos equipos y los controles de HILO 1 y HILO 2. Comprueba cambios, rama, HEAD, remoto, fetch, GitHub y Forge, conservando el trabajo ajeno. La preparación U04.4 está en `codex/ubika-u04-4-preparacion`. Localiza el último control antes de actuar.
>
> DEC-002. Publica el punto inicial antes de editar y los avances tras cada bloque, como máximo cada diez minutos de trabajo efectivo cuando sea posible y antes de suites, build o despliegue. Actualiza informe vivo, sesión, memoria y resumen compartido con hora Madrid, área/equipo, SHA, archivos, pruebas, pendientes y primera acción. Con límites conocidos, prepara relevo al 20 %, detén desarrollo al 10 % y entrega el informe al 5 %. Avance parcial solo en desarrollo.
>
> DEC-003. Perfil de preparación GPT-6.2 Sol/alto. Con U04.3 verificada y encargo explícito de integración U04.4, toma el commit `1051406`, coteja el contrato PDA actual y aplica solo los cambios pertinentes. Primera acción exacta: ejecutar el recorrido real del evento `pda:scan` y la matriz lector/cámara en un laboratorio aislado. Reutiliza el resultado Node 24/24 si se conserva ese árbol. Deja cada ensayo sin equipo compatible como pendiente y registra los resultados físicos y la regresión en la candidata definitiva. El responsable designado es el único que integra y despliega.

## 16/12/2026 · 06:10 Madrid · Adquisición de ventana U04.4 · HILO 2

Administración / TRABAJO. Dirección asigna a HILO 2 la ventana exclusiva de integración y publicación de U04.4. HILO 4 la dejó libre en el control anterior. GitHub main ac1b7dc y Forge 85874659 cotejados directamente. Rama codex/ubika-u04-4-integracion, base ac1b7dc. Se recupera la preparación publicada en e09bf08 y su código 1051406. HILO 1 conserva U04.5 y recibirá el contrato y el SHA en este expediente. Avance acreditado 23/91. Primera acción: integrar y probar en laboratorio independiente.

DEC-001. Checkout principal TRABAJO en 39d4212 con seis cambios versionados y demás pendientes preservados. La preparación sincronizada se recupera del remoto. CASA no accesible. Laboratorio previsto 127.0.0.1:8104 y MySQL propio 33327. DEC-002. Punto inicial publicado antes de integrar. DEC-003. Perfil GPT-6.2 Sol, alto.

> DEC-001. Identifica equipo y área, coteja rama, cambios, fetch, GitHub y Forge y preserva los trabajos ajenos. Continúa en codex/ubika-u04-4-integracion sobre ac1b7dc.
>
> DEC-002. Actualiza informe, sesión, memoria y resumen compartido antes de las suites y tras cada avance. Documenta el relevo y publica parciales solo en desarrollo. Prepara relevo al 20 %, detén desarrollo al 10 % y entrega el informe al 5 % si estos valores son visibles. Conserva la ventana exclusiva hasta completar la verificación o registrar un bloqueo.
>
> DEC-003. GPT-6.2 Sol/alto. Primera acción: recuperar los módulos publicados desde 1051406 y conectar la captura con el contrato PDA existente.

## 16/12/2026 · 06:16 Madrid · Integración PDA preparada · HILO 2

Recuperados módulos, demo y pruebas de 1051406. El terminal usa un único manejador Enter en el campo. La cámara y el teclado pasan por el adaptador y el evento pda:scan entrega detail.raw al terminal. Mantiene el foco de lectura, impide que una ráfaga de lector active el botón de confirmación y reinicia deduplicación entre pasos. La cámara se detiene al salir, cambiar de tarea o enviar una acción. Se conserva el comando explícito de U04.3 y su autorización. La confirmación elimina envolturas de transporte Code 39/AIM de códigos simples, conserva GS1 crudo y mantiene el máximo de 120 caracteres de la API. Compatibilidad semántica y validación de lote, ubicación y stock pertenecen a U04.5.

Node 26/26, Vite 76 módulos. Primera acción exacta. Ejecutar regresiones y suite completa en SQLite y MySQL aislados, comprobar el terminal real en escritorio y móvil. Puerto visual propio 18144 para distinguirlo del laboratorio de HILO 4. Ventana exclusiva HILO 2, avance acreditado 23/91.


## 16/12/2026 · Relevo preventivo DEC-002 · HILO 2

Candidata 30636e4 publicada y contrato comunicado directamente a HILO 1. GitHub main ac1b7dc y Forge 85874659. Node 26/26, Vite 76 módulos. SQLite general y prueba visual en laboratorio. MySQL 8.4.13 propio en 127.0.0.1:33448, esquema wms_u044_h2. Primer bootstrap MySQL coincidió con la generación del caché local de servicios y se reintenta con caché exclusivo. Puerto 33327 corresponde a HILO 1. Worktree U04.4 sin .env. Destino visual 127.0.0.4:18144, aislado también por origen de cookies. Dependencias de Composer del lock idéntico reutilizadas en lectura. Cifra de créditos no expuesta, ventana de cinco horas con 12 % disponible en la consulta preventiva. Avance acreditado 23/91.

> DEC-001. Identifica ADMIN/ALMACÉN y CASA/TRABAJO, busca el relevo más reciente, coteja GitHub y Forge, preserva el trabajo local ajeno y utiliza el worktree de la rama codex/ubika-u04-4-integracion.
>
> DEC-002. Guarda y publica avances parciales solo en desarrollo. Actualiza informe, registro, memoria y expediente compartido antes de las pruebas, después de cada bloque y antes de promover. Con límite visible prepara relevo al 20 %, detén desarrollo al 10 % y entrega el informe al 5 %. Consulta resultados ya producidos antes de repetir operaciones. Registra adquisición y liberación de la ventana.
>
> DEC-003. GPT-6.2 Sol/alto. Primera acción exacta: recuperar el resultado de SQLite, MySQL y el recorrido visual de esta candidata. Sigue los criterios del maestro y promueve U04.4 únicamente con la evidencia técnica requerida. Comunica de inmediato el nuevo SHA a HILO 1. Mantén pendientes los ensayos físicos y U04.5 fuera de este encargo.


## 16/12/2026 · 06:23 Madrid · Relevo por límite de uso y liberación de ventana

INICIO INFORME DE RELEVO MAXIMO WMS

Administración / TRABAJO, HILO 2. U04.4 integración de lectores, GS1 y cámara. GPT-6.2 Sol, alto. La ventana de cinco horas alcanzó 100 % de uso y DEC-002 detiene la promoción. Saldo numérico de créditos no expuesto. U04.4 sigue abierta. Avance acreditado 23/91 (25,27 %).

**Estado general.** Integración PDA completa en código y publicada en desarrollo. Ensayos propios y revisión visual acreditados. La suite general y las regresiones MySQL están lanzadas, con resultado final por recoger. Promoción, verificación productiva y aceptación física pendientes.

**Estado técnico.** Repo maximoslu/WMS_LARAVEL, base y main `ac1b7dc7e753474de31002ec9c715cec17a6495d`, Forge `85874659` Deployed cotejado. Rama `codex/ubika-u04-4-integracion`, código publicado `30636e4`, relevo previo `c897808`. Worktree `C:/Users/jorge/.codex/worktrees/ubika-u04-4-integracion/WMS_LARAVEL`. Cambios en módulos `resources/js/scan/`, JS, Blade y CSS de PDA, demo y pruebas, informe, memoria y registro. El trabajo funcional está publicado. Dependencias de laboratorio, esqueleto, SQLite ficticia y configuración temporal quedan en el worktree de TRABAJO, en `storage/logs/u044-*` y dependencias ignoradas. MySQL propio `maximo-u044-h2-mysql`, localhost 33448. Checkout principal TRABAJO en 39d4212 con seis archivos versionados y demás pendientes ajenos preservados. CASA sin acceso. Ventana liberada con main y Forge en la base acreditada.

**Pruebas y validaciones.** Node 26/26, Vite 76 módulos y diff correctos. Chrome de escritorio y viewport de 390 px sin desbordamiento, control principal de 52 px, teclado con foco, ceros, Code 39, GS/FNC1 y error de checksum. La lectura mantuvo 0/2 pasos, el clic explícito pasó a 1/2 y el laboratorio confirmó un solo evento confirm_step y cero movimientos. Cámara y permiso simulados en Node, alternativa manual verificada en Chrome. Lector, PDA y cámara compatibles físicos pendientes. SQLite general sesión 73865, progreso observado 244/1155. MySQL sesión 1005. Tras errores de arranque de caché del laboratorio, este último intento emplea caché relativo y exclusivo. Recuperar la salida ya generada antes de repetir. Revisión visual disponible en este hilo.

**Continuidad.** HILO 1 recibió el contrato y el SHA de la candidata por mensaje directo. El evento `pda:scan` entrega `detail.raw` crudo. Confirmación explícita de U04.3, códigos simples sin envoltura AIM, GS1 crudo y máximo API 120. Validación semántica y de negocio en U04.5. Primera acción exacta del siguiente usuario: recuperar el resultado de SQLite/MySQL de esta candidata, cotejar el main de ese momento, asumir la ventana si procede y completar publicación y comprobación productiva. Conservar evidencia Node, Vite y navegador del mismo árbol de código. Este relevo libera la ventana, no cierra U04.4.

**Prompt de continuación**

> DEC-001. Identifica Administración/Almacén y CASA/TRABAJO, revisa el último expediente y el worktree, cambios, rama, HEAD, remoto y fetch, coteja GitHub y Forge y preserva los trabajos ajenos. Candidata U04.4 en codex/ubika-u04-4-integracion, código 30636e4. Base documentada ac1b7dc y Forge 85874659. Lee el último control antes de actuar.
>
> DEC-002. Publica el punto inicial y cada avance en desarrollo, actualiza informe, sesión, memoria y resumen compartido. Documenta fecha Madrid, área/equipo, rama/SHA, archivos, pruebas, pendientes y primera acción. Reserva capacidad para el relevo. Con límite visible prepara relevo al 20 %, detén desarrollo al 10 % y entrega el informe al 5 %. Acredita ventana exclusiva antes de integrar, y registra su liberación.
>
> DEC-003. GPT-6.2 Sol, alto. Recoge primero los resultados de SQLite y MySQL de la candidata. Reutiliza Node 26/26, Vite y comprobaciones visuales si el árbol es el mismo. Tras validar criterios técnicos, publica en main, verifica Forge en solo lectura y comunica el SHA a HILO 1. Registra los ensayos físicos pendientes y conserva los pilotos deshabilitados. Termina en U04.4.

FIN INFORME DE RELEVO MAXIMO WMS


## 16/12/2026 · 06:53 Madrid · Reanudación y recuperación de suites · HILO 2

Administración / TRABAJO. Checkout principal 39d4212 con seis cambios versionados y demás pendientes ajenos preservados. Worktree de integración limpio en 4554e375afbe810f41df5ee9e466d5da6b4689dd y sincronizado. Repositorio maximoslu/WMS_LARAVEL, base remota ac1b7dc7e753474de31002ec9c715cec17a6495d y Forge 85874659 cotejados directamente. CASA sin acceso. Candidatas HILO 1 y HILO 3 en sus ramas. Ventana todavía liberada.

SQLite recuperado de la sesión 73865: 1.155 pruebas, 8.758 aserciones. MySQL 8.4.13 recuperado de la sesión 1005: 271 pruebas, 2.516 aserciones y un fallo en DailyOperationsTest:1060, comparación estricta entre texto e entero de SUM con valor numérico idéntico. La aserción, lógica PHP y esquema son idénticos entre la base ac1b7dc y la candidata. Node 26/26, Vite 76 módulos y recorrido Chrome acreditados sobre el árbol funcional 30636e4, idéntico al de 4554e37. Límite ordinario consumido, créditos adicionales habilitados y saldo numérico no disponible. Se reanuda por instrucción expresa de Dirección.

> DEC-001. Identifica equipo y área, coteja GitHub/Forge y preserva los trabajos ajenos. Worktree TRABAJO en codex/ubika-u04-4-integracion. Reutiliza evidencia publicada.
>
> DEC-002. Publica el siguiente punto de control tras verificar SQLite/MySQL y antes de promover. Actualiza registro, memoria y resumen compartido. Adquiere y libera ventana exclusiva. Si Dirección comunica 20 %, prepara relevo, al 10 % detén desarrollo, al 5 % entrega el informe.
>
> DEC-003. GPT-6.2 Sol/alto. Primera acción: corregir únicamente el tipo de la aserción SUM y volver a comprobar el caso y la suite MySQL afectada, sin tocar lógica de negocio. Acreditar pruebas focales, Pint y diff y continuar solo U04.4.


## 16/12/2026 · 06:58 Madrid · Candidata verificada y ventana exclusiva · HILO 2

Administración / TRABAJO. Candidata 0deb388e66c454bbd452272f41f53d2542db8c14, árbol de aplicación y frontend de 30636e4. SQLite general recuperada 1.155/8.758 y foco final 19/308. MySQL 8.4.13 propio 271/2.519 tras comparar estrictamente los totales SUM como cadenas decimales en la prueba existente. Pint del archivo PHP modificado y diff correctos. Node 26/26, Vite 76 módulos. La base conserva íntegros PHP de aplicación, ruta, esquema y flujo de carga TI-AUTOMOTIVE.

El recorrido simulado del terminal real acredita foco y Enter, Code 39, ceros, GS1 con ASCII 29 y FNC1, lecturas consecutivas sin confirmación y un único confirm_step por clic, con cero movimientos en el laboratorio. El perfil de permisos de cámara se simuló y la alternativa manual se verificó en Chrome de escritorio y a 390 px. Las pruebas PDA y MySQL cubren ámbitos, exclusividad y recuperación. Lector, PDA y cámara físicos quedan pendientes para la aceptación operativa. Contrato detail.raw comunicado a HILO 1.

Se adquiere la ventana exclusiva por el orden registrado y autorización directa de Dirección. Avance formal 23/91 hasta producción verificada. Primera acción exacta: cotejar ahora el último Forge y main; promover solo U04.4 por avance rápido y verificar el SHA, salud, rutas, permisos y pilotos antes de liberar la ventana.


## 16/12/2026 · 07:02 Madrid · Cierre técnico productivo U04.4 · HILO 2

Administración / TRABAJO. Perfil GPT-6.2 Sol, alto. GitHub main `6a2eb6bad365d0a8368ddd22c1646732e6017174` publicado por avance rápido desde `ac1b7dc`. Forge 85922078 Deployed. Diagnóstico de solo lectura 15532464 confirmó el mismo SHA en current, 14 rutas PDA, cinco rutas administrativas con autenticación y rol de Administración, y cero dispositivos, PIN y sesiones activos y cero ámbitos habilitados. /up, /login y /terminal-pda HTTP 200. /terminal-pda/api/sesion, /terminal-pda/api/tareas y /gestion/terminal-pda HTTP 401 sin sesión. JavaScript y CSS productivos coinciden por SHA-256 con el build de laboratorio. [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85922078) · [Diagnóstico](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15532464).

**Pruebas.** SQLite general recuperada 1.155 pruebas y 8.758 aserciones. SQLite focal en el cierre 19/308. MySQL 8.4.13 271/2.519. Node 26/26, Vite 76 módulos, Pint y diff correctos. La normalización de SUM se limita a la prueba existente y compara los cuatro resultados exactos con ambos controladores. Compatibilidad con carga por unidades TI-AUTOMOTIVE comprobada en regresión y mediante identidad del árbol PHP de aplicación, rutas y esquema con ac1b7dc. Se mantiene la confirmación explícita de U04.3. El contrato de escaneo emite `pda:scan` con `detail.raw` crudo. La validación de negocio corresponde a U04.5.

**Aceptación técnica.** Chrome escritorio y 390 px, teclado simulado, foco, Enter, ceros, Code 39 y matrícula, GS1 con ASCII 29 y simulación FNC1, rechazo de checksum, lecturas consecutivas sin doble confirmación y un único confirm_step por clic, con cero movimientos de inventario en laboratorio. Alternativa manual verificada en Chrome. Lector, PDA y cámara físicos pendientes para aceptación operativa. Permisos y cámara emulados en Node. Los pilotos continúan desactivados. El maestro registra 24/91 (26,37 %), U04 4/6.

**DEC-001/002/003.** Rama codex/ubika-u04-4-integracion sobre ac1b7dc. Checkout principal TRABAJO 39d4212 con seis cambios versionados y demás pendientes ajenos preservados. Worktree de integración limpio en la rama publicada. CASA sin verificación local. Servidor de laboratorio y contenedor MySQL propios detenidos. Evidencias locales de ejecución en el worktree, informes publicados y resultados reproducibles. Ventana liberada tras comprobar producción. Saldo numérico no disponible.

Primera acción CASA o TRABAJO con autorización para el siguiente bloque. Hacer fetch, cotejar `6a2eb6bad365d0a8368ddd22c1646732e6017174` y Forge 85922078 y leer el contrato de `pda:scan` antes de reconciliar el terminal con la candidata U04.5. La campaña física de U04.4 se acredita aparte en un terminal compatible.

> DEC-001. Identifica equipo y área, conserva cambios ajenos, coteja GitHub y Forge. Lee este cierre de U04.4 y su contrato antes de incorporar la candidata U04.5 si Dirección la autoriza.
>
> DEC-002. Publica el punto inicial y tras cada avance significativo, a ser posible en diez minutos efectivos y antes de suites y publicación. Registra pruebas, pendientes y primera acción en informe, sesión, memoria y resumen compartido. Reserva margen para el relevo y registra la próxima ventana exclusiva antes de integrar.
>
> DEC-003. Este cierre se ejecutó con GPT-6.2 Sol/alto. Conserva candidato U04.5 ajeno y utiliza el perfil autorizado al retomarlo. Primera acción exacta: cotejar el contrato de `pda:scan`, `detail.raw` y la confirmación explícita en main `6a2eb6b`.
