<?php

namespace App\Modules\Identidad\Exceptions;

use DomainException;

/** La cuenta de administrador no se creó. Ningún mensaje incluye la contraseña. */
final class AdministradorRechazado extends DomainException
{
    /**
     * Longitud mínima de la contraseña del administrador. Cuando llegue el
     * registro de clientes (M01), las dos reglas pasan a una sola política de
     * contraseñas.
     */
    public const LONGITUD_MINIMA = 12;

    public static function contrasenaCorta(): self
    {
        return new self('La contraseña del administrador necesita al menos '.self::LONGITUD_MINIMA.' caracteres.');
    }

    public static function correoExistente(string $email): self
    {
        return new self("Ya existe una cuenta con el correo {$email}. Este comando no cambia contraseñas existentes.");
    }

    public static function datoInvalido(string $campo): self
    {
        return new self("El {$campo} del administrador falta o no es válido.");
    }

    public static function sinRoles(): self
    {
        return new self('Faltan los roles base: corre primero php artisan db:seed.');
    }

    public static function yaHayAdministrador(): self
    {
        return new self('Esta droguería ya tiene administrador. Para crear otro, usa --adicional: el siguiente debería crearlo un administrador desde el panel (RF01-08).');
    }
}
