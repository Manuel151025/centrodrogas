<div>
    <p class="mb-4 d-print-none"><a href="{{ route('panel.inventario.vencimientos') }}"><span aria-hidden="true">← </span>Vencimientos</a></p>

    <div class="cd-tarjeta mb-4">
        <dl class="row mb-0">
            <dt class="col-sm-4">Gestor de residuos</dt><dd class="col-sm-8">{{ $acta->gestor }}</dd>
            <dt class="col-sm-4">Certificado o remisión</dt><dd class="col-sm-8">{{ $acta->certificado_gestor }}</dd>
            <dt class="col-sm-4">Entregado el</dt><dd class="col-sm-8">{{ $acta->entregado_el->format('d/m/Y') }}</dd>
            <dt class="col-sm-4">Firmó</dt><dd class="col-sm-8">El regente, con registro sanitario n.º {{ $acta->registro_firmante }}</dd>
            <dt class="col-sm-4">Registrada el</dt><dd class="col-sm-8">{{ \Carbon\CarbonImmutable::instance($acta->created_at)->locale('es')->translatedFormat('d/m/Y g:i a') }}</dd>
            <dt class="col-sm-4">Total</dt><dd class="col-sm-8 mb-0">{{ $unidades }} unidades, {{ $total }} a costo</dd>
        </dl>
    </div>

    <div class="cd-tarjeta p-0 overflow-auto">
        <table class="table mb-0">
            <caption class="visually-hidden">Lotes dados de baja</caption>
            <thead>
                <tr>
                    <th scope="col" class="ps-3">Producto</th><th scope="col">Lote</th><th scope="col">Vence</th>
                    <th scope="col">Unidades</th><th scope="col">Costo unitario</th><th scope="col" class="pe-3">Valor</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($acta->items as $item)
                    <tr wire:key="item-{{ $item->id }}">
                        <td class="ps-3">{{ $item->producto_nombre }}</td>
                        <td>{{ $item->numero_lote }}</td>
                        <td>{{ $item->fecha_vencimiento->format('d/m/Y') }}</td>
                        <td style="font-variant-numeric: tabular-nums">{{ $item->cantidad }}</td>
                        <td style="font-variant-numeric: tabular-nums">{{ \App\Modules\Shared\Valores\Pesos::desde($item->costo_unitario)->paraLeer() }}</td>
                        <td class="pe-3" style="font-variant-numeric: tabular-nums">{{ $valor($item) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <p class="mt-4 text-secondary">El acta no se corrige ni se borra. Si algo quedó mal, se registra otra.</p>
</div>
