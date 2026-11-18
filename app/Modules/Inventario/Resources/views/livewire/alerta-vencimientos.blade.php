<div class="cd-tarjeta mb-3">
    <h2 class="h3">Vencimientos</h2>
    @if ($cuantosPronto === 0 && $cuantosFuera === 0)
        <p class="mb-3">Nada sale de la venta en los próximos 30 días.</p>
    @else
        @if ($cuantosFuera > 0)
            <div class="cd-aviso cd-aviso--atencion mb-3"><p>{{ $cuantosFuera }} {{ $cuantosFuera === 1 ? 'lote ya salió' : 'lotes ya salieron' }} de la venta por vida útil y {{ $cuantosFuera === 1 ? 'espera' : 'esperan' }} la baja.</p></div>
        @endif
        @if ($cuantosPronto > 0)
            <p class="mb-2">Salen de la venta en los próximos 30 días: {{ $cuantosPronto }} {{ $cuantosPronto === 1 ? 'lote' : 'lotes' }}, {{ $valorPronto }} a costo.</p>
            <ul class="mb-3">
                @foreach ($pronto as $l)
                    <li wire:key="alerta-{{ $l->lote->id }}">{{ $l->productoNombre }}, lote {{ $l->lote->numero_lote }}: {{ $l->lote->cantidad_actual }} unidades, {{ $l->valor->paraLeer() }}; último día de venta {{ $l->ultimoDiaDeVenta->format('d/m/Y') }}.</li>
                @endforeach
            </ul>
        @endif
    @endif
    <a href="{{ route('panel.inventario.vencimientos') }}" class="btn btn-primary">Ver los vencimientos</a>
</div>
