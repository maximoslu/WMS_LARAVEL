# MAXIMO WMS · Hilo Maestro · OM-006

## Punto de control

18/12/2026 · Administración · TRABAJO. [OM-006 cotejada en GitHub](https://github.com/maximoslu/WMS_LARAVEL/blob/08a880e46e4f3af6f864e9b70120fdb869b3033f/docs/research/ORDEN_DIRECCION_OM006.md). Base `723d6a338a0693fd606165036bc1adc8f742c376`, con los ancestros de aplicación `0f714d0c53019659727eaf2f6513cf4d55c8a9a1` y de prueba `bff745ff74d9a1214b43e718c9260032cde6ff91`. Entre el último test y la base sólo cambian el maestro, el diario, la memoria y el acta. La orden vive en una rama documental independiente. Worktree `C:/Users/jorge/.codex/worktrees/ubika-om006-release-clasica-hilo-maestro/WMS_LARAVEL`, Git común de `C:/DEV/WMS_LARAVEL_PORTATIL`. Principal `39d4212` con seis cambios versionados y 3.865 archivos ajenos sin seguimiento. CASA no es accesible. GitHub main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6` y Forge `86145444` **Deployed** cotejados directamente en Chrome Administración/Trabajo. [Cierre OM-005](UBIKA_HILO_MAESTRO_OM005.md) · [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86145444)

## P0 · PHP independiente de la release

El cotejo actual en Forge muestra **PHP 8.4.28** instalado. La autorización de Jorge para la franja del **18/12, 20:30–21:15 Madrid** sigue vigente y condicionada. Dirección confirmó empresa cerrada y conformidad de Almacén. Quedan dos comprobaciones del custodio/IT: operador y acceso alternativo probado en el proveedor del VPS, y punto restaurable identificado, fechado y con cobertura de ambos sitios y PHP/FPM. El acceso al panel Forge de lectura no acredita la vía alternativa. El expediente OM-005 acredita que las copias gestionadas de base no están habilitadas en ese plan y que la restauración real del 11/12 sólo documenta el WMS. Hilo 7 comprueba si existe evidencia operativa nueva, sin repetir el inventario general.

Cualquier GO exige que se acrediten ambos controles dentro de la franja, verificar exclusividad y ejecutar exclusivamente el procedimiento PHP 8.4.29 de OM-004. La alternativa de volver a PHP anterior sólo procede por parada y recuperación según el procedimiento, bajo decisión de IT. La única intervención autorizada en esa franja es PHP, extensiones de esa rama y recargas estrictamente necesarias de FPM y del worker. El preflight de seguridad y el cierre de release se mantienen independientes. [Aviso de Forge](https://laravel.com/forge/docs/knowledge-base/php-security-advisory-december-2026) · [PHP actual](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/php/settings) · [Procedimiento PHP](UBIKA_HILO_MAESTRO_OM004.md#p0--ventana-separada-para-php-84) · [Evidencia anterior](UBIKA_HILO_MAESTRO_OM005.md#p0--php-8429)

## Frentes concurrentes

| Hilo | Trabajo | Rama | Turno | Puerto MySQL |
| --- | --- | --- | --- | --- |
| 1 | Operación y compatibilidad histórica | `codex/ubika-om006-compatibilidad-operativa-hilo1` | `01a28a6e-2b02-7723-a0f4-a2933da01704` | 33791 |
| 2 | Puertas económicas y conciliación clásica | `codex/ubika-om006-preflight-economia-hilo2` | `01a28a6e-2c5e-7361-b4fa-c16bea198712` | 33792 |
| 4 | U00 y revisión defensiva de release | `codex/ubika-om006-u00-seguridad-release-hilo4` | `01a28a6e-2f34-7081-965a-a1e953811e33` | 33794 |
| 5 | Almacén, PDA, piloto y criterios U13.6 | `codex/ubika-om006-aceptacion-almacen-hilo5` | `01a28a6e-3082-7c81-ad1a-3a66e709a383` | 33795 |
| 6 | Clientes, portal y aceptación | `codex/ubika-om006-aceptacion-clientes-hilo6` | `01a28a6e-2dc6-72f0-b06d-c1128fc8ae09` | 33796 |
| 7 | Únicamente P0 PHP | `codex/ubika-om006-p0-php-hilo7` | `01a28a6e-345f-77e0-a5ec-07cd91a1faba` | No aplica |

Entregas nuevas limitadas a defectos reproducibles, cobertura o artefactos de implantación. Los cruces acreditados de OM-001 a OM-005 se conservan cuando el código, pruebas y configuración pertinente no cambian.

## Migraciones y retorno · verificación inicial del Maestro

Los árboles de migraciones de la base y del sexto corte acreditado `506e002f2bb157033475b0cfb9a1c856ba8950ae` tienen el mismo hash `e429b9c7a39b530c456a2f60a7fb23e63dc71364`. Las **38 adiciones** frente al main vigente son las del [inventario de migraciones](UBIKA_CORTE5_MIGRACIONES.md). La comprobación de igualdad conserva la evidencia de avance, descenso sintético y reaplicación **90 → 128 → 90 → 128** y su conciliación en once tablas, siete perfiles, 959 unidades y 77 reservadas. No se repite el descenso de esquema. El Maestro sí volvió a ensayar el **código clásico exacto `997556d` sobre MySQL sintético con 128 migraciones**, sin cambiar el esquema. Las siete variantes clásicas pasaron **7 pruebas / 186 aserciones**. [Sexto corte y evidencia de migración](UBIKA_HILO_MAESTRO_OM001.md#sexto-corte-técnico-validado)
