# MAXIMO WMS · Corte de laboratorio OM-014 a OM-017

## Relevo y perímetro

20/12/2026 · Administración / TRABAJO. Orden `6e7f0853d308a511d117a26596ecc08b7eaaff7b` de `direccion/om014-017`. Worktree independiente con Git común `C:/DEV/WMS_LARAVEL_PORTATIL/.git`. La base de aplicación es main `50f61a1e099c48e461c7897374f1cac1ec75ecb8`. Se incorpora el relevo documental `7a3d9fa5751d3cef49be024a7d8cde1ac759cab9`, que sólo cambia maestro, memoria, registro de sesión y acta previa. Forge `86297324` cotejado en lectura. El checkout principal `39d4212` conserva 6 archivos modificados y 3865 no seguidos. CASA no accesible desde este equipo.

El corte reúne exclusivamente las cuatro entregas de laboratorio. Factusol sigue como único emisor, la prefacturación queda aplazada, DECA conserva su circuito y las devoluciones siguen en Entradas desde cliente. Los pilotos requieren autorización y aceptación posterior. Se conservan las 91 tareas originales, 29 cierres sobre las 79 del alcance vigente y el control independiente de integración.

## Resultados por entrega

- **OM-014 · PDA.** `fbdda934176388470f7785853bf131e1601bd18e`. Tres recepciones 3+3+2 y salidas 5+2, consulta de ambos albaranes, una serie restante, cero reservas y libro `+3,+3,−5,+2,−2`. Ubicación, picos y faltantes cubiertos en escenarios propios. Chrome en siete formatos acreditó el ciclo de recuperación con +2 unidades y un único movimiento. Focos 19/960 por motor y seis pruebas de concurrencia MySQL/57. El guion del 21/12 incluye equipo, lector, cámara, etiquetas, corte, conciliación y criterios de parada. [Evidencia y guion físico](UBIKA_OM014_PDA.md).
- **OM-015 · Portal.** `f952e798d013c22ecd39d721856eb57e5811733e`. Desde una expedición reciente el titular abre directamente sus albaranes filtrados y conserva el acceso al pedido. Las 62 rutas clásicas se mantienen. Dos titulares y una delegada cubren descarga propia, ajena y delegada. Focos 63/564 por motor y 14 vistas en siete tamaños. El piloto queda sujeto a autorización nominal. [Evidencia y guion de cliente](UBIKA_OM015_PORTAL.md).

- **OM-016 · Almacén inteligente.** `db782e727e5dc7a222a32f880824a2722be2c2bd`. El visor cancela la medición al cambiar de revisión y retira el plano anterior ante un error de carga. El lienzo identifica revisión y ocupación actual. Chrome acreditó 1,7 m ortogonales dentro de una revisión, sin mezclar escenarios, y ocupación ficticia del 41 %. Las huellas de 91 filas de seis tablas coinciden. Focos 37/509 por motor y recorrido U15 MySQL 1/43. [Evidencia, 14 capturas y ficha de campo](UBIKA_OM016_ALMACEN_INTELIGENTE.md).
- **OM-017 · Dirección.** `62b266ecc79815ceff98acec7e228232b28ecd32`. El panel, el detalle y la exportación clasifican la salida según el cierre del período en Madrid. En el caso reproducido, dos de tres salidas pertenecen al período y una queda pendiente al corte. Las incidencias enlazadas a albaranes de otro cliente quedan fuera del ámbito. Capacidad observada y simulada se distinguen, con acceso móvil al manifiesto. Focos 5/122 por motor. [Fuentes, resultados y capturas](UBIKA_OM017_DIRECCION.md).

## Validación conjunta

Árbol probado `99a8df65ff9c169f919f7b6547fa0d3fb61f5d12`. La evidencia que se incorporó después es documental. Los focos conjuntos usan MySQL 8.4.13 aislado y la suite general usa SQLite con datos ficticios. PHP 8.4.29. La revisión frente a main confirma que no hay cambios de rutas, migraciones, configuración ni dependencias. Se conservan las 129 migraciones del acta de implantación.

- Laravel SQLite: 1.403 pruebas aprobadas, 14.397 aserciones y una omisión prevista (180 s).
- Foco conjunto MySQL: 37 pruebas y 943 aserciones conformes.
- JavaScript: 50 pruebas conformes. Vite: 89 módulos transformados. Pint y `git diff --check` conformes.
- Chrome en siete resoluciones (390×844, 768×1024, 1024×768, 1366×768, 1440×900, 1536×864 y 1920×1080), con capturas en los expedientes por entrega.

| Estado | Histórico | Alcance vigente |
| --- | ---: | ---: |
| Cerradas formalmente | 29 de 91 (31,87 %) | 29 de 79 (36,71 %) |
| Construidas y validadas en laboratorio | 47 | 38 |
| Parcialmente construidas | 14 | 11 |
| Pendientes | 1 | 1 |
| Integradas, incluidos tramos parciales | 90 | 78 |

## Aceptación y relevo

1. Almacén y Administración preparan el piloto PDA del 21/12 con nave, turno, operario y equipo identificados. Acreditar lector, cámara, etiquetas, confirmación recuperable y conciliación sin diferencias. Ante una discrepancia o una lectura incierta, detener el piloto, preservar las evidencias y continuar por el circuito clásico según el guion.
2. Administración designa un cliente para el piloto Portal y verifica en sesión autorizada el circuito clásico y sus documentos. La autorización del cliente y el acta siguen pendientes.
3. Almacén registra las medidas, recorridos y capacidades de cada nave y separa simulación de operación. Dirección coteja un cierre real autorizado, obtiene saldos medios comparables para razón de rotación y acredita la fuente de costes antes de valorar rentabilidad.
4. CASA coteja sus pendientes y la base de producción antes de recuperar la rama publicada en un worktree limpio. TRABAJO conserva su checkout principal. Se mantiene la decisión de despliegue y de alta de pilotos para una orden posterior de Dirección.

El corte queda en laboratorio. Main `50f61a1e099c48e461c7897374f1cac1ec75ecb8`, Forge `86297324` en estado Desplegado y `/up` HTTP 200 observados al cotejar la base. No se ha iniciado Benchmark 03.
