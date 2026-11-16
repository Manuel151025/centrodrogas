<?php

namespace App\Modules\Inventario\Exceptions;

use DomainException;

/** No se guardó nada del proveedor (HU-04.3a). `campo` dice a qué dato del formulario corresponde. */
final class ProveedorRechazado extends DomainException
{
    private function __construct(string $mensaje, public readonly string $campo)
    {
        parent::__construct($mensaje);
    }

    public static function dato(string $campo, string $mensaje): self
    {
        return new self($mensaje, $campo);
    }

    public static function nitRepetido(): self
    {
        return new self('Ya hay un proveedor con ese NIT en la droguería.', 'nit');
    }

    public static function desactualizado(): self
    {
        return new self('Alguien más cambió este proveedor mientras lo tenías abierto. Se cargaron sus datos actuales: revísalos y vuelve a guardar.', 'version');
    }

    public static function inactivo(): self
    {
        return new self('Un proveedor inactivo no se autoriza: actívalo primero.', 'autorizacion');
    }
}
