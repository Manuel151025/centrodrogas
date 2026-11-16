<?php

namespace App\Modules\Inventario\Enums;

/** Qué pasó con un lote en la recepción técnica (HU-04.3). */
enum ResultadoRecepcion: string
{
    case Aceptado = 'aceptado';
    case Rechazado = 'rechazado';
}
