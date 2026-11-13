<x-layouts.acceso titulo="Recuperar la contraseña">
    <p>Escribe el correo de tu cuenta. Si está registrado, te enviaremos un enlace para crear una contraseña nueva; sirve una sola vez y durante 60 minutos.</p>

    <form method="POST" action="{{ route('password.email') }}" novalidate>
        @csrf

        <div class="mb-4">
            <label for="email" class="form-label">Correo</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus
                @class(['form-control', 'is-invalid' => $errors->has('email')])>
            @error('email')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-primary btn-lg w-100">Enviar el enlace</button>

        <p class="mt-3 mb-0 text-center"><a href="{{ route('login') }}">Volver a ingresar</a></p>
    </form>
</x-layouts.acceso>
