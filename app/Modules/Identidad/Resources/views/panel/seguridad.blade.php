<x-layouts.panel titulo="Seguridad de tu cuenta">
    <section class="cd-tarjeta mb-4" aria-labelledby="dos-pasos">
        <h2 id="dos-pasos" class="mb-2">Verificación en dos pasos</h2>

        @if ($activa)
            <p class="mb-3"><span class="cd-etiqueta cd-etiqueta--formula">Activa</span></p>
            <p>Al ingresar, además de tu contraseña, te pediremos el código de la aplicación de tu celular.</p>

            @if ($codigos !== [])
                <div class="cd-aviso cd-aviso--atencion my-3">
                    <div>
                        <p class="cd-aviso__titulo">Guarda estos códigos de recuperación en un lugar seguro.</p>
                        <p>Te sirven para entrar si pierdes el celular. Cada uno funciona una sola vez y no los volveremos a mostrar.</p>
                        <ul class="list-unstyled font-monospace fs-5 mb-0">
                            @foreach ($codigos as $codigo)
                                <li>{{ $codigo }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            <form method="POST" action="{{ route('two-factor.regenerate-recovery-codes') }}" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-outline-primary">Generar códigos de recuperación nuevos</button>
            </form>
        @elseif ($porConfirmar)
            <ol class="ps-3">
                <li class="mb-2">Abre en tu celular una aplicación de autenticación (Google Authenticator, Microsoft Authenticator o similar).</li>
                <li class="mb-2">Escanea este código, o escribe la clave que aparece debajo.</li>
                <li>Escribe el código de 6 dígitos que te muestra la aplicación.</li>
            </ol>

            <div class="d-flex flex-wrap align-items-center gap-4 my-3">
                <div class="bg-white p-2 border rounded" aria-hidden="true">{!! $qr !!}</div>
                <div>
                    <div class="text-secondary small">Clave para escribir a mano</div>
                    <div class="font-monospace fs-5">{{ $clave }}</div>
                </div>
            </div>

            <form method="POST" action="{{ route('two-factor.confirm') }}" novalidate style="max-width: 20rem">
                @csrf
                <label for="code" class="form-label">Código</label>
                <input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code"
                    @class(['form-control mb-3', 'is-invalid' => $errors->confirmTwoFactorAuthentication->has('code')])>
                @if ($errors->confirmTwoFactorAuthentication->has('code'))
                    <div class="invalid-feedback d-block mb-3">{{ $errors->confirmTwoFactorAuthentication->first('code') }}</div>
                @endif
                <button type="submit" class="btn btn-primary">Activar</button>
            </form>
        @else
            <p>Protege tu cuenta: además de la contraseña, al ingresar te pediremos un código que cambia cada 30 segundos en tu celular. Así, una contraseña robada no basta para entrar.</p>
            @if ($usuario->debeUsarDosPasos())
                <p><span class="cd-etiqueta cd-etiqueta--atencion">Obligatoria para tu cuenta</span></p>
            @endif
            <form method="POST" action="{{ route('two-factor.enable') }}">
                @csrf
                <button type="submit" class="btn btn-primary">Configurar la verificación en dos pasos</button>
            </form>
        @endif
    </section>
</x-layouts.panel>
