<?php

namespace App\Modules\Catalogo\Exceptions;

use DomainException;

/**
 * Un medicamento no se puede activar así (HU-04.1). `campo` dice a qué dato
 * del formulario corresponde; `productoId`, el producto que ya existe.
 */
final class ActivacionRechazada extends DomainException
{
    private function __construct(string $mensaje, public readonly string $campo, public readonly ?int $productoId = null)
    {
        parent::__construct($mensaje);
    }

    public static function precioInvalido(): self
    {
        return new self('Escribe el precio de venta en pesos, mayor que cero, con hasta dos decimales (por ejemplo, 9800 o 9800,50).', 'precio');
    }

    public static function superaElMaximo(string $precio, string $maximo): self
    {
        return new self("El precio ({$precio}) supera el precio máximo regulado de este medicamento ({$maximo}).", 'precio');
    }

    public static function yaActivo(int $productoId): self
    {
        return new self('Este medicamento ya está activo en la droguería.', 'maestro', $productoId);
    }
}
