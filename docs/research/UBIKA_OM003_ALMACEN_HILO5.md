# OM-003 · Almacén visual y controles operativos · Hilo 5

18/12/2026, 18:12 Madrid · Administración · TRABAJO. Rama `codex/ubika-om003-almacen-hilo5` sobre `2fe438ebcafa8f35ef231a37a6d79dc56bc41a85`. El acta posterior a `2a39e17` añade maestro, sesión, memoria y expediente. Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`, origin `maximoslu/WMS_LARAVEL`. Principal local `39d4212` con seis cambios versionados y 3.865 archivos ajenos sin seguimiento. OM-002 Hilo 5 limpio y sincronizado en `583894c`. CASA es inaccesible en esta sesión. Main GitHub `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. Forge `86145444` según el cotejo de Hilo Maestro al cierre de OM-002. Se mantiene la restricción Chrome Administración / Trabajo y el trabajo local por HTTP y JavaScript. [Orden OM-003](https://github.com/maximoslu/WMS_LARAVEL/blob/9f2d03e7d4169dbd9a8a19c205b43e24c0b4376a/docs/research/ORDEN_DIRECCION_OM003.md) · [Guion OM-002](UBIKA_OM002_OPERATIVA_HILO5.md)

## Punto de control inicial

Laboratorio MySQL 8.4 independiente en loopback 33765 y esquema `wms_om003_hilo5_test`. Los puertos 19465 y 5215 estaban libres. Al recorrer el código del plano se revisa el cambio de nave con respuesta demorada y con una medición a medias. La corrección y las pruebas propias quedan pendientes de reproducir el resultado. Este primer punto publica solo el expediente.

**Continuación.** DEC-001, coteja equipo, Git común, remoto, pendientes, GitHub y Forge con el perfil autorizado, y recupera solo esta rama en un worktree limpio. DEC-002, tras cada avance significativo y antes de pruebas prolongadas, actualiza este expediente propio con fecha, SHA, archivos, pruebas, limitaciones y próxima acción, y publica un punto seguro. Continuar con el reensayo del cambio de nave y documentar las comprobaciones físicas aplicables. Dirección conserva la autorización del piloto y Hilo Maestro la integración.

## Reproducción del defecto y control añadido al piloto

A las 18:16 de Madrid, Node ejecutó el módulo real del plano con un DOM de prueba, un lienzo simulado y respuestas asíncronas controladas de dos naves ficticias. En la base, los dos casos fallaron. Al seleccionar Sur, la espera conservó el plano y el editor de Norte. Tras pulsar Medir y escoger un primer hueco de Norte, el primer hueco de Sur completó la medición y se mostraron **5 m en planta** entre naves. Son coordenadas sintéticas de la prueba.

El cambio local invalida fichas y comparaciones pendientes y retira plano, resumen, selección, editor y medición al cambiar de nave. Si falla la carga, muestra el error y deja la vista vacía. Tras cargar Sur, dos huecos separados por 2 m mantienen la medición ortogonal dentro de Sur. Los dos casos dirigidos pasan. El código y la prueba se conservan locales mientras terminan el foco de Laravel, JavaScript y la compilación.

### Prueba de parada que amplía el guion OM-002

| Control | Material y responsable | Criterio observable |
| --- | --- | --- |
| Cambio de nave con respuesta demorada o fallida | Sistemas prepara el ensayo con una cuenta ficticia con acceso a ambas naves. Jefatura observa el selector, código de hueco y ficha de stock. | Al seleccionar Sur desaparecen el plano, la ficha y los controles de Norte. Ante fallo, queda un mensaje de error y ningún dato del plano anterior. Si aparece una ficha o geometría de otra nave, detener el tramo y registrar usuario de ensayo, hora, nave seleccionada y código mostrado. |
| Medición interrumpida entre naves | Operario inicia Medir en una nave de ensayo. Cambia a la otra antes de escoger el segundo hueco. Instalaciones aporta la referencia si luego se quiere medir físicamente. | El segundo hueco no completa la medida anterior. Una medición nueva usa dos huecos de la nave cargada. La distancia de pantalla sigue siendo ortogonal en planta; una ruta requiere observación y autorización de Almacén. |
| Entrega de turno con etiqueta o acuse pendiente | Operario, Jefatura y Sistemas usan lector, impresora, soporte de etiqueta y dos terminales del ámbito autorizado. Reutilizar los pasos 2 a 6 y el acta de OM-002. | Detener una lectura ajena, una etiqueta no verificable, un acuse incierto o un desequilibrio de saldo. El relevo identifica UUID, ubicación, lote o matrícula, documento, saldo previo y responsable. Conciliar antes de repetir una acción física. |

Los lectores, impresoras, etiquetas, dimensiones y rutas reales siguen pendientes de ensayo. La aceptación y la activación requieren decisiones separadas de Dirección. [Guion OM-002](UBIKA_OM002_OPERATIVA_HILO5.md#guion-de-campo--u154)

## Cierre de laboratorio

| Control | Resultado |
| --- | --- |
| Regresión de cambio de nave | Los dos casos fallaron al ejecutar el JavaScript de `2fe438e`. La prueba controla tanto la respuesta de error como el cambio completado. Con el cambio local, el plano queda vacío durante la carga y tras el error, y la única distancia mostrada es la calculada entre huecos de la nave cargada. |
| Node | 46 pruebas, cero fallos, cero omisiones. Incluye la regresión del plano y los componentes de lectura, cámara simulada y recuperación de PDA. |
| Laravel con SQLite en memoria | 61 casos, 893 aserciones, cero fallos. |
| Mismo foco con MySQL 8.4.13 propio | 61 casos, 893 aserciones, cero fallos en `wms_om003_hilo5_test`, iniciado sin tablas. |
| Vite y diff | Vite compiló 89 módulos del delta final. Diff conforme. Se acreditó igualdad del código PHP, rutas, esquema, CSS fuente y locks frente a la base. |

El foco HTTP cubre permisos y referencias del buscador, selección de ubicación y ficha del almacén visual, PDA por dispositivo y cliente, recuperación de acuses, emisión y consulta de matrículas, generación de etiquetas y capacidad. Las pruebas usan datos ficticios. El cambio de nave se ejecutó en el módulo JavaScript real con un DOM de prueba. No se realizó una nueva sesión de Chrome ni un recorrido con hardware físico.

```powershell
$pruebas = @(
    'tests/Feature/GlobalSearchTest.php'
    'tests/Feature/MerchandiseLabelTest.php'
    'tests/Feature/LogisticUnitsTest.php'
    'tests/Feature/PdaIdentityTest.php'
    'tests/Feature/PdaTerminalTest.php'
    'tests/Feature/WarehouseVisualTest.php'
    'tests/Feature/CapacityPlanningTest.php'
)
npm run build
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
node --test tests/Unit/js/*.test.js
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
php vendor/bin/phpunit @pruebas --display-skipped
```

**Archivos del delta.** [Control del plano](../../resources/js/warehouse-visual/index.js), [regresión JavaScript](../../tests/Unit/js/warehouse-visual.test.js) y este expediente. Las pruebas arrancaron con variables de ensayo, sin `.env` real. El laboratorio MySQL dedicado queda detenido y los artefactos ignorados permanecen en TRABAJO. Laravel se ejercitó a través de su kernel HTTP de pruebas. Los puertos 19465 y 5215 no se usaron. El principal conserva sus cambios ajenos.

**Relevo.** DEC-001, recuperar desde CASA la rama publicada en un worktree limpio después de cotejar equipo, Git, pendientes, GitHub y Forge. El acceso a CASA no se pudo verificar desde TRABAJO. DEC-002, tras cada avance significativo y antes de pruebas prolongadas, publicar el punto de control con SHA, pruebas, límites y próxima acción en el expediente del responsable. Hilo Maestro integra el delta en su candidata, ejecuta la suite conjunta y coteja el cambio con la ventana de Chrome autorizada si está disponible. Antes del piloto, Almacén y Sistemas deben ensayar el corte de conexión con equipos y etiquetas del ámbito, documentar medidas con Instalaciones y obtener la decisión de Dirección. Forge sigue referenciado en `997556d`, despliegue `86145444`, según lectura de Hilo Maestro.
