<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Models\Producto;

/**
 * De unos medicamentos del maestro, cuáles ya están activos en la droguería
 * actual, y con qué producto (HU-04.1: «ya está activo» en los resultados).
 */
final class ProductosDeMaestros
{
    /**
     * @param  list<int>  $maestroIds
     * @return array<int, int> maestro → producto
     */
    public function activos(array $maestroIds): array
    {
        if ($maestroIds === []) {
            return [];
        }

        return Producto::query()->whereIn('catalogo_maestro_id', $maestroIds)->pluck('id', 'catalogo_maestro_id')->all();
    }
}
