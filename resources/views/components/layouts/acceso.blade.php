{{--
    Pantallas de acceso del personal: ingresar, dos pasos, recuperar la
    contraseña. Una sola columna centrada, con el emblema arriba.
--}}
@props(['titulo'])

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $titulo }} · Centrodrogas</title>
    @vite(['resources/css/app.css'])
</head>
<body class="cd-panel">
    <main class="d-flex align-items-center justify-content-center px-3 py-5" style="min-height: 100vh">
        <div class="w-100" style="max-width: 26rem">
            <div class="d-flex align-items-center gap-3 mb-4">
                <x-marca.emblema :tamano="52" />
                <div>
                    <x-marca.nombre class="fs-3" />
                    <div class="text-secondary small">Panel del personal</div>
                </div>
            </div>

            <div class="cd-tarjeta p-4">
                <h1 class="mb-3">{{ $titulo }}</h1>

                @if (session('status'))
                    <div class="cd-aviso cd-aviso--atencion mb-3" role="status">
                        <p>{{ session('status') }}</p>
                    </div>
                @endif

                {{ $slot }}
            </div>
        </div>
    </main>
</body>
</html>
