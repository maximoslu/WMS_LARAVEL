<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Previsualización {{ strtoupper($preview['rules']['channel']) }} · {{ $order->referenceCode() }}</title>
    <style>
        body{max-width:42rem;margin:2rem auto;padding:0 1rem;font:1rem system-ui;color:#122b38}
        section{padding:1rem;border:1px solid #9aabb4;border-radius:.5rem}th,td{text-align:left;padding:.4rem;border-bottom:1px solid #cdd7dc}
        table{width:100%;border-collapse:collapse}.invalid{color:#8e2620}code{overflow-wrap:anywhere}
        @media print{body{margin:0}.screen-only{display:none}}
    </style>
</head>
<body>
<main>
    <p class="screen-only"><a href="{{ route('packing.show', $job->id) }}">Volver a packing</a></p>
    <h1>Previsualización {{ strtoupper($preview['rules']['channel']) }}</h1>
    <p><strong>Muestra de comprobación interna.</strong> Usa la etiqueta definitiva que proporcione el destinatario.</p>
    <section>
        <h2>{{ $preview['recipient']->name }}</h2>
        <p>{{ $preview['recipient']->address }}</p>
        <p>{{ $order->referenceCode() }} · Bulto <code>{{ $parcel->code }}</code></p>
        <p>Prefijo esperado <code>{{ $preview['rules']['label_prefix'] }}</code></p>
        <p>Embalaje {{ $type }} · <strong @class(['invalid' => ! $preview['packaging_valid']])>{{ $preview['packaging_valid'] ? 'Admitido' : 'Fuera de regla' }}</strong></p>
        <table>
            <thead><tr><th>Medición</th><th>Registrada</th><th>Máxima</th><th>Estado</th></tr></thead>
            <tbody>
            @foreach (['weight_g' => ['Peso', 'g'], 'length_mm' => ['Largo', 'mm'], 'width_mm' => ['Ancho', 'mm'], 'height_mm' => ['Alto', 'mm']] as $field => [$label, $unit])
                @php
                    $check = $preview['checks'][$field];
                @endphp
                <tr>
                    <th scope="row">{{ $label }}</th>
                    <td>{{ $check['value'] }} {{ $unit }}</td>
                    <td>{{ $check['maximum'] === null ? 'Sin límite configurado' : $check['maximum'].' '.$unit }}</td>
                    <td @class(['invalid' => ! $check['valid']])>{{ $check['valid'] ? 'Conforme' : 'Fuera de regla' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </section>
</main>
</body>
</html>
