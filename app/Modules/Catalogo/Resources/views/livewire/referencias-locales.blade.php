@php
    $clasificacion = fn ($m): string => $m->clasificado_at === null
        ? 'por clasificar'
        : $m->condicion_venta->etiqueta().($m->requiere_cadena_frio ? ', con cadena de frío' : '');
@endphp

<div>
    <p class="mb-3">Medicamentos que la droguería necesita y que todavía no están en el listado del INVIMA. Solo los ve esta droguería. Cuando el INVIMA traiga el mismo CUM, aparecen aquí para fusionarlos: sus productos pasan a la referencia del INVIMA.</p>
    <p class="mb-4"><a href="{{ route('panel.maestro.locales.nueva') }}" class="btn btn-primary">Crear una referencia local</a></p>

    <div role="status" aria-live="polite">
        @if ($aviso !== null) <div class="cd-aviso cd-aviso--exito mb-3"><p>{{ $aviso }}</p></div> @endif
    </div>
    @error('fusion') <div class="cd-aviso cd-aviso--atencion mb-3" role="alert"><p>{{ $message }}</p></div> @enderror

    @if ($locales->isEmpty())
        <p class="text-secondary">Todavía no hay referencias locales.</p>
    @else
        <ul class="list-unstyled d-grid gap-3">
            @foreach ($locales as $local)
                <li class="cd-tarjeta" wire:key="local-{{ $local->id }}">
                    <p class="fw-bold mb-1">{{ $local->nombre_comercial }}</p>
                    <p class="mb-2 text-secondary">{{ $local->principio_activo }} · {{ $local->concentracion }} · {{ $local->forma_farmaceutica }} · Registro {{ $local->registro_sanitario }}, vigente hasta {{ $local->vence_registro?->format('d/m/Y') }}@if ($local->cum_invima) · CUM {{ $local->cum_invima }}@endif · {{ $clasificacion($local) }}</p>

                    @if ($local->fusionada_con !== null)
                        <p class="mb-0">Fusionada con «{{ $local->delInvima?->nombre_comercial }}» del INVIMA (CUM {{ $local->delInvima?->cum }}).</p>
                    @elseif ($editando === $local->id)
                        <form wire:submit="guardarEdicion" class="row g-3" novalidate aria-label="Corregir {{ $local->nombre_comercial }}">
                            @foreach ([['registro', 'Registro sanitario', 'text', 50], ['vence', 'Vigente hasta', 'date', 10], ['cum', 'CUM (si lo conoce)', 'text', 30]] as [$campo, $etiqueta, $tipo, $largo])
                                <div class="col-md-4">
                                    <label for="editar-{{ $campo }}" class="form-label">{{ $etiqueta }}</label>
                                    <input id="editar-{{ $campo }}" type="{{ $tipo }}" wire:model="{{ $campo }}" maxlength="{{ $largo }}" autocomplete="off"
                                        @error($campo) aria-invalid="true" aria-describedby="editar-{{ $campo }}-error" @enderror
                                        @class(['form-control', 'is-invalid' => $errors->has($campo)])>
                                    @error($campo) <div id="editar-{{ $campo }}-error" class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
                                </div>
                            @endforeach
                            <div class="col-12 d-flex flex-wrap gap-2">
                                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">Guardar la corrección</button>
                                <button type="button" class="btn btn-outline-primary" wire:click="cancelarEdicion">Cancelar</button>
                            </div>
                        </form>
                    @elseif ($local->fusion_propuesta_con !== null && $local->delInvima)
                        <div class="cd-aviso cd-aviso--atencion mb-2">
                            <p class="mb-2">El INVIMA ya trae el CUM {{ $local->cum_invima }}. Compare antes de fusionar:</p>
                            <table class="table table-sm mb-0">
                                <caption class="visually-hidden">La referencia local y la del INVIMA, lado a lado</caption>
                                <thead><tr><th scope="col"></th><th scope="col">La local</th><th scope="col">La del INVIMA</th></tr></thead>
                                <tbody>
                                    <tr><th scope="row">Nombre</th><td>{{ $local->nombre_comercial }}</td><td>{{ $local->delInvima->nombre_comercial }}</td></tr>
                                    <tr><th scope="row">Principio activo</th><td>{{ $local->principio_activo }}</td><td>{{ $local->delInvima->principio_activo }}</td></tr>
                                    <tr><th scope="row">Concentración</th><td>{{ $local->concentracion }}</td><td>{{ $local->delInvima->concentracion }}</td></tr>
                                    <tr><th scope="row">Forma</th><td>{{ $local->forma_farmaceutica }}</td><td>{{ $local->delInvima->forma_farmaceutica }}</td></tr>
                                    <tr><th scope="row">Presentación</th><td>{{ $local->presentacion_comercial }}</td><td>{{ $local->delInvima->presentacion_comercial }}</td></tr>
                                    <tr><th scope="row">Registro</th><td>{{ $local->registro_sanitario }}</td><td>{{ $local->delInvima->registro_sanitario }}</td></tr>
                                    <tr><th scope="row">Cómo se vende</th><td>{{ $clasificacion($local) }}</td><td>{{ $clasificacion($local->delInvima) }}</td></tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-primary" wire:click="fusionar({{ $local->id }})" wire:loading.attr="disabled"
                                wire:confirm="¿Fusionar? Su producto y sus códigos de barras pasan a la referencia del INVIMA. No se puede deshacer.">
                                Es el mismo: fusionar<span class="visually-hidden"> {{ $local->nombre_comercial }}</span>
                            </button>
                            <button type="button" class="btn btn-outline-primary" wire:click="descartar({{ $local->id }})" wire:loading.attr="disabled"
                                wire:confirm="¿No es el mismo? Se borra el CUM de la referencia local (puede corregirlo después).">
                                No es el mismo<span class="visually-hidden">: {{ $local->nombre_comercial }}</span>
                            </button>
                        </div>
                    @else
                        <p class="mb-2">En uso. {{ $local->cum_invima ? 'Se buscará su CUM en cada importación del INVIMA.' : 'Sin CUM: no se podrá proponer la fusión sola.' }}</p>
                        <button type="button" class="btn btn-outline-primary" wire:click="editar({{ $local->id }})">
                            Corregir registro, vencimiento o CUM<span class="visually-hidden">: {{ $local->nombre_comercial }}</span>
                        </button>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
