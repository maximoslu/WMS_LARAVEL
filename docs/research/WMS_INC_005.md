# INC-005 · Rediseño integral de entradas

30/12/2026 12:02 Madrid · Servidor_MONGE · Dirección, Administración y Almacén · P2.

DEC-001. GitHub main `3b90ebea2bd6cb7301f438ad74a0fffe9d4f0b05`, Forge 87086806 en la misma revisión. Laboratorio 18102 en la base. Clon principal limpio en 721ffe52 y worktree de integración `WORKTREES/inc-005`. El identificador se encuentra libre en el tablero y GitHub. Se preserva el trabajo móvil paralelo y el estado de Minecraft.

DEC-002. Punto inicial en `codex/inc-005`. Se trabajará con datos ficticios en 18102 y pruebas aisladas. La entrega conserva la confirmación de stock y los contratos de capacidad, transporte y notificaciones. Primera acción: fijar los contratos de borrador, captura, propuesta IA y reparto, y capturar la línea base visual. No hay cambios funcionales publicados todavía.

## Borrador, destino y línea base · 30/12/2026 12:16:19 +01:00 Madrid

Primer corte de backend en codex/inc-005. La cabecera con fecha documental independiente crea y recupera un borrador vacío. El paso de confirmación conserva el control de stock; la nave de SIN UBICAR forma parte de la identidad de partida. Se diferencian recuento observado y acreditación de palés completos. La prueba SQLite del borrador pasó 4 casos y 48 aserciones. Antes del rediseño, el formulario a 390 px medía 2.592 px y mantenía 21 campos visibles. Las seis capturas y la auditoría con 692 unidades ficticias están en LOGS/INC-005. MySQL privado 33505 preparado.

DEC-001. Cotejar main y Forge y coordinar únicamente desde los árboles aislados; hay trabajos WMS simultáneos. DEC-002. Continuar integrando los checkpoints UI, documentación e IA y repetir los flujos en 18102. El laboratorio permanente se usa para la aceptación de INC-005 desde la primera candidata hasta la conciliación; usar otro recinto para validaciones paralelas. El corte actual sólo se publica en la rama de desarrollo.

## Candidata antes de pruebas de cierre · 30/12/2026 12:34:08 +01:00 Madrid

Corte de base origin/main 18146d9c tras integrar INC-004.2. Candidata funcional 6bf42980 en codex/inc-005. Formulario de tres pasos, captura privada temporal y propuesta IA revisada en el editor común. Se validó en 18102 la captura de dos fotos en PDF privado, el reparto físico 27 + 10 y el recuento final de 729 unidades ficticias. Chromium a los seis anchos con un borrador de ocho líneas; en móvil, 2.592 px antes y 587 px en la cabecera nueva. JavaScript 76/76 y Vite 110 módulos en el corte integrado. Las dos carreras MySQL constataron bloqueo de fila y una sola contabilización o copia según el flujo. La primera pasada MySQL detectó tres expectativas de la antigua edición inline; se corrigieron las acciones y pasó el foco SQLite 3/29. Las pruebas de IA son simuladas y usan albaranes sintéticos.

DEC-001. Cotejar 18102, main y Forge. DEC-002. Continuar con la repetición de MySQL, la suite Laravel y el cotejo de las pantallas finales. Si ambos cortes pasan, avanzar main desde 18146d9c y verificar la activación del SHA con Forge. 18102 queda reservado para los ensayos de INC-005. Expediente y evidencias en DOCUMENTATION/INC-005.md y LOGS/INC-005 de Servidor_MONGE.

## Puesta en producción · 30/12/2026 13:05 Madrid

**INC-005 P2 desplegada y verificada.** La revisión `d70dd14bb86433e0687be1fcf84646e1a66a5f34` avanzó `main` desde `18146d9c`. Forge `87098271` aplicó las dos migraciones aditivas, activó la revisión y reinició el trabajador `database/default`. Salud y login respondieron HTTP 200. Las pantallas productivas de alta y recuperación de borradores se comprobaron en lectura autenticada. La captura pública solicita sesión para enviar documentos. [GitHub](https://github.com/maximoslu/WMS_LARAVEL/commit/d70dd14bb86433e0687be1fcf84646e1a66a5f34) · [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/87098271).

Recepción y documentación permite guardar y retomar un borrador sin líneas con dos fechas independientes. El QR revocable de diez minutos vincula la carga a ese borrador y exige la misma cuenta. Las fotografías del mismo albarán pueden agruparse en PDF privado. Mercancía y ubicación reutiliza el editor para la introducción manual y las propuestas IA solicitadas expresamente. Distingue cantidades documentales, cálculos, recuento físico y datos pendientes. Revisión y confirmación reúne transporte, incidencias y notas. La aplicación de stock y las comunicaciones se producen en la confirmación según sus reglas existentes.

Laravel pasó 1.594 casos de 1.595 y 20.522 aserciones. MySQL pasó 229 casos y 1.886 aserciones, más dos carreras que verificaron una sola aplicación de stock y una sola copia privada de documento. JavaScript 76/76, Vite 110 módulos, Pint y diff conformes. Chromium completó los seis anchos especificados y un borrador de ocho líneas. La revisión final recuperó la lectura del vehículo y modo de transporte en el detalle de TI Automotive. La IA se probó con respuestas simuladas y documentos sintéticos. La captura móvil se ejercitó en dos contextos Chromium y queda por homologar en un dispositivo físico.

18102 quedó sincronizado al mismo SHA. La entrada ficticia del ensayo separó 27 unidades SIN UBICAR y 10 en destino físico. El total pasó de 692 a 729 unidades, con cero trabajos pendientes o fallidos y 17 correos capturados. Los informes, documentos sintéticos y capturas se conservan en `LOGS/INC-005` de Servidor_MONGE.
