<?php

namespace App\Modules\Inventario\Data;

/**
 * Lo que escribe el administrador de un proveedor (HU-04.3a), tal como lo
 * escribe: la acción lo limpia y lo valida. La autorización no está aquí: la
 * firma el regente con su propia acción.
 */
final readonly class DatosProveedor
{
    public function __construct(
        public string $nombre,
        public string $nit,
        public ?string $contacto = null,
        public ?string $telefono = null,
        public ?string $email = null,
        public string $formatoLista = 'ninguno',
        public ?string $diasEntrega = null,
        public bool $activo = true,
    ) {}
}
