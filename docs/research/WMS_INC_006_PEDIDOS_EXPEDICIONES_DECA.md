# INC-006 · Pedidos, Expediciones y DECA

30/12/2026 20:28:32 +01:00 Madrid · Dirección · Servidor_MONGE.
DEC-001. Base f65b0e41214d52c6e4418a8b68d85096e93fa42e. INC-004.3 e INC-005 integradas, 18102 en la base. Identificador INC-006 libre. Rama codex/inc-006 y worktree aislado. Diagnóstico de salida real únicamente por consulta.
DEC-002. Punto inicial. Revisar textos y presentación de Pedidos, ampliar el alcance del selector de Expediciones e incorporar el histórico desde sus relaciones, y reorganizar el listado DECA. Primera acción exacta: identificar los contratos actuales y capturar la base ficticia, implementar por módulos, cotejar Chromium, suites y despliegue. Mantener congeladas tarifas, transporte, documentos oficiales e históricos de producción.

## 30/12/2026 20:51:17 +01:00 Madrid · Candidata de integración

Pedidos usa una tarjeta «Para hoy» con el valor operativo `same_day` y compacta alta, edición, preparación y confirmación. Expediciones reúne filtros independientes, pendientes, manifiestos operativos y salidas confirmadas, con origen histórico desde el manifiesto o los movimientos de salida. DECA usa un listado ancho con referencias completas, filtros por procedencia acreditada y accesos existentes.

La vista anterior seleccionaba automáticamente el primer par operativo. Su opción global leía manifiestos. Las comprobaciones productivas se limitaron a consultas. Dos focos SQLite previos acreditaron 45 pruebas de Pedidos y transporte y 20 de Expediciones. JavaScript 77 de 77. Hay capturas comparables en seis anchos sobre datos ficticios.

DEC-001. Conservar main f65b0e41 y los worktrees de terceros. DEC-002. Tras el control visual definitivo, ejecutar MySQL focal, Laravel, Vite y Pint. Publicar main solo tras resultados satisfactorios, verificar Forge y actualizar 18102 con el actualizador permanente. Los datos de contraste y evidencias locales quedan en DOCUMENTATION/INC-006.md y LOGS/INC-006 del servidor.
