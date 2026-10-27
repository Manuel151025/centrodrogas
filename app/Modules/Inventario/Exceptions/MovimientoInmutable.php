<?php

namespace App\Modules\Inventario\Exceptions;

use LogicException;

final class MovimientoInmutable extends LogicException
{
    public static function alModificar(): self
    {
        return new self('Un movimiento de inventario no se modifica: se corrige con un movimiento nuevo.');
    }

    public static function alBorrar(): self
    {
        return new self('Un movimiento de inventario no se borra.');
    }

    public static function descuadrado(int $anterior, int $cantidad, int $nuevo): self
    {
        return new self("El movimiento no cuadra: saldo anterior {$anterior}, cantidad {$cantidad}, saldo nuevo {$nuevo}.");
    }
}
