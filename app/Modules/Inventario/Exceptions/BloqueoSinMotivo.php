<?php

namespace App\Modules\Inventario\Exceptions;

use DomainException;

final class BloqueoSinMotivo extends DomainException
{
    public static function crear(): self
    {
        return new self('Bloquear un lote exige decir por qué: la alerta sanitaria, la avería o la cuarentena.');
    }
}
