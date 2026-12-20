# U05.4 · Matriz de acreditación de Almacén

Completar una ficha por ubicación física. Usar el ID y el código del catálogo para vincular la ficha. Si hay un límite compartido por varios huecos, registrar también el perímetro real de la estructura y la forma de medir su ocupación. Una ubicación puede pertenecer a una nave compartida y admitir solo determinados clientes.

| Dato | Qué existe en el WMS | Qué registra Almacén |
| --- | --- | --- |
| Nave y ubicación | ID, código, nombre, nave, actividad y etiqueta completa cuando hay relación de catálogo. Los textos históricos pueden requerir conciliación. | Confirmar identificación física y anotar discrepancias o ubicaciones pendientes de asociar. |
| Tipo, uso y ámbito | La ficha U05.4 admite tipo, estado de uso y clientes autorizados. | Acreditar almacenamiento, tránsito, bloqueo o cuarentena, clientes admitidos y vigencia. |
| Aforo y unidad | La ficha diferencia unidades de producto, plazas logísticas, gramos y cm³. | Anotar límite y unidad de cada eje aplicable, con evidencia. Definir qué ocupa una plaza y en qué condiciones. |
| Dimensiones y orientación | Largo, ancho, alto y orientación como una acreditación conjunta. | Medir el espacio útil y acreditar orientación, accesos, holguras y apilado. Un volumen libre no acredita un hueco contiguo. |
| Peso y volumen | Ejes independientes del número de unidades. | Acreditar peso bruto y volumen útil, incluido embalaje, soporte y límites estructurales compartidos si existen. |
| Familias | La ficha admite códigos y una admisión general explícita. | Confirmar catálogo, familias admitidas, si pueden mezclarse y restricciones vigentes. |
| Ocupación por eje | `stock_pallets` conserva el saldo. Las partidas retenidas y reservas de salida necesitan tratamiento distinto para disponibilidad y ocupación. | Conciliar material presente, incluido el retenido, y declarar fuente del consumo vigente en cada unidad. Anotar material aún sin contabilizar o ubicación incierta. |

| Estado de inventario físico | Tratamiento |
| --- | --- |
| Existente | Valor observado en el catálogo, libro o documentación. Registrar la procedencia. |
| Desconocido | Dejar el valor sin informar. Un eje necesario sin medir obliga a revisión manual. |
| Pendiente de confirmar | Registrar el valor observado en esta matriz como evidencia de trabajo. Mantener el criterio pendiente en la ficha hasta contar con validación. |
| Acreditado | Registrar dato, unidad, fuente, fecha y responsable en la ficha. |
| No aplicable acreditado | Indicar criterio, motivo, fuente, fecha y responsable. No usarlo para sustituir una medición ausente. |

Plantilla para una comprobación conjunta. Las celdas vacías quedan por rellenar con datos autorizados.

| Nave e ID de ubicación | Criterio y unidad | Valor observado | Estado | Fuente y fecha | Responsable de Almacén | Validación de Administración |
| --- | --- | --- | --- | --- | --- | --- |
|  |  |  |  |  |  |  |

**Almacén** confirma lo que existe físicamente, las medidas y la correspondencia con el catálogo. **Administración** valida el ámbito de aplicación, las evidencias, los perfiles de acceso y la revisión manual. Confirmar con ambos la fuente de ocupación antes de autorizar una regla comercial. [Contrato y evidencia de U05.4](UBIKA_U05_4_ELEGIBILIDAD_UBICACIONES.md)
