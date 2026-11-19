<x-layouts.panel titulo="Panel">
    <p class="fs-5">Hola, {{ $usuario->nombre }}.</p>

    @can('maestro.clasificar')
        <livewire:catalogo.alerta-avisos-invima />
        <div class="cd-tarjeta mb-3">
            <h2 class="h3">Medicamentos por clasificar</h2>
            <p>Lo que llega del INVIMA no se vende en la tienda en línea hasta que decidas su condición de venta y si necesita cadena de frío (y, si lo tiene, su precio máximo regulado).</p>
            <a href="{{ route('panel.maestro.cola') }}" class="btn btn-primary">Ir a la lista</a>
        </div>
    @endcan

    @can('inventario.ver')
        <livewire:inventario.alerta-vencimientos />
        <livewire:inventario.bajo-minimo :limite="5" />
    @endcan
</x-layouts.panel>
