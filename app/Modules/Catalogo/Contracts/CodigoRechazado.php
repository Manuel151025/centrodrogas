<?php

namespace App\Modules\Catalogo\Contracts;

use DomainException;

/**
 * No se asoció el código (HU-03.4): no es válido, o ya es de otro producto
 * (y el mensaje dice de cuál). Va en Contracts porque la atrapa quien usa el
 * contrato, desde otro módulo.
 */
final class CodigoRechazado extends DomainException
{
    public static function invalido(string $porQue): self
    {
        return new self($porQue);
    }

    public static function deOtro(string $codigo, string $deQuien): self
    {
        return new self("El código {$codigo} ya es de «{$deQuien}». Si está mal asociado, pídale al regente o al administrador que lo quite.");
    }

    public static function productoAjeno(): self
    {
        return new self('Elija un producto de esta droguería.');
    }
}
