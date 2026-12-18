# OM-001 · Logística avanzada · Hilo 1

18/12/2026, Madrid · Administración · TRABAJO. Worktree `codex/ubika-om001-logistica-hilo1`, origin `maximoslu/WMS_LARAVEL`. Base de laboratorio cotejada con GitHub `6335b3f21c4d6239acb10f08eab0e39e9f7167bf`, árbol `91de471906588adbe80541b1ffe57bf0714ed4f3`. Contiene la entrega U11 `a7dbc99ac77efcda673b4a3c4ad45820feaaa26e`.

## Resultado del laboratorio

| Cruce | Resultado en el árbol conjunto |
| --- | --- |
| Dos entradas de 3 en una línea de 6, mismo SKU, lote y ubicación | Dos movimientos de entrada sobre la misma partida. Tras la primera entrada quedan 3 pendientes. La segunda completa 6 reservadas con 6 físicas. Reintento idéntico recuperado, cambio de cantidad con el mismo UUID rechazado y otro pedido sin acceso a las unidades comprometidas. |
| Dos entradas de 60 y 45 para una línea de 100 | Se ensayó con el mismo lote y con dos lotes. Se reservan 100 y quedan 5 en stock sin comprometer para el pedido. La liberación exige packing habilitado en el ámbito. |
| Dos palés completos de 10 en recepciones distintas | Dos lotes y matrículas. Diez series en el segundo palé. Tras la primera expedición quedan 10 pendientes sin crear un faltante físico. La segunda preparación enlaza con la primera. El reintento de salida deja dos movimientos de entrada, dos de salida y cero reserva pendiente. |
| Reposición y recuperación PDA | Sesión vencida y nueva adquisición antes de completar una transferencia de 13, variación global de 0 y reservas conservadas. La mercancía en cuarentena ocupa el máximo del destino y bloquea la creación de otra tarea. |
| Modalidad comercial | Perfil ficticio Delivery 9.000 → 10.000 y 9.000 → 9.700 con palés heterogéneos. Modalidades exacta y mixta conservan las 9.000 unidades. Se mantiene la demanda original y se rechaza la preparación sin autorización. |

Foco ejecutado con `CrossDockingReceiptsTest|PdaPickingReplenishmentTest|CommercialHandlingTest`, SQLite en memoria y MySQL 8.4.13 propio en `127.0.0.1:33741/wms_om001_h1`. SQLite **9 pruebas / 185 aserciones** y MySQL **9 pruebas / 185 aserciones**. El bootstrap usó migración ordinaria en ambas bases ficticias. Se emplearon las dependencias preexistentes y los recursos Vite del corte exacto. Los puertos Laravel y Vite quedaron sin uso. El primer arranque MySQL se repitió tras aislar las cachés del arnés de prueba.

Evidencia reutilizada del quinto corte. Suite SQLite 1.343/13.057 con una omisión prevista, foco MySQL 117/1.685 y Vite 89. Las cuatro carreras de Hilo 1 (4/21) pertenecen a la entrega `a7dbc99`. El test y su trabajador de concurrencia coinciden con la base OM-001. [Expediente del quinto corte](UBIKA_CORTE5_PUBLICACION.md) · [Continuidad de U11](UBIKA_U11_CONTINUIDAD_HILO1.md).

## Veredicto y relevo

**Conforme para laboratorio en los recorridos ensayados.** El delta contiene este expediente. U11.4 conserva su estado parcial. Quedan fuera del alcance acreditado los picos, las series sueltas y las matrículas de origen ambiguo. Almacén debe ensayar en PDA real el circuito de lectura y la separación de matrículas por recepción. La homologación B2B/FBA requiere etiquetas definitivas y aceptación del destinatario. Hilo Maestro decide la incorporación de evidencias y la aceptación del corte. Hilo 5 conserva el ensayo independiente.

GitHub main `997556d11d110c66f8d6fdd7e3eaebb74eefdfe6`. Forge `86145444` según el cotejo del Hilo Maestro. Se comprobó `/up` HTTP 200. La sesión actual de Forge redirigió a autenticación. El principal de TRABAJO sigue en `39d4212`, 144 commits por detrás de GitHub, con seis archivos versionados modificados y 3.865 sin seguimiento preservados. Estado local de CASA sin cotejo. El contenedor y los registros detallados quedan en TRABAJO. Primer paso en CASA, aplicar DEC-001 y recuperar este expediente por rama en un worktree propio. Mantener el principal y los cambios ajenos.
