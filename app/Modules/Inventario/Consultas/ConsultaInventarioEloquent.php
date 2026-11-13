<?php

namespace App\Modules\Inventario\Consultas;

use App\Modules\Inventario\Contracts\ConsultaInventario;
use DateTimeImmutable;

final class ConsultaInventarioEloquent implements ConsultaInventario
{
    public function __construct(private readonly LotesVendibles $vendibles) {}

    public function disponibles(array $productoIds, DateTimeImmutable $hoy): array
    {
        if ($productoIds === []) {
            return [];
        }

        // Una consulta a Catalogo y una a los lotes, para todos los productos;
        // el global scope deja solo la droguería actual.
        $unidades = $this->vendibles->de($productoIds, $hoy)
            ->groupBy('producto_id')
            ->selectRaw('producto_id, SUM(cantidad_actual) as unidades')
            ->pluck('unidades', 'producto_id');

        $resultado = [];
        foreach ($productoIds as $id) {
            $resultado[$id] = (int) ($unidades[$id] ?? 0);
        }

        return $resultado;
    }
}
