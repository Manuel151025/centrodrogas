<?php

namespace App\Modules\Catalogo\Exceptions;

use DomainException;

/**
 * Una lista de productos (Excel o CSV) que no se puede subir o mapear así
 * (HU-05.1). `campo` dice a qué parte de la pantalla corresponde: `archivo`,
 * `hoja`, `filaEncabezados`, `categoria` o `mapeo.<campo>`.
 */
final class ListaRechazada extends DomainException
{
    private function __construct(string $mensaje, public readonly string $campo)
    {
        parent::__construct($mensaje);
    }

    public static function archivo(string $mensaje): self
    {
        return new self($mensaje, 'archivo');
    }

    public static function dato(string $campo, string $mensaje): self
    {
        return new self($mensaje, $campo);
    }
}
