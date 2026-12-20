# Roadmap para superar a Ubika · 7 a 90 días

El primer objetivo es demostrar que un cliente real puede operar el circuito avanzado con menos intervención y sin diferencias de inventario. Se presupone capacidad para adaptar las guardas de laboratorio sin habilitación global. Si no alcanza el segundo hito, el recorrido de 15 días se valida en laboratorio y el piloto productivo se desplaza. La preparación de la oferta 3PL y la homologación de un proveedor externo avanzan en paralelo cuando hay responsables disponibles. Supuestos de esfuerzo y orden elegidos para este benchmark; Dirección puede recalibrarlos con el primer piloto.

## Hitos y condiciones de salida

| Días desde el inicio | Entregable | Verificación de salida | Esfuerzo técnico incremental | Responsable y dependencia |
|---|---|---|---:|---|
| 1–7 | Elegir cliente, nave, operario y turno. Medir pasos y errores clásicos. Revalidar recuperación post-OM009. Diseñar apertura acotada de las guardas local/testing sin modificar el entorno productivo. Fijar objetivos de OM-010 y lista de contratos. | Backup restaurado en recinto aislado de la release vigente con SQL y documentos, acta de retorno y cero diferencias. Cinco recorridos con línea base registrada. | 4–7 jornadas | IT, Administración y Almacén. Custodia disponible y datos ficticios para pruebas no productivas. |
| 8–15 | Si se acepta la entrega técnica de la puerta, piloto controlado con recepción parcial, ubicación, reserva, picking guiado, packing y carga. Preliquidación sombra y primer cliente candidato para autoservicio. | Casos repetidos y conciliados, doble lectura rechazada, desconexión recuperada y vuelta al circuito clásico ensayada. Cero documentos cruzados y cero diferencias inexplicadas. | 5–9 jornadas | Un referente de Almacén y uno de Administración durante turno pactado. Impresora, escáner y Wi-Fi validados. |
| 16–30 | Autoservicio acotado y un conector homologado en sandbox; conciliación de eventos y cargos. Fichas comerciales con capacidades por nivel. | Etiqueta válida, anulación y tracking completados si se elige agencia; pedido/stock y reenvío idempotente si se elige tienda. Simulación de factura y ajuste conciliados por muestra. | 7–12 jornadas | IT y titular de proveedor, contrato/sandbox a tiempo; Administración valida el periodo de prueba. |
| 31–60 | Ampliar a segundo perfil sólo tras aceptar el primero. Completar ERP o emisor seleccionado. Ensayar oleadas y reposición con cortes reales. | Conciliación de un mes de tarifas y costes. Caso fiscal completo aprobado por Administración y asesoría en entorno autorizado. Cumplimiento de cortes medido en dos perfiles sin escrituras cruzadas. | 12–20 jornadas | Emisor y proveedor disponibles. Incorporación real depende de ventana, permisos y decisión de alcance. |
| 61–90 | Demostración comercial propia reproducible de DECA, alta de cliente, trazabilidad y recuperación. Validar plano y previsión por pedido. | Demo sin datos de producción, política de soporte y hoja de conectores por nivel. Control de error de predicción prospectiva y retrospectiva separado, por pedido, corte y nave; publicar hasta dónde cubre. | 13–24 jornadas | Instalaciones proporciona cotas, Administración aporta histórico conciliado y Almacén valida recorridos. |

**Total de la propuesta, 41–72 jornadas técnicas.** Aproximadamente 24–40 son adopción, pruebas, medición, homologación y documentación, y 17–32 son ajuste o construcción, reparto orientativo dentro del mismo total. Capacidad para 90 días naturales: 1 persona de ingeniería con al menos cuatro días útiles por semana, apoyo de QA/IT a tiempo parcial que eleve el extremo alto a 6 jornadas técnicas semanales, y franjas de responsables funcionales. El coste comercial, honorarios de proveedores y tiempo de espera de contratos se estiman aparte. Un conector extra de baja a media complejidad puede añadir aproximadamente 3–10 jornadas una vez visto el contrato. Fiscalidad propia, cambios amplios de alcance y simulación predictiva sin histórico suficiente se vuelven a presupuestar, sin prometer que caben en 90 días.

## Prioridad de las actuaciones

| Orden | Actuación | Impacto operativo | Valor comercial | Esfuerzo y riesgo dominante |
|---:|---|---|---|---|
| 1 | Probar restauración vigente, revertir piloto y conciliar por partida | Muy alto | Alto | Medio; exige custodia y evitar escritores externos. |
| 2 | Activación guiada en un ámbito y corrección de los focos de OM-010 | Muy alto | Alto | Medio-alto; hardware, permisos, formación y retorno. |
| 3 | Preliquidación sombra primero y un conector real elegido por demanda | Alto | Muy alto | Alto; dependencia del proveedor, duplicados y cargos ambiguos. |
| 4 | Autoservicio por perfil y documentación de oferta | Alto | Alto | Medio; control de titular, devoluciones y soporte. |
| 5 | Elegir emisor fiscal y homologar integración | Medio | Muy alto | Alto; decisión de Administración y asesoría. |
| 6 | Oleadas, reposición y procesos de alto volumen | Alto en campañas | Medio-alto | Alto; concurrencia, datos de corte y excepciones. |
| 7 | Probar ventajas en casos B2B locales, recuperación y portabilidad | Medio | Alto | Medio; requiere casos de aceptación y evidencia autorizada. |
| 8 | Planificación validada con costes y error por pedido | Medio inicial | Alto potencial | Alto; muestra representativa y geometría. |
| 9 | Conectores secundarios, branding y gamificación | Bajo inicial | Variable | Medio-alto; priorizar sólo al confirmar demanda. |

## Condiciones para afirmar paridad o ventaja

- **Paridad operativa 3PL para un piloto.** Completar recepción y devolución, picking y carga, autoservicio, conciliación con cargos, una integración real y auditoría con el mismo conjunto de casos. Aceptación de Administración y Almacén y sin efectos fuera de perímetro.
- **Ventaja demostrable.** Comparar la gestión de parciales, palés/picos/unidades, excepción segregada y DECA frente a una demo de Ubika con datos equivalentes. Combinar el resultado con una prueba de restauración y saldo reproducible para Dirección. Una capacidad local acreditada es argumento para vender el servicio; la superioridad requiere comparación positiva.
- **Objetivos de propuesta.** Cero diferencias inexplicadas y fugas entre clientes, cero duplicidades en repetición planificada, reducción del 20 % del tiempo mediano del recorrido piloto frente a la línea base propia, p95 y objetivo de recuperación pactados con IT, y previsión contrastada con muestra de validación independiente. Si Ubika queda fuera de una prueba por falta de acceso, reportar el resultado como mejora propia.

[Benchmark y fuentes](UBIKA_BENCHMARK_02_2026-12-20.md) · [Análisis de brechas y activaciones](UBIKA_GAP_ANALYSIS_02.md)
