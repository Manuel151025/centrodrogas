<?php

namespace App\Modules\Inventario\Consultas;

use App\Modules\Inventario\Contracts\ConsultaInventario;
use App\Modules\Inventario\Models\Lote;
use DateTimeImmutable;

final class ConsultaInventarioEloquent implements ConsultaInventario
{
    public function disponibles(array $productoIds, DateTimeImmutable $hoy): array
    {
        if ($productoIds === []) {
            return [];
        }

        // Una sola consulta para todos; el global scope deja solo la droguería actual.
        $vendibles = Lote::query()
            ->whereIn('producto_id', $productoIds)
            ->vendiblesEn($hoy)
            ->groupBy('producto_id')
            ->selectRaw('producto_id, SUM(cantidad_actual) as unidades')
            ->pluck('unidades', 'producto_id');

        $resultado = [];
        foreach ($productoIds as $id) {
            $resultado[$id] = (int) ($vendibles[$id] ?? 0);
        }

        return $resultado;
    }
}
