<form method="POST" action="{{ route('client-portal.preferences') }}" class="portal-form">
    @csrf
    @method('PUT')
    <input type="hidden" name="portal_notices_enabled" value="0">
    <label class="portal-choice"><input type="checkbox" name="portal_notices_enabled" value="1" @checked(auth()->user()->portal_notices_enabled)> Avisarme en el portal de nuevas respuestas e informes programados</label>
    <div><button class="portal-button">Guardar preferencia</button></div>
</form>
