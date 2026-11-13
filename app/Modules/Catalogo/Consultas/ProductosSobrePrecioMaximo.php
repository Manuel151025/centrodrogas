<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Models\Producto;

/**
 * Cuántos productos de la droguería actual, de este medicamento, tienen un
 * precio por encima del máximo regulado. R05 los deja de vender en cuanto el
 * regente fija un máximo menor: hay que avisarle, no frenarlos en silencio.
 */
final class ProductosSobrePrecioMaximo
{
    public function contar(int $maestroId, ?string $precioMaximo): int
    {
        if ($precioMaximo === null) {
            return 0;
        }

        // decimal(12,2) contra el texto decimal: MySQL compara como número exacto.
        return Producto::query()->where('catalogo_maestro_id', $maestroId)->where('precio', '>', $precioMaximo)->count();
    }
}
