# OM-009 · Implantación conjunta del WMS

**Punto de control · domingo 20/12/2026 · Administración / TRABAJO · Hilo Maestro.** [Orden OM-009](https://github.com/maximoslu/WMS_LARAVEL/blob/0c16523c53862c510f1e0b116dd85e83ff3cc8d1/docs/research/ORDEN_DIRECCION_OM009.md) · [Candidata acreditada y hoja operativa](UBIKA_HILO_MAESTRO_OM008.md)

## Cotejos directos

- Candidata exacta `fbe4d721484dd8f5d029fa592391e7a118a91aff`, documentación publicada `66f873b1210cc0e65d6f8d1fd83ebeaf68768681`. Las diferencias son documentación y capturas. El árbol de migraciones `e429b9c7a39b530c456a2f60a7fb23e63dc71364` contiene 38 adiciones frente a main. Diff conforme. Se reutilizan las 1.392 pruebas Laravel con una omisión prevista, MySQL 183/2.570, Node 47, Vite 89 y el ensayo cifrado exacto de OM-008.
- GitHub `main` y la última versión de Forge coinciden en `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`, despliegue **86145444 · Deployed**. En Chrome Administración/Trabajo, `/up` respondió con la página de salud, `/login` mostró el formulario, el worker aparecía en ejecución y Forge listaba el scheduler. Listar el scheduler no acredita una ejecución reciente ni ausencia de escritores. [Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86145444) · [Salud](https://wms.maximosl.com/up)
- Forge muestra **PHP 8.4.28** con aviso vigente. El aviso oficial identifica **8.4.29** para la rama 8.4. La comprobación de la versión aplicable al servidor y la intervención pertenecen a la ventana PHP independiente. [Aviso de Forge](https://laravel.com/forge/docs/knowledge-base/php-security-advisory-december-2026) · [Guion de IT y retorno](UBIKA_OM008_PHP_HILO7.md)
- Forge muestra que las copias gestionadas requieren otro plan. Google Drive devuelve la carpeta corporativa `MAXIMO_WMS_BACKUPS` sin compartición y un permiso propietario, sin accesos de tipo público o dominio. No se listó su contenido. Por acreditar la cuota y el acceso efectivo del operador. [Control U00](UBIKA_OM008_U00_RECUPERACION_HILO4.md)
- TRABAJO coordina en `codex/ubika-om009-implantacion-hilo-maestro`, worktree aislado del Git de `C:/DEV/WMS_LARAVEL_PORTATIL`. Principal `39d4212`, seis cambios versionados y 3.865 archivos ajenos sin seguimiento. CASA no montado desde esta sesión. El SHA publicado permite continuar sin duplicar la ejecución.

## Controles de entrada a las tres ventanas

| Acto | Estado al punto de control | Responsable y evidencia mínima |
| --- | --- | --- |
| Copia y restauración real U00 | Pendiente | Operador IT con acceso aprobado y salida de rescate probada. Jorge coteja la custodia con una muestra ficticia en privado. IT y Administración acreditan destino con cuota, recinto cifrado nuevo sin salida y tiempos. Almacén e IT confirman fuentes de escritura y exclusividad. Dirección valida la franja. Pausa de hasta cinco minutos sólo si el ensayo previo lo permite, con reapertura inmediata si no. |
| PHP en ventana independiente | Pendiente | IT acredita Recovery Console y referencia fechada del punto restaurable para ambos sitios y PHP/FPM, operador titular o suplente, release y versión efectiva. Sólo rama 8.4, comprobación antes/después, posibilidad de retorno y autorización de la ventana propia. |
| Promoción del SHA | Pendiente | U00 real restaurada conforme, runtime seguro, puertas y DECA efectivos, ventana exclusiva, prerrequisitos DDL y vuelta al código anterior verificadas. Administración y Almacén firman alcance clásico. Dirección confirma explícitamente SHA y horario tras el acta GO. |
| Conciliación de stock | Acreditada sólo en laboratorio | Comparar todos los clientes por cliente, nave, artículo, partida y ubicación, usando cantidades nativas con signo, estados, reservas y trazabilidad. Resolver IDs exactos de EDELVIVES y TI-AUTOMOTIVE con catálogo autorizado. Preservar su operativa histórica y la excepción exclusiva de TI-AUTOMOTIVE. Cero diferencias inexplicadas. Evidencias privadas cifradas. |

Hilos 1, 2, 4, 5, 6 y 7 convocados para comprobaciones de lectura y preparación. Hilo Maestro coordina las escrituras. Se solicitó a Jorge abrir consola y snapshots del proveedor y designar operador. El servicio se mantiene disponible mientras se verifican esos comprobantes. No hay pausas, copia, restauración real, parche ni promoción en curso.

**Siguiente comprobación DEC-001/002/003.** Cotejar el origen, remoto y pendientes antes de editar. Desde TRABAJO, seguir por consola del proveedor, punto de retorno y custodia. Desde CASA, consultar la rama publicada en worktree independiente sólo para continuidad. No repetir pruebas de OM-008 ni alterar el checkout principal.
