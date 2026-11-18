<?php

namespace App\Modules\Catalogo\Exceptions;

use DomainException;

/** No se cambió el precio (HU-04.4). `campo` dice a qué dato del formulario corresponde. */
final class PrecioRechazado extends DomainException
{
    private function __construct(string $mensaje, public readonly string $campo)
    {
        parent::__construct($mensaje);
    }

    public static function dato(string $campo, string $mensaje): self
    {
        return new self($mensaje, $campo);
    }

    public static function desactualizado(): self
    {
        return new self('Alguien más cambió este producto mientras lo tenía abierto. Se cargaron los datos actuales: revíselos y vuelva a guardar.', 'version');
    }
}
