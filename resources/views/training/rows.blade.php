@if ($rows !== [])
    <div class="academy-table-wrap">
        <table class="academy-table">
            <thead><tr><th>Fila</th><th>Referencia</th><th>Código</th><th>Hueco ficticio</th><th>Unidades</th></tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr><td>{{ $row['line'] }}</td><td>{{ $row['sku'] }}</td><td>{{ $row['code'] }}</td><td>{{ $row['bin'] }}</td><td>{{ $row['units'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
