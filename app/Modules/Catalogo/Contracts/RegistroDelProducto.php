<?php

namespace App\Modules\Catalogo\Contracts;

/**
 * El registro sanitario de un producto tal como estaba un día (HU-04.3): lo
 * que se leyó, para que el acta de recepción lo guarde, y si estaba vigente.
 * Un producto sin maestro no tiene registro que el sistema conozca: número,
 * estado y fecha nulos, y vigente.
 */
final readonly class RegistroDelProducto
{
    public function __construct(
        public ?string $numero,
        public ?string $estado,
        public ?string $vence,
        public bool $vigente,
    ) {}
}
