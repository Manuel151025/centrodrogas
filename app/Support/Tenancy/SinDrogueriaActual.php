<?php

namespace App\Support\Tenancy;

use LogicException;

final class SinDrogueriaActual extends LogicException
{
    public function __construct()
    {
        parent::__construct(
            'No hay droguería actual: toda consulta sobre datos de una droguería necesita saber cuál. '
            .'Establécela con DrogueriaActual::establecer() antes de consultar.'
        );
    }
}
