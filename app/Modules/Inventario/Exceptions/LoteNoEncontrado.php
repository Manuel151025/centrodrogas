<?php

namespace App\Modules\Inventario\Exceptions;

use DomainException;

final class LoteNoEncontrado extends DomainException
{
    public static function numero(int $productoId, string $numeroLote): self
    {
        return new self("El producto #{$productoId} no tiene ningún lote {$numeroLote} en esta droguería.");
    }
}
