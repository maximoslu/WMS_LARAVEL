@props(['reserved' => 0, 'available' => 0, 'prepared' => null])

<small>
    {{ number_format($reserved, 0, ',', '.') }} reservadas · {{ number_format($available, 0, ',', '.') }} disponibles
    @if ($prepared !== null && $prepared > 0) · {{ number_format($prepared, 0, ',', '.') }} preparadas @endif
</small>