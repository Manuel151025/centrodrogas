<?php

namespace App\Modules\Catalogo\Contracts;

/**
 * La respuesta a un código leído (HU-03.4). `codigo` viene como se lee en la
 * caja (sin ceros de relleno); `producto`, solo si el estado es Producto;
 * `descripcion`, el mensaje para la persona en NoDisponible e Invalido.
 */
final readonly class ResultadoDeCodigo
{
    public function __construct(
        public EstadoDeCodigo $estado,
        public ?string $codigo = null,
        public ?ProductoCatalogo $producto = null,
        public ?string $descripcion = null,
    ) {}
}
