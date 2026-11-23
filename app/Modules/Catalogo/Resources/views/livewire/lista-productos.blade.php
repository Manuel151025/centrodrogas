<div>
    <div role="status" aria-live="polite">
        @if (session('aviso'))
            <div class="cd-aviso cd-aviso--exito mb-4"><p>{{ session('aviso') }}</p></div>
        @endif
    </div>
    <div class="d-flex flex-wrap align-items-end gap-3 mb-4">
        <div style="max-width: 28rem" class="flex-grow-1">
            <label for="buscar" class="form-label">Buscar por nombre o CUM</label>
            <input id="buscar" type="search" class="form-control" wire:model.live.debounce.400ms="buscar" autocomplete="off">
            <div class="form-check mt-2">
                <input id="sobreElMaximo" type="checkbox" class="form-check-input" wire:model.live="sobreElMaximo">
                <label for="sobreElMaximo" class="form-check-label">Solo los que superan el precio máximo regulado</label>
            </div>
        </div>
        @if (auth()->user()->can('productos.crear') && auth()->user()->can('precios.editar'))
            <a href="{{ route('panel.productos.activar') }}" class="btn btn-outline-primary btn-lg">Activar medicamento</a>
            <a href="{{ route('panel.productos.nuevo') }}" class="btn btn-outline-primary btn-lg">Nuevo producto</a>
            <a href="{{ route('panel.productos.importar') }}" class="btn btn-outline-primary btn-lg">Importar lista</a>
        @endif
    </div>

    {{-- Siempre presente: al buscar, un lector de pantalla dice cuántos hay. --}}
    <p class="visually-hidden" role="status" aria-live="polite">{{ $productos->count() === 1 ? '1 producto' : $productos->count().' productos' }}</p>

    @if ($productos->isEmpty())
        <div class="cd-aviso cd-aviso--atencion"><p>{{ trim($buscar) === '' ? 'Todavía no hay productos.' : "No hay productos con «{$buscar}»." }}</p></div>
    @else
        <div class="cd-tarjeta p-0 overflow-auto">
            <table class="table table-hover mb-0">
                <thead>
                    <tr><th scope="col" class="ps-3">Producto</th><th scope="col">Precio</th><th scope="col">Tienda</th></tr>
                </thead>
                <tbody>
                    @foreach ($productos as $producto)
                        <tr wire:key="producto-{{ $producto->id }}">
                            <td class="ps-3">
                                <a href="{{ route('panel.productos.ficha', $producto->id) }}" class="fw-bold">{{ $producto->maestro?->nombre_comercial ?? $producto->nombre }}</a>
                                @if ($producto->maestro)
                                    <div>{{ \Illuminate\Support\Str::limit($producto->maestro->principio_activo, 60) }} · CUM {{ $producto->maestro->cum }}</div>
                                @elseif ($producto->marca)
                                    <div>{{ $producto->marca }}</div>
                                @endif
                            </td>
                            <td style="font-variant-numeric: tabular-nums">{{ \App\Modules\Shared\Valores\Pesos::desde((string) $producto->precio)->paraLeer() }}</td>
                            <td>
                                @if ($producto->publicado)
                                    <span class="cd-etiqueta cd-etiqueta--formula">Publicado</span>
                                @else
                                    <span class="text-secondary">Sin publicar</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($productos->count() >= \App\Modules\Catalogo\Consultas\ProductosDelPanel::LIMITE)
            <p class="form-text mt-2">Se muestran los primeros {{ \App\Modules\Catalogo\Consultas\ProductosDelPanel::LIMITE }}. Para ver otro, búsquelo por su nombre o su CUM.</p>
        @endif
    @endif
</div>
