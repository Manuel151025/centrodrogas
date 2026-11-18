@php
    $describe = fn (string $campo, ?string $ayuda = null): string => trim(($ayuda ?? '').($errors->has($campo) ? " {$campo}-error" : ''));
    $pesos = fn (?string $valor): string => $valor === null ? 'sin' : \App\Modules\Shared\Valores\Pesos::desde($valor)->paraLeer();
@endphp

<div>
    <p class="mb-4"><a href="{{ route('panel.productos.lista') }}"><span aria-hidden="true">← </span>Productos</a></p>

    <div role="status" aria-live="polite">
        @if ($aviso !== null)
            <div class="cd-aviso cd-aviso--exito mb-4"><p>{{ $aviso }}</p></div>
        @endif
    </div>
    @error('version') <div class="cd-aviso cd-aviso--atencion mb-4" role="alert"><p>{{ $message }}</p></div> @enderror

    <div class="row g-4">
        <div class="col-lg-6">
            <section class="cd-tarjeta mb-4" aria-labelledby="titulo-producto">
                <h2 id="titulo-producto" class="h4 mb-3">El producto</h2>
                @if ($producto->maestro)
                    {{-- El texto de un medicamento sale del maestro del INVIMA y no se edita aquí (R04). --}}
                    <dl class="mb-0">
                        <dt>Nombre</dt><dd>{{ $producto->maestro->nombre_comercial }}</dd>
                        <dt>Principio activo y concentración</dt><dd>{{ $producto->maestro->principio_activo }} · {{ $producto->maestro->concentracion }}</dd>
                        <dt>Forma</dt><dd>{{ $producto->maestro->forma_farmaceutica }}</dd>
                        <dt>CUM</dt><dd>{{ $producto->maestro->cum }}</dd>
                        <dt>Condición de venta</dt><dd>{{ $producto->maestro->porClasificar() ? 'Por clasificar' : $producto->maestro->condicion_venta->etiqueta() }}</dd>
                    </dl>
                    <p class="mt-2 mb-0">Estos datos vienen del INVIMA: no se cambian aquí.</p>
                    @if ($producto->maestro->porClasificar())
                        <div class="cd-aviso cd-aviso--atencion mt-3"><p>Está por clasificar: el regente todavía no dice cómo se vende. No se vende ni se publica hasta entonces.</p></div>
                    @elseif ($producto->maestro->precio_maximo_regulado === null)
                        <div class="cd-aviso cd-aviso--atencion mt-3"><p>Este medicamento todavía no tiene precio máximo regulado registrado: revise el precio cuando el regente lo registre.</p></div>
                    @endif
                @else
                    <dl class="mb-0">
                        <dt>Nombre</dt><dd>{{ $producto->nombre }}</dd>
                        @if ($producto->marca) <dt>Marca</dt><dd>{{ $producto->marca }}</dd> @endif
                        @if ($producto->presentacion) <dt>Presentación</dt><dd>{{ $producto->presentacion }}</dd> @endif
                        <dt>Categoría</dt><dd>{{ $producto->categoria?->nombre }}</dd>
                    </dl>
                @endif
                <p class="mt-3 mb-0">
                    @if ($producto->publicado)
                        <span class="cd-etiqueta cd-etiqueta--formula">Publicado en la tienda</span>
                    @else
                        <span class="text-secondary fw-bold">Sin publicar</span>
                    @endif
                </p>
            </section>
        </div>

        <div class="col-lg-6">
            <section class="cd-tarjeta mb-4" aria-labelledby="titulo-precio">
                <h2 id="titulo-precio" class="h4 mb-3">Precio</h2>
                @if ($puedeCambiarPrecio)
                    <form wire:submit="guardar" novalidate>
                        <div class="mb-3">
                            <label for="precio" class="form-label">Precio de venta</label>
                            <input id="precio" type="text" inputmode="decimal" wire:model="precio" autocomplete="off" style="max-width: 14rem"
                                aria-describedby="{{ $describe('precio', 'precio-ayuda') }}" @error('precio') aria-invalid="true" @enderror
                                @class(['form-control', 'is-invalid' => $errors->has('precio')])>
                            <div id="precio-ayuda" class="mt-1">
                                En pesos, sin puntos de miles.
                                @if ($producto->maestro?->precio_maximo_regulado !== null)
                                    Precio máximo regulado: {{ $pesos((string) $producto->maestro->precio_maximo_regulado) }}.
                                @endif
                            </div>
                            @error('precio') <div id="precio-error" class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        @unless ($producto->maestro)
                            <div class="mb-3">
                                <label for="precioAnterior" class="form-label">Precio anterior <span class="text-secondary fw-normal">(opcional)</span></label>
                                <input id="precioAnterior" type="text" inputmode="decimal" wire:model="precioAnterior" autocomplete="off" style="max-width: 14rem"
                                    aria-describedby="{{ $describe('precioAnterior', 'anterior-ayuda') }}" @error('precioAnterior') aria-invalid="true" @enderror
                                    @class(['form-control', 'is-invalid' => $errors->has('precioAnterior')])>
                                <div id="anterior-ayuda" class="form-text">Para una promoción: se muestra tachado en la tienda. Tiene que ser mayor que el precio de venta.</div>
                                @error('precioAnterior') <div id="precioAnterior-error" class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        @else
                            @error('precioAnterior') <div class="cd-aviso cd-aviso--atencion mb-3" role="alert"><p>{{ $message }}</p></div> @enderror
                        @endunless
                        <button type="submit" class="btn btn-primary btn-lg" wire:loading.attr="disabled">Guardar el precio</button>
                    </form>
                @else
                    <p class="fs-4 fw-bold mb-1">{{ $pesos((string) $producto->precio) }}</p>
                    <p class="text-secondary mb-0">El precio lo cambia el administrador.</p>
                @endif
            </section>

            <section class="cd-tarjeta" aria-labelledby="titulo-historial">
                <h2 id="titulo-historial" class="h4 mb-3">Histórico de precios</h2>
                @if ($historial === [])
                    <p class="text-secondary mb-0">Todavía no hay cambios registrados.</p>
                @else
                    <ul class="list-unstyled mb-0 d-grid gap-2">
                        @foreach ($historial as $h)
                            <li>
                                <span class="fw-bold">{{ \Carbon\CarbonImmutable::instance($h['cuando'])->locale('es')->translatedFormat('d/m/Y g:i a') }}</span> · {{ $h['quien'] }}<br>
                                @if ($h['accion'] === 'producto.precio_cambiado')
                                    De {{ $pesos($h['antes']['precio'] ?? null) }} a {{ $pesos($h['despues']['precio'] ?? null) }}
                                    @if (($h['antes']['precio_anterior'] ?? null) !== ($h['despues']['precio_anterior'] ?? null))
                                        · precio anterior: {{ $pesos($h['despues']['precio_anterior'] ?? null) }}
                                    @endif
                                @else
                                    {{ ['producto.activado' => 'Activado', 'producto.reactivado' => 'Reactivado', 'producto.creado' => 'Creado'][$h['accion']] ?? $h['accion'] }}
                                    a {{ $pesos($h['despues']['precio'] ?? null) }}
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
</div>
