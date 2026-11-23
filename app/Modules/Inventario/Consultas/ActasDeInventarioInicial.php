<?php

namespace App\Modules\Inventario\Consultas;

use App\Modules\Inventario\Models\CierreInventarioInicial;
use App\Modules\Inventario\Models\InventarioInicial;
use App\Modules\Inventario\Models\InventarioInicialItem;
use Illuminate\Database\Eloquent\Collection;

/**
 * Las actas del inventario inicial, para consultarlas (HU-05.7, criterio 4):
 * de la droguería actual (el modelo lo acota), las más nuevas primero.
 */
final class ActasDeInventarioInicial
{
    /** El cierre del inventario inicial de la droguería, si ya se cerró. */
    public function cierre(): ?CierreInventarioInicial
    {
        return CierreInventarioInicial::query()->first();
    }

    public function una(int $actaId): ?InventarioInicial
    {
        return InventarioInicial::query()->with('items')->find($actaId);
    }

    /** @return Collection<int, InventarioInicial> con cuántos lotes y cuántos no aptos */
    public function recientes(int $cuantas = 30): Collection
    {
        return InventarioInicial::query()
            ->withCount(['items', 'items as no_aptos_count' => fn ($q) => $q->where('resultado', InventarioInicialItem::NO_APTO)])
            ->latest('registrado_at')->latest('id')
            ->limit($cuantas)
            ->get();
    }
}
