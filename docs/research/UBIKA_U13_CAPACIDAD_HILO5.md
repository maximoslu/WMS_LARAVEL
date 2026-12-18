# U13 · Simulación y capacidad · Hilo 5

## 18/12/2026 Madrid · Punto inicial

Administración / TRABAJO. Worktree aislado de C:/DEV/WMS_LARAVEL_PORTATIL/.git, rama codex/ubika-u13-capacidad-hilo5 desde b8a2384f51a9dba3495f3a8f097be54cd4f66ef4, tercer corte confirmado por Hilo 3 y verificado en GitHub. U12 614d5e1 se conserva. Principal TRABAJO 39d4212 con seis cambios versionados y demás pendientes ajenos. CASA sin verificación directa. Main GitHub 5f85a0a y Forge 85939083 cotejados en lectura. /up HTTP 200.

Reparto confirmado con Hilo 2. U13.1 indicadores y U13.2 previsión e histórico a su cargo. U13.3 recursos y restricciones, U13.4 simulación de jornada, U13.5 comparación y U13.6 validación a cargo de Hilo 5. Hilo 6 prepara la lectura transversal del perfil logístico. Primer bloque, lectura física interna, cálculo sobre escenarios y visor reutilizando geometría y motor gráfico U12. Sin cambios en inventario ni datos reales. Control inicial documental, pruebas de aplicación pendientes.

> DEC-001. Identifica el equipo por D:\dev\WMS_LARAVEL o C:\DEV\WMS_LARAVEL_PORTATIL. Si el checkout es aislado, comprueba el origen. Lee AGENTS.md, memoria, SESSION_LOG.md, el maestro y el relevo. Conserva pendientes ajenos, coteja GitHub y Forge, y verifica el entorno aislado.
>
> DEC-002. Preserva capacidad de guardar y relevar. Actualiza el informe, el log, memoria y resumen compartido tras avances, y publica controles seguros antes de pruebas largas. Si te interrumpes, guarda el estado y deja SHA, pruebas, pendientes y primera acción verificable. Sin integración ni despliegue.
>
> Primera acción. Incorporar el lector común de capacidad y el cálculo de ocupación por lote con límites físicos acreditados. Mantener el escenario de 200 palés explícitamente ficticio.

## 18/12/2026 07:42 Madrid · Control de implementación

Administración / TRABAJO. Disponible el formulario para comparar hasta cinco naves. El cálculo separa situación observada, límites acreditados, supuesto de habilitación, picos intra-jornada, bloqueo, lotes y recursos. El lector WarehouseCapacity toma partidas físicas y matrículas, conserva desconocidos y no suma las reservas como stock adicional. Se reutilizan cinco archivos U12, el modelo y migración de planos, validador geométrico, permisos visuales y lienzo 2D/3D. Ningún circuito operativo se escribe desde la simulación. Hilo 2 confirmó el reparto. Hilo 6 indicó que el contrato transversal aún no se ha publicado. Se leen modo y equivalencia existentes cuando hay artículo WMS y se etiquetan las demás entradas como supuestos.

Foco inicial SQLite y MySQL 6/52. Foco ampliado SQLite 7/60, MySQL en curso. Vite 85 módulos y Pint/diff conformes. Casos cubiertos: comparación, cupo prospecto, separación por lote, recorrido por nave con referencia, ausencia de escrituras operativas, permisos, perfil y contraste de jornadas. Suite y recorrido visual sobre nave ficticia en curso.

> DEC-001. Coteja la rama con el tercer corte confirmado, las referencias remotas y Forge en lectura. Respeta ajenos del principal y conserva el alcance U13.
>
> DEC-002. Preserva capacidad de guardar y relevar. Registra pruebas, archivos, decisiones, pendientes y primera acción tras avances. Publica el punto seguro en esta rama, sin integrar ni desplegar. Primera acción exacta: abre Planificar capacidad en el laboratorio, compara 200 palés en Norte y Sur y guarda dos escenarios con distribuciones distintas.

## 18/12/2026 07:52 Madrid · Recorrido, perfil transversal y validación

| Tarea | Alcance del Hilo 5 |
| --- | --- |
| U13.1 | Hilo 2 mantiene indicadores operativos y cuadro económico. U13 publica el lector de capacidad para su consumo. |
| U13.2 | Hilo 2 mantiene las fuentes de previsión y su calidad. El escenario comercial usa un flujo introducido y lo contrasta cuando hay muestra propia. |
| U13.3 | Turno, corte, operarios, equipos, velocidades y tiempos declarados. Ocupación observada por nave y zona. Restricciones acreditadas por tipo, familia, medidas, peso, volumen, unidades y plazas. |
| U13.4 | Pico diario anterior a salidas, saldo de cierre, saturación, carga sin encaje, demanda sin saldo, colas, salidas equivalentes con riesgo de corte y parejas mínimas operario/equipo. |
| U13.5 | Escenarios guardados y comparables, con exclusión de zona y distribuciones alternativas versionadas en U12. Vista 2D y 3D del pico. Distancia ortogonal de referencia y recorrido declarado por nave y fuente. |
| U13.6 | Contraste por cliente/nave en jornadas completas de Madrid con al menos cinco días comparables. Error absoluto medio de entradas y salidas, tiempos transcurridos y cortes observados. Falta calibrar con jornadas reales y validar predicciones de saldos y de pedidos individuales antes de activar estimaciones del panel diario. |

Entrada en Stock → Planificar capacidad. Las simulaciones guardan supuestos y resultados en capacity_scenarios. No escriben partidas, matrículas, reservas, movimientos, ubicaciones ni acreditaciones. Solo se permiten naves de alcance completo. El rol Administración con ámbito usa las naves dedicadas autorizadas. Una nave compartida exige privilegio global para medir su ocupación completa. Las revisiones se conservan dentro del escenario. Las medidas reales solo se leen de la acreditación WMS y de un plano U12 existente. La geometría alternativa puede reducir el conjunto de huecos, pero nunca amplía un límite acreditado.

### Incorporación ficticia de 200 palés

Perfil de 120 unidades por palé, 1.200 × 800 × 1.450 mm, 420 kg, cuatro lotes separados, 20 entradas y 10 salidas por día. Proyección desde el 19/12/2026 durante diez días consecutivos. Dos operarios y un equipo, turno útil de 420 min y corte a los 360 min. Manipulación de 6 min por entrada y 8 por salida. La actividad base requiere 200 min/jornada, sin tiempo de viaje. La lectura no presupone pasillos transitables.

| Nave y distribución | Plazas condicionadas | Pico requerido | Sin encaje en pico | Primera saturación |
| --- | ---: | ---: | ---: | --- |
| Norte, vigente | 272 | 310 | 45 | 25/12/2026 |
| Norte, pulmón de recepción | 256 | 310 | 61 | 23/12/2026 |
| Sur, vigente | 96 | 310 | 216 | 19/12/2026 |

Norte admite los 200 palés iniciales bajo el supuesto explícito de habilitación futura en una nave compartida. Sur parte saturada. La segregación exige reservar el hueco utilizado por cada lote, aunque queden plazas sin usar en él. Por eso el déficit supera la diferencia simple entre el pico y las plazas. El pico suma 297,60 m² de huellas de carga. El área de planta depende de niveles, pasillos y distribución.

Chrome sobre MySQL aislado. B-03-01 muestra cuatro plazas acreditadas y cuatro asignadas. A-05-01 → B-03-01 mide 9 m ortogonales en planta, con transitabilidad sin verificar. La diferencia de huella o de posición en plano nunca genera ruta automática. El usuario puede introducir una longitud medida por nave y su referencia. El motor calcula tiempos de viaje solo a partir de esa declaración y los identifica como estimación.

- [Encaje de 200 palés y plano 2D](evidencias/u13-hilo5/01-encaje-200-pales-2d.jpg)
- [Distribución proyectada 3D](evidencias/u13-hilo5/02-ocupacion-proyectada-3d.jpg)
- [Comparación de distribuciones](evidencias/u13-hilo5/03-comparacion-distribuciones.jpg)

### Dependencias y contratos

- Base estable b8a2384f51a9dba3495f3a8f097be54cd4f66ef4. De U12 614d5e1 se reutilizan el registro de versiones y su migración, el validador geométrico, el alcance visual y el lienzo. No se incorpora el resto del módulo U12.
- Hilo 6 publicó 8b55c555e8cc27ccb3efa84dbe9497312c8ef6f9. Su cierre 3f6ddca conserva el mismo código de lectura. Se consume ClientLogisticsProfile::resolve con modo, equivalencia, revisión y procedencia. Se comparte su migración aditiva exacta, sin incorporar las rutas ni servicios de preparación. Las medidas del catálogo corresponden al artículo. Número de lotes, mezcla, peso y medidas del palé o recipiente siguen como supuestos explícitos.
- Hilo 2 confirmó el libro exacto RECEIPT/DISPATCH por cliente/nave con tiempos efectivos en UTC y calendario de Madrid. Un original deja de contribuir si su reversión es efectiva antes de cerrar el intervalo. Las medianas de tarea usan inicio/cierre y contienen esperas. Los cortes observados se contrastan con hora efectiva de expedición en los manifiestos.
- WarehouseCapacity::snapshot(Warehouse $warehouse) devuelve as_of, warehouse_id, locations por id y coverage. Cada ubicación incluye uso, restricciones acreditadas, unidades registradas, plazas identificadas o null, ámbito y retención. El llamante autoriza la lectura de la nave completa. El Hilo 2 recibió la firma y el SHA de publicación.

### Laboratorio y relevo

Al cierre, GitHub main 997556d11d110c66f8d6fdd7e3eaebb74eefdfe6 y Forge 86145444 coinciden. El despliegue fue ajeno a U13. /up HTTP 200. Cuarto corte Hilo 3 disponible en 49568321b526b04628ce6f9acaaea88e6e632079. Comparación de ramas en lectura: las dependencias U12 y el perfil Hilo 6 coinciden por archivo. El ensayo de fusión señala solapes únicamente en routes/web.php, vite.config.js y tres documentos de continuidad. La validación funcional de U13 corresponde al tercer corte b8a2384. En el siguiente corte, conservar las dos rutas e inputs de Vite y ambos registros antes de repetir los focos. Checkout principal TRABAJO 39d4212 con ajenos preservados. CASA sin verificación directa. Solo hay artefactos ignorados y registros locales del laboratorio.

El seeder CapacityPlanningDemoSeeder requiere laboratorio vacío wms_u13_demo o wms_u13_demo.sqlite, APP_ENV local/testing y WMS_U13_DEMO_PASSWORD temporal. Migra antes de sembrar y entra como capacidad-demo@example.test. El navegador se usó exclusivamente sobre la nave ficticia independiente. Foco final SQLite y MySQL 8.4.13, 7 pruebas y 70 aserciones en cada motor. Vite 85 módulos, Pint y diff conformes. Chrome comprobó que la búsqueda exacta FIC-120 recupera 120 unidades por palé del contrato. Tras guardar dos escenarios seguían registradas 120 ubicaciones, 120 acreditaciones, tres planos, cuatro partidas y 480 unidades, con cero reservas y movimientos. Se cerraron los servicios de laboratorio. Suite Laravel con el perfil transversal, 1.292 casos y 11.830 aserciones, con una omisión prevista del contrato simulado de picking. La búsqueda final por SKU se revalidó en los focos de ambos motores. Un ensayo previo de FullLocationPresentation colisionó por un código aleatorio de nave duplicado. La prueba aislada pasó 2/27 y la suite final pasó ese bloque completo 257/2.569.

> DEC-001. Antes de continuar, identifica CASA por D:\dev\WMS_LARAVEL y TRABAJO por C:\DEV\WMS_LARAVEL_PORTATIL. En worktree aislado comprueba su origen. Lee AGENTS.md, SESSION_LOG.md, el plan, la memoria y ambos relevos. Preserva pendientes, actualiza referencias, compara GitHub y Forge y verifica el entorno aislado.
>
> DEC-002. Preserva capacidad de guardar y relevar. Registra avances, archivos, decisiones, pruebas, pendientes y primera acción en resumen compartido, SESSION_LOG.md, memoria e informe. Antes de una interrupción guarda Git y deja un punto seguro verificable. Sin integración ni despliegue hasta recibir encargo.
>
> Primera acción de CASA. Recupera la punta U13 en worktree independiente. Verifica los tres perímetros con Hilo 3: simulador de Hilo 5, indicadores y previsión de Hilo 2, perfil de Hilo 6. Repite el caso de 200 palés y valida después medidas y recorridos con Almacén mediante un plano medido y una muestra autorizada de jornadas. Mantén pendiente la aceptación física U07 y U12.
