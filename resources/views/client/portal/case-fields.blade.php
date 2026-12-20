<label>Mensaje <textarea class="auth-input" name="body" rows="4" maxlength="6000" required>{{ old('body') }}</textarea></label>
<label>Adjunto privado (PDF, JPG o PNG, hasta 5 MB) <input class="auth-input" name="attachment" type="file" accept=".pdf,.jpg,.jpeg,.png"></label>
@if ($errors->any())
    <ul class="auth-error" role="alert">
        @foreach ($errors->all() as $error) <li>{{ $error }}</li> @endforeach
    </ul>
@endif
