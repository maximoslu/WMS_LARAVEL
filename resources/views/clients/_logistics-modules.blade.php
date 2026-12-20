@php
    $environmentLabel = fn (bool $enabled): string => $enabled ? 'Disponible en laboratorio' : 'Desactivado en este entorno';
    $modules = [
        ['Circuito tradicional', $logisticsCapabilities['traditional'] ? 'Activo' : 'Cliente inactivo', 'Pedidos, stock, preparación, expedición y albaranes.'],
        ['Reservas de stock', $logisticsCapabilities['stock_reservations'] ? 'Activadas para el cliente' : 'Sin activar para el cliente', 'La reserva compromete disponibilidad. El descuento se aplica en el albarán de salida.'],
        ['Ubicación dirigida', $environmentLabel($logisticsCapabilities['putaway']), 'Requiere piloto abierto y permisos de cliente y nave.'],
        ['PDA', 'Permisos operativos', 'El acceso al terminal y sus tareas requiere usuario, dispositivo y alcance operativo.'],
        ['Picking guiado', $environmentLabel($logisticsCapabilities['guided_picking_lab']), 'Requiere permisos de cliente y nave.'],
        ['Oleadas', $environmentLabel($logisticsCapabilities['waves_available']), 'Requieren picking guiado, zona y ubicación de consolidación.'],
        ['Packing y requisitos B2B/FBA', 'Configuración por nave', 'Packing requiere perfil activo para cliente y nave. Los controles B2B/FBA dependen también del destinatario y del entorno de procesos.'],
        ['Procesos, cross-docking y calidad', $environmentLabel($logisticsCapabilities['order_processes']), 'Los procesos U11 requieren plantilla publicada para cliente y nave. Cross-docking enlaza unidades de una entrada aplicada.'],
        ['Portal', $logisticsCapabilities['portal'] ? 'Disponible con permisos' : 'Cliente inactivo', 'Pedidos, citas, existencias y documentos del titular.'],
        ['Autoservicio del cliente', \App\Http\Middleware\EnsureClientPortalSelfService::allowsClient($client) ? 'Disponible con permisos' : 'Desactivado en este entorno',
            'Incluye avisos de entrada, Excel, atención, devoluciones, informes y equipo.'],
        ['Facturación en el portal', $logisticsCapabilities['billing_portal'] ? 'Disponible con permisos' : 'Desactivada en este entorno', 'Se muestran las facturas y liquidaciones compartidas. Los delegados requieren permiso de facturación.'],
        ['Integraciones simuladas', $environmentLabel($logisticsCapabilities['integrations_lab']), 'Requieren conexión del cliente y permisos explícitos.'],
    ];
@endphp

<fieldset class="item-catalog-section" id="modulos-logisticos">
    <legend>Módulos y dependencias</legend>
    <p class="helper-text">La tabla muestra el estado guardado y la disponibilidad del entorno. Las autorizaciones de cliente, nave y usuario se comprueban por separado.</p>
    <dl class="item-form-grid">
        @foreach ($modules as [$name, $status, $dependency])
            <div class="auth-field">
                <dt><strong>{{ $name }}</strong></dt>
                <dd>{{ $status }} <small class="helper-text">{{ $dependency }}</small></dd>
            </div>
        @endforeach
    </dl>
</fieldset>
