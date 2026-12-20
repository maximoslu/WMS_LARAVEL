@if ($extensions !== [])
    <nav class="portal-links" aria-label="Servicios adicionales">
        @foreach ($extensions as $module)
            <a href="{{ route($module['route']) }}">
                @isset($module['icon'])
                    <span class="portal-icon"><x-module-icon :name="$module['icon']" /></span>
                @endisset
                {{ $module['label'] }}
                <span aria-hidden="true">→</span>
            </a>
        @endforeach
    </nav>
@endif
