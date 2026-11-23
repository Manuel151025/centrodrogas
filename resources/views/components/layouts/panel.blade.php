{{--
    El panel del personal: barra con la marca, quién está adentro y salir;
    debajo, el contenido de cada pantalla.
--}}
@props(['titulo'])

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $titulo }} · Panel Centrodrogas</title>
    @vite(['resources/css/app.css'])
</head>
<body class="cd-panel">
    <header class="cd-panel__barra d-flex align-items-center gap-3">
        <a href="{{ route('panel.inicio') }}" class="d-flex align-items-center gap-2 text-decoration-none" aria-label="Centrodrogas, inicio del panel">
            <x-marca.emblema :tamano="40" />
            <x-marca.nombre class="fs-5 d-none d-sm-inline" />
        </a>

        <nav aria-label="Panel" class="d-flex align-items-center gap-3 ms-3">
            @can('maestro.clasificar')
                <a href="{{ route('panel.maestro.cola') }}" class="fw-bold">Por clasificar</a>
                <a href="{{ route('panel.maestro.avisos') }}" class="fw-bold">Avisos del INVIMA</a>
                <a href="{{ route('panel.maestro.locales') }}" class="fw-bold">Referencias locales</a>
            @endcan
            @can('productos.ver')
                <a href="{{ route('panel.productos.lista') }}" class="fw-bold">Productos</a>
            @endcan
            @can('inventario.registrar_entrada')
                <a href="{{ route('panel.inventario.recibir') }}" class="fw-bold">Recibir mercancía</a>
            @endcan
            @can('inventario.ver')
                <a href="{{ route('panel.inventario.actas') }}" class="fw-bold">Actas</a>
                <a href="{{ route('panel.inventario.vencimientos') }}" class="fw-bold">Vencimientos</a>
                <a href="{{ route('panel.inventario.bajo-minimo') }}" class="fw-bold">Bajo el mínimo</a>
                <a href="{{ route('panel.inventario.inicial') }}" class="fw-bold">Inventario inicial</a>
            @endcan
            @if (auth()->user()->can('maestro.clasificar') || auth()->user()->can('productos.editar'))
                <a href="{{ route('panel.productos.codigos') }}" class="fw-bold">Códigos de barras</a>
            @endif
            @if (auth()->user()->can('proveedores.gestionar') || auth()->user()->can('proveedores.autorizar'))
                <a href="{{ route('panel.proveedores.lista') }}" class="fw-bold">Proveedores</a>
            @endif
        </nav>

        <div class="ms-auto d-flex align-items-center gap-3">
            <span class="text-secondary d-none d-md-inline">{{ auth()->user()->nombre }} {{ auth()->user()->apellidos }}</span>
            <a href="{{ route('panel.seguridad') }}" class="fw-bold">Seguridad</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="btn btn-outline-primary">Salir</button>
            </form>
        </div>
    </header>

    <main class="cd-panel__contenido">
        @if (session('aviso'))
            <div class="cd-aviso cd-aviso--atencion mb-4" role="status">
                <p>{{ session('aviso') }}</p>
            </div>
        @endif

        <h1 class="mb-4">{{ $titulo }}</h1>

        {{ $slot }}
    </main>
</body>
</html>
