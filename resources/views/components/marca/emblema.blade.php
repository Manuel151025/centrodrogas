{{--
    El emblema de Centrodrogas (logo B, aprobado por el propietario): la figura
    con los brazos abiertos dentro del círculo del letrero.

    Uso: <x-marca.emblema :tamano="44" />
    - sobreVerde: el aro pasa a lima para separarse del fondo verde.
    - Es decorativo cuando va junto al nombre (aria-hidden); si va solo, pasar
      etiqueta="Centrodrogas" para que tenga nombre accesible.
--}}
@props(['tamano' => 44, 'sobreVerde' => false, 'etiqueta' => null])

<svg width="{{ $tamano }}" height="{{ $tamano }}" viewBox="0 0 120 120"
    @if ($etiqueta) role="img" aria-label="{{ $etiqueta }}" @else aria-hidden="true" @endif
    {{ $attributes }}>
    <circle cx="60" cy="60" r="55" fill="#FFFFFF" stroke="{{ $sobreVerde ? 'var(--cd-lima)' : 'var(--cd-verde)' }}" stroke-width="9"/>
    <circle cx="68" cy="32" r="11" fill="var(--cd-lima)"/>
    <path d="M36 92 C 52 70, 70 62, 92 50" fill="none" stroke="var(--cd-verde)" stroke-width="15" stroke-linecap="round"/>
    <path d="M30 50 C 52 54, 64 72, 66 94" fill="none" stroke="var(--cd-lima)" stroke-width="15" stroke-linecap="round"/>
</svg>
