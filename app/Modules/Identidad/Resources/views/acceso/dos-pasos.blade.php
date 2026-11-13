<x-layouts.acceso titulo="Verificación en dos pasos">
    <p>Escribe el código de 6 dígitos que muestra la aplicación de autenticación en tu celular.</p>

    <form method="POST" action="{{ route('two-factor.login.store') }}" novalidate>
        @csrf

        <div class="mb-4">
            <label for="code" class="form-label">Código</label>
            <input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" autofocus
                @class(['form-control', 'is-invalid' => $errors->has('code')])>
            @error('code')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-primary btn-lg w-100">Verificar</button>

        <details class="mt-4" @if ($errors->has('recovery_code')) open @endif>
            <summary class="fw-bold" style="min-height: 2.75rem; cursor: pointer">¿No tienes el celular a mano?</summary>
            <p class="mt-2">Usa uno de los códigos de recuperación que guardaste al activar la verificación. Cada código sirve una sola vez.</p>
            <label for="recovery_code" class="form-label">Código de recuperación</label>
            <input id="recovery_code" name="recovery_code" type="text" autocomplete="off"
                @class(['form-control', 'is-invalid' => $errors->has('recovery_code')])>
            @error('recovery_code')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </details>
    </form>
</x-layouts.acceso>
