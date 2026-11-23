@php
    use App\Modules\Catalogo\Importacion\CampoDeLista;

    $describe = fn (string $campo, ?string $ayuda = null): string => trim(($ayuda ?? '').($errors->has($campo) ? ' '.str_replace('.', '-', $campo).'-error' : ''));
@endphp

<div>
    <p class="text-secondary" style="max-width: 48rem">
        Suba la lista de un proveedor o la de su propio sistema, en Excel (.xlsx) o .csv, hasta 5 MB y 5 000 filas. Se importan
        <strong>productos y precios</strong>: las existencias entran por la <a href="{{ route('panel.inventario.recibir') }}">recepción</a>
        o por el inventario inicial, con su acta.
    </p>

    @if ($importacionId === null)
        <div class="cd-tarjeta" style="max-width: 36rem">
            <label for="archivo" class="form-label">Archivo de la lista</label>
            <input id="archivo" type="file" wire:model="archivo" accept=".xlsx,.csv"
                aria-describedby="{{ $describe('archivo', 'archivo-ayuda') }}" @error('archivo') aria-invalid="true" @enderror
                @class(['form-control', 'form-control-lg', 'is-invalid' => $errors->has('archivo')])>
            <div id="archivo-ayuda" class="form-text">Si su lista está en .xls (Excel 97-2003), ábrala en Excel y guárdela como .xlsx.</div>
            @error('archivo') <div id="archivo-error" class="invalid-feedback">{{ $message }}</div> @enderror
            <p class="mt-3 mb-0 text-secondary" wire:loading wire:target="archivo" role="status">Revisando el archivo…</p>
        </div>
    @else
        <div class="cd-tarjeta mb-4">
            <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                <p class="mb-0"><span class="text-secondary">Archivo:</span> <strong>{{ $nombreArchivo }}</strong></p>
                <button type="button" class="btn btn-outline-secondary ms-auto" wire:click="cancelar"
                    wire:confirm="¿Descartar esta lista? El archivo se borra del sistema.">Descartar y subir otra</button>
            </div>

            @error('archivo') <div class="cd-aviso cd-aviso--peligro mb-3" role="alert"><p>{{ $message }}</p></div> @enderror

            <div class="row g-3 mb-3" style="max-width: 40rem">
                @if (count($hojas) > 1)
                    <div class="col-sm-7">
                        <label for="hoja" class="form-label">Hoja</label>
                        <select id="hoja" wire:model.live="hoja"
                            @if ($describe('hoja') !== '') aria-describedby="{{ $describe('hoja') }}" aria-invalid="true" @endif
                            @class(['form-select', 'is-invalid' => $errors->has('hoja')])>
                            @foreach ($hojas as $opcion)
                                <option value="{{ $opcion }}">{{ $opcion }}</option>
                            @endforeach
                        </select>
                        @error('hoja') <div id="hoja-error" class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                @endif
                <div class="col-sm-5">
                    <label for="filaEncabezados" class="form-label">Fila de los encabezados</label>
                    <input id="filaEncabezados" type="number" min="1" max="20" inputmode="numeric" wire:model.live.debounce.500ms="filaEncabezados"
                        aria-describedby="{{ $describe('filaEncabezados', 'filaEncabezados-ayuda') }}" @error('filaEncabezados') aria-invalid="true" @enderror
                        @class(['form-control', 'is-invalid' => $errors->has('filaEncabezados')])>
                    <div id="filaEncabezados-ayuda" class="form-text">La fila donde dice «Código», «Descripción», «Precio»…</div>
                    @error('filaEncabezados') <div id="filaEncabezados-error" class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>

            @if ($columnas !== [])
                <h2 class="h5 mt-4">¿Qué columna es cada dato?</h2>
                <p class="text-secondary">Sugerimos algunas por su encabezado: revíselas. Lo que no esté en el archivo, déjelo en «No está».</p>

                <div class="row g-3" style="max-width: 56rem">
                    @foreach ($campos as $campo)
                        @php $clave = "mapeo.{$campo->value}"; $id = "mapeo-{$campo->value}"; @endphp
                        <div class="col-md-6" wire:key="campo-{{ $campo->value }}">
                            <label for="{{ $id }}" class="form-label">
                                {{ $campo->etiqueta() }}
                                @if ($campo === CampoDeLista::Precio) <span class="text-secondary fw-normal">(obligatorio)</span> @endif
                            </label>
                            <select id="{{ $id }}" wire:model.live="mapeo.{{ $campo->value }}"
                                @if ($describe($clave) !== '') aria-describedby="{{ $describe($clave) }}" aria-invalid="true" @endif
                                @class(['form-select', 'is-invalid' => $errors->has($clave)])>
                                <option value="">No está en el archivo</option>
                                @foreach ($columnas as $columna)
                                    <option value="{{ $columna['indice'] }}">
                                        {{ $columna['nombre'] }}@if ($columna['ejemplo'] !== '') — p. ej. «{{ $columna['ejemplo'] }}»@endif
                                    </option>
                                @endforeach
                            </select>
                            @error($clave) <div id="{{ $id }}-error" class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    @endforeach

                    <div class="col-md-6">
                        <label for="categoria" class="form-label">Categoría para las filas que no traen la suya <span class="text-secondary fw-normal">(opcional)</span></label>
                        <select id="categoria" wire:model.live="categoria"
                            aria-describedby="{{ $describe('categoria', 'categoria-ayuda') }}" @error('categoria') aria-invalid="true" @enderror
                            @class(['form-select', 'is-invalid' => $errors->has('categoria')])>
                            <option value="">Ninguna</option>
                            @foreach ($categorias as $opcion)
                                <option value="{{ $opcion->id }}">{{ $opcion->nombre }}</option>
                            @endforeach
                        </select>
                        <div id="categoria-ayuda" class="form-text">Los medicamentos no llevan categoría: se reconocen por su CUM.</div>
                        @error('categoria') <div id="categoria-error" class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="mt-4">
                    <button type="button" class="btn btn-primary btn-lg" wire:click="verVistaPrevia" wire:loading.attr="disabled" wire:target="verVistaPrevia">
                        Ver cómo quedaría
                    </button>
                </div>
            @endif
        </div>

        {{-- Siempre presente: al aparecer la vista previa, un lector de pantalla dice cuántas filas tienen errores. --}}
        <div role="status" aria-live="polite">
            @if ($vista !== null)
                @if ($vista['filas'] === [])
                    <div class="cd-aviso cd-aviso--atencion"><p>Debajo de la fila {{ $filaEncabezados }} no hay filas con datos en las columnas asignadas.</p></div>
                @elseif ($vista['conErrores'] === 0)
                    <div class="cd-aviso cd-aviso--exito mb-3"><p>Las primeras {{ count($vista['filas']) }} filas se leen bien.</p></div>
                @else
                    <div class="cd-aviso cd-aviso--atencion mb-3">
                        <p>De las primeras {{ count($vista['filas']) }} filas, {{ $vista['conErrores'] === 1 ? '1 tiene' : $vista['conErrores'].' tienen' }} errores. Esas no se importarían.</p>
                    </div>
                @endif
            @endif
        </div>

        @if ($vista !== null && $vista['filas'] !== [])
            <div class="cd-tarjeta p-0 overflow-auto">
                <table class="table mb-0">
                    <caption class="px-3">
                        Vista previa: las primeras {{ count($vista['filas']) }} filas con datos{{ $vista['hayMas'] ? '. La lista sigue después de estas.' : '.' }}
                    </caption>
                    <thead>
                        <tr>
                            <th scope="col">Fila</th>
                            @foreach ($asignados as $campo)
                                <th scope="col">{{ $campo->etiqueta() }}</th>
                            @endforeach
                            <th scope="col">Errores</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($vista['filas'] as $fila)
                            <tr wire:key="fila-{{ $fila['numero'] }}" @class(['table-danger' => $fila['errores'] !== []])>
                                <th scope="row">{{ $fila['numero'] }}</th>
                                @foreach ($asignados as $campo)
                                    <td @class(['text-danger fw-bold' => isset($fila['errores'][$campo->value])])>{{ $fila['celdas'][$campo->value] }}</td>
                                @endforeach
                                <td>
                                    @if ($fila['errores'] === [])
                                        <span class="text-secondary">—</span>
                                    @else
                                        <ul class="mb-0 ps-3">
                                            @foreach ($fila['errores'] as $dato => $mensaje)
                                                <li>@if ($dato !== 'fila')<strong>{{ CampoDeLista::from($dato)->etiqueta() }}:</strong>@endif {{ $mensaje }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-secondary">
                Qué haría cada fila (crear, activar, actualizar el precio o dejarla para revisar) y la importación de la lista completa llegan
                en los siguientes pasos de este sprint (HU-05.2 y HU-05.3). Por ahora, la vista previa sirve para revisar el archivo y el mapeo.
            </p>
        @endif
    @endif
</div>
