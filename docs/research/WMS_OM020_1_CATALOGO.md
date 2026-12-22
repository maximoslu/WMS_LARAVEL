# OM-020.1 · Diseñador MAXIMO y catálogo de ubicaciones

22/12/2026 · Administración / TRABAJO. Base operativa `17413a40aa2b560d51c1da49d0e4802de99f9a5f`, [Forge 86380612](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86380612). Worktree independiente. El último punto U00 acreditó 131 migraciones, 128 tablas y 929 ficheros. Se volvió a comprobar la identidad de la copia cifrada por tamaño, SHA-256 y descifrado autenticado en privado. Esta entrega no añade migraciones ni ejecuta cambios de nomenclatura en datos reales. [Acuerdos de Dirección](https://github.com/maximoslu/WMS_LARAVEL/issues/2) · [Acta de recuperación U00](https://github.com/maximoslu/WMS_LARAVEL/blob/caba5be515ca80149afc9f97cdb4525b7b82bc9e/docs/research/WMS_OM020_IMPLANTACION.md)

## Aplicación del estándar por nave

1. Abra el borrador de una nave, conserve sus medidas acreditadas y confirme su prefijo MAXIMO en la ficha **Nave**. Los planos antiguos conservan su nomenclatura al abrirlos. Seleccione **MAXIMO** para preparar la reorganización de esa nave.
2. Dibuje calles de suelo, calles de estanterías y pasillos como elementos diferenciados. Use **Almacenamiento en suelo** o **Ubicación individual** para zonas registrables en catálogo. Una calle o un pasillo describe circulación y agrupación. Las paredes forman parte de la geometría.
3. La estantería `N23E1` genera posiciones como `N23E1R1H1`. Otro ejemplo es `N19E2R3H5`. El sufijo `D2` sólo aparece cuando el modelo tiene profundidad múltiple. Las calles usan `N23C1` y las paredes `N23P1`. Puede personalizar el nombre y código de un elemento o de cada posición. Los grupos se numeran en el borrador sin recalcular códigos ya asignados.
4. Seleccione una o varias figuras con Mayús o Ctrl. Use **Eliminar del plano** o Supr, **Duplicar** y **Deshacer**. El inspector y el frontal muestran las posiciones de cada estantería. La vista 3D etiqueta la planta, dibuja los niveles y diferencia las zonas de suelo.
5. Si un cambio en el modelo deja un vínculo huérfano, **Vínculos por resolver** identifica la estantería y marca su contorno. Use **Localizar**, **Trasladar vínculo** a una posición vacante o **Quitar vínculo** del borrador. Una ubicación ocupada o reservada del plano vigente debe permanecer vinculada al publicar. Para vincular varias posiciones nuevas, introduzca una pareja `código existente;código del plano` por línea.
6. Abra **Reorganizar códigos** y marque las equivalencias de nombre y código que haya contrastado. **Revisar publicación** muestra el antes y el después, las altas, la geometría, los conflictos y las ubicaciones ocupadas. La actualización del catálogo existente exige una confirmación específica. Los códigos de destino deben estar libres dentro de la nave. Tras publicar una equivalencia real, sustituya la etiqueta de ese hueco y coteje el plano con el catálogo antes de usarlo.

Administración y Almacén aplicarán este procedimiento a las cuatro naves, con su levantamiento real y sus equivalencias confirmadas por separado. El despliegue del software no cambia sus planos, etiquetas, ubicaciones ni inventario. La preparación manual de las naves conserva la prioridad sobre PDA.

## Controles

La publicación actualiza el plano y el catálogo en la misma transacción. Vuelve a verificar la revisión, el ámbito, las duplicidades, la ocupación afectada y el token de equivalencias. Utiliza el ID de la ubicación para editarla. La revisión publicada conserva el historial antes y después con el autor de la publicación. El catálogo y el editor del visor remiten al Diseñador para la gestión de las ubicaciones vinculadas a un plano operativo publicado con esta versión. Los escenarios independientes del visor siguen disponibles.

En Chrome, una Nave 23 ficticia tenía el vínculo `LEGADO-09` a una posición retirada de una estantería. Se trasladó a `N23E1R3H5`. La revisión permitió confirmar también `LEGADO-07 → N23E1R1H1`. La publicación creó **29 ubicaciones y actualizó 2**. La partida conservó su ubicación ID 1 y **80 unidades**. Las dos equivalencias conservaron los ID 1 y 2 y el libro de movimientos permaneció vacío. También se ensayaron selección múltiple, duplicación, Supr y deshacer.

[Vínculo huérfano](evidencias/om0201/01-vinculo-huerfano.jpg) · [Equivalencias](evidencias/om0201/02-equivalencias.jpg) · [Confirmación](evidencias/om0201/03-revision-publicacion.jpg) · [Vista 3D](evidencias/om0201/04-vista-3d.jpg)

- Laravel completo en SQLite, **1.416 pruebas aprobadas, 14.677 aserciones** y una omisión heredada.
- MySQL 8.4.13 aislado, **150 pruebas, 1.072 aserciones** de diseñador, visor, ubicaciones, reubicación y permisos.
- JavaScript **55/55**, Vite **95 módulos**, Pint y diff conformes. PHP local **8.4.29**. No hay cambios en `.env`, credenciales o dependencias.

Avance formal previo de **29/79 vigentes** y **29/91 históricos**. Sigue pendiente la aceptación de cada nave.
