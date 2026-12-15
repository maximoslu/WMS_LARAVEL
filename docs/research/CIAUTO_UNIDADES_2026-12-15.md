# CIAUTO-UNIDADES · Gestión de mercancía por unidades

## Control 1 · 15/12/2026 13:31 Madrid · Administración / TRABAJO

Rama de desarrollo `codex/ciauto-unidades` desde `d8c1c621c73b5d589964068957715fab6b6ecf73`. Forge muestra el despliegue [85767625](https://forge.laravel.com/maximo-servicios-logisticos/wms-production/3225771/deployments/85767625) finalizado en ese SHA. La carpeta principal de TRABAJO sigue en `39d4212`, con seis archivos modificados y archivos sin seguimiento preservados. U04.1 permanece publicada en su propia rama en `acdda6e`. CASA no se puede inspeccionar desde TRABAJO. Avance formal Ubika 20/91 según su último relevo.

Autorizado desplegar y convertir únicamente referencias P de CiAuto. Pendientes identificación por ID, diagnóstico, implementación, pruebas aisladas, copia, conciliación y validación. PHP tiene PDO SQLite y MySQL. Aún no hay resultados de pruebas de esta intervención. Saldo no visible.

DEC-001. Identifica CASA o TRABAJO, revisa AGENTS.md, memoria y relevo. Comprueba carpeta, estado, rama, HEAD, remoto y SHA activo en Forge. Preserva todos los cambios previos y U04.1. Continúa en `codex/ciauto-unidades` sobre el main vigente.

DEC-002. Guarda y publica controles y trabajo parcial solo en desarrollo. Actualiza informe, registro, memoria y resumen compartido. Prepara relevo al 20 %, detén el desarrollo al 10 % y entrega el informe al 5 % si el saldo está visible. Primera acción: verificar aislamiento de pruebas y trazar dependencias entre cantidades, ocupación, matrículas, reservas y documentos antes de editar reglas. No iniciar U04.1.

## Control 2 · 15/12/2026 13:38 12a15ri15 · Administración / TRABAJO

Primer bloque en desarrollo desde el control publicado 225dff9. Migración aditiva, configuración administrativa de cliente, excepciones de artículo y diagnóstico de solo lectura con huella. La aplicación conserva cantidades, ocupación e historial durante la simulación. Todavía faltan operativa integral y ejecución transaccional. En Forge, la búsqueda por nombre y código devolvió como única coincidencia TI AUTOMOTIVE, código TIAUTO, ID 4. La consulta de identidad es 15494650. La identificación como CiAuto requiere cotejo explícito antes de cualquier cambio si la denominación sigue siendo ambigua. El diagnóstico agregado corregido 15494718 aún no ha mostrado salida en Forge.

Entorno independiente verificado. PHP con PDO SQLite y MySQL, dependencias instaladas desde los ficheros de bloqueo y MySQL 8.4.13 disponible solo en 127.0.0.1:33317, contenedor maximo-ciauto-mysql y base ficticia wms_ciauto_test. El worktree carece de .env real. Se preparó un bootstrap local que migra de forma aditiva mediante migrate. Primera acción exacta: ejecutar las pruebas de configuración y diagnóstico, y revisar la semántica de líneas de pedido y asignaciones antes de cambiar producción. No se modificaron datos de producción.

## Control 3 · 15/12/2026 13:46 12a15ri15 · Administración / TRABAJO

El recuento productivo base está en Forge 15494833. Mantener el detalle de inventario y los datos de negocio en Forge. En el laboratorio se validaron configuración, permisos, auditoría, simulación y una entrada sin ocupación ficticia con 4 pruebas y 38 aserciones en SQLite y MySQL 8.4.13. Vite inicial compiló 69 módulos. Se corrigió la prueba que heredaba picos aleatorios del factory. Se incorporaron variantes de pedido por unidades, preparación parcial y conversión con copia privada, huella y auditoría. Estas últimas adiciones tienen pruebas escritas pendientes de ejecución. La primera pasada de preparación llegó a la aplicación de stock y detectó una importación PHP ausente que ya se corrigió.

Primera acción exacta. Ejecutar regresiones focalizadas en los dos motores con el bootstrap de prueba aditivo, corregir cualquier defecto y ejecutar la suite y el build finales. Revisar importadores, reubicaciones, ocupación, facturación, flujo visual y operaciones abiertas. En Forge solo se han hecho lecturas. El corte y la conversión siguen pendientes.

## Control 4 · 15/12/2026 13:50 12a15ri15 · Administración / TRABAJO

Jorge confirmó que CiAuto es TI AUTOMOTIVE (TIAUTO, ID interno 4). Ya pasan 6 pruebas y 67 aserciones en cada motor, con cobertura de entrada, preparación, conversión, copia, discrepancia, exclusiones y reintento. Se ajustaron importación, conteo operativo de ocupación y reparto de unidades sueltas. Se publica antes de lanzar la suite. Primera acción exacta: ejecutar las regresiones, comprobar el laboratorio visual y conciliar operaciones abiertas y partidas ambiguas mediante Forge. Mantener el avance formal de Ubika y U04.1 separados. Sin escrituras productivas.
