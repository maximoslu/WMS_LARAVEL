@props([
    'variant' => 'app',
])

<footer class="app-footer app-footer--{{ $variant }}">
    @if ($variant === 'app' && app(\App\Services\ClientExperience\PortalExperience::class)->availableFor(auth()->user()))
        @php($content = app(\App\Services\ClientExperience\PortalExperience::class)->corporate())
        <div class="app-footer__inner portal-experience-footer">
            <img src="{{ asset('brand/maximo-logo-horizontal.png') }}" alt="Máximo Servicios Logísticos" width="132" loading="lazy">
            @if (filled($content['slogan'] ?? null))
                <p>{{ $content['slogan'] }}</p>
            @endif
        </div>
    @endif
    <div class="app-footer__inner">
        <p class="app-footer__copy">
            © 2026 · WMS creado y desarrollado por Jorge Monge. Soluciones web corporativas para empresas que buscan control, eficiencia y trazabilidad.
        </p>
        <a
            href="https://www.jorgemonge.es"
            class="app-footer__link"
            target="_blank"
            rel="noopener noreferrer"
        >
            www.jorgemonge.es
        </a>
    </div>
</footer>
