# OM-002 · U00 y U15.3 · Runbook de respaldo y recuperación sintéticos

18/12/2026 · Administración · TRABAJO · Hilo 4. Base `89d27e397efb36a5833372e511aa4af84d27d813` del acta de cierre OM-001. Su código coincide con `506e002`. Orden de Dirección `a9185e91` consultada como referencia. Rama propia `codex/ubika-om002-u00-tecnica-hilo4`, Git común de `C:/DEV/WMS_LARAVEL_PORTATIL`. GitHub main `997556d`; Hilo Maestro cotejó Forge `86145444` en estado Deployed desde el perfil Chrome autorizado. El aviso previo de comando personalizado tiene salida 255 y un nombre de clase sin separadores. Consta en el relevo como incidencia del comando, con despliegue correcto. Esta validación se ejecuta por CLI y contenedores sintéticos. [Cierre OM-001](UBIKA_HILO_MAESTRO_OM001.md)

## Alcance del exportado

| Entregable | Cobertura y uso |
| --- | --- |
| Paquete sintético de recuperación | Todo el esquema MySQL de aplicación, filas e historial, con definiciones de rutinas, eventos y disparadores si existen. Incluye árbol completo `storage/app` del conjunto ficticio, los discos local privado y público, manifiesto, SHA de SQL, de filas y de cada archivo. |
| ZIP de Backups del WMS | Exportación operativa. El código produce JSON con campos sensibles redactados y archiva los documentos del disco configurado, privado por defecto. Esta salida se conserva para su uso operativo y tiene un alcance distinto al SQL restaurable más los dos discos comprobados aquí. |
| Entrega por cliente | El ensayo integral es de **una instancia sintética**, con dos titulares distintos. La exportación de Stock por cliente y el aislamiento de documentos se prueban por separado. Queda por acordar el alcance de una entrega integral por cliente y el tratamiento de datos derivados, compartidos y de terceros. |

El paquete contiene sólo datos ficticios. El perfil sintético versionado aporta la clave de aplicación para la prueba de descifrado de un campo. El material de custodia OpenPGP, `.env`, credenciales de despliegue, certificados, configuración del servidor, scripts de colas, discos remotos y servicios externos quedan fuera del paquete. La custodia independiente vigente de U00 se conserva en su expediente autorizado. La separación de llaveros del ensayo demuestra que el exportador sólo necesita al destinatario público. La custodia desde un segundo dispositivo y las autorizaciones de la próxima copia real se verifican en su ventana propia.

## Ejecución reproducible

1. Recuperar la rama en un worktree exclusivo y comprobar Git común, HEAD, remoto y estado. Usar Docker con `mysql:8.4` y la imagen local PHP 8.4 indicada por el arnés, GnuPG disponible, dependencias PHP copiadas con `composer.lock` idéntico, perfil sintético versionado, recursos de almacenamiento propios y puertos 33754, 19454 y 5204 libres. El arnés verifica que el worktree carece de `.env` y caché de configuración.
2. Ejecutar desde la raíz de ese worktree. El procedimiento genera todos sus datos. Conserva los logs y los artefactos ficticios en un directorio exclusivo fuera del árbol versionado.

   ```powershell
   pwsh -NoLogo -NoProfile -File tests/Support/Invoke-Om002SyntheticRecovery.ps1
   ```

3. Confirmar que el origen es el contenedor etiquetado en `127.0.0.1:33754`, MySQL definitivo responde a una consulta autenticada y el destino tiene red `none`, socket Unix, eventos apagados y esquema vacío. La aplicación verificadora tampoco tiene red. La salida JSON asigna tiempos por fase, tamaños, huella del cifrado y respuestas funcionales. El arnés detiene sólo sus dos contenedores.
4. Revisar la coincidencia del manifiesto, los hashes y el inventario de esquema. Comparar la descarga propia de ambos titulares y el rechazo bilateral antes de aceptar la copia. Detener la importación si el destino difiere, el esquema tiene datos, falta algún fichero, cambia una huella o falla una verificación de permisos.

## Condiciones para preparar la ventana real

La verificación previa es de lectura y requiere identificar operador y autorizaciones, SHA desplegado, versiones, tablas y motores, objetos especiales, discos efectivos o externos, tamaño y crecimiento recientes, espacio y permisos en el destino y recinto aislado de restauración. Inventariar escritores simultáneos, colas, cron, importaciones y cambios de documentos. Una captura SQL transaccional da coherencia a los datos transaccionales. Para el punto coherente entre MySQL y archivos cuenta la estabilidad de ambos orígenes, incluida la precopia, el cierre autorizado de escritores y la conciliación del tramo final. Si no puede acreditarse esa estabilidad, el momento recuperable conjunto sigue sin verificar.

Para estimar la ventana, medir por separado tamaño y tasa efectiva de captura, cifrado, transferencia, importación y verificación sobre la muestra autorizada. Sumar las fases que se ejecuten en serie y medir la fase crítica de las que se solapen. El corte de escrituras comprueba sólo captura final y reanudación. La copia del 11/12 registró **70 s de pausa y 7 s de importación SQL** en aquella muestra, cifras que no fijan la nueva ventana. Falta acreditar espacio y cuota, destinatario y custodia, restauración real, ventana y autorización independientes. Hasta entonces, producción permanece **NO-GO**. [Procedimiento y restauración previa U00](UBIKA_U00_I04_RESTAURACION_2026-12-11.md)



## Evidencia del ensayo cerrado

Base de código `89d27e3`, MySQL 8.4.13 y PHP 8.4 en el verificador aislado. Exportado cifrado de **31.673 bytes**, con **276.446 bytes de SQL** antes del empaquetado. Coincidieron los hashes de filas y de los tres archivos y las **3.446 filas del inventario de metadatos**. Se restauraron 128 migraciones, dos titulares, tres cuentas ficticias, dos pedidos, dos movimientos, 24 unidades físicas, nueve reservadas, tres asientos de auditoría y una operación facturable histórica.

El PHP de recuperación accedió a MySQL por socket, con ambos contenedores sin red. Salud respondió 200. Las dos descargas propias devolvieron PDF y HTTP 200. Las dos descargas cruzadas recibieron HTTP 403. Se recuperó el avatar público enlazado y se verificaron los hashes de las cuentas y la lectura del campo cifrado con la clave sintética de aplicación aportada por separado.

| Fase medida | Segundos |
| --- | ---: |
| Preparar y sembrar el origen | 62,55 |
| Captura SQL, inventario y empaquetado | 1,75 |
| Generar identidad ficticia y cifrar | 2,63 |
| Copia local del cifrado y hash | 0,02 |
| Descifrar, extraer y cotejar el manifiesto | 0,58 |
| Arrancar el destino aislado | 9,72 |
| Importar MySQL | 5,45 |
| Comparar el destino y verificar la aplicación | 10,65 |

**30,80 s** desde el inicio de captura hasta la validación del destino, excluida la preparación del origen. La copia medida fue local. Los tamaños, huellas y tiempos pertenecen a esta ejecución. Las copias cifradas y los artefactos de prueba se conservan únicamente en el laboratorio de TRABAJO. Pruebas focalizadas del módulo Backups y documentos en SQLite, **13 casos y 28 aserciones**. El recorrido MySQL se verificó de extremo a extremo. Pint del fixture, analizador PowerShell y revisión del diff conformes.

**Relevo DEC-001/002/003.** Recuperar el SHA de `codex/ubika-om002-u00-tecnica-hilo4` en worktree propio, cotejar el equipo y los pendientes y repetir sólo el ensayo sintético si cambia la cobertura del almacenamiento o la configuración. El Hilo Maestro coordina la decisión de alcance de la exportación por cliente, operador, custodia, recinto de recuperación y ventana de la copia real. El principal de TRABAJO `39d4212` conserva los cambios ajenos. El estado privado de CASA sigue pendiente de verificación.
