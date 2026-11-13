<div>
    <p class="text-secondary" style="max-width: 52rem">
        Lo que llega del INVIMA no dice si se vende con fórmula, si es de control especial ni si necesita nevera.
        Hasta que lo clasifiques, <strong>no se publica ni se vende en la tienda en línea</strong>.
    </p>

    <div class="d-flex flex-wrap align-items-end gap-3 mb-4">
        <div class="flex-grow-1" style="max-width: 32rem">
            <label for="buscar" class="form-label">Buscar</label>
            <input id="buscar" type="search" class="form-control" wire:model.live.debounce.400ms="buscar"
                placeholder="Nombre comercial, principio activo o CUM" autocomplete="off">
        </div>
        <div class="form-check mb-2">
            <input id="todos" type="checkbox" class="form-check-input" wire:model.live="incluirClasificados">
            <label for="todos" class="form-check-label">Mostrar también los ya clasificados</label>
        </div>
        <a href="{{ route('panel.maestro.control-especial') }}" class="btn btn-outline-primary ms-auto">Lista de control especial</a>
    </div>

    @if ($activados->isNotEmpty())
        <section class="mb-4" aria-labelledby="activados">
            <h2 id="activados" class="h3">Activos en la droguería</h2>
            <p class="text-secondary">Ya están en el inventario: son lo primero que conviene clasificar.</p>
            @include('catalogo::livewire.partes.tabla-maestros', ['maestros' => $activados, 'vacio' => ''])
        </section>
    @endif

    <section aria-labelledby="resto">
        <h2 id="resto" class="h3">{{ $activados->isNotEmpty() ? 'El resto del maestro' : 'Maestro del INVIMA' }}</h2>
        <p class="text-secondary" aria-live="polite">
            {{ number_format($maestros->total(), 0, ',', '.') }} {{ $maestros->total() === 1 ? 'medicamento' : 'medicamentos' }}
        </p>

        @include('catalogo::livewire.partes.tabla-maestros', [
            'maestros' => $maestros,
            'vacio' => $buscar !== ''
                ? 'No hay medicamentos '.($incluirClasificados ? '' : 'por clasificar ').'que coincidan con «'.$buscar.'».'
                : 'No hay medicamentos por clasificar. Cuando importes el maestro del INVIMA, aparecerán aquí.',
        ])

        <div class="mt-3">
            {{ $maestros->links() }}
        </div>
    </section>
</div>
