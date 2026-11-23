@php
    // El id del error se suma a la descripción del campo solo cuando hay error.
    $describe = fn (string $clave, ?string $ayuda = null): string => trim(($ayuda ?? '').($errors->has($clave) ? ' '.str_replace('.', '-', $clave).'-error' : ''));
    $idError = fn (string $clave): string => str_replace('.', '-', $clave).'-error';
    $vacia = \App\Modules\Inventario\Livewire\CargarInventarioInicial::lineaVacia();
@endphp

<div>
    <p class="text-secondary" style="max-width: 48rem">
        Lo que ya está en los estantes el día que arranca el sistema, lote por lote, en tantas actas como haga falta.
        Cuando termine de contar, el regente lo cierra: después, lo que llega entra por la <a href="{{ route('panel.inventario.recibir') }}">recepción</a>
        y las diferencias se corrigen con un ajuste.
    </p>

    @if ($cierre !== null)
        <div class="cd-aviso mb-4"><p>El inventario inicial se cerró el {{ $cierre->cerrado_at->locale('es')->translatedFormat('d/m/Y g:i a') }}, firmado por el regente (registro {{ $cierre->registro_firmante }}). Las actas quedan para consultarlas.</p></div>
    @endif

    @if ($acta !== null)
        <section class="cd-tarjeta mb-4" aria-labelledby="titulo-acta" role="status">
            @include('inventario::livewire.partes.acta-inventario-inicial', ['acta' => $acta])
            <button type="button" class="btn btn-primary btn-lg" wire:click="verActa(null)">{{ $puedeRegistrar ? 'Registrar otra acta' : 'Volver' }}</button>
        </section>
    @elseif ($puedeRegistrar)
        {{-- Como en la recepción: el Enter del lector de código de barras nunca envía el formulario. --}}
        <form wire:submit="registrar" novalidate x-data
            x-on:keydown.enter="if ($event.target.tagName === 'INPUT') $event.preventDefault()"
            x-on:producto-elegido.window="setTimeout(() => document.getElementById('numeroLote-' + $event.detail.linea)?.focus(), 50)">
            @if ($errors->any())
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

            @foreach ($lineas as $i => $linea)
                @php($linea = is_array($linea) ? $linea + $vacia : $vacia)
                @php($pre = "lineas.{$i}")
                <fieldset class="cd-tarjeta mb-3" wire:key="linea-{{ $i }}">
                    <legend class="h5 mb-3">Lote {{ $i + 1 }}</legend>

                    @if (empty($linea['productoId']))
                        <label for="buscar-{{ $i }}" class="form-label">Producto</label>
                        <input id="buscar-{{ $i }}" type="search" wire:model.live.debounce.400ms="lineas.{{ $i }}.buscar" autocomplete="off"
                            wire:keydown.enter.prevent="escanear({{ $i }})"
                            placeholder="Pase el lector por la caja, o escriba el nombre" @class(['form-control', 'is-invalid' => $errors->has("{$pre}.productoId")])
                            aria-describedby="{{ $describe("{$pre}.productoId", "buscar-{$i}-ayuda") }}" @error("{$pre}.productoId") aria-invalid="true" @enderror>
                        <div id="buscar-{{ $i }}-ayuda" class="form-text">Pase el lector por el código de barras, o escriba el nombre o el CUM y elija de la lista.</div>
                        @if ($resultados[$i] ?? [])
                            <ul class="list-unstyled mt-2 mb-0 d-grid gap-2">
                                @foreach ($resultados[$i] as $resultado)
                                    <li wire:key="resultado-{{ $i }}-{{ $resultado->id }}">
                                        <button type="button" class="btn btn-outline-primary w-100 text-start" wire:click="elegirProducto({{ $i }}, {{ $resultado->id }})">{{ $resultado->nombre }}</button>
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

                    <div role="status" aria-live="polite" class="mt-2">
                        @if (! empty($linea['productoId']))
                            <p class="mb-2 fw-bold">{{ $linea['nombre'] }}</p>
                        @endif
                        @if ($linea['aviso'] !== '')
                            <p class="text-danger fw-bold mb-2">{{ $linea['aviso'] }}</p>
                        @endif
                    </div>

                    <div class="row g-3 mt-1">
                        @foreach ([
                            ['numeroLote', 'Número de lote', null, null, 50],
                            ['vencimiento', 'Vence', 'Como viene en la caja: 30/06/2027, o 06/2027 si no trae el día.', null, 10],
                            ['cantidad', 'Unidades en el estante', null, 'numeric', 6],
                            ['costoUnitario', 'Costo por unidad (si lo sabe)', 'En pesos, sin puntos de miles. Si no lo sabe, déjelo vacío.', 'decimal', 15],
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

            <p class="text-secondary">Lo vencido o sin vida útil para venderse queda en el acta como no apto: no se vende y queda para la baja. Lo de registro INVIMA no vigente no entra al inventario.</p>
            <button type="submit" class="btn btn-primary btn-lg" wire:loading.attr="disabled" wire:target="registrar">Firmar el acta y registrar</button>
        </form>
    @elseif ($cierre === null)
        <p class="cd-aviso mb-4">El inventario inicial lo registra y lo firma el regente, con su registro sanitario vigente.</p>
    @endif

    @if ($puedeRegistrar && $acta === null && $recientes->isNotEmpty())
        <section class="cd-tarjeta mt-4" aria-labelledby="titulo-cierre">
            <h2 id="titulo-cierre" class="h5">¿Terminó de contar todos los estantes?</h2>
            <p>Cierre el inventario inicial antes de abrir la tienda. Es para siempre: después, lo que llegue entra por la recepción, con su proveedor y su factura, y las diferencias se corrigen con un ajuste.</p>
            <button type="button" class="btn btn-outline-danger btn-lg" wire:click="cerrar" wire:loading.attr="disabled" wire:target="cerrar"
                wire:confirm="¿Cerrar el inventario inicial? Ya no se podrán registrar más actas de inventario inicial.">Cerrar el inventario inicial</button>
            @error('cierre') <div class="text-danger mt-2" role="alert">{{ $message }}</div> @enderror
        </section>
    @endif

    @if ($recientes->isNotEmpty())
        <section class="mt-4" aria-labelledby="titulo-actas">
            <h2 id="titulo-actas" class="h5">Actas de inventario inicial</h2>
            <ul class="list-unstyled mb-0">
                @foreach ($recientes as $reciente)
                    <li class="py-2 border-bottom" wire:key="acta-{{ $reciente->id }}">
                        <a href="{{ route('panel.inventario.inicial', ['acta' => $reciente->id]) }}" class="fw-bold">Acta #{{ $reciente->id }}</a>
                        <span class="text-secondary">· {{ $reciente->registrado_at->locale('es')->translatedFormat('d/m/Y g:i a') }} · {{ $reciente->items_count }} {{ $reciente->items_count === 1 ? 'lote' : 'lotes' }}@if ($reciente->no_aptos_count > 0), {{ $reciente->no_aptos_count }} no {{ $reciente->no_aptos_count === 1 ? 'apto' : 'aptos' }}@endif</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
