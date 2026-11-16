@php
    // El id del error se suma a la descripción del campo solo cuando hay error.
    $describe = fn (string $campo, ?string $ayuda = null): string => trim(($ayuda ?? '').($errors->has($campo) ? " {$campo}-error" : ''));
    // Quien edita el nombre o el NIT de un autorizado oye, al llegar al campo, que la autorización se caería.
    $notaAutorizacion = $proveedor?->autorizado_at !== null && $puedeEditar ? 'nota-autorizacion' : null;
@endphp

<div>
    <p class="mb-4"><a href="{{ route('panel.proveedores.lista') }}">← Proveedores</a></p>

    <div role="status" aria-live="polite">
        @if ($aviso !== null)
            <div class="cd-aviso cd-aviso--exito mb-4"><p>{{ $aviso }}</p></div>
        @endif
    </div>

    @error('version')
        <div class="cd-aviso cd-aviso--atencion mb-4" role="alert"><p>{{ $message }}</p></div>
    @enderror

    <div class="row g-4">
        <div class="col-lg-7">
            <form wire:submit="guardar" class="cd-tarjeta" novalidate>
                <h2 class="h4 mb-3">Datos del proveedor</h2>
                @unless ($puedeEditar)
                    <p class="text-secondary">Estos datos los edita el administrador. Tú los ves para verificar al proveedor.</p>
                @endunless
                <fieldset @disabled(! $puedeEditar)>
                    <div class="mb-3">
                        <label for="nombre" class="form-label">Nombre o razón social</label>
                        <input id="nombre" type="text" wire:model="nombre" maxlength="150" autocomplete="off"
                            @if ($describe('nombre', $notaAutorizacion) !== '') aria-describedby="{{ $describe('nombre', $notaAutorizacion) }}" @endif @error('nombre') aria-invalid="true" @enderror
                            @class(['form-control', 'is-invalid' => $errors->has('nombre')])>
                        @error('nombre') <div id="nombre-error" class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="mb-3">
                        <label for="nit" class="form-label">NIT</label>
                        <input id="nit" type="text" wire:model="nit" maxlength="25" autocomplete="off" style="max-width: 16rem"
                            aria-describedby="{{ $describe('nit', trim('nit-ayuda '.$notaAutorizacion)) }}" @error('nit') aria-invalid="true" @enderror
                            @class(['form-control', 'is-invalid' => $errors->has('nit')])>
                        <div id="nit-ayuda" class="form-text">Con el dígito de verificación, por ejemplo 890903938-8.</div>
                        @error('nit') <div id="nit-error" class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <fieldset class="mb-3">
                        <legend class="form-label fs-6 mb-1">Persona de contacto <span class="text-secondary fw-normal">(opcional)</span></legend>
                        <p class="form-text mt-0">Son datos de una persona: se guardan solo para comunicarse con el proveedor y se pueden borrar.</p>
                        <div class="mb-2">
                            <label for="contacto" class="form-label">Nombre</label>
                            <input id="contacto" type="text" wire:model="contacto" maxlength="150" autocomplete="off"
                                @if ($describe('contacto') !== '') aria-describedby="{{ $describe('contacto') }}" aria-invalid="true" @endif
                                @class(['form-control', 'is-invalid' => $errors->has('contacto')])>
                            @error('contacto') <div id="contacto-error" class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="mb-2">
                            <label for="telefono" class="form-label">Teléfono</label>
                            <input id="telefono" type="tel" wire:model="telefono" maxlength="20" autocomplete="off" style="max-width: 16rem"
                                @if ($describe('telefono') !== '') aria-describedby="{{ $describe('telefono') }}" aria-invalid="true" @endif
                                @class(['form-control', 'is-invalid' => $errors->has('telefono')])>
                            @error('telefono') <div id="telefono-error" class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div>
                            <label for="email" class="form-label">Correo</label>
                            <input id="email" type="email" wire:model="email" maxlength="255" autocomplete="off"
                                @if ($describe('email') !== '') aria-describedby="{{ $describe('email') }}" aria-invalid="true" @endif
                                @class(['form-control', 'is-invalid' => $errors->has('email')])>
                            @error('email') <div id="email-error" class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </fieldset>

                    <div class="row g-3 mb-3">
                        <div class="col-sm-6">
                            <label for="formatoLista" class="form-label">Lista de precios en</label>
                            <select id="formatoLista" wire:model="formatoLista" @class(['form-select', 'is-invalid' => $errors->has('formatoLista')])
                                @if ($describe('formatoLista') !== '') aria-describedby="{{ $describe('formatoLista') }}" aria-invalid="true" @endif>
                                @foreach ($formatos as $formato)
                                    <option value="{{ $formato->value }}">{{ ['excel' => 'Excel', 'csv' => 'CSV', 'pdf' => 'PDF', 'ninguno' => 'No manda lista'][$formato->value] }}</option>
                                @endforeach
                            </select>
                            @error('formatoLista') <div id="formatoLista-error" class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-sm-6">
                            <label for="diasEntrega" class="form-label">Días de entrega <span class="text-secondary fw-normal">(opcional)</span></label>
                            <input id="diasEntrega" type="text" inputmode="numeric" wire:model="diasEntrega" maxlength="3" autocomplete="off"
                                @if ($describe('diasEntrega') !== '') aria-describedby="{{ $describe('diasEntrega') }}" aria-invalid="true" @endif
                                @class(['form-control', 'is-invalid' => $errors->has('diasEntrega')])>
                            @error('diasEntrega') <div id="diasEntrega-error" class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    <div class="form-check mb-3">
                        <input id="activo" type="checkbox" class="form-check-input" wire:model="activo">
                        <label for="activo" class="form-check-label">Activo: se le compra</label>
                    </div>

                    @if ($notaAutorizacion !== null)
                        <p id="nota-autorizacion" class="form-text">Si cambias el nombre o el NIT, o lo reactivas después de desactivarlo, la autorización se cae y el regente tiene que verificarlo de nuevo.</p>
                    @endif

                    @if ($puedeEditar)
                        <button type="submit" class="btn btn-primary btn-lg" wire:loading.attr="disabled">{{ $proveedor === null ? 'Crear proveedor' : 'Guardar cambios' }}</button>
                    @endif
                </fieldset>
            </form>
        </div>

        @if ($proveedor !== null)
            <div class="col-lg-5">
                <section class="cd-tarjeta" aria-labelledby="titulo-autorizacion">
                    <h2 id="titulo-autorizacion" class="h4 mb-3">Autorización</h2>
                    <p class="mb-3">@include('inventario::livewire.partes.estado-autorizacion', ['proveedor' => $proveedor, 'hoy' => $hoy])</p>

                    @if ($proveedor->autorizado_at !== null)
                        <p class="mb-1"><span class="fw-bold">Soporte:</span> {{ $proveedor->autorizacion_soporte }}</p>
                        <p class="text-secondary">Verificado el {{ $proveedor->autorizado_at->format('d/m/Y') }}.</p>
                    @else
                        <p class="text-secondary">No se le recibe mercancía hasta que el regente verifique sus papeles y lo autorice.</p>
                    @endif

                    @if ($puedeAutorizar)
                        <form wire:submit="autorizar" class="mt-3" novalidate>
                            <div class="mb-3">
                                <label for="soporte" class="form-label">Qué documento verificaste</label>
                                <textarea id="soporte" wire:model="soporte" rows="2" maxlength="255"
                                    aria-describedby="{{ $describe('soporte', 'soporte-ayuda') }}" @error('soporte') aria-invalid="true" @enderror
                                    @class(['form-control', 'is-invalid' => $errors->has('soporte')])></textarea>
                                <div id="soporte-ayuda" class="form-text">Por ejemplo, «concepto sanitario favorable, acta 123 de 2026».</div>
                                @error('soporte') <div id="soporte-error" class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="mb-3">
                                <label for="vence" class="form-label">Vale hasta <span class="text-secondary fw-normal">(si el documento lo dice)</span></label>
                                <input id="vence" type="date" wire:model="vence" style="max-width: 14rem"
                                    @if ($describe('vence') !== '') aria-describedby="{{ $describe('vence') }}" aria-invalid="true" @endif
                                    @class(['form-control', 'is-invalid' => $errors->has('vence')])>
                                @error('vence') <div id="vence-error" class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            @error('autorizacion') <div class="cd-aviso cd-aviso--atencion mb-3" role="alert"><p>{{ $message }}</p></div> @enderror
                            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">
                                {{ $proveedor->autorizado_at === null ? 'Autorizar proveedor' : 'Renovar autorización' }}
                            </button>
                        </form>

                        @if ($proveedor->autorizado_at !== null)
                            <form wire:submit="revocar" class="mt-4 pt-3 border-top" novalidate>
                                <label for="motivo" class="form-label">Motivo para revocar</label>
                                <input id="motivo" type="text" wire:model="motivo" maxlength="255" autocomplete="off"
                                    @if ($describe('motivo') !== '') aria-describedby="{{ $describe('motivo') }}" aria-invalid="true" @endif
                                    @class(['form-control', 'is-invalid' => $errors->has('motivo')])>
                                @error('motivo') <div id="motivo-error" class="invalid-feedback">{{ $message }}</div> @enderror
                                <button type="submit" class="btn btn-outline-primary mt-3" wire:loading.attr="disabled">Revocar autorización</button>
                            </form>
                        @endif
                    @endif
                </section>
            </div>
        @endif
    </div>
</div>
