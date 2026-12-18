# MAXIMO WMS · Hilo Maestro · OM-005

## Punto de control

18/12/2026, Administración, TRABAJO. [Orden OM-005 cotejada en GitHub](https://github.com/maximoslu/WMS_LARAVEL/blob/4f42aa68a40b9b94c0b603f97fa0d463d8763b83/docs/research/ORDEN_DIRECCION_OM005.md). Base `9f0813d44764de5c00d5c117f2926ac0b38ecffb`. Los cuatro archivos entre el árbol de aplicación probado `0fdedb32bb004b509d054bc47e1c51e92434344c` y la base son el maestro, el informe y la continuidad. Décimo corte `codex/ubika-om005-corte10-hilo-maestro`, worktree `C:/Users/jorge/.codex/worktrees/ubika-om005-corte10-hilo-maestro/WMS_LARAVEL`, Git común de `C:/DEV/WMS_LARAVEL_PORTATIL`. Principal `39d4212`, seis cambios versionados y 3.865 archivos ajenos sin seguimiento preservados. CASA sin acceso. En Chrome Administración/Trabajo, Forge `86145444` **Deployed** desde `997556d`, correspondiente a GitHub main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. [Cierre OM-004](UBIKA_HILO_MAESTRO_OM004.md) · [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86145444)

## P0 · PHP 8.4.29

Ventana del **18/12/2026, 20:30–21:15 Madrid**, vigente al cotejo de las 19:04. Dirección confirmó empresa cerrada y conformidad de Almacén y autorizó ejecutar una vez verificados los controles técnicos. La autorización está registrada. Se comprobó en Forge que **PHP 8.4.28** está instalado y que los dos sitios PHP usan la rama 8.4. Se conserva el inventario CLI/FPM, worker y scheduler de OM-003 y el procedimiento acotado de OM-004. La rama observada de Node queda fuera del aviso específico ya cotejado. [Panel PHP](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/php/settings) · [Sitios](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/sites) · [Aviso de Forge](https://laravel.com/forge/docs/knowledge-base/php-security-advisory-december-2026)

| Control | Evidencia actual | Responsable y acción mínima |
| --- | --- | --- |
| Baja actividad y ausencia de trabajos incompatibles por Almacén | Dirección confirmó empresa cerrada y conformidad de Almacén. Antes de iniciar, comprobar cola y ausencia de despliegue o gestión de paquetes simultáneos. | Maestro u operador de IT cotejan en la franja. |
| Acceso de recuperación independiente | La sesión autorizada de Forge permite leer su ficha. La ficha y ajustes consultados no acreditan una consola de recuperación del proveedor ni una vía alternativa probada. El acceso SSH temporal del 11/12 fue revocado, según su expediente. | El custodio de infraestructura designa operador y abre la consola de recuperación del VPS o la vía alternativa aprobada desde su canal autorizado. Confirmar resultado, sin transmitir credenciales. |
| Resguardo restaurable para ambos sitios y PHP/FPM | En Forge, las copias gestionadas de base requieren un plan superior y aparecen sin habilitar. La última restauración real acreditada es del WMS del 11/12. En los registros accesibles no consta un punto que cubra ambos sitios y configuración PHP/FPM para esta intervención. | El custodio coteja en su proveedor autorizado un punto recuperable, su referencia no sensible y fecha, discos/configuración cubiertos y procedimiento de retorno. Confirmar que no exige sobrescribir datos vigentes sin decisión separada. |

**Estado.** Antes de la franja y con dos controles técnicos pendientes. Se elevó a Dirección la intervención mínima del custodio. Si ambos controles se acreditan y la ventana está abierta, seguir únicamente el parche PHP 8.4.29 de OM-004, con comprobación previa, recuperación y smoke de los dos sitios, worker y scheduler. Si falta evidencia, detener. Si vence la franja, pedir una nueva. El respaldo integral U00, la restauración real y la promoción WMS conservan sus propias autorizaciones. No se contrató almacenamiento ni se cambió configuración. [Copias visibles en Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/storage/backups) · [Procedimiento PHP aprobado en OM-004](UBIKA_HILO_MAESTRO_OM004.md#p0--ventana-separada-para-php-84) · [Restauración U00 del 11/12](UBIKA_U00_I04_RESTAURACION_2026-12-11.md)

## Trabajo paralelo y matriz de partida

| Hilo | Tareas y alcance | Rama | Turno | MySQL loopback |
| --- | --- | --- | --- | --- |
| 1 | U06.5/U06.7/U15.1 · Etiquetas, avisos y recorrido | `codex/ubika-om005-operacion-hilo1` | `01a28a50-dcf5-7373-bd2a-e203f37cf24d` | 33781 |
| 2 | U09.6/U10.6/U13.1 · Intercambio neutral y costes | `codex/ubika-om005-economia-hilo2` | `01a28a50-df89-78c1-9acd-231821d88ccd` | 33782 |
| 4 | P0/U15.3 · Recuperación y portabilidad | `codex/ubika-om005-seguridad-recuperacion-hilo4` | `01a28a50-e236-7db2-8f0b-93ddd3966b10` | 33784 |
| 5 | U02.5/U12.6/U13.6/U15.4 · Buscador, geometría, calibración y piloto | `codex/ubika-om005-almacen-piloto-hilo5` | `01a28a50-e0f5-7d61-bf9f-c10896dce5ab` | 33785 |
| 6 | U10.1/U10.3/U10.4/U10.5/U15.1 · API y conectores | `codex/ubika-om005-integraciones-hilo6` | `01a28a50-de68-7cd0-83eb-06553f135ebd` | 33786 |

Hilo 7 reservado a mantenimiento. La matriz vigente parte de 29 cierres formales, 47 tareas validadas en laboratorio, 14 parciales y 1 pendiente. La integración tiene indicador aparte de 90/91. Las 15 tareas abiertas son U02.5, U06.5, U06.7, U09.6, U10.1, U10.3, U10.4, U10.5, U10.6, U12.6, U13.1, U13.6, U15.1, U15.3 y U15.4. Cada fila de cierre se cotejará con el criterio literal del maestro y con evidencia efectiva antes de fijar su situación técnica y sus dependencias externas.
