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
 * Un producto no farmacéutico no tiene maestro: su condición es venta libre,
 * no requiere cadena de frío y no hay nada que clasificar. `esMedicamento` es
 * lo que distingue a quién aplica R04.
 *
 * `clasificado` dice si el regente ya decidió la condición de venta y la
 * cadena de frío del medicamento. Lo que llega del INVIMA sin clasificar no
 * se vende ni se publica (decisión del propietario): el motor lo niega.
 */
final readonly class ProductoCatalogo
{
    public function __construct(
        public int $id,
        public string $nombre,
        public bool $esMedicamento,
        public CondicionVenta $condicionVenta,
        public bool $clasificado,
        public bool $requiereCadenaFrio,
        public string $precio,
        public ?string $precioMaximoRegulado,
        public bool $publicado,
    ) {}
}
