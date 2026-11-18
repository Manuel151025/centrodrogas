<?php

namespace App\Modules\Inventario\Exceptions;

use DomainException;

/**
 * R06: no hay unidades vendibles suficientes. No se descontó nada.
 *
 * `fueraDeVenta` son las unidades que el producto tiene pero no se pueden
 * vender por vida útil: el mostrador dice «unidades vencidas o por vencer», no
 * «no hay unidades» (HU-04.7, criterio 5), y alguien va a buscarlas para la baja.
 */
final class StockInsuficiente extends DomainException
{
    private function __construct(string $mensaje, public readonly int $vendibles, public readonly int $fueraDeVenta)
    {
        parent::__construct($mensaje);
    }

    public static function para(int $productoId, int $pedidas, int $vendibles, int $fueraDeVenta = 0): self
    {
        $fueraDeVenta = max(0, $fueraDeVenta);
        $mensaje = "Del producto #{$productoId} se pidieron {$pedidas} unidades y solo hay {$vendibles} vendibles.";
        if ($fueraDeVenta > 0) {
            $mensaje .= " Hay otras {$fueraDeVenta} unidades vencidas o por vencer, que no se pueden vender: van a baja.";
        }

        return new self($mensaje.' No se descontó nada.', $vendibles, $fueraDeVenta);
    }
}
