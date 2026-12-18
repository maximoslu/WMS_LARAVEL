# OM-002 · Clientes y portal · Hilo 6

**18/12/2026 · Administración · TRABAJO.** Base `89d27e397efb36a5833372e511aa4af84d27d813` verificada en GitHub. El acta posterior a `506e002` conserva el código, las migraciones y las pruebas del sexto corte. Rama propia `codex/ubika-om002-clientes-hilo6`, worktree derivado de `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. El principal sigue en `39d4212` con seis archivos versionados y demás pendientes ajenos. El estado local de CASA queda sin verificar. GitHub main `997556d` coincide con Forge `86145444` según el cotejo en lectura de Hilo Maestro. [Orden OM-002](https://github.com/maximoslu/WMS_LARAVEL/blob/a9185e91cb951785eff81d60ae5040a260a53562/docs/research/ORDEN_DIRECCION_OM002.md) · [Acta OM-001](UBIKA_HILO_MAESTRO_OM001.md)

## Entregable y alcance

La demostración carga tres clientes ficticios, una cuenta de Administración, dos titulares y una delegada con permiso de facturación. Incluye stock y avisos para dos clientes, una compra expedida simulada para cada comprador, facturas compartidas explícitamente y un perfil Delivery ficticio con redondeo superior y tolerancia de 1.000 unidades. Las operaciones de comprador y los documentos son independientes para los dos clientes. El guion crea datos en un esquema vacío y guarda los códigos de comprador únicamente en el almacenamiento privado del laboratorio. Picking guiado, oleadas, reposición y procesos avanzados permanecen apagados en la demostración. La facturación, el comprador y la integración simulada se habilitan por variables del proceso local.

El alcance U15.5 conserva [la matriz vigente](UBIKA_OM001_CLIENTES_HILO6.md), completada en laboratorio en el sexto corte. Esta ronda añade una demostración reproducible y evidencia focal. U15.1 y U15.3 mantienen las verificaciones físicas, externas, de exportación integral y de restauración real que constan en sus expedientes.

## Reproducción

1. Recupera `89d27e3` y la rama del Hilo 6 en un worktree limpio. Prepara una copia de las dependencias fijadas y de los activos Vite del corte. Conserva libres los puertos 33756 y 19456. Vite puede servirse desde los activos compilados.
2. En un contenedor local `maximo-om002-hilo6` con MySQL 8.4 disponible y mapeo `127.0.0.1:33756:3306`, configura un secreto efímero y `MYSQL_DATABASE=wms_om002_hilo6`. El guion crea por separado `wms_om002_hilo6_demo`. El foco usa el primer esquema y el guion de demo, el segundo.
3. En PowerShell, crea la clave y la contraseña de demostración en la sesión. Desde la raíz del worktree, prepara la base y deja el servidor escuchando en loopback. Conserva la misma sesión para el arranque.

```powershell
$env:WMS_OM002_DEMO_APP_KEY = 'base64:' + [Convert]::ToBase64String([Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
$env:WMS_OM002_DEMO_PASSWORD = [Guid]::NewGuid().ToString('N')
./tests/Support/om002-client-demo.ps1 -Mode Seed
./tests/Support/om002-client-demo.ps1 -Mode Serve
```

| Actor | Recorrido y resultado esperado |
| --- | --- |
| `administracion-om002@example.test` | En `/clientes/crear`, el alta empieza en Operativa actual y sin reservas. Abre Delivery ficticio OM-002 para ver su regla explícita. |
| `atlas-om002@example.test` | El inicio y el stock muestran solo sus partidas; el aviso de entrada y OM002/A01 son propios. La liquidación de laboratorio es de 28,13 € con la tarifa ficticia del ejemplo. |
| `litoral-om002@example.test` | Consulta su factura OM002/L01. El PDF de Atlas debe responder 404. |
| `delegada-om002@example.test` | Consulta la factura compartida de Atlas y el estimador. La ruta de Excel debe responder 403. |
| Comprador ficticio | Con sesión de cliente cerrada, usa `/mi-compra`. El código sintético correspondiente está en `storage/app/private/om002-demo/operaciones.json`. Atlas y Litoral deben mostrar pedidos y expediciones distintos; una devolución de prueba entra pendiente de revisión en su propia compra. |

Los cuatro usuarios comparten únicamente la contraseña efímera de esta demostración local. Para un nuevo ensayo, prepara de nuevo un esquema vacío en el recinto sintético autorizado. El guard del guion rechaza los datos preexistentes y evita sobrescribir la demostración. El contenedor puede detenerse al terminar.

## Evidencia de OM-002

- El esquema de pruebas `wms_om002_hilo6` en MySQL 8.4.13 estuvo separado del esquema de demostración `wms_om002_hilo6_demo`. El guion creó 3 clientes, 4 usuarios, 2 partidas, 2 avisos, 2 documentos compartidos y 2 operaciones de comprador. Verificación HTTP en `127.0.0.1:19456`: /login y /mi-compra respondieron 200. La repetición de la siembra se rechazó con código de salida 1 al encontrar el esquema ocupado.
- Foco sobre la base exacta: **30 pruebas y 664 aserciones por motor**, SQLite y MySQL, con cero fallos y cero omisiones. Incluyó los siete perfiles, Delivery 9.000→10.000, 9.000→9.700 y 9.000 exactas, rechazo 422 sin reserva ante insuficiencia, auditoría y descarga de stock única al expedir. El foco de portal cubrió ámbito de Administración, permisos de titular y delegado, comprador por operación, revocación, 2FA y facturas privadas hasta su compartición.
- Pint del PHP del guion, sintaxis de PowerShell y `git diff --check` conformes. Dependencias copiadas desde la instalación fijada con el mismo `composer.lock`. Activos Vite idénticos al corte validado. Se reutiliza la suite conjunta de OM-001 para el código de aplicación, que esta entrega conserva. El delta se limita al guion de laboratorio y a este expediente.
- Chrome: el árbol nativo identificó «Administración» y «Trabajo», pero el selector devolvió una posición fuera de los límites y la vista diagnóstica no correspondió a la ventana seleccionada. No se navegó ni se tomaron capturas de la demostración. La prueba HTTP se ejecutó en loopback. La comprobación de Forge indicada arriba fue realizada por Hilo Maestro.
- Servicios propios detenidos al cerrar. Las dos bases sintéticas y los registros detallados permanecen solo en TRABAJO. La guía de operaciones con códigos sintéticos está en almacenamiento local privado y queda fuera de Git.

## Relevo

DEC-001. En CASA, confirma origen, pendientes, remoto, main y Forge. Recupera el delta publicado en un worktree independiente. DEC-002. Preserva las evidencias del sexto corte y documenta solo los cambios que se ensayen en ese worktree. DEC-003. La integración corresponde a Hilo Maestro. La siguiente acción es ejecutar el recorrido visual en la ventana Chrome Administración con distintivo Trabajo y reutilizar el foco probado para el cruce conjunto.
