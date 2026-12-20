# Revisión estratégica de Ubika y Transportes Monge

## Punto de control inicial · 20/12/2026 · Administración / TRABAJO

Dirección excluye los conectores con agencias externas del alcance actual y sustituye el circuito específico de devoluciones por las entradas desde cliente. En 2027 se define la operativa de Transportes Monge y para 2028 se prevé la integración progresiva con MAXIMO WMS. Las 91 tareas y sus evidencias originales permanecen en el maestro.

Checkout principal `C:/DEV/WMS_LARAVEL_PORTATIL`, `39d4212`, con seis cambios versionados y 3.865 archivos ajenos sin seguimiento. CASA no es accesible. Worktree `ubika-alcance-transporte-monge` sobre el acta `75256bee`, derivada de la release `3947f5f`. GitHub y Forge `86292287` siguen alineados en esa release. OM-011 y OM-012 quedan en sus ramas publicadas. [Acta anterior](https://github.com/maximoslu/WMS_LARAVEL/blob/75256bee5e5e5f23a862fb704f1d0114b27393fd/docs/research/UBIKA_HILO_MAESTRO_OM010.md).

**Reanudación.** Aplicar DEC-001 y DEC-002 desde la rama `codex/ubika-alcance-transporte-monge`. Verificar las rutas de expedición, entrega y DECA antes de reagrupar el menú. Cotejar las tareas y capacidades del benchmark por identificador. Validar en laboratorio desechable y publicar únicamente esta rama.

## Decisión y medición

Los conectores con agencias externas quedan fuera del alcance actual. Las devoluciones de mercancía seguirán la entrada desde cliente. En 2027 se define la operativa de Transportes Monge y en 2028 se prevé integrarla progresivamente con MAXIMO WMS. Las ramas OM-011 y OM-012 conservan sus evidencias. Al delimitar sus pilotos, los recorridos de devolución específica se sustituyen por el procedimiento de Entradas y se mantienen las puertas de laboratorio en los estados autorizados.

El maestro conserva 91 filas históricas y 29 cierres formales. El alcance actual tiene 85 tareas. Del conjunto original se dejan fuera `U10.4`, se aplaza `U06.5` y se sustituyen `U07.4`, `U07.5`, `U07.6` y `U08.3`. Se descuentan cuatro tareas de laboratorio y dos parciales del denominador vigente. La métrica de integración desciende de 90 tareas históricas a 84 actuales. La diferencia se debe al perímetro estratégico. [Plan maestro y porcentajes](../../MAXIMO_WMS_Plan_Ubika_2026-12-12.md#alcance-estratégico-vigente--20122026).

| Tarea original | Clasificación vigente | Tratamiento |
| --- | --- | --- |
| U06.5 · Etiquetas y seguimiento de transportista | Aplazada a integración Monge | Definir requisitos en 2027 y valorar etiqueta, seguimiento y justificante propios en 2028. El tramo de adaptador para agencias queda fuera y el manifiesto ordinario permanece en U06.6. |
| U07.4 · Alta y recepción de devoluciones | Sustituida | Registrar la recepción por Entradas desde cliente. Administración resuelve la titularidad antes de registrar una entrada atribuida. |
| U07.5 · Clasificación y reintegro de devolución | Sustituida | Aplicar la validación de la entrada, lote y serie, y los controles existentes de inspección y cuarentena de U05.3/U07.3. |
| U07.6 · Seguimiento y decisión del retorno | Sustituida | Mantener documentación y referencias en los canales existentes de entrada y atención. El expediente propio deja de ser un requisito de aceptación. |
| U08.3 · Solicitud y conformidad de devolución | Sustituida | Usar Entradas desde cliente. Sale del piloto de portal la apertura y decisión de devoluciones específicas del titular o comprador. |
| U10.4 · Conectores con transportistas | Fuera de alcance | Excluir agencias externas, sus etiquetas, anulaciones, consultas, webhooks y devoluciones de la cola de trabajo. El historial y los simuladores existentes se conservan. |

Las siguientes tareas siguen vigentes con estos ajustes de alcance. Sus estados históricos conservan las evidencias del trabajo previo.

| Tareas | Criterio vigente |
| --- | --- |
| U01.2 | Menú interno Transporte con accesos existentes. El circuito de pedidos, stock y configuración conserva su navegación y permisos. |
| U05.1, U05.3 y U07.3 | Los controles de entradas, identificación, inspección y cuarentena se reutilizan también al registrar mercancía que vuelve desde cliente. Continúan los casos generales de calidad, daños, liberación y merma. |
| U06.4, U06.6 y U06.7 | Mantener servicios propios o registrados manualmente, cortes, agrupación, carga, firma, documentos y avisos internos que correspondan. Los avisos y el seguimiento propios que exijan integración Monge quedan en la hoja de ruta. |
| U08.1, U08.2 y U08.6 | Mantener inicio, pedidos, avisos de entrada, seguimiento clásico, documentos y extensiones autorizadas. Quitar el expediente específico de devoluciones y las agencias externas de la aceptación del piloto. |
| U09.1, U09.3, U09.4 y U09.5 | Conservar el circuito económico por hechos y contratos vigentes. Definir los futuros costes de Monge después de acordar datos, reglas de imputación y titularidad. Un retorno tratado como entrada conserva la decisión económica del contrato vigente. |
| U10.1, U10.2 y U10.3 | Conservar API y eventos generales y seleccionar como primer conector uno autorizado que no sea de agencias. Los recursos de devolución específica y eventos de agencias salen de los criterios de aceptación. |
| U10.5, U10.6 y U11.7 | Mantener los objetivos de tiendas, contabilidad, ERP y packing por destinatario que se autoricen. Sus cruces con devoluciones específicas o agencias quedan fuera. Las identificaciones internas de bulto y las etiquetas aportadas por un destinatario conservan su propio alcance. |
| U13.1 y U13.2 | La medición actual se limita a hechos ya documentados. Ampliar costes y rentabilidad de transporte sólo tras acordar las fuentes y reglas Monge. |
| U15.1, U15.2, U15.4 y U15.5 | Reorientar recorridos, pruebas, pilotos y matriz de aceptación hacia Entradas desde cliente y transporte interno. La conciliación, la recuperación, la carga y los permisos generales se mantienen. |

### Tramitación operativa de devoluciones

1. Identificar el cliente propietario y la referencia de la mercancía y del documento recibido. Si el ámbito o titular quedan por acreditar, Almacén comunica la incidencia a Administración antes de confirmar la entrada.
2. Abrir **Entradas → Nueva entrada** para ese cliente y usar la referencia de su albarán, las notas y el adjunto del circuito habitual cuando proceda. El proveedor es opcional según la validación existente. Registrar las unidades físicamente recibidas y sus lotes, series o matrículas cuando sean exigibles.
3. Aplicar la ruta habitual de inspección o cuarentena si corresponde. Confirmar una sola vez cuando cantidades, identificación y destino estén conciliados. Mantener el documento y el movimiento de salida anteriores como histórico trazable.
4. Administración valida el tratamiento documental y económico aplicable. Almacén concilia la entrada confirmada y su ubicación física. La prueba operativa debe comprobar que una mercancía pendiente o retenida queda en el estado que corresponda dentro del circuito autorizado.

## Comparativa estratégica con Ubika

El Benchmark 02 conserva su base de evidencia de 60 capacidades, con 24 equivalencias, 20 ventajas de Ubika y 16 comparaciones abiertas. La lectura ajustada distingue **3 diferencias deliberadas** y **57 capacidades comparables o abiertas**. Dentro de esas 57 se conservan 24 equivalencias, 19 ventajas de Ubika y 14 sin comparación acreditada. Una comparación abierta indica falta de evidencia equivalente. Una ventaja documentada en el ámbito vigente sigue siendo una brecha a evaluar, no una indicación de copiar toda la solución.

| ID de Benchmark 02 | Lectura estratégica |
| --- | --- |
| 29 · Devoluciones y decisiones de calidad | Diferencia deliberada del circuito dedicado. La inspección, cuarentena y trazabilidad generales se siguen comprobando en sus capacidades propias. |
| 39 · Agencias, etiquetas y seguimiento | Diferencia deliberada para conectores externos. El manifiesto interno corresponde a la capacidad 20. Etiquetas y seguimiento propios de Monge quedan para 2028, sujetos a requisitos. |
| 40 · Reglas de agencia y contrarreembolso | Diferencia deliberada para reglas de agencias. El contrarreembolso requeriría una decisión comercial específica. |
| 20 y 32 · Expedición y portal comprador | La expedición interna mantiene el criterio original. En el comprador, la devolución específica deja de ser requisito y el resto conserva su decisión de alcance y su comparación abierta. |
| 35 y 37 · Documentos y costes | DECA y documentación privada se mantienen. Costes, tarifas y rentabilidad siguen siendo brechas de evidencia donde proceda, con la futura imputación Monge por definir. |

[Comparativa ajustada, 60 IDs](UBIKA_MATRIZ_COMPETITIVA_02_ALCANCE_MONGE.csv) · [Benchmark 02 original](https://github.com/maximoslu/WMS_LARAVEL/blob/67491a123dcc0d949a48fdee1b2e936e9ed651e7/docs/research/UBIKA_BENCHMARK_02_2026-12-20.md).

## Menú Transporte y evolución prevista

| Apartado | Entrega actual y siguiente condición |
| --- | --- |
| Expediciones | Acceso al panel existente de manifiestos y carga desde la ruta `dispatch-manifests.index`. Mantiene el mínimo de Almacén y el filtro de cliente y nave del controlador. |
| Cartas de porte digitales y DECA rápido | Los dos accesos operativos se agrupan bajo Transporte con sus rutas originales y mínimo de Almacén. |
| Órdenes de transporte | Definir petición, aceptación, responsable, ventanas y cambios de una asignación antes de publicar un acceso. |
| Planificación de rutas | Acordar paradas, restricciones, criterios de carga, prioridades y qué sistema planifica. |
| Vehículos y conductores | Definir altas, permisos, disponibilidad, titularidad e información imprescindible. |
| Seguimiento de entregas | Revisar el alcance de la bandeja interna existente, la asignación por conductor y la homologación física. No se publica como nuevo enlace general en el menú. |
| Costes y rentabilidad | Establecer costes directos, reglas de reparto, tarifa interna y conciliación contable. |
| Transportes Monge | Se incorporará cuando exista un ámbito aprobado con datos, responsables y funciones operativas. |

**2027 · Definición operativa.** Administración, Almacén y el responsable de Transportes Monge acuerdan quién solicita, asigna, planifica, confirma y corrige. Deben inventariar modalidades de carga, expediciones parciales, incidencias, entrega y justificante, fuentes de flota y conductores, y datos necesarios para costes. La salida de esta fase es un mapa firmado de procesos, permisos, datos y sistemas de origen con un piloto definido por nave y trayecto.

**2028 · Integración progresiva prevista.** Primero intercambiar en un piloto una expedición identificable, su asignación y el estado de carga entre Almacén y Monge. Después, incorporar planificación de cargas y rutas, flota, conductores, seguimiento y justificante una vez aceptados sus procesos. Añadir costes y rentabilidad cuando Administración pueda conciliar las fuentes. Cada ampliación requiere prueba de recuperación, repetición sin duplicar registros y trazabilidad entre pedido, expedición, carga, entrega y documento. Si la integración se interrumpe, conservar el procedimiento operativo alternativo acordado en 2027.

**Límites de arquitectura.** WMS conserva el saldo y la trazabilidad de almacén. En 2027 se acordará quién es responsable de vehículo, conductor, ruta, estado de transporte y justificante. El intercambio requiere identificador estable, actualización identificable, ámbito de empresa/cliente/nave y registro de quién actuó. Separar permisos de oficina, almacén y transporte, limitar los datos compartidos por tarea y mantener control de acceso a documentos y costes. La tecnología de intercambio queda supeditada a los requisitos aprobados.

## Punto de control de implementación · 20/12/2026, 12:03 Madrid

El menú usa el árbol de navegación existente. Salidas y Albaranes conservan sus ubicaciones en Pedidos y salidas. Las vistas de expediciones y manifiesto reciben ahora la misma navegación que DECA y Salidas. La regresión inicialmente detectó que el enlace Abrir Expediciones llegaba a una pantalla sin ese menú y verifica que ahora se mantiene la sección activa. El foco SQLite pasó con 27 pruebas y 612 aserciones. Vite compiló 89 módulos y JavaScript pasó 47 pruebas. El entorno MySQL aislado usa las migraciones existentes y datos ficticios. La primera acción al retomar es comprobar el resultado del esquema sintético, la matriz Chrome y la suite general antes de dar el corte por validado.
