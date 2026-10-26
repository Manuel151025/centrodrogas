<?php

namespace App\Modules\Identidad\Exceptions;

use DomainException;

/** Un número de documento sin su tipo no identifica a nadie: la misma cifra puede ser CC o CE. */
final class DocumentoIncompleto extends DomainException
{
    public static function sinTipo(): self
    {
        return new self('El número de documento necesita su tipo: la misma cifra puede ser una cédula de ciudadanía o una de extranjería.');
    }
}
