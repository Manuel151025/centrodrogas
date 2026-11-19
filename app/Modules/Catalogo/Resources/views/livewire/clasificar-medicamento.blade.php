<div>
    <p><a href="{{ route('panel.maestro.cola') }}">← Volver a la lista</a></p>

    <div class="row g-4">
        <section class="col-lg-6" aria-labelledby="datos-invima">
            <div class="cd-tarjeta h-100">
                <h2 id="datos-invima" class="h3 mb-1">{{ $maestro->nombre_comercial }}</h2>
                <p class="text-secondary">Datos del INVIMA · CUM {{ $maestro->cum }}</p>

                <dl class="row mb-0">
                    <dt class="col-sm-5 fw-normal text-secondary">Principio activo</dt>
                    <dd class="col-sm-7 fw-bold">{{ $maestro->principio_activo }}</dd>
                    <dt class="col-sm-5 fw-normal text-secondary">Concentración</dt>
                    <dd class="col-sm-7">{{ $maestro->concentracion ?? 'Sin dato' }}</dd>
                    <dt class="col-sm-5 fw-normal text-secondary">Forma farmacéutica</dt>
                    <dd class="col-sm-7">{{ $maestro->forma_farmaceutica ?? 'Sin dato' }}</dd>
                    <dt class="col-sm-5 fw-normal text-secondary">Vía de administración</dt>
                    <dd class="col-sm-7">{{ $maestro->via_administracion ?? 'Sin dato' }}</dd>
                    <dt class="col-sm-5 fw-normal text-secondary">Presentación</dt>
                    <dd class="col-sm-7">{{ $maestro->presentacion_comercial ?? 'Sin dato' }}</dd>
                    <dt class="col-sm-5 fw-normal text-secondary">Laboratorio</dt>
                    <dd class="col-sm-7">{{ $maestro->laboratorio }} <span class="text-secondary small d-block">{{ $maestro->titular_registro }}</span></dd>
                    <dt class="col-sm-5 fw-normal text-secondary">Registro sanitario</dt>
                    <dd class="col-sm-7">{{ $maestro->registro_sanitario }} · {{ $maestro->estado_registro }}{{ $maestro->vence_registro ? ', vence el '.$maestro->vence_registro->format('d/m/Y') : '' }}</dd>
                    <dt class="col-sm-5 fw-normal text-secondary">Código ATC (interno)</dt>
                    <dd class="col-sm-7 mb-0">{{ $maestro->codigo_atc ?? 'Sin dato' }}</dd>
                </dl>
            </div>
        </section>

        <section class="col-lg-6" aria-labelledby="clasificacion">
            <form wire:submit="guardar" class="cd-tarjeta" novalidate>
                <h2 id="clasificacion" class="h3 mb-3">Tu clasificación</h2>

                @error('version')
                    <div class="cd-aviso cd-aviso--atencion mb-3" role="alert">
                        <p>{{ $message }}</p>
                    </div>
                @enderror

                @if ($enLaLista !== [])
                    <div class="cd-aviso cd-aviso--peligro mb-3" role="alert">
                        <div>
                            <p class="cd-aviso__titulo">Contiene {{ implode(', ', $enLaLista) }}, {{ count($enLaLista) === 1 ? 'que está' : 'que están' }} en la lista de control especial.</p>
                            <p>Si lo clasificas de otra forma, escribe el motivo.</p>
                        </div>
                    </div>
                @endif

                @if ($eraControlEspecial)
                    <div class="cd-aviso cd-aviso--peligro mb-3" role="alert">
                        <div>
                            <p class="cd-aviso__titulo">Estaba clasificado como de control especial.</p>
                            <p>Volvió a revisión porque el INVIMA cambió un dato clínico. Si lo clasificas de otra forma, escribe el motivo.</p>
                        </div>
                    </div>
                @endif

                <fieldset class="mb-3" @error('condicion') aria-describedby="condicion-error" aria-invalid="true" @enderror>
                    <legend class="form-label fs-6">Condición de venta</legend>
                    @foreach ($condiciones as $opcion)
                        <div class="form-check mb-2">
                            <input id="condicion-{{ $opcion->value }}" type="radio" name="condicion" class="form-check-input" value="{{ $opcion->value }}" wire:model="condicion">
                            <label for="condicion-{{ $opcion->value }}" class="form-check-label">{{ $opcion->etiqueta() }}</label>
                        </div>
                    @endforeach
                    @error('condicion') <div id="condicion-error" class="invalid-feedback d-block" role="alert">{{ $message }}</div> @enderror
                </fieldset>

                <fieldset class="mb-3" @error('cadenaFrio') aria-describedby="cadenaFrio-error" aria-invalid="true" @enderror>
                    <legend class="form-label fs-6">¿Necesita cadena de frío (nevera)?</legend>
                    <div class="form-check mb-2">
                        <input id="frio-si" type="radio" name="cadenaFrio" class="form-check-input" value="si" wire:model="cadenaFrio">
                        <label for="frio-si" class="form-check-label">Sí: solo se retira en la droguería</label>
                    </div>
                    <div class="form-check mb-2">
                        <input id="frio-no" type="radio" name="cadenaFrio" class="form-check-input" value="no" wire:model="cadenaFrio">
                        <label for="frio-no" class="form-check-label">No</label>
                    </div>
                    @error('cadenaFrio') <div id="cadenaFrio-error" class="invalid-feedback d-block" role="alert">{{ $message }}</div> @enderror
                </fieldset>

                <div class="mb-3">
                    <label for="precio-maximo" class="form-label">Precio máximo regulado (opcional)</label>
                    <input id="precio-maximo" type="text" inputmode="decimal" wire:model="precioMaximo" aria-describedby="precio-ayuda"
                        @class(['form-control', 'is-invalid' => $errors->has('precioMaximo')]) style="max-width: 14rem">
                    <div id="precio-ayuda" class="form-text">En pesos, por la presentación que vende la droguería (por ejemplo, 12500 o 12500,50). Déjalo vacío si no tiene precio regulado.</div>
                    @error('precioMaximo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="mb-4">
                    <label for="motivo" class="form-label">Motivo {{ $enLaLista === [] && ! $eraControlEspecial ? '(opcional)' : '' }}</label>
                    <textarea id="motivo" rows="2" wire:model="motivo" maxlength="500"
                        @class(['form-control', 'is-invalid' => $errors->has('motivo')])></textarea>
                    @error('motivo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <button type="submit" class="btn btn-primary btn-lg w-100" wire:loading.attr="disabled">
                    Guardar la clasificación
                </button>
            </form>
        </section>
    </div>
</div>
