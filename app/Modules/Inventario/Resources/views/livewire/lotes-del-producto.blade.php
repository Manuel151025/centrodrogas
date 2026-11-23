@php
    $describe = fn (string $campo, ?string $ayuda = null): string => trim(($ayuda ?? '').($errors->has($campo) ? " {$campo}-error" : ''));
    $fecha = fn ($f) => \Carbon\CarbonImmutable::instance($f)->locale('es')->translatedFormat('d/m/Y g:i a');
@endphp

<div>
    <p class="mb-4"><a href="{{ route('panel.productos.ficha', $productoId) }}"><span aria-hidden="true">← </span>Ficha del producto</a></p>

    <div role="status" aria-live="polite">
        @if ($aviso !== null)
            <div class="cd-aviso cd-aviso--exito mb-4"><p>{{ $aviso }}</p></div>
        @endif
    </div>

    <section class="mb-4" aria-labelledby="titulo-minimo">
        <h2 id="titulo-minimo" class="h4 mb-3">Existencias y stock mínimo</h2>
        <div class="cd-tarjeta">
            <p class="mb-2">Unidades vendibles hoy: <span class="fw-bold" style="font-variant-numeric: tabular-nums">{{ $vendibles }}</span>.
                @if ($minimoGuardado === null)
                    Sin mínimo: no alerta.
                @else
                    Mínimo: <span class="fw-bold">{{ $minimoGuardado }}</span>.
                    @if ($vendibles <= $minimoGuardado) <span class="fw-bold">Está en el mínimo o por debajo: hay que pedir.</span> @endif
                @endif
            </p>
            <div role="status" aria-live="polite">
                @if ($avisoMinimo !== null) <div class="cd-aviso cd-aviso--exito mb-2"><p>{{ $avisoMinimo }}</p></div> @endif
            </div>
            @if ($puedeFijarMinimo)
                <form wire:submit="guardarMinimo" class="row g-2 align-items-end" novalidate aria-label="Stock mínimo">
                    <div class="col-sm-4">
                        <label for="minimo" class="form-label">Stock mínimo (unidades)</label>
                        <input id="minimo" type="text" inputmode="numeric" wire:model="minimo" maxlength="9" autocomplete="off"
                            aria-describedby="{{ $describe('minimo', 'minimo-ayuda') }}" @error('minimo') aria-invalid="true" @enderror
                            @class(['form-control', 'is-invalid' => $errors->has('minimo')])>
                        @error('minimo') <div id="minimo-error" class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-sm-auto">
                        <button type="submit" class="btn btn-outline-primary btn-lg" wire:loading.attr="disabled">Guardar el mínimo</button>
                    </div>
                    <div id="minimo-ayuda" class="col-12">Cuando las unidades vendibles lleguen a este número, el producto aparece en «Bajo el mínimo». Déjelo vacío para quitarlo.</div>
                </form>
            @endif
        </div>
    </section>

    <section class="mb-4" aria-labelledby="titulo-lotes">
        <h2 id="titulo-lotes" class="h4 mb-3">Lotes</h2>
        @if ($lotes->isEmpty())
            <div class="cd-aviso cd-aviso--atencion"><p>Este producto todavía no tiene lotes: entran al registrar una recepción o el inventario inicial.</p></div>
        @else
            <div class="cd-tarjeta p-0 overflow-auto">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th scope="col" class="ps-3">Lote</th><th scope="col">Vence</th><th scope="col">Unidades</th>
                            <th scope="col">Estado</th><th scope="col">Proveedor</th><th scope="col"><span class="visually-hidden">Acción</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lotes as $lote)
                            <tr wire:key="lote-{{ $lote->id }}">
                                <td class="ps-3 fw-bold">{{ $lote->numero_lote }}</td>
                                <td>{{ $lote->fecha_vencimiento->format('d/m/Y') }}</td>
                                <td style="font-variant-numeric: tabular-nums">{{ $lote->cantidad_actual }}</td>
                                <td>{{ $lote->estado->etiqueta() }}</td>
                                <td>{{ $lote->proveedor?->nombre ?? $lote->origen?->etiqueta() }}</td>
                                <td class="pe-3 text-end">
                                    @if ($puedeAjustar && $ajustando !== $lote->id)
                                        <button type="button" class="btn btn-outline-primary" wire:click="abrirAjuste({{ $lote->id }})">
                                            Ajustar<span class="visually-hidden"> el lote {{ $lote->numero_lote }}</span>
                                        </button>
                                    @endif
                                </td>
                            </tr>
                            @if ($ajustando === $lote->id)
                                <tr wire:key="ajuste-{{ $lote->id }}">
                                    <td colspan="6" class="ps-3 pe-3">
                                        <form wire:submit="ajustar" class="py-2" novalidate aria-label="Ajustar el lote {{ $lote->numero_lote }}">
                                            <p class="mb-3">En este momento el sistema dice <span class="fw-bold">{{ $cantidadMostrada }}</span> unidades. Cuente ahora las del estante y escriba cuántas hay; si se vende algo mientras cuenta, el sistema lo tiene en cuenta.</p>
                                            <div class="row g-3">
                                                <div class="col-sm-4">
                                                    <label for="contado" class="form-label">Unidades contadas</label>
                                                    <input id="contado" type="text" inputmode="numeric" wire:model="contado" maxlength="12" autocomplete="off" x-init="$el.focus()"
                                                        @if ($describe('contado') !== '') aria-describedby="{{ $describe('contado') }}" aria-invalid="true" @endif
                                                        @class(['form-control', 'is-invalid' => $errors->has('contado')])>
                                                    @error('contado') <div id="contado-error" class="invalid-feedback">{{ $message }}</div> @enderror
                                                </div>
                                                <div class="col-sm-8">
                                                    <label for="motivo" class="form-label">Motivo</label>
                                                    <input id="motivo" type="text" wire:model="motivo" maxlength="255" autocomplete="off"
                                                        aria-describedby="{{ $describe('motivo', 'motivo-ayuda') }}" @error('motivo') aria-invalid="true" @enderror
                                                        @class(['form-control', 'is-invalid' => $errors->has('motivo')])>
                                                    <div id="motivo-ayuda" class="mt-1">Por ejemplo, «conteo físico del sábado» o «se rompió una caja». No escriba datos personales: el movimiento no se borra.</div>
                                                    @error('motivo') <div id="motivo-error" class="invalid-feedback">{{ $message }}</div> @enderror
                                                </div>
                                            </div>
                                            <div class="d-flex flex-wrap gap-2 mt-3">
                                                <button type="submit" class="btn btn-primary btn-lg" wire:loading.attr="disabled">Guardar el ajuste</button>
                                                <button type="button" class="btn btn-outline-primary btn-lg" wire:click="cancelar">Cancelar</button>
                                            </div>
                                        </form>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section aria-labelledby="titulo-movimientos">
        <h2 id="titulo-movimientos" class="h4 mb-3">Últimos movimientos</h2>
        @if ($movimientos->isEmpty())
            <p class="text-secondary">Todavía no hay movimientos.</p>
        @else
            <div class="cd-tarjeta p-0 overflow-auto">
                <table class="table mb-0">
                    <thead>
                        <tr><th scope="col" class="ps-3">Fecha</th><th scope="col">Movimiento</th><th scope="col">Unidades</th><th scope="col">Saldo del lote</th><th scope="col">Motivo o documento</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($movimientos as $m)
                            <tr wire:key="movimiento-{{ $m->id }}">
                                <td class="ps-3">{{ $fecha($m->created_at) }}</td>
                                <td>{{ $m->tipo->etiqueta() }}</td>
                                <td style="font-variant-numeric: tabular-nums">{{ $m->tipo->signo() > 0 ? '+' : '−' }}{{ $m->cantidad }}</td>
                                <td style="font-variant-numeric: tabular-nums">{{ $m->saldo_anterior }} → {{ $m->saldo_nuevo }}</td>
                                <td>{{ $m->motivo ?? match ($m->documento_tipo) { 'factura_proveedor' => 'Factura '.$m->documento_id, 'inventario_inicial' => 'Acta de inventario inicial #'.$m->documento_id, default => '' } }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
