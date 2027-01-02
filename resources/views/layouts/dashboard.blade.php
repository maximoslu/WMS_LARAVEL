<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>@yield('title', 'MAXIMO WMS Panel de control')</title>
        <link rel="icon" type="image/png" href="{{ asset('brand/maximo-icon.png') }}">
        <link rel="shortcut icon" href="{{ asset('favicon.ico') }}">
        @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/css/u01.css'])
        @stack('head')
    </head>
    <body
        class="brand-body app-shell-body u01-shell"
        @unless(auth()->user()->isWarehouseOperator()) data-activity-heartbeat-url="{{ route('traceability.activity.heartbeat') }}" @endunless
        data-current-route-name="{{ request()->route()?->getName() }}"
    >
        @php($user = auth()->user())
        @php($warehouseOperator = $user->isWarehouseOperator())
        @php($homeRoute = $warehouseOperator ? 'stock.index' : 'dashboard')
        @php($accountRoute = $warehouseOperator ? 'operator.password.edit' : 'profile.edit')
        @php($accountLabel = $warehouseOperator ? 'Contraseña' : 'Mi perfil')
        @php($userName = $user->name)
        @php($roleName = $user->role?->name ?? 'Sin rol asignado')
        @php($userAvatarUrl = $user->avatar_url)
        @php($navigationSections = $user->portal_permissions === null ? ($navigationSections ?? (request()->routeIs('client-portal.*', 'portal-admin.*', 'capacity-planning.*', 'operators.*') ? \App\Support\WmsNavigation::sectionsForUser($user) : [])) : [])
        @php($unreadNotificationsCount = $layoutUnreadNotificationsCount ?? 0)
        @php($topbarTitle = $__env->yieldContent('topbar_title', trim(explode('|', $__env->yieldContent('title', 'MAXIMO WMS'))[0])))
        @php($userInitials = collect(preg_split('/\s+/', trim($userName)))->filter()->take(2)->map(fn (string $chunk) => strtoupper(substr($chunk, 0, 1)))->implode(''))
        @php($notificationsAriaLabel = $unreadNotificationsCount > 0 ? 'Notificaciones, '.$unreadNotificationsCount.' sin leer' : 'Notificaciones')

        <a class="u01-skip-link" href="#main-content" data-skip-link>Saltar al contenido</a>
        <div class="app-drawer-backdrop" data-drawer-backdrop hidden></div>

        <aside class="app-drawer" id="app-drawer" data-app-drawer aria-hidden="true">
            <div class="app-drawer-panel surface-card">
                <div class="app-drawer-header">
                    <a href="{{ route($homeRoute) }}" class="app-drawer-brand" aria-label="{{ $warehouseOperator ? 'Ir al inicio' : 'Ir al panel de control' }}">
                        <img
                            src="{{ asset('brand/maximo-logo-horizontal.png') }}"
                            alt="MAXIMO Servicios Logisticos"
                            class="app-drawer-mark"
                        >
                        <div class="app-drawer-brand-copy">
                            <span>Gestión de almacén</span>
                        </div>
                    </a>

                    <button
                        type="button"
                        class="app-menu-toggle"
                        data-drawer-close
                        aria-controls="app-drawer"
                        aria-label="Cerrar menú"
                    >
                        <span></span>
                        <span></span>
                    </button>
                </div>

                <div class="app-drawer-user">
                    @if ($userAvatarUrl !== null)
                        <img src="{{ $userAvatarUrl }}" alt="Avatar de {{ $userName }}" class="app-drawer-avatar-image">
                    @else
                        <span class="app-drawer-avatar" aria-hidden="true">{{ $userInitials }}</span>
                    @endif
                    <div class="app-drawer-user-copy">
                        <strong>{{ $userName }}</strong>
                        <span>{{ $roleName }}</span>
                    </div>
                </div>

                <nav class="app-drawer-nav ops-nav" aria-label="Navegación principal">
                    @if ($warehouseOperator)
                        <a href="{{ route('pda.terminal') }}" class="ops-nav-link u01-home">
                            <span class="module-link-body"><span class="module-link-icon" aria-hidden="true"><x-module-icon name="module" /></span><strong>Terminal PDA</strong></span>
                        </a>
                    @else
                        <a href="{{ route('dashboard') }}" class="ops-nav-link u01-home{{ request()->routeIs('dashboard') ? ' is-active' : '' }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif>
                            <span class="module-link-body"><span class="module-link-icon" aria-hidden="true"><x-module-icon name="dashboard" /></span><strong>Hoy</strong></span>
                        </a>
                    @endif

                    @if (! $warehouseOperator && \App\Support\AcademyCatalog::allows($user))
                        <a href="{{ route('academy.index') }}" class="ops-nav-link{{ request()->routeIs('academy.*') ? ' is-active' : '' }}" @if(request()->routeIs('academy.*')) aria-current="page" @endif>
                            <span class="module-link-body"><span class="module-link-icon" aria-hidden="true"><x-module-icon name="academy" /></span><strong>Academia MAXIMO</strong></span>
                        </a>
                    @endif

                    @if (! $warehouseOperator && \App\Http\Middleware\TrainingLabEnabled::enabled() && $user->active)
                        <a href="{{ route('training.index') }}" class="ops-nav-link{{ request()->routeIs('training.*') ? ' is-active' : '' }}" @if(request()->routeIs('training.*')) aria-current="page" @endif>
                            <span class="module-link-body"><span class="module-link-icon" aria-hidden="true"><x-module-icon name="module" /></span><strong>Formación</strong></span>
                        </a>
                    @endif

                    @if (\App\Http\Middleware\IntegrationLabEnabled::enabled() && $user->active && collect($navigationSections)->pluck('children')->collapse()->contains('key', 'usuarios'))
                        <a href="{{ route('integration-admin.index') }}" class="ops-nav-link{{ request()->routeIs('integration-admin.*') ? ' is-active' : '' }}" @if(request()->routeIs('integration-admin.*')) aria-current="page" @endif>
                            <span class="module-link-body"><span class="module-link-icon" aria-hidden="true"><x-module-icon name="module" /></span><strong>Integraciones</strong></span>
                        </a>
                    @endif
                    @foreach ($navigationSections as $section)
                        @php($sectionActive = collect($section['children'])->contains(fn (array $child) => request()->routeIs(...($child['active_patterns'] ?? [$child['route']]))))

                        <details class="ops-nav-section{{ $sectionActive ? ' is-active-section' : '' }}" data-navigation-section="{{ $section['key'] }}" @if($sectionActive) open @endif>
                            <summary class="ops-nav-summary">
                                <span class="ops-nav-section-title">
                                    <strong>{{ $section['title'] }}</strong>
                                </span>
                                <span class="u01-nav-chevron" aria-hidden="true"></span>
                            </summary>

                            <div class="ops-nav-list">
                                @foreach ($section['children'] as $child)
                                    @php($isActive = request()->routeIs(...($child['active_patterns'] ?? [$child['route']])))

                                    <a href="{{ route($child['display_route'] ?? $child['route']) }}" class="ops-nav-link{{ $isActive ? ' is-active' : '' }}" @if($isActive) aria-current="page" @endif>
                                        <span class="module-link-body">
                                            <span class="module-link-icon" aria-hidden="true">
                                                <x-module-icon :name="$child['display_icon']" />
                                            </span>
                                            <span class="module-link-copy">
                                                <strong>{{ $child['display_title'] ?? $child['title'] }}</strong>
                                            </span>
                                        </span>
                                        <span class="ops-link-meta">
                                            @if ($child['status'] !== 'ready')
                                                <span class="ops-status badge-compact ops-status--placeholder">
                                                    {{ $child['status_label'] }}
                                                </span>
                                            @endif
                                            <span class="ops-link-arrow" aria-hidden="true">→</span>
                                        </span>
                                    </a>
                                @endforeach
                            </div>
                        </details>
                    @endforeach
                </nav>

                <div class="app-drawer-utilities">
                    <a href="{{ route($accountRoute) }}" class="button-secondary compact-button btn-compact app-utility-link{{ request()->routeIs($accountRoute) ? ' is-active' : '' }}" @if(request()->routeIs($accountRoute)) aria-current="page" @endif>
                        <span class="app-action-icon" aria-hidden="true">
                            <x-module-icon name="profile" />
                        </span>
                        <span>{{ $accountLabel }}</span>
                    </a>

                    @unless($warehouseOperator)<a href="{{ route('notifications.index') }}" class="button-secondary compact-button btn-compact app-utility-link{{ request()->routeIs('notifications.*') ? ' is-active' : '' }}" aria-label="{{ $notificationsAriaLabel }}" @if(request()->routeIs('notifications.*')) aria-current="page" @endif>
                        <span class="app-action-icon" aria-hidden="true">
                            <x-module-icon name="notifications" />
                        </span>
                        <span>Notificaciones</span>
                        @if ($unreadNotificationsCount > 0)
                            <span class="users-pending-count">{{ $unreadNotificationsCount }}</span>
                        @endif
                    </a>@endunless

                    <form method="POST" action="{{ route('logout') }}" class="app-drawer-logout">
                        @csrf
                        <button type="submit" class="button-secondary compact-button btn-compact app-utility-link">
                            <span class="app-action-icon" aria-hidden="true">
                                <x-module-icon name="logout" />
                            </span>
                            <span>Cerrar sesión</span>
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        <div class="app-shell" data-app-shell>
            <header class="app-topbar surface-card">
                <div class="app-topbar-start">
                    <button
                        type="button"
                        class="app-menu-toggle"
                        data-drawer-toggle
                        aria-controls="app-drawer"
                        aria-expanded="false"
                        aria-label="Abrir menú"
                    >
                        <span></span>
                        <span></span>
                        <span></span>
                    </button>

                    <button
                        type="button"
                        class="button-secondary app-desktop-menu-toggle"
                        data-drawer-desktop
                        aria-controls="app-drawer"
                        aria-expanded="true"
                        aria-label="Ocultar menú lateral"
                        title="Ocultar menú lateral"
                    >
                        <span class="u01-menu-icon" aria-hidden="true"></span>
                        <span>Menú</span>
                    </button>

                    <a href="{{ route($homeRoute) }}" class="app-topbar-brand" aria-label="{{ $warehouseOperator ? 'Ir al inicio' : 'Ir al panel de control' }}">
                        <img
                            src="{{ asset('brand/maximo-logo-horizontal.png') }}"
                            alt="MAXIMO Servicios Logisticos"
                            class="app-topbar-mark"
                        >
                    </a>

                    <div class="app-topbar-copy">
                        <strong>{{ $topbarTitle }}</strong>
                        <span class="app-topbar-meta">MAXIMO · Gestión de almacén</span>
                    </div>
                </div>

                <div class="app-topbar-end">
                    <div class="app-topbar-actions">
                        @unless($warehouseOperator)
                        <x-global-search />
                        <a href="{{ route('notifications.index') }}" class="button-secondary compact-button btn-compact app-topbar-action app-notification-link{{ request()->routeIs('notifications.*') ? ' is-active' : '' }}" aria-label="{{ $notificationsAriaLabel }}">
                            <span class="app-action-icon" aria-hidden="true">
                                <x-module-icon name="notifications" />
                            </span>
                            <span class="app-topbar-action-copy">Notificaciones</span>
                            @if ($unreadNotificationsCount > 0)
                                <span class="users-pending-count">{{ $unreadNotificationsCount }}</span>
                            @endif
                        </a>
                        @endunless

                        <a aria-label="{{ $accountLabel }}" href="{{ route($accountRoute) }}" class="button-secondary compact-button btn-compact app-topbar-action{{ request()->routeIs($accountRoute) ? ' is-active' : '' }}">
                            <span class="app-action-icon" aria-hidden="true">
                                <x-module-icon name="profile" />
                            </span>
                            <span class="app-topbar-action-copy">{{ $accountLabel }}</span>
                        </a>
                    </div>

                    <div class="app-topbar-identity">
                        <strong class="app-topbar-user">{{ $userName }}</strong>
                        <span class="app-role-group">
                            <span class="app-topbar-label">Rol</span>
                            <span class="app-role-chip">{{ $roleName }}</span>
                        </span>
                    </div>

                    <form method="POST" action="{{ route('logout') }}" class="app-topbar-logout">
                        @csrf
                        <button type="submit" aria-label="Cerrar sesión" class="button-secondary compact-button btn-compact app-topbar-action">
                            <span class="app-action-icon" aria-hidden="true">
                                <x-module-icon name="logout" />
                            </span>
                            <span class="app-topbar-action-copy">Salir</span>
                        </button>
                    </form>
                </div>
            </header>

            <main class="app-main" id="main-content" tabindex="-1">
                <div class="ops-content">
                    @include('academy.context')
                    @yield('content')
                </div>
            </main>

            <x-app-footer />
        </div>
    </body>
</html>
