<?php

namespace App\Modules\Inventario\Exceptions;

use DomainException;

/** R06: no hay unidades vendibles suficientes. No se descontó nada. */
final class StockInsuficiente extends DomainException
{
    public static function para(int $productoId, int $pedidas, int $vendibles): self
    {
        return new self("Del producto #{$productoId} se pidieron {$pedidas} unidades y solo hay {$vendibles} vendibles. No se descontó nada.");
    }
}
