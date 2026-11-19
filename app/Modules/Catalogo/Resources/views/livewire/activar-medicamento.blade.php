<div>
    <p class="text-secondary" style="max-width: 48rem">
        Busca el medicamento en el maestro del INVIMA por su nombre comercial, su principio activo o su CUM, y escribe el
        precio de venta. Los demás datos (nombre, concentración, presentación, laboratorio) salen del INVIMA.
    </p>

    @if ($activado !== null)
        <div class="cd-aviso cd-aviso--exito mb-4" role="status"><p>{{ $activado }}</p></div>
    @endif

    <div class="mb-4" style="max-width: 36rem">
        <label for="buscar" class="form-label">Buscar en el maestro</label>
        <input id="buscar" type="search" class="form-control" wire:model.live.debounce.400ms="buscar"
            placeholder="Por ejemplo, losartan 50 genfar" autocomplete="off">
    </div>

    @if (trim($buscar) !== '')
        @if ($resultados->isEmpty())
            <div class="cd-aviso cd-aviso--atencion mb-4" role="status">
                <p>No encontramos medicamentos con «{{ $buscar }}». Prueba con menos palabras, con el principio activo o con el CUM.</p>
            </div>
        @else
            <div class="cd-tarjeta p-0 overflow-auto mb-4">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th scope="col" class="ps-3">Medicamento</th>
                            <th scope="col">Principio activo y concentración</th>
                            <th scope="col">Forma</th>
                            <th scope="col">Laboratorio</th>
                            <th scope="col"><span class="visually-hidden">Acción</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($resultados as $resultado)
                            <tr wire:key="resultado-{{ $resultado->id }}" @class(['table-active' => $resultado->id === $elegido])>
                                <td class="ps-3">
                                    <span class="fw-bold">{{ $resultado->nombre_comercial }}</span>
                                    @if ($resultado->esLocal())
                                        <div class="small"><span class="fw-bold">Referencia local</span> de esta droguería
                                            @if ($resultado->cum_invima) · CUM {{ $resultado->cum_invima }} @endif
                                        </div>
                                    @else
                                        <div class="text-secondary small">CUM {{ $resultado->cum }}</div>
                                    @endif
                                </td>
                                <td>
                                    <span class="fw-bold">{{ \Illuminate\Support\Str::limit($resultado->principio_activo, 60) }}</span>
                                    <div>{{ $resultado->concentracion }}</div>
                                </td>
                                <td>{{ $resultado->forma_farmaceutica }}</td>
                                <td>{{ $resultado->laboratorio }}</td>
                                <td class="pe-3 text-end">
                                    @if ($resultado->esLocal() && $resultado->fusion_propuesta_con !== null)
                                        <span class="small">El INVIMA ya la trae: el regente la fusiona en «Referencias locales».</span>
                                    @elseif (isset($activos[$resultado->id]))
                                        <a href="{{ route('panel.productos.ficha', $activos[$resultado->id]) }}" class="btn btn-outline-primary">Ya activo: ver<span class="visually-hidden"> {{ $resultado->nombre_comercial }}</span></a>
                                    @else
                                        <button type="button" class="btn btn-outline-primary" wire:click="elegir({{ $resultado->id }})">
                                            Elegir<span class="visually-hidden"> {{ $resultado->nombre_comercial }}</span>
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif

    @if ($maestro !== null)
        <form wire:submit="activar" class="cd-tarjeta" style="max-width: 36rem" novalidate>
            <h2 class="h3 mb-1">{{ $maestro->nombre_comercial }}</h2>
            <p class="mb-3"><span class="fw-bold">{{ $maestro->principio_activo }}</span> · {{ $maestro->concentracion }} · {{ $maestro->forma_farmaceutica }}</p>

            @if ($maestro->porClasificar())
                <div class="cd-aviso cd-aviso--atencion mb-3">
                    <p><strong>Por clasificar.</strong> Lo puedes activar y recibir, pero no se publica ni se vende en la tienda en línea hasta que el regente lo clasifique.</p>
                </div>
            @endif

            @error('maestro')
                <div class="cd-aviso cd-aviso--atencion mb-3" role="alert"><p>{{ $message }}</p></div>
            @enderror

            <label for="precio" class="form-label">Precio de venta</label>
            <input id="precio" type="text" inputmode="decimal" wire:model="precio" aria-describedby="precio-ayuda" autocomplete="off"
                @class(['form-control', 'is-invalid' => $errors->has('precio')]) style="max-width: 14rem">
            <div id="precio-ayuda" class="form-text">
                En pesos, por la presentación completa (por ejemplo, 9800 o 9800,50).
                @if ($maestro->precio_maximo_regulado !== null)
                    Precio máximo regulado: {{ \App\Modules\Shared\Valores\Pesos::desde((string) $maestro->precio_maximo_regulado)->paraLeer() }}.
                @endif
            </div>
            @error('precio') <div class="invalid-feedback">{{ $message }}</div> @enderror

            <button type="submit" class="btn btn-primary btn-lg mt-4" wire:loading.attr="disabled">Activar con este precio</button>
        </form>
    @endif
</div>
