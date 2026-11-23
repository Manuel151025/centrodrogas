@php
    use App\Modules\Catalogo\Enums\AccionDeFila;
    use App\Modules\Catalogo\Enums\EstadoImportacion;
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
            @if ($proveedores !== [])
                <label for="proveedor" class="form-label">¿De qué proveedor es la lista?</label>
                <select id="proveedor" wire:model="proveedor" aria-describedby="{{ $describe('proveedor', 'proveedor-ayuda') }}"
                    @error('proveedor') aria-invalid="true" @enderror
                    @class(['form-select', 'form-select-lg', 'is-invalid' => $errors->has('proveedor')])>
                    <option value="">No es de un proveedor, o no lo sé</option>
                    @foreach ($proveedores as $id => $nombre)
                        <option value="{{ $id }}">{{ $nombre }}</option>
                    @endforeach
                </select>
                <div id="proveedor-ayuda" class="form-text mb-3">Si lo elige, la próxima lista de ese proveedor llegará con las columnas ya asignadas.</div>
                @error('proveedor') <div id="proveedor-error" class="invalid-feedback d-block mb-3">{{ $message }}</div> @enderror
            @endif
            <label for="archivo" class="form-label">Archivo de la lista</label>
            <input id="archivo" type="file" wire:model="archivo" accept=".xlsx,.csv"
                aria-describedby="{{ $describe('archivo', 'archivo-ayuda') }}" @error('archivo') aria-invalid="true" @enderror
                @class(['form-control', 'form-control-lg', 'is-invalid' => $errors->has('archivo')])>
            <div id="archivo-ayuda" class="form-text">Si su lista está en .xls (Excel 97-2003), ábrala en Excel y guárdela como .xlsx.</div>
            @error('archivo') <div id="archivo-error" class="invalid-feedback">{{ $message }}</div> @enderror
            <p class="mt-3 mb-0 text-secondary" wire:loading wire:target="archivo" role="status">Revisando el archivo…</p>
        </div>

        @if ($recientes->isNotEmpty())
            <section class="mt-4" aria-labelledby="recientes-titulo" style="max-width: 48rem">
                <h2 id="recientes-titulo" class="h5">Listas recientes</h2>
                <p class="text-secondary">Para seguir con una lista o descargar el reporte de una importada.</p>
                <ul class="list-unstyled mb-0">
                    @foreach ($recientes as $reciente)
                        <li class="d-flex flex-wrap align-items-center gap-2 py-2 border-bottom" wire:key="reciente-{{ $reciente->id }}">
                            <a href="{{ route('panel.productos.importar', ['lista' => $reciente->id]) }}" class="fw-bold">{{ $reciente->archivo_nombre }}</a>
                            <span class="text-secondary">· {{ implode(' · ', array_filter([$reciente->proveedor_id === null ? null : ($nombresDeProveedores[$reciente->proveedor_id] ?? null), $reciente->estado->etiqueta(), $reciente->updated_at->locale('es')->translatedFormat('d/m/Y g:i a')])) }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @elseif ($enImportacion)
        {{-- HU-05.3 y HU-05.4: la lista se está importando, ya se importó, se está deshaciendo o se deshizo. --}}
        @php
            $titulo = match ($estado) {
                EstadoImportacion::Importando => 'Importando la lista',
                EstadoImportacion::Importada => 'Lista importada',
                EstadoImportacion::Deshaciendo => 'Deshaciendo la importación',
                default => 'Importación deshecha',
            };
            $trabajando = in_array($estado, [EstadoImportacion::Importando, EstadoImportacion::Deshaciendo], true);
        @endphp
        <section class="cd-tarjeta" aria-labelledby="importacion-titulo" @if ($trabajando) wire:poll.2s @endif>
            <h2 id="importacion-titulo" class="h5">{{ $titulo }}</h2>
            <p><span class="text-secondary">Archivo:</span> <strong>{{ $nombreArchivo }}</strong>
                @if ($nombreProveedor !== '') <span class="text-secondary ms-3">Proveedor:</span> <strong>{{ $nombreProveedor }}</strong> @endif
            </p>

            <p class="visually-hidden" role="status" aria-live="polite">{{ $titulo }}.</p>

            @if ($estado === EstadoImportacion::Importando)
                @if ($errorImportacion !== null)
                    <div class="cd-aviso cd-aviso--peligro mb-3" role="alert"><p>{{ $errorImportacion }}</p></div>
                    <button type="button" class="btn btn-primary btn-lg" wire:click="importar" wire:loading.attr="disabled" wire:target="importar">Reanudar la importación</button>
                @else
                    <label for="avance-importacion" class="form-label mb-1">
                        {{ number_format($filasConResultado, 0, ',', '.') }} de {{ number_format($totalFilas, 0, ',', '.') }} filas importadas
                    </label>
                    <progress id="avance-importacion" class="w-100" max="{{ max(1, $totalFilas) }}" value="{{ $filasConResultado }}"></progress>
                    <p class="text-secondary mt-2 mb-0">Puede cerrar esta pantalla: la lista se sigue importando. La encuentra después en «Listas recientes», al entrar a importar.</p>
                @endif
                @error('importar') <div class="text-danger mt-2" role="alert">{{ $message }}</div> @enderror
            @elseif ($estado === EstadoImportacion::Deshaciendo)
                @if ($errorDeshacer !== null)
                    <div class="cd-aviso cd-aviso--peligro mb-3" role="alert"><p>{{ $errorDeshacer }}</p></div>
                    <button type="button" class="btn btn-primary btn-lg" wire:click="deshacer" wire:loading.attr="disabled" wire:target="deshacer">Reanudar</button>
                @else
                    <label for="avance-deshacer" class="form-label mb-1">
                        {{ number_format($deshacer['deshechas'] + $deshacer['noSePudo'], 0, ',', '.') }} de {{ number_format($deshacer['total'], 0, ',', '.') }} filas revisadas
                    </label>
                    <progress id="avance-deshacer" class="w-100" max="{{ max(1, $deshacer['total']) }}" value="{{ $deshacer['deshechas'] + $deshacer['noSePudo'] }}"></progress>
                    <p class="text-secondary mt-2 mb-0">Puede cerrar esta pantalla: se sigue deshaciendo.</p>
                @endif
                @error('deshacer') <div class="text-danger mt-2" role="alert">{{ $message }}</div> @enderror
            @else
                @if ($estado === EstadoImportacion::Deshecha)
                    <div class="cd-aviso mb-3">
                        <p class="mb-0">
                            @if ($deshacer['deshechas'] === 0)
                                No se deshizo ninguna fila.
                            @else
                                Se deshizo lo que la importación hizo en {{ $deshacer['deshechas'] }} {{ $deshacer['deshechas'] === 1 ? 'fila' : 'filas' }}.
                            @endif
                            @if ($deshacer['noSePudo'] > 0)
                                <strong>{{ $deshacer['noSePudo'] === 1 ? '1 fila no se pudo deshacer' : $deshacer['noSePudo'].' filas no se pudieron deshacer' }}</strong>: el reporte dice por qué.
                            @endif
                        </p>
                    </div>
                @endif
                <table class="table mb-3" style="max-width: 36rem">
                    <caption>{{ $estado === EstadoImportacion::Deshecha ? 'Lo que había hecho la importación, antes de deshacerla' : 'Lo que hizo la importación' }}</caption>
                    <tbody>
                        <tr><th scope="row" class="fw-normal">Productos creados</th><td class="text-end fw-bold">{{ $importacion['creados'] }}</td></tr>
                        <tr><th scope="row" class="fw-normal">Medicamentos activados</th><td class="text-end fw-bold">{{ $importacion['activados'] }}</td></tr>
                        <tr><th scope="row" class="fw-normal">Precios cambiados</th><td class="text-end fw-bold">{{ $importacion['preciosCambiados'] }}</td></tr>
                        <tr><th scope="row" class="fw-normal">Sin cambios</th><td class="text-end fw-bold">{{ $importacion['porResultado']['ignorada'] }}</td></tr>
                        <tr><th scope="row" class="fw-normal">No se pudieron importar</th><td class="text-end fw-bold">{{ $importacion['porResultado']['fallo'] }}</td></tr>
                        <tr><th scope="row" class="fw-normal">Sin resolver: no se importaron</th><td class="text-end fw-bold">{{ $importacion['porResultado']['sin_resolver'] }}</td></tr>
                    </tbody>
                </table>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-primary btn-lg" wire:click="descargarReporte" wire:loading.attr="disabled" wire:target="descargarReporte">Descargar el reporte (Excel)</button>
                    <a href="{{ route('panel.productos.importar') }}" class="btn btn-outline-primary btn-lg">Importar otra lista</a>
                </div>
                <p class="text-secondary mt-3 mb-0">El reporte trae primero las filas que no se importaron{{ $estado === EstadoImportacion::Deshecha ? ' o no se pudieron deshacer' : '' }}, con su número en el archivo y el motivo.</p>

                @if ($puedeDeshacer)
                    <div class="border-top pt-3 mt-4">
                        <h3 class="h6">¿Se equivocó de archivo o de columnas?</h3>
                        <p class="mb-2">
                            Puede deshacer esta importación hasta el {{ $plazoParaDeshacer->locale('es')->translatedFormat('d/m/Y g:i a') }}:
                            los productos que creó se retiran, los precios que cambió vuelven al anterior y los códigos de barras que asoció se quitan.
                            Lo que ya tuvo inventario o alguien cambió después no se toca.
                        </p>
                        <button type="button" class="btn btn-outline-danger btn-lg" wire:click="deshacer" wire:loading.attr="disabled" wire:target="deshacer"
                            wire:confirm="¿Deshacer la importación de {{ $nombreArchivo }}? Los productos que creó se retiran y los precios vuelven al anterior.">Deshacer la importación</button>
                        @error('deshacer') <div class="text-danger mt-2" role="alert">{{ $message }}</div> @enderror
                    </div>
                @endif
            @endif
        </section>
    @else
        <div class="cd-tarjeta mb-4">
            <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                <p class="mb-0"><span class="text-secondary">Archivo:</span> <strong>{{ $nombreArchivo }}</strong></p>
                @if ($proveedores !== [])
                    <div class="d-flex align-items-center gap-2">
                        <label for="proveedor-lista" class="text-secondary mb-0">Proveedor:</label>
                        <select id="proveedor-lista" wire:model.live="proveedor" style="max-width: 18rem"
                            @if ($errors->has('proveedor')) aria-invalid="true" aria-describedby="proveedor-lista-error" @endif
                            @class(['form-select', 'is-invalid' => $errors->has('proveedor')])>
                            <option value="">Ninguno</option>
                            @foreach ($proveedores as $id => $nombre)
                                <option value="{{ $id }}">{{ $nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                @elseif ($nombreProveedor !== '')
                    <p class="mb-0"><span class="text-secondary">Proveedor:</span> <strong>{{ $nombreProveedor }}</strong></p>
                @endif
                <button type="button" class="btn btn-outline-secondary ms-auto" wire:click="cancelar"
                    wire:confirm="¿Descartar esta lista? El archivo se borra del sistema.">Descartar y subir otra</button>
            </div>

            @error('archivo') <div class="cd-aviso cd-aviso--peligro mb-3" role="alert"><p>{{ $message }}</p></div> @enderror
            @if ($importacionId !== null)
                @error('proveedor') <div id="proveedor-lista-error" class="text-danger mb-3" role="alert">{{ $message }}</div> @enderror
            @endif

            @if ($plantilla !== null)
                {{-- HU-05.5: las columnas de la última lista de este proveedor. --}}
                <div class="cd-aviso mb-3">
                    @php
                        $donde = ($plantilla['hoja'] !== null ? 'hoja «'.$plantilla['hoja'].'», ' : '').'encabezados en la fila '.$plantilla['fila'];
                    @endphp
                    @if ($plantilla['completa'])
                        <p>Las columnas se asignaron como en la última lista de {{ $plantilla['proveedor'] }} ({{ $donde }}). Revise la vista previa antes de seguir.</p>
                    @else
                        <p class="mb-2">Se usaron las columnas de la última lista de {{ $plantilla['proveedor'] }} ({{ $donde }}), pero este archivo cambió. Revise:</p>
                        <ul class="mb-0">
                            @if ($plantilla['aviso'] !== null)
                                <li>{{ $plantilla['aviso'] }}</li>
                            @endif
                            @if ($plantilla['hojaFalta'] !== null)
                                <li>La hoja «{{ $plantilla['hojaFalta'] }}» ya no está en el libro: se abrió «{{ $hoja }}». Elija la hoja correcta.</li>
                            @endif
                            @foreach ($plantilla['faltan'] as $dato => $mensaje)
                                <li><strong>{{ $dato }}</strong>: {{ $mensaje }}</li>
                            @endforeach
                            @if ($plantilla['desaparecidas'] !== [])
                                <li>Ya no vienen estas columnas: {{ implode(', ', array_map(fn ($e) => '«'.$e.'»', $plantilla['desaparecidas'])) }}. Revise que los datos sigan donde deben.</li>
                            @endif
                            @if ($plantilla['nuevas'] !== [])
                                <li>Columnas nuevas en esta lista: {{ implode(', ', array_map(fn ($e) => '«'.$e.'»', $plantilla['nuevas'])) }}. Asígnelas si traen alguno de los datos.</li>
                            @endif
                            @if ($plantilla['categoriaPerdida'] !== null)
                                <li>La categoría por defecto de la lista anterior («{{ $plantilla['categoriaPerdida'] }}») ya no se puede usar: elija otra.</li>
                            @endif
                        </ul>
                    @endif
                </div>
            @endif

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
                @if ($plantilla === null)
                    <p class="text-secondary">Sugerimos algunas por su encabezado: revíselas. Lo que no esté en el archivo, déjelo en «No está».</p>
                @endif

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
                    @if ($estado === EstadoImportacion::Analizando)
                        <p class="text-secondary mb-0">Mientras se analiza la lista, el mapeo no se puede cambiar.</p>
                    @else
                        @if ($estado === EstadoImportacion::Analizada)
                            <p class="text-secondary">Si cambia el mapeo y vuelve a ver cómo quedaría, el análisis de abajo se descarta y hay que analizar otra vez.</p>
                        @endif
                        <button type="button" class="btn btn-primary btn-lg" wire:click="verVistaPrevia" wire:loading.attr="disabled" wire:target="verVistaPrevia">
                            Ver cómo quedaría
                        </button>
                    @endif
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
        @endif

        {{-- HU-05.2: qué haría cada fila de la lista completa. --}}
        @if ($vista !== null || in_array($estado, [EstadoImportacion::Analizando, EstadoImportacion::Analizada, EstadoImportacion::Fallida], true))
            <section class="cd-tarjeta mt-4" aria-labelledby="analisis-titulo">
                <h2 id="analisis-titulo" class="h5">Qué haría cada fila</h2>

                {{-- Siempre presente y con un texto que cambia poco: anuncia el comienzo y el final, no cada avance. --}}
                <p class="visually-hidden" role="status" aria-live="polite">
                    {{ match ($estado) { EstadoImportacion::Analizando => 'Analizando la lista.', EstadoImportacion::Analizada => 'Análisis terminado.', EstadoImportacion::Fallida => 'El análisis no terminó.', default => '' } }}
                </p>

                @if ($estado === EstadoImportacion::Analizando)
                    <div wire:poll.2s>
                        <label for="avance-analisis" class="form-label mb-1">Analizando la lista: {{ number_format($filasAnalizadas, 0, ',', '.') }} filas revisadas</label>
                        <progress id="avance-analisis" class="w-100" aria-describedby="avance-ayuda"></progress>
                        <p id="avance-ayuda" class="text-secondary mt-2 mb-0">Puede ir a otra pantalla y volver: esta página guarda la lista en su dirección.</p>
                    </div>
                @elseif ($estado === EstadoImportacion::Fallida)
                    <div class="cd-aviso cd-aviso--peligro mb-3" role="alert"><p>{{ $errorAnalisis }}</p></div>
                    <button type="button" class="btn btn-primary btn-lg" wire:click="analizar">Analizar otra vez</button>
                @elseif ($estado === EstadoImportacion::Analizada && $resumen !== null)
                    <table class="table mb-4" style="max-width: 36rem">
                        <caption>Las {{ number_format(array_sum($resumen['porAccion']), 0, ',', '.') }} filas con datos de la lista</caption>
                        <tbody>
                            @foreach ($acciones as $accion)
                                @if ($resumen['porAccion'][$accion->value] > 0)
                                    <tr wire:key="resumen-{{ $accion->value }}">
                                        <th scope="row" class="fw-normal">{{ $accion === AccionDeFila::Actualizar && $duplicados === 'ignorar' ? 'Ya existe: se deja con su precio' : $accion->etiqueta() }}</th>
                                        <td class="text-end fw-bold">{{ number_format($resumen['porAccion'][$accion->value], 0, ',', '.') }}</td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>

                    @if ($resumen['porAccion']['actualizar'] > 0)
                        <fieldset class="mb-4">
                            <legend class="h6">
                                {{ $resumen['porAccion']['actualizar'] === 1 ? '1 producto ya existe' : $resumen['porAccion']['actualizar'].' productos ya existen' }}
                                con otro precio en la lista: {{ $resumen['suben'] }} {{ $resumen['suben'] === 1 ? 'sube' : 'suben' }} y {{ $resumen['bajan'] }} {{ $resumen['bajan'] === 1 ? 'baja' : 'bajan' }}.
                                ¿Qué hacer con ellos?
                            </legend>
                            @foreach ($decisiones as $decision)
                                <div class="form-check" wire:key="duplicados-{{ $decision->value }}">
                                    <input id="duplicados-{{ $decision->value }}" type="radio" class="form-check-input" name="duplicados"
                                        value="{{ $decision->value }}" wire:model.live="duplicados">
                                    <label for="duplicados-{{ $decision->value }}" class="form-check-label">{{ $decision->etiqueta() }}</label>
                                </div>
                            @endforeach
                            @error('duplicados') <div class="text-danger mt-2" role="alert">{{ $message }}</div> @enderror
                        </fieldset>
                    @endif

                    @if ($enRevision->isNotEmpty())
                        <h3 class="h6 mt-4">Para revisar: podrían ser medicamentos</h3>
                        <p class="text-secondary">
                            Un medicamento no se crea como producto de la tienda: se exhibiría sin las reglas de los medicamentos. Diga qué es cada uno.
                        </p>
                        @foreach ($enRevision as $fila)
                            <div class="border rounded p-3 mb-3" wire:key="revision-{{ $fila->id }}">
                                <p class="mb-1"><strong>Fila {{ $fila->numero }}:</strong> {{ $fila->valores['nombre'] ?? '' }}
                                    @if (! empty($fila->valores['marca'])) · {{ $fila->valores['marca'] }} @endif</p>
                                <p class="text-secondary mb-2">{{ $fila->motivo }}</p>
                                @if (! empty($fila->parecidos))
                                    <fieldset>
                                        <legend class="form-label">¿Es uno de estos medicamentos?</legend>
                                        @foreach ($fila->parecidos as $parecido)
                                            <div class="form-check" wire:key="revision-{{ $fila->id }}-{{ $parecido['id'] }}">
                                                <input id="eleccion-{{ $fila->id }}-{{ $parecido['id'] }}" type="radio" class="form-check-input"
                                                    name="eleccion-{{ $fila->id }}" value="{{ $parecido['id'] }}" wire:model.live="eleccion.{{ $fila->id }}">
                                                <label for="eleccion-{{ $fila->id }}-{{ $parecido['id'] }}" class="form-check-label">
                                                    {{ $parecido['nombre'] }} · {{ \Illuminate\Support\Str::limit($parecido['principio_activo'], 60) }} · CUM {{ $parecido['cum'] }}
                                                </label>
                                            </div>
                                        @endforeach
                                    </fieldset>
                                    <button type="button" class="btn btn-outline-primary mt-2" wire:click="resolver({{ $fila->id }}, 'maestro')"
                                        @disabled(empty($eleccion[$fila->id]))>Es el medicamento elegido</button>
                                @endif
                                <div class="row g-2 align-items-end mt-2" style="max-width: 36rem">
                                    <div class="col-sm-7">
                                        <label for="cum-otro-{{ $fila->id }}" class="form-label">{{ empty($fila->parecidos) ? 'Si es un medicamento, su CUM' : 'Si es otro medicamento, su CUM' }}</label>
                                        <input id="cum-otro-{{ $fila->id }}" type="text" inputmode="numeric" class="form-control" placeholder="20077715-1"
                                            wire:model="cumOtro.{{ $fila->id }}" autocomplete="off"
                                            @error("revision.{$fila->id}") aria-describedby="revision-{{ $fila->id }}-error" aria-invalid="true" @enderror>
                                    </div>
                                    <div class="col-sm-5">
                                        <button type="button" class="btn btn-outline-primary w-100" wire:click="resolver({{ $fila->id }}, 'cum')">Es este medicamento</button>
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-2 mt-3">
                                    <button type="button" class="btn btn-outline-secondary" wire:click="resolver({{ $fila->id }}, 'no_es_medicamento')"
                                        wire:confirm="¿Confirma que «{{ $fila->valores['nombre'] ?? '' }}» no es un medicamento? Se creará como producto de la tienda, y su confirmación quedará en la bitácora a su nombre.">No es un medicamento: crearlo como producto</button>
                                    <button type="button" class="btn btn-link" wire:click="resolver({{ $fila->id }}, 'omitir')">No importarla</button>
                                </div>
                                @error("revision.{$fila->id}") <div id="revision-{{ $fila->id }}-error" class="text-danger mt-2" role="alert">{{ $message }}</div> @enderror
                            </div>
                        @endforeach
                        @if ($resumen['porAccion']['revisar'] > $filasPorLista)
                            <p class="text-secondary">Se muestran las primeras {{ $filasPorLista }}: al resolverlas aparecen las siguientes.</p>
                        @endif
                    @endif

                    @if ($conError->isNotEmpty())
                        <h3 class="h6 mt-4">Con error: no se importarían</h3>
                        <div class="overflow-auto">
                            <table class="table table-sm">
                                <thead><tr><th scope="col">Fila</th><th scope="col">Producto</th><th scope="col">Motivo</th></tr></thead>
                                <tbody>
                                    @foreach ($conError as $fila)
                                        <tr wire:key="error-{{ $fila->id }}">
                                            <th scope="row">{{ $fila->numero }}</th>
                                            <td>{{ ($fila->originales['nombre'] ?? '') ?: (($fila->originales['codigo_barras'] ?? '') ?: ($fila->originales['cum'] ?? '')) }}</td>
                                            <td>
                                                <ul class="mb-0 ps-3">
                                                    @foreach ($fila->errores ?? [] as $dato => $mensaje)
                                                        <li>@if ($dato !== 'fila')<strong>{{ CampoDeLista::from($dato)->etiqueta() }}:</strong>@endif {{ $mensaje }}</li>
                                                    @endforeach
                                                </ul>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if ($resumen['porAccion']['error'] > $filasPorLista)
                            <p class="text-secondary">Se muestran las primeras {{ $filasPorLista }}. Al importar, el reporte trae todas.</p>
                        @endif
                    @endif

                    <div class="border-top pt-3 mt-4">
                        <p class="mb-2">
                            Al importar se crean, activan y actualizan los productos como dice el resumen, con las mismas reglas del panel.
                            @if ($resumen['porAccion']['revisar'] === 1)
                                <strong>La fila sin resolver no se importa.</strong>
                            @elseif ($resumen['porAccion']['revisar'] > 1)
                                <strong>Las {{ $resumen['porAccion']['revisar'] }} filas sin resolver no se importan.</strong>
                            @endif
                            Las existencias no: entran por la recepción o el inventario inicial.
                        </p>
                        <button type="button" class="btn btn-primary btn-lg" wire:click="importar" wire:loading.attr="disabled" wire:target="importar"
                            wire:confirm="¿Importar la lista? Productos nuevos: {{ $resumen['porAccion']['crear'] }}. Medicamentos que se activan: {{ $resumen['porAccion']['activar'] }}. {{ $duplicados === 'ignorar' ? 'Los que ya existen se dejan con su precio.' : 'Precios que cambian: '.$resumen['porAccion']['actualizar'].'.' }}">Importar la lista</button>
                        @error('importar') <div class="text-danger mt-2" role="alert">{{ $message }}</div> @enderror
                    </div>
                @else
                    <p>Cuando la vista previa se vea bien, analice la lista completa: se revisa cada fila contra el maestro y los productos que ya existen, sin cambiar nada todavía.</p>
                    @error('mapeo') <div class="cd-aviso cd-aviso--peligro mb-3" role="alert"><p>{{ $message }}</p></div> @enderror
                    <button type="button" class="btn btn-primary btn-lg" wire:click="analizar" wire:loading.attr="disabled" wire:target="analizar">Analizar la lista completa</button>
                @endif
            </section>
        @endif
    @endif
</div>
