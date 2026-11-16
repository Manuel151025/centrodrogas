<div>
    <div class="d-flex flex-wrap align-items-end gap-3 mb-4">
        <div style="max-width: 28rem" class="flex-grow-1">
            <label for="buscar" class="form-label">Buscar por nombre o NIT</label>
            <input id="buscar" type="search" class="form-control" wire:model.live.debounce.400ms="buscar" autocomplete="off">
        </div>
        @if ($puedeCrear)
            <a href="{{ route('panel.proveedores.nuevo') }}" class="btn btn-primary btn-lg">Nuevo proveedor</a>
        @endif
    </div>

    @if ($proveedores->isEmpty())
        <div class="cd-aviso cd-aviso--atencion" role="status">
            <p>{{ trim($buscar) === '' ? 'Todavía no hay proveedores.' : "No hay proveedores con «{$buscar}»." }}</p>
        </div>
    @else
        <div class="cd-tarjeta p-0 overflow-auto">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th scope="col" class="ps-3">Proveedor</th>
                        <th scope="col">NIT</th>
                        <th scope="col">Autorización</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($proveedores as $proveedor)
                        <tr wire:key="proveedor-{{ $proveedor->id }}">
                            <td class="ps-3">
                                <a href="{{ route('panel.proveedores.ficha', $proveedor->id) }}" class="fw-bold">{{ $proveedor->nombre }}</a>
                                @unless ($proveedor->activo) <span class="cd-etiqueta cd-etiqueta--peligro ms-2">Inactivo</span> @endunless
                            </td>
                            <td>{{ $proveedor->nit }}</td>
                            <td>@include('inventario::livewire.partes.estado-autorizacion', ['proveedor' => $proveedor, 'hoy' => $hoy])</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
