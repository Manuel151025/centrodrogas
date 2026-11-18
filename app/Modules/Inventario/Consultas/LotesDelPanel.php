<?php

namespace App\Modules\Inventario\Consultas;

use App\Modules\Inventario\Models\Existencia;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Shared\Enums\TipoMovimiento;
use Illuminate\Support\Collection;

/** Los lotes de un producto y sus últimos movimientos, para el panel (HU-04.6). */
final class LotesDelPanel
{
    /** @return Collection<int, Lote> con unidades primero, en orden de vencimiento */
    public function deProducto(int $productoId): Collection
    {
        return Lote::query()
            ->with('proveedor:id,nombre')
            ->where('producto_id', $productoId)
            ->orderByRaw('cantidad_actual = 0')
            ->orderBy('fecha_vencimiento')
            ->orderBy('id')
            ->get();
    }

    /** El mínimo del producto y su versión (HU-04.8), o null si nunca se le fijó. */
    public function existencia(int $productoId): ?Existencia
    {
        return Existencia::query()->where('producto_id', $productoId)->first();
    }

    /** El id del último ajuste del lote, o 0 si no tiene ninguno (HU-04.6: dos conteos a la vez). */
    public function ultimoAjuste(int $loteId): int
    {
        return (int) MovimientoInventario::query()
            ->where('lote_id', $loteId)
            ->whereIn('tipo', [TipoMovimiento::AjustePositivo, TipoMovimiento::AjusteNegativo])
            ->max('id');
    }

    /** @return Collection<int, MovimientoInventario> los más recientes primero */
    public function movimientos(int $productoId, int $limite = 30): Collection
    {
        return MovimientoInventario::query()
            ->where('producto_id', $productoId)
            ->latest('id')
            ->limit($limite)
            ->get();
    }
}
