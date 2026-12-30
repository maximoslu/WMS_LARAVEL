@php
    $proposal = is_array($receipt->ai_extracted_data) ? $receipt->ai_extracted_data : [];
    $proposalLines = old('lines', data_get($proposal, 'reviewed_payload.lines', data_get($proposal, 'lines', [])));
    $selectedSupplierId = old('supplier_id', $receipt->supplier_id ?? data_get($proposal, 'matched_supplier_id'));
    $proposalReceiptNumber = old('receipt_number', $receipt->receipt_number ?? data_get($proposal, 'delivery_note_number'));
    $proposalReceivedAt = old('received_at', $receipt->received_at?->format('Y-m-d'));
    $detectedDocumentDate = $proposal['document_date'] ?? $proposal['received_date'] ?? null;
    $proposalDocumentDate = old('document_date', $receipt->document_date?->format('Y-m-d') ?? $detectedDocumentDate);
    $proposalWarnings = collect(data_get($proposal, 'warnings', []))
        ->filter(fn ($warning) => is_string($warning) && trim($warning) !== '')
        ->values();
@endphp

<section class="surface-card compact-card goods-receipt-card goods-receipt-ai-card">
    <div class="ops-index-heading">
        <div>
            <strong>Propuesta IA del albaran</strong>
            <span class="ops-page-meta">Comprueba la propuesta con el documento. El stock se aplica al confirmar la entrada.</span>
        </div>
        <span class="goods-receipt-ai-status goods-receipt-ai-status--{{ $receipt->ai_status ?: 'pending' }}">{{ $receipt->aiStatusLabel() }}</span>
    </div>

    @if ($proposalWarnings->isNotEmpty())
        <div class="goods-receipt-ai-warning-list">
            @foreach ($proposalWarnings as $warning)
                <p>{{ $warning }}</p>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('goods-receipts.ai-apply', $receipt) }}" class="goods-receipt-ai-form">
        @csrf

        <div class="goods-receipt-ai-header-grid">
            <label class="auth-field">
                <span>Proveedor</span>
                <select name="supplier_id" class="auth-input">
                    <option value="">Sin proveedor</option>
                    @foreach ($suppliers as $supplier)
                        @continue($supplier->client_id !== null && (int) $supplier->client_id !== (int) $receipt->client_id)
                        <option value="{{ $supplier->id }}" @selected((string) $selectedSupplierId === (string) $supplier->id)>
                            {{ $supplier->name }}
                        </option>
                    @endforeach
                </select>
                @if (filled($proposal['supplier_name'] ?? null))
                    <small class="helper-text">Detectado por IA: {{ $proposal['supplier_name'] }}</small>
                @endif
                @if (filled($proposal['supplier_name'] ?? null) && blank($selectedSupplierId))
                    <small class="helper-text">No hay coincidencia automatica. <a href="{{ route('suppliers.create') }}">Crear proveedor</a>.</small>
                @endif
            </label>

            <label class="auth-field">
                <span>Número de albarán</span>
                <input type="text" name="receipt_number" value="{{ $proposalReceiptNumber }}" class="auth-input">
                @if (filled($proposal['delivery_note_number'] ?? null) && $proposal['delivery_note_number'] !== $proposalReceiptNumber)
                    <small class="helper-text">En el documento {{ $proposal['delivery_note_number'] }}</small>
                @endif
            </label>

            <label class="auth-field">
                <span>Fecha de recepción</span>
                <input type="date" name="received_at" value="{{ $proposalReceivedAt }}" class="auth-input">
            </label>

            <label class="auth-field">
                <span>Fecha del albarán</span>
                <input type="date" name="document_date" value="{{ $proposalDocumentDate }}" class="auth-input">
                @if ($detectedDocumentDate && $detectedDocumentDate !== $proposalDocumentDate)
                    <small class="helper-text">En el documento {{ $detectedDocumentDate }}</small>
                @endif
            </label>

            <div class="goods-receipt-ai-confidence">
                <strong>Confianza</strong>
                <span>
                    @if (($proposal['confidence'] ?? null) !== null)
                        {{ number_format(((float) $proposal['confidence']) * 100, 0, ',', '.') }}%
                    @else
                        No disponible
                    @endif
                </span>
            </div>
        </div>

        <div class="goods-receipt-ai-line-list">
            @foreach ($proposalLines as $index => $line)
                @php
                    $lineWarnings = collect($line['warnings'] ?? [])->filter(fn ($warning) => is_string($warning) && trim($warning) !== '');
                    $quantityUnits = $line['quantity_units'] ?? $line['total_units'] ?? null;
                    $palletCount = $line['pallet_count'] ?? $line['full_pallets'] ?? 0;
                    $peakValues = array_values(array_filter(array_map(fn ($n) => $line['peak_' . $n] ?? null, range(1, 10)), fn ($value) => filled($value)));
                    $peakValues = $peakValues ?: array_slice($line['peaks'] ?? [], 0, 10);
                    $peakValues = $peakValues ?: [$line['pico_units'] ?? $line['peak_units'] ?? null];
                    $serials = $line['serial_numbers'] ?? '';
                @endphp
                <article class="surface-card goods-receipt-ai-line-card">
                    <div class="goods-receipt-ai-line-head">
                        <div>
                            <strong>Linea {{ $index + 1 }}</strong>
                            <span class="ops-page-meta">
                                @if (($line['confidence'] ?? null) !== null)
                                    Confianza {{ number_format(((float) $line['confidence']) * 100, 0, ',', '.') }}%
                                @else
                                    Confianza no disponible
                                @endif
                            </span>
                        </div>
                    </div>

                    @if ($lineWarnings->isNotEmpty())
                        <div class="goods-receipt-ai-line-warnings">
                            @foreach ($lineWarnings as $warning)
                                <p>{{ $warning }}</p>
                            @endforeach
                        </div>
                    @endif

                    <div class="goods-receipt-ai-line-grid">
                        <input type="hidden" name="lines[{{ $index }}][item_id]" value="{{ $line['item_id'] ?? '' }}">

                        <label class="auth-field">
                            <span>SKU</span>
                            <input type="text" name="lines[{{ $index }}][sku]" value="{{ $line['sku'] ?? '' }}" class="auth-input">
                        </label>

                        <label class="auth-field goods-receipt-ai-line-field--wide">
                            <span>Descripcion</span>
                            <input type="text" name="lines[{{ $index }}][description]" value="{{ $line['description'] ?? '' }}" class="auth-input">
                        </label>

                        <label class="auth-field">
                            <span>Lote</span>
                            <input type="text" name="lines[{{ $index }}][lot]" value="{{ $line['lot'] ?? '' }}" class="auth-input">
                        </label>

                        <label class="auth-field">
                            <span>Total uds</span>
                            <input type="number" min="0" step="1" name="lines[{{ $index }}][quantity_units]" value="{{ $quantityUnits }}" class="auth-input">
                        </label>

                        <label class="auth-field">
                            <span>Uds/pallet</span>
                            <input type="number" min="1" step="1" name="lines[{{ $index }}][units_per_pallet]" value="{{ $line['units_per_pallet'] ?? '' }}" class="auth-input">
                        </label>

                        <label class="auth-field">
                            <span>Palés completos</span>
                            <input type="number" min="0" step="1" name="lines[{{ $index }}][pallet_count]" value="{{ $palletCount }}" class="auth-input">
                        </label>

                        @foreach ($peakValues as $peakIndex => $peakValue)
                            <label class="auth-field">
                                <span>Pico {{ $peakIndex + 1 }}</span>
                                <input type="number" min="1" step="1" name="lines[{{ $index }}][peak_{{ $peakIndex + 1 }}]" value="{{ $peakValue ?: '' }}" class="auth-input">
                            </label>
                        @endforeach

                        @if ($serials !== '' && $serials !== [])
                            <label class="auth-field goods-receipt-ai-line-field--wide">
                                <span>Series</span>
                                <textarea name="lines[{{ $index }}][serial_numbers]" class="auth-input" rows="2">{{ is_array($serials) ? implode("\n", $serials) : $serials }}</textarea>
                            </label>
                        @endif

                        <label class="auth-field goods-receipt-ai-line-field--wide">
                            <span>Ubicacion</span>
                            <select name="lines[{{ $index }}][location_id]" class="auth-input">
                                <option value="">Sin ubicacion</option>
                                @foreach ($locations as $location)
                                    @php
                                        $compatibleClients = array_map('intval', $locationClientOptions[$location->id] ?? []);
                                    @endphp
                                    @continue($receipt->client_id && ! in_array((int) $receipt->client_id, $compatibleClients, true))
                                    <option
                                        value="{{ $location->id }}"
                                        data-compatible-clients="{{ implode(',', $compatibleClients) }}"
                                        @selected((string) ($line['location_id'] ?? '') === (string) $location->id)
                                    >
                                        {{ $location->displayLabel() }}
                                    </option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                </article>
            @endforeach
        </div>

        <div class="goods-receipt-document-actions action-buttons">
            <button type="submit" class="button-primary compact-button btn-compact">Aplicar lineas</button>
        </div>
    </form>
</section>
