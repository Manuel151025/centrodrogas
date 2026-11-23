<?php

namespace App\Modules\Inventario\Consultas;

use App\Modules\Inventario\Contracts\ConsultaInventario;
use App\Modules\Inventario\Enums\EstadoLote;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoInventario;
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

    public function bloqueadas(array $productoIds): array
    {
        if ($productoIds === []) {
            return [];
        }

        $unidades = Lote::query()
            ->whereIn('producto_id', $productoIds)
            ->where('estado', EstadoLote::Bloqueado)
            ->where('cantidad_actual', '>', 0)
            ->groupBy('producto_id')
            ->selectRaw('producto_id, SUM(cantidad_actual) as unidades')
            ->pluck('unidades', 'producto_id');

        $resultado = [];
        foreach ($productoIds as $id) {
            $resultado[$id] = (int) ($unidades[$id] ?? 0);
        }

        return $resultado;
    }

    public function conMovimientosDesde(array $productoIds, DateTimeImmutable $desde): array
    {
        if ($productoIds === []) {
            return [];
        }

        return MovimientoInventario::query()->whereIn('producto_id', $productoIds)
            ->where('created_at', '>=', $desde->format('Y-m-d H:i:s'))
            ->distinct()->pluck('producto_id')
            ->map(fn (mixed $id): int => (int) $id)->values()->all();
    }
}
