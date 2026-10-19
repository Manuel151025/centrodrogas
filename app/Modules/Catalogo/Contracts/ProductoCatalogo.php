<?php

namespace App\Modules\Catalogo\Contracts;

use App\Modules\Shared\Enums\CondicionVenta;

/**
 * Un producto tal como lo ven los demás módulos: lo que necesitan para armar
 * los datos del motor (R01, R03, R05, R10) y para cobrar. Va junto al
 * contrato porque Contracts/ es lo único que otro módulo puede importar.
 *
 * El dinero viaja como texto decimal con dos cifras ('12500.00'), como sale
 * de la columna `decimal(12,2)`: nunca pasa por float.
 *
 * Un producto no farmacéutico no tiene maestro: su condición es venta libre y
 * no requiere cadena de frío. `esMedicamento` es lo que distingue a quién
 * aplica R04.
 */
final readonly class ProductoCatalogo
{
    public function __construct(
        public int $id,
        public string $nombre,
        public bool $esMedicamento,
        public CondicionVenta $condicionVenta,
        public bool $requiereCadenaFrio,
        public string $precio,
        public ?string $precioMaximoRegulado,
        public bool $publicado,
    ) {}
}
