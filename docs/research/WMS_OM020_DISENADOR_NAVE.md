# OM-020 · Diseñador gráfico de nave

Administración / TRABAJO. Base cotejada `97ae07fbfb37742b8c43af12736a4bcf55cc708d` y Forge `86347828` Desplegado. Worktree aislado `codex/ubika-om020`. Principal `39d4212a` y pendientes ajenos conservados. CASA pendiente de cotejar desde ese equipo. OM-019 sigue en su rama. U00 sobre el esquema productivo de 131 migraciones pendiente de acreditar.

## Punto de control inicial

Se reutilizan Almacén Visual, sus permisos, el almacenamiento de revisiones, la ocupación y el visor 3D. El editor guarda borradores versionados. La publicación previsualiza conflictos y vincula o crea ubicaciones con confirmación expresa. Las medidas de las cuatro naves se introducirán tras su validación por Administración y Almacén.

Siguiente acción DEC-001 y DEC-002 desde TRABAJO. Cotejar esta rama y completar el contrato de borrador y publicación, el editor y la aceptación en laboratorio conforme a DEC-003. Sin integración en main, despliegue, activación PDA ni automatizaciones.

## Punto de control de implementación · 14:22 Madrid

Se incorporaron el lienzo, la biblioteca, la proyección 3D, los fondos privados y el circuito de revisión y publicación. La revisión inicial de SQLite confirma el caso de 45 posiciones, una vinculación ocupada, 44 altas y el bloqueo de la desvinculación ocupada. Se ensayó la generación de 1.000 posiciones sin tocar inventario. JavaScript 53 casos y Vite 94 módulos en el primer build. El recorrido Chrome guardó 15 calles, tres racks y un PDF de laboratorio. Pendientes el repaso del fondo calibrado, las capturas finales y las regresiones definitivas. Sin migraciones nuevas.

Reanudar con DEC-001/002/003 sobre esta rama. Usar sólo el laboratorio, cotejar el último punto en GitHub y completar las pruebas y el procedimiento físico. U00 y cualquier promoción permanecen pendientes.

## Guía para Administración y Almacén

1. En **Nave → Diseñador de nave**, abre la ficha de una nave existente o usa **Guardar y diseñar nave** al darla de alta. Introduce anchura, longitud, altura útil, orientación y acceso, y aplica las dimensiones. La planta inicial es rectangular y la superficie se calcula automáticamente.
2. Si dispones de un plano, carga un PNG, JPEG, WebP o PDF de hasta 10 MB. En **Calibrar entre dos puntos**, señala dos referencias del fondo e introduce su distancia medida. Ajusta la transparencia, bloquea el fondo y guárdalo. El PDF usa la primera página y el visor PDF de Chrome. Para otra página, prepara sólo esa hoja como imagen o PDF de una página.
3. Genera las calles en la orientación y sentido deseados. Si vas a añadir estanterías a sus laterales, define antes el modelo de rack. Distingue módulos horizontales, alturas de nivel y posiciones en profundidad. Introduce sólo capacidades y cargas conocidas. La capacidad del plano es informativa. Los perfiles físicos de capacidad siguen su procedimiento de acreditación.
4. Arrastra los elementos desde la biblioteca o selecciona dónde insertarlos. El inspector admite medidas exactas. Usa Mayús o Ctrl para añadir a la selección y las acciones de alineación, separación, duplicado y giro. Revisa el frontal del rack y comprueba niveles y ocupación en 3D. El historial permite abrir un borrador anterior y guardarlo como una revisión nueva.
5. Abre **Revisar publicación**. Coteja altas, vínculos, cambios gráficos, desvinculaciones y ubicaciones ocupadas. Vincula cada código existente con el identificador de su catálogo. Resuelve conflictos, revisa los avisos de circulación y confirma la publicación. Imprime la etiqueta Code 39 desde la ubicación vinculada. Mover el dibujo tiene efecto gráfico. Los movimientos de mercancía siguen en **Stock → Reubicar**.

## Evidencia de aceptación en laboratorio

| Criterio | Resultado acreditado |
| --- | --- |
| 1–2. Planta y calles | Nave ficticia de 15 × 60 m, 900 m² y 15 calles generadas, numeradas y visibles en Chrome. |
| 3–4. Rack y posiciones | 3 módulos × 5 niveles × 1 profundidad. Tres instancias del modelo generan 45 posiciones. Frontal de 15 posiciones con sus códigos. |
| 5. Edición | Chrome arrastró un rack de Y=38 a Y=40 m, giró, deshizo, ajustó la longitud a 1,5 m por el inspector y llevó el tamaño a 3,5 × 1,75 m con el tirador. Se ejercitó la alineación, cubierta numéricamente en JS junto con la separación uniforme. |
| 6–7. Persistencia y 3D | Borrador recuperado tras recargar, con el plano publicado v1. El foco HTTP comprueba la proyección y el vínculo al identificador real. Ambas vistas leen el mismo diseño. |
| 8. Fondo | PDF ficticio cargado y calibrado en Chrome a partir de dos puntos y una distancia de 2 m. Carga y recuperación exacta de imagen y parámetros comprobadas por HTTP. |
| 9–11. Catálogo y publicación | Detectado el código existente como conflicto. Después de vincularlo, la revisión mostró 44 altas, un vínculo y cero conflictos. Chrome exigió confirmación y creó 44 registros. La suite rechaza retirar del plano una ubicación ocupada, versiones obsoletas, falta de confirmación, duplicados y solapamientos. |
| 12–13. Stock | Chrome y SQLite conservaron la ubicación ID 1 y las 80 unidades ficticias. Después de publicar había 45 ubicaciones y una partida, con cero reservas, movimientos, matrículas y series. La prueba compara filas completas de `stock_pallets`, `stock_reservations`, `inventory_movements`, `logistic_units` y `stock_serials`. |
| 14. Permisos | Administración configura en su ámbito autorizado. Superadmin puede configurar naves compartidas. Almacén usa el visor publicado y las etiquetas de su ámbito. El portal carece de acceso. Los ficheros privados y borradores quedan sujetos al permiso de configuración de la nave. |
| 15. Volumen | La prueba HTTP revisó 1.000 posiciones y 10 racks en un plano. En seis medidas locales, validar y proyectar los 1.010 elementos tardó 1,24–1,44 s con PHP 8.4.29. La medida excluye SQL y el navegador. El máximo de aplicación es 2.500 elementos más posiciones contados conjuntamente. La prueba de campo y una medición de fluidez en equipos de Almacén siguen pendientes. |

[Editor 2D y frontal](evidencias/om020/01-editor-2d.jpg) · [Vista 3D](evidencias/om020/02-editor-3d.jpg) · [Revisión de publicación](evidencias/om020/03-publicacion.jpg) · [Fondo PDF calibrado](evidencias/om020/04-fondo-calibracion.jpg)

### Pruebas y revisión

- Suite Laravel SQLite, `Unit` y `Feature` completas en cuatro lotes: **1.414 pruebas aprobadas, 14.642 aserciones** y una omisión preexistente del recorrido integral U04. En una segunda ejecución el fixture heredado del cuadro de mando asignó el mismo código aleatorio `WH-##` a dos naves del mismo cliente. El lote completo pasó al repetirlo. La fábrica heredada no se modificó.
- Foco SQLite de diseñador, visor, roles y navegación: **44 pruebas, 525 aserciones**. MySQL 8.4.13 aislado, diseñador, visor y regresión de reubicación: **29 pruebas, 340 aserciones**.
- JavaScript **53/53**, Vite **94 módulos**, Pint y `git diff --check` conformes. Pruebas y capturas usan bases sintéticas y recursos exclusivos de TRABAJO.

### Persistencia y protección

Sin migraciones ni cambios de dependencias. Se reutilizan las revisiones del visor publicadas y se reserva una serie separada para el diseñador. Se guarda la geometría en milímetros. El fondo se guarda en el disco privado. La publicación revisa el catálogo y la ocupación de nuevo dentro de una transacción, verifica que la revisión siga vigente y conserva los identificadores vinculados. Las ubicaciones desvinculadas sin stock permanecen en el catálogo. Las colisiones físicas incompatibles se bloquean. Los avisos de circulación requieren comprobación de Almacén y revisión de seguridad industrial.

## Conciliación manual de las cuatro naves

Repite el procedimiento por nave. Administración y Almacén acuerdan el plano, la fecha del corte, la persona que cuenta y la segunda persona que verifica diferencias. Las cuatro naves reales quedan pendientes de medición, inventario y aprobación.

1. **Preparar.** Recuperar el catálogo WMS en su ámbito autorizado, con ID, código, nave y calle. Obtener el saldo y reservas al corte acordado. Mantener el manifiesto detallado en el recinto privado. Registrar hora y último movimiento. Pausar o documentar los movimientos físicos que crucen el corte.
2. **Medir y vincular.** Anotar perímetro, altura útil, accesos, pasillos, obstáculos y medidas de cada modelo de rack. Separar huecos utilizables, bloqueados, inactivos y cuarentena. Dibujar un borrador y vincular por identificador. Resolver etiquetas faltantes, duplicadas y posiciones compartidas con Administración antes de proponer altas.
3. **Contar y comparar.** Por ubicación, registrar cliente, artículo, partida/lote, matrícula, unidades físicas, palés y series cuando procedan. Contrastar el físico con `stock_pallets`, reservas/documentos activos y la condición de bloqueo o cuarentena. Tomar las reservas del WMS y cotejarlas con el pedido o la preparación. Identificar también mercancía sin ubicación y ubicaciones con saldo sin mercancía física.
4. **Resolver diferencias.** Hacer un segundo recuento y comprobar albaranes y movimientos desde el corte. Si procede una escritura, Almacén y Administración aprueban la reubicación o regularización por los circuitos existentes y conservan el justificante. El plano sólo sirve de representación. Basta registrar fuera del recinto los totales y el número de diferencias explicadas o pendientes.
5. **Aceptar.** Exigir cero diferencias inexplicadas, vínculos y dimensiones validados y comprobación física de pasos y etiquetas. Administración y Almacén firman el acta de cada nave antes de publicar su plano. Registrar versión, hora y responsable de publicación. Mantener PDA avanzada y picking guiado sin activar.

## Relevo

Los cierres formales del maestro permanecen en **29/79 vigentes** y **29/91 históricos**. OM-020 amplía la evidencia de Almacén Visual en laboratorio. Administración debe acreditar y autorizar U00 sobre las 131 migraciones y conceder una autorización específica de promoción OM-020. Almacén debe aportar mediciones y validar el inventario de cada nave. No se toca la candidata OM-019. Desde CASA, aplicar DEC-001 para identificar carpeta, Git y pendientes antes de cotejar esta rama y DEC-002 para conservar este expediente y las evidencias. No repetir pruebas de desarrollo si se conserva el árbol funcional.
