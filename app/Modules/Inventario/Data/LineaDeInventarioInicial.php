<?php

namespace App\Modules\Inventario\Data;

/**
 * Un lote del estante tal como lo anota el regente (HU-05.7): la acción lo
 * valida. El vencimiento como viene impreso («30/06/2027» o solo
 * «06/2027»); el costo, si lo sabe («1850,50»), o vacío.
 */
final readonly class LineaDeInventarioInicial
{
    public function __construct(
        public ?int $productoId,
        public string $numeroLote,
        public string $vencimiento,
        public string $cantidad,
        public string $costoUnitario = '',
    ) {}
}
