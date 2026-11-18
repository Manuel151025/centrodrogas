<?php

namespace App\Modules\Inventario\Exceptions;

use DomainException;

/** No se ajustó el lote (HU-04.6). `campo` dice a qué dato del formulario corresponde. */
final class AjusteRechazado extends DomainException
{
    private function __construct(string $mensaje, public readonly string $campo)
    {
        parent::__construct($mensaje);
    }

    public static function dato(string $campo, string $mensaje): self
    {
        return new self($mensaje, $campo);
    }

    public static function dejariaNegativo(int $hay, int $quitar): self
    {
        return new self("El lote tiene {$hay} unidades: no se le pueden quitar {$quitar}. Vuelva a contar.", 'cantidad');
    }

    /** Otro ajuste del mismo lote entró mientras se contaba: el faltante no se resta dos veces. */
    public static function otroAjuste(int $de, int $a): self
    {
        return new self("Otra persona ajustó este lote mientras usted contaba (de {$de} a {$a}). Vuelva a abrir el ajuste y cuente de nuevo.", 'cantidad');
    }
}
