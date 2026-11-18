<?php

namespace App\Modules\Inventario\Exceptions;

use DomainException;

/**
 * No se cambió el stock mínimo (HU-04.8). `conflicto` dice si fue porque otra
 * persona lo cambió: solo entonces la pantalla carga la versión nueva. Si
 * cargara la versión nueva ante un valor mal escrito, el siguiente intento
 * pisaría el cambio de la otra persona sin avisar.
 */
final class MinimoRechazado extends DomainException
{
    private function __construct(string $mensaje, public readonly bool $conflicto)
    {
        parent::__construct($mensaje);
    }

    public static function valor(): self
    {
        return new self('Escriba el mínimo en unidades, un número entero entre 1 y 100.000, o déjelo vacío para quitarlo.', false);
    }

    public static function otraPersona(): self
    {
        return new self('Otra persona cambió el mínimo de este producto mientras usted lo editaba. Revise el valor actual y vuelva a guardarlo.', true);
    }
}
