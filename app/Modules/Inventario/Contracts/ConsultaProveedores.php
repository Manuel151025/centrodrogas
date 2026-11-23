<?php

namespace App\Modules\Inventario\Contracts;

/**
 * Los proveedores de la droguería actual, para que otro módulo los ofrezca
 * sin importar el modelo de Inventario: la importación de listas (HU-05.5)
 * recuerda el mapeo de cada uno.
 */
interface ConsultaProveedores
{
    /**
     * Los proveedores activos, por nombre.
     *
     * @return array<int, string> [id => nombre]
     */
    public function activos(): array;

    /** El nombre de un proveedor de la droguería actual, activo o no; null si no es de ella. */
    public function nombre(int $proveedorId): ?string;
}
