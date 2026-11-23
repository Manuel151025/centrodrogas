{{-- Un acta de inventario inicial (HU-05.7). Lo que se muestra es la copia guardada en el acta, no el catálogo de hoy. --}}
<h2 id="titulo-acta" class="h3 mb-1">Acta de inventario inicial #{{ $acta->id }}</h2>
<p class="text-secondary mb-3">
    {{ $acta->registrado_at->locale('es')->translatedFormat('d/m/Y g:i a') }} · firmada por el regente, registro {{ $acta->registro_firmante }}
</p>
<div class="overflow-auto">
    <table class="table mb-3">
        <thead>
            <tr>
                <th scope="col">Producto</th><th scope="col">Lote</th><th scope="col">Vence</th>
                <th scope="col">Unidades</th><th scope="col">Costo por unidad</th><th scope="col">Resultado</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($acta->items as $item)
                <tr wire:key="item-{{ $item->id }}">
                    <td>{{ $item->producto_nombre }} @if ($item->registro_sanitario)<div class="small text-secondary">{{ $item->registro_sanitario }}</div>@endif</td>
                    <td>{{ $item->numero_lote }}</td>
                    <td>{{ $item->vencimiento_solo_mes ? $item->fecha_vencimiento->format('m/Y').' (fin de mes)' : $item->fecha_vencimiento->format('d/m/Y') }}</td>
                    <td>{{ $item->cantidad }}</td>
                    <td style="font-variant-numeric: tabular-nums">{{ $item->costo_unitario === null ? 'sin costo' : \App\Modules\Shared\Valores\Pesos::desde($item->costo_unitario)->paraLeer() }}</td>
                    <td>
                        @if ($item->resultado === \App\Modules\Inventario\Models\InventarioInicialItem::APTO)
                            <span class="cd-etiqueta cd-etiqueta--formula">Entró al inventario</span>
                        @else
                            <span class="cd-etiqueta cd-etiqueta--peligro">No apto</span>
                            <div class="small mt-1">{{ $item->motivo }}</div>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@if ($acta->observaciones)
    <p><span class="fw-bold">Observaciones:</span> {{ $acta->observaciones }}</p>
@endif
@if ($acta->items->contains('resultado', \App\Modules\Inventario\Models\InventarioInicialItem::NO_APTO))
    <p class="mb-3">Lo no apto no se vende. Lo vencido o sin vida útil quedó fuera de la venta, para darlo de baja en <a href="{{ route('panel.inventario.vencimientos') }}">Vencimientos</a>; lo de registro no vigente no entró: sepárelo para devolverlo o darlo de baja. El acta queda como constancia.</p>
@endif
