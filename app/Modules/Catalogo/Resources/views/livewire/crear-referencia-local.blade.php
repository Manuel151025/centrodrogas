@php
    $campos = [
        ['nombreComercial', 'Nombre comercial', 'Como dice el empaque.', 255, 'text'],
        ['principioActivo', 'Principio activo', 'Si son varios, sepárelos con «+».', 2000, 'text'],
        ['concentracion', 'Concentración', 'Por ejemplo, 500 mg.', 2000, 'text'],
        ['formaFarmaceutica', 'Forma farmacéutica', 'Por ejemplo, tableta recubierta.', 100, 'text'],
        ['viaAdministracion', 'Vía de administración', 'Por ejemplo, oral.', 100, 'text'],
        ['presentacionComercial', 'Presentación', 'Por ejemplo, caja por 30 tabletas.', 800, 'text'],
        ['titular', 'Titular del registro', 'El laboratorio que figura como titular.', 255, 'text'],
        ['registroSanitario', 'Registro sanitario INVIMA', 'Por ejemplo, INVIMA 2024M-0012345.', 50, 'text'],
        ['venceRegistro', 'Vigente hasta', 'La fecha de vencimiento del registro.', 10, 'date'],
        ['cumInvima', 'CUM (si lo conoce)', 'Expediente-consecutivo, por ejemplo 20077715-1. Con él, cuando el INVIMA lo traiga, se le propone fusionarlo.', 30, 'text'],
    ];
@endphp

<div>
    <p class="mb-2"><a href="{{ route('panel.maestro.locales') }}"><span aria-hidden="true">← </span>Referencias locales</a></p>
    <p class="mb-4">Solo para un medicamento que todavía no está en el listado del INVIMA: búsquelo antes en «Activar un medicamento». La referencia la ve solo esta droguería y entra clasificada.</p>

    <form wire:submit="crear" novalidate aria-label="Crear una referencia local" class="d-grid gap-4">
        <section class="cd-tarjeta" aria-labelledby="titulo-datos">
            <h2 id="titulo-datos" class="h4 mb-3">Lo que diría el INVIMA</h2>
            <div class="row g-3">
                @foreach ($campos as [$campo, $etiqueta, $ayuda, $largo, $tipo])
                    <div class="col-md-6">
                        <label for="{{ $campo }}" class="form-label">{{ $etiqueta }}</label>
                        <input id="{{ $campo }}" type="{{ $tipo }}" wire:model="{{ $campo }}" maxlength="{{ $largo }}" autocomplete="off"
                            aria-describedby="{{ $campo }}-ayuda{{ $errors->has($campo) ? " {$campo}-error" : '' }}" @error($campo) aria-invalid="true" @enderror
                            @class(['form-control', 'is-invalid' => $errors->has($campo)])>
                        <div id="{{ $campo }}-ayuda" class="form-text">{{ $ayuda }}</div>
                        @error($campo) <div id="{{ $campo }}-error" class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
                    </div>
                @endforeach
            </div>
            @if ($pideConfirmar)
                <div class="form-check mt-3">
                    <input id="otraPresentacion" type="checkbox" class="form-check-input" wire:model="otraPresentacion">
                    <label for="otraPresentacion" class="form-check-label">Es otra presentación del mismo registro sanitario, que no aparece en «Activar un medicamento»</label>
                </div>
            @endif
        </section>

        <section class="cd-tarjeta" aria-labelledby="titulo-clasificacion">
            <h2 id="titulo-clasificacion" class="h4 mb-3">Cómo se vende</h2>

            <fieldset class="mb-3" @error('condicion') aria-describedby="condicion-error" aria-invalid="true" @enderror>
                <legend class="form-label fs-6">Condición de venta</legend>
                @foreach ($condiciones as $opcion)
                    <div class="form-check">
                        <input id="condicion-{{ $opcion->value }}" type="radio" name="condicion" class="form-check-input" value="{{ $opcion->value }}" wire:model="condicion">
                        <label for="condicion-{{ $opcion->value }}" class="form-check-label">{{ $opcion->etiqueta() }}</label>
                    </div>
                @endforeach
                @error('condicion') <div id="condicion-error" class="invalid-feedback d-block" role="alert">{{ $message }}</div> @enderror
            </fieldset>

            <fieldset class="mb-3" @error('cadenaFrio') aria-describedby="cadenaFrio-error" aria-invalid="true" @enderror>
                <legend class="form-label fs-6">¿Necesita cadena de frío?</legend>
                <div class="form-check">
                    <input id="frio-si" type="radio" name="cadenaFrio" class="form-check-input" value="si" wire:model="cadenaFrio">
                    <label for="frio-si" class="form-check-label">Sí: solo se entrega en la tienda</label>
                </div>
                <div class="form-check">
                    <input id="frio-no" type="radio" name="cadenaFrio" class="form-check-input" value="no" wire:model="cadenaFrio">
                    <label for="frio-no" class="form-check-label">No</label>
                </div>
                @error('cadenaFrio') <div id="cadenaFrio-error" class="invalid-feedback d-block" role="alert">{{ $message }}</div> @enderror
            </fieldset>

            <div class="mb-3">
                <label for="precioMaximo" class="form-label">Precio máximo regulado (si tiene)</label>
                <input id="precioMaximo" type="text" inputmode="decimal" wire:model="precioMaximo" style="max-width: 14rem"
                    @error('precioMaximo') aria-invalid="true" aria-describedby="precioMaximo-error" @enderror
                    @class(['form-control', 'is-invalid' => $errors->has('precioMaximo')])>
                @error('precioMaximo') <div id="precioMaximo-error" class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
            </div>

            <div>
                <label for="motivo" class="form-label">Motivo (si contiene un principio de control especial y lo clasifica de otra forma)</label>
                <textarea id="motivo" rows="2" wire:model="motivo" maxlength="500"
                    @error('motivo') aria-invalid="true" aria-describedby="motivo-error" @enderror
                    @class(['form-control', 'is-invalid' => $errors->has('motivo')])></textarea>
                @error('motivo') <div id="motivo-error" class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
            </div>
        </section>

        <div>
            <button type="submit" class="btn btn-primary btn-lg" wire:loading.attr="disabled">Crear la referencia local</button>
        </div>
    </form>
</div>
