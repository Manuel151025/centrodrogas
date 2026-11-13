<?php

namespace App\Modules\Identidad\Exceptions;

use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use DomainException;

/** RF02-04: alguien sin registro sanitario vigente iba a quedar con un permiso que lo exige. */
final class RegistroSanitarioRequerido extends DomainException
{
    public static function para(User $usuario): self
    {
        return new self(
            "El usuario #{$usuario->id} no tiene registro sanitario vigente: "
            .'no puede tener los permisos '.implode(' ni ', PersonalSanitario::PERMISOS_EXCLUSIVOS).'.'
        );
    }
}
