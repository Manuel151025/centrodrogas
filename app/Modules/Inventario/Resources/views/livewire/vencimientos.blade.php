@php
    $describe = fn (string $campo, ?string $ayuda = null): string => trim(($ayuda ?? '').($errors->has($campo) ? " {$campo}-error" : ''));
    $titulos = [30 => 'En los próximos 30 días', 60 => 'Entre 31 y 60 días', 90 => 'Entre 61 y 90 días'];
@endphp

<div>
    <p class="mb-4">Las fechas se cuentan desde el <span class="fw-bold">último día de venta</span>: un medicamento deja de venderse cuando le quedan menos días de vida útil de los que exige la norma, antes de su vencimiento.</p>

    <div role="status" aria-live="polite">
        @if ($actaRegistrada !== null)
            <div class="cd-aviso cd-aviso--exito mb-4">
                <p>Baja registrada: acta de baja n.º {{ $actaRegistrada }}. <a href="{{ route('panel.inventario.baja', $actaRegistrada) }}">Ver el acta</a></p>
            </div>
        @endif
    </div>

    <section class="mb-5" aria-labelledby="titulo-por-salir">
        <h2 id="titulo-por-salir" class="h4 mb-3">Salen de la venta pronto</h2>
        @foreach ($tramos as $tramo => $lotes)
            <h3 class="h5 mt-4 mb-2">{{ $titulos[$tramo] }}
                @if ($lotes !== []) <span class="fw-normal">· {{ count($lotes) }} {{ count($lotes) === 1 ? 'lote' : 'lotes' }}, {{ $suma($lotes) }} a costo</span> @endif
            </h3>
            @if ($lotes === [])
                <p class="text-secondary">Nada en este tramo.</p>
            @else
                <div class="cd-tarjeta p-0 overflow-auto">
                    <table class="table mb-0">
                        <caption class="visually-hidden">Lotes que salen de la venta: {{ mb_strtolower($titulos[$tramo]) }}</caption>
                        <thead>
                            <tr>
                                <th scope="col" class="ps-3">Producto</th><th scope="col">Lote</th><th scope="col">Unidades</th>
                                <th scope="col">Último día de venta</th><th scope="col">Vence</th><th scope="col" class="pe-3">Valor a costo</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lotes as $l)
                                <tr wire:key="por-salir-{{ $l->lote->id }}">
                                    <td class="ps-3"><a href="{{ route('panel.inventario.lotes', $l->lote->producto_id) }}">{{ $l->productoNombre }}</a></td>
                                    <td>{{ $l->lote->numero_lote }}</td>
                                    <td style="font-variant-numeric: tabular-nums">{{ $l->lote->cantidad_actual }}</td>
                                    <td>{{ $l->ultimoDiaDeVenta->format('d/m/Y') }} <span class="text-secondary">({{ $l->diasParaSalir === 0 ? 'hoy' : ($l->diasParaSalir === 1 ? 'mañana' : "en {$l->diasParaSalir} días") }})</span></td>
                                    <td>{{ $l->lote->fecha_vencimiento->format('d/m/Y') }}</td>
                                    <td class="pe-3" style="font-variant-numeric: tabular-nums">{{ $l->valor->paraLeer() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @endforeach
    </section>

    <section aria-labelledby="titulo-fuera">
        <h2 id="titulo-fuera" class="h4 mb-2">Fuera de la venta
            @if ($fuera !== []) <span class="fw-normal">· {{ $suma($fuera) }} a costo</span> @endif
        </h2>
        @error('lotes') <div id="lotes-error" class="cd-aviso cd-aviso--atencion mb-3" role="alert"><p>{{ $message }}</p></div> @enderror
        @if ($fuera === [])
            <p class="text-secondary">No hay lotes fuera de la venta por vida útil.</p>
        @else
            <p class="mb-3">Ya no se venden: por vida útil o porque el producto se retiró del catálogo. Sepárelos del estante y entréguelos al gestor de residuos; al entregarlos, el regente registra la baja con el certificado del gestor.</p>
            <form wire:submit="darDeBaja" novalidate aria-label="Dar de baja los vencidos">
                <div class="cd-tarjeta p-0 overflow-auto mb-3">
                    <table class="table mb-0">
                        <caption class="visually-hidden">Lotes fuera de la venta</caption>
                        <thead>
                            <tr>
                                @if ($puedeDarDeBaja) <th scope="col" class="ps-3"><span class="visually-hidden">Dar de baja</span></th> @endif
                                <th scope="col" @class(['ps-3' => ! $puedeDarDeBaja])>Producto</th><th scope="col">Lote</th><th scope="col">Unidades</th>
                                <th scope="col">Salió de la venta</th><th scope="col">Vence</th><th scope="col" class="pe-3">Valor a costo</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($fuera as $l)
                                <tr wire:key="fuera-{{ $l->lote->id }}">
                                    @if ($puedeDarDeBaja)
                                        <td class="ps-3">
                                            @if ($l->esControlEspecial)
                                                <span class="small">Control especial: trámite propio</span>
                                            @else
                                                <input type="checkbox" class="form-check-input" id="baja-{{ $l->lote->id }}" value="{{ $l->lote->id }}:{{ $l->lote->version }}" wire:model="seleccion"
                                                    aria-label="Dar de baja el lote {{ $l->lote->numero_lote }} de {{ $l->productoNombre }}"
                                                    @error('lotes') aria-describedby="lotes-error" @enderror>
                                            @endif
                                        </td>
                                    @endif
                                    <td @class(['ps-3' => ! $puedeDarDeBaja])>
                                        @if ($l->retirado)
                                            {{ $l->productoNombre }} <span class="text-secondary">(retirado del catálogo)</span>
                                        @else
                                            <a href="{{ route('panel.inventario.lotes', $l->lote->producto_id) }}">{{ $l->productoNombre }}</a>
                                        @endif
                                    </td>
                                    <td>{{ $l->lote->numero_lote }}</td>
                                    <td style="font-variant-numeric: tabular-nums">{{ $l->lote->cantidad_actual }}</td>
                                    <td>
                                        {{-- Un producto retirado salió de la venta el día que se retiró, o antes si ya había vencido. --}}
                                        @if ($l->retirado && $l->diasParaSalir >= 0)
                                            {{ (new DateTimeImmutable(\App\Modules\Inventario\Models\Lote::dia($l->retiradoEl)))->format('d/m/Y') }}, al retirarlo
                                        @else
                                            {{ $l->ultimoDiaDeVenta->modify('+1 day')->format('d/m/Y') }}
                                        @endif
                                    </td>
                                    <td>{{ $l->lote->fecha_vencimiento->format('d/m/Y') }}</td>
                                    <td class="pe-3" style="font-variant-numeric: tabular-nums">{{ $l->valor->paraLeer() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($puedeDarDeBaja)
                    <div class="cd-tarjeta">
                        <h3 class="h5 mb-3">Registrar la baja de los lotes marcados</h3>
                        <div class="row g-3">
                            <div class="col-md-5">
                                <label for="gestor" class="form-label">Gestor de residuos que los recibió</label>
                                <input id="gestor" type="text" wire:model="gestor" maxlength="150" autocomplete="off"
                                    @if ($describe('gestor') !== '') aria-describedby="{{ $describe('gestor') }}" aria-invalid="true" @endif
                                    @class(['form-control', 'is-invalid' => $errors->has('gestor')])>
                                @error('gestor') <div id="gestor-error" class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4">
                                <label for="certificado" class="form-label">N.º del certificado o remisión</label>
                                <input id="certificado" type="text" wire:model="certificado" maxlength="60" autocomplete="off"
                                    @if ($describe('certificado') !== '') aria-describedby="{{ $describe('certificado') }}" aria-invalid="true" @endif
                                    @class(['form-control', 'is-invalid' => $errors->has('certificado')])>
                                @error('certificado') <div id="certificado-error" class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-3">
                                <label for="entregado_el" class="form-label">Día de la entrega</label>
                                <input id="entregado_el" type="date" wire:model="entregadoEl" max="{{ now()->format('Y-m-d') }}"
                                    @if ($describe('entregado_el') !== '') aria-describedby="{{ $describe('entregado_el') }}" aria-invalid="true" @endif
                                    @class(['form-control', 'is-invalid' => $errors->has('entregado_el')])>
                                @error('entregado_el') <div id="entregado_el-error" class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>
                        <p class="mt-3 mb-3">Se da de baja todo lo que queda de cada lote marcado. Si lo que entrega no coincide con las unidades, primero ajuste el lote. El acta no se corrige ni se borra.</p>
                        <button type="submit" class="btn btn-primary btn-lg" wire:loading.attr="disabled">Registrar la baja y firmar el acta</button>
                    </div>
                @endif
            </form>
        @endif
    </section>
</div>
