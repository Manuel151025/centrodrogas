<?php

namespace App\Modules\Catalogo\Data;

/**
 * Lo que escribe el administrador para crear un producto no farmacéutico
 * (HU-04.2), tal como lo escribe: la acción lo limpia y lo valida. Ningún
 * campo enlaza el maestro: un medicamento no entra por aquí.
 */
final readonly class NuevoProductoNoFarmaceutico
{
    public function __construct(
        public string $nombre,
        public ?string $marca,
        public ?string $presentacion,
        public ?int $categoriaId,
        public string $precio,
        public bool $permiteDomicilio = true,
    ) {}
}
