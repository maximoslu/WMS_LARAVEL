@php
    use App\Models\GoodsReceipt;
    use App\Support\GoodsReceipts\GoodsReceiptDocumentRules;

    $isEditing = $receipt->exists;
    $isConfirmed = $receipt->isConfirmed();
    $fixedClient = $isEditing;
    $selectedStep = $isEditing ? min(3, max(1, (int) old('receipt_step', $receiptStep ?? request()->integer('step', $isConfirmed ? 3 : 2)))) : 1;
    $steps = [1 => 'Recepción y documentación', 2 => 'Mercancía y ubicación', 3 => 'Revisión y confirmación'];
    $breadcrumbs = [
        ['label' => 'Panel de control', 'href' => route('dashboard'), 'icon' => 'dashboard'],
        ['label' => 'Operaciones'],
        ['label' => 'Entradas', 'href' => route('goods-receipts.index')],
        ['label' => $isEditing ? 'Editar' : 'Crear'],
    ];
@endphp
<x-breadcrumbs :items="$breadcrumbs" />

<div class="receipt-workflow" data-receipt-workflow data-current-step="{{ $selectedStep }}">
    <header class="surface-card receipt-workflow-header">
        <div>
            <h2 class="ops-page-title">{{ $isEditing ? ($isConfirmed ? 'Editar entrada confirmada' : 'Continuar entrada') : 'Nueva entrada de mercancía' }}</h2>
            @if ($isEditing)
                <p>{{ $receipt->receipt_number ?: 'Entrada #'.$receipt->id }} <span aria-hidden="true">·</span> {{ $receipt->statusLabel() }}</p>
            @endif
        </div>
        <a href="{{ route('goods-receipts.index', ['status' => GoodsReceipt::STATUS_DRAFT]) }}" class="button-secondary compact-button">Borradores</a>
    </header>

    <nav class="receipt-workflow-progress" aria-label="Pasos de la entrada">
        <ol>
            @foreach ($steps as $number => $label)
                <li>
                    <button type="button" class="receipt-step-control" data-receipt-step="{{ $number }}" @if ($isEditing || $number === 1) aria-controls="receipt-step-{{ $number }}" @endif
                        @if ($selectedStep === $number) aria-current="step" @endif @disabled(!$isEditing && $number > 1)>
                        <span class="receipt-step-number" aria-hidden="true">{{ $number }}</span>
                        <span>{{ $label }}</span>
                    </button>
                </li>
            @endforeach
        </ol>
    </nav>

    @if (session('status'))
        <p class="alert alert-success" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <div class="alert alert-error" role="alert">
            <strong>Revisa los datos de la entrada.</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" id="receipt-workflow-form"
        action="{{ $isEditing ? route('goods-receipts.update', $receipt) : route('goods-receipts.store') }}"
        enctype="multipart/form-data" data-goods-receipt-form>
        @csrf
        <input type="hidden" name="receipt_flow" value="1">
        <input type="hidden" name="receipt_step" value="{{ $isEditing ? $selectedStep : 2 }}" data-receipt-step-input>
        @if ($isEditing)
            @method('PUT')
        @else
            <input type="hidden" name="submission_token" value="{{ $submissionToken }}">
        @endif

        <section id="receipt-step-1" class="surface-card receipt-step" data-receipt-panel="1" aria-labelledby="receipt-step-heading-1" @if ($selectedStep !== 1) hidden @endif>
            <h3 id="receipt-step-heading-1" tabindex="-1">Recepción y documentación</h3>
            <div class="receipt-fields receipt-fields--header">
                @if ($fixedClient)
                    <input type="hidden" name="client_id" value="{{ $receipt->client_id }}">
                @endif
                <label class="auth-field">
                    <span>Cliente</span>
                    <select @unless ($fixedClient) name="client_id" required @endunless class="auth-input" data-receipt-client @disabled($fixedClient)
                        @error('client_id') aria-invalid="true" aria-describedby="receipt-client-error" @enderror>
                        <option value="">Selecciona cliente</option>
                        @foreach ($clients as $client)
                            <option value="{{ $client->id }}" data-requires-vehicle-type="{{ $client->requiresVehicleType() ? 1 : 0 }}"
                                @selected((string) ($fixedClient ? $receipt->client_id : old('client_id', $receipt->client_id)) === (string) $client->id)>{{ $client->name }}</option>
                        @endforeach
                    </select>
                    @error('client_id')<small id="receipt-client-error" class="form-error">{{ $message }}</small>@enderror
                </label>
                @include('goods-receipts._supplier-picker', ['receipt' => $receipt])
                <label class="auth-field">
                    <span>Fecha de recepción</span>
                    <input type="date" name="received_at" class="auth-input"
                        value="{{ old('received_at', optional($receipt->received_at)->format('Y-m-d') ?? now()->toDateString()) }}"
                        @error('received_at') aria-invalid="true" aria-describedby="receipt-date-error" @enderror>
                    @error('received_at')<small id="receipt-date-error" class="form-error">{{ $message }}</small>@enderror
                </label>
                <label class="auth-field">
                    <span>Número de albarán</span>
                    <input type="text" name="receipt_number" value="{{ old('receipt_number', $receipt->receipt_number) }}" class="auth-input" maxlength="150"
                        @error('receipt_number') aria-invalid="true" aria-describedby="receipt-number-error" @enderror>
                    @error('receipt_number')<small id="receipt-number-error" class="form-error">{{ $message }}</small>@enderror
                </label>
                <label class="auth-field">
                    <span>Fecha del albarán</span>
                    <input type="date" name="document_date" value="{{ old('document_date', optional($receipt->document_date)->format('Y-m-d')) }}" class="auth-input">
                    @error('document_date')<small class="form-error">{{ $message }}</small>@enderror
                </label>
                <label class="auth-field">
                    <span>Referencia externa</span>
                    <input type="text" name="external_document_number" value="{{ old('external_document_number', $receipt->external_document_number) }}" class="auth-input" maxlength="150">
                    @error('external_document_number')<small class="form-error">{{ $message }}</small>@enderror
                </label>
            </div>

            @if (!$isConfirmed && view()->exists('goods-receipts._draft-documents'))
                @include('goods-receipts._draft-documents', ['receiptForDocuments' => $isEditing ? $receipt : null])
            @else
                <label class="auth-field">
                    <span>Albarán adjunto</span>
                    <input type="file" name="document" class="auth-input" accept=".pdf,.jpg,.jpeg,.png" data-receipt-document-input>
                    <small class="helper-text">{{ GoodsReceiptDocumentRules::helperText() }}</small>
                    @if ($receipt->document_path)
                        <a href="{{ route('goods-receipts.document', $receipt) }}" target="_blank" rel="noreferrer">Ver {{ $receipt->document_original_name }}</a>
                    @endif
                </label>
            @endif

            @unless ($isEditing)
                <div class="receipt-step-actions">
                    <a href="{{ route('goods-receipts.index') }}" class="button-secondary compact-button">Cancelar</a>
                    <button type="submit" class="button-primary compact-button">Crear borrador y continuar</button>
                </div>
            @endunless
        </section>

        @if ($isEditing)
            <section id="receipt-step-2" class="surface-card receipt-step" data-receipt-panel="2" aria-labelledby="receipt-step-heading-2" @if ($selectedStep !== 2) hidden @endif>
                <h3 id="receipt-step-heading-2" tabindex="-1">Mercancía y ubicación</h3>
                @unless ($isConfirmed)
                    <div class="receipt-methods" aria-label="Introducir mercancía">
                        <div class="receipt-method">
                            <button type="submit" name="interpret_after_save" value="1" formnovalidate class="button-secondary compact-button" data-receipt-interpret
                                data-ai-enabled="{{ (int) config('services.openai.receipt_enabled', false) }}" @disabled(!$receipt->document_path || !config('services.openai.receipt_enabled', false))>
                                Interpretar con IA
                            </button>
                            <small data-receipt-interpret-help>{{ ! config('services.openai.receipt_enabled', false) ? 'IA no disponible' : ($receipt->document_path ? 'Genera una propuesta para revisar.' : 'Adjunta un albarán en el paso anterior.') }}</small>
                        </div>
                        <div class="receipt-method">
                            <button type="button" class="button-secondary compact-button" data-receipt-manual>Introducir mercancía manualmente</button>
                            <small>Busca una referencia y añade las cantidades.</small>
                        </div>
                    </div>
                    @includeIf('goods-receipts._ai-review-summary', ['receipt' => $receipt])
                @endunless

                <section class="receipt-lines-workflow" aria-label="Líneas de entrada">
                    <div class="receipt-lines-heading">
                        <div>
                            <h4>Líneas de mercancía</h4>
                            <span class="helper-text" data-receipt-reference-count>0 referencias</span>
                        </div>
                        <button type="button" class="button-secondary compact-button" data-add-line>Añadir línea</button>
                    </div>
                    <div class="goods-receipt-line-list" data-receipt-lines>
                        @foreach ($lineValues as $index => $line)
                            @include('goods-receipts._line-row', ['index' => $index, 'line' => $line, 'workflowLine' => true])
                        @endforeach
                    </div>
                    <template data-line-template>
                        @include('goods-receipts._line-row', ['index' => '__INDEX__', 'line' => null, 'workflowLine' => true])
                    </template>
                    <p class="helper-text receipt-line-notice" data-receipt-line-notice role="status" hidden></p>
                </section>
            </section>

            <section id="receipt-step-3" class="surface-card receipt-step" data-receipt-panel="3" aria-labelledby="receipt-step-heading-3" @if ($selectedStep !== 3) hidden @endif>
                <h3 id="receipt-step-heading-3" tabindex="-1">Revisión y confirmación</h3>
                @if ($isConfirmed)
                    <p class="alert alert-warning" role="note">Al guardar la corrección, el sistema revierte y vuelve a aplicar el stock de la entrada.</p>
                @endif
                <dl class="receipt-review-header">
                    <div><dt>Cliente</dt><dd data-review-header="client_id">{{ $receipt->client?->name ?: 'Pendiente' }}</dd></div>
                    <div><dt>Proveedor</dt><dd data-review-header="supplier_id">{{ $receipt->supplier?->name ?: 'Pendiente' }}</dd></div>
                    <div><dt>Fecha de recepción</dt><dd data-review-header="received_at">{{ $receipt->received_at?->format('d/m/Y') ?: 'Pendiente' }}</dd></div>
                    <div><dt>Albarán</dt><dd data-review-header="receipt_number">{{ $receipt->receipt_number ?: 'Pendiente' }}</dd></div>
                    <div><dt>Fecha del albarán</dt><dd data-review-header="document_date">{{ $receipt->document_date?->format('d/m/Y') ?: 'Pendiente' }}</dd></div>
                    <div><dt>Adjunto</dt><dd data-review-document>{{ $receipt->document_original_name ?: 'Sin documento' }}</dd></div>
                </dl>
                <dl class="receipt-review-metrics" data-receipt-metrics></dl>
                <ul class="receipt-review-lines" data-receipt-review-lines></ul>

                <section class="receipt-review-section" aria-labelledby="receipt-transport-heading">
                    <h4 id="receipt-transport-heading">Transporte</h4>
                    <label class="auth-field" data-receipt-vehicle-type>
                        <span>Tipo de vehículo · TI Automotive</span>
                        <select name="vehicle_type" class="auth-input">
                            <option value="">Selecciona rígido o tráiler</option>
                            @foreach (\App\Support\VehicleType::OPTIONS as $value => $label)
                                <option value="{{ $value }}" @selected(old('vehicle_type', $receipt->vehicle_type) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('vehicle_type')<small class="form-error">{{ $message }}</small>@enderror
                    </label>
                    <div data-receipt-transport-mode>
                        @include('components.transport-mode-fields', ['movement' => $receipt, 'compactTransport' => true])
                    </div>
                </section>
                @if ($receipt->inbound_notice_id && auth()->user()->canAccessRole(\App\Models\Role::ADMINISTRACION))
                    <label class="auth-field receipt-notes">
                        <span>Motivo si autoriza un exceso</span>
                        <input class="auth-input" type="text" name="excess_reason" maxlength="1000" value="{{ old('excess_reason') }}">
                    </label>
                @endif
                <section class="receipt-review-section" aria-label="Incidencias y notificación">
                    @include('goods-receipts._incident-fields', ['receipt' => $receipt])
                    @unless ($isConfirmed)
                        <div class="auth-field">
                            <input type="hidden" name="notify_on_confirmation" value="0">
                            <label class="wms-checkbox-inline">
                                <input type="checkbox" name="notify_on_confirmation" value="1"
                                    @checked((bool) old('notify_on_confirmation', $receipt->notify_on_confirmation ?? true))>
                                <span>Avisar al cliente al confirmar</span>
                            </label>
                        </div>
                    @endunless
                </section>
                <label class="auth-field receipt-notes">
                    <span>Notas</span>
                    <textarea name="notes" rows="3" class="auth-input">{{ old('notes', $receipt->notes) }}</textarea>
                    @error('notes')<small class="form-error">{{ $message }}</small>@enderror
                </label>
            </section>

            <footer class="receipt-workflow-footer surface-card">
                <button type="button" class="button-secondary compact-button" data-receipt-previous @if ($selectedStep === 1) hidden @endif>Volver</button>
                <button type="submit" class="{{ $isConfirmed ? 'button-primary' : 'button-secondary' }} compact-button" @unless ($isConfirmed) formnovalidate @endunless>{{ $isConfirmed ? 'Guardar corrección' : 'Guardar borrador' }}</button>
                <button type="button" class="button-primary compact-button" data-receipt-next @if ($selectedStep === 3) hidden @endif>Continuar</button>
                @unless ($isConfirmed)
                    <button type="submit" class="button-primary compact-button" name="confirm_after_save" value="1" data-receipt-confirm
                        @if ($selectedStep !== 3) hidden @endif>Confirmar entrada</button>
                @endunless
            </footer>
        @endif
    </form>

    @if ($isEditing)
        @include('goods-receipts._workflow-split')
    @endif
</div>
