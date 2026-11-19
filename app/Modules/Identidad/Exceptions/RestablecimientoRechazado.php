<?php

namespace App\Modules\Identidad\Exceptions;

use DomainException;

/** No se cambió la contraseña desde la terminal (doc 11). */
final class RestablecimientoRechazado extends DomainException
{
    public static function contrasenaCorta(): self
    {
        return new self('La contraseña necesita al menos '.AdministradorRechazado::LONGITUD_MINIMA.' caracteres. No se cambió nada.');
    }

    public static function sinCuenta(): self
    {
        return new self('No hay ninguna cuenta con ese correo en esta droguería. No se cambió nada.');
    }
}
