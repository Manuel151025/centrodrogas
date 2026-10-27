<?php

declare(strict_types=1);

namespace App\Modules\Dispensacion\Contracts;

/**
 * Una línea de un pedido: qué producto, cuántas unidades, y cuántas hay
 * disponibles según Inventario al preguntar (R06).
 *
 * Cuando existan las reservas (ADR-12), `disponible` excluye las de otros
 * pedidos pero no la del propio: si no, la última unidad reservada para este
 * pedido nunca se podría confirmar.
 */
final readonly class DatosLineaPedido
{
    public function __construct(
        public DatosProducto $producto,
        public int $cantidad,
        public int $disponible,
    ) {}
}
