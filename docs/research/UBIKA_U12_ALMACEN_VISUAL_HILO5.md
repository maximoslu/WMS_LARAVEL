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
