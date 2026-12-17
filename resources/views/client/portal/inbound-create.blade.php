@extends('layouts.dashboard')

@section('title', 'Nuevo aviso de entrada | MAXIMO WMS')
@section('topbar_title', 'Nuevo aviso de entrada')

@section('content')
    <div class="client-portal">
        <a class="portal-row-action" href="{{ route('client-portal.inbound.index') }}">← Avisos de entrada</a>
        <section class="portal-panel">
            <h1>Nuevo aviso de entrada</h1>
            <p>Indica qué mercancía esperas traer en una cita aprobada o planificada.</p>
        </section>

        @if ($bookings->isEmpty() || $items->isEmpty())
            <section class="portal-panel">
                <p>{{ $bookings->isEmpty() ? 'Necesitas una cita de entrada aprobada o planificada con nave asignada.' : 'Tu catálogo no tiene artículos activos.' }}</p>
                <a class="portal-button" href="{{ route('bookings.create') }}">Solicitar cita de entrada</a>
            </section>
        @else
            <form class="portal-panel portal-form" action="{{ route('client-portal.inbound.store') }}" method="POST" data-portal-inbound>
                @csrf
                <label>
                    Cita de entrada
                    <select class="auth-input" name="booking_id" required>
                        <option value="">Selecciona una cita</option>
                        @foreach ($bookings as $booking)
                            <option value="{{ $booking->id }}" @selected((int) old('booking_id') === $booking->id)>{{ $booking->referenceCode() }} · {{ $booking->scheduledWindowLabel() }}</option>
                        @endforeach
                    </select>
                </label>

                @if ($errors->any())
                    <ul class="auth-error" role="alert">
                        @foreach ($errors->all() as $error) <li>{{ $error }}</li> @endforeach
                    </ul>
                @endif

                @php($initialLines = array_values((array) old('lines', [[]])))
                <div data-portal-lines class="portal-form">
                    @foreach ($initialLines as $row => $line)
                        @include('client.portal.inbound-line', ['row' => $row, 'line' => $line])
                    @endforeach
                </div>
                <template data-portal-line-template>
                    @include('client.portal.inbound-line', ['row' => '__ROW__', 'line' => []])
                </template>
                <div class="portal-form-actions">
                    <button class="portal-button" type="button" data-portal-line-add>Añadir artículo</button>
                    <button class="button-primary portal-button" type="submit">Registrar aviso</button>
                </div>
            </form>
        @endif
    </div>
@endsection
