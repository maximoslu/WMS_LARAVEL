@if ($canReserve || $reservations->isNotEmpty())
    <section class="surface-card compact-card" aria-labelledby="order-reservations-heading">
        <h3 id="order-reservations-heading">Reservas de mercancía</h3>

        @foreach ($merchandiseRequest->lines as $line)
            @php
                $entries = $reservations->get($line->id, collect());
                $choices = $reservationBatches->get($line->item_id, collect())
                    ->filter(fn ($batch) => $batchAvailability[$batch->id]['available'] > 0
                        && app(\App\Services\Stock\StockReservations::class)->matchesBatch($line, $batch));
            @endphp
            @if ($entries->isNotEmpty() || ($canReserve && $choices->isNotEmpty()))
                <div class="order-meta-item">
                    <strong>{{ $line->item?->sku }} · {{ $line->item?->description }}</strong>
                    <p>{{ number_format($entries->sum('remaining_units'), 0, ',', '.') }} uds reservadas para este pedido</p>
                </div>
            @endif

            @unless ($isClient)
                @foreach ($entries as $entry)
                    <details>
                        <summary>{{ $entry->batch?->lot ?? 'Partida histórica' }} · {{ $entry->batch?->pickingLocationLabel() ?? 'Sin ubicación' }} · {{ $entry->remaining_units }} uds pendientes</summary>
                        @if ($canReserve && $entry->remaining_units > 0 && $entry->batch)
                            @include('merchandise-requests.reservation-form', ['entry' => $entry])
                        @endif
                        <ul>
                            @foreach ($entry->events as $event)
                                <li>{{ $event->created_at->timezone('Europe/Madrid')->format('d/m/Y H:i') }} · {{ match ($event->event) {
                                    'created' => 'Alta', 'modified' => 'Modificación', 'released' => 'Liberación',
                                    'consumed' => 'Expedición', 'expired' => 'Caducidad', 'relocated' => 'Reubicación',
                                    'redistributed' => 'Reparto', default => 'Rectificación',
                                } }} · {{ $event->before_units }} → {{ $event->after_units }} uds
                                    @if ($event->reason) · {{ $event->reason }} @endif
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endforeach
                @if ($canReserve && $choices->isNotEmpty())
                    <details>
                        <summary>Reservar {{ $line->item?->sku }}</summary>
                        @include('merchandise-requests.reservation-form', ['entry' => null])
                    </details>
                @endif
            @endunless
        @endforeach
    </section>
@endif