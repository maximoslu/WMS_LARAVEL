<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Terminal PDA · MAXIMO WMS</title>
    @vite(['resources/css/pda-terminal.css', 'resources/js/pda-terminal.js'])
</head>
<body class="pda-body">
<div class="pda-shell" data-pda-terminal data-api="{{ url('/terminal-pda/api') }}" data-login="{{ route('pda.login') }}" data-logout="{{ route('pda.logout') }}">
    <header class="pda-topbar">
        <img src="{{ asset('brand/maximo-logo-horizontal.png') }}" width="108" height="46" alt="Máximo Servicios Logísticos">
        <span class="pda-product">Terminal PDA</span>
        <span class="pda-connection" data-pda-connection role="status">Conectando</span>
    </header>

    <main class="pda-main">
        <div class="pda-notice" data-pda-notice role="status" aria-live="polite" hidden>
            <span data-pda-message></span>
            <div class="pda-notice-actions">
                <button type="button" class="pda-button pda-button--primary pda-button--small" data-pda-recover hidden>Consultar estado</button>
                <button type="button" class="pda-button pda-button--secondary pda-button--small" data-pda-retry hidden>Reintentar</button>
            </div>
        </div>

        <section class="pda-card pda-login" data-pda-login-panel hidden>
            <div class="pda-heading"><span class="pda-eyebrow">Acceso al almacén</span><h1>Identifícate</h1></div>
            <p class="pda-muted">Usa tu usuario y contraseña. Si tienes acceso con correo, usa tu PIN personal.</p>
            <form method="POST" action="{{ route('pda.login') }}" data-pda-login-form>
                @csrf
                <label for="pda-email">Usuario o correo electrónico</label>
                <input id="pda-email" type="text" name="email" autocomplete="username" autocapitalize="off" spellcheck="false" required>
                <label for="pda-pin">Contraseña o PIN</label>
                <input id="pda-pin" type="password" name="pin" autocomplete="current-password" required>
                <button class="pda-button pda-button--primary" type="submit">Entrar</button>
            </form>
            <p class="pda-help"><a href="{{ route('login') }}">Acceso web para cambiar la contraseña inicial</a></p>
            <p class="pda-help">Si este terminal aún no está registrado, avisa a Administración.</p>
        </section>

        <section data-pda-work-panel hidden>
            <aside class="pda-identity" aria-label="Sesión operativa">
                <div><strong data-pda-operator></strong><span data-pda-scope></span></div>
                <button type="button" class="pda-button pda-button--secondary pda-button--small" data-pda-signout>Salir</button>
            </aside>

            <section data-pda-queue>
                <div class="pda-heading pda-section-heading">
                    <div><h1 tabindex="-1" data-pda-queue-heading>Mi turno</h1></div>
                    <button class="pda-button pda-button--secondary pda-button--small" type="button" data-pda-refresh>Actualizar</button>
                </div>
                <div class="pda-turn-actions" data-pda-turn-actions hidden>
                    <div class="pda-card" data-pda-resume-card hidden>
                        <p class="pda-help" data-pda-resume-summary></p>
                        <button class="pda-button pda-button--primary" type="button" data-pda-turn-resume>Volver a la tarea</button>
                    </div>
                    <div class="pda-card" data-pda-next-card hidden>
                        <p class="pda-help" data-pda-next-summary></p>
                        <button class="pda-button pda-button--primary" type="button" data-pda-turn-next>Tomar siguiente</button>
                    </div>
                </div>
                <div class="pda-shift" role="group" aria-label="Estado de las tareas" data-pda-shift hidden>
                    @foreach (['pending' => 'Pendientes', 'assigned' => 'Asignadas', 'running' => 'En curso', 'completed' => 'Completadas hoy'] as $state => $label)
                        <button class="pda-button pda-button--secondary pda-shift-filter" type="button" data-pda-queue-{{ $state }}
                            data-state="{{ ['pending' => 'pending', 'assigned' => 'reserved', 'running' => 'in_progress', 'completed' => 'closed'][$state] }}" aria-pressed="false">
                            <strong data-pda-count-{{ $state }}>0</strong><span>{{ $label }}</span>
                        </button>
                    @endforeach
                </div>
                <nav class="pda-quick-links" aria-label="Operaciones de almacén">
                    <a class="pda-button pda-button--secondary pda-button--small" href="{{ route('pda.academy') }}">Academia MAXIMO</a>
                    <a class="pda-button pda-button--secondary pda-button--small" href="{{ route('pda.dispatch-loading.index') }}">Carga de vehículos</a>
                    <a class="pda-button pda-button--secondary pda-button--small" href="{{ route('pda.inventory.index') }}">Recuentos de inventario</a>
                    @if (\App\Services\Stock\PickingReplenishments::enabled())
                        <a class="pda-button pda-button--secondary pda-button--small" href="{{ route('pda.replenishments.index') }}">Reposiciones de picking</a>
                    @endif
                </nav>
                <div class="pda-pagination pda-queue-controls" role="group" aria-label="Bandeja de la nave">
                    <button class="pda-button pda-button--secondary pda-button--small" type="button" data-pda-queue-all aria-pressed="true">Todas abiertas</button>
                    <button class="pda-button pda-button--secondary pda-button--small" type="button" data-pda-queue-exceptions aria-pressed="false">Excepciones</button>
                    <button class="pda-button pda-button--secondary pda-button--small" type="button" data-pda-queue-picking aria-pressed="false" hidden>Preparación</button>
                </div>
                <p class="pda-help" data-pda-queue-workload hidden></p>
                <p class="pda-empty" data-pda-queue-loading role="status" hidden>Cargando tareas…</p>
                <div class="pda-list" data-pda-tasks></div>
                <nav aria-label="Páginas de tareas" class="pda-pagination" data-pda-pager hidden>
                    <button type="button" class="pda-button pda-button--secondary" data-pda-prev>Anterior</button>
                    <span data-pda-page-label></span>
                    <button type="button" class="pda-button pda-button--secondary" data-pda-next>Siguiente</button>
                </nav>
            </section>

            <section class="pda-task" data-pda-detail hidden>
                <div class="pda-task-nav">
                    <button type="button" class="pda-button pda-button--secondary pda-button--small" data-pda-back>Volver a tareas</button>
                    <button type="button" class="pda-button pda-button--secondary pda-button--small" data-pda-refresh-task>Actualizar</button>
                </div>
                <div class="pda-card pda-task-summary">
                    <div class="pda-heading">
                        <div class="pda-task-context">
                            <span class="pda-eyebrow" data-pda-reference></span>
                            <span class="pda-tag" data-pda-task-state></span>
                        </div>
                        <h1 tabindex="-1" data-pda-task-heading>Siguiente instrucción</h1>
                        <p class="pda-help" data-pda-task-warehouse></p>
                    </div>
                    <div class="pda-progress">
                        <p class="pda-help" data-pda-progress></p>
                        <progress value="0" max="1" data-pda-progress-bar aria-label="Pasos confirmados" hidden></progress>
                    </div>
                    <dl class="pda-facts" data-pda-facts hidden>
                        <div data-pda-article-block hidden><dt>Artículo</dt><dd><strong data-pda-article></strong><span data-pda-description></span></dd></div>
                        <div data-pda-quantity-block hidden><dt>Cantidad solicitada</dt><dd class="pda-quantity" data-pda-quantity></dd></div>
                        <div data-pda-location-block hidden><dt>Ubicación y lote</dt><dd data-pda-locations></dd></div>
                    </dl>
                    <p class="pda-help" data-pda-assignment></p>
                </div>

                <details class="academy-context">
                    <summary>Cómo recuperar una operación PDA</summary>
                    <p>Si la confirmación queda pendiente, detén el movimiento físico. Cuando el terminal lo ofrezca, pulsa Consultar estado. Usa Reintentar solo cuando la pantalla lo permita. Si no puedes comprobar el resultado, avisa al responsable con la referencia de la tarea.</p>
                </details>

                <div class="pda-actions" data-pda-actions>
                    <div class="pda-card pda-form" data-pda-scanner role="group" aria-labelledby="pda-code-label" hidden>
                        <label for="pda-code" id="pda-code-label">Código <span class="pda-muted" data-pda-scan-optional>(opcional)</span></label>
                        <input id="pda-code" form="pda-step-form" name="code" type="text" maxlength="513" autocomplete="off" autocapitalize="off" spellcheck="false" data-pda-scan aria-describedby="pda-scan-status">
                        <p id="pda-scan-status" class="pda-help" data-pda-scan-status role="status">Escanea o escribe el código del paso.</p>
                        <div class="pda-camera" data-pda-camera-controls>
                            <div class="pda-scan-buttons">
                                <button class="pda-button pda-button--secondary pda-button--small" type="button" data-pda-scan-read>Leer código</button>
                                <button type="button" class="pda-button pda-button--secondary pda-button--small" data-pda-camera-start>Abrir cámara</button>
                                <button type="button" class="pda-button pda-button--secondary pda-button--small" data-pda-camera-stop hidden>Cerrar cámara</button>
                            </div>
                            <video data-pda-camera-preview aria-label="Vista de la cámara" playsinline muted hidden></video>
                            <p class="pda-help" data-pda-camera-status role="status"></p>
                        </div>
                    </div>
                    <section class="pda-card pda-form" data-pda-wave hidden>
                        <h2 data-pda-wave-heading></h2>
                        <p data-pda-wave-tote></p>
                        <p data-pda-wave-instruction role="status"></p>
                        <form class="pda-form" data-pda-wave-form hidden>
                            <label>Código de cubeta <input name="tote" maxlength="48" autocomplete="off" required></label>
                            <label>Código de ubicación <input name="location" maxlength="120" autocomplete="off" required></label>
                            <label data-pda-wave-order-row>Código del pedido <input name="order_reference" maxlength="120" autocomplete="off"></label>
                            <button type="submit" class="pda-button pda-button--primary" data-pda-scan-handoff>Confirmar lectura</button>
                        </form>
                    </section>
                    <button type="button" class="pda-button pda-button--primary" data-pda-primary hidden></button>

                    <form id="pda-step-form" class="pda-card pda-form" data-pda-step-form hidden>
                        <div data-pda-evidence-panel hidden>
                            <label for="pda-evidence">Comprobante de origen</label>
                            <select id="pda-evidence" name="evidence"></select>
                        </div>
                        <p class="pda-help" data-pda-evidence-help hidden></p>
                        <button class="pda-button pda-button--primary" type="submit" data-pda-confirm data-pda-scan-handoff>Confirmar paso</button>
                        <fieldset class="pda-receipt" data-pda-picking hidden disabled>
                            <legend>Preparación del pedido</legend>
                            <p data-pda-picking-matricula class="pda-help"></p>
                            <p data-pda-picking-quick class="pda-help" hidden>Lee la ubicación y la matrícula. Confirma la cantidad cuando hayas comprobado la mercancía.</p>
                            <p data-pda-picking-placement-notice hidden></p>
                            <label data-pda-picking-location-row>Código de ubicación <input data-pda-picking-location data-picking-code="location" maxlength="512" autocomplete="off"></label>
                            <label data-pda-picking-article-row>Código de artículo <input data-pda-picking-article data-picking-code="article" maxlength="512" autocomplete="off"></label>
                            <label data-pda-picking-lot-row>Lote leído <input data-pda-picking-lot data-picking-code="lot" maxlength="512" autocomplete="off"></label>
                            <label data-pda-picking-unit-row>Matrícula leída <input data-pda-picking-unit data-picking-code="logistic_unit" maxlength="512" autocomplete="off"></label>
                            <label data-pda-picking-serials-row>Series leídas, una por línea <textarea data-pda-picking-serials rows="2"></textarea></label>
                            <label>Unidades realmente preparadas <input type="number" min="0" step="1" inputmode="numeric" data-pda-picking-count></label>
                            <label>Motivo del faltante <textarea data-pda-picking-shortage maxlength="1000" rows="2"></textarea></label>
                            <p data-pda-picking-message role="status"></p>
                            <button type="button" class="pda-button pda-button--primary" data-pda-picking-confirm data-pda-scan-handoff>Confirmar preparación</button>
                            <button type="button" class="pda-button pda-button--secondary" data-pda-picking-pause>Pausar preparación</button>
                        </fieldset>
                        <fieldset class="pda-receipt" data-pda-putaway hidden>
                            <legend data-pda-putaway-title>Ubicación guiada</legend>
                            <p data-pda-putaway-origin></p>
                            <p data-pda-putaway-decision role="status"></p>
                            <p data-pda-putaway-load hidden></p>
                            <label>Matrícula leída <input data-pda-putaway-unit maxlength="24" autocomplete="off"></label>
                            <label>Series leídas, una por línea <textarea data-pda-putaway-serials rows="2"></textarea></label>
                            <label data-pda-putaway-destination-panel>Destino propuesto <select data-pda-putaway-destination></select></label>
                            <label data-pda-putaway-location-panel hidden>Código de ubicación leído <input data-pda-putaway-location maxlength="120" autocomplete="off"></label>
                            <button type="button" class="pda-button pda-button--primary" data-pda-putaway-commit data-pda-scan-handoff></button>
                            <label>Motivo de pausa o liberación <input data-pda-putaway-reason maxlength="1000"></label>
                            <button type="button" class="pda-button pda-button--secondary" data-pda-putaway-pause>Pausar</button>
                            <button type="button" class="pda-button pda-button--secondary" data-pda-putaway-release>Liberar asignación</button>
                        </fieldset>
                        <fieldset class="pda-receipt" data-pda-receipt hidden>
                            <legend>Recepción guiada</legend>
                            <p class="pda-help" data-pda-receipt-reference></p>
                            <label>Línea del albarán <select data-pda-receipt-line></select></label>
                            <p class="pda-help" data-pda-receipt-location></p>
                            <p class="pda-help" data-pda-receipt-summary></p>
                            <div class="pda-receipt-fields" data-pda-receipt-fields>
                                <label>Código del artículo <input type="text" data-field="articleCode" maxlength="120" autocomplete="off"></label>
                                <label>Unidades recibidas <input type="text" data-field="quantity" inputmode="numeric" autocomplete="off"></label>
                                <label>Palés completos contados <input type="number" min="1" step="1" data-field="physicalPalletCount" inputmode="numeric" autocomplete="off"></label>
                                <label>Código de destino <input type="text" data-field="locationCode" maxlength="120" autocomplete="off" spellcheck="false" aria-describedby="pda-destination-help"></label>
                                <p class="pda-help" id="pda-destination-help">Escanea o escribe el código. Si lo dejas vacío, se utiliza la ubicación del albarán.</p>
                                <label>Lote <input type="text" data-field="lot" maxlength="120" autocomplete="off"></label>
                                <label>Caducidad <input type="date" data-field="expiry"></label>
                                <label>Consumo preferente <input type="date" data-field="bestBefore"></label>
                                <label>Series, una por línea <textarea rows="2" data-field="serials" autocomplete="off"></textarea></label>
                                <label>Estado físico
                                    <select data-field="condition">
                                        <option value="">Selecciona el estado</option><option value="intact">Mercancía conforme</option><option value="damaged">Mercancía dañada</option>
                                    </select>
                                </label>
                            </div>
                            <button class="pda-button pda-button--secondary" type="button" data-pda-receipt-save data-pda-scan-handoff hidden>Guardar para Administración</button>
                            <p class="pda-help" data-pda-damage-note hidden></p>
                            <div class="pda-receipt" data-pda-damage-form hidden>
                                <label>Motivo del daño <textarea data-pda-damage-reason maxlength="1000" rows="2"></textarea></label>
                                <label>Evidencia privada de la línea <input type="file" data-pda-damage-evidence accept="image/jpeg,image/png,application/pdf"></label>
                                <button class="pda-button pda-button--secondary" type="button" data-pda-damage-save data-pda-scan-handoff>Registrar daño y evidencia</button>
                            </div>
                            <button class="pda-button pda-button--secondary" type="button" data-pda-receipt-suggest>Sugerir destino</button>
                            <p class="pda-help" data-pda-receipt-suggestion-status role="status"></p>
                            <div class="pda-list" data-pda-receipt-destinations hidden></div>
                            <p class="pda-help" data-pda-receipt-status role="status"></p>
                            <button class="pda-button pda-button--secondary" type="button" data-pda-receipt-review>Revisar datos</button>
                            <button class="pda-button pda-button--primary" type="button" data-pda-receipt-confirm data-pda-scan-handoff disabled>Confirmar entrada y contabilizar</button>
                        </fieldset>
                    </form>

                    <details class="pda-card pda-disclosure pda-exception" data-pda-incident hidden>
                        <summary>Comunicar incidencia</summary>
                        <form class="pda-form" data-pda-incident-form>
                            <label for="pda-reason">Motivo</label>
                            <textarea id="pda-reason" name="reason" maxlength="1000" rows="3" required></textarea>
                            <button class="pda-button pda-button--alert" type="submit">Registrar incidencia</button>
                        </form>
                    </details>
                </div>
            </section>
        </section>
        <noscript>Activa JavaScript para usar el terminal.</noscript>
    </main>
</div>
</body>
</html>
