<?php

namespace App\Modules\Inventario\Data;

/** Un producto con sus unidades vendibles en su mínimo o por debajo (HU-04.8). */
final readonly class ProductoBajoMinimo
{
    public function __construct(
        public int $productoId,
        public string $nombre,
        public int $minimo,
        public int $vendibles,
    ) {}
}
