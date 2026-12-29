# MASTER-2027 · F2 Formación práctica

## Punto de control DEC-002

- Base verificada `4fbc1b0d3c3ccad1086d91de08865dda0a76376a`. Worktree `master-2027-f2`, rama `codex/master-2027-f2`.
- Academia orientará al laboratorio `127.0.0.1:18102` en Servidor_MONGE. Formación conserva el entorno local o testing, la bandera y los permisos existentes. El desarrollo y sus pruebas usarán datos ficticios en un recinto propio.
- Alcance previsto. Conciliar un pedido ficticio con una expedición parcial desde Administración, Almacén y Cliente. Cada práctica comprobará decisiones sucesivas y permitirá reiniciar el avance propio. La validación verificará reintentos, aislamiento por recinto y ausencia de cambios en registros de operación.

## Recorrido entregado

El pedido ficticio `LAB-PED-010` solicita 10 unidades `LAB-CAJA` del lote `LAB-A` y el albarán `LAB-ALB-007` acredita 7. La práctica presenta dos decisiones según el rol y exige acertarlas en orden. Administración mantiene abiertas las 3 unidades pendientes. Almacén detecta una diferencia de lote y confirma la cantidad realmente cargada. El titular de cliente compara las cantidades de su pedido y su albarán. Un error muestra una indicación y conserva el paso. Al terminar aparecen el saldo conciliado y el número de correcciones.

**Reiniciar mi práctica** restablece el avance y las correcciones propios. Una respuesta o un reinicio de una pestaña anterior queda obsoleto. La práctica usa `training_progress` y las restricciones por recinto, rol y módulo de Expedición existentes.

## Repetición en el laboratorio permanente

Desde Servidor_MONGE, **Academia MAXIMO → Prácticas en el laboratorio** lleva a [la instancia 18102](http://127.0.0.1:18102/). Para habilitar la práctica allí, sincronizar la candidata en el checkout del laboratorio, fijar `WMS_TRAINING_LAB_ENABLED=true` en el mapa de entorno de su `bootstrap.php` y conservar `APP_ENV=testing`. Mantener la base ficticia `wms_qa_permanente` y reiniciar sólo el proceso de pruebas para aplicar la configuración. Seleccionar o configurar en **Formación → Asistente** un recinto ficticio con Expedición y usar las cuentas de ensayo con alcance asignado. La prueba dejó el enlace de Academia comprobado y el servicio 18102 intacto. Su respuesta HTTP sin autenticar remite al acceso y no acredita que el nuevo recorrido esté habilitado allí.

## Validación de la candidata

- `TrainingLabTest` y `AcademyTest` en SQLite. Nueve casos aprobados en la ejecución conjunta. La simulación de producción necesitaba un token CSRF válido para alcanzar la comprobación de entorno. Con el ajuste del montaje, el décimo caso pasó con 21 aserciones. Los POST de respuesta y reinicio devuelven 404 en el entorno de producción incluso con la bandera activa y CSRF válido.
- Chrome con base privada en `127.0.0.1:18129`. Los tres perfiles completaron sus dos comprobaciones. En Almacén a 390 px se comprobó la corrección, el reinicio y una respuesta abierta en otra pestaña antes del reinicio. Dos accesos ajenos devolvieron 404. La cuenta delegada de cliente recibió 403.
- La auditoría posterior encontró tres registros propios de formación y cero artículos, pedidos, albaranes, movimientos, partidas o trabajos de packing. Vite compiló 100 módulos. Pint y revisión del diff conformes. El proceso de 18129 quedó detenido.
