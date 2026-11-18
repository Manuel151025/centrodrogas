{{-- Un acta de recepción (HU-04.3). Lo que se muestra es la copia guardada en el acta, no el catálogo de hoy. --}}
<h2 id="titulo-acta" class="h3 mb-1">Acta de recepción #{{ $acta->id }}</h2>
<p class="text-secondary mb-3">
    {{ $acta->proveedor?->nombre }} · factura {{ $acta->numero_factura }} · {{ $acta->recibida_at->locale('es')->translatedFormat('d/m/Y g:i a') }}
</p>
<div class="overflow-auto">
    <table class="table mb-3">
        <thead>
            <tr>
                <th scope="col">Producto</th><th scope="col">Lote</th><th scope="col">Vence</th>
                <th scope="col">Unidades</th><th scope="col">Revisión</th><th scope="col">Resultado</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($acta->items as $item)
                <tr wire:key="item-{{ $item->id }}">
                    <td>{{ $item->producto_nombre }}</td>
                    <td>{{ $item->numero_lote }}</td>
                    <td>{{ $item->vencimiento_solo_mes ? $item->fecha_vencimiento->format('m/Y').' (fin de mes)' : $item->fecha_vencimiento->format('d/m/Y') }}</td>
                    <td>{{ $item->cantidad }}</td>
                    <td class="small">
                        Empaque {{ $item->empaque_bueno ? 'bien' : 'averiado' }}
                        @if ($item->requeria_frio) · {{ str_replace('.', ',', (string) $item->temperatura_llegada) }} °C @endif
                        @if ($item->registro_sanitario) · {{ $item->registro_sanitario }} ({{ $item->registro_estado }}) @endif
                    </td>
                    <td>
                        @if ($item->resultado === \App\Modules\Inventario\Enums\ResultadoRecepcion::Aceptado)
                            <span class="cd-etiqueta cd-etiqueta--formula">Entró al inventario</span>
                        @else
                            <span class="cd-etiqueta cd-etiqueta--peligro">Rechazado</span>
                            <div class="small mt-1">{{ $item->motivo_rechazo }}</div>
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
@if ($acta->items->contains('resultado', \App\Modules\Inventario\Enums\ResultadoRecepcion::Rechazado))
    <p class="mb-3">Lo rechazado no entró al inventario: devuélvalo al proveedor. El acta queda como constancia.</p>
@endif
