@extends('layouts.dashboard')
@section('title', 'Estación de packing')
@section('content')
@include('packing.style')
<div class="pk">
    <header class="hero"><div><a href="{{ route('packing.index', ['warehouse'=>$job->warehouse_id]) }}">← Cola de packing</a>
        <h1>{{ $order->referenceCode() }}</h1><p class="muted">{{ $warehouse->name }} · {{ $order->client->name }}</p></div>
        <span class="pill">{{ ['pending'=>'Pendiente de embalaje','packed'=>'Packing confirmado','handed'=>'Entregado a expedición'][$job->state] }}</span>
    </header>
    @if(session('packing_status'))<p class="notice" role="status">{{ session('packing_status') }}</p>@endif
    @if($errors->any())<ul class="errors" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
    @if($job->instructions)<section class="card"><h2>Instrucciones del cliente</h2><p style="white-space:pre-wrap">{{ $job->instructions }}</p></section>@endif
    @if($guided)
        <p class="notice">{{ array_sum($guided->handoff['quantities']) }} uds. preparadas en esta tanda · {{ array_sum($guided->handoff['pending']) }} uds. pendientes en el comprobante de picking</p>
    @endif
    @unless($enabled)<p class="notice">Estación deshabilitada. El historial sigue disponible.</p>@endunless
    @php
        $editable = $enabled && $job->state === 'pending';
    @endphp
    <div class="grid">
        <section class="card">
            <h2>Verificar artículos y cantidades</h2>
            @if($editable)
                <label>Buscar SKU con lector o teclado <input id="pk-scan" autocomplete="off"></label>
                <p id="pk-scan-status" role="status" class="muted"></p>
            @endif
            <div class="line"><strong>Artículo y lote</strong><strong>Pendiente</strong><strong>En bulto</strong></div>
            @foreach($lines as $line)
                <div class="line">
                    <div><strong>{{ $line['sku'] }}</strong><p>{{ $line['description'] }}</p>@if($line['lot'])<small>Lote {{ $line['lot'] }}</small>@endif</div>
                    <div>{{ $remaining[$line['line_id']] }} <small>/ {{ $line['quantity'] }}</small></div>
                    @if($editable)
                        <input form="pk-add" name="contents[{{ $line['line_id'] }}]" aria-label="Unidades de {{ $line['sku'] }}, línea {{ $line['line_id'] }}" data-pk-sku="{{ $line['sku'] }}" type="number" inputmode="numeric" min="0" max="{{ $remaining[$line['line_id']] }}" value="{{ old('contents.'.$line['line_id'], 0) }}" @disabled($remaining[$line['line_id']] === 0)>
                    @else
                        <span>{{ $line['quantity'] - $remaining[$line['line_id']] }}</span>
                    @endif
                </div>
            @endforeach
        </section>
        <div>
            @if($editable && array_sum($remaining)>0)
                <section class="card">
                    <h2>Nuevo bulto</h2>
                    <form id="pk-add" method="post" enctype="multipart/form-data" action="{{ route('packing.add', $job->id) }}">
                        @csrf
                        <input type="hidden" name="operation_key" value="{{ old('operation_key', (string) \Illuminate\Support\Str::uuid()) }}">
                        <label>Embalaje <select name="packaging">@foreach($types as $value=>$label)<option value="{{ $value }}" @selected(old('packaging') === $value)>{{ $label }}</option>@endforeach</select></label>
                        <div class="measures">
                            @foreach(['weight_g'=>'Peso (g)','length_mm'=>'Largo (mm)','width_mm'=>'Ancho (mm)','height_mm'=>'Alto (mm)'] as $name=>$label)
                                <label>{{ $label }} <input required name="{{ $name }}" type="number" inputmode="numeric" min="1" value="{{ old($name) }}"></label>
                            @endforeach
                        </div>
                        <label>Evidencia opcional <input name="evidence" type="file" accept="image/jpeg,image/png"></label>
                        <button>Registrar bulto</button>
                    </form>
                </section>
            @endif
            <section class="card">
                <h2>Bultos registrados · {{ count($parcels) }}</h2>
                @forelse($parcels as $parcel)
                    <div class="entry"><div><strong>{{ $types[$parcel->packaging] }} · {{ array_sum(json_decode($parcel->contents, true)) }} uds.</strong>
                        <p><code>{{ $parcel->code }}</code></p><small>{{ $parcel->weight_g }} g · {{ $parcel->length_mm }} × {{ $parcel->width_mm }} × {{ $parcel->height_mm }} mm</small></div>
                        <div><a href="{{ route('packing.label', [$job->id, $parcel->id]) }}" target="_blank" rel="noopener">Imprimir o reimprimir etiqueta interna</a>
                        @if($recipientPolicy)
                            <p><a href="{{ route('packing.label', [$job->id, $parcel->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Previsualizar requisitos del destinatario</a></p>
                            @php
                                $verified = $recipientChecks->get($parcel->id);
                            @endphp
                            @if($verified)
                                <p>{{ strtoupper($recipientPolicy['rules']['channel']) }} · {{ $verified->customer_label }} verificada</p>
                            @elseif($job->state !== 'handed')
                                <details><summary>Verificar etiqueta {{ strtoupper($recipientPolicy['rules']['channel']) }}</summary>
                                    <form method="post" action="{{ route('packing.recipients.verify', [$job->id, $parcel->id]) }}">
                                        @csrf
                                        <p>{{ $recipientPolicy['recipient']->name }} · {{ $recipientPolicy['recipient']->address }}</p>
                                        <label>Código interno leído <input name="internal_code" autocomplete="off" maxlength="120" required></label>
                                        <label>Etiqueta del destinatario leída <input name="label" autocomplete="off" maxlength="120" required></label>
                                        <label>Embalaje <select name="packaging">@foreach($types as $value => $name)
                                            <option value="{{ $value }}" @selected($value === $parcel->packaging)>{{ $name }}</option>
                                        @endforeach</select></label>
                                        @foreach(['weight_g' => 'Peso (g)', 'length_mm' => 'Largo (mm)', 'width_mm' => 'Ancho (mm)', 'height_mm' => 'Alto (mm)'] as $name => $label)
                                            <label>{{ $label }} <input name="{{ $name }}" type="number" inputmode="numeric" min="1" value="{{ $parcel->{$name} }}" required></label>
                                        @endforeach
                                        <button>Registrar comprobación</button>
                                    </form>
                                </details>
                            @endif
                        @endif
                        @if($parcel->evidence_mime)<p><a href="{{ route('packing.evidence', [$job->id, $parcel->id]) }}">Ver evidencia</a></p>@endif
                        @if($editable)<form method="post" action="{{ route('packing.void', [$job->id, $parcel->id]) }}">@csrf<button class="subtle">Anular bulto</button></form>@endif</div>
                    </div>
                @empty <p>Registra el primer bulto después de cotejar su contenido.</p> @endforelse
                @if($enabled && $job->state==='pending' && array_sum($remaining)===0)
                    <form method="post" action="{{ route('packing.advance', $job->id) }}">@csrf<button name="action" value="confirm">Confirmar packing</button></form>
                @elseif($enabled && ($job->state==='packed' || ($job->state==='handed' && !$job->goods_dispatch_id)))
                    <form method="post" action="{{ route('packing.advance', $job->id) }}">@csrf
                        @if ($guided)
                            @if ($guided->goods_dispatch_id)
                                <p>Albarán de la preparación #{{ $guided->goods_dispatch_id }}</p>
                            @else
                                <p>El albarán se generará a partir del comprobante de picking.</p>
                            @endif
                        @else
                            <label>ID del albarán existente @if($job->state==='packed') (opcional) @endif<input name="dispatch_id" type="number" inputmode="numeric" min="1" @required($job->state==='handed')></label>
                        @endif
                        <button name="action" value="handoff">{{ $job->state==='packed' ? 'Entregar a expedición' : 'Vincular albarán' }}</button>
                    </form>
                    @if($canReopen && $job->state === 'packed')
                        <details>
                            <summary>Corregir packing confirmado</summary>
                            <form method="post" action="{{ route('packing.reopen', $job->id) }}">
                                @csrf
                                <input type="hidden" name="operation_key" value="{{ old('operation_key', (string) \Illuminate\Support\Str::uuid()) }}">
                                <label>Motivo <input name="reason" required maxlength="1000" value="{{ old('reason') }}"></label>
                                <button class="subtle">Reabrir para corregir</button>
                            </form>
                        </details>
                    @endif
                @elseif($job->goods_dispatch_id)
                    <p>Albarán vinculado #{{ $job->goods_dispatch_id }}</p>
                @endif
            </section>
        </div>
    </div>
</div>
@if($editable)
<script>
document.getElementById('pk-scan').addEventListener('keydown', function (event) {
    if (event.key !== 'Enter') return;
    event.preventDefault();
    const sku = this.value.trim().toUpperCase();
    const matches = Array.from(document.querySelectorAll('[data-pk-sku]:not(:disabled)')).filter(field => field.dataset.pkSku.toUpperCase() === sku);
    document.getElementById('pk-scan-status').textContent = matches.length === 1 ? 'SKU localizado. Coteja y anota la cantidad.' : (matches.length ? 'SKU con varias líneas. Coteja lote y línea.' : 'SKU sin unidades pendientes.');
    if (matches.length === 1) { matches[0].focus(); matches[0].select(); }
    this.value = '';
});
</script>
@endif
@endsection
