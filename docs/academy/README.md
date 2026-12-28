# Mantenimiento de Academia MAXIMO

Las guías están en `resources/academy/administracion.php` y `resources/academy/almacen.php`. El índice está disponible en `/academia` para cuentas internas activas. La ayuda del terminal usa su propia sesión de dispositivo y operario.

1. Abre la pantalla en el laboratorio ficticio con el rol de la guía. Anota los nombres actuales de los controles, el estado que confirma el resultado y cómo actuar si hay una diferencia.
2. Crea o edita una entrada con un identificador fijo y único. Mantén el enlace al cambiar el título. Incluye título, objetivo breve, requisitos, pasos, resultado, errores y alias de búsqueda. Usa una ruta GET con nombre y sin parámetros. Declara en `access` el nivel de rol de esa pantalla y revisa cualquier condición operativa adicional.
3. Aumenta `version` cuando cambie el procedimiento. El valor inicial es `1.0`. La sección del archivo indica el departamento responsable. Si cambia un acceso contextual, actualiza el mapa de `AcademyCatalog::context()`.
4. Obtén las capturas con datos y perfiles ficticios. Guarda un PNG o WebP legible en `resources/academy/images`. En `images.php`, vincula el fichero con el identificador de la guía, escribe un texto alternativo y explica qué mirar en el pie. Las imágenes se sirven con el permiso de la guía.
5. Comprueba el acceso desde Hoy y desde la pantalla, la búsqueda por nombre y alias y la legibilidad a 320, 390, 768 y 1440 px. Ejecuta las pruebas de `AcademyTest` y `PdaIdentityTest`. Revalida el destino y los permisos cada vez que cambies un enlace.

Las preguntas frecuentes, incidencias habituales y el glosario están en `resources/academy/reference.php`. Usa explicaciones que apliquen a todas las cuentas internas. Las instrucciones propias de Administración van en sus guías.
