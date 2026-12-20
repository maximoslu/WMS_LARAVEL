@if (! empty($orderProcess))
    <section class="surface-card ops-section-card grid gap-3">
        <h2>Proceso del pedido · {{ \App\Services\Stock\OrderProcesses::TEMPLATES[$orderProcess->template] }} v{{ $orderProcess->version }}</h2>
        @if ($processChecklist['steps'] !== [])
            <ul class="grid gap-1">
                @foreach ($processChecklist['steps'] as $step)
                    <li>{{ \App\Services\Stock\OrderProcesses::STEPS[$step] }} · {{ $processChecklist['checks']->has($step) ? 'Comprobado' : 'Pendiente' }}</li>
                @endforeach
            </ul>
        @endif
        @if ($processChecklist['next'] && $dispatch->status === \App\Models\GoodsDispatch::STATUS_PREPARING)
            <form method="post" class="inline-actions" action="{{ route('dispatches.process.check', $dispatch) }}">
                @csrf
                <input type="hidden" name="step" value="{{ $processChecklist['next'] }}">
                <input type="hidden" name="load" value="{{ $processChecklist['load'] }}">
                @if ($processChecklist['next'] === 'weighing')
                    <label>Peso total (g) <input class="auth-input" name="weight_g" type="number" min="1" required></label>
                @endif
                <label>Evidencia <input class="auth-input" name="evidence" required maxlength="500"></label>
                <button class="button-primary">Confirmar {{ \App\Services\Stock\OrderProcesses::STEPS[$processChecklist['next']] }}</button>
            </form>
        @endif
    </section>
@endif
