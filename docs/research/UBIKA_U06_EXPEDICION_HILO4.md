# U06 · Transporte y verificación de carga

Administración · TRABAJO · Hilo 4. Base conjunta `af365bb5e21a215058dc53fc6e19ae3f466767a3`. El checkout aislado comparte el repositorio `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. GitHub main `5f85a0a` y [Forge `85939083`](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85939083) cotejados directamente. Cambios previos del checkout principal preservados. CASA sin verificación directa.

## Alcance del primer tramo

El foco previo en `af365bb` obtuvo 2 pruebas y 216 aserciones en SQLite y MySQL 8.4.13. Se acreditaron reapertura firmada, bloqueo ordinario hasta la reapertura, conservación de la custodia y revalidación de compromisos. El primer intento se repitió tras compilar Vite para renderizar la vista de retirada.

Implementados el panel de pendientes, servicios y calendario de corte, asignación por vehículo, manifiesto, lectura PDA, firma, expedición y acuse de entrega. La matrícula sale de asignaciones confirmadas del albarán. La carga confirma identidad y presencia en el vehículo. El descuento y la emisión documental permanecen en el flujo vigente. El primer foco del manifiesto en SQLite obtuvo 3 pruebas y 92 aserciones.

Cotejado el lector de packing de Hilo 2 en `35ddae9`. El manifiesto consume el conjunto completo de bultos internos `PKG` entregados y vinculados al albarán, y coteja cantidades preparadas por línea. Con el perfil de packing activo, una salida de pedido necesita esa entrega. Con el módulo ausente o desactivado se conserva el circuito de matrículas. Las etiquetas de agencia corresponden a U10. [Contrato del Hilo 2](https://github.com/maximoslu/WMS_LARAVEL/blob/35ddae93cc2e4af30345540749fe6a28697f5d35/docs/research/UBIKA_U06_3_PACKING_HILO2.md)

Pendientes al publicar este control. Cotejar el cruce con packing en laboratorio, repetir el foco, ejecutar MySQL aislado, suite, Vite, Pint y obtener las capturas.

## Reanudación

DEC-001. Identificar checkout, referencia remota y Forge y preservar pendientes de ambos equipos. DEC-002. Fijar SHA, ejecutar el foco de retirada y registrar los cambios, pruebas y capturas. DEC-003. Limitar el tramo a U06.4–U06.7 autorizadas y dejar el piloto de U05.5 inactivo.
