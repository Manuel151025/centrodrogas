<div>
    <p class="mb-4">Productos cuyas unidades <span class="fw-bold">vendibles</span> llegaron a su mínimo o bajaron de él. Lo vencido, lo que salió de la venta por vida útil y lo bloqueado no cuenta. El mínimo se fija en la página de cada producto.</p>

    @if ($productos === [])
        <p class="text-secondary">Ningún producto está en su mínimo.</p>
    @else
        <div class="cd-tarjeta p-0 overflow-auto">
            <table class="table mb-0">
                <caption class="visually-hidden">Productos en su stock mínimo o por debajo</caption>
                <thead>
                    <tr><th scope="col" class="ps-3">Producto</th><th scope="col">Vendibles</th><th scope="col" class="pe-3">Mínimo</th></tr>
                </thead>
                <tbody>
                    @foreach ($productos as $p)
                        <tr wire:key="bajo-{{ $p->productoId }}">
                            <td class="ps-3"><a href="{{ route('panel.inventario.lotes', $p->productoId) }}">{{ $p->nombre }}</a></td>
                            <td style="font-variant-numeric: tabular-nums" @class(['fw-bold' => $p->vendibles === 0])>{{ $p->vendibles === 0 ? 'Ninguna' : $p->vendibles }}</td>
                            <td class="pe-3" style="font-variant-numeric: tabular-nums">{{ $p->minimo }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
