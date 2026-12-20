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
        header { display: flex; align-items: center; flex-wrap: wrap; gap: 2mm 4mm; }
        header img { display: block; width: 36mm; max-width: 100%; height: auto; }
        svg { display: block; width: 100%; height: auto; margin: 3mm 0; }
        @page { margin: 5mm; }
        @media print { article { break-inside: avoid; } }
    </style>
</head>
<body>
    <article>
        <header>
            <img src="{{ asset('brand/maximo-logo-horizontal.png') }}" alt="MAXIMO" width="136">
            <strong>Matrícula interna</strong>
        </header>
        <h1>{{ $unit->code }}</h1>
        {!! $barcode !!}
        <p>{{ $unit->client?->name }} · {{ $unit->kind === 'pallet' ? 'Palé' : 'Bulto' }} · {{ $unit->quantity() }} uds</p>
        <p>{{ $unit->contents['sku'] }} · Lote {{ $unit->contents['lot'] }}</p>
        <x-shelf-life :dates="$unit->contents['shelf_life']" />
    </article>
</body>
</html>
