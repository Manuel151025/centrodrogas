{{-- El estado de autorización en palabras (el color nunca es la única señal). La regla es del modelo. --}}
@php($vence = $proveedor->autorizacion_vence?->format('d/m/Y'))
@switch($proveedor->estadoAutorizacionEn($hoy))
    @case(\App\Modules\Inventario\Enums\EstadoAutorizacion::Vigente)
        <span class="cd-etiqueta cd-etiqueta--formula">Autorizado{{ $vence ? " hasta el {$vence}" : '' }}</span>
        @break
    @case(\App\Modules\Inventario\Enums\EstadoAutorizacion::Vencida)
        <span class="cd-etiqueta cd-etiqueta--peligro">Autorización vencida el {{ $vence }}</span>
        @break
    @case(\App\Modules\Inventario\Enums\EstadoAutorizacion::Inactivo)
        <span class="cd-etiqueta cd-etiqueta--atencion">Inactivo: no se le recibe</span>
        @break
    @default
        <span class="cd-etiqueta cd-etiqueta--atencion">Sin autorizar</span>
@endswitch
