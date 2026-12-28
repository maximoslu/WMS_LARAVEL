<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recuentos de inventario · Terminal PDA</title>
    @vite('resources/css/pda-terminal.css')
</head>
<body class="pda-body">
<div class="pda-shell">
    <header class="pda-topbar">
        <img src="{{ asset('brand/maximo-logo-horizontal.png') }}" width="108" height="46" alt="Máximo Servicios Logísticos">
        <span class="pda-product">Terminal PDA</span>
    </header>
    <main class="pda-main">
        <nav class="pda-task-nav" aria-label="Navegación">
            <a class="pda-button pda-button--secondary pda-button--small" href="{{ auth()->check() ? route('stock.counts.index') : route('pda.terminal') }}">Volver a {{ auth()->check() ? 'inventario' : 'tareas' }}</a>
            @isset($inventory)
                <a class="pda-button pda-button--secondary pda-button--small" href="{{ route('pda.inventory.index') }}">Mis recuentos</a>
            @endisset
        </nav>

        @if (session('status')) <p class="pda-notice" role="status">{{ session('status') }}</p> @endif
        @if ($errors->any()) <p class="pda-notice" role="alert">{{ $errors->first() }}</p> @endif

        @isset($inventory)
            <div class="pda-heading"><h1>Recuento #{{ $inventory->id }}</h1><p>{{ $inventory->client->name }} · Zona {{ $inventory->scope_filters['zone'] }}</p></div>
            <div class="pda-records">
                @forelse ($lines as $line)
                    @php($identity = $line->identity)
                    <details class="pda-card pda-disclosure" @if ($loop->first) open @endif>
                        <summary>
                            <strong>{{ $identity['location_code'] }} · {{ $identity['sku'] }}</strong>
                            <span class="pda-help">{{ $identity['label'] ?? $identity['lot'] }} · {{ $line->state === 'second' ? 'Segundo recuento' : 'Primer conteo' }}</span>
                        </summary>
                        <form class="pda-form" method="post" action="{{ route('pda.inventory.read', [$inventory->id, $line->id]) }}" data-count-scan>
                            @csrf
                            <input type="hidden" name="version" value="{{ $line->version }}">
                            <input type="hidden" name="round" value="{{ $line->state === 'second' ? 2 : 1 }}">
                            <label for="location-{{ $line->id }}">Ubicación</label>
                            <input id="location-{{ $line->id }}" name="location" type="text" maxlength="100" autocomplete="off" autocapitalize="off" spellcheck="false" required>
                            <label for="item-{{ $line->id }}">Artículo · SKU o código de barras</label>
                            <input id="item-{{ $line->id }}" name="item" type="text" maxlength="191" autocomplete="off" autocapitalize="off" spellcheck="false" required>
                            @if ($identity['label'] !== null)
                                <label for="label-{{ $line->id }}">Matrícula</label>
                                <input id="label-{{ $line->id }}" name="label" type="text" maxlength="191" autocomplete="off" autocapitalize="off" spellcheck="false" required>
                            @elseif ($identity['lot'] !== \App\Support\Stock\LotNormalizer::NO_LOT)
                                <label for="lot-{{ $line->id }}">Lote</label>
                                <input id="lot-{{ $line->id }}" name="lot" type="text" maxlength="191" autocomplete="off" autocapitalize="off" spellcheck="false" required>
                            @endif
                            <label for="physical-{{ $line->id }}">Cantidad física en unidades</label>
                            <input id="physical-{{ $line->id }}" name="physical" type="number" inputmode="numeric" min="0" max="2147483647" required>
                            <button class="pda-button pda-button--primary">Registrar conteo</button>
                        </form>
                    </details>
                @empty
                    <p class="pda-card">No tienes lecturas pendientes en esta sesión.</p>
                @endforelse
            </div>
            {{ $lines->links() }}
        @else
            <div class="pda-heading"><h1>Mis recuentos</h1></div>
            <div class="pda-list pda-records">
                @forelse ($sessions as $session)
                    <article class="pda-card">
                        <h2><a href="{{ route('pda.inventory.show', $session->id) }}">Recuento #{{ $session->id }} · {{ $session->client->name }}</a></h2>
                        <p>Zona {{ $session->scope_filters['zone'] }} · {{ $session->pending }} pendientes</p>
                    </article>
                @empty
                    <p class="pda-card">No tienes recuentos abiertos asignados.</p>
                @endforelse
            </div>
            {{ $sessions->links() }}
        @endisset
    </main>
</div>
<script>
    for (const form of document.querySelectorAll('[data-count-scan]')) {
        const fields = Array.from(form.querySelectorAll('input[type="text"], input[type="number"]'));
        for (const [index, field] of fields.entries()) {
            field.addEventListener('keydown', (event) => {
                if (event.key !== 'Enter' || index === fields.length - 1) return;
                event.preventDefault();
                if (field.reportValidity()) fields[index + 1].focus();
            });
        }
    }
</script>
</body>
</html>
