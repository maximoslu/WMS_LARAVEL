<!doctype html>
<html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Etiqueta interna {{ $parcel->code }}</title>
<style>body{font:15px system-ui;margin:16px;color:#111}article{width:min(96vw,100mm);border:1px solid;padding:4mm;box-sizing:border-box}h1{font-size:22px;margin:0 0 4mm}p{margin:2mm 0}code{font-size:15px;font-weight:700;overflow-wrap:anywhere}svg{width:100%;height:17mm}button{margin:10px 0;min-height:44px}@media print{body{margin:0}button{display:none}article{width:100mm}}</style>
<button onclick="window.print()">Imprimir etiqueta</button>
<article>
    <h1>MAXIMO WMS · Bulto interno</h1>
    <p><strong>Uso interno de almacén.</strong> Etiqueta de transportista no incluida.</p>
    <p>{{ $order->referenceCode() }} · Bulto #{{ $parcel->id }}</p>
    <p>{{ $type }} · {{ array_sum(json_decode($parcel->contents, true)) }} unidades · {{ $parcel->weight_g }} g</p>
    <p>{{ $parcel->length_mm }} × {{ $parcel->width_mm }} × {{ $parcel->height_mm }} mm</p>
    {!! \App\Support\Stock\LogisticBarcode::packingSvg($parcel->code) !!}
    <p><code>{{ $parcel->code }}</code></p>
    @if($recipientCheck)
        @php
            $snapshot = json_decode($recipientCheck->snapshot, true);
        @endphp
        <p>{{ strtoupper($snapshot['channel']) }} · {{ $snapshot['recipient'] }}</p>
        <p>Etiqueta de destinatario verificada <code>{{ $recipientCheck->customer_label }}</code></p>
    @endif
</article>
</html>
