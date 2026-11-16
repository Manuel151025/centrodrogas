@php
    use App\Modules\Catalogo\Actions\CrearProductoNoFarmaceutico as Crear;

    // El id del error se suma a la descripción del campo solo cuando hay error:
    // así un lector de pantalla lo anuncia al llegar al campo.
    $describe = fn (string $campo, ?string $ayuda = null): string => trim(($ayuda ?? '').($errors->has($campo) ? " {$campo}-error" : ''));
@endphp

<div>
    <p class="text-secondary" style="max-width: 48rem">
        Para pañales, aseo, cosméticos, bebidas y dispositivos médicos. Los medicamentos no se crean aquí: se activan desde el
        <a href="{{ route('panel.productos.activar') }}">maestro del INVIMA</a>.
    </p>

    {{-- Siempre en la página: una región viva que aparece junto con su texto no se anuncia. --}}
    <div role="status" aria-live="polite">
        @if ($creado !== null)
            <div class="cd-aviso cd-aviso--atencion mb-4"><p>{{ $creado }}</p></div>
        @endif
    </div>

    <form wire:submit="crear" class="cd-tarjeta" style="max-width: 36rem" novalidate>
        <div class="mb-3">
            <label for="nombre" class="form-label">Nombre</label>
            <input id="nombre" type="text" wire:model="nombre" maxlength="{{ Crear::LARGO_NOMBRE }}" autocomplete="off"
                aria-describedby="{{ $describe('nombre', 'nombre-ayuda') }}" @error('nombre') aria-invalid="true" @enderror
                @class(['form-control', 'is-invalid' => $errors->has('nombre')])>
            <div id="nombre-ayuda" class="form-text">Como lo buscaría un cliente. Por ejemplo, «Pañales etapa 3».</div>
            @error('nombre') <div id="nombre-error" class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        @if ($parecidos !== [])
            <div class="cd-aviso cd-aviso--peligro mb-3" role="alert">
                <div>
                    <p class="cd-aviso__titulo">Se parece a estos medicamentos del INVIMA:</p>
                    <ul class="mb-2">
                        @foreach ($parecidos as $parecido)
                            <li wire:key="parecido-{{ $parecido['cum'] }}">
                                <span class="fw-bold">{{ $parecido['nombre'] }}</span>
                                · {{ \Illuminate\Support\Str::limit($parecido['principio_activo'], 60) }} · CUM {{ $parecido['cum'] }}
                            </li>
                        @endforeach
                    </ul>
                    <p class="mb-2">
                        Si es un medicamento, <a href="{{ route('panel.productos.activar') }}">actívalo desde el maestro</a>: creado aquí se
                        mostraría en la tienda sin las reglas de los medicamentos.
                    </p>
                    <div class="form-check">
                        <input id="no-es-medicamento" type="checkbox" class="form-check-input" wire:model="noEsMedicamento">
                        <label for="no-es-medicamento" class="form-check-label fw-bold">Confirmo que este producto no es ninguno de estos medicamentos</label>
                    </div>
                </div>
            </div>
        @endif

        <div class="mb-3">
            <label for="marca" class="form-label">Marca <span class="text-secondary fw-normal">(opcional)</span></label>
            <input id="marca" type="text" wire:model="marca" maxlength="{{ Crear::LARGO_MARCA }}" autocomplete="off"
                @if ($describe('marca') !== '') aria-describedby="{{ $describe('marca') }}" aria-invalid="true" @endif
                @class(['form-control', 'is-invalid' => $errors->has('marca')])>
            @error('marca') <div id="marca-error" class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-3">
            <label for="presentacion" class="form-label">Presentación <span class="text-secondary fw-normal">(opcional)</span></label>
            <input id="presentacion" type="text" wire:model="presentacion" maxlength="{{ Crear::LARGO_PRESENTACION }}" autocomplete="off"
                aria-describedby="{{ $describe('presentacion', 'presentacion-ayuda') }}" @error('presentacion') aria-invalid="true" @enderror
                @class(['form-control', 'is-invalid' => $errors->has('presentacion')])>
            <div id="presentacion-ayuda" class="form-text">Por ejemplo, «Paquete x 30» o «Frasco 400 ml».</div>
            @error('presentacion') <div id="presentacion-error" class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-3">
            <label for="categoria" class="form-label">Categoría</label>
            <select id="categoria" wire:model="categoria"
                @if ($describe('categoria') !== '') aria-describedby="{{ $describe('categoria') }}" aria-invalid="true" @endif
                @class(['form-select', 'is-invalid' => $errors->has('categoria')])>
                <option value="">Elige una</option>
                @foreach ($categorias as $opcion)
                    <option value="{{ $opcion->id }}">{{ $opcion->nombre }}</option>
                @endforeach
            </select>
            @error('categoria') <div id="categoria-error" class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-3">
            <label for="precio" class="form-label">Precio de venta</label>
            <input id="precio" type="text" inputmode="decimal" wire:model="precio" autocomplete="off"
                aria-describedby="{{ $describe('precio', 'precio-ayuda') }}" @error('precio') aria-invalid="true" @enderror
                @class(['form-control', 'is-invalid' => $errors->has('precio')]) style="max-width: 14rem">
            <div id="precio-ayuda" class="form-text">En pesos (por ejemplo, 45900 o 45900,50).</div>
            @error('precio') <div id="precio-error" class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="form-check mb-1">
            <input id="permite-domicilio" type="checkbox" class="form-check-input" wire:model="permiteDomicilio" aria-describedby="domicilio-ayuda">
            <label for="permite-domicilio" class="form-check-label">Se puede enviar a domicilio</label>
        </div>
        <div id="domicilio-ayuda" class="form-text mb-3">Desmárcalo si necesita nevera: solo se entregará en la droguería.</div>

        <p class="text-secondary mb-0">Queda sin publicar. La foto se agrega después.</p>

        <button type="submit" class="btn btn-primary btn-lg mt-4" wire:loading.attr="disabled">Crear producto</button>
    </form>
</div>
