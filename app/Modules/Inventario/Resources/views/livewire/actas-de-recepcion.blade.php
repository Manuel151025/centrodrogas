<div>
    @if ($detalle !== null)
        <p class="mb-3"><button type="button" class="btn btn-outline-primary" wire:click="volver">← Todas las actas</button></p>
        <section class="cd-tarjeta" aria-labelledby="titulo-acta">
            @include('inventario::livewire.partes.acta', ['acta' => $detalle])
        </section>
    @else
        @if ($acta !== null)
            <div class="cd-aviso cd-aviso--atencion mb-4" role="status"><p>No encontramos esa acta en esta droguería.</p></div>
        @endif

        <div class="cd-tarjeta mb-4">
            <div class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label for="filtro-proveedor" class="form-label">Proveedor</label>
                    <select id="filtro-proveedor" class="form-select" wire:model.live="proveedor">
                        <option value="">Todos</option>
                        @foreach ($proveedores as $p)
                            <option value="{{ $p->id }}">{{ $p->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-6 col-md-3">
                    <label for="filtro-desde" class="form-label">Desde</label>
                    <input id="filtro-desde" type="date" class="form-control" wire:model.live="desde">
                </div>
                <div class="col-sm-6 col-md-3">
                    <label for="filtro-hasta" class="form-label">Hasta</label>
                    <input id="filtro-hasta" type="date" class="form-control" wire:model.live="hasta">
                </div>
            </div>
        </div>

        @if ($actas->isEmpty())
            <div class="cd-aviso cd-aviso--atencion" role="status"><p>No hay actas con esos filtros.</p></div>
        @else
            <div class="cd-tarjeta p-0 overflow-auto">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th scope="col" class="ps-3">Acta</th><th scope="col">Fecha</th><th scope="col">Proveedor</th>
                            <th scope="col">Factura</th><th scope="col">Lotes</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($actas as $fila)
                            <tr wire:key="acta-{{ $fila->id }}">
                                <td class="ps-3">
                                    <button type="button" class="btn btn-link fw-bold p-0" wire:click="ver({{ $fila->id }})">#{{ $fila->id }}</button>
                                </td>
                                <td>{{ $fila->recibida_at->format('d/m/Y') }}</td>
                                <td>{{ $fila->proveedor?->nombre }}</td>
                                <td>{{ $fila->numero_factura }}</td>
                                <td>
                                    {{ $fila->aceptados }} entraron
                                    @if ($fila->rechazados > 0) · <span class="cd-etiqueta cd-etiqueta--peligro">{{ $fila->rechazados }} rechazados</span> @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="form-text mt-2">Se muestran las {{ \App\Modules\Inventario\Consultas\ActasDeRecepcion::LIMITE }} más recientes con esos filtros.</p>
        @endif
    @endif
</div>
