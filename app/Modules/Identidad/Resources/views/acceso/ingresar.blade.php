<x-layouts.acceso titulo="Ingresar">
    <form method="POST" action="{{ route('login') }}" novalidate>
        @csrf

        <div class="mb-3">
            <label for="email" class="form-label">Correo</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus
                @class(['form-control', 'is-invalid' => $errors->has('email')])
                @error('email') aria-describedby="email-error" aria-invalid="true" @enderror>
            @error('email')
                <div id="email-error" class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-4">
            <label for="password" class="form-label">Contraseña</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required
                @class(['form-control', 'is-invalid' => $errors->has('password')])>
            @error('password')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-primary btn-lg w-100">Ingresar</button>

        @if (Route::has('password.request'))
            <p class="mt-3 mb-0 text-center">
                <a href="{{ route('password.request') }}">¿Olvidaste tu contraseña?</a>
            </p>
        @else
            {{-- Sin correo todavía (doc 11): la contraseña la restablece el administrador. --}}
            <p class="mt-3 mb-0 text-center text-secondary">¿Olvidaste tu contraseña? Pídele al administrador que la restablezca.</p>
        @endif
    </form>
</x-layouts.acceso>
