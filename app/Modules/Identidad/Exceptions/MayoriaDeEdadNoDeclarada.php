<?php

namespace App\Modules\Identidad\Exceptions;

use DomainException;

/** Un cliente iba a abrir cuenta sin declarar que es mayor de edad. */
final class MayoriaDeEdadNoDeclarada extends DomainException
{
    public static function alRegistrarse(): self
    {
        return new self('Para abrir una cuenta hay que declarar que se es mayor de 18 años.');
    }
}
