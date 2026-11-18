<?php

namespace App\Modules\Inventario\Consultas;

use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Inventario\Contracts\ConsultaInventario;
use App\Modules\Inventario\Data\ProductoBajoMinimo;
use App\Modules\Inventario\Models\Existencia;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * Los productos con mínimo cuyas unidades vendibles llegaron a él o bajaron
 * (HU-04.8, RF04-09; «en el mínimo» ya alerta: es el punto de pedido,
 * decisión del propietario).
 *
 * - Cuenta lo vendible (`ConsultaInventario::disponibles`, la misma definición
 *   que el FEFO): lo vencido, lo que salió de la venta por vida útil y lo
 *   bloqueado no cuentan.
 * - Un producto sin mínimo no alerta. Uno borrado del catálogo tampoco: ya no
 *   se pide.
 * - Primero el que está más lejos de su mínimo (en proporción).
 */
final class BajoMinimo
{
    public function __construct(
        private readonly ConsultaInventario $inventario,
        private readonly ConsultaCatalogo $catalogo,
    ) {}

    /** @return list<ProductoBajoMinimo> */
    public function listar(DateTimeInterface $hoy): array
    {
        $minimos = Existencia::query()->whereNotNull('stock_minimo')->pluck('stock_minimo', 'producto_id')->all();
        if ($minimos === []) {
            return [];
        }

        $ids = array_map('intval', array_keys($minimos));
        $vendibles = $this->inventario->disponibles($ids, DateTimeImmutable::createFromInterface($hoy));
        $productos = $this->catalogo->productos($ids);

        $resultado = [];
        foreach ($minimos as $productoId => $minimo) {
            $hay = $vendibles[$productoId] ?? 0;
            if ($hay > $minimo || ! isset($productos[$productoId])) {
                continue;
            }
            $resultado[] = new ProductoBajoMinimo((int) $productoId, $productos[$productoId]->nombre, (int) $minimo, $hay);
        }

        usort($resultado, fn (ProductoBajoMinimo $a, ProductoBajoMinimo $b): int => [$a->vendibles * $b->minimo, $a->nombre] <=> [$b->vendibles * $a->minimo, $b->nombre]);

        return $resultado;
    }
}
