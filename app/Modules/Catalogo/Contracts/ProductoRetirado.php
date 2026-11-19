<?php

namespace App\Modules\Catalogo\Contracts;

use DateTimeImmutable;

/**
 * Un producto retirado del catálogo (HU-04.9), como lo necesitan los demás
 * módulos para lo que le quedó en inventario: cómo se llamaba (el del maestro
 * si es un medicamento), si es medicamento, si es de control especial y desde
 * cuándo está retirado. Un medicamento cuyo maestro no carga se reporta como
 * de control especial: en la duda, la regla más estricta.
 */
final readonly class ProductoRetirado
{
    public function __construct(
        public int $id,
        public string $nombre,
        public bool $esMedicamento,
        public bool $esControlEspecial,
        public DateTimeImmutable $retiradoEl,
    ) {}
}
