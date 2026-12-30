<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Capturar albarán | MAXIMO WMS</title>
    <link rel="icon" type="image/png" href="{{ asset('brand/maximo-icon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="brand-body">
    <main class="receipt-capture-mobile surface-card" data-receipt-mobile
        @if ($canCapture)
            data-inspect-url="{{ route('goods-receipts.capture.inspect') }}"
            data-send-url="{{ route('goods-receipts.capture.receive') }}"
        @endif>
        <img src="{{ asset('brand/maximo-logo-horizontal.png') }}" alt="MAXIMO Servicios Logísticos" width="158" class="receipt-capture-mobile__logo">
        <h1>Capturar albarán</h1>

        @if ($canCapture)
            <p data-mobile-feedback class="receipt-documents__feedback" role="status">Comprobando la sesión de captura…</p>
            <div class="receipt-capture-mobile__controls" data-mobile-controls hidden>
                <p>Selecciona un PDF o reúne hasta ocho fotos del mismo albarán. Límite del conjunto 50 MB.</p>
                <div class="receipt-documents__actions">
                    <button class="button-primary" data-mobile-camera-button type="button">Hacer foto</button>
                    <button class="button-secondary" data-mobile-pick-button type="button">Seleccionar archivo</button>
                </div>
                <input type="file" class="sr-only" tabindex="-1" data-mobile-camera accept="image/jpeg,image/png" capture="environment">
                <input type="file" class="sr-only" tabindex="-1" data-mobile-picker accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" multiple>
                <ol class="receipt-capture-mobile__files" data-mobile-files></ol>
                <button type="button" class="button-primary" data-mobile-send disabled>Enviar al borrador</button>
            </div>
            <p data-mobile-done hidden>Albarán recibido. Puedes volver al ordenador.</p>
        @elseif ($signedIn)
            <p>Abre el enlace con la misma cuenta de Almacén o Administración que inició la captura.</p>
        @else
            <p>Entra con la misma cuenta de MAXIMO WMS del ordenador. Vuelve a esta pestaña al terminar.</p>
            <div class="receipt-documents__actions">
                <a class="button-primary" href="{{ route('login') }}" target="_blank" rel="noopener noreferrer">Iniciar sesión</a>
                <button type="button" class="button-secondary" data-mobile-refresh>Ya he iniciado sesión</button>
            </div>
        @endif
    </main>
</body>
</html>
