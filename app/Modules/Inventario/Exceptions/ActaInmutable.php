<?php

namespace App\Modules\Inventario\Exceptions;

use LogicException;

/** Un acta de recepción no se corrige ni se borra: se hace otra (regla 8). */
final class ActaInmutable extends LogicException
{
    public static function alModificar(): self
    {
        return new self('Un acta de recepción no se modifica: si algo quedó mal, se hace otra.');
    }

    public static function alBorrar(): self
    {
        return new self('Un acta de recepción no se borra.');
    }
}
