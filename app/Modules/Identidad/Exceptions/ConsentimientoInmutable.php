<?php

namespace App\Modules\Identidad\Exceptions;

use LogicException;

final class ConsentimientoInmutable extends LogicException
{
    /** @param  list<string>  $campos */
    public static function alModificar(array $campos): self
    {
        return new self(
            'La evidencia de un consentimiento no se modifica ('.implode(', ', $campos).'): '
            .'lo único que se registra después es su revocación.'
        );
    }

    public static function alBorrar(): self
    {
        return new self('Un consentimiento no se borra: se revoca.');
    }
}
