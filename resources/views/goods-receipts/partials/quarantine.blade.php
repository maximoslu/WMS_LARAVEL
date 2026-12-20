@if ($quarantineCases->isNotEmpty() || $quarantineRecordableLines->isNotEmpty())
    <section class="surface-card compact-card" aria-label="Daños y cuarentena">
        <h3>Daños y cuarentena</h3>

        @foreach ($quarantineCases as $case)
            @php
                $line = $receipt->lines->find($case->goods_receipt_line_id);
                $label = match ($case->status) {
                    \App\Models\ReceiptQuarantineCase::PENDING => 'Daño pendiente de contabilizar',
                    \App\Models\ReceiptQuarantineCase::HELD => 'Retenida',
                    \App\Models\ReceiptQuarantineCase::RELEASED => 'Liberada',
                    \App\Models\ReceiptQuarantineCase::CANCELLED => 'Cancelada',
                    \App\Models\ReceiptQuarantineCase::REJECTED => 'Rechazada y retirada',
                };
            @endphp
            <article class="warehouse-prep-line">
                <strong>{{ $line?->sku ?? $line?->item?->sku }} · {{ $case->quantity_units }} uds · {{ $label }}</strong>
                <p>{{ $case->reason }} · {{ $case->recorder?->name }} · {{ $case->created_at?->format('d/m/Y H:i') }}</p>
                <a class="button-secondary compact-button" href="{{ route('goods-receipts.quarantine.evidence', [$receipt, $case]) }}">Descargar evidencia privada</a>
                @if ($case->status === \App\Models\ReceiptQuarantineCase::RELEASED)
                    <p>{{ $case->release_reason }} · {{ $case->releaser?->name }} · {{ $case->released_at?->format('d/m/Y H:i') }}</p>
                @elseif ($case->status === \App\Models\ReceiptQuarantineCase::HELD && $receipt->returnLine)
                    <a class="button-secondary" href="{{ route('returns.show', $receipt->returnLine->return_case_id) }}">Resolver en el expediente de devolución</a>
                @elseif ($case->status === \App\Models\ReceiptQuarantineCase::HELD && auth()->user()->canAccessRole(\App\Models\Role::ADMINISTRACION))
                    <form method="POST" action="{{ route('goods-receipts.quarantine.release', [$receipt, $case]) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="operation_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                        <label class="auth-field">
                            <span>Motivo de liberación</span>
                            <textarea name="reason" class="auth-input" maxlength="1000" required></textarea>
                        </label>
                        <button class="button-primary compact-button" type="submit">Liberar partida</button>
                    </form>
                @endif
            </article>
        @endforeach

        @if ($quarantineRecordableLines->isNotEmpty())
            <p>Para retener parte de una línea, guarda primero una línea separada con la cantidad dañada, su lote y sus series.</p>
            @foreach ($quarantineRecordableLines as $line)
                <details>
                    <summary>Registrar daño · {{ $line->sku ?? $line->item?->sku }} · {{ $line->quantity_units }} uds</summary>
                    <form method="POST" enctype="multipart/form-data" action="{{ route('goods-receipts.quarantine.store', [$receipt, $line]) }}">
                        @csrf
                        <input type="hidden" name="operation_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                        <input type="hidden" name="quantity" value="{{ $line->quantity_units }}">
                        <label class="auth-field">
                            <span>Motivo del daño</span>
                            <textarea name="reason" class="auth-input" maxlength="1000" required></textarea>
                        </label>
                        <label class="auth-field">
                            <span>Evidencia privada (JPG, PNG o PDF, hasta 10 MB)</span>
                            <input type="file" name="evidence" accept=".jpg,.jpeg,.png,.pdf" required>
                        </label>
                        <button class="button-secondary compact-button" type="submit">Registrar daño</button>
                    </form>
                </details>
            @endforeach
        @endif

        @if ($quarantineCases->isNotEmpty() && in_array($receipt->status, [\App\Models\GoodsReceipt::STATUS_DRAFT, \App\Models\GoodsReceipt::STATUS_PENDING_REVIEW], true))
            <form method="POST" action="{{ route('goods-receipts.confirm', $receipt) }}">
                @csrf
                @method('PATCH')
                @if ($receipt->inbound_notice_id && auth()->user()->canAccessRole(\App\Models\Role::ADMINISTRACION))
                    <label class="auth-field">
                        <span>Motivo si autoriza un exceso</span>
                        <input class="auth-input" name="excess_reason" maxlength="1000" value="{{ old('excess_reason') }}">
                    </label>
                @endif
                <button class="button-primary compact-button" type="submit">Confirmar entrada y contabilizar cuarentena</button>
            </form>
        @endif
    </section>
@endif
