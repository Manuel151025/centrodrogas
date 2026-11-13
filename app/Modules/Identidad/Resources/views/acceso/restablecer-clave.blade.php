<x-layouts.acceso titulo="Contraseña nueva">
    <form method="POST" action="{{ route('password.update') }}" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <div class="mb-3">
            <label for="email" class="form-label">Correo</label>
            <input id="email" name="email" type="email" value="{{ old('email', $request->email) }}" autocomplete="username" required
                @class(['form-control', 'is-invalid' => $errors->has('email')])>
            @error('email')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="password" class="form-label">Contraseña nueva</label>
            <input id="password" name="password" type="password" autocomplete="new-password" required aria-describedby="password-ayuda"
                @class(['form-control', 'is-invalid' => $errors->has('password')])>
            <div id="password-ayuda" class="form-text">Al menos 12 caracteres. Una frase que recuerdes sirve mejor que una palabra con símbolos.</div>
            @error('password')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-4">
            <label for="password_confirmation" class="form-label">Repite la contraseña nueva</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required class="form-control">
        </div>

        <button type="submit" class="btn btn-primary btn-lg w-100">Guardar la contraseña</button>
    </form>
</x-layouts.acceso>
