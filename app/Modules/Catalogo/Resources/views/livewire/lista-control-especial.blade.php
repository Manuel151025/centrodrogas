<div>
    <p><a href="{{ route('panel.maestro.cola') }}">← Volver a la lista</a></p>

    <p class="text-secondary" style="max-width: 48rem">
        El archivo del INVIMA no dice qué medicamentos son de control especial. Escribe aquí los principios activos del listado
        oficial (Fondo Nacional de Estupefacientes, Resolución 1478 de 2006): al clasificar un medicamento que contenga
        alguno, el sistema te lo advertirá. La advertencia no decide por ti. Si el INVIMA usa otro nombre para la misma
        sustancia (por ejemplo, petidina y meperidina), agrega los dos.
    </p>

    <form wire:submit="agregar" class="d-flex flex-wrap align-items-end gap-2 mb-4" novalidate>
        <div style="min-width: 18rem">
            <label for="nuevo" class="form-label">Principio activo</label>
            <input id="nuevo" type="text" wire:model="nuevo" autocomplete="off" placeholder="Por ejemplo, MORFINA"
                @class(['form-control', 'is-invalid' => $errors->has('nuevo')])>
            @error('nuevo') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <button type="submit" class="btn btn-primary">Agregar a la lista</button>
    </form>

    @if ($principios === [])
        <div class="cd-aviso cd-aviso--atencion">
            <p>La lista está vacía: todavía no hay advertencias. Igual, nada se vende en la tienda en línea mientras esté por clasificar.</p>
        </div>
    @else
        <ul class="list-unstyled cd-tarjeta p-0 mb-0" style="max-width: 44rem">
            @foreach ($principios as $principio)
                <li wire:key="principio-{{ $principio['id'] }}" class="d-flex flex-wrap align-items-center gap-2 px-3 py-2 border-bottom">
                    <span class="fw-bold me-auto">{{ $principio['nombre'] }}</span>
                    @if ($principio['por_revisar'] > 0)
                        <a href="{{ route('panel.maestro.cola', ['q' => $principio['nombre'], 'todos' => 1]) }}" class="cd-etiqueta cd-etiqueta--peligro text-decoration-none">
                            {{ $principio['por_revisar'] }} ya {{ $principio['por_revisar'] === 1 ? 'clasificado' : 'clasificados' }} sin control especial: revisar
                        </a>
                    @endif
                    <button type="button" class="btn btn-outline-primary" wire:click="quitar({{ $principio['id'] }})"
                        wire:confirm="¿Quitar este principio de la lista de control especial?">
                        Quitar<span class="visually-hidden"> {{ $principio['nombre'] }}</span>
                    </button>
                </li>
            @endforeach
        </ul>
    @endif
</div>
