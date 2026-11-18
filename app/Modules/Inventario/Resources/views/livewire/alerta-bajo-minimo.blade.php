<div class="cd-tarjeta mb-3">
    <h2 class="h3">Stock mínimo</h2>
    @if ($total === 0)
        <p class="mb-3">Ningún producto está en su mínimo.</p>
    @else
        <p class="mb-2">{{ $total }} {{ $total === 1 ? 'producto está' : 'productos están' }} en su mínimo o por debajo: hay que pedir.</p>
        <ul class="mb-3">
            @foreach ($productos as $p)
                <li wire:key="minimo-{{ $p->productoId }}">{{ $p->nombre }}: {{ $p->vendibles === 0 ? 'ninguna vendible' : "{$p->vendibles} vendibles" }}, mínimo {{ $p->minimo }}.</li>
            @endforeach
        </ul>
    @endif
    <a href="{{ route('panel.inventario.bajo-minimo') }}" class="btn btn-primary">Ver los productos bajo el mínimo</a>
</div>
