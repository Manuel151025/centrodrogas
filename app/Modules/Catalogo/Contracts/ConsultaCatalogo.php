<?php

namespace App\Modules\Catalogo\Contracts;

/**
 * Lo que Catalogo responde sobre sus productos, para que los demás módulos
 * —Pedidos, Mostrador, Inventario— no importen sus modelos.
 *
 * Es una consulta interna, no la ficha pública: lo que la tienda puede
 * mostrar de un medicamento lo decide el motor (R04).
 */
interface ConsultaCatalogo
{
    /**
     * El producto de la droguería actual, o null si no existe en ella o está
     * borrado. Sin droguería actual lanza SinDrogueriaActual: falla cerrado.
     */
    public function producto(int $productoId): ?ProductoCatalogo;
}
