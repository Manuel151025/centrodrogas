<?php

namespace App\Modules\Identidad\Exceptions;

use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use DomainException;

/** RF02-04: alguien sin registro sanitario vigente iba a quedar con formulas.validar. */
final class RegistroSanitarioRequerido extends DomainException
{
    public static function para(User $usuario): self
    {
        return new self(
            "El usuario #{$usuario->id} no tiene registro sanitario vigente: "
            .'no puede tener el permiso '.PersonalSanitario::PERMISO_EXCLUSIVO.'.'
        );
    }
}
