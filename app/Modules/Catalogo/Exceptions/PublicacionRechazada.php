<?php

namespace App\Modules\Catalogo\Exceptions;

use DomainException;

/**
 * No se cambió lo que el producto muestra en la tienda (HU-04.5). `campo`:
 * `publicado`, `destacable` o `version`. `regla`: el código del motor que lo
 * negó (R01, R03, R05, SIN_CLASIFICAR), si fue el motor.
 */
final class PublicacionRechazada extends DomainException
{
    private function __construct(string $mensaje, public readonly string $campo, public readonly ?string $regla = null)
    {
        parent::__construct($mensaje);
    }

    public static function porElMotor(string $campo, string $regla, string $mensaje): self
    {
        return new self($mensaje, $campo, $regla);
    }

    public static function desactualizado(): self
    {
        return new self('Alguien más cambió este producto mientras lo tenía abierto. Se cargaron los datos actuales: revíselos y vuelva a guardar.', 'version');
    }
}
