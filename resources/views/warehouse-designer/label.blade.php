<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $location->code }} · Etiqueta de ubicación</title>
    <style>
        body { font: 16px system-ui; margin: 24px; color: #172c3c; }
        article { width: min(96mm, 100%); border: 1px solid; padding: 5mm; box-sizing: border-box; text-align: center; }
        svg { display: block; width: 100%; max-height: 28mm; margin: 3mm auto; fill: #000; }
        strong { font-size: 22px; overflow-wrap: anywhere; }
        @media print { button { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <article>
        <p>{{ $location->fullDisplayLabel() }}</p>
        {!! $barcode !!}
        <strong>{{ $location->code }}</strong>
    </article>
    <p><button onclick="window.print()">Imprimir etiqueta</button></p>
</body>
</html>
