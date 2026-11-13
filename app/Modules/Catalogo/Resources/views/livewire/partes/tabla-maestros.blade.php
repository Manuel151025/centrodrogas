{{-- Tabla de medicamentos del maestro en la cola del regente. Recibe $maestros (iterable) y $vacio (texto). --}}
<div class="cd-tarjeta p-0 overflow-auto">
    <table class="table table-hover mb-0">
        <thead>
            <tr>
                <th scope="col" class="ps-3">Medicamento</th>
                <th scope="col">Principio activo</th>
                <th scope="col">Forma</th>
                <th scope="col">Laboratorio</th>
                <th scope="col">Estado</th>
                <th scope="col"><span class="visually-hidden">Acción</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($maestros as $maestro)
                <tr wire:key="maestro-{{ $maestro->id }}">
                    <td class="ps-3">
                        <span class="fw-bold">{{ $maestro->nombre_comercial }}</span>
                        <div class="text-secondary small">CUM {{ $maestro->cum }}</div>
                    </td>
                    <td>{{ \Illuminate\Support\Str::limit($maestro->principio_activo, 60) }}</td>
                    <td>{{ $maestro->forma_farmaceutica }}</td>
                    <td>{{ $maestro->laboratorio }}</td>
                    <td>
                        @if ($maestro->porClasificar())
                            <span class="cd-etiqueta cd-etiqueta--atencion">Por clasificar</span>
                            @if ($maestro->condicion_venta === \App\Modules\Shared\Enums\CondicionVenta::ControlEspecial)
                                <span class="cd-etiqueta cd-etiqueta--peligro mt-1">Era control especial</span>
                            @endif
                        @elseif ($maestro->condicion_venta === \App\Modules\Shared\Enums\CondicionVenta::ControlEspecial)
                            <span class="cd-etiqueta cd-etiqueta--peligro">Control especial</span>
                        @else
                            <span class="cd-etiqueta cd-etiqueta--formula">{{ $maestro->condicion_venta->etiqueta() }}</span>
                        @endif
                    </td>
                    <td class="pe-3 text-end">
                        <a href="{{ route('panel.maestro.clasificar', $maestro) }}" class="btn btn-outline-primary">
                            {{ $maestro->porClasificar() ? 'Clasificar' : 'Revisar' }}<span class="visually-hidden"> {{ $maestro->nombre_comercial }}</span>
                        </a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="ps-3 py-4">{{ $vacio }}</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
