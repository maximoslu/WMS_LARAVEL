@extends('layouts.dashboard')

@php
    $title = $operator ? 'Editar operario' : 'Crear operario';
@endphp
@section('title', $title.' | MAXIMO WMS')
@section('topbar_title', $title)

@section('content')
    <div class="wms-list-page wms-admin-page">
        <section class="surface-card compact-card ops-page-header">
            <div class="ops-page-headline">
                <h2 class="ops-page-title page-title-compact">{{ $title }}</h2>
                @if ($operator)
                    <span class="status-badge {{ $operator->active ? 'status-badge--active' : 'status-badge--inactive' }}">{{ $operator->active ? 'Activo' : 'Inactivo' }}</span>
                @endif
                <div class="action-buttons">
                    <a class="button-secondary compact-button" href="{{ route('operators.index') }}">Volver a operarios</a>
                    @if ($operator)
                        <a class="button-secondary compact-button" href="{{ route('operators.activity.index', ['worker_id' => $operator->id]) }}">Ver actividad</a>
                    @endif
                </div>
            </div>
        </section>

        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-error" role="alert">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="surface-card compact-card item-form-card">
            <form method="POST" action="{{ $operator ? route('operators.update', $operator) : route('operators.store') }}" class="item-form">
                @csrf
                @if ($operator)
                    @method('PUT')
                @endif
                <div class="item-form-grid form-grid">
                    <label class="auth-field">
                        <span>Nombre y apellidos</span>
                        <input class="auth-input" type="text" name="name" value="{{ old('name', $operator?->name) }}" autocomplete="name" maxlength="255" required>
                    </label>
                    <label class="auth-field">
                        <span>Nombre de usuario</span>
                        <input class="auth-input" type="text" name="username" value="{{ old('username', $operator?->username) }}"
                               autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="juan.garcia" minlength="3" maxlength="64" required>
                    </label>
                    <label class="auth-field">
                        <span>Correo electrónico (opcional)</span>
                        <input class="auth-input" type="email" name="email" value="{{ old('email', $operator?->email) }}" autocomplete="off" maxlength="255">
                    </label>
                    <div class="auth-field">
                        <span>Rol</span>
                        <strong>Operario de almacén</strong>
                    </div>
                </div>

                @unless ($operator)
                    @include('operators.password-fields', ['label' => 'Contraseña inicial'])
                    <input type="hidden" name="active" value="0">
                    <label class="toggle-field">
                        <input type="checkbox" name="active" value="1" @checked(old('active', true))>
                        Activar la cuenta al crearla
                    </label>
                @endunless

                @php
                    $selectedWarehouses = array_map('intval', (array) old('warehouse_ids', $operator?->operatorWarehouses->modelKeys() ?? []));
                    $selectedClients = (array) old('warehouse_clients', $scopes);
                @endphp
                <fieldset class="surface-card compact-card">
                    <legend>Naves autorizadas</legend>
                    @if ($warehouses->isEmpty())
                        <p>No hay naves activas disponibles para asignar.</p>
                    @else
                        <p class="helper-text">En las naves compartidas, selecciona también los clientes cuya mercancía podrá gestionar.</p>
                        <div class="item-form-grid form-grid">
                            @foreach ($warehouses as $warehouse)
                                @php
                                    $clientSelection = array_map('intval', (array) ($selectedClients[$warehouse->id] ?? []));
                                @endphp
                                <div class="surface-card compact-card">
                                    <label class="toggle-field">
                                        <input type="checkbox" name="warehouse_ids[]" value="{{ $warehouse->id }}" @checked(in_array($warehouse->id, $selectedWarehouses, true))>
                                        {{ $warehouse->name }} ({{ $warehouse->code }})
                                    </label>
                                    @if ($warehouse->client_id === null)
                                        <details>
                                            <summary>Clientes autorizados{{ $clientSelection ? ' ('.count($clientSelection).')' : '' }}</summary>
                                            @foreach ($clients as $client)
                                                <div>
                                                    <label class="toggle-field">
                                                        <input type="checkbox" name="warehouse_clients[{{ $warehouse->id }}][]" value="{{ $client->id }}" @checked(in_array($client->id, $clientSelection, true))>
                                                        {{ $client->name }}
                                                    </label>
                                                </div>
                                            @endforeach
                                        </details>
                                    @else
                                        <p class="helper-text">{{ $warehouse->client?->name }}</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </fieldset>

                <div class="action-buttons">
                    <button type="submit" class="button-primary compact-button">{{ $operator ? 'Guardar cambios' : 'Crear operario' }}</button>
                </div>
            </form>
        </section>

        @if ($operator)
            <section class="surface-card compact-card item-form-card">
                <h3>Restablecer contraseña</h3>
                <form method="POST" action="{{ route('operators.password', $operator) }}" class="item-form">
                    @csrf
                    @method('PATCH')
                    @include('operators.password-fields', ['label' => 'Nueva contraseña'])
                    <div class="action-buttons">
                        <button class="button-secondary compact-button" type="submit">Restablecer contraseña</button>
                    </div>
                </form>
            </section>
            <section class="surface-card compact-card item-form-card">
                <h3>Estado de la cuenta</h3>
                <form method="POST" action="{{ route('operators.status', $operator) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="active" value="{{ $operator->active ? 0 : 1 }}">
                    <button type="submit" class="button-secondary compact-button">{{ $operator->active ? 'Desactivar cuenta' : 'Activar cuenta' }}</button>
                </form>
            </section>
        @endif
    </div>
@endsection
