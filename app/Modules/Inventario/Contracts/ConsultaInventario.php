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

    /**
     * Unidades en lotes bloqueados (alerta sanitaria, retiro) de cada
     * producto de la droguería actual: no se venden y tienen su propio camino.
     * Un producto sin lotes bloqueados aparece con 0 (HU-04.9: no se retira
     * del catálogo un producto con unidades bloqueadas sin resolver).
     *
     * @param  list<int>  $productoIds
     * @return array<int, int> [producto_id => unidades]
     */
    public function bloqueadas(array $productoIds): array;

    /**
     * Los productos de la lista con algún movimiento de inventario desde
     * `$desde`, en la droguería actual. Todo lote nace con su movimiento de
     * entrada, así que cuenta también un lote nuevo. Deshacer una importación
     * no retira un producto que ya tuvo inventario después de importarse
     * (HU-05.4): lo inmutable no se borra.
     *
     * @param  list<int>  $productoIds
     * @return list<int>
     */
    public function conMovimientosDesde(array $productoIds, DateTimeImmutable $desde): array;
}
