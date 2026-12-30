@php
    $proposal = $receipt->ai_extracted_data ?? [];
    $proposalLines = $proposal['lines'] ?? [];
    $summary = $proposal['summary'] ?? [];
    $documentDate = $proposal['document_date'] ?? $proposal['received_date'] ?? null;
    $formattedDate = $documentDate ? (\DateTimeImmutable::createFromFormat('!Y-m-d', $documentDate) ?: null)?->format('d/m/Y') : null;
    $headerSuggestion = array_filter([
        'supplier_id' => $proposal['matched_supplier_id'] ?? null,
        'receipt_number' => $proposal['delivery_note_number'] ?? null,
        'document_date' => $documentDate,
    ]);
    if (isset($headerSuggestion['supplier_id'])) {
        $headerSuggestion['supplier_name'] = $proposal['matched_supplier_name'] ?? $proposal['supplier_name'] ?? null;
    }
    $supplierNames = array_unique(array_filter([$proposal['supplier_name'] ?? null, $proposal['supplier_legal_name'] ?? null]));
    $measures = ['units' => 'unidades', 'boxes' => 'cajas', 'packages' => 'bultos', 'pallets' => 'palés'];
    $formatNumber = fn ($quantity) => number_format((float) $quantity, floor((float) $quantity) == $quantity ? 0 : 2, ',', '.');
    $fromDetail = $fromDetail ?? false;
    $ready = $fromDetail || in_array($receipt->ai_status, [\App\Models\GoodsReceipt::AI_STATUS_COMPLETED, \App\Models\GoodsReceipt::AI_STATUS_REVIEWED], true);
@endphp

@if ($receipt->ai_status === \App\Models\GoodsReceipt::AI_STATUS_FAILED)
    <p class="form-error" role="status">{{ $receipt->ai_error ?: 'La interpretación no se pudo completar. Puedes reintentar o continuar manualmente.' }}</p>
@elseif ($ready && $proposal !== [])
    <section class="goods-receipt-ai-card" aria-labelledby="receipt-ai-summary-title">
        <h3 id="receipt-ai-summary-title">{{ $fromDetail ? 'Propuesta IA del albaran' : 'Propuesta del albarán' }}</h3>

        @if (isset($summary['references']))
            <p>
                {{ $summary['references'] }} {{ $summary['references'] === 1 ? 'referencia' : 'referencias' }}
                · {{ $summary['matched_references'] }} en el catálogo
                · {{ $summary['pending_lines'] }} {{ $summary['pending_lines'] === 1 ? 'línea por revisar' : 'líneas por revisar' }}
                @if ($summary['pallets_declared'] > 0) · {{ $summary['pallets_declared'] }} palés físicos declarados @endif
                @if ($summary['partial_quantities'] > 0) · {{ $summary['partial_quantities'] }} cantidades parciales declaradas @endif
            </p>
        @endif

        @if ($supplierNames !== [] || $headerSuggestion !== [] || filled($proposal['supplier_tax_id'] ?? null))
            <dl class="goods-receipt-ai-header-grid">
                @if ($supplierNames !== [])
                    <div><dt>Proveedor en el documento</dt><dd>{{ implode(' · ', $supplierNames) }}</dd></div>
                @endif
                @if (filled($proposal['supplier_tax_id'] ?? null))
                    <div><dt>NIF</dt><dd>{{ $proposal['supplier_tax_id'] }}</dd></div>
                @endif
                @if (filled($proposal['delivery_note_number'] ?? null))
                    <div><dt>Número de albarán</dt><dd>{{ $proposal['delivery_note_number'] }}</dd></div>
                @endif
                @if ($documentDate)
                    <div><dt>Fecha del albarán</dt><dd>{{ $formattedDate ?? $documentDate }}</dd></div>
                @endif
                @if (!empty($proposal['references']))
                    <div><dt>Otras referencias</dt><dd>{{ implode(' · ', $proposal['references']) }}</dd></div>
                @endif
            </dl>
        @endif

        @if (isset($proposal['declared_total_units']) || isset($summary['subtotal_units']))
            <p>
                @if (isset($proposal['declared_total_units'])) Total declarado de producto {{ $formatNumber($proposal['declared_total_units']) }} unidades @endif
                @if (isset($proposal['declared_total_units'], $summary['subtotal_units'])) · @endif
                @if (isset($summary['subtotal_units'])) Suma de líneas {{ $formatNumber($summary['subtotal_units']) }} unidades @endif
            </p>
        @endif

        @if (!empty($proposal['warnings']))
            <ul class="goods-receipt-ai-warning-list">
                @foreach ($proposal['warnings'] as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        @endif

        @foreach ($proposalLines as $line)
            <details class="goods-receipt-ai-line-card">
                <summary>
                    <strong>{{ $line['sku'] ?? $line['description'] ?? 'Referencia pendiente' }}</strong>
                    @if (isset($line['total_units'])) · {{ $formatNumber($line['total_units']) }} unidades @endif
                    @if ($line['requires_review'] ?? false) · Revisar @endif
                </summary>
                <div class="goods-receipt-ai-line-grid">
                    <div>
                        @if (isset($line['sku'], $line['description'])) <p>{{ $line['description'] }}</p> @endif
                        @if (!empty($line['lot'])) <p>Lote {{ $line['lot'] }}</p> @endif
                        @if (!empty($line['serial_numbers'])) <p>Series {{ implode(', ', $line['serial_numbers']) }}</p> @endif
                        @if (isset($line['page'])) <p>Página {{ $line['page'] }} del documento</p> @endif
                    </div>
                    <div>
                        @if (isset($line['reported_quantity']))
                            <p>Cantidad declarada {{ $formatNumber($line['reported_quantity']) }} {{ $line['unit_of_measure_label'] ?? $measures[$line['quantity_unit'] ?? ''] ?? '' }}</p>
                        @endif
                        @if (isset($line['units_per_pallet'])) <p>{{ $formatNumber($line['units_per_pallet']) }} unidades por palé declaradas</p> @endif
                        @if (isset($line['declared_full_pallets'])) <p>{{ $formatNumber($line['declared_full_pallets']) }} palés completos declarados</p> @endif
                        @if (!empty($line['declared_peaks'])) <p>Picos declarados {{ implode(' + ', array_map($formatNumber, $line['declared_peaks'])) }} unidades</p> @endif
                        @if (isset($line['physical_pallets_declared'])) <p>{{ $formatNumber($line['physical_pallets_declared']) }} palés físicos declarados</p> @endif
                        @if (isset($line['calculated']))
                            <p>Propuesta calculada {{ $formatNumber($line['calculated']['full_pallets']) }} palés completos y {{ $formatNumber($line['calculated']['peak_units']) }} unidades parciales</p>
                        @endif
                    </div>
                </div>
                @if (!empty($line['warnings']))
                    <ul class="goods-receipt-ai-line-warnings">
                        @foreach ($line['warnings'] as $warning)
                            <li>{{ $warning }}</li>
                        @endforeach
                    </ul>
                @endif
            </details>
        @endforeach

        @if ($fromDetail && ($isEditable ?? false) && ! $receipt->isConfirmed())
            <div class="action-buttons">
                <a class="button-primary compact-button" href="{{ route('goods-receipts.edit', [$receipt, 'step' => 2]) }}">Aplicar lineas en el editor</a>
                @if ($supplierNames !== [] && empty($proposal['matched_supplier_id']) && ($canCreateSuppliers ?? false))
                    <a class="button-secondary compact-button" href="{{ route('suppliers.create') }}">Crear proveedor</a>
                @endif
            </div>
        @elseif (! $fromDetail && ($headerSuggestion !== [] || $proposalLines !== []))
            <div class="action-buttons">
                @if ($headerSuggestion !== [])
                    <button type="button" class="button-secondary compact-button" data-use-ai-header
                        data-ai-header="{{ json_encode($headerSuggestion, JSON_THROW_ON_ERROR) }}">Completar campos vacíos de cabecera</button>
                @endif
                @if ($proposalLines !== [])
                    <button type="button" class="button-primary compact-button" data-use-ai-proposal
                        data-ai-proposal="{{ json_encode($proposalLines, JSON_THROW_ON_ERROR) }}">Añadir propuesta al editor</button>
                @endif
            </div>
        @endif
    </section>
@endif
