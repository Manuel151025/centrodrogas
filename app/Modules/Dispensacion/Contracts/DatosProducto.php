<?php

declare(strict_types=1);

namespace App\Modules\Dispensacion\Contracts;

use App\Modules\Shared\Enums\CondicionVenta;
use App\Modules\Shared\Valores\Pesos;
use InvalidArgumentException;

/**
 * Lo que el motor necesita saber de un producto. Lo arma quien pregunta (con
 * ConsultaCatalogo); el motor no consulta nada.
 *
 * Un producto no farmacéutico es siempre de venta libre: R01–R03 se aplican
 * por la condición de venta y R03/R04 además por `esMedicamento`, así que una
 * combinación contradictoria haría que unas reglas lo trataran como
 * medicamento y otras no. Se rechaza aquí, en un solo lugar.
 *
 * `precio` y `precioMaximoRegulado` son de la misma presentación que se vende
 * (doc 03 §6.4, pendiente 6: la venta fraccionada exigiría otra unidad).
 */
final readonly class DatosProducto
{
    public function __construct(
        public int $productoId,
        public bool $esMedicamento,
        public CondicionVenta $condicionVenta,
        public Pesos $precio,
        public ?Pesos $precioMaximoRegulado,
    ) {
        if (! $esMedicamento && $condicionVenta !== CondicionVenta::VentaLibre) {
            throw new InvalidArgumentException(
                "El producto #{$productoId} no es medicamento y dice ser «{$condicionVenta->etiqueta()}»: solo un medicamento tiene condición de venta restringida."
            );
        }
    }
}
