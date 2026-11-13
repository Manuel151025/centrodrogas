<x-layouts.acceso titulo="Confirma tu contraseña">
    <p>Vas a cambiar la seguridad de tu cuenta. Escribe tu contraseña para continuar.</p>

    <form method="POST" action="{{ route('password.confirm.store') }}" novalidate>
        @csrf

        <div class="mb-4">
            <label for="password" class="form-label">Contraseña</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required autofocus
                @class(['form-control', 'is-invalid' => $errors->has('password')])>
            @error('password')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-primary btn-lg w-100">Confirmar</button>
    </form>
</x-layouts.acceso>
