<?php

namespace App\Modules\Inventario\Data;

/**
 * Un lote tal como lo anota quien recibe (HU-04.3): la acción lo valida. El
 * vencimiento como viene impreso («30/06/2027» o solo «06/2027»), el costo y
 * la temperatura como se escriben («1850,50», «4,5»). `empaqueBueno` null es
 * que no se revisó: no se acepta.
 *
 * `codigoDeBarras` es el código nuevo que se leyó de la caja (HU-03.4): al
 * registrar la recepción queda asociado al producto del renglón.
 */
final readonly class LineaRecibida
{
    public function __construct(
        public ?int $productoId,
        public string $numeroLote,
        public string $vencimiento,
        public string $cantidad,
        public string $costoUnitario,
        public ?bool $empaqueBueno,
        public ?string $temperatura = null,
        public ?string $codigoDeBarras = null,
    ) {}
}
