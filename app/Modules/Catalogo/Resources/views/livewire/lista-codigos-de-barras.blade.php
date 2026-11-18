{{-- El foco: a «No» al pedir confirmar; de vuelta al buscador al terminar, para que no se pierda. --}}
<div x-data x-on:codigo-resuelto.window="setTimeout(() => document.getElementById('buscar')?.focus(), 50)">
    <p class="text-secondary" style="max-width: 48rem">
        Los códigos se asocian al recibir mercancía, la primera vez que llega una caja. Si uno quedó con el producto equivocado,
        quítelo aquí: la próxima vez que se escanee, el sistema preguntará de nuevo.
    </p>

    <div role="status" aria-live="polite">
        @if ($aviso !== null)
            <div class="cd-aviso cd-aviso--exito mb-4"><p>{{ $aviso }}</p></div>
        @endif
    </div>

    <div class="mb-4" style="max-width: 28rem">
        <label for="buscar" class="form-label">Buscar por código o por producto</label>
        <input id="buscar" type="search" class="form-control" wire:model.live.debounce.400ms="buscar" autocomplete="off">
    </div>

    @if ($codigos->isEmpty())
        <div class="cd-aviso cd-aviso--atencion" role="status"><p>{{ trim($buscar) === '' ? 'Todavía no hay códigos asociados.' : "No hay códigos con «{$buscar}»." }}</p></div>
    @else
        <div class="cd-tarjeta p-0 overflow-auto">
            <table class="table mb-0">
                <thead>
                    <tr><th scope="col" class="ps-3">Código</th><th scope="col">Producto</th><th scope="col">Asociado por</th><th scope="col"><span class="visually-hidden">Acción</span></th></tr>
                </thead>
                <tbody>
                    @foreach ($codigos as $c)
                        <tr wire:key="codigo-{{ $c['id'] }}">
                            <td class="ps-3" style="font-variant-numeric: tabular-nums">{{ $c['codigo'] }}</td>
                            <td>
                                {{ $c['nombre'] }}
                                @if ($c['medicamento']) <span class="cd-etiqueta cd-etiqueta--formula ms-1">Medicamento</span> @endif
                            </td>
                            <td>{{ $c['asociado_por'] }} · {{ $c['asociado_el'] }}</td>
                            <td class="pe-3 text-end">
                                @if ($confirmar === $c['id'])
                                    <div class="d-flex flex-wrap gap-2 justify-content-end" role="group" aria-label="Confirmar: quitar el código {{ $c['codigo'] }} de {{ $c['nombre'] }}" wire:key="confirmar-{{ $c['id'] }}">
                                        <span class="align-self-center">¿Quitar el código {{ $c['codigo'] }} de «{{ $c['nombre'] }}»?</span>
                                        <button type="button" class="btn btn-outline-primary" wire:click="cancelar" x-init="$el.focus()">No</button>
                                        <button type="button" class="btn btn-danger" wire:click="quitar">Sí, quitarlo</button>
                                    </div>
                                @else
                                    <button type="button" class="btn btn-outline-danger" wire:click="pedirConfirmacion({{ $c['id'] }})">
                                        Quitar<span class="visually-hidden"> el código {{ $c['codigo'] }}</span>
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($codigos->count() >= \App\Modules\Catalogo\Consultas\CodigosDelPanel::LIMITE)
            <p class="form-text mt-2">Se muestran los {{ \App\Modules\Catalogo\Consultas\CodigosDelPanel::LIMITE }} más recientes. Para ver otro, búsquelo por su código o por el producto.</p>
        @endif
    @endif
</div>
