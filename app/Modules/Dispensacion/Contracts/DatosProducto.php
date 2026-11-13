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
 * Un producto no farmacéutico es siempre de venta libre y no tiene nada que
 * clasificar: R01–R03 se aplican por la condición de venta y R03/R04 además
 * por `esMedicamento`, así que una combinación contradictoria haría que unas
 * reglas lo trataran como medicamento y otras no. Se rechaza aquí, en un solo
 * lugar.
 *
 * `clasificado` no tiene valor por omisión: quien arma los datos tiene que
 * decirlo, y un medicamento sin clasificar no se vende (decisión del
 * propietario, HU-03.1).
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
        public bool $clasificado,
        public Pesos $precio,
        public ?Pesos $precioMaximoRegulado,
    ) {
        if (! $esMedicamento && $condicionVenta !== CondicionVenta::VentaLibre) {
            throw new InvalidArgumentException(
                "El producto #{$productoId} no es medicamento y dice ser «{$condicionVenta->etiqueta()}»: solo un medicamento tiene condición de venta restringida."
            );
        }

        if (! $esMedicamento && ! $clasificado) {
            throw new InvalidArgumentException(
                "El producto #{$productoId} no es medicamento y dice estar sin clasificar: solo un medicamento del maestro espera la clasificación del regente."
            );
        }
    }
}
