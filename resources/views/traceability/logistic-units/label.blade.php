<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $unit->code }} | Etiqueta MAXIMO WMS</title>
    <style>
        body { margin: 0; color: #141414; background: #fff; font: 12pt Arial, sans-serif; }
        article { box-sizing: border-box; width: min(100%, 150mm); padding: 5mm; border: 1px solid; }
        h1 { font-size: 15pt; overflow-wrap: anywhere; }
        p { margin: .4em 0; }
        svg { display: block; width: 100%; height: auto; margin: 3mm 0; }
        @page { margin: 5mm; }
        @media print { article { break-inside: avoid; } }
    </style>
</head>
<body>
    <article>
        <strong>MAXIMO WMS · Matrícula interna</strong>
        <h1>{{ $unit->code }}</h1>
        {!! $barcode !!}
        <p>{{ $unit->client?->name }} · {{ $unit->kind === 'pallet' ? 'Palé' : 'Bulto' }} · {{ $unit->quantity() }} uds</p>
        <p>{{ $unit->contents['sku'] }} · Lote {{ $unit->contents['lot'] }}</p>
        <x-shelf-life :dates="$unit->contents['shelf_life']" />
    </article>
</body>
</html>
