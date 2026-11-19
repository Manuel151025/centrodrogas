@php
    $etiquetas = ['estado_registro' => 'Registro sanitario', 'estado_cum' => 'Código CUM'];
    $motivos = [
        'inactivo' => 'el INVIMA lo marcó inactivo',
        'institucional' => 'ahora es de uso institucional',
        'muestra_medica' => 'ahora figura como muestra médica',
        'no_figura' => 'ya no aparece en el listado',
    ];
@endphp

<div>
    <p class="mb-4">Lo que cambió en el listado del INVIMA sobre productos que esta droguería vende. Lo que dejó de figurar ya no se recibe (el registro no cuenta como vigente). Si se puede seguir vendiendo un medicamento con el registro vencido o cancelado está pendiente de la asesoría legal: mientras tanto, decida usted si lo retira de la tienda.</p>

    @include('catalogo::partials.estado-importacion', ['importacion' => $importacion])

    <div role="status" aria-live="polite">
        @if ($aviso !== null) <div class="cd-aviso cd-aviso--exito mb-3"><p>{{ $aviso }}</p></div> @endif
    </div>
    @error('avisos') <div class="cd-aviso cd-aviso--atencion mb-4" role="alert"><p>{{ $message }}</p></div> @enderror

    @if ($avisos->isEmpty())
        <p class="text-secondary">No hay avisos pendientes.</p>
    @else
        <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
            <p class="mb-0">{{ $total === 1 ? 'Un aviso pendiente.' : "{$total} avisos pendientes." }}
                @if ($total > $avisos->count()) Se muestran los {{ $avisos->count() }} más recientes. @endif
            </p>
            <button type="button" class="btn btn-outline-primary" wire:click="enteradoDeTodos" wire:loading.attr="disabled"
                wire:confirm="¿Marcar como vistos todos los avisos pendientes?">Enterado de todos</button>
        </div>
        <ul class="list-unstyled d-grid gap-3">
            @foreach ($avisos as $item)
                <li class="cd-tarjeta" wire:key="aviso-{{ $item->id }}">
                    <p class="fw-bold mb-1">
                        @if ($item->producto && ! $item->producto->trashed())
                            <a href="{{ route('panel.productos.ficha', $item->producto_id) }}">{{ $item->maestro->nombre_comercial }}</a>
                        @else
                            {{ $item->maestro->nombre_comercial }} <span class="fw-normal text-secondary">(retirado del catálogo)</span>
                        @endif
                        <span class="fw-normal text-secondary">· CUM {{ $item->maestro->cum }}</span>
                    </p>
                    <p class="mb-2">
                        @if ($item->tipo === \App\Modules\Catalogo\Models\AvisoInvima::AUSENTE)
                            Ya no figura en el listado de medicamentos vigentes del INVIMA desde el {{ \Carbon\CarbonImmutable::parse($item->despues_json['ausente_desde'])->format('d/m/Y') }}: {{ $motivos[$item->despues_json['motivo'] ?? 'no_figura'] ?? $motivos['no_figura'] }}.
                        @else
                            @foreach ($etiquetas as $campo => $etiqueta)
                                @if (($item->antes_json[$campo] ?? null) !== ($item->despues_json[$campo] ?? null))
                                    {{ $etiqueta }}: de «{{ $item->antes_json[$campo] ?? 'sin dato' }}» a «{{ $item->despues_json[$campo] ?? 'sin dato' }}».
                                @endif
                            @endforeach
                        @endif
                        <span class="text-secondary">Importado el {{ $item->created_at->locale('es')->translatedFormat('d/m/Y g:i a') }}.</span>
                    </p>
                    <button type="button" class="btn btn-outline-primary" wire:click="enterado({{ $item->id }})" wire:loading.attr="disabled">
                        Enterado<span class="visually-hidden">: {{ $item->maestro->nombre_comercial }}</span>
                    </button>
                </li>
            @endforeach
        </ul>
    @endif
</div>
