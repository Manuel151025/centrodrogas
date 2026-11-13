<?php

namespace App\Modules\Inventario\Contracts;

use DateTimeImmutable;

/**
 * Lo que Inventario responde sobre la disponibilidad (ADR-11), para que la
 * tienda, el carrito y el mostrador no importen sus modelos. Acepta varios
 * productos a la vez para que un listado no haga una consulta por producto.
 */
interface ConsultaInventario
{
    /**
     * Unidades vendibles de cada producto de la droguería actual en el día
     * dado: lotes disponibles con la vida útil mínima que exige el motor (R12,
     * Consultas\LotesVendibles). Un producto
     * sin lotes, o de otra droguería, aparece con 0. Cuando existan las
     * reservas de Pedidos (ADR-12), se descontarán aquí (R06).
     *
     * @param  list<int>  $productoIds
     * @return array<int, int> [producto_id => unidades]
     */
    public function disponibles(array $productoIds, DateTimeImmutable $hoy): array;
}
