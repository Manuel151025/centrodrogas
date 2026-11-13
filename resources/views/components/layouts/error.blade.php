{{--
    Páginas de error en español, con la marca. No consultan la base de datos:
    pueden mostrarse justo porque algo falló ahí (o porque el sitio no tiene
    droguería).
--}}
@props(['titulo', 'codigo'])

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
        <div class="cd-tarjeta p-4 w-100" style="max-width: 30rem">
            <x-marca.emblema :tamano="52" class="mb-3" />
            <p class="text-secondary mb-1">Error {{ $codigo }}</p>
            <h1 class="mb-3">{{ $titulo }}</h1>
            {{ $slot }}
            <p class="mt-4 mb-0"><a href="{{ url('/') }}">Volver al inicio</a></p>
        </div>
    </main>
</body>
</html>
