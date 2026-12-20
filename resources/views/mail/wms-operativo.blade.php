<x-mail::layout>
<x-slot:header>
<x-mail::header :url="config('app.url')">
<img src="{{ asset('brand/maximo-logo-horizontal.png') }}" width="164" alt="MÁXIMO Servicios Logísticos" style="width: 164px; max-width: 100%; height: auto;">
</x-mail::header>
</x-slot:header>

# {{ $greeting ?: 'Información de MAXIMO WMS' }}

@foreach ($introLines as $line)
<p>{{ $line }}</p>
@endforeach

@if (isset($actionText, $actionUrl))
<x-mail::button :url="$actionUrl">
{{ $actionText }}
</x-mail::button>
@endif

@foreach ($outroLines as $line)
<p>{{ $line }}</p>
@endforeach

<p>{{ $salutation ?: 'Equipo de MAXIMO WMS' }}</p>

<x-slot:footer>
<x-mail::footer>
MÁXIMO Servicios Logísticos
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
