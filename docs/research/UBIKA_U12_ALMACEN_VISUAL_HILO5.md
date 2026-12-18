# U12 · Almacén visual · Hilo 5

## 18/12/2026 06:12 Madrid · Punto inicial

Administración / TRABAJO. Worktree aislado con origen C:/DEV/WMS_LARAVEL_PORTATIL/.git. Rama codex/ubika-u12-almacen-visual-hilo5 desde 91c69555ae579383c8bed78e35fabb125dfacd74, segundo corte de Hilo 3 cotejado con GitHub. U07 publicado en 5b9fe0f y conservado. Principal TRABAJO 39d4212 con seis cambios versionados y demás pendientes ajenos. CASA sin cotejo. Main remoto 5f85a0a. Último Forge acreditado 85939083. Consulta de este hilo redirigida a autenticación. Sin ventana ni despliegue.

U12.1–U12.6 leídas en el maestro. Esta primera versión parte de un plano métrico versionado y un modelo de lectura sobre ubicaciones, capacidad, partidas y matrículas del WMS. Primer bloque, ocupación y plano 2D; después vista 3D y actividad comprobada. Las naves sin medidas se muestran sin plano hasta su configuración. La prueba física U07 queda pendiente. Cambio inicial exclusivamente documental. Pruebas de aplicación pendientes.

> DEC-001. Identifica CASA por D:\dev\WMS_LARAVEL y TRABAJO por C:\DEV\WMS_LARAVEL_PORTATIL. Si el checkout es aislado, comprueba el origen. Lee AGENTS.md, memoria, SESSION_LOG.md, el maestro y el relevo. Conserva pendientes ajenos, coteja GitHub y Forge, y verifica el entorno aislado.
>
> DEC-002. Preserva capacidad de guardar y relevar. Actualiza el informe, el log, memoria y resumen compartido tras avances, y publica controles seguros antes de pruebas largas. Si te interrumpes, guarda el estado y deja SHA, pruebas, pendientes y primera acción verificable. Sin integración ni despliegue.
>
> Primera acción. Sobre esta base, implementar geometría versionada y lectura por nave de stock y capacidades existentes. Probar primero permisos, aislamiento y ocupación.

## 18/12/2026 06:30 Madrid · Primera versión funcional

Administración / TRABAJO. Plano 2D con zoom, ficha y filtros. Proyección 3D con giro y cotas sobre la misma geometría. Modelo de lectura de stock, reservas y cuarentena. Editor métrico con validación de huecos y revisiones independientes por escenario. Histórico con período, métrica y última ubicación de tarea respaldada por movimiento. Nave de ejemplo aislada mediante seeder protegido. Sin modificaciones de stock desde el módulo. SQLite focal 5 pruebas y 74 aserciones tras corregir una matrícula incompleta en el fixture. Vite inicial 85 módulos. Laboratorio MySQL y captura Chrome en curso. Código y control registrados en la rama U12. Ficheros principales: WarehouseVisualController, WarehouseVisual, warehouse-visual en Blade y Vite, migración warehouse_plan_revisions y WarehouseVisualTest.

> DEC-001. Coteja esta rama con la base del Hilo 3 y el último relevo, identifica el equipo por la carpeta de origen y preserva los pendientes. Valida GitHub, Forge y el aislamiento de las bases.
>
> DEC-002. Tras cada avance deja SHA, pruebas, alcance y primera acción en este informe y en los registros de continuidad. No repitas U07. No integres ni despliegues.
>
> Siguiente acción. Termina MySQL focal, repite el build, valida el caso A-03-01 en navegador y abre Stock con la misma ubicación. Después contrasta las seis subtareas, publica capturas y comunica el SHA final al Hilo 3.

## 18/12/2026 06:40 Madrid · Validación de laboratorio

| Tarea | Acreditado | Pendiente |
| --- | --- | --- |
| U12.1 | Editor de zonas, calles, estanterías, muelles y huecos enlazados con ubicaciones WMS. Dimensiones, cota, altura y fuente métrica. Versiones consultables, detección de revisiones obsoletas, límites y solapes de huecos. | Levantamiento y revisión de una nave real. El editor utiliza rectángulos ortogonales. |
| U12.2 | Plano 2D con selección, pan, zoom y ficha. Filtros de cliente, SKU, lote, matrícula y ABC. Indicadores de estados y enlace a la misma ubicación en Stock. Permisos en servidor por nave y cliente. | Aceptación por Almacén sobre un plano medido. |
| U12.3 | Vista 3D ortográfica con giro, zoom, capas, niveles y cotas. El mismo modelo alimenta 2D y 3D. Selector de huecos accesible fuera del lienzo. | Revisión en los dispositivos de Almacén. |
| U12.4 | Modos por estado, cliente, ABC y aforo acreditado en unidades. Actividad por número de eventos o valor absoluto del delta, con período y ABC actual. | Validar aforo con acreditación real. Peso, volumen y plazas no se convierten en porcentajes equivalentes. |
| U12.5 | Reproducción de movimientos registrados. Última ubicación respaldada por una confirmación con movimiento durante el período. | Diferentes períodos y naves reales. Se representa evidencia registrada por fecha, sin seguimiento en directo ni reconstrucción de saldo histórico. |
| U12.6 | Escenarios con sus propias revisiones, selector y comparación de naves, distancia ortogonal entre centros. | Calcular recorridos transitables con un plano de pasillos y obstáculos validado. |

El plano muestra ubicación física registrada. «Libre» significa sin stock físico registrado con visibilidad completa. La elegibilidad operativa sigue bajo la acreditación existente. Las naves compartidas con alcance parcial ocultan la ocupación global y distinguen los huecos sin visibilidad total. Seleccionar o modificar geometría no escribe en stock, reservas ni movimientos.

### Correspondencia comprobada en Chrome sobre MySQL aislado

Nave ficticia DEMO-U12. 80 ubicaciones en dos niveles. Estados exclusivos del plano: 26 libres, 18 ocupadas, 17 reservadas, 9 bloqueadas y 10 en cuarentena. Al pulsar A-03-01, la ficha recuperó AT-042, lote AT-DIC-042, matrícula WMS-12000000000000000042, 120 unidades registradas y 36 reservadas. Con 200 de capacidad acreditada muestra 60 %. El enlace abrió Stock con location_id=5. La línea mostró 120 unidades, 36 reservadas y 84 disponibles. El filtro por la matrícula devolvió un hueco. En 3D, A-03-02 mostró cota de 2,2 m y altura de hueco de 1,65 m. El replay mostró A-03-01 → A-06-01 con delta cero. La interfaz guardó un escenario alternativo independiente y comparó Central (80 ubicaciones) con Anexa (0).

- [Plano 2D y ficha](evidencias/u12-hilo5/01-plano-2d.jpg)
- [Vista 3D y nivel superior](evidencias/u12-hilo5/02-nave-3d.jpg)
- [La misma ubicación en Stock](evidencias/u12-hilo5/03-stock-ubicacion.jpg)

### Desarrollo, permisos y alcance

- Entrada interna «Stock → Almacén visual». Consulta disponible con rol Almacén o superior y con ámbito operativo habilitado o privilegio global. Configuración de geometría con los permisos de acreditación de cada nave.
- Vista de estado con prioridad cuarentena, bloqueo, reserva y ocupación. Los filtros atenúan los huecos sin coincidencias y conservan sus estados físicos. El histórico usa la zona horaria del WMS y un período de hasta 31 días. Se avisa al superar 300 eventos de reproducción o 5.000 para el mapa térmico.
- Para reproducir la evidencia, usar una base independiente vacía wms_u12_demo o wms_u12_demo.sqlite, APP_ENV local/testing, y contraseña temporal en WMS_U12_DEMO_PASSWORD. Después de migrar, ejecutar el seeder WarehouseVisualDemoSeeder y entrar como visual-demo@example.test. El seeder comprueba el nombre de la base y que no existan usuarios ni naves.
- Laravel completo sobre la candidata funcional, 1.270 casos, 11.340 aserciones y una omisión prevista del contrato simulado de picking al estar instalada la tabla real. Cambios finales de U12 revalidados en SQLite y MySQL aislado con 6 pruebas y 80 aserciones por motor. Vite 85 módulos, Pint y diff conformes. La primera matrícula del fixture requería composición completa. Se corrigió el fixture y ambos focos pasaron.
- Segundo corte de Hilo 3 91c69555ae579383c8bed78e35fabb125dfacd74 como ancestro de la rama. El tercer corte b8a2384f51a9dba3495f3a8f097be54cd4f66ef4 se verificó en GitHub. Aplicación limpia del delta U12 en worktree independiente. Cruce SQLite con navegación 9/89, MySQL 8.4.13 6/80, Vite 85 y diff conformes. El autoload reproducible del corte se reutilizó tras verificar el mismo lock y los mismos 129 paquetes instalados. Las clases del WMS se cargaron desde el worktree de cruce. GitHub main 5f85a0a y Forge 85939083 cotejados directamente en lectura. Candidata fuera de main y Forge. TRABAJO principal 39d4212 con ajenos preservados. CASA sin verificación directa.

> DEC-001. Antes de continuar, identifica el equipo por D:\dev\WMS_LARAVEL en CASA o C:\DEV\WMS_LARAVEL_PORTATIL en TRABAJO. Comprueba el origen de cualquier worktree. Lee AGENTS.md, SESSION_LOG.md, el plan, la memoria y ambos relevos. Preserva pendientes, actualiza referencias y coteja la base publicada, GitHub y Forge. Verifica una base separada antes de probar.
>
> DEC-002. Preserva capacidad de guardar y relevar. Tras cada avance deja archivos, SHA, pruebas, alcance, pendientes y primera acción en este informe, el log, memoria y resumen compartido. Si se interrumpe, detén cambios en punto seguro, documenta Git y ruta de lo local, preserva ajenos y deja un relevo autónomo. Sin integrar ni desplegar sin el encargo correspondiente.
>
> Primera acción de CASA. Recupera la punta publicada U12 en un worktree independiente. Comprueba el delta respecto al tercer corte del Hilo 3. Con Almacén, carga un levantamiento medido y comprueba al menos un hueco por nivel y la concordancia con Stock. Mantén fuera de producción la nave ficticia y documenta las limitaciones de recorridos. No repitas en esta entrega la aceptación de devoluciones del Hilo 5.
