{{--
    El nombre en la letra del logo: CENTRO verde y DROGAS naranja sobre blanco,
    CENTRO blanco y DROGAS amarillo sobre verde. Es logotipo (WCAG no le exige
    contraste); por eso ese naranja y ese amarillo no se usan en otro texto.

    Uso: <x-marca.nombre /> · <x-marca.nombre sobre-verde class="fs-3" />
--}}
@props(['sobreVerde' => false])

<span {{ $attributes->class(['cd-marca', 'cd-marca--sobre-verde' => $sobreVerde]) }}><span class="cd-marca__centro">CENTRO</span><span class="cd-marca__drogas">DROGAS</span></span>
