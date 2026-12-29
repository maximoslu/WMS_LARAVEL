@extends('layouts.dashboard')

@section('title', 'Portal del cliente | MAXIMO WMS')
@section('topbar_title', 'Portal del cliente')

@section('content')
    <div class="client-portal">
        @if (session('status'))
            <p class="alert alert-success" role="status">{{ session('status') }}</p>
        @endif
        @if (session('warning'))
            <p class="alert alert-error" role="alert">{{ session('warning') }}</p>
        @endif
        @if ($portal === [])
            <section class="portal-panel">
                <h1>Portal del cliente</h1>
                <p>Los indicadores operativos no están disponibles. Contacta con MAXIMO para revisar tu cuenta.</p>
            </section>
        @else
            <section class="portal-hero" aria-labelledby="portal-title">
                <div>
                    <p class="portal-eyebrow">{{ $portal['client']->name }}</p>
                    <h1 id="portal-title">Hola, {{ auth()->user()->name }}</h1>
                    <p>Consulta tus existencias y sigue tus pedidos y entradas.</p>
                    @if (filled($experience ?? []))
                        <a class="portal-hero-experience" href="#experience-welcome-title">
                            Formación y experiencia
                            @if ($experience['progress']['enabled'] ?? false)<span> · {{ $experience['progress']['level']['label'] }}</span>@endif
                            <span aria-hidden="true">↓</span>
                        </a>
                    @endif
                </div>
                <div class="portal-hero-actions">
                    <a class="portal-button portal-button--light" href="{{ route('merchandise-requests.create') }}">
                        <x-module-icon name="orders" /> Nuevo pedido
                    </a>
                    <a class="portal-button portal-button--outline" href="{{ route('stock.index') }}">
                        <x-module-icon name="stock" /> Mis existencias
                    </a>
                    @if ($portal['selfService'])
                        <a class="portal-button portal-button--outline" href="{{ route('client-portal.inbound.index') }}">
                            <x-module-icon name="receipts" /> Avisos de entrada
                        </a>
                    @endif
                </div>
            </section>

            <section class="portal-metrics" aria-label="Resumen de la operación">
                <a class="portal-metric" href="{{ route('stock.index') }}">
                    <span class="portal-icon"><x-module-icon name="stock" /></span>
                    <span class="portal-metric-label">Stock</span>
                    @if ($portal['storedPallets'] !== null)
                        <strong>{{ number_format($portal['storedPallets'], fmod($portal['storedPallets'], 1.0) === 0.0 ? 0 : 2, ',', '.') }}</strong>
                        <small>Palés almacenados</small>
                    @else
                        <strong class="portal-metric-text">Ver existencias</strong>
                        <small>Referencias y partidas</small>
                    @endif
                </a>
                <a class="portal-metric" href="#portal-orders">
                    <span class="portal-icon"><x-module-icon name="orders" /></span>
                    <span class="portal-metric-label">Pedidos activos</span>
                    <strong>{{ $portal['orderCount'] }}</strong>
                    <small>Pendientes, en preparación o parciales</small>
                </a>
                <a class="portal-metric" href="{{ $portal['arrivalUrl'] }}">
                    <span class="portal-icon portal-icon--teal"><x-module-icon name="booking-calendar" /></span>
                    <span class="portal-metric-label">Llegadas previstas</span>
                    <strong>{{ $portal['arrivalCount'] }}</strong>
                    <small>{{ $portal['arrivalPeriod'] }} · Citas confirmadas</small>
                </a>
                @if ($portal['pendingReturns'] !== null)
                    <a class="portal-metric" href="{{ route('client-portal.returns.index') }}">
                        <span class="portal-icon"><x-module-icon name="receipts" /></span>
                        <span class="portal-metric-label">Devoluciones pendientes</span>
                        <strong>{{ $portal['pendingReturns'] }}</strong>
                        <small>Solicitadas, autorizadas o en inspección</small>
                    </a>
                @endif
                <a class="portal-metric" href="#portal-incidents">
                    <span class="portal-icon portal-icon--amber"><x-module-icon name="notifications" /></span>
                    <span class="portal-metric-label">Incidencias en entradas</span>
                    <strong>{{ $portal['incidentCount'] }}</strong>
                    <small>Comunicadas en albaranes</small>
                </a>
            </section>

            <div class="portal-grid">
                <section class="portal-panel" aria-labelledby="portal-orders">
                    <header class="portal-panel-head">
                        <h2 id="portal-orders">Seguimiento de pedidos</h2>
                        <a href="{{ route('merchandise-requests.index') }}">Todos los pedidos <span aria-hidden="true">→</span></a>
                    </header>
                    <h3 class="portal-order-group" id="portal-active-orders">Pedidos activos</h3>
                    <ul class="portal-list" aria-labelledby="portal-active-orders">
                        @forelse ($portal['orders'] as $order)
                            <li class="portal-order-row">
                                <a class="portal-list-title" href="{{ route('merchandise-requests.show', $order) }}">
                                    <strong>{{ $order->referenceCode() }}</strong>
                                    @if ($order->submittedAt())
                                        <small>{{ $order->submittedAt()->timezone('Europe/Madrid')->format('d/m/Y · H:i') }}</small>
                                    @endif
                                </a>
                                <span class="portal-status merchandise-request-status--{{ $order->status }}">{{ $order->statusLabel() }}</span>
                                @if ($progress = $portal['orderProgress']->get($order->id))
                                    <x-shipment-progress :progress="$progress" :label="'Progreso de expedición de '.$order->referenceCode()" />
                                @endif
                            </li>
                        @empty
                            <li class="portal-empty">No tienes pedidos activos.</li>
                        @endforelse
                    </ul>

                    <h3 class="portal-order-group" id="portal-recent-dispatches">Expediciones recientes</h3>
                    <ul class="portal-list" aria-labelledby="portal-recent-dispatches">
                        @forelse ($portal['recentDispatches'] as $dispatch)
                            <li>
                                <div class="portal-list-title">
                                    <a class="portal-list-title" href="{{ route('merchandise-requests.show', $dispatch->merchandiseRequest) }}">
                                        <strong>{{ $dispatch->merchandiseRequest->referenceCode() }} · {{ $dispatch->dispatchNumber() }}</strong>
                                        <small>{{ $dispatch->sent_at->timezone('Europe/Madrid')->format('d/m/Y · H:i') }}</small>
                                    </a>
                                    <a class="portal-row-action" href="{{ route('client-goods-receipts.index', ['search' => $dispatch->dispatchNumber()]) }}">
                                        Ver albarán<span class="sr-only"> de {{ $dispatch->dispatchNumber() }}</span>
                                    </a>
                                </div>
                                <span class="portal-status dispatch-status--{{ $dispatch->status }}">{{ $dispatch->statusLabel() }}</span>
                            </li>
                        @empty
                            <li class="portal-empty">Todavía no hay expediciones de pedidos para mostrar.</li>
                        @endforelse
                    </ul>
                </section>

                <section class="portal-panel" aria-labelledby="portal-arrivals">
                    <header class="portal-panel-head">
                        <h2 id="portal-arrivals">Próximas llegadas</h2>
                        <a href="{{ route('bookings.calendar') }}">Calendario <span aria-hidden="true">→</span></a>
                    </header>
                    <ul class="portal-list">
                        @forelse ($portal['arrivals'] as $arrival)
                            <li>
                                <a class="portal-list-title" href="{{ route('bookings.show', $arrival) }}">
                                    <strong>{{ $arrival->referenceCode() }} · {{ $arrival->typeLabel() }}</strong>
                                    <small>{{ $arrival->scheduledWindowLabel() }}</small>
                                </a>
                                <span class="portal-status portal-status--teal">{{ $arrival->statusLabel() }}</span>
                            </li>
                        @empty
                            <li class="portal-empty">No hay entradas programadas del {{ $portal['arrivalPeriod'] }}.</li>
                        @endforelse
                    </ul>
                </section>

                <section class="portal-panel" aria-labelledby="portal-movements">
                    <header class="portal-panel-head">
                        <h2 id="portal-movements">Últimos movimientos</h2>
                        <a href="{{ route('stock.index') }}">Consultar partidas <span aria-hidden="true">→</span></a>
                    </header>
                    <ul class="portal-list">
                        @forelse ($portal['movements'] as $movement)
                            <li>
                                <span class="portal-list-title">
                                    <strong>{{ $movement->sku ?: 'Sin referencia' }}</strong>
                                    <small>{{ $movement->movement_type === 'receipt' ? 'Entrada' : 'Salida' }} · {{ $movement->effective_at->timezone('Europe/Madrid')->format('d/m/Y H:i') }}@if (filled($movement->lot)) · Lote {{ $movement->lot }}@endif</small>
                                </span>
                                <span class="portal-quantity {{ $movement->units_delta > 0 ? 'is-positive' : '' }}">{{ $movement->units_delta > 0 ? '+' : '' }}{{ number_format($movement->units_delta, 0, ',', '.') }} ud.</span>
                            </li>
                        @empty
                            <li class="portal-empty">No hay entradas ni salidas recientes en el historial.</li>
                        @endforelse
                    </ul>
                </section>

                <section class="portal-panel" id="portal-incidents" aria-labelledby="portal-incidents-title">
                    <header class="portal-panel-head">
                        <h2 id="portal-incidents-title">Incidencias en entradas</h2>
                        <a href="{{ route('client-goods-receipts.index') }}">ALBARANES <span aria-hidden="true">→</span></a>
                    </header>
                    <ul class="portal-list">
                        @forelse ($portal['incidents'] as $incident)
                            <li>
                                <span class="portal-list-title">
                                    <strong>{{ $incident->receipt_number ?: 'Entrada '.$incident->id }}</strong>
                                    <small class="portal-incident-note">{{ $incident->incident_notes ?: 'Incidencia comunicada en el albarán.' }}</small>
                                </span>
                                <a class="portal-row-action" href="{{ route('client-goods-receipts.download', $incident) }}">Descargar <span class="sr-only">albarán {{ $incident->receipt_number ?: $incident->id }}</span></a>
                            </li>
                        @empty
                            <li class="portal-empty">No hay incidencias comunicadas en tus albaranes.</li>
                        @endforelse
                    </ul>
                </section>
            </div>

            @if ($portal['selfService'])
                <div class="portal-links">
                    <a href="{{ route('client-portal.recipients.index') }}"><span class="portal-icon"><x-module-icon name="clients" /></span> Destinatarios de entrega <span aria-hidden="true">→</span></a>
                    <a href="{{ route('client-portal.orders.index') }}"><span class="portal-icon"><x-module-icon name="orders" /></span> Importar pedidos en Excel <span aria-hidden="true">→</span></a>
                    <a href="{{ route('client-portal.communications') }}"><span class="portal-icon"><x-module-icon name="notifications" /></span> Incidencias y comunicaciones <span aria-hidden="true">→</span></a>
                    <a href="{{ route('client-portal.cases.index') }}"><span class="portal-icon"><x-module-icon name="notifications" /></span> Atención y solicitudes <span aria-hidden="true">→</span></a>
                    <a href="{{ route('client-portal.reports.index') }}"><span class="portal-icon"><x-module-icon name="operations" /></span> Informes privados y programación <span aria-hidden="true">→</span></a>
                    @if (auth()->user()->portal_team_manager)
                        <a href="{{ route('client-portal.team.index') }}"><span class="portal-icon"><x-module-icon name="clients" /></span> Equipo del cliente <span aria-hidden="true">→</span></a>
                    @endif
                    <a href="{{ route('client-portal.activity.index') }}"><span class="portal-icon"><x-module-icon name="operations" /></span> Informes y servicio <span aria-hidden="true">→</span></a>
                    @if ($portal['pendingReturns'] !== null)
                        <a href="{{ route('client-portal.returns.index') }}"><span class="portal-icon"><x-module-icon name="receipts" /></span> Devoluciones <span aria-hidden="true">→</span></a>
                    @endif
                </div>
            @endif

            @include('client.portal.extension-links', ['extensions' => $portal['extensions']])

            @include('client.experience.welcome')

            <details class="portal-panel portal-today">
                <summary>Indicadores operativos de Hoy</summary>
                <div class="portal-today-items">
                    @foreach ($todayIndicators as $indicator)
                        @if ($indicator['url'])
                            <a href="{{ $indicator['url'] }}">
                                <strong>{{ $indicator['count'] }}</strong>
                                <span>{{ $indicator['label'] }}</span>
                                <small>{{ $indicator['period'] }}</small>
                            </a>
                        @endif
                    @endforeach
                </div>
            </details>
        @endif

        @php($pendingModules = collect($navigationSections)->pluck('children')->flatten(1)->where('pending_count', '>', 0))
        @if ($pendingModules->isNotEmpty())
            <section class="portal-panel" aria-labelledby="portal-unread">
                <header class="portal-panel-head">
                    <h2 id="portal-unread">Avisos sin leer</h2>
                    <a href="{{ route('notifications.index') }}">Abrir notificaciones <span aria-hidden="true">→</span></a>
                </header>
                <div class="portal-links">
                    @foreach ($pendingModules as $module)
                        <a class="ops-index-link has-pending" href="{{ route($module['display_route']) }}">
                            <span>{{ $module['display_title'] }}</span>
                            <span>{{ $module['pending_count'] }} aviso{{ $module['pending_count'] === 1 ? '' : 's' }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        <details class="portal-panel portal-today">
            <summary>Agenda de BOOKING</summary>
            <header class="portal-panel-head portal-agenda-head">
                <h2>{{ $bookingCalendarStart->format('d/m') }}–{{ $bookingCalendarEnd->format('d/m/Y') }}</h2>
                <a href="{{ route('bookings.calendar') }}">Abrir agenda <span aria-hidden="true">→</span></a>
            </header>
            <div class="portal-week">
                @foreach ($bookingCalendarDays as $day)
                    <section>
                        <h3>{{ $day['date']->locale('es')->dayName }} <span>{{ $day['date']->format('d/m') }}</span></h3>
                        <ul class="portal-list">
                            @forelse ($day['bookings'] as $booking)
                                <li>
                                    <a class="portal-list-title" href="{{ route('bookings.show', $booking) }}">
                                        <strong>{{ $booking->referenceCode() }} · {{ $booking->typeLabel() }}</strong>
                                        <small>{{ $booking->scheduledWindowLabel() }} · {{ $booking->pallets_expected ?? 0 }} palés</small>
                                    </a>
                                    <span class="portal-status portal-status--teal">{{ $booking->statusLabel() }}</span>
                                </li>
                            @empty
                                <li class="portal-empty">Sin actividad</li>
                            @endforelse
                        </ul>
                    </section>
                @endforeach
            </div>
        </details>
    </div>
@endsection
