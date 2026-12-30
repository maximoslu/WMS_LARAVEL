<section id="pendientes-expediciones" class="manifest-card manifest-board-section" aria-labelledby="pendientes-expediciones-titulo">
    <h2 id="pendientes-expediciones-titulo">Pendientes</h2>
    <div class="manifest-table-wrap" role="region" aria-label="Salidas pendientes de asignación" tabindex="0">
        <table class="manifest-table manifest-board-table">
            <thead><tr><th scope="col">Salida</th><th scope="col">Cliente y nave</th><th scope="col">Preparadas</th><th scope="col">Estado</th></tr></thead>
            <tbody>
                @forelse ($pending as $dispatch)
                    <tr>
                        <td data-label="Salida">
                            <a class="manifest-document-reference" href="{{ route('dispatches.show', $dispatch) }}">{{ $dispatch->dispatchNumber() }}</a>
                            @if ($dispatch->merchandiseRequest)
                                <small>{{ $dispatch->merchandiseRequest->referenceCode() }}</small>
                            @endif
                        </td>
                        <td data-label="Cliente y nave">{{ $dispatch->client->name }}<small>{{ $dispatch->board_warehouse_name }}</small></td>
                        <td data-label="Preparadas">{{ number_format($dispatch->loadedUnitsCount(), 0, ',', '.') }} uds.</td>
                        <td data-label="Estado"><span class="manifest-pill">Pendiente de vehículo</span></td>
                    </tr>
                @empty
                    <tr><td class="manifest-board-empty" colspan="4">No hay salidas preparadas pendientes de asignación.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $pending->links() }}
</section>
