@php
    // El id del error se suma a la descripción del campo solo cuando hay error.
    $describe = fn (string $clave, ?string $ayuda = null): string => trim(($ayuda ?? '').($errors->has($clave) ? ' '.str_replace('.', '-', $clave).'-error' : ''));
    $idError = fn (string $clave): string => str_replace('.', '-', $clave).'-error';
    $vacia = \App\Modules\Inventario\Livewire\RecibirMercancia::lineaVacia();
@endphp

<div>
    @if ($acta !== null)
        <section class="cd-tarjeta mb-4" aria-labelledby="titulo-acta" role="status">
            @include('inventario::livewire.partes.acta', ['acta' => $acta])
            <div class="d-flex flex-wrap gap-3">
                <button type="button" class="btn btn-primary btn-lg" wire:click="nuevaRecepcion">Registrar otra recepción</button>
                @can('inventario.ver')
                    <a href="{{ route('panel.inventario.actas') }}" class="btn btn-outline-primary btn-lg">Ver todas las actas</a>
                @endcan
            </div>
        </section>
    @else
        {{--
            El lector de código de barras termina cada lectura con un Enter. Con
            el cursor en cualquier campo de texto, ese Enter enviaría la
            recepción a medio llenar: aquí Enter nunca envía; se registra solo
            con el botón. Al elegir un producto, el foco pasa a su número de lote.
        --}}
        <form wire:submit="registrar" novalidate x-data
            x-on:keydown.enter="if ($event.target.tagName === 'INPUT') $event.preventDefault()"
            x-on:producto-elegido.window="setTimeout(() => document.getElementById('numeroLote-' + $event.detail.linea)?.focus(), 50)">
            @if ($errors->any())
                {{-- Arriba y con el foco: en un formulario largo, el error puede quedar fuera de la vista. --}}
                <div class="cd-aviso cd-aviso--peligro mb-4" role="alert" tabindex="-1" x-data x-init="$el.focus()" wire:key="resumen-{{ md5(json_encode($errors->getMessages())) }}">
                    <div>
                        <p class="cd-aviso__titulo">No se registró nada. Corrija esto:</p>
                        <ul class="mb-0">
                            @foreach ($errors->getMessages() as $clave => $mensajes)
                                <li>
                                    @if (preg_match('/^lineas\.(\d+)\./', $clave, $m)) <span class="fw-bold">Lote {{ $m[1] + 1 }}:</span> @endif
                                    {{ $mensajes[0] }}
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            <section class="cd-tarjeta mb-4" aria-labelledby="titulo-llegada">
                <h2 id="titulo-llegada" class="h4 mb-3">La llegada</h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="proveedorId" class="form-label">Proveedor</label>
                        <select id="proveedorId" wire:model="proveedorId" @class(['form-select', 'is-invalid' => $errors->has('proveedorId')])
                            aria-describedby="{{ $describe('proveedorId', 'proveedor-ayuda') }}" @error('proveedorId') aria-invalid="true" @enderror>
                            <option value="">Elija uno</option>
                            @foreach ($proveedores as $proveedor)
                                <option value="{{ $proveedor->id }}">{{ $proveedor->nombre }} · {{ $proveedor->nit }}</option>
                            @endforeach
                        </select>
                        <div id="proveedor-ayuda" class="form-text">Solo aparecen los que el regente autorizó.</div>
                        @error('proveedorId') <div id="{{ $idError('proveedorId') }}" class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="numeroFactura" class="form-label">Número de la factura</label>
                        <input id="numeroFactura" type="text" wire:model="numeroFactura" maxlength="50" autocomplete="off"
                            @class(['form-control', 'is-invalid' => $errors->has('numeroFactura') || $errors->has('facturaRepetida')])
                            @if ($describe('numeroFactura') !== '') aria-describedby="{{ $describe('numeroFactura') }}" aria-invalid="true" @endif>
                        @error('numeroFactura') <div id="{{ $idError('numeroFactura') }}" class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
                @error('facturaRepetida')
                    <div class="cd-aviso cd-aviso--atencion mt-3">
                        <div>
                            <p>{{ $message }}</p>
                            <div class="form-check mt-2">
                                <input id="otraEntrega" type="checkbox" class="form-check-input" wire:model="esOtraEntregaDeLaFactura">
                                <label for="otraEntrega" class="form-check-label fw-bold">Sí, es otra entrega de la misma factura</label>
                            </div>
                        </div>
                    </div>
                @enderror
            </section>

            @foreach ($lineas as $i => $linea)
                @php($linea = is_array($linea) ? $linea + $vacia : $vacia)
                @php($pre = "lineas.{$i}")
                <fieldset class="cd-tarjeta mb-3" wire:key="linea-{{ $i }}">
                    <legend class="h5 mb-3">Lote {{ $i + 1 }}</legend>

                    @if (empty($linea['productoId']))
                        <label for="buscar-{{ $i }}" class="form-label">Producto</label>
                        {{-- El lector de código de barras escribe el código y un Enter: Enter escanea, no envía el formulario. --}}
                        <input id="buscar-{{ $i }}" type="search" wire:model.live.debounce.400ms="lineas.{{ $i }}.buscar" autocomplete="off"
                            wire:keydown.enter.prevent="escanear({{ $i }})"
                            placeholder="Pase el lector por la caja, o escriba el nombre" @class(['form-control', 'is-invalid' => $errors->has("{$pre}.productoId")])
                            aria-describedby="{{ $describe("{$pre}.productoId", "buscar-{$i}-ayuda") }}" @error("{$pre}.productoId") aria-invalid="true" @enderror>
                        <div id="buscar-{{ $i }}-ayuda" class="form-text">Pase el lector por el código de barras, o escriba el nombre o el CUM y elija de la lista.</div>
                        @if ($resultados[$i] ?? [])
                            <ul class="list-unstyled mt-2 mb-0 d-grid gap-2">
                                @foreach ($resultados[$i] as $resultado)
                                    <li wire:key="resultado-{{ $i }}-{{ $resultado->id }}">
                                        <button type="button" class="btn btn-outline-primary w-100 text-start" wire:click="elegirProducto({{ $i }}, {{ $resultado->id }})">
                                            {{ $resultado->nombre }}
                                            @if ($resultado->requiereCadenaFrio) <span class="cd-etiqueta cd-etiqueta--frio ms-1">Cadena de frío</span> @endif
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        @elseif (mb_strlen(trim((string) $linea['buscar'])) >= 2)
                            <p class="form-text">No hay productos activos con «{{ $linea['buscar'] }}». Un medicamento se activa primero desde el maestro.</p>
                        @endif
                    @else
                        <button type="button" class="btn btn-outline-primary mb-2" wire:click="cambiarProducto({{ $i }})">Cambiar de producto</button>
                    @endif
                    @error("{$pre}.productoId") <div id="{{ $idError("{$pre}.productoId") }}" class="invalid-feedback d-block">{{ $message }}</div> @enderror

                    {{-- Siempre en la página: un lector de pantalla anuncia lo que cambia aquí (el producto reconocido, el código nuevo, una mala lectura). --}}
                    <div role="status" aria-live="polite" class="mt-2">
                        @if (! empty($linea['productoId']))
                            <p class="mb-2">
                                <span class="fw-bold">{{ $linea['nombre'] }}</span>
                                @if ($linea['frio']) <span class="cd-etiqueta cd-etiqueta--frio ms-1">Cadena de frío</span> @endif
                            </p>
                        @endif
                        @if ($linea['aviso'] !== '')
                            <p class="text-danger fw-bold mb-2">{{ $linea['aviso'] }}</p>
                        @endif
                        @if ($linea['codigo'] !== '')
                            <div class="cd-aviso cd-aviso--atencion mb-2">
                                <div>
                                    @if (empty($linea['productoId']))
                                        <p>El código <span class="fw-bold">{{ $linea['codigo'] }}</span> es nuevo. Busque el producto de esa caja por su nombre y elíjalo.</p>
                                    @else
                                        <p>Al registrar la recepción, el código <span class="fw-bold">{{ $linea['codigo'] }}</span> quedará asociado a <span class="fw-bold">{{ $linea['nombre'] }}</span>, y la próxima vez se reconocerá solo. Verifique que sea el de esa caja.</p>
                                    @endif
                                    <button type="button" class="btn btn-outline-primary mt-2" wire:click="descartarCodigo({{ $i }})">No asociar este código</button>
                                </div>
                            </div>
                        @endif
                    </div>
                    @error("{$pre}.codigoDeBarras") <div id="{{ $idError("{$pre}.codigoDeBarras") }}" class="invalid-feedback d-block">{{ $message }}</div> @enderror

                    <div class="row g-3 mt-1">
                        @foreach ([
                            ['numeroLote', 'Número de lote', null, null, 50],
                            ['vencimiento', 'Vence', 'Como viene en la caja: 30/06/2027, o 06/2027 si no trae el día.', null, 10],
                            ['cantidad', 'Unidades', null, 'numeric', 6],
                            ['costoUnitario', 'Costo por unidad', 'En pesos, sin puntos de miles.', 'decimal', 15],
                        ] as [$campo, $etiqueta, $ayuda, $teclado, $largo])
                            @php($clave = "{$pre}.{$campo}")
                            @php($idAyuda = $ayuda ? "{$campo}-{$i}-ayuda" : null)
                            <div class="col-sm-6 col-lg-3">
                                <label for="{{ $campo }}-{{ $i }}" class="form-label">{{ $etiqueta }}</label>
                                <input id="{{ $campo }}-{{ $i }}" type="text" wire:model="{{ $clave }}" maxlength="{{ $largo }}" autocomplete="off"
                                    @if ($teclado) inputmode="{{ $teclado }}" @endif
                                    @class(['form-control', 'is-invalid' => $errors->has($clave)])
                                    @if ($describe($clave, $idAyuda) !== '') aria-describedby="{{ $describe($clave, $idAyuda) }}" @endif
                                    @error($clave) aria-invalid="true" @enderror>
                                @if ($ayuda) <div id="{{ $idAyuda }}" class="form-text">{{ $ayuda }}</div> @endif
                                @error($clave) <div id="{{ $idError($clave) }}" class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        @endforeach
                    </div>

                    <div class="row g-3 mt-1">
                        @php($claveEmpaque = "{$pre}.empaqueBueno")
                        <fieldset class="col-sm-6" @if ($errors->has($claveEmpaque)) aria-describedby="{{ $idError($claveEmpaque) }}" @endif>
                            <legend class="form-label fs-6 mb-1">¿Cómo llegó el empaque?</legend>
                            <div class="d-flex gap-4">
                                @foreach (['bueno' => 'Bien', 'averiado' => 'Averiado'] as $valor => $texto)
                                    <div class="form-check">
                                        <input id="empaque-{{ $valor }}-{{ $i }}" name="empaque-{{ $i }}" type="radio" class="form-check-input" value="{{ $valor }}"
                                            wire:model="{{ $pre }}.empaque" @error($claveEmpaque) aria-invalid="true" @enderror>
                                        <label for="empaque-{{ $valor }}-{{ $i }}" class="form-check-label">{{ $texto }}</label>
                                    </div>
                                @endforeach
                            </div>
                            @error($claveEmpaque) <div id="{{ $idError($claveEmpaque) }}" class="invalid-feedback d-block">{{ $message }}</div> @enderror
                        </fieldset>
                        @php($clave = "{$pre}.temperatura")
                        @if ($linea['frio'] || $errors->has($clave))
                            <div class="col-sm-6">
                                <label for="temperatura-{{ $i }}" class="form-label">Temperatura de llegada (°C)</label>
                                <input id="temperatura-{{ $i }}" type="text" inputmode="decimal" wire:model="{{ $clave }}" maxlength="5" autocomplete="off" style="max-width: 10rem"
                                    aria-describedby="{{ $describe($clave, "temperatura-{$i}-ayuda") }}" @error($clave) aria-invalid="true" @enderror
                                    @class(['form-control', 'is-invalid' => $errors->has($clave)])>
                                <div id="temperatura-{{ $i }}-ayuda" class="form-text">Mídala al abrir la nevera de transporte. Debe estar entre 2 y 8 °C.</div>
                                @error($clave) <div id="{{ $idError($clave) }}" class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        @endif
                    </div>

                    @if (count($lineas) > 1)
                        <button type="button" class="btn btn-outline-danger mt-3" wire:click="quitarLinea({{ $i }})">Quitar este lote</button>
                    @endif
                </fieldset>
            @endforeach

            <button type="button" class="btn btn-outline-primary btn-lg mb-4" wire:click="agregarLinea">Agregar otro lote</button>

            <div class="cd-tarjeta mb-4">
                <label for="observaciones" class="form-label">Observaciones <span class="text-secondary fw-normal">(opcional)</span></label>
                <textarea id="observaciones" wire:model="observaciones" rows="2" maxlength="500" class="form-control" aria-describedby="observaciones-ayuda"></textarea>
                <div id="observaciones-ayuda" class="form-text">El acta no se puede borrar: no escriba datos personales de nadie.</div>
            </div>

            <p class="text-secondary">Lo que no pase la revisión (empaque averiado, temperatura fuera de rango, registro INVIMA no vigente o poca vida útil) queda en el acta como rechazado y no entra al inventario.</p>
            <button type="submit" class="btn btn-primary btn-lg" wire:loading.attr="disabled">Registrar la recepción</button>
        </form>
    @endif
</div>
