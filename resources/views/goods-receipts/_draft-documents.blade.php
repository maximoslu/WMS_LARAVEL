@php
    $documentReceipt = $receiptForDocuments ?? null;
    $savedDraft = $documentReceipt?->exists ?? false;
    $hasDocument = filled($documentReceipt?->document_path);
    $documentType = $documentReceipt?->document_mime;
    $canPreview = in_array($documentType, ['application/pdf', 'image/jpeg', 'image/png'], true);
@endphp

<section class="receipt-documents" data-receipt-documents
    @if ($savedDraft)
        data-attach-url="{{ route('goods-receipts.documents.attach', $documentReceipt) }}"
        data-remove-url="{{ route('goods-receipts.documents.remove', $documentReceipt) }}"
        data-start-url="{{ route('goods-receipts.capture.start', $documentReceipt) }}"
        data-revision="{{ \App\Services\GoodsReceipts\GoodsReceiptDraftDocuments::revision($documentReceipt) }}"
    @endif
    aria-labelledby="receipt-document-heading">
    <h3 id="receipt-document-heading">Albarán adjunto</h3>
    <div class="receipt-documents__drop" data-receipt-drop>
        <div class="receipt-documents__info">
            <p class="receipt-documents__filename" data-receipt-document-name>{{ $documentReceipt?->document_original_name ?: ($hasDocument ? 'Albarán adjunto' : 'Pendiente de adjuntar') }}</p>
            <p class="receipt-documents__help">PDF, JPG o PNG hasta 50 MB. <span class="receipt-documents__desktop">Puedes arrastrarlo aquí.</span></p>
        </div>
        <input type="file" id="receipt-document-file" class="sr-only" tabindex="-1"
            @if ($savedDraft) multiple @else name="document" @endif
            data-receipt-document-file accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
        <input type="file" class="sr-only" tabindex="-1" data-receipt-document-camera accept="image/jpeg,image/png" capture="environment">
        <div class="receipt-documents__actions">
            <button type="button" class="button-secondary compact-button" data-receipt-document-pick>{{ $hasDocument ? 'Sustituir archivo' : 'Subir archivo' }}</button>
            <button type="button" class="button-secondary compact-button receipt-documents__camera" data-receipt-document-take>Usar cámara</button>
            <a class="button-secondary compact-button" data-receipt-document-preview target="_blank" rel="noopener noreferrer"
                @if ($hasDocument) href="{{ $canPreview && $savedDraft ? route('goods-receipts.documents.preview', $documentReceipt) : route('goods-receipts.document', $documentReceipt) }}" @else hidden @endif>{{ $hasDocument && !$canPreview ? 'Descargar' : 'Previsualizar' }}</a>
            <button type="button" class="button-secondary compact-button" data-receipt-document-remove @unless ($hasDocument) hidden @endunless>Retirar</button>
            @if ($savedDraft)
                <button type="button" class="button-secondary compact-button" data-receipt-capture-start>Subir desde móvil</button>
            @else
                <button type="submit" class="button-secondary compact-button" name="start_capture" value="1">Subir desde móvil</button>
            @endif
        </div>
    </div>
    @error('document')<p class="form-error">{{ $message }}</p>@enderror
    <p class="receipt-documents__feedback" data-receipt-document-feedback role="status" hidden></p>

    @if ($savedDraft)
        <dialog class="receipt-capture-dialog" data-receipt-capture-dialog aria-labelledby="receipt-capture-dialog-title">
            <h3 id="receipt-capture-dialog-title">Subir desde móvil</h3>
            <p data-receipt-capture-message role="status">Escanea el QR con la cámara. Usa la misma cuenta de MAXIMO WMS en el móvil.</p>
            <img class="receipt-capture-dialog__qr" data-receipt-capture-qr alt="Código QR temporal para adjuntar el albarán" width="210" height="210">
            <a data-receipt-capture-link rel="noopener noreferrer" target="_blank" href="#">Abrir enlace de captura</a>
            <footer class="receipt-documents__actions">
                <button type="button" class="button-secondary compact-button" data-receipt-capture-revoke>Cancelar captura</button>
                <button type="button" class="button-secondary compact-button" data-receipt-capture-close>Cerrar</button>
            </footer>
        </dialog>
    @endif
</section>
