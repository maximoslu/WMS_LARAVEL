# OM-020 · Acta de implantación y recuperación U00

21/12/2026 · Administración / TRABAJO · Hilo 3. **U00 restaurada y OM-020 operativa.** La [autorización de Dirección](https://github.com/maximoslu/WMS_LARAVEL/issues/2#issuecomment-7914728002) cubría la promoción tras la recuperación acreditada. Almacén confirmó la exclusividad durante la captura, con una pausa autorizada de hasta cinco minutos. Dirección autorizó la clave SSH nominal, limitada a `forge`. Se cotejó la huella pública del servidor mediante [Forge 15793945](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15793945) antes de usarla.

## Recuperación U00

| Control | Resultado |
| --- | --- |
| Origen | Main `97ae07fbfb37742b8c43af12736a4bcf55cc708d`, Forge `86347828`, PHP 8.4.29 CLI y FPM, MySQL 8.4.9, 131 migraciones y cero pendientes. [Diagnóstico Forge](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/commands/15793666) |
| Corte | 21/12/2026, 15:22:54 Madrid. Pausa web de 21 s. Worker WMS detenido durante la captura y reanudado después. Cola vacía, cero trabajos reservados y escritores incompatibles no detectados. |
| Respaldo | `WMS-OM020-20261221T142257Z.tar.age`, 228.264.552 bytes. SHA-256 `4e43c1f3eaad25fed3edffcc998b01c2b5a94cd70943d6a3f7e2b8912a7482eb`, idéntico en origen y custodia. SQL, metadatos/huellas, discos privado y público, código, dependencias, assets y material de recuperación de Laravel cifrados. Custodia del paquete en TRABAJO y de la identidad por un canal separado. La restauración autenticó el descifrado en el recinto. [Artefacto oficial de age 1.4.0](https://github.com/FiloSottile/age/releases/tag/v1.4.0) |
| Restauración aislada | MySQL 8.4.13 en un volumen LUKS2 nuevo, contenedor sin red ni puertos y eventos desactivados. Importación de 14 s. Coinciden **131 migraciones, 128 tablas, 22.132 filas**, y catálogos de 1.572 columnas, 322 columnas de relaciones y 755 de índices. Las huellas incluyen todas las filas de partidas, reservas, movimientos, matrículas y series. |
| Documentos y aplicación | 927 ficheros privados y 2 públicos verificados por tamaño de inventario y huella. Comprobación de cifrado de Laravel correcta. Salud y acceso HTTP 200 en el recinto. Dos descargas propias verificadas por contenido y dos intentos con una cuenta de otro cliente rechazados con HTTP 403. |
| Cierre del canal | Temporales de servidor retirados. Revocación de la clave comprobada mediante rechazo SSH `publickey`, salida 255, y retirada de la identidad temporal local. Contenedor eliminado y volumen desmontado. WSL retuvo una referencia al dispositivo LUKS y su retirada quedó diferida. El respaldo cifrado permanente permanece fuera del recinto de restauración. |

El primer cotejo de archivos locales detectó un marcador `.gitignore` procedente del código, ajeno a los discos operativos. Se separó ese marcador y se recuperó la igualdad exacta del inventario y las huellas. Al terminar el comando de captura se registró un intento redundante de reapertura desde la carpeta de staging. El servicio ya había reabierto y respondió HTTP 200, con el worker reanudado.

## Implantación y verificación

- **15:27:51 Madrid.** Promoción por avance rápido del SHA exacto `17413a40aa2b560d51c1da49d0e4802de99f9a5f`. [Forge 86380612](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86380612) en estado Desplegado. GitHub main, rama candidata y SHA activo coinciden. El build de Forge procesó 94 módulos y el despliegue informó `Nothing to migrate`. El esquema permanece en 131 migraciones y cero pendientes.
- **Stock.** Coincidieron las huellas de todas las filas de `stock_pallets`, `stock_reservations`, `inventory_movements`, `logistic_units` y `stock_serials` inmediatamente antes y después, con cobertura de todos los clientes, incluidos EDELVIVES y TI-AUTOMOTIVE. Cero diferencias. El procedimiento de implantación no requiere escrituras en inventario ni operaciones ficticias.
- **Servicio.** PHP 8.4.29 CLI y FPM activo, un worker de cola, cero trabajos pendientes y cero fallidos. Forge mantiene el planificador WMS instalado cada minuto. El monitor de despliegue obtuvo 25 respuestas HTTP 200 en `/up` y 25 en `/login` durante la observación.
- **Diseñador.** Se abrió el índice y el lienzo de una nave autorizada con la cuenta administrativa y se comprobaron los controles 2D y 3D. Una sesión anónima obtuvo redirección HTTP 302. El despliegue registra ocho rutas del diseñador. Se reutilizan las pruebas exactas de Administración, Superadmin, Almacén, portal y aislamiento por nave del [expediente de laboratorio](WMS_OM020_DISENADOR_NAVE.md).
- **PDA.** Los controles efectivos de recepción guiada, picking, oleadas y reposición siguen apagados. OM-019 sigue en su rama. Se conserva la operativa clásica.

En caso de incidencia, el retorno previsto usa la release anterior [Forge 86347828](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/86347828) y una nueva conciliación, preservando la base actual. La recuperación de datos se reserva para un incidente de datos y debe conciliar los movimientos posteriores al corte. [Estrategia de despliegue y retención de Forge](https://laravel.com/forge/docs/sites/deployments#zero-downtime-deployments)

## Relevo para Administración y Almacén

TRABAJO principal `39d4212a` conserva seis cambios versionados y 3.865 archivos ajenos. Worktree candidato limpio. Acta en rama documental separada de main. CASA queda por cotejar desde ese equipo. El avance formal permanece en **29/79 vigentes** y **29/91 históricos**. El punto U00 acredita la recuperación del WMS en el corte documentado. La aceptación de las cuatro naves requiere medición, conciliación y firmas por nave.

**DEC-001/002/003.** Administración puede abrir **Nave → Diseñador de nave** con sus permisos y preparar los borradores. Almacén aplica el inventario manual antes de publicar planos reales. Desde CASA, cotejar equipo, carpeta, cambios ajenos, main, Forge y esta acta en un worktree separado. Mantener la automatización PDA y el picking guiado apagados. La siguiente entrega requiere otro encargo.
