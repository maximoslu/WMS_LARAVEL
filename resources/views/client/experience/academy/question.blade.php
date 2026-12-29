<form method="post" action="{{ $answerRoute }}" class="grid gap-3">
    @csrf
    <input type="hidden" name="revision" value="{{ $attempt?->revision ?? 0 }}">
    <fieldset class="grid gap-2">
        <legend class="font-semibold mb-2">{{ $check['question'] }}</legend>
        @foreach ($check['choices'] as $key => $choice)
            <label class="flex gap-2 items-start">
                <input type="radio" name="assessment_choice" value="{{ $key }}" required>
                <span>{{ $choice }}</span>
            </label>
        @endforeach
    </fieldset>
    @error('assessment_choice')<p class="alert alert-error" role="alert">{{ $message }}</p>@enderror
    @error('answer')<p class="alert alert-error" role="alert">{{ $message }}</p>@enderror
    <div><button class="button-primary" type="submit">Comprobar respuesta</button></div>
</form>
