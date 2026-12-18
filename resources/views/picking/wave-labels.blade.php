<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Etiquetas de cubeta · Máximo WMS</title>
    <style>
        body { font-family: system-ui, sans-serif; margin: 1.5rem; }
        .labels { display: flex; flex-wrap: wrap; gap: .75rem; }
        article { border: 1px solid #222; width: 70mm; padding: 3mm; text-align: center; break-inside: avoid; }
        article svg { width: 100%; max-height: 18mm; }
        p { margin: .35rem 0; }
        @media print { header { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <header>
        <h1>Etiquetas de cubeta · Oleada {{ $wave->id }}</h1>
        <p>Imprime desde el navegador y fija una etiqueta en cada cubeta.</p>
    </header>
    <div class="labels">
        @foreach ($wave->orders as $member)
            @continue($member->picking->cancelled_at)
            <article>
                {!! \App\Support\Stock\LogisticBarcode::toteSvg($member->tote) !!}
                <p><strong>{{ $member->tote }}</strong></p>
                <p>{{ $member->picking->order->referenceCode() }} · Carro {{ $wave->cart }}</p>
            </article>
        @endforeach
    </div>
</body>
</html>
