# OM-008 · Ensayo final de implantación · Hilo Maestro

**Punto de control · 18/12/2026, 22:18 Madrid · Administración / TRABAJO.** Implantación cancelada. El encargo se limita a laboratorio y preparación. [Orden OM-008](https://github.com/maximoslu/WMS_LARAVEL/blob/754cbcf4d4fa6361f7e0180378664231812eb971/docs/research/ORDEN_DIRECCION_OM008.md) · [Acta OM-007](UBIKA_HILO_MAESTRO_OM007.md)

## Base y aislamiento

Trabajo sobre el cierre documental `8c38d809750933e4038cd4d0db2edd603308d982` con aplicación y pruebas `48efe560152032b3756beb21cf685746c2fe5555`. GitHub main cotejado en `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. Forge **86145444 · Desplegado** y PHP **8.4.28** según la lectura acreditada de OM-007, sin intervención ni nueva lectura productiva para este punto. El Git común corresponde a `C:/DEV/WMS_LARAVEL_PORTATIL`. Checkout principal de TRABAJO `39d4212`, seis cambios versionados y 3.865 archivos ajenos sin seguimiento. CASA no es accesible en la sesión.

Rama `codex/ubika-om008-cierre-laboratorio-hilo-maestro`. MySQL propio de laboratorio **8.4.13**, en loopback 33710, con un esquema nuevo para el ensayo. Se reutilizan únicamente paquetes con lock verificado de OM-006. Metadatos de autoload y cachés pertenecen al worktree OM-008. Un primer arranque de PHPUnit resolvió TestCase desde el checkout anterior por el enlace completo de vendor. Se aisló la raíz y se comprobó también la resolución de App al worktree vigente antes de repetir. Este intento no es evidencia de aplicación.

| Hilo | Alcance de laboratorio | MySQL propio |
| --- | --- | --- |
| 1 | Conciliación de stock y perfiles históricos | 33811 |
| 2 | Economía, DECA, documentos y ausencia de efectos | 33812 |
| 4 | Cifrado, restauración integral y auditoría | 33814 |
| 5 | Almacén, PDA, plano, reubicación y etiquetas | 33815 |
| 6 | Administración, portal, 2FA, permisos y puertas | 33816 |
| 7 | Runtime PHP de laboratorio y preparación de IT | 33817 o puerto documentado |

## Primeros resultados

- Composer y npm devolvieron cero avisos para los locks examinados. Node 47/47 y Vite 89 módulos.
- Main aplicó 90 migraciones en un esquema nuevo. La siembra clásica registró 4 partidas, 32 unidades físicas, 6 reservadas, un saldo negativo histórico ficticio y 3 movimientos. Hay tres perfiles sembrados que representan unidades, el caso Edelvives y el déficit autorizado de TI-AUTOMOTIVE, además del catálogo de arranque. [Fixture clásico del ensayo](../../tests/Support/om008-classic-upgrade-fixture.php)
- Hilo 1 comunicó el contrato de conciliación antes de migrar. Se preserva el esquema 90 hasta capturar el manifiesto granular clásico. Quedan migración a 128, fallo simulado con conservación de suma global, retorno a código anterior, recuperación U00 de Hilo 4 y cierre de pruebas.
